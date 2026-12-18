<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Services\ModuleRegistry;
use Tests\TestCase;

class ModuleConcurrencyTest extends TestCase
{
    public function test_double_module_registration_yields_single_row(): void
    {
        $registry = app(ModuleRegistry::class);

        $first = $registry->register('Greeter');
        $second = $registry->register('Greeter');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Module::query()->where('alias', 'Greeter')->count());
    }
}
