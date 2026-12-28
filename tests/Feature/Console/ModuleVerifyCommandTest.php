<?php

namespace Tests\Feature\Console;

use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleVerifyCommandTest extends TestCase
{
    public function test_reports_valid_when_signature_verified(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['signature' => ['verified' => true], 'checksum' => 'abc'],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:verify', ['package' => 'demo']));
    }

    public function test_reports_invalid_when_signature_not_verified(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'compatibility' => ['signature' => ['verified' => false]],
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:verify', ['package' => 'demo']));
    }

    public function test_reports_no_verification_data(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:verify', ['package' => 'demo']));
    }

    public function test_fails_for_unknown_package(): void
    {
        $this->assertSame(1, Artisan::call('module:verify', ['package' => 'missing']));
    }
}
