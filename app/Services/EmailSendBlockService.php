<?php

namespace App\Services;

use App\Models\EmailSendBlock;
use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class EmailSendBlockService
{
    /**
     * Get all send blocks for a site.
     *
     * @return Collection<int, EmailSendBlock>
     */
    public function blocksForSite(Site $site): Collection
    {
        return EmailSendBlock::where('site_id', $site->id)
            ->orderBy('email')
            ->get();
    }

    /**
     * Get send blocks as plain rows for an API or panel view.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statusForSite(Site $site): array
    {
        return $this->blocksForSite($site)
            ->map(fn (EmailSendBlock $block): array => [
                'id' => $block->id,
                'site_id' => $block->site_id,
                'email' => $block->email,
                'reason' => $block->reason,
                'blocked_until' => $block->blocked_until?->toIso8601String(),
                'active' => $block->isActive(),
            ])
            ->values()
            ->all();
    }

    /**
     * Check whether a mailbox is blocked from sending.
     */
    public function isBlocked(Site $site, string $email): bool
    {
        return EmailSendBlock::where('site_id', $site->id)
            ->where('email', strtolower(trim($email)))
            ->active()
            ->exists();
    }

    /**
     * Block one mailbox of this site for a number of minutes.
     * An empty duration keeps the block until it is released by hand.
     *
     * @param  array<string, mixed>  $input
     */
    public function block(Site $site, array $input): EmailSendBlock
    {
        $email = $this->normalizeEmail($site, (string) ($input['email'] ?? ''));
        $minutes = $input['minutes'] ?? null;
        $until = null;

        if ($minutes !== null && $minutes !== '') {
            if (! is_numeric($minutes)) {
                throw new InvalidArgumentException('The duration must be a number of minutes.');
            }

            $value = (int) $minutes;
            if ($value < 1 || $value > 10080) {
                throw new InvalidArgumentException('The duration must be between 1 and 10080 minutes.');
            }

            $until = now()->addMinutes($value);
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('The reason is too long.');
        }

        return EmailSendBlock::updateOrCreate(
            ['site_id' => $site->id, 'email' => $email],
            [
                'reason' => $reason === '' ? null : $reason,
                'blocked_until' => $until,
            ]
        );
    }

    /**
     * Release a block that belongs to this site.
     */
    public function unblock(Site $site, int $id): bool
    {
        return EmailSendBlock::where('site_id', $site->id)->where('id', $id)->delete() > 0;
    }

    /**
     * Validate a mailbox address against the site domain.
     */
    private function normalizeEmail(Site $site, string $email): string
    {
        $email = strtolower(trim($email));
        $domain = strtolower($site->domain);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid mailbox address.');
        }

        if (substr($email, (int) strrpos($email, '@') + 1) !== $domain) {
            throw new InvalidArgumentException('The mailbox must belong to this site.');
        }

        return $email;
    }
}
