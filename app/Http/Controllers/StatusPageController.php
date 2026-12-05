<?php

namespace App\Http\Controllers;

use App\Services\DrRunbookService;
use Illuminate\Contracts\View\View;

class StatusPageController extends Controller
{
    public function __invoke(DrRunbookService $runbook): View
    {
        $data = $runbook->getStatusPageData();

        $checks = ['Panel' => $data['panel']];
        foreach ($data['services'] as $name => $check) {
            $checks[ucfirst($name)] = $check;
        }

        $allUp = true;
        foreach ($checks as $check) {
            if (($check['status'] ?? 'down') !== 'up') {
                $allUp = false;
                break;
            }
        }

        return view('status.index', [
            'checks' => $checks,
            'allUp' => $allUp,
            'uptime' => $data['uptime']['panel_uptime'] ?? 'N/A',
            'checkedAt' => $data['panel']['last_checked'] ?? now()->toIso8601String(),
        ]);
    }
}
