<?php

namespace App\Services;

use App\Models\Domain;
use App\Models\EmailAccount;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searches the panel for sites, domains, mailboxes and servers.
 *
 * @phpstan-type SearchResult array{label: string, detail: string, url: string}
 */
class GlobalSearchService
{
    public const MIN_QUERY_LENGTH = 2;

    public const MAX_QUERY_LENGTH = 100;

    public const LIMIT = 5;

    /**
     * @return array{sites: list<SearchResult>, domains: list<SearchResult>, mailboxes: list<SearchResult>, servers: list<SearchResult>}
     */
    /** @return array<string, mixed> */
    public function search(string $query): array
    {
        $empty = ['sites' => [], 'domains' => [], 'mailboxes' => [], 'servers' => []];
        $term = mb_strtolower(trim($query));

        if (mb_strlen($term) < self::MIN_QUERY_LENGTH) {
            return $empty;
        }

        // Like wildcards must not change the meaning of a user's search.
        $term = mb_substr(str_replace(['\\', '%', '_'], '', $term), 0, self::MAX_QUERY_LENGTH);
        $needle = '%'.$term.'%';

        $sites = Site::query()
            ->where(function (Builder $q) use ($needle) {
                $q->where('domain', 'like', $needle)
                    ->orWhere('username', 'like', $needle);
            })
            ->orderBy('domain')
            ->limit(self::LIMIT)
            ->get(['site_id', 'domain', 'username'])
            ->map(fn (Site $site): array => [
                'label' => $site->domain,
                'detail' => $site->username,
                'url' => route('site.edit', $site->site_id),
            ])->all();

        $domains = Domain::query()
            ->where('domain', 'like', $needle)
            ->orderBy('domain')
            ->limit(self::LIMIT)
            ->get(['domain_id', 'domain'])
            ->map(fn (Domain $domain): array => [
                'label' => $domain->domain,
                'detail' => 'Domain',
                'url' => route('domain.show', $domain->domain_id),
            ])->all();

        $mailboxes = EmailAccount::query()
            ->with('site')
            ->where('email', 'like', $needle)
            ->orderBy('email')
            ->limit(self::LIMIT)
            ->get(['id', 'site_id', 'email'])
            ->map(fn (EmailAccount $account): array => [
                'label' => $account->email,
                'detail' => $account->site->domain ?? '',
                'url' => route('email.index', $account->site->site_id ?? ''),
            ])->all();

        $servers = Server::query()
            ->where(function (Builder $q) use ($needle) {
                $q->where('name', 'like', $needle)
                    ->orWhere('ip', 'like', $needle)
                    ->orWhere('domain', 'like', $needle);
            })
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['server_id', 'name', 'ip'])
            ->map(fn (Server $server): array => [
                'label' => $server->name,
                'detail' => $server->ip,
                'url' => route('server.edit', $server->server_id),
            ])->all();

        return [
            'sites' => $sites,
            'domains' => $domains,
            'mailboxes' => $mailboxes,
            'servers' => $servers,
        ];
    }
}
