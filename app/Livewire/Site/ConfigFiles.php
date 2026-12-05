<?php

namespace App\Livewire\Site;

use App\Models\Site;
use App\Services\ConfigFileService;
use Livewire\Component;

class ConfigFiles extends Component
{
    public Site $site;

    public string $file = '.htaccess';

    public string $content = '';

    public ?string $message = null;

    public bool $error = false;

    public function mount(): void
    {
        $this->load(app(ConfigFileService::class));
    }

    public function selectFile(string $file, ConfigFileService $files): void
    {
        $this->message = null;
        $this->error = false;

        try {
            $this->file = ConfigFileService::fileName($file);
            $this->load($files);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        }
    }

    public function save(ConfigFileService $files): void
    {
        $this->message = null;
        $this->error = false;

        try {
            if ($files->write($this->site, $this->file, $this->content)) {
                $this->message = $this->file.' saved.';
            } else {
                $this->error = true;
                $this->message = 'Could not save config file. Check the site folder.';
            }
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = true;
            $this->message = $e->getMessage();
        }
    }

    /** @return list<string> */
    public function files(): array
    {
        return ConfigFileService::FILES;
    }

    public function render()
    {
        return view('livewire.site.config-files');
    }

    private function load(ConfigFileService $files): void
    {
        $this->content = $files->read($this->site, $this->file);
    }
}
