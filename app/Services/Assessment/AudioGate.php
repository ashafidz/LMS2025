<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentAudioPlay;
use App\Models\AssessmentBundle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\URL;

/**
 * Izin putar audio bundle dalam attempt dan URL bertanda tangan untuk file-nya.
 *
 * Mode ujian: satu kali putar per bundle per attempt. Baris `assessment_audio_plays` (unique attempt+bundle)
 * dibuat sebelum URL diberikan; request kedua, juga yang datang bersamaan, kena unique dan ditolak (409).
 * Latihan (dan jenis lain): selalu boleh, tanpa baris.
 * URL berlaku durasi audio + EXTRA_SECONDS, terikat attempt dan bundle.
 */
class AudioGate
{
    public const EXTRA_SECONDS = 120;

    /** Dipakai bila durasi audio tidak tercatat di bundle. */
    public const FALLBACK_DURATION_SECONDS = 3600;

    /**
     * @return array{url: string, expires_at: string}
     *
     * @throws AttemptException
     */
    public static function start(AssessmentAttempt $attempt, AssessmentBundle $bundle): array
    {
        AttemptService::ensureInProgress($attempt);

        $assessment = $attempt->assessment;
        $part = AttemptService::partOfBundle($assessment, $bundle->id);
        if ($part === null || ! $bundle->audio_path) {
            throw new AttemptException('Audio tidak ditemukan.', 404);
        }

        $deadlines = $attempt->part_deadlines ?? [];
        if (in_array($part->id, AttemptService::lockedIds($attempt), true)) {
            throw new AttemptException('Part ini sudah ditutup.', 409);
        }
        if (! array_key_exists($part->id, $deadlines)) {
            throw new AttemptException('Buka part ini dulu sebelum memutar audio.', 409);
        }
        if (AttemptService::pastGrace($deadlines[$part->id])) {
            throw new AttemptException('Waktu part ini sudah habis.', 409);
        }

        if ($assessment->kind === Assessment::KIND_EXAM) {
            try {
                AssessmentAudioPlay::create([
                    'attempt_id' => $attempt->id,
                    'bundle_id' => $bundle->id,
                    'started_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new AttemptException('Audio sudah diputar.', 409);
            }
        }

        $expires = now()->addSeconds(($bundle->audio_duration_sec ?: self::FALLBACK_DURATION_SECONDS) + self::EXTRA_SECONDS);

        return [
            'url' => URL::temporarySignedRoute('student.assessment.audio.play', $expires, [
                'attempt' => $attempt,
                'bundle' => $bundle,
            ]),
            'expires_at' => $expires->utc()->toIso8601String(),
        ];
    }

    /**
     * Bundle dengan audio yang memang bagian dari assessment attempt ini (dicek lagi saat file diminta).
     */
    public static function canStream(AssessmentAttempt $attempt, AssessmentBundle $bundle): bool
    {
        return $bundle->audio_path
            && AttemptService::partOfBundle($attempt->assessment, $bundle->id) !== null;
    }
}
