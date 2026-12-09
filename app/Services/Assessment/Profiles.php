<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use Illuminate\Support\Facades\DB;

/**
 * Membaca config/assessment_profiles.php dan membuat part bawaan untuk Assessment.
 */
class Profiles
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function profiles(): array
    {
        return config('assessment_profiles', []);
    }

    public static function find(string $key): ?array
    {
        return self::profiles()[$key] ?? null;
    }

    /**
     * Skala nilai satu section (menggabungkan section_ranges bila ada, mis. ITP Level 1 Reading 31-67).
     *
     * @param  array<string, mixed>  $scale
     * @return array<string, mixed>
     */
    public static function sectionScale(array $scale, string $section): array
    {
        return array_merge($scale, $scale['section_ranges'][$section] ?? []);
    }

    /**
     * Buat assessment_parts dari profil. Profil tanpa part (custom) atau tidak dikenal tidak membuat apa-apa.
     * Tidak menimpa part yang sudah ada. Untuk placement, menit mengikuti form (bukan menit bawaan profil).
     *
     * @param  array<string, int|null>  $partMinutes  section => menit (khusus placement)
     */
    public static function makeParts(Assessment $assessment, array $partMinutes = []): void
    {
        $parts = self::find((string) $assessment->profile_key)['parts'] ?? [];

        if ($parts === [] || $assessment->parts()->exists()) {
            return;
        }

        $isPlacement = $assessment->isPlacement();

        DB::transaction(function () use ($assessment, $parts, $isPlacement, $partMinutes) {
            foreach (array_values($parts) as $i => $part) {
                $minutes = $isPlacement
                    ? ($partMinutes[$part['section']] ?? null)
                    : $part['minutes'];

                $assessment->parts()->create([
                    'section' => $part['section'],
                    'title' => $part['title'],
                    'position' => $i + 1,
                    'time_limit_minutes' => $minutes,
                ]);
            }
        });
    }
}
