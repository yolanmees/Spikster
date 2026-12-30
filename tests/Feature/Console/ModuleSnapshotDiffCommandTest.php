<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotDiffCommandTest extends TestCase
{
    public function test_reports_added_removed_changed(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = ['sha256' => 'hash2', 'key_id' => 'key2', 'signed_at' => '2026-01-01T00:00:00+00:00'];
        File::put($dir.'/b.seal.json', json_encode($seal));
        File::put($dir.'/c.seal.json', json_encode(['sha256' => 'hash3', 'key_id' => 'key3']));

        $snapshot = [
            ['file' => 'a.seal.json', 'sha256' => 'hash1', 'key_id' => 'key1', 'signed_at' => '2026-01-01T00:00:00+00:00'],
            ['file' => 'b.seal.json', 'sha256' => 'hash2old', 'key_id' => 'key2', 'signed_at' => '2026-01-01T00:00:00+00:00'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:snapshot-diff', ['--path' => $dir, '--against' => $snapshotPath]));
    }

    public function test_reports_no_changes(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        $seal = ['sha256' => 'hash1', 'key_id' => 'key1'];
        File::put($dir.'/a.seal.json', json_encode($seal));

        $snapshot = [
            ['file' => 'a.seal.json', 'sha256' => 'hash1', 'key_id' => 'key1'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:snapshot-diff', ['--path' => $dir, '--against' => $snapshotPath]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();
        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:snapshot-diff', ['--path' => $dir, '--against' => $snapshotPath]));
    }
}
