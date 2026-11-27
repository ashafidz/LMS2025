<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteSettingLogoTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'site_name' => 'Ruang Studi Test',
            'vat_percentage' => 11,
            'transaction_fee_fixed' => 2000,
            'transaction_fee_percentage' => 1.5,
            'points_for_article' => 5,
            'points_for_video' => 5,
            'points_for_document' => 5,
            'points_for_quiz' => 10,
            'points_for_assignment' => 15,
            'points_for_polling' => 2,
            'points_for_wordcloud' => 2,
            'point_to_diamond_rate' => 100,
            'diamonds_for_purchase' => 100,
            'impersonation_minutes' => 30,
        ], $overrides);
    }

    public function test_svg_logo_is_rejected(): void
    {
        Storage::fake('public');
        $svg = UploadedFile::fake()->createWithContent(
            'logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->actingAs($this->makeSuperadmin())
            ->withSession(['active_role' => 'superadmin'])
            ->from(route('superadmin.settings.edit'))
            ->put(route('superadmin.settings.update'), $this->payload(['logo' => $svg]))
            ->assertRedirect(route('superadmin.settings.edit'))
            ->assertSessionHasErrors('logo');

        $this->assertSame([], Storage::disk('public')->allFiles('logos'));
    }

    public function test_png_logo_is_still_accepted(): void
    {
        Storage::fake('public');

        $this->actingAs($this->makeSuperadmin())
            ->withSession(['active_role' => 'superadmin'])
            ->put(route('superadmin.settings.update'), $this->payload([
                'logo' => UploadedFile::fake()->image('logo.png', 200, 60),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertCount(1, Storage::disk('public')->allFiles('logos'));
    }
}
