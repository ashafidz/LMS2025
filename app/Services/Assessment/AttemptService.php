<?php

namespace App\Services\Assessment;

use App\Jobs\EvaluateWriting;
use App\Models\Assessment;
use App\Models\AssessmentAnswer;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Models\PointHistory;
use App\Models\User;
use App\Services\PointService;
use App\Services\StudentWriteLock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Alur attempt Assessment: mulai, masuk/selesai part, simpan jawaban, kirim. Server selalu penentu waktu.
 *
 * - Deadline part disimpan di `part_deadlines` {part_id: "ISO UTC" | null}. Kunci ada = part sudah dimasuki;
 *   null = part tanpa batas menit.
 * - Simpan jawaban ditolak untuk part yang terkunci, belum dimasuki, atau lewat deadline + GRACE_SECONDS.
 * - Aksi tulis berjalan dalam transaksi dengan kunci baris attempt (lockForUpdate), jadi simpan dan kirim
 *   yang datang bersamaan berjalan bergantian dan kirim hanya menilai sekali.
 */
class AttemptService
{
    /** Toleransi jaringan setelah deadline part. */
    public const GRACE_SECONDS = 30;

    public const REJECT_LOCKED = 'locked';

    public const REJECT_NOT_ENTERED = 'not_entered';

    public const REJECT_EXPIRED = 'expired';

    /**
     * Attempt baru, atau attempt `in_progress` yang sudah ada (lanjut). Dikunci per siswa agar klik ganda tidak
     * membuat dua attempt.
     *
     * @throws AttemptException
     */
    public static function begin(Assessment $assessment, User $student): AssessmentAttempt
    {
        return StudentWriteLock::run($student, function () use ($assessment, $student) {
            $ongoing = $assessment->attempts()
                ->where('student_id', $student->id)
                ->where('status', AssessmentAttempt::STATUS_IN_PROGRESS)
                ->latest('id')
                ->first();

            // Attempt berjalan dilanjutkan sebelum cek batas dan jadwal (sama dengan kuis).
            if ($ongoing) {
                return $ongoing;
            }

            if (! $assessment->isPlacement()
                && $assessment->max_attempts
                && $assessment->attempts()->where('student_id', $student->id)->count() >= $assessment->max_attempts) {
                throw new AttemptException('Anda sudah mencapai batas maksimal pengerjaan Assessment ini.', 422);
            }

            if ($assessment->available_from && now()->lt($assessment->available_from)) {
                throw new AttemptException('Assessment ini baru tersedia mulai '.$assessment->available_from->format('d M Y, H:i').'.', 422);
            }

            if ($assessment->available_to && now()->gt($assessment->available_to)) {
                throw new AttemptException('Waktu pengerjaan Assessment ini sudah berakhir pada '.$assessment->available_to->format('d M Y, H:i').'.', 422);
            }

            if (Numbering::forAssessment($assessment) === []) {
                throw new AttemptException('Assessment ini belum punya soal.', 422);
            }

            return AssessmentAttempt::create([
                'assessment_id' => $assessment->id,
                'student_id' => $student->id,
                'status' => AssessmentAttempt::STATUS_IN_PROGRESS,
                'started_at' => now(),
                'part_deadlines' => [],
                'locked_part_ids' => [],
                'writing_status' => AssessmentAttempt::WRITING_NONE,
            ]);
        });
    }

    /**
     * Masuk ke part: deadline = sekarang + menit part bila belum pernah dimasuki. Mode ujian: part sebelumnya
     * (urutan lebih kecil) dan part yang sedang dibuka dikunci. Latihan: bebas pindah, timer per part tetap jalan.
     *
     * @throws AttemptException
     */
    public static function enterPart(AssessmentAttempt $attempt, AssessmentPart $part): AssessmentAttempt
    {
        return self::locked($attempt, function (AssessmentAttempt $locked) use ($part) {
            $parts = $locked->assessment->parts;
            self::ensurePartOf($parts, $part);

            $lockedIds = self::lockedIds($locked);
            if (in_array($part->id, $lockedIds, true)) {
                throw new AttemptException('Part ini sudah ditutup.', 409);
            }

            if ($locked->assessment->kind === Assessment::KIND_EXAM) {
                $before = $parts->filter(fn (AssessmentPart $p) => $p->position < $part->position)->pluck('id')->all();
                $current = $locked->current_part_id && (int) $locked->current_part_id !== $part->id ? [(int) $locked->current_part_id] : [];
                $lockedIds = array_merge($lockedIds, array_map('intval', $before), $current);
            }

            $deadlines = $locked->part_deadlines ?? [];
            if (! array_key_exists($part->id, $deadlines)) {
                $deadline = $part->time_limit_minutes ? now()->utc()->addMinutes((int) $part->time_limit_minutes) : null;
                // Ujian: part yang dimasuki terlambat tetap berakhir di deadline berantainya.
                $chained = self::effectiveDeadlines($locked)[$part->id] ?? null;
                if ($deadline !== null && $chained !== null && CarbonImmutable::parse($chained)->lt($deadline)) {
                    $deadline = CarbonImmutable::parse($chained);
                }
                $deadlines[$part->id] = $deadline?->utc()->toIso8601String();
            }

            $locked->update([
                'current_part_id' => $part->id,
                'part_deadlines' => $deadlines,
                'locked_part_ids' => self::normalizeIds($lockedIds),
            ]);

            return $locked;
        });
    }

    /**
     * Selesai part. Mode ujian: part dikunci. Latihan: tidak dikunci (boleh kembali selama waktunya masih ada).
     *
     * @throws AttemptException
     */
    public static function finishPart(AssessmentAttempt $attempt, AssessmentPart $part): AssessmentAttempt
    {
        return self::locked($attempt, function (AssessmentAttempt $locked) use ($part) {
            self::ensurePartOf($locked->assessment->parts, $part);

            if ($locked->assessment->kind === Assessment::KIND_EXAM) {
                $locked->update(['locked_part_ids' => self::normalizeIds([...self::lockedIds($locked), $part->id])]);
            }

            return $locked;
        });
    }

    /**
     * Simpan jawaban (response saja, belum dinilai). Butir yang bukan milik assessment ini menolak seluruh request.
     * Butir di part terkunci, belum dimasuki, atau lewat deadline + toleransi dilewati dan dilaporkan.
     *
     * @param  array<int|string, mixed>  $answers  item_id => response
     * @return array{saved: list<int>, rejected: array<int, string>}
     *
     * @throws AttemptException
     */
    public static function saveAnswers(AssessmentAttempt $attempt, array $answers): array
    {
        return self::locked($attempt, function (AssessmentAttempt $locked) use ($answers) {
            $placement = self::itemPlacement($locked->assessment);

            $unknown = array_diff(array_map('intval', array_keys($answers)), array_keys($placement));
            if ($unknown !== []) {
                throw new AttemptException('Ada soal yang bukan bagian dari Assessment ini.', 422);
            }

            $lockedIds = self::lockedIds($locked);
            $entered = $locked->part_deadlines ?? [];
            $deadlines = self::effectiveDeadlines($locked);
            $saved = [];
            $rejected = [];
            $rows = [];

            foreach ($answers as $itemId => $response) {
                $itemId = (int) $itemId;
                [$item, $part] = $placement[$itemId];

                $reason = match (true) {
                    in_array($part->id, $lockedIds, true) => self::REJECT_LOCKED,
                    ! array_key_exists($part->id, $entered) => self::REJECT_NOT_ENTERED,
                    self::pastGrace($deadlines[$part->id]) => self::REJECT_EXPIRED,
                    default => null,
                };

                if ($reason !== null) {
                    $rejected[$itemId] = $reason;

                    continue;
                }

                $rows[] = [
                    'attempt_id' => $locked->id,
                    'item_id' => $itemId,
                    'response' => $response === null ? null : json_encode($response),
                    'max_points' => $item->points,
                ];
                $saved[] = $itemId;
            }

            if ($rows !== []) {
                AssessmentAnswer::upsert($rows, ['attempt_id', 'item_id'], ['response', 'updated_at']);
            }

            return ['saved' => $saved, 'rejected' => $rejected];
        });
    }

    /**
     * Kirim dan nilai. Idempoten: attempt yang sudah terkirim dikembalikan apa adanya (graded = false).
     * Status dicek ulang setelah baris attempt dikunci, jadi dua kirim bersamaan hanya menilai sekali.
     * Panggilan yang menilai juga menandai lesson selesai dan memberi poin (sekali per lesson), lihat completeLesson().
     *
     * Urutan kunci: baris siswa (StudentWriteLock, sama dengan begin() dan sinkronisasi poin), lalu baris attempt.
     *
     * @return array{0: AssessmentAttempt, 1: bool} [attempt, dinilai oleh panggilan ini]
     */
    public static function submit(AssessmentAttempt $attempt, string $by): array
    {
        $student = User::findOrFail($attempt->student_id);

        return StudentWriteLock::run($student, function () use ($attempt, $by, $student) {
            $locked = AssessmentAttempt::whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== AssessmentAttempt::STATUS_IN_PROGRESS) {
                return [$locked, false];
            }

            $assessment = Assessment::withTrashed()->findOrFail($locked->assessment_id);
            $assessment->load('parts.bundles.items');
            $answers = $locked->answers()->get()->keyBy('item_id');

            $raw = [];
            $writingSections = [];
            $writingItemIds = [];
            $rows = [];
            $seen = [];

            foreach ($assessment->parts as $part) {
                foreach ($part->bundles as $bundle) {
                    foreach ($bundle->items as $item) {
                        if (isset($seen[$item->id])) {
                            continue;
                        }
                        $seen[$item->id] = true;

                        $response = $answers->get($item->id)?->response;
                        $result = Grader::grade($item, $bundle, $response);

                        if ($item->mechanism === AssessmentItem::MECHANISM_WRITING) {
                            $writingSections[$part->section] = true;
                            $writingItemIds[] = $item->id;
                        } else {
                            $raw[$part->section]['points'] = ($raw[$part->section]['points'] ?? 0) + (float) $result->points;
                            $raw[$part->section]['max'] = ($raw[$part->section]['max'] ?? 0) + $result->max;
                        }

                        $rows[] = [
                            'attempt_id' => $locked->id,
                            'item_id' => $item->id,
                            'response' => $response === null ? null : json_encode($response),
                            'points_awarded' => $result->points,
                            'max_points' => $result->max,
                            'is_correct' => $result->isCorrect,
                        ];
                    }
                }
            }

            if ($rows !== []) {
                // Response yang sudah tersimpan tidak ditimpa; hanya nilai.
                AssessmentAnswer::upsert($rows, ['attempt_id', 'item_id'], ['points_awarded', 'max_points', 'is_correct', 'updated_at']);
            }

            $raw = array_map(fn (array $s) => ['points' => round($s['points'], 2), 'max' => round($s['max'], 2)], $raw);

            $locked->update([
                'status' => AssessmentAttempt::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'submitted_by' => $by,
                'raw_scores' => $raw === [] ? null : $raw,
                'estimated' => self::estimate($assessment, $raw, array_keys($writingSections)),
                'total_points' => $raw === [] ? null : array_sum(array_column($raw, 'points')),
                'max_points' => $raw === [] ? null : array_sum(array_column($raw, 'max')),
                'writing_status' => $writingSections === [] ? AssessmentAttempt::WRITING_NONE : AssessmentAttempt::WRITING_PENDING,
            ]);

            self::completeLesson($student, $assessment, $locked);

            if ($writingItemIds !== []) {
                $writingAnswerIds = $locked->answers()
                    ->whereIn('item_id', $writingItemIds)
                    ->pluck('id');

                foreach ($writingAnswerIds as $answerId) {
                    EvaluateWriting::dispatch((int) $answerId)->onQueue('ai')->afterCommit();
                }
            }

            return [$locked, true];
        });
    }

    /**
     * Lesson selesai + poin (Run 9). Semua jenis assessment, siswa maupun timer, tanpa syarat nilai dan tanpa
     * menunggu Writing. Poin hanya bila siswa belum punya baris riwayat poin untuk lesson ini (pola kuis), jadi
     * attempt kedua tidak menambah poin. Evaluasi badge berjalan lewat PointService::addPoints.
     * Dipanggil di dalam kunci siswa + attempt dari submit(), jadi hanya sekali per attempt.
     */
    private static function completeLesson(User $student, Assessment $assessment, AssessmentAttempt $attempt): void
    {
        $lesson = $assessment->lesson()->with('module.course')->first();
        $course = $lesson?->module?->course;
        if ($course === null) {
            return;
        }

        $student->completedLessons()->syncWithoutDetaching($lesson->id);

        if (PointHistory::where('user_id', $student->id)->where('lesson_id', $lesson->id)->exists()) {
            return;
        }

        PointService::addPoints(
            user: $student,
            course: $course,
            activity: 'complete_assessment',
            lesson: $lesson,
            description_meta: $assessment->title,
        );
    }

    /**
     * Deadline yang berlaku per part. Latihan: sama dengan `part_deadlines`. Ujian (tanpa jeda antar part): part
     * yang belum dimasuki dianggap mulai di deadline part sebelumnya, jadi deadline N+1 = deadline N + menit N+1.
     * Rantai putus di part tanpa menit atau sebelum part pertama yang dimasuki.
     * Butuh relasi `assessment.parts`.
     *
     * @return array<int|string, string|null> part_id => ISO UTC | null
     */
    public static function effectiveDeadlines(AssessmentAttempt $attempt): array
    {
        $deadlines = $attempt->part_deadlines ?? [];
        $assessment = $attempt->assessment;
        if ($assessment?->kind !== Assessment::KIND_EXAM) {
            return $deadlines;
        }
        if ($deadlines === [] && $attempt->started_at === null) {
            return $deadlines;
        }

        // Ujian yang belum sempat masuk part 1 tetap berantai dari started_at agar tidak bisa menunda timer.
        $previous = $deadlines === []
            ? CarbonImmutable::parse($attempt->started_at)->utc()
            : null;
        foreach ($assessment->parts as $part) {
            if (array_key_exists($part->id, $deadlines)) {
                $previous = $deadlines[$part->id] === null ? null : CarbonImmutable::parse($deadlines[$part->id]);

                continue;
            }

            $previous = $previous !== null && $part->time_limit_minutes
                ? $previous->addMinutes((int) $part->time_limit_minutes)
                : null;
            if ($previous !== null) {
                $deadlines[$part->id] = $previous->utc()->toIso8601String();
            }
        }

        return $deadlines;
    }

    /**
     * Attempt yang waktunya habis untuk ditutup timer: part terakhir lewat deadline + toleransi dan tidak ada part
     * lain yang masih berjalan (tidak terkunci, deadline di masa depan). Memakai deadline berlaku (ujian berantai),
     * jadi ujian yang ditinggal tetap ditutup. Tanpa deadline = tidak pernah. Butuh relasi `assessment.parts`.
     */
    public static function isExpired(AssessmentAttempt $attempt): bool
    {
        $parts = $attempt->assessment?->parts;
        $deadlines = self::effectiveDeadlines($attempt);
        if ($parts === null || $parts->isEmpty() || $deadlines === []) {
            return false;
        }

        $last = $parts->last();
        if (! array_key_exists($last->id, $deadlines) || $deadlines[$last->id] === null || ! self::pastGrace($deadlines[$last->id])) {
            return false;
        }

        $lockedIds = self::lockedIds($attempt);
        foreach ($deadlines as $partId => $deadline) {
            if ($deadline !== null && ! in_array((int) $partId, $lockedIds, true) && ! self::pastGrace($deadline)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Butir per id beserta part-nya, urut tampil. Butir/bundle yang di-soft-delete tidak ikut.
     *
     * @return array<int, array{0: AssessmentItem, 1: AssessmentPart}>
     */
    public static function itemPlacement(Assessment $assessment): array
    {
        $assessment->loadMissing('parts.bundles.items');

        $map = [];
        foreach ($assessment->parts as $part) {
            foreach ($part->bundles as $bundle) {
                foreach ($bundle->items as $item) {
                    $map[$item->id] ??= [$item, $part];
                }
            }
        }

        return $map;
    }

    /**
     * Part yang memuat bundle ini di assessment attempt, atau null.
     */
    public static function partOfBundle(Assessment $assessment, int $bundleId): ?AssessmentPart
    {
        $assessment->loadMissing('parts.bundles');

        return $assessment->parts->first(fn (AssessmentPart $p) => $p->bundles->contains('id', $bundleId));
    }

    /**
     * @return list<int>
     */
    public static function lockedIds(AssessmentAttempt $attempt): array
    {
        return array_map('intval', $attempt->locked_part_ids ?? []);
    }

    public static function pastGrace(?string $deadline): bool
    {
        return $deadline !== null
            && now()->gt(CarbonImmutable::parse($deadline)->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * @throws AttemptException
     */
    public static function ensureInProgress(AssessmentAttempt $attempt): void
    {
        if ($attempt->status !== AssessmentAttempt::STATUS_IN_PROGRESS) {
            throw new AttemptException('Assessment ini sudah dikirim.', 409);
        }
    }

    /**
     * Jalankan aksi tulis dengan baris attempt terkunci dan status dicek ulang di dalam kunci.
     */
    private static function locked(AssessmentAttempt $attempt, Closure $callback): mixed
    {
        return DB::transaction(function () use ($attempt, $callback) {
            $locked = AssessmentAttempt::whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();
            $locked->setRelation('assessment', $attempt->assessment()->withTrashed()->with('parts.bundles.items')->firstOrFail());
            self::ensureInProgress($locked);

            return $callback($locked);
        }, 3);
    }

    private static function ensurePartOf($parts, AssessmentPart $part): void
    {
        if (! $parts->contains('id', $part->id)) {
            throw new AttemptException('Part tidak ditemukan.', 404);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private static function normalizeIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Perkiraan band/skor. Tanpa tabel konversi = null. Section writing ikut sebagai null (dinilai di Run 10),
     * sehingga overall tetap null sampai writing punya band.
     *
     * @param  array<string, array{points: float, max: float}>  $raw
     * @param  list<string>  $writingSections
     * @return array<string, string|null>|null
     */
    public static function estimate(Assessment $assessment, array $raw, array $writingSections): ?array
    {
        if (empty($assessment->conversion)) {
            return null;
        }

        foreach ($writingSections as $section) {
            $raw[$section] ??= ['points' => null];
        }

        $profile = Profiles::find((string) $assessment->profile_key);

        return ScoreEstimator::estimate($raw, $assessment->conversion, $profile['score']['overall'] ?? null);
    }
}
