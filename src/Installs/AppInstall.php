<?php

namespace BradTipper\RestfulFramework\Installs;

use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/**
 * The version of the native app installed on one device. Written through `PUT /api/v1/app-installs`
 * (AppInstallsController): one row per device, owned by whoever signed in on it last. Not
 * delta-synced; removed with the account.
 *
 * @property string $DeviceID
 * @property string $Platform
 * @property string $OSVersion
 * @property string $AppVersion
 * @property string $BuildNumber
 * @property string $UpdateID
 * @property string $UpdatePublishedAt
 * @property string $LastSeenAt
 * @property int $OwnerID
 */
class AppInstall extends DataObject
{
    public const PLATFORMS = ['ios', 'android'];

    private static string $table_name = 'AppInstall';

    private static string $singular_name = 'Device';

    private static string $plural_name = 'Devices';

    private static array $db = [
        'DeviceID' => 'Varchar(64)',
        'Platform' => "Enum('ios,android','ios')",
        'OSVersion' => 'Varchar(32)',
        'AppVersion' => 'Varchar(32)',
        'BuildNumber' => 'Varchar(32)',
        // The over-the-air update it is running. Empty when it runs the code the build shipped with.
        'UpdateID' => 'Varchar(64)',
        'UpdatePublishedAt' => 'Datetime',
        'LastSeenAt' => 'Datetime',
    ];

    private static array $has_one = [
        'Owner' => Member::class,
    ];

    private static array $indexes = [
        'DeviceID' => ['type' => 'unique', 'columns' => ['DeviceID']],
        'LastSeenAt' => true,
    ];

    private static array $summary_fields = [
        'Platform' => 'Platform',
        'OSVersion' => 'OS',
        'AppVersion' => 'Version',
        'BuildNumber' => 'Build',
        'UpdatePublishedAt' => 'Update published (UTC)',
        'Created' => 'First seen',
        'LastSeenAt' => 'Last seen (UTC)',
    ];

    private static string $default_sort = 'LastSeenAt DESC';

    public function canCreate($member = null, $context = [])
    {
        return false;
    }

    public function canEdit($member = null)
    {
        return false;
    }
}
