<?php

namespace Tests\Unit;

use App\Models\BackupCode;
use App\Models\BackupSchedule;
use App\Models\BackupStorageLocation;
use App\Models\Deployment;
use Tests\TestCase;

class BaselineModelTypesTest extends TestCase
{
    public function test_backup_code_has_four_digit_suffix(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $code = BackupCode::generateCode();

            $this->assertMatchesRegularExpression('/^[A-Z0-9]{4}-\d{4}$/', $code);
        }
    }

    public function test_custom_schedule_uses_cron_description(): void
    {
        $schedule = new BackupSchedule(['frequency' => 'custom', 'cron_expression' => '0 3 * * *']);

        $this->assertSame('Custom: 0 3 * * *', $schedule->getScheduleDescription());
    }

    public function test_local_storage_is_supported(): void
    {
        $directory = sys_get_temp_dir().'/spikster_baseline17_'.uniqid();

        mkdir($directory);

        try {
            $location = BackupStorageLocation::create([
                'name' => 'local',
                'type' => 'local',
                'config' => ['path' => $directory],
                'is_active' => true,
            ]);

            $this->assertTrue($location->testConnection());
            $this->assertSame('success', $location->fresh()->last_test_status);
        } finally {
            rmdir($directory);
        }
    }

    public function test_deployment_duration_is_an_integer(): void
    {
        $deployment = new Deployment([
            'started_at' => now()->subMinutes(2),
            'completed_at' => now(),
        ]);

        $this->assertIsInt($deployment->getDuration());
        $this->assertSame('2m 0s', $deployment->getFormattedDuration());
    }
}
