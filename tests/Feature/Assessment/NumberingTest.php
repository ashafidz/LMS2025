<?php

namespace Tests\Feature\Assessment;

use App\Models\Assessment;
use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Models\AssessmentPart;
use App\Services\Assessment\Numbering;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NumberingTest extends TestCase
{
    use RefreshDatabase;

    private function bundle(AssessmentPart $part, int $position, array $items): AssessmentBundle
    {
        $bundle = AssessmentBundle::factory()->create();
        $part->bundles()->attach($bundle->id, ['position' => $position]);

        foreach ($items as $i => $state) {
            AssessmentItem::factory()->create(array_merge(['bundle_id' => $bundle->id, 'position' => $i + 1], $state));
        }

        return $bundle;
    }

    private function multiPick(int $choose): array
    {
        $correct = array_slice(['A', 'B', 'C', 'D'], 0, $choose);

        return ['mechanism' => 'multi_pick', 'answer' => ['correct' => $correct, 'choose' => $choose], 'points' => $choose];
    }

    public function test_numbers_follow_part_pivot_and_item_position_and_multi_pick_uses_choose(): void
    {
        $assessment = Assessment::factory()->create();
        // Part dibuat terbalik agar urutan harus mengikuti position, bukan id.
        $part2 = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 2]);
        $part1 = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);

        $later = $this->bundle($part1, 2, [[], []]);
        $first = $this->bundle($part1, 1, [[], $this->multiPick(2), []]);
        $inPart2 = $this->bundle($part2, 1, [[]]);

        $firstItems = $first->items()->get();
        $map = Numbering::forAssessment($assessment->fresh());

        $this->assertSame([1, 1], $map[$firstItems[0]->id]);
        $this->assertSame([2, 3], $map[$firstItems[1]->id], 'multi_pick choose 2 = dua nomor');
        $this->assertSame([4, 4], $map[$firstItems[2]->id]);
        $this->assertSame([[5, 5], [6, 6]], array_map(fn ($i) => $map[$i->id], $later->items()->get()->all()));
        $this->assertSame([7, 7], $map[$inPart2->items()->first()->id]);
        $this->assertCount(6, $map, '6 butir, nomor terakhir 7');
    }

    public function test_item_position_wins_over_insert_order(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $bundle = $this->bundle($part, 1, [['position' => 2], ['position' => 1]]);
        [$second, $first] = AssessmentItem::where('bundle_id', $bundle->id)->orderBy('id')->get()->all();

        $map = Numbering::forAssessment($assessment);

        $this->assertSame([1, 1], $map[$first->id]);
        $this->assertSame([2, 2], $map[$second->id]);
    }

    public function test_soft_deleted_bundle_and_item_are_skipped(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);

        $gone = $this->bundle($part, 1, [[], []]);
        $kept = $this->bundle($part, 2, [[], [], []]);
        $goneItemIds = $gone->items()->pluck('id')->all();
        $gone->delete();
        $keptItems = $kept->items()->get();
        $keptItems[1]->delete();

        $map = Numbering::forAssessment($assessment);

        foreach ($goneItemIds as $id) {
            $this->assertArrayNotHasKey($id, $map);
        }
        $this->assertArrayNotHasKey($keptItems[1]->id, $map);
        $this->assertSame([1, 1], $map[$keptItems[0]->id]);
        $this->assertSame([2, 2], $map[$keptItems[2]->id]);
    }

    public function test_empty_assessment_gives_empty_map(): void
    {
        $this->assertSame([], Numbering::forAssessment(Assessment::factory()->create()));
    }
}
