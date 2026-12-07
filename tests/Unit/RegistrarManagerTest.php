<?php

namespace Tests\Unit;

use App\Services\Registrar\RegistrarManager;
use App\Services\Registrar\TransIpRegistrar;
use InvalidArgumentException;
use Tests\TestCase;

class RegistrarManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('registrars', [
            'default' => 'transip',
            'providers' => [
                'transip' => [
                    'driver' => 'transip',
                    'login' => 'main-account',
                    'private_key' => 'key-one',
                    'base_url' => 'https://api.example.test/v6',
                ],
                'reseller' => [
                    'driver' => 'transip',
                    'login' => 'reseller-account',
                    'private_key' => 'key-two',
                    'base_url' => 'https://api.example.test/v6',
                ],
            ],
        ]);
    }

    public function test_it_lists_all_configured_providers(): void
    {
        $manager = new RegistrarManager;

        self::assertSame(['transip', 'reseller'], $manager->names());
        self::assertSame('transip', $manager->defaultName());
        self::assertTrue($manager->has('reseller'));
        self::assertFalse($manager->has('missing'));
    }

    public function test_it_builds_the_requested_provider(): void
    {
        $manager = new RegistrarManager;

        self::assertInstanceOf(TransIpRegistrar::class, $manager->provider());
        self::assertInstanceOf(TransIpRegistrar::class, $manager->provider('reseller'));
        self::assertSame('transip', $manager->provider('reseller')->name());
    }

    public function test_it_rejects_an_unknown_provider(): void
    {
        $manager = new RegistrarManager;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown registrar');

        $manager->provider('missing');
    }

    public function test_it_rejects_an_unknown_driver(): void
    {
        config()->set('registrars.providers.other', ['driver' => 'nope']);

        $manager = new RegistrarManager;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported registrar driver');

        $manager->provider('other');
    }
}
