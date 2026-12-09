<?php

namespace BradTipper\RestfulFramework\Support;

use BradTipper\RestfulFramework\AppConfig;
use SilverStripe\Core\Environment;

/**
 * Cloudflare Turnstile server-side verification, and the key native apps present instead of a token.
 * Read from AppConfig (`turnstile_secret_key`, `turnstile_hostnames`, `native_app_key`, set in the app's yml),
 * falling back to the same-named upper-case environment variables (DDEV sets test values that way).
 */
final class Turnstile
{
    private static function setting(string $key): string
    {
        try {
            $value = trim((string) AppConfig::get($key));
        } catch (\BadMethodCallException) {
            $value = ''; // no config manifest (plain unit tests): use the environment
        }
        return $value !== '' ? $value : trim((string) Environment::getEnv(strtoupper($key)));
    }

    /**
     * False when the secret is not configured, the token is missing or refused, Cloudflare cannot be
     * reached, or (with `$hostnames` given) the widget was solved on some other host.
     *
     * @param string[] $hostnames
     */
    public static function verify(?string $token, string $remoteIp, array $hostnames = []): bool
    {
        $secret = self::setting('turnstile_secret_key');
        if ($secret === '' || !$token) {
            return false;
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query(['secret' => $secret, 'response' => $token, 'remoteip' => $remoteIp]),
            'timeout' => 8,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
        return self::accepts($body ? json_decode($body, true) : null, $hostnames);
    }

    /**
     * Whether a siteverify reply lets the request through.
     *
     * @param string[] $hostnames
     */
    public static function accepts(mixed $reply, array $hostnames = []): bool
    {
        if (!is_array($reply) || ($reply['success'] ?? false) !== true) {
            return false;
        }
        return $hostnames === [] || in_array(strtolower((string) ($reply['hostname'] ?? '')), $hostnames, true);
    }

    /** The web app's hostnames from `turnstile_hostnames` (comma separated); empty means any. @return string[] */
    public static function webAppHostnames(): array
    {
        $list = explode(',', strtolower(self::setting('turnstile_hostnames')));
        return array_values(array_filter(array_map('trim', $list), static fn (string $host) => $host !== ''));
    }

    /** True when the X-App-Key header matches `native_app_key`. Never true while that is unset. */
    public static function isNativeApp(?string $appKey): bool
    {
        $expected = self::setting('native_app_key');
        return $expected !== '' && is_string($appKey) && hash_equals($expected, $appKey);
    }
}
