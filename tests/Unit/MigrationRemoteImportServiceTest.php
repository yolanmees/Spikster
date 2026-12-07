<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Services\MigrationImporterService;
use App\Services\MigrationRemotePreviewService;
use App\Services\MigrationRemoteReader;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MigrationRemoteImportServiceTest extends TestCase
{
    private function server(): Server
    {
        return new Server([
            'server_id' => 'srv_1',
            'name' => 'Remote',
            'ip' => '10.0.0.2',
            'password' => 'secret',
        ]);
    }

    /**
     * @param  array<int, string>  $domainConflicts
     * @param  array<int, string>  $dnsConflicts
     * @return array<string, mixed>
     */
    private function report(array $domainConflicts = [], array $dnsConflicts = []): array
    {
        return [
            'dry_run' => true,
            'estimated_imports' => 4,
            'breakdown' => ['sites' => 1, 'databases' => 1, 'dns_records' => 1, 'mailboxes' => 1],
            'domain_conflicts' => $domainConflicts,
            'dns_conflicts' => $dnsConflicts,
        ];
    }

    public function test_import_reads_the_remote_export_and_imports_it(): void
    {
        $server = $this->server();
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->with('/tmp/export.json')->andReturnTrue();
        $reader->shouldReceive('read')->once()->with($server, '/tmp/export.json')
            ->andReturn('{"sites":[{"domain":"remote.example.com"}],"databases":[{"name":"remote_db"}]}');

        $importer = Mockery::mock(MigrationImporterService::class);
        $importer->shouldReceive('getDryRunReport')->once()->andReturn($this->report());
        $importer->shouldReceive('import')->once()
            ->with(
                $this->callback(fn (array $data): bool => isset($data['sites'][0]['domain'], $data['databases'][0]['name'])),
                'plesk'
            )
            ->andReturn([
                'success_count' => 2,
                'fail_count' => 0,
                'log' => [],
                'completed' => true,
            ]);

        $result = (new MigrationRemotePreviewService($reader, $importer))
            ->import($server, '/tmp/export.json', 'plesk');

        $this->assertTrue($result['success']);
        $this->assertSame('plesk', $result['source']);
        $this->assertSame('/tmp/export.json', $result['path']);
        $this->assertFalse($result['dry_run']);
        $this->assertSame(2, $result['success_count']);
        $this->assertTrue($result['completed']);
    }

    public function test_conflicts_block_the_remote_import(): void
    {
        $server = $this->server();
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->andReturnTrue();
        $reader->shouldReceive('read')->once()->with($server, '/tmp/export.json')
            ->andReturn('{"sites":[{"domain":"remote.example.com"}]}');

        $importer = Mockery::mock(MigrationImporterService::class);
        $importer->shouldReceive('getDryRunReport')->once()
            ->andReturn($this->report(['remote.example.com']));
        $importer->shouldNotReceive('import');

        try {
            (new MigrationRemotePreviewService($reader, $importer))
                ->import($server, '/tmp/export.json', 'plesk');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }
    }

    public function test_disallowed_path_is_rejected_before_reading(): void
    {
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->with('/etc/passwd')->andReturnFalse();
        $reader->shouldNotReceive('read');

        $importer = Mockery::mock(MigrationImporterService::class);
        $importer->shouldNotReceive('getDryRunReport');
        $importer->shouldNotReceive('import');

        try {
            (new MigrationRemotePreviewService($reader, $importer))
                ->import($this->server(), '/etc/passwd', 'plesk');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }
    }
}
