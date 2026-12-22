<?php

namespace Tests\Unit\Support;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneNumberTest extends TestCase {
    public static function numbers(): array {
        return [
            ['0831-123456', '+49 831 123456'],
            ['(0831) 123456', '+49 831 123456'],
            ['0831/12 34 56', '+49 831 123456'],
            ['+49 (0)541 987712', '+49 541 987712'],
            ['+49 0 831 123456', '+49 831 123456'],
            ['0049 89 123456', '+49 89 123456'],
            ['49 89 215 55 35 99', '+49 89 215553599'],
            ['01724055066', '+49 172 4055066'],
            ['03012345678', '+49 30 12345678'],
            ['08321123456', '+49 8321 123456'],
            ['0911 / 12 34 56-0', '+49 911 1234560'],
            ['+49 831 123456', '+49 831 123456'],
            ['+43 1 234567', '+43 1 234567'],
            ['0041 44 123 45 67', '+41 44 1234567'],
            ['123456', '123456'],
            ['E-Mail', 'E-Mail'],
        ];
    }

    #[DataProvider('numbers')]
    public function test_normalize(string $raw, string $expected): void {
        $this->assertSame($expected, PhoneNumber::normalize($raw));
    }

    public function test_normalized_numbers_are_recognized(): void {
        $this->assertTrue(PhoneNumber::isNormalized('+49 831 123456'));
        $this->assertTrue(PhoneNumber::isNormalized('+43 1234567'));
        $this->assertFalse(PhoneNumber::isNormalized('+49 (0)831 123456'));
        $this->assertFalse(PhoneNumber::isNormalized('0831-123456'));
    }
}
