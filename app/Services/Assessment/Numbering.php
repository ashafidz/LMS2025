<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;

/**
 * Nomor soal satu assessment, dihitung saat tampil (tidak disimpan).
 *
 * Aturan:
 * - Urutan: part.position, lalu posisi bundle di part (pivot position), lalu item.position.
 * - Bundle boleh mengatur `settings.start_number` (>= 1) untuk memulai nomor dari angka tertentu;
 *   bila kosong, penomoran melanjutkan counter terakhir.
 * - Butir multi_pick memakai nomor sebanyak `choose` (gaya IELTS: "Questions 21-22" untuk choose 2).
 *   Butir lain (termasuk writing) memakai satu nomor.
 * - Bundle dan butir yang di-soft-delete tidak ikut dan tidak memakan nomor.
 * - Bundle yang sama di dua part: butirnya hanya dinomori pada kemunculan pertama (map dikunci item_id).
 */
class Numbering
{
    /**
     * Nomor awal kustom milik bundle (`settings.start_number`), atau null bila kosong/tidak valid.
     */
    public static function startNumberOf(AssessmentBundle $bundle): ?int
    {
        $raw = $bundle->settings['start_number'] ?? null;

        if (is_int($raw)) {
            return $raw >= 1 ? $raw : null;
        }

        if (is_string($raw) && ctype_digit($raw)) {
            $value = (int) $raw;

            return $value >= 1 ? $value : null;
        }

        return null;
    }

    /**
     * @return array<int, array{0: int, 1: int}> item_id => [start, end]
     */
    public static function forAssessment(Assessment $assessment): array
    {
        $assessment->loadMissing('parts.bundles.items');

        $map = [];
        $next = 1;

        foreach ($assessment->parts as $part) {
            foreach ($part->bundles as $bundle) {
                $unseen = [];
                foreach ($bundle->items as $item) {
                    if (! isset($map[$item->id])) {
                        $unseen[] = $item;
                    }
                }

                if ($unseen === []) {
                    continue;
                }

                $start = self::startNumberOf($bundle);
                if ($start !== null) {
                    $next = $start;
                }

                foreach ($unseen as $item) {
                    if (isset($map[$item->id])) {
                        continue;
                    }

                    $span = self::span($item);
                    $map[$item->id] = [$next, $next + $span - 1];
                    $next += $span;
                }
            }
        }

        return $map;
    }

    /**
     * Nomor untuk butir yang sudah berurutan.
     *
     * @param  iterable<AssessmentItem>  $items
     * @return array<int, array{0: int, 1: int}>
     */
    public static function forItems(iterable $items, int $startAt = 1): array
    {
        $map = [];
        $next = max(1, $startAt);

        foreach ($items as $item) {
            if (isset($map[$item->id])) {
                continue;
            }

            $span = self::span($item);
            $map[$item->id] = [$next, $next + $span - 1];
            $next += $span;
        }

        return $map;
    }

    /**
     * Daftar nomor soal yang dipakai lebih dari satu item di dalam Part yang sama.
     *
     * @param  array<int, array{0: int, 1: int}>  $numbers
     * @return array<int, list<int>> part_id => daftar nomor kembar terurut naik, unik
     */
    public static function partCollisions(Assessment $assessment, array $numbers): array
    {
        $assessment->loadMissing('parts.bundles.items');

        $collisions = [];

        foreach ($assessment->parts as $part) {
            $counts = [];
            $seenItems = [];

            foreach ($part->bundles as $bundle) {
                foreach ($bundle->items as $item) {
                    if (isset($seenItems[$item->id])) {
                        continue;
                    }
                    $seenItems[$item->id] = true;

                    $range = $numbers[$item->id] ?? null;
                    if ($range === null) {
                        continue;
                    }

                    for ($n = $range[0]; $n <= $range[1]; $n++) {
                        $counts[$n] = ($counts[$n] ?? 0) + 1;
                    }
                }
            }

            $dupes = [];
            foreach ($counts as $number => $count) {
                if ($count > 1) {
                    $dupes[] = $number;
                }
            }

            if ($dupes !== []) {
                sort($dupes, SORT_NUMERIC);
                $collisions[$part->id] = $dupes;
            }
        }

        return $collisions;
    }

    public static function span(AssessmentItem $item): int
    {
        if ($item->mechanism !== AssessmentItem::MECHANISM_MULTI_PICK) {
            return 1;
        }

        return max(1, (int) ($item->answer['choose'] ?? 1));
    }
}
