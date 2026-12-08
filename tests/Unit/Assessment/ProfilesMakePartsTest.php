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
}
