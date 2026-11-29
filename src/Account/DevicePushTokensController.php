<?php

namespace BradTipper\RestfulFramework\Account;

use BradTipper\RestfulFramework\Api\ApiController;
use BradTipper\RestfulFramework\Api\Input;
use BradTipper\RestfulFramework\Model\DevicePushToken;
use BradTipper\OpenApiExport\Spec;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;

/**
 * Turns push on (PUT, idempotent) or off (DELETE) for the caller's device. A token belongs to one
 * account at a time: whoever registered it last. Notifier sends to these tokens.
 */
class DevicePushTokensController extends ApiController
{
    public static function describe(Spec $spec): void
    {
        $spec->schema('DevicePushTokenInput', Spec::object([
            'token' => Spec::string(),
            'platform' => Spec::enum(DevicePushToken::PLATFORMS),
            'timezone' => Spec::string(null, true),
        ], ['token', 'platform']));
        $spec->operation('put', '/api/v1/device-push-tokens', 'registerDevicePushToken', [
            'tags' => ['Notifications'],
            'summary' => 'Register this device for push notifications',
            'auth' => true,
            'body' => Spec::ref('DevicePushTokenInput'),
            'responses' => [200 => Spec::ref('Ok')],
        ]);
        $spec->schema('DevicePushTokenRemoval', Spec::object(['token' => Spec::string()]));
        $spec->operation('delete', '/api/v1/device-push-tokens', 'unregisterDevicePushToken', [
            'tags' => ['Notifications'],
            'summary' => 'Stop push notifications to this device',
            'auth' => true,
            'body' => Spec::ref('DevicePushTokenRemoval'),
            'responses' => [200 => Spec::ref('Ok')],
        ]);
    }

    protected function dispatch(HTTPRequest $request): HTTPResponse
    {
        $this->requireMethod($request, 'PUT', 'DELETE');
        $member = $this->requireMember($request);
        $in = Input::fromRequest($request);
        if (strtoupper($request->httpMethod()) === 'DELETE') {
            $token = $in->string('token', true, 255);
            $in->assertValid();
            DevicePushToken::get()->filter(['OwnerID' => $member->ID, 'Token' => $token])->removeAll();
            return $this->json(['ok' => true]);
        }
        $token = $in->string('token', true, 255);
        $platform = $in->enum('platform', DevicePushToken::PLATFORMS);
        $timezone = $in->string('timezone', false, 64);
        $in->assertValid();

        // Otherwise the last person to use this phone keeps getting their notifications on it.
        DevicePushToken::get()->filter('Token', $token)->exclude('OwnerID', $member->ID)->removeAll();

        $row = DevicePushToken::get()->filter(['OwnerID' => $member->ID, 'Token' => $token])->first()
            ?? DevicePushToken::create(['OwnerID' => $member->ID, 'Token' => $token]);
        $row->Platform = $platform;
        $row->Timezone = $timezone ?? '';
        $row->write();
        return $this->json(['ok' => true]);
    }
}
