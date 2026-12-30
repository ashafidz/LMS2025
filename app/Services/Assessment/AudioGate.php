<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentAudioPlay;
use App\Models\AssessmentBundle;
use App\Models\AssessmentPart;
use App\Models\AssessmentPartAudioPlay;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\URL;

/**
 * Izin putar audio bundle atau audio bersama level part dalam attempt dan URL bertanda tangan untuk file-nya.
 *
 * Mode ujian: satu kali putar per bundle (atau per part bila memakai audio bersama) per attempt. Baris
 * `assessment_audio_plays` / `assessment_part_audio_plays` dibuat sebelum URL diberikan; request kedua,
 * juga yang datang bersamaan, kena unique dan ditolak (409).
 * Latihan (dan jenis lain): selalu boleh, tanpa baris.
 * URL berlaku durasi audio + EXTRA_SECONDS, terikat attempt dan bundle/part.
 */
class AudioGate
{
    public const EXTRA_SECONDS = 120;

    /** Dipakai bila durasi audio tidak tercatat di bundle atau part. */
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
        if ($part === null || $part->audio_path || ! $bundle->audio_path) {
            throw new AttemptException('Audio tidak ditemukan.', 404);
        }

        self::ensurePartOpenForAudio($attempt, $part);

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
     * @return array{url: string, expires_at: string}
     *
     * @throws AttemptException
     */
    public static function startPart(AssessmentAttempt $attempt, AssessmentPart $part): array
    {
        AttemptService::ensureInProgress($attempt);

        $assessment = $attempt->assessment;
        if ($part->assessment_id !== $assessment->id || ! $part->audio_path) {
            throw new AttemptException('Audio tidak ditemukan.', 404);
        }

        self::ensurePartOpenForAudio($attempt, $part);

        if ($assessment->kind === Assessment::KIND_EXAM) {
            try {
                AssessmentPartAudioPlay::create([
                    'attempt_id' => $attempt->id,
                    'part_id' => $part->id,
                    'started_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new AttemptException('Audio sudah diputar.', 409);
            }
        }

        $expires = now()->addSeconds(($part->audio_duration_sec ?: self::FALLBACK_DURATION_SECONDS) + self::EXTRA_SECONDS);

        return [
            'url' => URL::temporarySignedRoute('student.assessment.part.audio.play', $expires, [
                'attempt' => $attempt,
                'part' => $part,
            ]),
            'expires_at' => $expires->utc()->toIso8601String(),
        ];
    }

    /**
     * Bundle dengan audio yang memang bagian dari assessment attempt ini (dicek lagi saat file diminta).
     */
    public static function canStream(AssessmentAttempt $attempt, AssessmentBundle $bundle): bool
    {
        if (! $bundle->audio_path) {
            return false;
        }

        $part = AttemptService::partOfBundle($attempt->assessment, $bundle->id);

        return $part !== null && ! $part->audio_path;
    }

    /**
     * Part dengan audio bersama yang memang bagian dari assessment attempt ini.
     */
    public static function canStreamPart(AssessmentAttempt $attempt, AssessmentPart $part): bool
    {
        return (bool) $part->audio_path && $part->assessment_id === $attempt->assessment_id;
    }

    /**
     * @throws AttemptException
     */
    private static function ensurePartOpenForAudio(AssessmentAttempt $attempt, AssessmentPart $part): void
    {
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
    }
}
