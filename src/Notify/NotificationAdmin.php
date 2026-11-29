<?php

namespace BradTipper\RestfulFramework\Notify;

use SilverStripe\Admin\ModelAdmin;

/** Where announcements are written and sent. Only loaded when silverstripe/admin is installed. */
class NotificationAdmin extends ModelAdmin
{
    private static string $url_segment = 'notifications';

    private static string $menu_title = 'Notifications';

    private static string $menu_icon_class = 'font-icon-comment';

    private static array $managed_models = [
        Announcement::class,
    ];
}
