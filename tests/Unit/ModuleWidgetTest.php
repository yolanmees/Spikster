<?php

namespace Tests\Unit;

use App\Models\ModuleWidget;

class ModuleWidgetTest extends UnitTestCase
{
    public function test_width_classes(): void
    {
        $this->assertSame('col-span-12 md:col-span-6 lg:col-span-3', (new ModuleWidget(['width' => 'quarter']))->getWidthClass());
        $this->assertSame('col-span-12 md:col-span-6', (new ModuleWidget(['width' => 'half']))->getWidthClass());
        $this->assertSame('col-span-12 md:col-span-6 lg:col-span-9', (new ModuleWidget(['width' => 'three-quarter']))->getWidthClass());
        $this->assertSame('col-span-12', (new ModuleWidget(['width' => 'full']))->getWidthClass());
        $this->assertSame('col-span-12 md:col-span-6', (new ModuleWidget(['width' => 'unknown']))->getWidthClass());
    }

    public function test_height_classes(): void
    {
        $this->assertSame('h-48', (new ModuleWidget(['height' => 'small']))->getHeightClass());
        $this->assertSame('h-64', (new ModuleWidget(['height' => 'medium']))->getHeightClass());
        $this->assertSame('h-96', (new ModuleWidget(['height' => 'large']))->getHeightClass());
        $this->assertSame('h-auto', (new ModuleWidget(['height' => 'auto']))->getHeightClass());
        $this->assertSame('h-64', (new ModuleWidget(['height' => 'unknown']))->getHeightClass());
    }
}
