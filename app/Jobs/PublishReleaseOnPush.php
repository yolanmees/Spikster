<?php

namespace App\Jobs;

use App\Models\Site;
use App\Services\ZeroDowntimeReleaseService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PublishReleaseOnPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public string $siteId,
        public string $branch,
        public string $commitHash,
    ) {}

    public function handle(ZeroDowntimeReleaseService $releases): void
    {
        $site = Site::where('site_id', $this->siteId)->first();

        if (! $site) {
            return;
        }

        $result = $releases->activate($site, $this->branch, null, 'webhook', $this->commitHash);

        if (! $result['success']) {
            Log::warning('Push publish failed for site '.$this->siteId.': '.$result['message'], [
                'site_id' => $this->siteId,
                'commit_hash' => $this->commitHash,
            ]);
        }
    }
}
