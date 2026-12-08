<?php

namespace BradTipper\RestfulFramework\Support;

use SilverStripe\Core\Environment;

/**
 * Cloudflare Turnstile server-side verification, and the key native apps present instead of a token.
 * Everything is read from environment variables, never from config.
 */
final class Turnstile
{
    /**
     * False when the secret is not configured, the token is missing or refused, Cloudflare cannot be
     * reached, or (with `$hostnames` given) the widget was solved on some other host.
     *
     * @param string[] $hostnames
     */
    public static function verify(?string $token, string $remoteIp, array $hostnames = []): bool
    {
        $secret = trim((string) Environment::getEnv('TURNSTILE_SECRET_KEY'));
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

    /** The web app's hostnames from TURNSTILE_HOSTNAMES (comma separated); empty means any. @return string[] */
    public static function webAppHostnames(): array
    {
        $list = explode(',', strtolower((string) Environment::getEnv('TURNSTILE_HOSTNAMES')));
        return array_values(array_filter(array_map('trim', $list), static fn (string $host) => $host !== ''));
    }

    /** True when the X-App-Key header matches NATIVE_APP_KEY. Never true while that variable is unset. */
    public static function isNativeApp(?string $appKey): bool
    {
        $expected = trim((string) Environment::getEnv('NATIVE_APP_KEY'));
        return $expected !== '' && is_string($appKey) && hash_equals($expected, $appKey);
    }
}
