<?php

namespace Tests\Unit;

use App\Models\BackupStorageLocation;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupStorageLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_test_writes_last_test_status(): void
    {
        $directory = sys_get_temp_dir().'/spikster_backup_test_'.uniqid();

        mkdir($directory);

        try {
            $location = BackupStorageLocation::create([
                'name' => 'local',
                'type' => 'local',
                'config' => ['path' => $directory],
                'is_active' => true,
            ]);

            $result = app(BackupService::class)->testStorageConnection($location);

            $this->assertTrue($result);
            $this->assertSame('success', $location->fresh()->last_test_status);
            $this->assertNotNull($location->fresh()->last_test_at);
        } finally {
            rmdir($directory);
        }
    }
}
