<?php

namespace BradTipper\RestfulFramework\Tests\Support;

use BradTipper\RestfulFramework\Support\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** The RFC 6238 SHA-1 test secret, "12345678901234567890", in base32. */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /** @return array<string, array{int, string}> */
    public static function rfcVectors(): array
    {
        return [
            'time 59' => [59, '287082'],
            'time 1111111109' => [1111111109, '081804'],
            'time 1111111111' => [1111111111, '050471'],
            'time 1234567890' => [1234567890, '005924'],
            'time 2000000000' => [2000000000, '279037'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function testCodeMatchesRfcVectors(int $time, string $expected): void
    {
        $this->assertSame($expected, Totp::code(self::SECRET, $time));
    }

    public function testVerifyAcceptsAdjacentStepsOnly(): void
    {
        $time = 1234567890;
        $code = Totp::code(self::SECRET, $time);
        $this->assertTrue(Totp::verify(self::SECRET, $code, 1, $time));
        $this->assertTrue(Totp::verify(self::SECRET, $code, 1, $time + 30));
        $this->assertFalse(Totp::verify(self::SECRET, $code, 1, $time + 90));
    }

    public function testVerifyIgnoresWhitespaceAndRejectsMalformedCodes(): void
    {
        $time = 1234567890;
        $this->assertTrue(Totp::verify(self::SECRET, '005 924', 1, $time));
        $this->assertFalse(Totp::verify(self::SECRET, '12345', 1, $time));
        $this->assertFalse(Totp::verify(self::SECRET, 'abcdef', 1, $time));
    }

    public function testGeneratedSecretIsBase32(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', Totp::generateSecret());
    }
}
