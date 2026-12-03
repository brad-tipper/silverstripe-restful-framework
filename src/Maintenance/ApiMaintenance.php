<?php

namespace BradTipper\RestfulFramework\Maintenance;

use BradTipper\MaintenanceMode\Audience;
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
        return ['active' => true, 'blocked' => self::coversCaller($notice->audience, $member)] + $notice->toArray();
    }

    /**
     * Whether the app should cover a caller. Anyone not signed in is covered unless the audience is "everyone
     * except administrators": an administrator cannot be told apart before signing in, so the sign-in screen
     * stays reachable for them and the sign-in itself refuses everyone else (see refusesSignIn).
     */
    public static function coversCaller(Audience $audience, ?Member $member): bool
    {
        if (!$member) {
            return $audience !== Audience::NonAdmins && $audience->covers(false, false);
        }
        return $audience->covers(true, Maintenance::isAdmin($member));
    }

    /**
     * Whether a sign-in by this person is refused. It is when the audience covers them as they are now (signed
     * out) or as they would be once in, except that "everyone except administrators" lets administrators in.
     */
    public static function refusesSignIn(Audience $audience, bool $admin): bool
    {
        if ($audience === Audience::NonAdmins) {
            return !$admin;
        }
        return $audience->covers(false, false) || $audience->covers(true, $admin);
    }

    /**
     * Refuses a sign-in that maintenance applies to. `$member` is who is signing in, or `null` for a sign-up,
     * which is refused whenever the audience covers anyone not signed in.
     */
    public static function guard(?Member $member): void
    {
        $notice = self::notice();
        if (!$notice) {
            return;
        }
        $refused = $member
            ? self::refusesSignIn($notice->audience, Maintenance::isAdmin($member))
            : $notice->audience->covers(false, false);
        if ($refused) {
            $text = $notice->messageText();
            throw ApiException::maintenance($text !== '' ? $text : 'We are down for maintenance. Please try again soon.');
        }
    }
}
