<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Services\MigrationImporterService;
use App\Services\MigrationRemotePreviewService;
use App\Services\MigrationRemoteReader;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MigrationRemotePreviewServiceTest extends TestCase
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

    public function test_preview_returns_a_dry_run_report_from_remote_json(): void
    {
        $server = $this->server();
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->with('/tmp/export.json')->andReturnTrue();
        $reader->shouldReceive('read')->once()->with($server, '/tmp/export.json')
            ->andReturn('{"sites":[{"domain":"remote.example.com"}]}');

        $importer = Mockery::mock(MigrationImporterService::class);
        $importer->shouldReceive('getDryRunReport')->once()->andReturn([
            'dry_run' => true,
            'estimated_imports' => 1,
            'breakdown' => ['sites' => 1],
            'domain_conflicts' => [],
            'dns_conflicts' => [],
        ]);
        $importer->shouldReceive('preflight')->once()->andReturn(['passed' => true]);

        $report = (new MigrationRemotePreviewService($reader, $importer))
            ->preview($server, '/tmp/export.json', 'plesk');

        $this->assertTrue($report['success']);
        $this->assertSame('plesk', $report['source']);
        $this->assertSame('/tmp/export.json', $report['path']);
        $this->assertTrue($report['dry_run']);
        $this->assertSame(1, $report['estimated_imports']);
        $this->assertTrue($report['preflight']['passed']);
    }

    public function test_disallowed_path_is_rejected_before_reading(): void
    {
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->with('/etc/passwd')->andReturnFalse();
        $reader->shouldNotReceive('read');

        $importer = Mockery::mock(MigrationImporterService::class);

        try {
            (new MigrationRemotePreviewService($reader, $importer))
                ->preview($this->server(), '/etc/passwd', 'plesk');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }
    }

    public function test_unreadable_export_is_rejected(): void
    {
        $server = $this->server();
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->andReturnTrue();
        $reader->shouldReceive('read')->once()->with($server, '/tmp/export.json')
            ->andThrow(new RuntimeException('The remote export could not be read.'));

        $importer = Mockery::mock(MigrationImporterService::class);

        try {
            (new MigrationRemotePreviewService($reader, $importer))
                ->preview($server, '/tmp/export.json', 'plesk');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }
    }

    public function test_invalid_json_is_rejected(): void
    {
        $server = $this->server();
        $reader = Mockery::mock(MigrationRemoteReader::class);
        $reader->shouldReceive('isAllowedPath')->once()->andReturnTrue();
        $reader->shouldReceive('read')->once()->with($server, '/tmp/export.json')->andReturn('{not json');

        $importer = Mockery::mock(MigrationImporterService::class);

        try {
            (new MigrationRemotePreviewService($reader, $importer))
                ->preview($server, '/tmp/export.json', 'plesk');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('path', $e->errors());
        }
    }

    public function test_remote_reader_only_allows_plain_json_in_safe_folders(): void
    {
        $reader = new MigrationRemoteReader();

        $this->assertTrue($reader->isAllowedPath('/tmp/export.json'));
        $this->assertTrue($reader->isAllowedPath('/root/plesk-export.json'));
        $this->assertTrue($reader->isAllowedPath('/home/owner/cpanel.json'));
        $this->assertFalse($reader->isAllowedPath('/etc/passwd'));
        $this->assertFalse($reader->isAllowedPath('/tmp/../etc/export.json'));
        $this->assertFalse($reader->isAllowedPath('/tmp/export.sql'));
        $this->assertFalse($reader->isAllowedPath('relative/export.json'));
    }
}
