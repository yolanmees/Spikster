<?php

namespace App\Services;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\EmailAccount;
use App\Models\EmailForwarder;
use App\Models\Site;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Repeats the database and mailbox part of a migration after the first import.
 *
 * Existing records are updated instead of duplicated. Sites, DNS records and
 * other migration data are never touched by this service.
 */
class MigrationResyncService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function preview(array $data): array
    {
        $databaseCreates = 0;
        $databaseUpdates = 0;
        $mailboxCreates = 0;
        $mailboxUpdates = 0;
        $skipped = [];

        foreach ($data['databases'] ?? [] as $dbData) {
            $site = $this->site($dbData['site_domain'] ?? '');
            if (! $site) {
                $skipped[] = "No site for database {$dbData['name']}";

                continue;
            }

            if ($this->database($site, (string) $dbData['name'])) {
                $databaseUpdates++;
            } else {
                $databaseCreates++;
            }
        }

        foreach ($data['mailboxes'] ?? [] as $mailbox) {
            $site = $this->site($mailbox['domain'] ?? '');
            if (! $site) {
                $skipped[] = "No site for mailbox {$mailbox['email']}";

                continue;
            }

            if (EmailAccount::where('site_id', $site->id)->where('email', $mailbox['email'])->first()) {
                $mailboxUpdates++;
            } else {
                $mailboxCreates++;
            }
        }

        return [
            'dry_run' => true,
            'estimated_changes' => $databaseCreates + $databaseUpdates + $mailboxCreates + $mailboxUpdates,
            'breakdown' => [
                'databases_created' => $databaseCreates,
                'databases_updated' => $databaseUpdates,
                'mailboxes_created' => $mailboxCreates,
                'mailboxes_updated' => $mailboxUpdates,
            ],
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resync(array $data): array
    {
        $log = [];
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($data['databases'] ?? [] as $dbData) {
            try {
                $site = $this->site($dbData['site_domain'] ?? '');
                if (! $site) {
                    $skipped++;
                    $log[] = $this->entry('skip', "No site for database {$dbData['name']}");

                    continue;
                }

                $database = $this->database($site, (string) $dbData['name']);
                if (! $database) {
                    $database = Database::create([
                        'database_name' => $dbData['name'],
                        'site_id' => $site->site_id,
                        'user_id' => auth()->id() ?? 1,
                    ]);
                    $created++;
                    $log[] = $this->entry('success', "Created database {$dbData['name']}");
                } else {
                    $updated++;
                    $log[] = $this->entry('success', "Updated database {$dbData['name']}");
                }

                foreach ($dbData['users'] ?? [] as $userData) {
                    $user = DatabaseUser::firstOrCreate(
                        [
                            'username' => $userData['username'],
                            'site_id' => $site->site_id,
                            'user_id' => auth()->id() ?? 1,
                        ],
                        ['password' => $userData['password'] ?? Str::random(24)]
                    );

                    if (isset($userData['password']) && $user->password !== $userData['password']) {
                        $user->update(['password' => $userData['password']]);
                    }

                    if (! $database->users()->whereKey($user->id)->exists()) {
                        $database->users()->attach($user->id);
                    }
                }
            } catch (Throwable $e) {
                $failed++;
                $log[] = $this->entry('error', "Database resync failed: {$e->getMessage()}");
            }
        }

        foreach ($data['mailboxes'] ?? [] as $mailbox) {
            try {
                $site = $this->site($mailbox['domain'] ?? '');
                if (! $site) {
                    $skipped++;
                    $log[] = $this->entry('skip', "No site for mailbox {$mailbox['email']}");

                    continue;
                }

                $account = EmailAccount::where('site_id', $site->id)
                    ->where('email', $mailbox['email'])
                    ->first();

                if (! $account) {
                    $account = EmailAccount::create([
                        'site_id' => $site->id,
                        'email' => $mailbox['email'],
                        'password' => $mailbox['password'] ?? Str::random(24),
                        'quota_mb' => $mailbox['quota_mb'] ?? 1024,
                        'active' => true,
                    ]);
                    $created++;
                    $log[] = $this->entry('success', "Created mailbox {$mailbox['email']}");
                } else {
                    $changes = [];
                    foreach (['password', 'quota_mb'] as $field) {
                        if (array_key_exists($field, $mailbox)) {
                            $changes[$field] = $mailbox[$field];
                        }
                    }
                    if (array_key_exists('active', $mailbox)) {
                        $changes['active'] = (bool) $mailbox['active'];
                    }
                    if ($changes !== []) {
                        $account->update($changes);
                    }
                    $updated++;
                    $log[] = $this->entry('success', "Updated mailbox {$mailbox['email']}");
                }

                foreach ($mailbox['forwarders'] ?? [] as $forwarder) {
                    EmailForwarder::firstOrCreate([
                        'site_id' => $site->id,
                        'source' => $forwarder['source'] ?? $mailbox['email'],
                        'destination' => $forwarder['destination'],
                    ]);
                }
            } catch (Throwable $e) {
                $failed++;
                $log[] = $this->entry('error', "Mailbox resync failed: {$e->getMessage()}");
            }
        }

        return [
            'success' => true,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
            'log' => $log,
            'completed' => $failed === 0,
        ];
    }

    /**
     * @return array{level: string, message: string, time: string}
     */
    private function entry(string $level, string $message): array
    {
        Log::info("[MigrationResync] {$message}");

        return ['level' => $level, 'message' => $message, 'time' => now()->toIso8601String()];
    }

    /**
     * @param  mixed  $domain
     */
    private function site($domain): ?Site
    {
        if (! is_string($domain) || $domain === '') {
            return null;
        }

        return Site::where('domain', strtolower($domain))->first();
    }

    private function database(Site $site, string $name): ?Database
    {
        return Database::where('site_id', $site->site_id)->where('database_name', $name)->first();
    }
}
