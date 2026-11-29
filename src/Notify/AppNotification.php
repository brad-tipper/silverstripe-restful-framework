<?php

namespace BradTipper\RestfulFramework\Notify;

use BradTipper\RestfulFramework\Auth\ApiMemberExtension;
use Ramsey\Uuid\Uuid;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/**
 * One notification for one person: the row behind the in-app panel, and the source of the push sent
 * with it. Create it with Notifier, never directly, so the two cannot drift apart.
 *
 * @property string $UUID
 * @property string $Kind
 * @property string $Title
 * @property string $Body
 * @property string $Url an in-app path such as `/support/{id}`, or empty
 * @property string $ReadAt
 * @property string $DismissedAt
 * @property string $DedupeKey
 * @property int $OwnerID
 * @method Member Owner()
 */
class AppNotification extends DataObject
{
    private static string $table_name = 'AppNotification';

    private static array $db = [
        'UUID' => 'Varchar(36)',
        'Kind' => 'Varchar(40)',
        'Title' => 'Varchar(255)',
        'Body' => 'Text',
        'Url' => 'Varchar(255)',
        'ReadAt' => 'Datetime',
        'DismissedAt' => 'Datetime',
        'DedupeKey' => 'Varchar(150)',
    ];

    private static array $has_one = [
        'Owner' => Member::class,
    ];

    private static array $indexes = [
        'UUID' => ['type' => 'unique', 'columns' => ['UUID']],
        // Empty keys are stored as NULL, which a unique index lets repeat.
        'OwnerDedupe' => ['type' => 'unique', 'columns' => ['OwnerID', 'DedupeKey']],
        'Inbox' => ['type' => 'index', 'columns' => ['OwnerID', 'DismissedAt', 'ID']],
    ];

    private static string $default_sort = '"ID" DESC';

    private static array $summary_fields = ['Created', 'Title', 'Kind', 'ReadAt', 'DismissedAt'];

    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        if (!$this->UUID) {
            $this->UUID = Uuid::uuid4()->toString();
        }
    }

    /** The public shape, shared by the endpoints and the account export. @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->UUID,
            'kind' => (string) $this->Kind,
            'title' => (string) $this->Title,
            'body' => (string) $this->Body,
            'url' => $this->Url ?: null,
            'readAt' => ApiMemberExtension::iso($this->ReadAt),
            'createdAt' => ApiMemberExtension::iso($this->Created),
        ];
    }
}
