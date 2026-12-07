<?php

namespace App\Services;

use App\Exceptions\PlanLimitException;
use App\Models\Database;
use App\Models\EmailAccount;
use App\Models\HostingPlan;
use App\Models\Site;
use App\Models\User;

/**
 * Counts what a customer uses and compares it with the limits of the plan.
 */
class PlanQuotaService
{
    /**
     * @return array{sites: int, databases: int, mailboxes: int}
     */
    public function usage(User $customer): array
    {
        $sites = Site::query()
            ->whereHas('server', fn ($query) => $query->where('user_id', $customer->id))
            ->get(['id', 'site_id']);

        return [
            'sites' => $sites->count(),
            'databases' => Database::query()->whereIn('site_id', $sites->pluck('site_id'))->count(),
            'mailboxes' => EmailAccount::query()->whereIn('site_id', $sites->pluck('id'))->count(),
        ];
    }

    /**
     * @return array{max_sites: int|null, max_databases: int|null, max_mailboxes: int|null, max_disk_gb: int|null}
     */
    public function limits(User $customer): array
    {
        $plan = $customer->hostingPlan;

        return [
            'max_sites' => $plan?->max_sites,
            'max_databases' => $plan?->max_databases,
            'max_mailboxes' => $plan?->max_mailboxes,
            'max_disk_gb' => $plan?->max_disk_gb,
        ];
    }

    /**
     * Stop a new item when the customer reached the plan limit.
     * A customer without a plan has no limit.
     */
    public function check(User $customer, string $resource): void
    {
        if (! in_array($resource, ['sites', 'databases', 'mailboxes'], true)) {
            throw new \InvalidArgumentException('Unknown quota resource: '.$resource);
        }

        $usage = $this->usage($customer);
        $limits = $this->limits($customer);

        $used = $this->usageFor($usage, $resource);
        $limit = $this->limitFor($limits, $resource);

        if ($limit !== null && $used >= $limit) {
            throw new PlanLimitException('Plan limit reached for '.$resource.'. Limit is '.$limit.'.');
        }
    }

    /**
     * Check that a customer can move to another plan.
     * A downgrade is refused when current usage exceeds the new limits.
     */
    public function assertCanChangePlan(User $customer, ?HostingPlan $plan): void
    {
        if ($plan === null) {
            return;
        }

        $usage = $this->usage($customer);
        $blocked = [];

        foreach (['sites', 'databases', 'mailboxes'] as $resource) {
            $limit = $this->limitFor([
                'max_sites' => $plan->max_sites,
                'max_databases' => $plan->max_databases,
                'max_mailboxes' => $plan->max_mailboxes,
                'max_disk_gb' => $plan->max_disk_gb,
            ], $resource);

            if ($limit !== null && $usage[$resource] > $limit) {
                $blocked[] = $resource.' ('.$usage[$resource].' > '.$limit.')';
            }
        }

        if ($blocked !== []) {
            throw new PlanLimitException('Current usage exceeds the new plan: '.implode(', ', $blocked).'.');
        }
    }

    /**
     * @return array{plan: string|null, usage: array{sites: int, databases: int, mailboxes: int}, limits: array{max_sites: int|null, max_databases: int|null, max_mailboxes: int|null, max_disk_gb: int|null}, blocked: list<string>}
     */
    public function report(User $customer): array
    {
        $usage = $this->usage($customer);
        $limits = $this->limits($customer);
        $blocked = [];

        foreach (['sites', 'databases', 'mailboxes'] as $resource) {
            $limit = $this->limitFor($limits, $resource);
            if ($limit !== null && $usage[$resource] >= $limit) {
                $blocked[] = $resource;
            }
        }

        return [
            'plan' => $customer->hostingPlan?->name,
            'usage' => $usage,
            'limits' => $limits,
            'blocked' => $blocked,
        ];
    }

    /**
     * @param  array{max_sites: int|null, max_databases: int|null, max_mailboxes: int|null, max_disk_gb: int|null}  $limits
     */
    private function limitFor(array $limits, string $resource): ?int
    {
        return match ($resource) {
            'sites' => $limits['max_sites'],
            'databases' => $limits['max_databases'],
            'mailboxes' => $limits['max_mailboxes'],
            default => null,
        };
    }

    /**
     * @param  array{sites: int, databases: int, mailboxes: int}  $usage
     */
    private function usageFor(array $usage, string $resource): int
    {
        return match ($resource) {
            'sites' => $usage['sites'],
            'databases' => $usage['databases'],
            default => $usage['mailboxes'],
        };
    }
}
