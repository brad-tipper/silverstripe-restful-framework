<?php

namespace BradTipper\RestfulFramework\Notify;

use BradTipper\RestfulFramework\Jobs\RecurringJob;
use SilverStripe\Core\Config\Configurable;

/** Every 30 minutes: reads push receipts, and deletes notifications past their retention. */
class MaintainNotificationsJob extends RecurringJob
{
    use Configurable;

    private static int $retention_days = 90;

    public static function secondsUntilNextRun(): int
    {
        return 1800;
    }

    public function getTitle(): string
    {
        return 'Check push receipts and prune old notifications';
    }

    protected function run(): void
    {
        $settled = PushSender::checkReceipts();
        // Expo keeps receipts for a day.
        PushReceipt::get()->filter('Created:LessThan', gmdate('Y-m-d H:i:s', time() - 86400))->removeAll();

        $days = (int) self::config()->get('retention_days');
        AppNotification::get()
            ->filter('Created:LessThan', gmdate('Y-m-d H:i:s', time() - $days * 86400))
            ->removeAll();
        $this->addMessage("Settled {$settled} push receipts.");
    }
}
