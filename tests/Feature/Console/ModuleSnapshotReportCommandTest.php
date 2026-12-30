<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSnapshotReportCommandTest extends TestCase
{
    public function test_reports_valid_invalid_missing_extra(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.seal.json', json_encode(['sha256' => 'hash1', 'key_id' => 'key1']));
        File::put($dir.'/b.seal.json', json_encode(['sha256' => 'hash2b', 'key_id' => 'key2']));
        File::put($dir.'/extra.seal.json', json_encode(['sha256' => 'hash3', 'key_id' => 'key3']));

        $snapshot = [
            ['file' => 'a.seal.json', 'sha256' => 'hash1', 'key_id' => 'key1'],
            ['file' => 'b.seal.json', 'sha256' => 'hash2', 'key_id' => 'key2'],
            ['file' => 'missing.seal.json', 'sha256' => 'hash4', 'key_id' => 'key4'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:snapshot-report', ['--path' => $dir, '--snapshot' => $snapshotPath]));
    }

    public function test_reports_no_changes(): void
    {
        $dir = sys_get_temp_dir().'/seals-'.uniqid();
        File::makeDirectory($dir);

        File::put($dir.'/a.seal.json', json_encode(['sha256' => 'hash1', 'key_id' => 'key1']));

        $snapshot = [
            ['file' => 'a.seal.json', 'sha256' => 'hash1', 'key_id' => 'key1'],
        ];

        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode($snapshot));

        $this->assertSame(0, Artisan::call('module:snapshot-report', ['--path' => $dir, '--snapshot' => $snapshotPath]));
    }

    public function test_fails_when_directory_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();
        $snapshotPath = tempnam(sys_get_temp_dir(), 'snap');
        File::put($snapshotPath, json_encode([]));

        $this->assertSame(1, Artisan::call('module:snapshot-report', ['--path' => $dir, '--snapshot' => $snapshotPath]));
    }
}
