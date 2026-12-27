<?php

namespace Tests\Feature\Console;

use App\Models\Module;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleInstalledCommandTest extends TestCase
{
    public function test_lists_installed_modules(): void
    {
        Module::create([
            'name' => 'Demo',
            'alias' => 'demo',
            'version' => '1.0.0',
            'is_installed' => true,
            'is_active' => true,
        ]);

        $this->assertSame(0, Artisan::call('module:installed'));
    }

    public function test_reports_empty_when_none_installed(): void
    {
        $this->assertSame(0, Artisan::call('module:installed'));
    }
}
