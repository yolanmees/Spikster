<?php

namespace Tests\Unit;

use App\Models\Backup;

class BackupTest extends UnitTestCase
{
    public function test_type_badge_colors(): void
    {
        $this->assertSame('blue', (new Backup(['type' => 'full']))->getTypeBadgeColor());
        $this->assertSame('green', (new Backup(['type' => 'incremental']))->getTypeBadgeColor());
        $this->assertSame('purple', (new Backup(['type' => 'database']))->getTypeBadgeColor());
        $this->assertSame('yellow', (new Backup(['type' => 'files']))->getTypeBadgeColor());
        $this->assertSame('gray', (new Backup(['type' => 'unknown']))->getTypeBadgeColor());
    }

    public function test_status_badge_colors(): void
    {
        $this->assertSame('green', (new Backup(['status' => 'completed']))->getStatusBadgeColor());
        $this->assertSame('blue', (new Backup(['status' => 'in_progress']))->getStatusBadgeColor());
        $this->assertSame('red', (new Backup(['status' => 'failed']))->getStatusBadgeColor());
        $this->assertSame('yellow', (new Backup(['status' => 'pending']))->getStatusBadgeColor());
        $this->assertSame('gray', (new Backup(['status' => 'deleted']))->getStatusBadgeColor());
        $this->assertSame('gray', (new Backup(['status' => 'unknown']))->getStatusBadgeColor());
    }

    public function test_duration_is_null_without_both_timestamps(): void
    {
        $this->assertNull((new Backup)->getDuration());
        $this->assertNull((new Backup(['started_at' => '2026-01-01 00:00:00']))->getDuration());
        $this->assertNull((new Backup(['completed_at' => '2026-01-01 00:00:00']))->getDuration());
    }

    public function test_duration_returns_whole_seconds(): void
    {
        $backup = new Backup([
            'started_at' => '2026-01-01 00:00:00',
            'completed_at' => '2026-01-01 00:01:05',
        ]);

        $this->assertSame(65, $backup->getDuration());
        $this->assertSame('1 min 5 sec', $backup->getFormattedDuration());
    }
}
