<?php

namespace BradTipper\RestfulFramework\Notify;

use SilverStripe\ORM\DataObject;

/**
 * An accepted push waiting for its delivery receipt. Expo only reports a dead token or a broken
 * APNs/FCM credential in the receipt, so MaintainNotificationsJob reads these back and removes them.
 *
 * @property string $TicketID
 * @property string $Token
 */
class PushReceipt extends DataObject
{
    private static string $table_name = 'AppPushReceipt';

    private static array $db = [
        'TicketID' => 'Varchar(64)',
        'Token' => 'Varchar(255)',
    ];
}
