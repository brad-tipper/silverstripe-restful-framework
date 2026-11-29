<?php

namespace BradTipper\RestfulFramework\Notify;

use BradTipper\RestfulFramework\AppConfig;
use BradTipper\RestfulFramework\Model\DevicePushToken;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Environment;
use SilverStripe\Security\Member;

/**
 * Delivers notifications through the Expo push service. A person has push turned on exactly when
 * they have a registered device token. Nothing leaves a non-live environment unless
 * `AppConfig: push_outside_live` is set, so tests and local data never reach real phones.
 */
final class PushSender
{
    use Configurable;

    private static string $send_url = 'https://exp.host/--/api/v2/push/send';

    private static string $receipts_url = 'https://exp.host/--/api/v2/push/getReceipts';

    /** Expo's limit per send request. */
    private const SEND_BATCH = 100;

    private const RECEIPT_BATCH = 300;

    /** @param AppNotification[] $notifications */
    public static function send(array $notifications): void
    {
        if (!self::enabled()) {
            return;
        }
        $messages = [];
        foreach ($notifications as $notification) {
            /** @var Member $owner */
            $owner = $notification->Owner();
            if (!$owner->exists() || $owner->ScheduledForDeletionAt) {
                continue;
            }
            $tokens = DevicePushToken::get()->filter('OwnerID', $owner->ID)->column('Token');
            if (!$tokens) {
                continue;
            }
            $unread = AppNotification::get()
                ->filter(['OwnerID' => $owner->ID, 'ReadAt' => null, 'DismissedAt' => null])
                ->count();
            foreach (array_unique($tokens) as $token) {
                $messages[] = self::message($token, $notification, $unread);
            }
        }
        foreach (array_chunk($messages, self::SEND_BATCH) as $batch) {
            self::deliver($batch);
        }
    }

    /** @return array<string, mixed> */
    public static function message(string $token, AppNotification $notification, int $unread): array
    {
        return [
            'to' => $token,
            'title' => (string) $notification->Title,
            // The lock screen shows a few lines; the panel has the whole text.
            'body' => mb_strimwidth((string) $notification->Body, 0, 500, '...'),
            'sound' => 'default',
            'channelId' => 'default',
            'badge' => $unread,
            'data' => [
                'notificationId' => (string) $notification->UUID,
                'url' => $notification->Url ?: null,
            ],
        ];
    }

    /** Reads receipts for pushes at least 15 minutes old. Returns how many were settled. */
    public static function checkReceipts(): int
    {
        $due = PushReceipt::get()
            ->filter('Created:LessThan', gmdate('Y-m-d H:i:s', time() - 900))
            ->sort('ID')
            ->limit(self::RECEIPT_BATCH);
        $rows = [];
        foreach ($due as $row) {
            $rows[$row->TicketID] = $row;
        }
        if (!$rows) {
            return 0;
        }
        $response = self::post((string) self::config()->get('receipts_url'), ['ids' => array_keys($rows)]);
        $settled = 0;
        foreach ((array) ($response['data'] ?? []) as $id => $receipt) {
            if (!isset($rows[$id])) {
                continue;
            }
            self::handleError((array) $receipt, (string) $rows[$id]->Token);
            $rows[$id]->delete();
            $settled++;
        }
        return $settled;
    }

    private static function enabled(): bool
    {
        return Environment::getEnv('SS_ENVIRONMENT_TYPE') === 'live' || (bool) AppConfig::get('push_outside_live');
    }

    /** @param list<array<string, mixed>> $batch */
    private static function deliver(array $batch): void
    {
        $response = self::post((string) self::config()->get('send_url'), $batch);
        // Expo answers with one ticket per message, in order.
        foreach ((array) ($response['data'] ?? []) as $index => $ticket) {
            if (!isset($batch[$index])) {
                continue;
            }
            $token = (string) $batch[$index]['to'];
            if (($ticket['status'] ?? '') === 'ok' && !empty($ticket['id'])) {
                PushReceipt::create(['TicketID' => (string) $ticket['id'], 'Token' => $token])->write();
            } else {
                self::handleError((array) $ticket, $token);
            }
        }
    }

    /** @param array<string, mixed> $result a push ticket or receipt */
    private static function handleError(array $result, string $token): void
    {
        if (($result['status'] ?? '') !== 'error') {
            return;
        }
        $code = (string) ($result['details']['error'] ?? '');
        if ($code === 'DeviceNotRegistered') {
            // The app was uninstalled or the permission revoked.
            DevicePushToken::get()->filter('Token', $token)->removeAll();
            return;
        }
        error_log(sprintf('[push] %s: %s', $code ?: 'error', (string) ($result['message'] ?? '')));
    }

    /**
     * @param array<mixed> $payload
     * @return array<string, mixed>|null null on any transport or HTTP failure
     */
    private static function post(string $url, array $payload): ?array
    {
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        $accessToken = (string) AppConfig::get('expo_access_token');
        if ($accessToken !== '') {
            $headers[] = "Authorization: Bearer {$accessToken}";
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'timeout' => 8,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = preg_match('/ (\d{3})/', $http_response_header[0] ?? '', $m) ? (int) $m[1] : 0;
        $decoded = is_string($body) ? json_decode($body, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            error_log(sprintf('[push] request to Expo failed with status %d', $status));
            return null;
        }
        return $decoded;
    }
}
