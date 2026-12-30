<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleSealDiffAllCommandTest extends TestCase
{
    public function test_reports_added_removed_changed(): void
    {
        $dirA = sys_get_temp_dir().'/seals-a-'.uniqid();
        $dirB = sys_get_temp_dir().'/seals-b-'.uniqid();
        File::makeDirectory($dirA);
        File::makeDirectory($dirB);

        File::put($dirA.'/a.seal.json', json_encode(['sha256' => 'hash1', 'key_id' => 'key1']));
        File::put($dirA.'/b.seal.json', json_encode(['sha256' => 'hash2', 'key_id' => 'key2']));

        File::put($dirB.'/b.seal.json', json_encode(['sha256' => 'hash2b', 'key_id' => 'key2']));
        File::put($dirB.'/c.seal.json', json_encode(['sha256' => 'hash3', 'key_id' => 'key3']));

        $this->assertSame(0, Artisan::call('module:seal-diff-all', ['--path' => $dirA, '--against' => $dirB]));
    }

    public function test_reports_no_changes(): void
    {
        $dirA = sys_get_temp_dir().'/seals-a-'.uniqid();
        $dirB = sys_get_temp_dir().'/seals-b-'.uniqid();
        File::makeDirectory($dirA);
        File::makeDirectory($dirB);

        File::put($dirA.'/a.seal.json', json_encode(['sha256' => 'hash1', 'key_id' => 'key1']));
        File::put($dirB.'/a.seal.json', json_encode(['sha256' => 'hash1', 'key_id' => 'key1']));

        $this->assertSame(0, Artisan::call('module:seal-diff-all', ['--path' => $dirA, '--against' => $dirB]));
    }

    public function test_fails_when_path_missing(): void
    {
        $dir = '/tmp/does-not-exist-'.uniqid();

        $this->assertSame(1, Artisan::call('module:seal-diff-all', ['--path' => $dir, '--against' => $dir]));
    }
}
