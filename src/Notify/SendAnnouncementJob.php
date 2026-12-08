<?php

namespace BradTipper\RestfulFramework\Notify;

use SilverStripe\ORM\DataList;
use SilverStripe\Security\Member;
use Symbiote\QueuedJobs\Services\AbstractQueuedJob;
use Symbiote\QueuedJobs\Services\QueuedJob;

/**
 * Sends one announcement, a batch of recipients per step. A restart after a failure is safe: the
 * per-recipient dedupe key stops anyone being notified twice.
 *
 * @property int $announcementID
 * @property int $lastMemberID
 */
class SendAnnouncementJob extends AbstractQueuedJob
{
    private const BATCH = 100;

    public function __construct(?int $announcementID = null)
    {
        parent::__construct();
        if ($announcementID !== null) {
            $this->announcementID = $announcementID;
            $this->lastMemberID = 0;
        }
    }

    public function getTitle(): string
    {
        return "Send announcement #{$this->announcementID}";
    }

    public function getJobType(): string
    {
        return QueuedJob::QUEUED;
    }

    public function getSignature(): string
    {
        return md5(static::class . $this->announcementID);
    }

    public function setup(): void
    {
        parent::setup();
        $announcement = Announcement::get()->byID((int) $this->announcementID);
        $total = $announcement ? $this->recipients($announcement)->count() : 0;
        $this->totalSteps = max(1, (int) ceil($total / self::BATCH));
    }

    public function process(): void
    {
        $announcement = Announcement::get()->byID((int) $this->announcementID);
        if (!$announcement) {
            $this->isComplete = true;
            return;
        }
        $members = $this->recipients($announcement)
            ->filter('ID:GreaterThan', (int) $this->lastMemberID)
            ->sort('ID', 'ASC')
            ->limit(self::BATCH)
            ->toArray();

        $created = [];
        $lastID = (int) $this->lastMemberID;
        foreach ($members as $member) {
            $notification = Notifier::record(
                $member,
                'announcement',
                (string) $announcement->Title,
                (string) $announcement->Body,
                (string) $announcement->Url,
                "announcement:{$announcement->ID}",
            );
            if ($notification) {
                $created[] = $notification;
            }
            $lastID = (int) $member->ID;
        }
        $this->lastMemberID = $lastID;
        PushSender::send($created);

        $announcement->RecipientCount = (int) $announcement->RecipientCount + count($created);
        $this->currentStep++;
        if (count($members) < self::BATCH) {
            $announcement->SentAt = gmdate('Y-m-d H:i:s');
            $this->isComplete = true;
        }
        $announcement->write();
    }

    /** App accounts in the audience, leaving out those on the way to deletion. */
    private function recipients(Announcement $announcement): DataList
    {
        $members = Member::get()->exclude('UUID', null)->filter('ScheduledForDeletionAt', null);
        return match ($announcement->Audience) {
            'pro' => $members->filterAny(['SubscriptionStatus' => 'active', 'ComplimentaryPro' => true]),
            'free' => $members->exclude('SubscriptionStatus', 'active')->filter('ComplimentaryPro', false),
            default => $members,
        };
    }
}
