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

        $ibtReading = Catalog::forExamSection('toefl_ibt', 'reading');
        $this->assertSame(
            ['toefl_ibt.reading.complete_the_words', 'toefl_ibt.reading.read_daily_life', 'toefl_ibt.reading.academic_passage'],
            array_keys($ibtReading),
        );
        $this->assertSame('letters', $ibtReading['toefl_ibt.reading.complete_the_words']['mechanism']);

        $ibtListening = Catalog::forExamSection('toefl_ibt', 'listening');
        $this->assertSame([
            'toefl_ibt.listening.choose_response',
            'toefl_ibt.listening.conversation',
            'toefl_ibt.listening.announcement',
            'toefl_ibt.listening.academic_talk',
        ], array_keys($ibtListening));

        $ibtWriting = Catalog::forExamSection('toefl_ibt', 'writing');
        $this->assertSame([
            'toefl_ibt.writing.build_a_sentence',
            'toefl_ibt.writing.email',
            'toefl_ibt.writing.academic_discussion',
        ], array_keys($ibtWriting));
        $this->assertSame('order', $ibtWriting['toefl_ibt.writing.build_a_sentence']['mechanism']);

        $itpListening = Catalog::forExamSection('toefl_itp', 'listening');
        $this->assertSame([
            'toefl_itp.listening.part_a',
            'toefl_itp.listening.part_b',
            'toefl_itp.listening.part_c',
        ], array_keys($itpListening));

        $itpStructure = Catalog::forExamSection('toefl_itp', 'structure');
        $this->assertSame([
            'toefl_itp.structure.structure',
            'toefl_itp.structure.written_expression',
        ], array_keys($itpStructure));
        $this->assertTrue($itpStructure['toefl_itp.structure.written_expression']['default_settings']['highlight_segments']);

        $itpReading = Catalog::forExamSection('toefl_itp', 'reading');
        $this->assertSame(['toefl_itp.reading.reading'], array_keys($itpReading));

        $toeicListening = Catalog::forExamSection('toeic', 'listening');
        $this->assertSame([
            'toeic.listening.photographs',
            'toeic.listening.question_response',
            'toeic.listening.conversations',
            'toeic.listening.talks',
        ], array_keys($toeicListening));
        $this->assertSame('audio_image', $toeicListening['toeic.listening.photographs']['stimulus']);
        $this->assertTrue($toeicListening['toeic.listening.photographs']['default_settings']['options_audio_only']);
        $this->assertSame(4, $toeicListening['toeic.listening.photographs']['default_settings']['expected_options']);
        $this->assertSame('audio', $toeicListening['toeic.listening.question_response']['stimulus']);
        $this->assertTrue($toeicListening['toeic.listening.question_response']['default_settings']['options_audio_only']);
        $this->assertSame(3, $toeicListening['toeic.listening.question_response']['default_settings']['expected_options']);

        $toeicReading = Catalog::forExamSection('toeic', 'reading');
        $this->assertSame([
            'toeic.reading.incomplete_sentences',
            'toeic.reading.text_completion',
            'toeic.reading.reading_comprehension',
        ], array_keys($toeicReading));
        foreach (array_merge($toeicListening, $toeicReading) as $row) {
            $this->assertSame('choice', $row['mechanism']);
        }
    }

    public function test_custom_exam_uses_every_type_of_the_section(): void
    {
        $expected = array_merge(
            array_keys(Catalog::forExamSection('ielts', 'reading')),
            array_keys(Catalog::forExamSection('toefl_ibt', 'reading')),
            array_keys(Catalog::forExamSection('toefl_itp', 'reading')),
            array_keys(Catalog::forExamSection('toeic', 'reading')),
        );
        $this->assertSame($expected, array_keys(Catalog::forExamSection('custom', 'reading')));
    }

    public function test_toeic_profile_matches_research_spec(): void
    {
        $toeic = Profiles::find('toeic_lr');
        $this->assertNotNull($toeic);
        $this->assertSame('toeic', $toeic['exam']);
        $this->assertSame('score', $toeic['score']['type']);
        $this->assertSame(5, $toeic['score']['min']);
        $this->assertSame(495, $toeic['score']['max']);
        $this->assertSame(5, $toeic['score']['step']);
        $this->assertSame('sum', $toeic['score']['overall']);
        $this->assertNull($toeic['writing_rubric']);
        $this->assertSame(
            [['listening', 45, 100], ['reading', 75, 100]],
            array_map(fn ($p) => [$p['section'], $p['minutes'], $p['questions']], $toeic['parts']),
        );
    }

    public function test_toefl_profiles_match_research_spec(): void
    {
        $ibt = Profiles::find('toefl_ibt');
        $this->assertNotNull($ibt);
        $this->assertSame('toefl_ibt', $ibt['exam']);
        $this->assertSame(1, $ibt['score']['min']);
        $this->assertSame(6, $ibt['score']['max']);
        $this->assertSame(0.5, $ibt['score']['step']);
        $this->assertSame(
            [['reading', 30, 50], ['listening', 29, 47], ['writing', 23, 12]],
            array_map(fn ($p) => [$p['section'], $p['minutes'], $p['questions']], $ibt['parts']),
        );

        $l1 = Profiles::find('toefl_itp_l1');
        $this->assertNotNull($l1);
        $this->assertSame('toefl_itp', $l1['exam']);
        $this->assertSame(31, $l1['score']['min']);
        $this->assertSame(68, $l1['score']['max']);
        $this->assertSame(67, $l1['score']['section_ranges']['reading']['max']);
        $this->assertSame(
            [['listening', 35, 50], ['structure', 25, 40], ['reading', 55, 50]],
            array_map(fn ($p) => [$p['section'], $p['minutes'], $p['questions']], $l1['parts']),
        );

        $l2 = Profiles::find('toefl_itp_l2');
        $this->assertNotNull($l2);
        $this->assertSame('toefl_itp', $l2['exam']);
        $this->assertSame(20, $l2['score']['min']);
        $this->assertSame(50, $l2['score']['max']);
        $this->assertSame(
            [['listening', 22, 30], ['structure', 17, 25], ['reading', 31, 40]],
            array_map(fn ($p) => [$p['section'], $p['minutes'], $p['questions']], $l2['parts']),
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
