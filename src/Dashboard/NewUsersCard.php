<?php

namespace BradTipper\RestfulFramework\Dashboard;

use BradTipper\DashboardFramework\ValueCard;

/** Accounts created in the last 7 days. Deleted accounts are not counted. */
class NewUsersCard extends ValueCard
{
    protected string $title = 'New users';

    protected string $description = 'Registered in the last 7 days.';

    public function getValue(): int
    {
        return AppUsers::all()->filter('Created:GreaterThanOrEqual', AppUsers::daysAgo(7))->count();
    }
}
