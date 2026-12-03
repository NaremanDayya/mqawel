<?php

namespace Tests\Unit;

use App\Services\PhoneNumberMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberMatcherTest extends TestCase
{
    #[DataProvider('normalizationCases')]
    public function test_normalize(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumberMatcher::normalize($input));
    }

    public static function normalizationCases(): array
    {
        return [
            'plain digits' => ['970594302492', '970594302492'],
            'strips leading +' => ['+970594302492', '970594302492'],
            'strips leading 00' => ['00970594302492', '970594302492'],
            'strips spaces and dashes' => ['970 594-302-492', '970594302492'],
            'short local number unchanged' => ['99134449', '99134449'],
        ];
    }
}
