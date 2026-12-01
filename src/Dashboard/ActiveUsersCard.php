<?php

namespace BradTipper\RestfulFramework\Dashboard;

use BradTipper\DashboardFramework\ValueCard;
use SilverStripe\ORM\FieldType\DBDatetime;

/** Users who signed in, refreshed a session or made a signed-in request in the last 7 days. */
class ActiveUsersCard extends ValueCard
{
    /**
     * The date (Y-m-d) activity recording was released. For the 7 days after it
     * the card says the count is partial.
     */
    private static ?string $tracking_since = null;

    protected string $title = 'Active users';

    protected string $description = 'Used the app in the last 7 days.';

    public function getValue(): int
    {
        return AppUsers::all()->filter('LastActiveAt:GreaterThanOrEqual', AppUsers::daysAgo(7))->count();
    }

    public function getDescription(): string
    {
        $since = (string) static::config()->get('tracking_since');
        if ($since === '' || DBDatetime::now()->getTimestamp() >= strtotime($since . ' +7 days')) {
            return $this->description;
        }
        return $this->description . ' Activity has only been recorded since '
            . date('j M Y', strtotime($since)) . ', so this is still partial.';
    }
}
