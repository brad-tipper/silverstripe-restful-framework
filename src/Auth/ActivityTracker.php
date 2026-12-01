<?php

namespace BradTipper\RestfulFramework\Auth;

use Psr\Log\LoggerInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\Queries\SQLUpdate;
use SilverStripe\Security\Member;

/**
 * Records when an app user last signed in and was last active. Registration is
 * Member.Created.
 *
 * LastLoginAt moves only when someone actually signs in (including sign-up,
 * magic link, two-factor and email confirmation). LastActiveAt also moves on
 * token refreshes and signed-in requests, so it is the one to count active
 * users with.
 */
final class ActivityTracker
{
    use Configurable;

    /** Seconds between LastActiveAt writes, so not every request writes. */
    private static int $active_interval = 300;

    public static function signedIn(Member $member): void
    {
        $now = DBDatetime::now()->getValue();
        self::store($member, ['LastLoginAt' => $now, 'LastActiveAt' => $now]);
    }

    public static function seen(Member $member): void
    {
        $now = DBDatetime::now()->getValue();
        if (self::isDue($member->LastActiveAt, $now, (int) self::config()->get('active_interval'))) {
            self::store($member, ['LastActiveAt' => $now]);
        }
    }

    /** True when the stored time is missing or at least `$interval` seconds old. */
    public static function isDue(?string $last, string $now, int $interval): bool
    {
        return !$last || strtotime($now) - strtotime($last) >= $interval;
    }

    /**
     * Updates only these columns. A full write() would run every Member hook and
     * move LastEdited on each visit. A failure is logged and never blocks the
     * request being authenticated.
     *
     * @param array<string, string> $values
     */
    private static function store(Member $member, array $values): void
    {
        try {
            $assignments = [];
            foreach ($values as $column => $value) {
                $assignments['"' . $column . '"'] = $value;
            }
            $table = DataObject::getSchema()->tableName(Member::class);
            SQLUpdate::create('"' . $table . '"', $assignments, ['"ID"' => $member->ID])->execute();
        } catch (\Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error(
                'Could not record user activity: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
