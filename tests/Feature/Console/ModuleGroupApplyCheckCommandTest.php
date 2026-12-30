<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleGroupApplyCheckCommandTest extends TestCase
{
    public function test_verifies_applied_group_export(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'category' => 'tools'],
            ['slug' => 'pkg-b', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'group' => 'tools'],
            ['slug' => 'pkg-b', 'group' => 'cms'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:group-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_reports_mismatch(): void
    {
        $snapshot = [
            ['slug' => 'pkg-a', 'category' => 'cms'],
        ];

        $path = tempnam(sys_get_temp_dir(), 'snap');
        File::put($path, json_encode($snapshot));

        $export = [
            ['slug' => 'pkg-a', 'group' => 'tools'],
        ];

        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode($export));

        $this->assertSame(0, Artisan::call('module:group-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }

    public function test_fails_when_snapshot_missing(): void
    {
        $path = '/tmp/does-not-exist-'.uniqid();
        $exportPath = tempnam(sys_get_temp_dir(), 'exp');
        File::put($exportPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:group-apply-check', ['--path' => $path, '--export' => $exportPath]));
    }
}
