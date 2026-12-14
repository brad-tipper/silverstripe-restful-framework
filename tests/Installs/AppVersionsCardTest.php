<?php

namespace BradTipper\RestfulFramework\Tests\Installs;

use BradTipper\RestfulFramework\Installs\AppVersionsCard;
use PHPUnit\Framework\TestCase;

class AppVersionsCardTest extends TestCase
{
    public function testNewestVersionIsFirstAndSharesArePerPlatform(): void
    {
        $rows = AppVersionsCard::shares([
            self::row('ios', '1.9.0', '12', 19),
            self::row('android', '1.10.0', '7', 4),
            self::row('ios', '1.10.0', '9', 1),
            self::row('ios', '1.10.0', '15', 30),
        ]);

        $this->assertSame([
            'iOS 1.10.0 (15)' => '60% (30)',
            'iOS 1.10.0 (9)' => '2% (1)',
            'Android 1.10.0 (7)' => '100% (4)',
            'iOS 1.9.0 (12)' => '38% (19)',
        ], $rows);
    }

    public function testASmallShareIsNotShownAsZero(): void
    {
        $rows = AppVersionsCard::shares([self::row('ios', '2.0', '2', 1), self::row('ios', '1.0', '1', 999)]);

        $this->assertSame('<1% (1)', $rows['iOS 2.0 (2)']);
    }

    public function testNoDevicesGivesNoRows(): void
    {
        $this->assertSame([], AppVersionsCard::shares([]));
    }

    /** @return array<string, string|int> */
    private static function row(string $platform, string $version, string $build, int $devices): array
    {
        return ['Platform' => $platform, 'AppVersion' => $version, 'BuildNumber' => $build, 'Devices' => $devices];
    }
}
