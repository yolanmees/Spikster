<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotCommandTest extends TestCase
{
    public function test_writes_snapshot_to_file(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = [
            'sha256' => hash('sha256', 'catalog data'),
            'key_id' => 'test-key',
            'signed_at' => '2026-01-01T00:00:00+00:00',
        ];
        File::put($dir.'/a.seal.json', json_encode($seal));
        File::put($dir.'/b.seal.json', json_encode($seal));

        $out = tempnam(sys_get_temp_dir(), 'snap');

        $this->assertSame(0, Artisan::call('module:snapshot', ['--path' => $dir, '--out' => $out]));
        $this->assertFileExists($out);

        $data = json_decode(File::get($out), true);
        $this->assertIsArray($data);
        $this->assertCount(2, $data);
        $this->assertSame('a.seal.json', $data[0]['file']);
    }

    public function test_outputs_to_stdout(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $this->assertSame(0, Artisan::call('module:snapshot', ['--path' => $dir]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:snapshot', ['--path' => $dir]));
    }
}
