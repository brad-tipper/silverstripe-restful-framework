<?php

namespace BradTipper\RestfulFramework\Notify;

use SilverStripe\Security\Member;

/**
 * The one way to tell a person something. It saves the in-app notification first, which they see
 * whether or not they allow push, then pushes the same title, body and link to their registered
 * devices. It never throws: a notification must not fail whatever triggered it.
 */
final class Notifier
{
    /**
     * @param string $kind short machine name, for example `ticket_reply`
     * @param string $url an in-app path starting with a single `/`; anything else is dropped
     * @param string|null $dedupeKey at most one notification per person per key
     * @return AppNotification|null null when it was a duplicate or could not be saved
     */
    public static function send(
        Member $member,
        string $kind,
        string $title,
        string $body,
        string $url = '',
        ?string $dedupeKey = null,
    ): ?AppNotification {
        try {
            $notification = self::record($member, $kind, $title, $body, $url, $dedupeKey);
        } catch (\Throwable $e) {
            error_log(sprintf('[notify] %s was not saved: %s', $kind, $e->getMessage()));
            return null;
        }
        if ($notification) {
            try {
                PushSender::send([$notification]);
            } catch (\Throwable $e) {
                error_log(sprintf('[notify] %s was saved but not pushed: %s', $kind, $e->getMessage()));
            }
        }
        return $notification;
    }

    /**
     * Saves without pushing, so a bulk sender can push a whole batch in one request. Unlike send(),
     * it throws when the row cannot be saved. Returns null for a duplicate.
     */
    public static function record(
        Member $member,
        string $kind,
        string $title,
        string $body,
        string $url = '',
        ?string $dedupeKey = null,
    ): ?AppNotification {
        if (!$member->isInDB()) {
            return null;
        }
        $key = $dedupeKey === null ? null : mb_substr($dedupeKey, 0, 150);
        // The unique index backs this up if two processes race.
        if ($key !== null && AppNotification::get()->filter(['OwnerID' => $member->ID, 'DedupeKey' => $key])->exists()) {
            return null;
        }
        $notification = AppNotification::create([
            'OwnerID' => $member->ID,
            'Kind' => mb_substr($kind, 0, 40),
            'Title' => mb_substr(trim($title), 0, 255),
            'Body' => mb_substr(trim($body), 0, 2000),
            'Url' => self::inAppPath($url),
            'DedupeKey' => $key,
        ]);
        $notification->write();
        return $notification;
    }

    /** Keeps a link only when it stays inside the app: no scheme, host or protocol-relative form. */
    public static function inAppPath(string $url): string
    {
        $url = trim($url);
        $safe = strlen($url) <= 255 && preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $url);
        return $safe ? $url : '';
    }
}
