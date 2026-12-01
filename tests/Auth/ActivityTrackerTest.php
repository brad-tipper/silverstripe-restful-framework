<?php

namespace BradTipper\RestfulFramework\Tests\Auth;

use BradTipper\RestfulFramework\Auth\ActivityTracker;
use PHPUnit\Framework\TestCase;

class ActivityTrackerTest extends TestCase
{
    public function testIsDue(): void
    {
        $now = '2026-12-01 12:00:00';
        $this->assertTrue(ActivityTracker::isDue(null, $now, 300));
        $this->assertTrue(ActivityTracker::isDue('', $now, 300));
        $this->assertFalse(ActivityTracker::isDue('2026-12-01 11:55:01', $now, 300));
        $this->assertTrue(ActivityTracker::isDue('2026-12-01 11:55:00', $now, 300));
    }
}
