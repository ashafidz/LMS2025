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

    private function bundle(AssessmentPart $part, int $position, array $items, array $bundleState = []): AssessmentBundle
    {
        $bundle = AssessmentBundle::factory()->create($bundleState);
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

    public function test_start_number_of_parses_valid_integer_and_ignores_invalid(): void
    {
        $this->assertSame(6, Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => 6]])));
        $this->assertSame(12, Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => '12']])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => []])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => null]])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => '']])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => 0]])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => -5]])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => 'abc']])));
        $this->assertNull(Numbering::startNumberOf(new AssessmentBundle(['settings' => ['start_number' => true]])));
    }

    public function test_single_bundle_with_custom_start_number(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $bundle = $this->bundle($part, 1, [[], [], []], ['settings' => ['start_number' => 6]]);

        $map = Numbering::forAssessment($assessment->fresh());
        $items = $bundle->items()->get();

        $this->assertSame([6, 6], $map[$items[0]->id]);
        $this->assertSame([7, 7], $map[$items[1]->id]);
        $this->assertSame([8, 8], $map[$items[2]->id]);
        $this->assertSame([6, 6], Numbering::forItems($items, 6)[$items[0]->id]);
    }

    public function test_following_bundle_without_start_number_continues_from_previous(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $first = $this->bundle($part, 1, [[], [], []], ['settings' => ['start_number' => 6]]);
        $second = $this->bundle($part, 2, [[], []], ['settings' => ['start_number' => null]]);

        $map = Numbering::forAssessment($assessment->fresh());

        $this->assertSame([[6, 6], [7, 7], [8, 8]], array_map(fn ($i) => $map[$i->id], $first->items()->get()->all()));
        $this->assertSame([[9, 9], [10, 10]], array_map(fn ($i) => $map[$i->id], $second->items()->get()->all()));
    }

    public function test_following_bundle_with_custom_start_number_jumps_to_target(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $first = $this->bundle($part, 1, [[], [], []], ['settings' => ['start_number' => 6]]);
        $second = $this->bundle($part, 2, [[], [], []], ['settings' => ['start_number' => 17]]);

        $map = Numbering::forAssessment($assessment->fresh());

        $this->assertSame([[6, 6], [7, 7], [8, 8]], array_map(fn ($i) => $map[$i->id], $first->items()->get()->all()));
        $this->assertSame([[17, 17], [18, 18], [19, 19]], array_map(fn ($i) => $map[$i->id], $second->items()->get()->all()));
    }

    public function test_reset_across_parts_has_no_part_collisions(): void
    {
        $assessment = Assessment::factory()->create();
        $listening = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1, 'section' => 'listening']);
        $reading = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 2, 'section' => 'reading']);

        $b1 = $this->bundle($listening, 1, [[], [], [], [], []]);
        $b2 = $this->bundle($reading, 1, [[], [], []], ['settings' => ['start_number' => 1]]);

        $assessment = $assessment->fresh();
        $map = Numbering::forAssessment($assessment);

        $this->assertSame(
            [[1, 1], [2, 2], [3, 3], [4, 4], [5, 5]],
            array_map(fn ($i) => $map[$i->id], $b1->items()->get()->all()),
        );
        $this->assertSame(
            [[1, 1], [2, 2], [3, 3]],
            array_map(fn ($i) => $map[$i->id], $b2->items()->get()->all()),
        );
        $this->assertSame([], Numbering::partCollisions($assessment, $map));
    }

    public function test_multi_pick_with_custom_start_number_consumes_choose_range(): void
    {
        $assessment = Assessment::factory()->create();
        $part = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $bundle = $this->bundle($part, 1, [$this->multiPick(2), []], ['settings' => ['start_number' => 6]]);

        $map = Numbering::forAssessment($assessment->fresh());
        $items = $bundle->items()->get();

        $this->assertSame([6, 7], $map[$items[0]->id]);
        $this->assertSame([8, 8], $map[$items[1]->id]);
    }

    public function test_part_collisions_detects_overlaps_within_same_part_including_multi_pick(): void
    {
        $assessment = Assessment::factory()->create();
        $part1 = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 1]);
        $part2 = AssessmentPart::factory()->create(['assessment_id' => $assessment->id, 'position' => 2]);

        // Part 1: Bundle A = 1..5, Bundle B = 4-5 (multi_pick choose 2) dan 6 -> bentrok di 4 dan 5.
        $this->bundle($part1, 1, [[], [], [], [], []]);
        $this->bundle($part1, 2, [$this->multiPick(2), []], ['settings' => ['start_number' => 4]]);
        // Part 2: reset ke 1..2 -> tidak bentrok dengan Part 1.
        $this->bundle($part2, 1, [[], []], ['settings' => ['start_number' => 1]]);

        $assessment = $assessment->fresh();
        $map = Numbering::forAssessment($assessment);
        $collisions = Numbering::partCollisions($assessment, $map);

        $this->assertSame([$part1->id => [4, 5]], $collisions);
        $this->assertArrayNotHasKey($part2->id, $collisions);
    }
}
