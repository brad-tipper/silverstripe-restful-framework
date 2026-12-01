<?php

namespace BradTipper\RestfulFramework\Dashboard;

use SilverStripe\ORM\DataList;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Member;

/**
 * The people who use the app, for dashboard counts. CMS accounts (members of any
 * security group) are left out.
 */
final class AppUsers
{
    public static function all(): DataList
    {
        return Member::get()->where('"Member"."ID" NOT IN (SELECT "MemberID" FROM "Group_Members")');
    }

    /** The stored form of the moment `$days` whole days (24 hours each) before now. */
    public static function daysAgo(int $days, ?int $now = null): string
    {
        $now ??= DBDatetime::now()->getTimestamp();
        return date('Y-m-d H:i:s', $now - $days * 86400);
    }
}
