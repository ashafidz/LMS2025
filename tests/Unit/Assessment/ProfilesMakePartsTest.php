<?php

namespace Tests\Unit\Assessment;

use App\Models\Assessment;
use App\Services\Assessment\Profiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilesMakePartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ielts_profile_creates_parts_in_order(): void
    {
        $assessment = Assessment::factory()->create(['profile_key' => 'ielts_academic']);

        Profiles::makeParts($assessment);

        $parts = $assessment->parts()->get();
        $this->assertSame(['listening', 'reading', 'writing'], $parts->pluck('section')->all());
        $this->assertSame([1, 2, 3], $parts->pluck('position')->all());
        $this->assertSame([30, 60, 60], $parts->pluck('time_limit_minutes')->all());
    }

    public function test_custom_and_unknown_profiles_create_nothing(): void
    {
        $custom = Assessment::factory()->create(['profile_key' => 'custom']);
        $unknown = Assessment::factory()->create(['profile_key' => 'tidak_ada']);

        Profiles::makeParts($custom);
        Profiles::makeParts($unknown);

        $this->assertSame(0, $custom->parts()->count());
        $this->assertSame(0, $unknown->parts()->count());
    }

    public function test_existing_parts_are_not_duplicated(): void
    {
        $assessment = Assessment::factory()->create(['profile_key' => 'ielts_general']);

        Profiles::makeParts($assessment);
        Profiles::makeParts($assessment);

        $this->assertSame(3, $assessment->parts()->count());
    }

    public function test_toefl_profiles_create_expected_parts(): void
    {
        $ibt = Assessment::factory()->create(['profile_key' => 'toefl_ibt']);
        Profiles::makeParts($ibt);
        $this->assertSame(
            [['reading', 'Reading', 1, 30], ['listening', 'Listening', 2, 29], ['writing', 'Writing', 3, 23]],
            $ibt->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );

        $l1 = Assessment::factory()->create(['profile_key' => 'toefl_itp_l1']);
        Profiles::makeParts($l1);
        $this->assertSame(
            [
                ['listening', 'Listening Comprehension', 1, 35],
                ['structure', 'Structure and Written Expression', 2, 25],
                ['reading', 'Reading Comprehension', 3, 55],
            ],
            $l1->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );

        $l2 = Assessment::factory()->create(['profile_key' => 'toefl_itp_l2']);
        Profiles::makeParts($l2);
        $this->assertSame(
            [
                ['listening', 'Listening Comprehension', 1, 22],
                ['structure', 'Structure and Written Expression', 2, 17],
                ['reading', 'Reading and Vocabulary', 3, 31],
            ],
            $l2->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );
    }

    public function test_toeic_profile_creates_two_parts_without_writing(): void
    {
        $toeic = Assessment::factory()->create(['profile_key' => 'toeic_lr']);
        Profiles::makeParts($toeic);

        $this->assertSame(
            [
                ['listening', 'Listening', 1, 45],
                ['reading', 'Reading', 2, 75],
            ],
            $toeic->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );
    }

    public function test_placement_uses_form_minutes_instead_of_profile_minutes(): void
    {
        $placement = Assessment::factory()->create([
            'profile_key' => 'toeic_lr',
            'kind' => Assessment::KIND_PLACEMENT,
        ]);

        Profiles::makeParts($placement, ['listening' => 10, 'reading' => 15]);

        $this->assertSame(
            [
                ['listening', 'Listening', 1, 10],
                ['reading', 'Reading', 2, 15],
            ],
            $placement->parts()->get()->map(fn ($p) => [$p->section, $p->title, $p->position, $p->time_limit_minutes])->all(),
        );
    }
}
