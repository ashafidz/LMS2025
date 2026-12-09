<?php

namespace Tests\Unit\Assessment;

use App\Services\Assessment\ScoreEstimator;
use PHPUnit\Framework\TestCase;

class ScoreEstimatorTest extends TestCase
{
    private const TABLE = [
        'listening' => [
            ['min' => 39, 'max' => 40, 'value' => '9.0'],
            ['min' => 30, 'max' => 38, 'value' => '7.0'],
            ['min' => 0, 'max' => 29, 'value' => '5.0'],
        ],
    ];

    public function test_section_without_table_is_null(): void
    {
        $result = ScoreEstimator::estimate(['reading' => ['points' => 30, 'max' => 40]], self::TABLE);

        $this->assertNull($result['reading']);
        $this->assertNull($result['overall']);
    }

    public function test_null_or_empty_conversion_gives_null(): void
    {
        $this->assertNull(ScoreEstimator::estimate(['listening' => ['points' => 40]], null)['listening']);
        $this->assertNull(ScoreEstimator::estimate(['listening' => ['points' => 40]], ['listening' => []])['listening']);
    }

    public function test_range_boundaries_are_inclusive(): void
    {
        $this->assertSame('9.0', ScoreEstimator::lookup(self::TABLE['listening'], 39));
        $this->assertSame('9.0', ScoreEstimator::lookup(self::TABLE['listening'], 40));
        $this->assertSame('7.0', ScoreEstimator::lookup(self::TABLE['listening'], 38));
        $this->assertSame('7.0', ScoreEstimator::lookup(self::TABLE['listening'], 30));
        $this->assertSame('5.0', ScoreEstimator::lookup(self::TABLE['listening'], 29));
        $this->assertNull(ScoreEstimator::lookup(self::TABLE['listening'], 41));
    }

    public function test_overall_rounding_follows_ielts_rule(): void
    {
        $this->assertSame('6.5', ScoreEstimator::ieltsOverall(['6.0', '6.5'])); // 6.25 -> 6.5
        $this->assertSame('7.0', ScoreEstimator::ieltsOverall(['6.5', '7.0'])); // 6.75 -> 7.0
        $this->assertSame('6.0', ScoreEstimator::ieltsOverall(['6.0', '6.0', '6.0', '6.0', '6.5'])); // 6.1 -> 6.0
        $this->assertNull(ScoreEstimator::ieltsOverall([]));
    }

    public function test_overall_is_null_when_a_section_has_no_band(): void
    {
        $conversion = self::TABLE + ['reading' => [['min' => 0, 'max' => 40, 'value' => '6.0']]];

        $result = ScoreEstimator::estimate([
            'listening' => ['points' => 32, 'max' => 40],
            'reading' => ['points' => 20, 'max' => 40],
            'writing' => ['points' => 0, 'max' => 0],
        ], $conversion);

        $this->assertSame('7.0', $result['listening']);
        $this->assertSame('6.0', $result['reading']);
        $this->assertNull($result['writing']);
        $this->assertNull($result['overall']);
    }

    public function test_overall_averages_all_sections(): void
    {
        $conversion = self::TABLE + ['reading' => [['min' => 0, 'max' => 40, 'value' => '6.0']]];

        $result = ScoreEstimator::estimate([
            'listening' => ['points' => 32, 'max' => 40],
            'reading' => ['points' => 20, 'max' => 40],
        ], $conversion);

        $this->assertSame('6.5', $result['overall']);
    }

    public function test_no_overall_without_ielts_rule(): void
    {
        $result = ScoreEstimator::estimate(['listening' => ['points' => 40]], self::TABLE, null);

        $this->assertSame('9.0', $result['listening']);
        $this->assertNull($result['overall']);
    }

    public function test_sum_overall_rule_sums_section_scores_for_toeic(): void
    {
        $conversion = [
            'listening' => [['min' => 0, 'max' => 100, 'value' => '450']],
            'reading' => [['min' => 0, 'max' => 100, 'value' => '420']],
        ];

        $result = ScoreEstimator::estimate([
            'listening' => ['points' => 85, 'max' => 100],
            'reading' => ['points' => 80, 'max' => 100],
        ], $conversion, ScoreEstimator::OVERALL_SUM);

        $this->assertSame('450', $result['listening']);
        $this->assertSame('420', $result['reading']);
        $this->assertSame('870', $result['overall']);
    }

    public function test_sum_overall_is_null_when_any_section_missing(): void
    {
        $conversion = [
            'listening' => [['min' => 0, 'max' => 100, 'value' => '450']],
        ];

        $result = ScoreEstimator::estimate([
            'listening' => ['points' => 85, 'max' => 100],
            'reading' => ['points' => 80, 'max' => 100],
        ], $conversion, ScoreEstimator::OVERALL_SUM);

        $this->assertSame('450', $result['listening']);
        $this->assertNull($result['reading']);
        $this->assertNull($result['overall']);
    }

    public function test_percent_mode_conversion_uses_percentage_of_max(): void
    {
        $conversion = [
            'listening' => [
                'mode' => 'percent',
                'rows' => [
                    ['min' => 0, 'max' => 39, 'value' => '4.5'],
                    ['min' => 40, 'max' => 69, 'value' => '6.0'],
                    ['min' => 70, 'max' => 100, 'value' => '7.5'],
                ],
            ],
            'reading' => [
                'mode' => 'percent',
                'rows' => [
                    ['min' => 0, 'max' => 39, 'value' => '4.5'],
                    ['min' => 40, 'max' => 69, 'value' => '6.0'],
                    ['min' => 70, 'max' => 100, 'value' => '7.5'],
                ],
            ],
        ];

        // 3/10 = 30% -> 4.5; 7/10 = 70% -> 7.5; overall IELTS avg = 6.0
        $result = ScoreEstimator::estimate([
            'listening' => ['points' => 3, 'max' => 10],
            'reading' => ['points' => 7, 'max' => 10],
        ], $conversion, ScoreEstimator::OVERALL_IELTS_AVERAGE);

        $this->assertSame('4.5', $result['listening']);
        $this->assertSame('7.5', $result['reading']);
        $this->assertSame('6.0', $result['overall']);

        // Boundary between integer percent ranges: 11/28 = 39.29% -> rounds to 39% -> 4.5
        $boundary = ScoreEstimator::estimate([
            'listening' => ['points' => 11, 'max' => 28],
        ], ['listening' => $conversion['listening']], null);
        $this->assertSame('4.5', $boundary['listening']);

        // Zero max -> null (never divide by zero)
        $zeroMax = ScoreEstimator::estimate([
            'listening' => ['points' => 0, 'max' => 0],
        ], ['listening' => $conversion['listening']], null);
        $this->assertNull($zeroMax['listening']);
    }
}
