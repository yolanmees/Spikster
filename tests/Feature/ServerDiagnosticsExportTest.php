<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerDiagnosticsExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_owner_can_download_diagnostics_csv(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $user->id,
            'server_id' => 'srv_diag_test',
            'name' => 'Web One',
            'ip' => '192.0.2.10',
            'provider' => 'Hetzner',
            'location' => 'Frankfurt',
            'php' => '8.4',
            'password' => 'top-secret-password',
            'database' => 'top-secret-db',
        ]);

        ServerMetric::factory()->create([
            'server_id' => $server->id,
            'cpu_percent' => 41.5,
            'memory_percent' => 62.25,
            'disk_percent' => 73.75,
            'load_1' => 1.2,
            'load_5' => 0.8,
            'load_15' => 0.4,
            'uptime_seconds' => 90061,
            'measured_at' => '2026-12-04 04:00:00',
        ]);

        $response = $this->actingAs($user)->get(route('server.diagnostics.export', $server->server_id));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="diagnostics-srv_diag_test-', $response->headers->get('Content-Disposition') ?? '');

        $content = $response->getContent();
        $this->assertStringContainsString('Section,Item,Value,"Measured at"', $content);
        $this->assertStringContainsString('Server,Name,"Web One"', $content);
        $this->assertStringContainsString('Server,"IP Address",192.0.2.10', $content);
        $this->assertStringContainsString('Server,"PHP CLI",8.4', $content);
        $this->assertStringContainsString('Health,Daemon,Online', $content);
        $this->assertStringContainsString('Metrics,CPU,"41.50 %"', $content);
        $this->assertStringContainsString('Metrics,Uptime,"1d 1h 1m"', $content);
        $this->assertStringContainsString('"2026-12-04 04:00:00"', $content);
        $this->assertStringNotContainsString('top-secret-password', $content);
        $this->assertStringNotContainsString('top-secret-db', $content);
    }

    public function test_other_user_cannot_download_diagnostics_csv(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $owner->id,
            'server_id' => 'srv_diag_private',
            'name' => 'Private Server',
            'password' => 'top-secret-password',
        ]);

        $this->actingAs($other)
            ->get(route('server.diagnostics.export', $server->server_id))
            ->assertForbidden();
    }

    public function test_export_without_metrics_reports_no_data(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $content = $this->actingAs($user)
            ->get(route('server.diagnostics.export', $server->server_id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Health,Daemon,"No data"', $content);
        $this->assertStringNotContainsString('Metrics,CPU', $content);
    }

    public function test_export_neutralizes_spreadsheet_formulas(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $user->id,
            'name' => '=HYPERLINK("http://example.test")',
        ]);

        $content = $this->actingAs($user)
            ->get(route('server.diagnostics.export', $server->server_id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString(',=HYPERLINK', $content);
    }
}
