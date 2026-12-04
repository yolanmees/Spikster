<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\TestCase;

class AuditLogExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_super_admin_can_download_filtered_audit_logs(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');
        $customer = User::factory()->create()->assignRole('Customer');

        $old = AuditLog::create([
            'user_id' => $admin->id,
            'event_type' => 'login',
            'severity' => 'info',
            'description' => 'Signed in from a new device',
            'ip_address' => '192.0.2.10',
        ]);
        $old->created_at = '2026-12-01 10:00:00';
        $old->save();

        $new = AuditLog::create([
            'user_id' => $customer->id,
            'event_type' => 'delete',
            'severity' => 'critical',
            'description' => 'Removed server web01',
            'ip_address' => '192.0.2.20',
        ]);
        $new->created_at = '2026-12-02 10:00:00';
        $new->save();

        $response = $this->actingAs($admin)->get(route('settings.audit.export', [
            'severity' => 'critical',
            'dateFrom' => '2026-12-02',
            'search' => 'Removed',
        ]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="audit-trail-', $response->headers->get('Content-Disposition') ?? '');

        $content = $response->getContent();
        $this->assertStringContainsString('Time,Event,Severity,Actor,Description,IP,Target', $content);
        $this->assertStringContainsString('"2026-12-02 10:00:00",delete,critical', $content);
        $this->assertStringContainsString('"Removed server web01",192.0.2.20', $content);
        $this->assertStringNotContainsString('Signed in from a new device', $content);
    }

    public function test_user_without_export_permission_is_blocked(): void
    {
        $customer = User::factory()->create()->assignRole('Customer');

        AuditLog::create([
            'event_type' => 'login',
            'severity' => 'info',
            'description' => 'Secret audit entry',
        ]);

        $this->actingAs($customer)->get(route('settings.audit.export'))->assertForbidden();
    }

    public function test_export_neutralizes_spreadsheet_formulas(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');

        AuditLog::create([
            'event_type' => 'update',
            'severity' => 'warning',
            'description' => '=HYPERLINK("http://example.test")',
        ]);

        $response = $this->actingAs($admin)->get(route('settings.audit.export'));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString(',=HYPERLINK', $content);
    }

    public function test_export_rejects_invalid_filters(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');

        $this->actingAs($admin)
            ->get(route('settings.audit.export', ['severity' => 'unknown']))
            ->assertRedirect();
    }

    public function test_export_includes_actor_and_target(): void
    {
        $admin = User::factory()->create(['name' => 'Yolan'])->assignRole('Super Admin');

        AuditLog::create([
            'user_id' => $admin->id,
            'event_type' => 'create',
            'severity' => 'info',
            'description' => 'Added site',
            'auditable_type' => Site::class,
            'auditable_id' => 42,
        ]);

        $content = $this->actingAs($admin)
            ->get(route('settings.audit.export'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(',Yolan,"Added site",', $content);
        $this->assertStringContainsString(',Site#42', $content);
    }
}
