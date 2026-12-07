<?php

namespace App\Jobs;

use App\Services\AppCatalogService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class InstallCatalogAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $appKey,
        public array $data,
        public int $userId = 0,
    ) {}

    public function handle(AppCatalogService $catalog): void
    {
        try {
            $result = $catalog->install($this->appKey, $this->data);
        } catch (\Throwable $e) {
            Log::error('Catalog app install failed', [
                'app' => $this->appKey,
                'domain' => $this->data['domain'] ?? '',
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        Log::info('Catalog app installed', [
            'app' => $this->appKey,
            'site_id' => $result['site_id'] ?? '',
        ]);
    }
}
