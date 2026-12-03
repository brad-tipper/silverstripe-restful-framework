<?php

namespace BradTipper\RestfulFramework\Maintenance;

use BradTipper\OpenApiExport\Spec;
use BradTipper\RestfulFramework\Api\ApiController;
use BradTipper\RestfulFramework\Api\ApiException;
use SilverStripe\Control\HTTPRequest;

/** Public: apps ask this on start and when they come back to the foreground. A bearer token is optional. */
class MaintenanceController extends ApiController
{
    public static function describe(Spec $spec): void
    {
        $spec->operation('get', '/api/v1/maintenance', 'getMaintenance', [
            'tags' => ['System'],
            'summary' => 'Whether the app is in maintenance mode, and whether it applies to the caller',
            'description' => 'Public. Send the access token, if there is one, so the audience (signed-out, signed-in, everyone except administrators) can be applied to the caller.',
            'responses' => [200 => Spec::ref('Maintenance')],
        ]);
    }

    protected function dispatch(HTTPRequest $request): array
    {
        $this->requireMethod($request, 'GET');
        $member = $this->currentMember($request);
        if (!$member && $this->bearerToken($request)) {
            // An expired or revoked token: answer 401 so the app refreshes its session and asks again, rather
            // than being treated as signed out (which would let it past a "signed-in only" notice).
            throw ApiException::unauthorized();
        }
        return ApiMaintenance::status($member);
    }
}
