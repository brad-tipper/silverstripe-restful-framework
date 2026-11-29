<?php

namespace BradTipper\RestfulFramework\Tests\Notify;

use BradTipper\RestfulFramework\Notify\Notifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InAppPathTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function urls(): array
    {
        return [
            'root' => ['/', '/'],
            'screen' => ['/support/abc', '/support/abc'],
            'query' => ['/invitations?token=a%20b', '/invitations?token=a%20b'],
            'trimmed' => ['  /subscription ', '/subscription'],
            'absolute' => ['https://evil.example/x', ''],
            'protocol relative' => ['//evil.example', ''],
            'backslash host' => ['/\\evil.example', ''],
            'script' => ['javascript:alert(1)', ''],
            'relative' => ['support', ''],
            'space inside' => ['/a b', ''],
            'too long' => ['/' . str_repeat('a', 255), ''],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('urls')]
    public function testKeepsOnlyInAppPaths(string $input, string $expected): void
    {
        $this->assertSame($expected, Notifier::inAppPath($input));
    }
}
