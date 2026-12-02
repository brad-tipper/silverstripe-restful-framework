<?php

namespace BradTipper\RestfulFramework\Tests\Dashboard;

use BradTipper\RestfulFramework\Dashboard\AppUsers;
use PHPUnit\Framework\TestCase;

class AppUsersTest extends TestCase
{
    public function testDaysAgoIsWholeDaysBeforeNow(): void
    {
        $now = strtotime('2026-12-08 12:30:00');
        $this->assertSame('2026-12-01 12:30:00', AppUsers::daysAgo(7, $now));
    }
}
