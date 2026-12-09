<?php

namespace Tests\Unit\Assessment;

use App\Models\AssessmentBundle;
use App\Models\AssessmentItem;
use App\Services\Assessment\Grader;
use App\Services\Assessment\GradeResult;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Grader murni: model dibuat di memori, tanpa DB.
 */
class GraderTest extends TestCase
{
    private function item(string $mechanism, array $answer, ?array $options = null, float $points = 1): AssessmentItem
    {
        return new AssessmentItem(compact('mechanism', 'answer', 'options', 'points'));
    }

    private function letters(string ...$letters): array
    {
        return array_map(fn ($l) => ['letter' => $l, 'text' => 'opsi '.$l], $letters);
    }

    private function grade(AssessmentItem $item, mixed $response, ?AssessmentBundle $bundle = null): GradeResult
    {
        return Grader::grade($item, $bundle ?? new AssessmentBundle, $response);
    }

    private function fill(array $keys, ?int $maxWords = null): AssessmentItem
    {
        return $this->item('fill', ['keys' => $keys, 'max_words' => $maxWords]);
    }

    // ---------- fill ----------

    public function test_fill_normalizes_case_space_and_trailing_punctuation(): void
    {
        $result = $this->grade($this->fill(['the cat']), '  THE   CAT. ');
        $this->assertSame([1.0, 1.0, true], [$result->points, $result->max, $result->isCorrect]);
    }

    public function test_fill_hyphenated_word_counts_as_one(): void
    {
        $this->assertTrue($this->grade($this->fill(['well-known'], 1), 'Well-known')->isCorrect);
        $this->assertFalse($this->grade($this->fill(['well known'], 1), 'well known')->isCorrect);
    }

    public function test_fill_over_max_words_is_wrong_even_if_key_matches(): void
    {
        $this->assertFalse($this->grade($this->fill(['red brick house'], 2), 'red brick house')->isCorrect);
        $this->assertTrue($this->grade($this->fill(['red brick house'], 3), 'red brick house')->isCorrect);
    }

    public function test_fill_max_words_falls_back_to_bundle_settings(): void
    {
        $bundle = new AssessmentBundle(['settings' => ['max_words' => 1]]);
        $item = $this->item('fill', ['keys' => ['big house']]);

        $this->assertFalse($this->grade($item, 'big house', $bundle)->isCorrect);
    }

    public function test_fill_misspelling_is_wrong(): void
    {
        $this->assertFalse($this->grade($this->fill(['library']), 'libary')->isCorrect);
    }

    public function test_fill_british_spelling_only_when_listed(): void
    {
        $this->assertFalse($this->grade($this->fill(['color']), 'colour')->isCorrect);
        $this->assertTrue($this->grade($this->fill(['color', 'colour']), 'colour')->isCorrect);
    }

    public function test_fill_number_words_match_digits_both_ways(): void
    {
        $this->assertTrue($this->grade($this->fill(['450']), 'four hundred and fifty')->isCorrect);
        $this->assertTrue($this->grade($this->fill(['four hundred and fifty']), '450')->isCorrect);
        $this->assertTrue($this->grade($this->fill(['21']), 'Twenty-one')->isCorrect);
        $this->assertTrue($this->grade($this->fill(['1,000']), '1000')->isCorrect);
        $this->assertFalse($this->grade($this->fill(['450']), 'four hundred and fifteen')->isCorrect);
    }

    public function test_fill_number_words_still_obey_max_words(): void
    {
        $this->assertFalse($this->grade($this->fill(['450'], 2), 'four hundred and fifty')->isCorrect);
    }

    public function test_fill_invalid_response_scores_zero(): void
    {
        $item = $this->fill(['london']);

        foreach ([null, '', '   ', ['london'], 1.5, true] as $response) {
            $result = $this->grade($item, $response);
            $this->assertSame(0.0, $result->points);
            $this->assertFalse($result->isCorrect);
        }
    }

    // ---------- choice ----------

    public function test_choice_same_letter_is_full_points(): void
    {
        $item = $this->item('choice', ['correct' => 'B'], $this->letters('A', 'B', 'C'));

        $this->assertSame(1.0, $this->grade($item, 'B')->points);
        $this->assertSame(0.0, $this->grade($item, 'A')->points);
    }

    public function test_choice_invalid_response_scores_zero(): void
    {
        $item = $this->item('choice', ['correct' => 'B'], $this->letters('A', 'B', 'C'));

        foreach ([null, ['B'], 'D', 'b', 2, ''] as $response) {
            $this->assertSame(0.0, $this->grade($item, $response)->points, json_encode($response));
        }
    }

    // ---------- multi_pick ----------

    private function multi(): AssessmentItem
    {
        return $this->item('multi_pick', ['correct' => ['A', 'D', 'E'], 'choose' => 3], $this->letters('A', 'B', 'C', 'D', 'E', 'F'), 3);
    }

    public function test_multi_pick_order_does_not_matter(): void
    {
        $ade = $this->grade($this->multi(), ['A', 'D', 'E']);
        $dea = $this->grade($this->multi(), ['D', 'E', 'A']);

        $this->assertEquals($ade, $dea);
        $this->assertSame([3.0, 3.0, true], [$ade->points, $ade->max, $ade->isCorrect]);
    }

    public function test_multi_pick_partial_gets_one_point_per_correct_letter(): void
    {
        $result = $this->grade($this->multi(), ['A', 'D']);
        $this->assertSame([2.0, 3.0, false], [$result->points, $result->max, $result->isCorrect]);

        $this->assertSame(1.0, $this->grade($this->multi(), ['A', 'B', 'C'])->points);
    }

    public function test_multi_pick_more_than_choose_is_zero(): void
    {
        $this->assertSame(0.0, $this->grade($this->multi(), ['A', 'D', 'E', 'F'])->points);
    }

    public function test_multi_pick_invalid_response_scores_zero(): void
    {
        foreach ([null, 'A', ['A', 'Z'], ['A', 1], []] as $response) {
            $this->assertSame(0.0, $this->grade($this->multi(), $response)->points, json_encode($response));
        }
    }

    // ---------- match ----------

    public function test_match_compares_letter_from_bundle_pool(): void
    {
        $bundle = new AssessmentBundle(['pool' => $this->letters('A', 'B', 'C', 'D')]);
        $item = $this->item('match', ['correct' => 'C']);

        $this->assertTrue($this->grade($item, 'C', $bundle)->isCorrect);
        $this->assertFalse($this->grade($item, 'A', $bundle)->isCorrect);
        $this->assertSame(0.0, $this->grade($item, 'E', $bundle)->points);
        $this->assertSame(0.0, $this->grade($item, ['C'], $bundle)->points);
    }

    // ---------- writing, letters, order ----------

    public function test_writing_is_not_graded_here(): void
    {
        $result = $this->grade($this->item('writing', [], null, 0), 'An essay.');

        $this->assertNull($result->points);
        $this->assertNull($result->isCorrect);
    }

    public function test_letters_matches_complete_word_case_insensitively(): void
    {
        $item = $this->item('letters', ['word' => 'environment', 'shown_prefix' => 'envi']);

        $ok = $this->grade($item, 'environment');
        $this->assertSame([1.0, 1.0, true], [$ok->points, $ok->max, $ok->isCorrect]);
        $this->assertTrue($this->grade($item, '  ENVIRONMENT  ')->isCorrect);
        $this->assertTrue($this->grade($item, 'EnViRoNmEnT')->isCorrect);

        $wrong = $this->grade($item, 'enviroment');
        $this->assertSame([0.0, 1.0, false], [$wrong->points, $wrong->max, $wrong->isCorrect]);
        $this->assertFalse($this->grade($item, 'ronment')->isCorrect);
    }

    public function test_letters_invalid_response_scores_zero(): void
    {
        $item = $this->item('letters', ['word' => 'climate', 'shown_prefix' => 'cli']);

        foreach ([null, '', '   ', ['climate'], 123, true] as $response) {
            $result = $this->grade($item, $response);
            $this->assertSame(0.0, $result->points, json_encode($response));
            $this->assertFalse($result->isCorrect);
        }
    }

    public function test_order_requires_exact_sequence(): void
    {
        $item = $this->item(
            'order',
            ['sequence' => ['I', 'had to', 'visit', 'the doctor']],
            ['I', 'had to', 'visit', 'the doctor', 'was'],
        );

        $ok = $this->grade($item, ['I', 'had to', 'visit', 'the doctor']);
        $this->assertSame([1.0, 1.0, true], [$ok->points, $ok->max, $ok->isCorrect]);

        $this->assertFalse($this->grade($item, ['I', 'visit', 'had to', 'the doctor'])->isCorrect);
        $this->assertFalse($this->grade($item, ['I', 'had to', 'visit', 'the doctor', 'was'])->isCorrect);
        $this->assertFalse($this->grade($item, ['I', 'had to', 'visit'])->isCorrect);
        $this->assertFalse($this->grade($item, ['i', 'had to', 'visit', 'the doctor'])->isCorrect);
    }

    public function test_order_invalid_response_scores_zero(): void
    {
        $item = $this->item('order', ['sequence' => ['We', 'left', 'early']], ['We', 'left', 'early']);

        foreach ([null, '', 'We left early', [], ['We', 123, 'early'], true] as $response) {
            $result = $this->grade($item, $response);
            $this->assertSame(0.0, $result->points, json_encode($response));
            $this->assertFalse($result->isCorrect);
        }
    }

    public function test_unknown_mechanism_throws_logic_exception(): void
    {
        $this->expectException(LogicException::class);
        $this->grade($this->item('unknown_mech', []), 'x');
    }
}
