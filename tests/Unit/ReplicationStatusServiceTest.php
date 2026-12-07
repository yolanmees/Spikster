<?php

namespace Tests\Unit;

use App\Services\ReplicationStatusService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReplicationStatusServiceTest extends TestCase
{
    public function test_mysql_replica_status_is_normalized(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SHOW REPLICA STATUS')
            ->andReturn([(object) [
                'Replica_IO_Running' => 'Yes',
                'Replica_SQL_Running' => 'Yes',
                'Seconds_Behind_Source' => '0',
                'Source_Host' => 'db-primary.example.test',
                'Last_Error' => '',
            ]]);

        $status = (new ReplicationStatusService)->status();

        $this->assertTrue($status['available']);
        $this->assertTrue($status['configured']);
        $this->assertTrue($status['healthy']);
        $this->assertSame('Yes', $status['io_running']);
        $this->assertSame('Yes', $status['sql_running']);
        $this->assertSame(0, $status['seconds_behind']);
        $this->assertSame('db-primary.example.test', $status['source_host']);
        $this->assertSame('', $status['last_error']);
    }

    public function test_mariadb_field_names_are_normalized(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SHOW REPLICA STATUS')
            ->andReturn([]);
        DB::shouldReceive('select')
            ->once()
            ->with('SHOW SLAVE STATUS')
            ->andReturn([(object) [
                'Slave_IO_Running' => 'Yes',
                'Slave_SQL_Running' => 'No',
                'Seconds_Behind_Master' => null,
                'Master_Host' => 'mariadb-primary.example.test',
                'Last_SQL_Error' => 'Error running query',
            ]]);

        $status = (new ReplicationStatusService)->status();

        $this->assertTrue($status['configured']);
        $this->assertFalse($status['healthy']);
        $this->assertSame('No', $status['sql_running']);
        $this->assertNull($status['seconds_behind']);
        $this->assertSame('mariadb-primary.example.test', $status['source_host']);
        $this->assertSame('Error running query', $status['last_error']);
    }

    public function test_no_replica_is_reported_when_both_queries_are_empty(): void
    {
        DB::shouldReceive('select')->once()->with('SHOW REPLICA STATUS')->andReturn([]);
        DB::shouldReceive('select')->once()->with('SHOW SLAVE STATUS')->andReturn([]);

        $status = (new ReplicationStatusService)->status();

        $this->assertTrue($status['available']);
        $this->assertFalse($status['configured']);
        $this->assertFalse($status['healthy']);
    }

    public function test_an_unsupported_database_is_reported_as_unavailable(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with('SHOW REPLICA STATUS')
            ->andThrow(new \RuntimeException('unknown statement'));

        $status = (new ReplicationStatusService)->status();

        $this->assertFalse($status['available']);
        $this->assertFalse($status['configured']);
        $this->assertSame('', $status['last_error']);
    }
}
