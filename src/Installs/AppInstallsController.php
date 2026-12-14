<?php

namespace BradTipper\RestfulFramework\Installs;

use BradTipper\OpenApiExport\Spec;
use BradTipper\RestfulFramework\Api\ApiController;
use BradTipper\RestfulFramework\Api\Input;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\ORM\FieldType\DBDatetime;

/** `PUT /api/v1/app-installs`: a signed-in native app says which version it is running. Idempotent. */
class AppInstallsController extends ApiController
{
    public static function describe(Spec $spec): void
    {
        $spec->schema('AppInstallInput', Spec::object([
            'deviceId' => Spec::string(),
            'platform' => Spec::enum(AppInstall::PLATFORMS),
            'appVersion' => Spec::string(),
            'buildNumber' => Spec::string(),
            'osVersion' => Spec::string(null, true),
            'updateId' => Spec::string(null, true),
            'updatePublishedAt' => Spec::string(null, true),
        ], ['deviceId', 'platform', 'appVersion', 'buildNumber']));
        $spec->operation('put', '/api/v1/app-installs', 'recordAppInstall', [
            'tags' => ['App installs'],
            'summary' => 'Record the app version installed on this device',
            'auth' => true,
            'body' => Spec::ref('AppInstallInput'),
            'responses' => [200 => Spec::ref('Ok')],
        ]);
    }

    protected function dispatch(HTTPRequest $request): HTTPResponse
    {
        $this->requireMethod($request, 'PUT');
        $member = $this->requireMember($request);
        $this->limit("app-install:{$member->ID}", 60, 3600);

        $in = Input::fromRequest($request);
        $deviceId = $in->string('deviceId', true, 64);
        $platform = $in->enum('platform', AppInstall::PLATFORMS);
        $appVersion = $in->string('appVersion', true, 32);
        $buildNumber = $in->string('buildNumber', true, 32);
        $osVersion = $in->string('osVersion', false, 32);
        $updateId = $in->string('updateId', false, 64);
        $published = $in->string('updatePublishedAt', false, 40);
        $publishedAt = $published === null ? false : strtotime($published);
        if ($published !== null && $publishedAt === false) {
            $in->fail('updatePublishedAt', 'Must be an ISO 8601 date and time.');
        }
        $in->assertValid();

        $row = AppInstall::get()->filter('DeviceID', $deviceId)->first()
            ?? AppInstall::create(['DeviceID' => $deviceId]);
        $row->update([
            'OwnerID' => $member->ID,
            'Platform' => $platform,
            'AppVersion' => $appVersion,
            'BuildNumber' => $buildNumber,
            'OSVersion' => $osVersion ?? '',
            'UpdateID' => $updateId ?? '',
            'UpdatePublishedAt' => $publishedAt === false ? null : gmdate('Y-m-d H:i:s', $publishedAt),
            'LastSeenAt' => DBDatetime::now()->getValue(),
        ]);
        $row->write();
        return $this->json(['ok' => true]);
    }
}
