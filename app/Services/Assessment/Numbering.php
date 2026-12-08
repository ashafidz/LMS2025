<?php

namespace App\Services\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentItem;

/**
 * Nomor soal satu assessment, dihitung saat tampil (tidak disimpan).
 *
 * Aturan:
 * - Urutan: part.position, lalu posisi bundle di part (pivot position), lalu item.position.
 * - Butir multi_pick memakai nomor sebanyak `choose` (gaya IELTS: "Questions 21-22" untuk choose 2).
 *   Butir lain (termasuk writing) memakai satu nomor.
 * - Bundle dan butir yang di-soft-delete tidak ikut dan tidak memakan nomor.
 * - Bundle yang sama di dua part: butirnya hanya dinomori pada kemunculan pertama (map dikunci item_id).
 */
class Numbering
{
    /**
     * @return array<int, array{0: int, 1: int}> item_id => [start, end]
     */
    public static function forAssessment(Assessment $assessment): array
    {
        $assessment->loadMissing('parts.bundles.items');

        $items = [];
        foreach ($assessment->parts as $part) {
            foreach ($part->bundles as $bundle) {
                foreach ($bundle->items as $item) {
                    $items[] = $item;
                }
            }
        }

        return self::forItems($items);
    }

    /**
     * Nomor untuk butir yang sudah berurutan.
     *
     * @param  iterable<AssessmentItem>  $items
     * @return array<int, array{0: int, 1: int}>
     */
    public static function forItems(iterable $items): array
    {
        $map = [];
        $next = 1;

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

    public static function span(AssessmentItem $item): int
    {
        if ($item->mechanism !== AssessmentItem::MECHANISM_MULTI_PICK) {
            return 1;
        }

        return max(1, (int) ($item->answer['choose'] ?? 1));
    }
}
