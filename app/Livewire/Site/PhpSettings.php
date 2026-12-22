<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\PhpSettingsService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PhpSettings extends Component
{
    public string $siteId;

    /** @var array<string, string> */
    public array $values = [];

    public bool $busy = false;

    public ?string $message = null;

    public bool $error = false;

    public function mount(): void
    {
        $this->values = $this->currentValues($this->site());
    }

    public function site(): Site
    {
        return Site::where('site_id', $this->siteId)->firstOrFail();
    }

    public function save(PhpSettingsService $service): void
    {
        if ($this->busy) {
            return;
        }

        $site = $this->site();

        $this->busy = true;
        $this->message = null;
        $this->error = false;

        try {
            if ($service->save($site, $this->values)) {
                $this->message = 'PHP settings saved.';
            } else {
                $this->message = 'Could not update PHP settings. Check the daemon and PHP FPM config.';
                $this->error = true;
            }
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();
            $this->error = true;
        } catch (\RuntimeException $e) {
            $this->message = $e->getMessage();
            $this->error = true;
        } catch (\Throwable $e) {
            $this->message = 'Could not update PHP settings. Check the daemon and PHP FPM config.';
            $this->error = true;
        } finally {
            $this->busy = false;
            $this->values = $this->currentValues($site->fresh() ?? $site);
        }
    }

    /** @return array<string, string> */
    private function currentValues(Site $site): array
    {
        $values = [];

        foreach (PhpSettingsService::FIELDS as $field) {
            $values[$field] = $site->{$field} !== null ? (string) $site->{$field} : '';
        }

        return $values;
    }

    public function render(): View
    {
        return view('livewire.site.php-settings');
    }
}
