<?php

namespace Tests\Feature\Console;

use App\Models\Module;
use App\Models\ModuleMarketplace;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleDoctorCommandTest extends TestCase
{
    public function test_clean_package_passes_doctor(): void
    {
        ModuleMarketplace::query()->create([
            'package_name' => 'clean-app',
            'slug' => 'clean-app',
            'display_name' => 'Clean App',
            'description' => 'Clean app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:doctor', ['package' => 'clean-app']));
    }

    public function test_installed_package_fails_doctor(): void
    {
        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
        ]);

        ModuleMarketplace::query()->create([
            'package_name' => 'demo',
            'slug' => 'demo',
            'display_name' => 'Demo',
            'description' => 'Demo app.',
            'author' => 'Spikster',
            'version' => '1.0.0',
            'is_active' => true,
        ]);

        $this->assertSame(1, Artisan::call('module:doctor', ['package' => 'demo']));
    }
}
