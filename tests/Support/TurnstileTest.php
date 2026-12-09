<?php

namespace BradTipper\RestfulFramework\Tests\Support;

use BradTipper\RestfulFramework\AppConfig;
use BradTipper\RestfulFramework\Support\Turnstile;
use PHPUnit\Framework\TestCase;
use SilverStripe\Core\Environment;

final class TurnstileTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['TURNSTILE_SECRET_KEY', 'TURNSTILE_HOSTNAMES', 'NATIVE_APP_KEY'] as $name) {
            Environment::setEnv($name, '');
        }
        foreach (['turnstile_secret_key', 'turnstile_hostnames', 'native_app_key'] as $key) {
            AppConfig::config()->set($key, '');
        }
    }

    public function testRefusesWithoutASecretOrToken(): void
    {
        Environment::setEnv('TURNSTILE_SECRET_KEY', '');
        $this->assertFalse(Turnstile::verify('token', '127.0.0.1'));
        Environment::setEnv('TURNSTILE_SECRET_KEY', 'secret');
        $this->assertFalse(Turnstile::verify(null, '127.0.0.1'));
        $this->assertFalse(Turnstile::verify('', '127.0.0.1'));
    }

    public function testReplyMustSucceedAndMatchAListedHostname(): void
    {
        $reply = ['success' => true, 'hostname' => 'use.example.app'];
        $this->assertTrue(Turnstile::accepts($reply));
        $this->assertTrue(Turnstile::accepts($reply, ['use.example.app']));
        $this->assertFalse(Turnstile::accepts($reply, ['example.app']));
        $this->assertFalse(Turnstile::accepts(['success' => true], ['use.example.app']));
        $this->assertFalse(Turnstile::accepts(['success' => false, 'hostname' => 'use.example.app']));
        $this->assertFalse(Turnstile::accepts(null));
    }

    public function testHostnamesAreReadFromTheEnvironment(): void
    {
        Environment::setEnv('TURNSTILE_HOSTNAMES', '');
        $this->assertSame([], Turnstile::webAppHostnames());
        Environment::setEnv('TURNSTILE_HOSTNAMES', 'Use.Example.app, localhost ,');
        $this->assertSame(['use.example.app', 'localhost'], Turnstile::webAppHostnames());
    }

    public function testNativeKeyMustBeSetAndMatch(): void
    {
        Environment::setEnv('NATIVE_APP_KEY', '');
        $this->assertFalse(Turnstile::isNativeApp(''));
        $this->assertFalse(Turnstile::isNativeApp(null));
        Environment::setEnv('NATIVE_APP_KEY', 'native-key');
        $this->assertTrue(Turnstile::isNativeApp('native-key'));
        $this->assertFalse(Turnstile::isNativeApp('native-kez'));
        $this->assertFalse(Turnstile::isNativeApp(null));
    }

    public function testYmlConfigWinsOverTheEnvironment(): void
    {
        Environment::setEnv('NATIVE_APP_KEY', 'from-env');
        AppConfig::config()->set('native_app_key', 'from-yml');
        $this->assertTrue(Turnstile::isNativeApp('from-yml'));
        $this->assertFalse(Turnstile::isNativeApp('from-env'));
        AppConfig::config()->set('turnstile_hostnames', 'Use.Example.app');
        $this->assertSame(['use.example.app'], Turnstile::webAppHostnames());
    }
}
