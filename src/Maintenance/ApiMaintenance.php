<?php

namespace BradTipper\RestfulFramework\Maintenance;

use BradTipper\MaintenanceMode\Maintenance;
use BradTipper\MaintenanceMode\Mode;
use BradTipper\MaintenanceMode\Notice;
use BradTipper\RestfulFramework\Api\ApiException;
use BradTipper\RestfulFramework\AppConfig;
use SilverStripe\Security\Member;

/**
 * What the API says about maintenance mode (set in the CMS under Settings, Maintenance), and the rule that
 * nobody it applies to can sign in or sign up while it lasts. People already signed in are not cut off:
 * the app shows them the notice and decides what to do.
 */
final class ApiMaintenance
{
    /** The notice in force now, shown the way the app wants (see AppConfig `maintenance_mode`), or null. */
    public static function notice(): ?Notice
    {
        $notice = Maintenance::notice();
        if (!$notice) {
            return null;
        }
        $mode = Mode::tryFrom((string) AppConfig::get('maintenance_mode'));
        return $mode ? $notice->withMode($mode) : $notice;
    }

    /**
     * The `GET /api/v1/maintenance` body: `active` is whether maintenance is on at all, `blocked` whether it
     * applies to this caller (`null` is someone who is not signed in).
     *
     * @return array<string, mixed>
     */
    public static function status(?Member $member): array
    {
        $notice = self::notice();
        if (!$notice) {
            return [
                'active' => false,
                'blocked' => false,
                'mode' => (Mode::tryFrom((string) AppConfig::get('maintenance_mode')) ?? Mode::FullScreen)->value,
                'messageHtml' => null,
                'messageText' => null,
                'pageTitle' => null,
                'pageUrl' => null,
                'startsAt' => null,
                'endsAt' => null,
            ];
        }
        return ['active' => true, 'blocked' => $notice->appliesTo($member)] + $notice->toArray();
    }

    /** Refuses a sign-in or sign-up that maintenance applies to (`null` is someone not yet identified). */
    public static function guard(?Member $member): void
    {
        $notice = self::notice();
        if ($notice && $notice->appliesTo($member)) {
            $text = $notice->messageText();
            throw ApiException::maintenance($text !== '' ? $text : 'We are down for maintenance. Please try again soon.');
        }
    }
}
