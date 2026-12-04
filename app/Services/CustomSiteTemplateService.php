<?php

namespace App\Services;

use App\Models\CustomSiteTemplate;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Stores and reads site templates saved by a user.
 *
 * Templates are private to one user. Only the settings allowed by the
 * SiteTemplateService can be saved, so a stored template can never add
 * a field the daemon does not expect.
 */
class CustomSiteTemplateService
{
    private const NAME_PATTERN = '/^[a-zA-Z0-9 ._-]{1,50}$/';

    public function __construct(private SiteTemplateService $templates) {}

    /**
     * Templates saved by one user, newest first.
     *
     * @return Collection<int, CustomSiteTemplate>
     */
    public function forUser(int $userId): Collection
    {
        return CustomSiteTemplate::where('user_id', $userId)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Templates in the same shape as the starter templates on the form.
     *
     * @return array<string, array{name: string, description: string, settings: array<string, string>}>
     */
    public function options(int $userId): array
    {
        $options = [];

        foreach ($this->forUser($userId) as $template) {
            $settings = $this->templates->validateSettings($template->settings);

            if ($settings === []) {
                continue;
            }

            $options['custom:'.$template->id] = [
                'name' => 'My template: '.$template->name,
                'description' => 'Your saved settings.',
                'settings' => $settings,
            ];
        }

        return $options;
    }

    /**
     * Save a named template for one user.
     *
     * @param  array<string, mixed>  $settings
     */
    public function save(int $userId, string $name, array $settings): CustomSiteTemplate
    {
        $name = trim($name);

        if (! preg_match(self::NAME_PATTERN, $name)) {
            throw new InvalidArgumentException('Invalid template name.');
        }

        if (CustomSiteTemplate::where('user_id', $userId)->where('name', $name)->exists()) {
            throw new InvalidArgumentException('You already have a template with that name.');
        }

        $validated = $this->templates->validateSettings($settings);

        if ($validated === []) {
            throw new InvalidArgumentException('A template needs at least one setting.');
        }

        return CustomSiteTemplate::create([
            'user_id' => $userId,
            'name' => $name,
            'settings' => $validated,
        ]);
    }

    /**
     * Delete a template, but only when it belongs to this user.
     */
    public function delete(int $userId, int $id): bool
    {
        return CustomSiteTemplate::where('user_id', $userId)->where('id', $id)->delete() > 0;
    }
}
