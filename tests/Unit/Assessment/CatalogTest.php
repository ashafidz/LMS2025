<?php

namespace Tests\Unit\Assessment;

use App\Services\Assessment\Catalog;
use App\Services\Assessment\Profiles;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    private const REQUIRED_KEYS = [
        'exam', 'sections', 'name', 'mechanism', 'stimulus',
        'description', 'default_instructions', 'default_settings', 'source_url',
    ];

    public function test_every_catalog_row_has_required_keys_and_valid_values(): void
    {
        $rows = Catalog::all();
        $this->assertNotEmpty($rows);

        foreach ($rows as $key => $row) {
            foreach (self::REQUIRED_KEYS as $required) {
                $this->assertArrayHasKey($required, $row, "{$key} tanpa {$required}");
            }

            $this->assertContains($row['mechanism'], Catalog::MECHANISMS, "{$key}: mechanism tidak valid");
            $this->assertContains($row['stimulus'], Catalog::STIMULI, "{$key}: stimulus tidak valid");
            $this->assertIsArray($row['sections']);
            $this->assertNotEmpty($row['sections']);
            $this->assertIsArray($row['default_settings']);
            $this->assertStringStartsWith('https://', $row['source_url']);
            $this->assertLessThanOrEqual(80, strlen($key), "{$key}: lebih dari catalog_key string(80)");
            $this->assertStringStartsWith($row['exam'].'.', $key);

            if (isset($row['variants'])) {
                $this->assertEmpty(array_diff($row['variants'], ['academic', 'general']), "{$key}: variant tidak dikenal");
            }
        }
    }

    public function test_catalog_text_is_ascii(): void
    {
        $this->assertSame(1, preg_match('/^[\x00-\x7F]*$/', file_get_contents(config_path('assessment_catalog.php'))));
        $this->assertSame(1, preg_match('/^[\x00-\x7F]*$/', file_get_contents(config_path('assessment_profiles.php'))));
    }

    public function test_find_returns_row_with_key_or_null(): void
    {
        $row = Catalog::find('ielts.reading.matching_headings');

        $this->assertSame('ielts.reading.matching_headings', $row['key']);
        $this->assertSame('match', $row['mechanism']);
        $this->assertFalse($row['default_settings']['options_reusable']);
        $this->assertNull(Catalog::find('ielts.reading.tidak_ada'));
    }

    public function test_for_exam_section_filters_exam_section_and_variant(): void
    {
        $listening = Catalog::forExamSection('ielts', 'listening');
        $this->assertNotEmpty($listening);
        foreach ($listening as $row) {
            $this->assertContains('listening', $row['sections']);
        }

        $general = Catalog::forExamSection('ielts', 'reading', 'general');
        $this->assertArrayNotHasKey('ielts.reading.yes_no_not_given', $general);
        $this->assertArrayNotHasKey('ielts.reading.matching_sentence_endings', $general);
        $this->assertArrayHasKey('ielts.reading.true_false_not_given', $general);

        $academic = Catalog::forExamSection('ielts', 'reading', 'academic');
        $this->assertArrayHasKey('ielts.reading.yes_no_not_given', $academic);

        $writingGeneral = Catalog::forExamSection('ielts', 'writing', 'general');
        $this->assertSame(['ielts.writing.task1_general', 'ielts.writing.task2'], array_keys($writingGeneral));

        $this->assertSame([], Catalog::forExamSection('toefl_ibt', 'reading'));
    }

    public function test_custom_exam_uses_every_type_of_the_section(): void
    {
        $this->assertSame(
            array_keys(Catalog::forExamSection('ielts', 'reading')),
            array_keys(Catalog::forExamSection('custom', 'reading')),
        );
    }

    public function test_every_profile_part_uses_a_catalog_section(): void
    {
        $sections = Catalog::sections();

        foreach (Profiles::profiles() as $key => $profile) {
            foreach (['label', 'exam', 'parts', 'score'] as $required) {
                $this->assertArrayHasKey($required, $profile, "{$key} tanpa {$required}");
            }
            $this->assertLessThanOrEqual(40, strlen($key), "{$key}: lebih dari profile_key string(40)");

            foreach ($profile['parts'] as $part) {
                $this->assertContains($part['section'], $sections, "{$key}: section {$part['section']} tidak ada di katalog");
                $this->assertArrayHasKey('title', $part);
                $this->assertArrayHasKey('minutes', $part);
            }
        }

        $this->assertSame([], Profiles::find('custom')['parts']);
        $this->assertNull(Profiles::find('custom')['score']);
    }
}
