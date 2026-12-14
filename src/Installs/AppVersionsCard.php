<?php

namespace BradTipper\RestfulFramework\Installs;

use BradTipper\DashboardFramework\Card;
use BradTipper\RestfulFramework\Dashboard\AppUsers;
use SilverStripe\Core\Config\Config;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\Queries\SQLSelect;

/**
 * How many devices run each version, newest first. Only devices seen recently count, because an
 * uninstall cannot be detected. CMS accounts are left out, as on the other user cards.
 */
class AppVersionsCard extends Card
{
    private static int $window_days = 30;

    protected string $title = 'App versions';

    public function getDescription(): string
    {
        return sprintf("Share of each platform's devices seen in the last %d days.", $this->windowDays());
    }

    public function getEmptyMessage(): string
    {
        return 'No devices have reported yet.';
    }

    public function getRows(): array
    {
        $table = DataObject::getSchema()->tableName(AppInstall::class);
        $query = SQLSelect::create(
            ['"Platform"', '"AppVersion"', '"BuildNumber"', 'COUNT(*) AS "Devices"'],
            '"' . $table . '"',
        );
        $query->addWhere(['"LastSeenAt" >= ?' => AppUsers::daysAgo($this->windowDays())]);
        $query->addWhere('"OwnerID" > 0 AND "OwnerID" NOT IN (SELECT "MemberID" FROM "Group_Members")');
        $query->addGroupBy(['"Platform"', '"AppVersion"', '"BuildNumber"']);

        return self::shares(iterator_to_array($query->execute()));
    }

    /**
     * Turns counts into card rows, newest version first. Percentages are of the same platform.
     *
     * @param array<int, array<string, mixed>> $counts rows of Platform, AppVersion, BuildNumber, Devices
     * @return array<string, string>
     */
    public static function shares(array $counts): array
    {
        $totals = [];
        foreach ($counts as $row) {
            $totals[$row['Platform']] = ($totals[$row['Platform']] ?? 0) + (int) $row['Devices'];
        }

        usort($counts, static fn (array $a, array $b) => version_compare($b['AppVersion'], $a['AppVersion'])
            ?: strcmp($b['Platform'], $a['Platform'])
            ?: strnatcmp($b['BuildNumber'], $a['BuildNumber']));

        $rows = [];
        foreach ($counts as $row) {
            $devices = (int) $row['Devices'];
            $percent = (int) round($devices * 100 / $totals[$row['Platform']]);
            $platform = $row['Platform'] === 'ios' ? 'iOS' : 'Android';
            $label = sprintf('%s %s (%s)', $platform, $row['AppVersion'], $row['BuildNumber']);
            $rows[$label] = sprintf('%s%% (%s)', $percent < 1 ? '<1' : $percent, number_format($devices));
        }
        return $rows;
    }

    private function windowDays(): int
    {
        return max(1, (int) Config::inst()->get(self::class, 'window_days'));
    }
}
