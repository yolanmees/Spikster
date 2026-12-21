<?php

namespace App\Livewire\Site;

use App\Jobs\CreateSiteJob;
use App\Models\Server;
use App\Services\CustomSiteTemplateService;
use App\Services\LongTaskService;
use App\Services\ServerService;
use App\Services\SiteService;
use App\Services\SiteTemplateService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Validate;
use Livewire\Component;

class NewSite extends Component
{
    #[Validate('required|string|regex:/^[a-zA-Z0-9\-\.]+$/|max:255')]
    public string $domain = '';

    #[Validate('required|exists:servers,id')]
    public string $serverId = '';

    #[Validate('required|string|in:7.4,8.0,8.1,8.2,8.3,8.4')]
    public string $php = '8.3';

    #[Validate('nullable|string|max:255')]
    public string $basepath = '/public';

    #[Validate('nullable|url|max:500')]
    public string $repository = '';

    #[Validate('nullable|required_with:repository|string|max:255')]
    public string $branch = 'main';

    public bool $isSubmitting = false;

    /** @var Collection<int, Server>|null */
    public $servers = null;

    /** @var array<string, array{name: string, description: string, settings: array<string, string>}> */
    public array $templates = [];

    public string $template = '';

    public string $templateName = '';

    /** @var array<int, string> */
    public array $customTemplates = [];

    /**
     * Mount the component.
     */
    public function mount(ServerService $serverService, SiteTemplateService $templateService, CustomSiteTemplateService $customTemplates): void
    {
        $this->servers = $serverService->getAllServers();
        $this->templates = array_merge($templateService->templates(), $customTemplates->options((int) auth()->id()));
        $this->customTemplates = $customTemplates->forUser((int) auth()->id())
            ->mapWithKeys(fn ($saved) => [$saved->id => $saved->name])
            ->all();

        // Set default server if available
        $defaultServer = $serverService->getDefaultServer();
        if ($defaultServer) {
            $this->serverId = (string) $defaultServer->id;
        }
    }

    /**
     * Render the component.
     */
    public function render(): View
    {
        return view('livewire.site.new-site');
    }

    /**
     * Fill the visible fields from a picked starter template.
     */
    public function applyTemplate(string $key): void
    {
        if (! array_key_exists($key, $this->templates)) {
            $this->template = '';

            return;
        }

        $this->template = $key;
        $settings = $this->templates[$key]['settings'];

        if (isset($settings['php'])) {
            $this->php = $settings['php'];
        }

        if (isset($settings['basepath'])) {
            $this->basepath = $settings['basepath'];
        }
    }

    /**
     * Save the current form settings as a private template.
     */
    public function saveTemplate(CustomSiteTemplateService $customTemplates): void
    {
        $name = trim($this->templateName);

        if ($name === '') {
            $this->addError('templateName', 'Enter a name for the template.');

            return;
        }

        $settings = [];
        foreach (SiteTemplateService::SETTINGS as $field) {
            if (isset($this->{$field}) && $this->{$field} !== '') {
                $settings[$field] = (string) $this->{$field};
            }
        }

        try {
            $saved = $customTemplates->save((int) auth()->id(), $name, $settings);
        } catch (InvalidArgumentException $e) {
            $this->addError('templateName', $e->getMessage());

            return;
        }

        $key = 'custom:'.$saved->id;
        $this->templates[$key] = [
            'name' => 'My template: '.$saved->name,
            'description' => 'Your saved settings.',
            'settings' => $saved->settings,
        ];
        $this->customTemplates[$saved->id] = $saved->name;
        $this->template = $key;
        $this->templateName = '';
        $this->resetErrorBag('templateName');
        session()->flash('success', 'Template saved.');
    }

    /**
     * Delete one of the current user templates.
     */
    public function deleteTemplate(CustomSiteTemplateService $customTemplates, int $id): void
    {
        if (! $customTemplates->delete((int) auth()->id(), $id)) {
            return;
        }

        $key = 'custom:'.$id;
        unset($this->templates[$key], $this->customTemplates[$id]);

        if ($this->template === $key) {
            $this->template = '';
        }

        session()->flash('success', 'Template deleted.');
    }

    /**
     * Submit the form.
     */
    public function submit(SiteService $siteService, ServerService $serverService, SiteTemplateService $templateService, LongTaskService $tasks): void
    {
        if ($this->isSubmitting) {
            return;
        }

        $this->isSubmitting = true;
        $task = null;

        try {
            $validated = $this->validate();

            Log::info('Site creation form submitted', [
                'domain' => strtolower($validated['domain']),
                'server_id' => $validated['serverId'],
                'php' => $validated['php'],
                'template' => $this->template,
            ]);

            // Dispatch to queue worker instead of calling synchronously.
            // The Go daemon reloads PHP-FPM during provisioning, which kills the
            // panel's own PHP-FPM worker mid-request if we run synchronously.
            $creationData = $templateService->applySettings($this->templates[$this->template]['settings'] ?? [], [
                'server_id' => (int) $validated['serverId'],
                'domain' => strtolower($validated['domain']),
                'php' => $validated['php'],
                'basepath' => $validated['basepath'] ?? '/public',
                'repository' => ! empty($validated['repository']) ? $validated['repository'] : null,
                'branch' => ! empty($validated['branch']) ? $validated['branch'] : null,
            ]);

            $task = $tasks->start(
                'site.create',
                'Create site '.$creationData['domain'],
                ['domain' => $creationData['domain']],
                1,
                auth()->user()
            );

            CreateSiteJob::dispatch($creationData, (int) auth()->id(), $task->id);

            session()->flash('success', 'Site creation has been queued successfully.');

            $this->dispatch('site-create-queued');
            $this->redirect(route('site.list'));
        } catch (ValidationException $e) {
            Log::info('Site creation: validation failed', [
                'errors' => $e->errors(),
            ]);
            throw $e;
        } catch (InvalidArgumentException $e) {
            if ($task !== null) {
                $tasks->markFailed($task, $e->getMessage());
            }

            session()->flash('error', 'Error creating site: '.$e->getMessage());
            $this->dispatch('flash-error', message: 'Error creating site: '.$e->getMessage());
        } catch (\Exception $e) {
            if ($task !== null) {
                $tasks->markFailed($task, $e->getMessage());
            }

            Log::error('Site creation failed', [
                'message' => $e->getMessage(),
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $errorMessage = $e->getMessage();

            if (str_contains($errorMessage, 'daemon is not running')) {
                $errorMessage = 'The Spikster daemon is not running on the server. Please contact your system administrator.';
            } elseif (str_contains($errorMessage, 'Cannot connect to daemon')) {
                $errorMessage = 'The Spikster daemon is not responding. Please check that the daemon service is running on the target server.';
            } elseif (str_contains($errorMessage, 'did not respond in time')) {
                $errorMessage = 'The server timed out while creating the site. The server may be overloaded — please try again.';
            } elseif (str_contains($errorMessage, 'Invalid response')) {
                $errorMessage = 'The daemon returned an unexpected response. Please check the server logs.';
            }

            session()->flash('error', 'Error creating site: '.$errorMessage);
            $this->dispatch('flash-error', message: 'Error creating site: '.$errorMessage);
        } finally {
            $this->isSubmitting = false;
        }
    }

    /**
     * Reset the form.
     */
    public function resetForm(?ServerService $serverService = null): void
    {
        $this->reset([
            'domain',
            'php',
            'basepath',
            'repository',
            'branch',
            'template',
            'templateName',
        ]);

        $this->php = '8.3';
        $this->basepath = '/public';
        $this->branch = 'main';

        // Reset to default server
        if ($serverService) {
            $defaultServer = $serverService->getDefaultServer();
            if ($defaultServer) {
                $this->serverId = (string) $defaultServer->id;
            }
        }

        $this->resetValidation();
    }
}
