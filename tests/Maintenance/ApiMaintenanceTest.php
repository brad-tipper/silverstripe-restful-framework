<?php

namespace BradTipper\RestfulFramework\Tests\Maintenance;

use BradTipper\MaintenanceMode\Audience;
use BradTipper\RestfulFramework\Maintenance\ApiMaintenance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApiMaintenanceTest extends TestCase
{
    /** @return array<string, array{Audience, bool, bool}> audience, administrator, refused */
    public static function signIns(): array
    {
        return [
            'everyone refuses a member' => [Audience::Everyone, false, true],
            'everyone refuses an administrator' => [Audience::Everyone, true, true],
            'signed-out refuses sign-in, which is how a signed-out person gets in' => [Audience::SignedOut, false, true],
            'signed-in refuses sign-in' => [Audience::SignedIn, false, true],
            'non-admins refuses a member' => [Audience::NonAdmins, false, true],
            'non-admins lets an administrator in' => [Audience::NonAdmins, true, false],
        ];
    }

    #[DataProvider('signIns')]
    public function testRefusesSignIn(Audience $audience, bool $admin, bool $refused): void
    {
        $this->assertSame($refused, ApiMaintenance::refusesSignIn($audience, $admin));
    }
}
