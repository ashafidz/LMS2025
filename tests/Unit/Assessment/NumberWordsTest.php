<?php

namespace Tests\Unit\Assessment;

use App\Services\Assessment\NumberWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NumberWordsTest extends TestCase
{
    public static function validWords(): array
    {
        return [
            ['zero', 0],
            ['seven', 7],
            ['nineteen', 19],
            ['twenty', 20],
            ['twenty-one', 21],
            ['twenty one', 21],
            ['ninety-nine', 99],
            ['one hundred', 100],
            ['four hundred and fifty', 450],
            ['four hundred fifty', 450],
            ['Four Hundred And Five', 405],
            ['one thousand', 1000],
            ['one thousand and five', 1005],
            ['two thousand three hundred and forty-five', 2345],
            ['one hundred and twenty thousand', 120000],
            ['nine hundred and ninety-nine thousand nine hundred and ninety-nine', 999999],
        ];
    }

    #[DataProvider('validWords')]
    public function test_words_to_number(string $words, int $number): void
    {
        $this->assertSame($number, NumberWords::toNumber($words));
    }

    public static function invalidWords(): array
    {
        return [[''], ['and'], ['hundred'], ['fifty hundred'], ['one two'], ['twenty twenty'], ['zero five'],
            ['one million'], ['four hundred and'], ['and fifty'], ['one thousand and two hundred'], ['colour'], ['450']];
    }

    #[DataProvider('invalidWords')]
    public function test_invalid_words_give_null(string $words): void
    {
        $this->assertNull(NumberWords::toNumber($words));
    }

    public function test_number_to_words_round_trips(): void
    {
        $this->assertSame('four hundred and fifty', NumberWords::toWords(450));
        $this->assertSame('twenty-one', NumberWords::toWords(21));
        $this->assertSame('one thousand and five', NumberWords::toWords(1005));
        $this->assertSame('zero', NumberWords::toWords(0));

        foreach ([0, 1, 13, 40, 99, 100, 101, 999, 1000, 1010, 12345, 100000, 999999] as $n) {
            $this->assertSame($n, NumberWords::toNumber(NumberWords::toWords($n)), (string) $n);
        }
    }

    public function test_out_of_range_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        NumberWords::toWords(1000000);
    }
}
