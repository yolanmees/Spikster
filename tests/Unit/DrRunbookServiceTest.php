<?php

namespace Tests\Unit;

use App\Services\DrRunbookService;
use Tests\TestCase;

class DrRunbookServiceTest extends TestCase
{
    public function test_replica_failure_runbook_is_available(): void
    {
        $runbook = app(DrRunbookService::class)->getRunbooks()['replica_failure'];

        $this->assertSame('Replica Failure', $runbook['title']);
        $this->assertSame('P2', $runbook['severity']);
        $this->assertGreaterThanOrEqual(8, count($runbook['steps']));
        $this->assertContains('Open the replica.alert webhook and the Failover Status card on the server page', $runbook['steps']);
        $this->assertContains('Do not promote a replica from the panel, any switch stays a manual decision', $runbook['steps']);
        $this->assertContains('Verify recovery with the failover health API before closing the incident', $runbook['steps']);
    }

    public function test_server_failure_runbook_checks_replica_health(): void
    {
        $runbooks = app(DrRunbookService::class)->getRunbooks();

        $this->assertContains(
            'Check replica health on the Failover Status card before any manual switch',
            $runbooks['server_failure']['steps']
        );
    }

    public function test_incident_detection_includes_the_replica_webhook(): void
    {
        $process = app(DrRunbookService::class)->getIncidentResponseProcess();

        $this->assertContains('Replica alert webhook', $process['detect']);
    }
}
