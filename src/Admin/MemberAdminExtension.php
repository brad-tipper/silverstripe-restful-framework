<?php

namespace BradTipper\RestfulFramework\Admin;

use BradTipper\RestfulFramework\Auth\ApiToken;
use BradTipper\RestfulFramework\Auth\AuthChallenge;
use BradTipper\RestfulFramework\Installs\AppInstall;
use BradTipper\RestfulFramework\Model\DevicePushToken;
use BradTipper\RestfulFramework\Notify\AppNotification;
use BradTipper\RestfulFramework\Sync\SyncedExtension;
use ReflectionClass;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordViewer;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Model\List\SS_List;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;

/**
 * Security → Users shows everything about a user in one place: their account state, sessions, password reset and
 * sign-in links, and every row of app data they own (one tab per data type that
 * has any). Secrets (TOTP secrets, recovery codes) are never shown, and subscription state is read-only because it
 * is written only by the subscription webhook (silverstripe-revenuecat). Other modules add their own tabs with their own Member extension.
 *
 * @property Member|MemberAdminExtension $owner
 */
class MemberAdminExtension extends Extension
{
    public function updateSummaryFields(array &$fields): void
    {
        $fields['UUID'] = 'User ID';
        $fields['SubscriptionTier'] = 'Tier';
        $fields['SubscriptionStatus'] = 'Subscription';
        $fields['ComplimentaryPro.Nice'] = 'Complimentary Pro';
        $fields['ScheduledForDeletionAt'] = 'Deleting on';
        $fields['Created'] = 'Joined';
        $fields['LastLoginAt'] = 'Last login';
        $fields['LastActiveAt'] = 'Last active';
    }

    public function updateSearchableFields(array &$fields): void
    {
        $fields['UUID'] = ['title' => 'User ID', 'filter' => 'PartialMatchFilter'];
        $fields['SubscriptionTier'] = ['title' => 'Tier', 'filter' => 'ExactMatchFilter'];
        $fields['SubscriptionStatus'] = ['title' => 'Subscription', 'filter' => 'ExactMatchFilter'];
        $fields['ComplimentaryPro'] = ['title' => 'Complimentary Pro', 'filter' => 'ExactMatchFilter'];
        $fields['TotpEnabled'] = ['title' => 'Two-factor on', 'filter' => 'ExactMatchFilter'];
    }

    public function updateCMSFields(FieldList $fields): void
    {
        $member = $this->owner;
        $fields->removeByName(['TotpSecret', 'TotpPendingSecret', 'RecoveryCodes', 'PreferencesJson']);
        foreach (['UUID', 'SubscriptionTier', 'SubscriptionStatus', 'SubscriptionEventAt', 'TotpEnabled', 'EmailConfirmedAt', 'DeletionRequestedAt', 'ScheduledForDeletionAt', 'LastLoginAt', 'LastActiveAt'] as $name) {
            if ($field = $fields->dataFieldByName($name)) {
                $fields->replaceField($name, $field->performReadonlyTransformation());
            }
        }
        $complimentary = CheckboxField::create('ComplimentaryPro', 'Complimentary Pro')
            ->setDescription('Gives this person Pro for free, whatever RevenueCat says. Only administrators can change it.');
        $fields->removeByName('ComplimentaryPro');
        $fields->addFieldToTab('Root.Main', Permission::check('ADMIN') ? $complimentary : $complimentary->performReadonlyTransformation());
        if (!$member->isInDB()) {
            return;
        }

        $fields->addFieldToTab('Root.Sessions', LiteralField::create(
            'SessionsHelp',
            '<p class="message notice">Each row is a signed-in device. Deleting it signs that device out at its next refresh.</p>'
        ));
        $fields->addFieldToTab('Root.Sessions', $this->grid(
            'Sessions',
            ApiToken::get()->filter('MemberID', $member->ID)->sort('Created', 'DESC'),
            $this->viewerWithDelete()
        ));

        $fields->addFieldToTab('Root.Devices', LiteralField::create(
            'DevicesHelp',
            '<p class="message notice">The app version on each phone or tablet this user was the last to sign in on.</p>'
        ));
        $fields->addFieldToTab('Root.Devices', $this->grid(
            'AppInstalls',
            AppInstall::get()->filter('OwnerID', $member->ID),
            $this->viewerWithDelete(),
            'Devices'
        ));

        $fields->addFieldToTab('Root.Links', LiteralField::create(
            'LinksHelp',
            '<p class="message notice">Password resets, sign-in links, email confirmations and two-factor codes sent to this user. Used ones are kept for the record; deleting a pending one cancels it.</p>'
        ));
        $fields->addFieldToTab('Root.Links', $this->grid(
            'Links',
            AuthChallenge::get()->filter('MemberID', $member->ID)->sort('Created', 'DESC'),
            $this->viewerWithDelete()
        ));

        $fields->addFieldToTab('Root.Notifications', LiteralField::create(
            'NotificationsHelp',
            '<p class="message notice">What this user has been told, and the devices that get push notifications.</p>'
        ));
        $fields->addFieldToTab('Root.Notifications', $this->grid(
            'InAppNotifications',
            AppNotification::get()->filter('OwnerID', $member->ID),
            $this->viewerWithDelete(),
            'Notifications'
        ));
        $fields->addFieldToTab('Root.Notifications', $this->grid(
            'PushDevices',
            DevicePushToken::get()->filter('OwnerID', $member->ID)->sort('LastEdited', 'DESC'),
            $this->viewerWithDelete(),
            'Push devices'
        ));

        $this->addOwnedData($fields);
    }

    private function addOwnedData(FieldList $fields): void
    {
        $member = $this->owner;
        $counts = [];
        foreach (ClassInfo::subclassesFor(DataObject::class, false) as $class) {
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$class::has_extension(SyncedExtension::class)) {
                continue;
            }
            $list = $class::get()->filter('OwnerID', $member->ID);
            $total = $list->count();
            if (!$total) {
                continue;
            }
            $plural = singleton($class)->i18n_plural_name();
            $counts[] = "{$plural}: {$total}";
            $config = GridFieldConfig_RecordEditor::create(25);
            $config->removeComponentsByType(GridFieldAddNewButton::class);
            $tab = 'Root.Data.' . $reflection->getShortName();
            $fields->addFieldToTab($tab, $this->grid('Data' . $reflection->getShortName(), $list->sort('LastEdited', 'DESC'), $config, $plural));
            $fields->findOrMakeTab($tab)->setTitle("{$plural} ({$total})");
        }
        if ($counts) {
            $fields->findOrMakeTab('Root.Data')->setTitle('Data');
        }
        $fields->addFieldToTab('Root.Main', ReadonlyField::create('OwnedDataSummary', 'Owned data', $counts ? implode(', ', $counts) : 'Nothing yet'));
    }

    private function viewerWithDelete(): GridFieldConfig
    {
        $config = GridFieldConfig_RecordViewer::create(25);
        $config->addComponent(GridFieldDeleteAction::create(false));
        return $config;
    }

    private function grid(string $name, SS_List $list, GridFieldConfig $config, ?string $title = null): GridField
    {
        return GridField::create($name, $title ?? $name, $list, $config);
    }
}
