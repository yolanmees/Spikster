<?php

namespace App\Http\Controllers;

use App\Services\CloudflareSyncService;
use App\Services\DomainService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class DomainCloudflareSyncController extends Controller
{
    public function __construct(
        protected DomainService $domains,
        protected CloudflareSyncService $sync
    ) {}

    public function preview(string $domain_id): RedirectResponse
    {
        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        try {
            $result = $this->sync->preview($domain);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->with('cloudflareError', $e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id)
            ->with('cloudflareSync', $result);
    }

    public function sync(Request $request, string $domain_id): RedirectResponse
    {
        $request->validate([
            'confirm' => ['accepted'],
        ]);

        $domain = $this->domains->getDomainById($domain_id);

        if (! $domain) {
            abort(404, 'Domain not found');
        }

        try {
            $result = $this->sync->sync($domain);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('domain.show', $domain_id)
                ->with('cloudflareError', $e->getMessage());
        }

        return redirect()->route('domain.show', $domain_id)
            ->with('cloudflareSync', $result)
            ->with('success', 'Cloudflare DNS updated.');
    }
}
