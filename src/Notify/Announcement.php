<?php

namespace BradTipper\RestfulFramework\Notify;

use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextareaField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Permission;
use Symbiote\QueuedJobs\Services\QueuedJobService;

/**
 * A message written in the CMS and sent to many users at once: each recipient gets an in-app
 * notification, plus a push if they have it on. It sends once, then it is a read-only record.
 *
 * @property string $Title
 * @property string $Body
 * @property string $Url
 * @property string $Audience
 * @property bool $SendNow
 * @property string $QueuedAt
 * @property string $SentAt
 * @property int $RecipientCount
 */
class Announcement extends DataObject
{
    public const AUDIENCES = ['everyone' => 'Everyone', 'free' => 'Free users', 'pro' => 'Pro users'];

    private static string $table_name = 'AppAnnouncement';

    private static array $db = [
        'Title' => 'Varchar(120)',
        'Body' => 'Text',
        'Url' => 'Varchar(255)',
        'Audience' => "Enum('everyone,free,pro','everyone')",
        'SendNow' => 'Boolean',
        'QueuedAt' => 'Datetime',
        'SentAt' => 'Datetime',
        'RecipientCount' => 'Int',
    ];

    private static string $default_sort = '"ID" DESC';

    private static array $summary_fields = ['Created', 'Title', 'Audience', 'SentAt', 'RecipientCount'];

    private static array $searchable_fields = ['Title', 'Body'];

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName(['SendNow', 'QueuedAt', 'SentAt', 'RecipientCount']);
        $fields->replaceField('Title', TextField::create('Title', 'Title')->setMaxLength(120));
        $fields->replaceField('Body', TextareaField::create('Body', 'Message')->setRows(5));
        $fields->replaceField('Url', TextField::create('Url', 'Opens (optional)')
            ->setDescription('An in-app path such as /subscription. Leave empty to open the notification panel.'));
        $fields->replaceField('Audience', DropdownField::create('Audience', 'Send to', self::AUDIENCES));
        if (!$this->QueuedAt) {
            $fields->addFieldToTab('Root.Main', CheckboxField::create('SendNow', 'Send when I save (this cannot be undone)'));
            return $fields;
        }
        $fields = $fields->makeReadonly();
        $state = $this->SentAt
            ? "Sent {$this->SentAt} UTC to {$this->RecipientCount} users."
            : "Queued {$this->QueuedAt} UTC. {$this->RecipientCount} users sent so far.";
        $fields->addFieldToTab('Root.Main', LiteralField::create(
            'State',
            '<p class="message good">' . htmlspecialchars($state, ENT_QUOTES) . '</p>'
        ), 'Title');
        return $fields;
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (trim((string) $this->Title) === '' || trim((string) $this->Body) === '') {
            $result->addError('A title and a message are both needed.');
        }
        if (trim((string) $this->Url) !== '' && Notifier::inAppPath((string) $this->Url) === '') {
            $result->addFieldError('Url', 'Use an in-app path that starts with a single /.');
        }
        return $result;
    }

    protected function onAfterWrite(): void
    {
        parent::onAfterWrite();
        if ($this->SendNow && !$this->QueuedAt) {
            $this->QueuedAt = gmdate('Y-m-d H:i:s');
            $this->write();
            QueuedJobService::singleton()->queueJob(new SendAnnouncementJob($this->ID));
        }
    }

    public function canView($member = null)
    {
        return Permission::check('CMS_ACCESS_' . NotificationAdmin::class, 'any', $member);
    }

    public function canCreate($member = null, $context = [])
    {
        return $this->canView($member);
    }

    public function canEdit($member = null)
    {
        return $this->canView($member);
    }

    public function canDelete($member = null)
    {
        return $this->canView($member);
    }
}
