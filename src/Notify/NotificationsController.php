<?php

namespace BradTipper\RestfulFramework\Notify;

use BradTipper\OpenApiExport\Spec;
use BradTipper\RestfulFramework\Api\ApiController;
use BradTipper\RestfulFramework\Api\ApiException;
use Ramsey\Uuid\Uuid;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;

/**
 * The signed-in person's notification panel. Dismissed notifications never come back.
 *
 *   GET    /api/v1/notifications[?before={id}]   newest first, with the unread count
 *   POST   /api/v1/notifications/read-all
 *   PUT    /api/v1/notifications/{id}/read
 *   DELETE /api/v1/notifications/{id}            dismiss one
 *   DELETE /api/v1/notifications                 dismiss all
 */
class NotificationsController extends ApiController
{
    private const PAGE = 30;

    protected function dispatch(HTTPRequest $request): HTTPResponse
    {
        $member = $this->requireMember($request);
        $first = (string) $request->param('ID');
        $second = (string) $request->param('Action');
        $method = strtoupper($request->httpMethod());

        if ($first === '') {
            return match ($method) {
                'GET' => $this->json($this->page($member, (string) $request->getVar('before'))),
                'DELETE' => $this->dismissAll($member),
                default => throw ApiException::methodNotAllowed(),
            };
        }
        if ($first === 'read-all' && $second === '') {
            $this->requireMethod($request, 'POST');
            return $this->markAllRead($member);
        }
        $notification = $this->find($member, $first);
        if ($second === 'read') {
            $this->requireMethod($request, 'PUT');
            if (!$notification->ReadAt) {
                $notification->ReadAt = gmdate('Y-m-d H:i:s');
                $notification->write();
            }
            return $this->json($notification->toApi());
        }
        if ($second !== '') {
            throw ApiException::notFound();
        }
        $this->requireMethod($request, 'DELETE');
        $this->dismiss($notification);
        return $this->noContent();
    }

    /** @return DataList<AppNotification> */
    private function inbox(Member $member): DataList
    {
        return AppNotification::get()->filter(['OwnerID' => $member->ID, 'DismissedAt' => null]);
    }

    /** Someone else's notification is indistinguishable from a missing one. */
    private function find(Member $member, string $uuid): AppNotification
    {
        $row = Uuid::isValid($uuid)
            ? AppNotification::get()->filter(['UUID' => strtolower($uuid), 'OwnerID' => $member->ID])->first()
            : null;
        if (!$row) {
            throw ApiException::notFound();
        }
        return $row;
    }

    /** @return array<string, mixed> */
    private function page(Member $member, string $before): array
    {
        $list = $this->inbox($member);
        if ($before !== '') {
            // The cursor may have been dismissed since the last page, so find it outside the inbox.
            $list = $list->filter('ID:LessThan', $this->find($member, $before)->ID);
        }
        $rows = $list->sort('ID', 'DESC')->limit(self::PAGE + 1)->toArray();
        $hasMore = count($rows) > self::PAGE;
        $rows = array_slice($rows, 0, self::PAGE);

        return [
            'items' => array_map(static fn (AppNotification $row) => $row->toApi(), $rows),
            'unreadCount' => $this->inbox($member)->filter('ReadAt', null)->count(),
            'nextCursor' => $hasMore ? end($rows)->UUID : null,
        ];
    }

    private function markAllRead(Member $member): HTTPResponse
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach ($this->inbox($member)->filter('ReadAt', null) as $row) {
            $row->ReadAt = $now;
            $row->write();
        }
        return $this->json(['ok' => true]);
    }

    private function dismiss(AppNotification $notification): void
    {
        if ($notification->DismissedAt) {
            return;
        }
        $notification->DismissedAt = gmdate('Y-m-d H:i:s');
        $notification->write();
    }

    private function dismissAll(Member $member): HTTPResponse
    {
        foreach ($this->inbox($member) as $row) {
            $this->dismiss($row);
        }
        return $this->noContent();
    }

    public static function describe(Spec $spec): void
    {
        $spec->schema('AppNotification', Spec::object([
            'id' => Spec::string('uuid'),
            'kind' => Spec::string(),
            'title' => Spec::string(),
            'body' => Spec::string(),
            'url' => Spec::string(null, true),
            'readAt' => Spec::string('date-time', true),
            'createdAt' => Spec::string('date-time'),
        ]));
        $spec->schema('AppNotificationPage', Spec::object([
            'items' => Spec::arrayOf(Spec::ref('AppNotification')),
            'unreadCount' => Spec::integer(),
            'nextCursor' => Spec::string('uuid', true),
        ]));

        $tags = ['Notifications'];
        $id = ['id' => Spec::string('uuid')];
        $spec->operation('get', '/api/v1/notifications', 'listNotifications', [
            'tags' => $tags, 'summary' => 'My notifications, newest first', 'auth' => true,
            'query' => ['before' => ['schema' => Spec::string('uuid')]],
            'responses' => [200 => Spec::ref('AppNotificationPage')],
        ]);
        $spec->operation('delete', '/api/v1/notifications', 'dismissAllNotifications', [
            'tags' => $tags, 'summary' => 'Dismiss all my notifications', 'auth' => true,
            'responses' => [204 => null],
        ]);
        $spec->operation('post', '/api/v1/notifications/read-all', 'markAllNotificationsRead', [
            'tags' => $tags, 'summary' => 'Mark all my notifications read', 'auth' => true,
            'responses' => [200 => Spec::ref('Ok')],
        ]);
        $spec->operation('put', '/api/v1/notifications/{id}/read', 'markNotificationRead', [
            'tags' => $tags, 'summary' => 'Mark one notification read', 'auth' => true, 'path' => $id,
            'responses' => [200 => Spec::ref('AppNotification')],
        ]);
        $spec->operation('delete', '/api/v1/notifications/{id}', 'dismissNotification', [
            'tags' => $tags, 'summary' => 'Dismiss one notification', 'auth' => true, 'path' => $id,
            'responses' => [204 => null],
        ]);
    }
}
