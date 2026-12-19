<?php

namespace App\Services;

use App\Models\EmailRateLimit;
use App\Models\EmailRateLimitEvent;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class EmailRateLimitService
{
    public function __construct(
        private WebhookService $webhooks,
        private EmailSendBlockService $blocks
    ) {}

    /**
     * Get all rules configured for a site.
     *
     * @return Collection<int, EmailRateLimit>
     */
    public function rulesForSite(Site $site): Collection
    {
        return EmailRateLimit::where('site_id', $site->id)
            ->orderBy('scope')
            ->orderBy('target')
            ->get();
    }

    /**
     * Get rules with their current send counts.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statusForSite(Site $site): array
    {
        return $this->rulesForSite($site)
            ->map(fn (EmailRateLimit $rule): array => $this->ruleStatus($rule))
            ->values()
            ->all();
    }

    /**
     * Create or update one mailbox or domain rule.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(Site $site, array $input): EmailRateLimit
    {
        $scope = strtolower(trim((string) ($input['scope'] ?? '')));
        $target = $this->normalizeTarget($site, $scope, (string) ($input['target'] ?? ''));

        $hourly = $this->positiveLimit($input['hourly_limit'] ?? null);
        $daily = $this->positiveLimit($input['daily_limit'] ?? null);

        if ($hourly === null && $daily === null) {
            throw new InvalidArgumentException('Set an hourly or a daily limit.');
        }

        $warn = (int) ($input['warn_percent'] ?? 80);
        if ($warn < 1 || $warn > 100) {
            throw new InvalidArgumentException('The warning level must be between 1 and 100.');
        }

        return EmailRateLimit::updateOrCreate(
            ['site_id' => $site->id, 'scope' => $scope, 'target' => $target],
            [
                'hourly_limit' => $hourly,
                'daily_limit' => $daily,
                'warn_percent' => $warn,
                'enabled' => (bool) ($input['enabled'] ?? true),
            ]
        );
    }

    /**
     * Delete a rule that belongs to this site.
     */
    public function remove(Site $site, int $id): bool
    {
        return EmailRateLimit::where('site_id', $site->id)->where('id', $id)->delete() > 0;
    }

    /**
     * Check a sender without counting a send.
     *
     * @return array<string, mixed>
     */
    public function preview(Site $site, string $sender): array
    {
        return $this->decision($site, $sender, $this->matchingRules($site, $sender));
    }

    /**
     * Check a sender, count one send and alert on a warning or a block.
     *
     * @return array<string, mixed>
     */
    public function registerSend(Site $site, string $sender): array
    {
        $rules = $this->matchingRules($site, $sender);
        $before = $this->decision($site, $sender, $rules);

        if (! $before['allowed']) {
            $this->notifyRules($before);

            return $before;
        }

        foreach ($rules as $rule) {
            EmailRateLimitEvent::create([
                'email_rate_limit_id' => $rule->id,
                'sent_at' => now(),
            ]);
        }

        if ($rules->isNotEmpty()) {
            EmailRateLimitEvent::whereHas('rateLimit', function (Builder $query) use ($site): void {
                $query->where('site_id', $site->id);
            })->where('sent_at', '<', now()->subDay())->delete();
        }

        $decision = $this->decision($site, $sender, $rules);
        $decision['allowed'] = true;
        /** @var array<int, array<string, mixed>> \$rules */
        $rules = $decision['rules'];
        $decision['warning'] = $decision['warning'] || collect($rules)
            ->contains(fn (array $rule): bool => $rule['hour']['level'] !== 'ok' || $rule['day']['level'] !== 'ok');
        $decision['message'] = $decision['warning'] ? 'The sender has reached a rate limit.' : 'Sending is allowed.';
        $this->notifyRules($decision, true);

        return $decision;
    }

    /**
     * Build a status row for one rule.
     *
     * @return array<string, mixed>
     */
    private function ruleStatus(EmailRateLimit $rule): array
    {
        return [
            'id' => $rule->id,
            'site_id' => $rule->site_id,
            'scope' => $rule->scope,
            'target' => $rule->target,
            'hourly_limit' => $rule->hourly_limit,
            'daily_limit' => $rule->daily_limit,
            'warn_percent' => $rule->warn_percent,
            'enabled' => $rule->enabled,
            'hour' => $this->windowStatus($rule, 'hour'),
            'day' => $this->windowStatus($rule, 'day'),
        ];
    }

    /**
     * Build the decision for a sender and the rules that apply to it.
     *
     * @param  Collection<int, EmailRateLimit>  $rules
     * @return array<string, mixed>
     */
    private function decision(Site $site, string $sender, Collection $rules): array
    {
        $sender = strtolower(trim($sender));
        $domain = str_contains($sender, '@')
            ? substr($sender, (int) strrpos($sender, '@') + 1)
            : strtolower($site->domain);

        $blocked = $this->blocks->isBlocked($site, $sender);
        $allowed = ! $blocked;
        $warning = false;
        $rows = [];

        foreach ($rules as $rule) {
            $row = $this->ruleStatus($rule);
            foreach (['hour', 'day'] as $window) {
                /** @var array<string, mixed> $status */
                $status = $row[$window];
                if ($status['level'] === 'limit') {
                    $allowed = false;
                } elseif ($status['level'] === 'warning') {
                    $warning = true;
                }
            }
            $rows[] = $row;
        }

        return [
            'site_id' => $site->site_id,
            'sender' => $sender,
            'domain' => $domain,
            'allowed' => $allowed,
            'warning' => $warning,
            'blocked' => $blocked,
            'message' => $blocked
                ? 'Sending is blocked for this mailbox.'
                : ($allowed
                    ? ($warning ? 'The sender is close to a rate limit.' : 'Sending is allowed.')
                    : 'The outbound rate limit is reached.'),
            'rules' => $rows,
        ];
    }

    /**
     * Get the count, limit and level for one time window.
     *
     * @return array<string, int|string|null>
     */
    private function windowStatus(EmailRateLimit $rule, string $window): array
    {
        $limit = $window === 'hour' ? $rule->hourly_limit : $rule->daily_limit;
        $since = $window === 'hour' ? now()->subHour() : now()->subDay();

        $sent = EmailRateLimitEvent::where('email_rate_limit_id', $rule->id)
            ->where('sent_at', '>=', $since)
            ->count();

        $percent = $limit !== null && $limit > 0 ? (int) round($sent / $limit * 100) : 0;

        if ($limit !== null && $sent >= $limit) {
            $level = 'limit';
        } elseif ($limit !== null && $percent >= $rule->warn_percent) {
            $level = 'warning';
        } else {
            $level = 'ok';
        }

        return [
            'sent' => $sent,
            'limit' => $limit,
            'percent' => $percent,
            'level' => $level,
        ];
    }

    /**
     * Send one alert per rule and time window.
     *
     * @param  array<string, mixed>  $decision
     */
    private function notifyRules(array $decision, bool $onlyWarnings = false): void
    {
        foreach ($decision['rules'] ?? [] as $rule) {
            foreach (['hour', 'day'] as $window) {
                $status = $rule[$window] ?? null;
                if (! is_array($status) || ! in_array($status['level'], ['warning', 'limit'], true)) {
                    continue;
                }

                if ($onlyWarnings && $status['level'] !== 'warning') {
                    continue;
                }

                $this->notify((int) $rule['id'], $rule, $window, $status);
            }
        }
    }

    /**
     * Dispatch a webhook once for a warning or a block.
     *
     * @param  array<string, mixed>  $rule
     * @param  array<string, int|string|null>  $status
     */
    private function notify(int $id, array $rule, string $window, array $status): void
    {
        $model = EmailRateLimit::find($id);
        if ($model === null) {
            return;
        }

        $clock = $window === 'hour' ? now()->format('Y-m-d-H') : now()->toDateString();
        $key = $status['level'].':'.$window.':'.$clock;
        $keys = $model->alert_keys ?? [];

        if (in_array($key, $keys, true)) {
            return;
        }

        $keys[] = $key;
        $model->update(['alert_keys' => array_slice($keys, -12)]);

        $payload = [
            'site_id' => $rule['site_id'] ?? null,
            'scope' => $rule['scope'],
            'target' => $rule['target'],
            'window' => $window,
            'level' => $status['level'],
            'sent' => $status['sent'],
            'limit' => $status['limit'],
            'percent' => $status['percent'],
        ];

        $this->webhooks->dispatch('email.rate-limit', $payload);
        Log::warning('Outbound email rate limit '.$status['level'].' for '.$rule['scope'].' '.$rule['target'], $payload);
    }

    /**
     * Find the enabled rules that apply to a sender.
     *
     * @return Collection<int, EmailRateLimit>
     */
    private function matchingRules(Site $site, string $sender): Collection
    {
        $sender = strtolower(trim($sender));
        $domain = str_contains($sender, '@')
            ? substr($sender, (int) strrpos($sender, '@') + 1)
            : strtolower($site->domain);

        return EmailRateLimit::where('site_id', $site->id)
            ->where('enabled', true)
            ->where(function (Builder $query) use ($sender, $domain): void {
                $query->where(function (Builder $mailbox) use ($sender): void {
                    $mailbox->where('scope', 'mailbox')->where('target', $sender);
                })->orWhere(function (Builder $siteDomain) use ($domain): void {
                    $siteDomain->where('scope', 'domain')->where('target', $domain);
                });
            })
            ->get();
    }

    /**
     * Normalize and check a rule target.
     */
    private function normalizeTarget(Site $site, string $scope, string $target): string
    {
        $target = strtolower(trim($target));
        $domain = strtolower($site->domain);

        if ($scope === 'mailbox') {
            if (! filter_var($target, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid mailbox address.');
            }

            if (substr($target, (int) strrpos($target, '@') + 1) !== $domain) {
                throw new InvalidArgumentException('The mailbox must belong to this site.');
            }

            return $target;
        }

        if ($scope === 'domain' && $target === $domain && str_contains($target, '.')) {
            return $target;
        }

        throw new InvalidArgumentException('Choose a mailbox or domain from this site.');
    }

    /**
     * Validate an optional limit.
     */
    private function positiveLimit(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Limits must be numbers.');
        }

        $limit = (int) $value;
        if ($limit < 1 || $limit > 1000000) {
            throw new InvalidArgumentException('Limits must be between 1 and 1000000.');
        }

        return $limit;
    }
}
