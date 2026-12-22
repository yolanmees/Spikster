<?php

namespace App\Services;

use App\Jobs\Email\CreateMailingListSSH;
use App\Jobs\Email\DeleteMailingListSSH;
use App\Models\EmailMailingList;
use App\Models\Site;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EmailMailingListService
{
    /**
     * Lists for a site, newest first.
     *
     * @return Collection<int, EmailMailingList>
     */
    public function getListsBySite(Site $site): Collection
    {
        return EmailMailingList::where('site_id', $site->id)
            ->orderBy('address')
            ->get();
    }

    /**
     * Create a distribution list and queue the Postfix alias.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function createList(Site $site, array $data): EmailMailingList
    {
        $values = $this->validate($site, $data);

        if ($this->addressExists($site, $values['address'])) {
            throw ValidationException::withMessages([
                'address' => ['This mailing list address is already in use.'],
            ]);
        }

        $list = EmailMailingList::create([
            'site_id' => $site->id,
            'address' => $values['address'],
            'members' => $values['members'],
            'description' => $values['description'],
        ]);

        if (! $site->server) {
            throw new \RuntimeException('No server linked.');
        }
        CreateMailingListSSH::dispatch($site->server, $list->address, array_values((array) $list->members));

        return $list;
    }

    /**
     * Update a distribution list and resync the Postfix alias.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function updateList(Site $site, EmailMailingList $list, array $data): EmailMailingList
    {
        $values = $this->validate($site, $data, $list);

        if ($this->addressExists($site, $values['address'], $list)) {
            throw ValidationException::withMessages([
                'address' => ['This mailing list address is already in use.'],
            ]);
        }

        $oldAddress = $list->address;
        $list->update([
            'address' => $values['address'],
            'members' => $values['members'],
            'description' => $values['description'],
        ]);

        if ($oldAddress !== $list->address) {
            if (! $site->server) {
                throw new \RuntimeException('No server linked.');
            }
            DeleteMailingListSSH::dispatch($site->server, $oldAddress);
        }

        if (! $site->server) {
            throw new \RuntimeException('No server linked.');
        }
        CreateMailingListSSH::dispatch($site->server, $list->address, array_values((array) $list->members));

        return $list;
    }

    /**
     * Delete a list and remove the Postfix alias.
     */
    public function deleteList(Site $site, EmailMailingList $list): bool
    {
        if (! $site->server) {
            throw new \RuntimeException('No server linked.');
        }
        DeleteMailingListSSH::dispatch($site->server, $list->address);

        return (bool) $list->delete();
    }

    /**
     * Normalise and validate list input.
     *
     * @param  array<string, mixed>  $data
     * @return array{address: string, members: list<string>, description: string|null}
     *
     * @throws ValidationException
     */
    private function validate(Site $site, array $data, ?EmailMailingList $list = null): array
    {
        $address = strtolower(trim((string) ($data['address'] ?? '')));
        $description = trim((string) ($data['description'] ?? ''));

        $members = $data['members'] ?? [];
        if (is_string($members)) {
            $members = preg_split('/[\s,]+/', $members) ?: [];
        }
        $members = array_unique(array_filter(array_map(
            fn ($member) => strtolower(trim((string) $member)),
            (array) $members
        )));

        $validator = Validator::make([
            'address' => $address,
            'members' => array_values($members),
            'description' => $description,
        ], [
            'address' => ['required', 'email', 'max:255'],
            'members' => ['required', 'array', 'min:1', 'max:50'],
            'members.*' => ['required', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        if (! $this->domainBelongsToSite($address, $site)) {
            throw ValidationException::withMessages([
                'address' => ['The list address must belong to this site.'],
            ]);
        }

        if (in_array($address, $members, true)) {
            throw ValidationException::withMessages([
                'members' => ['A mailing list cannot deliver to itself.'],
            ]);
        }

        return [
            'address' => $address,
            'members' => array_values($members),
            'description' => $description !== '' ? $description : null,
        ];
    }

    private function addressExists(Site $site, string $address, ?EmailMailingList $list = null): bool
    {
        $query = EmailMailingList::where('site_id', $site->id)
            ->whereRaw('LOWER(address) = ?', [$address]);

        if ($list) {
            $query->where('id', '!=', $list->id);
        }

        return $query->exists();
    }

    private function domainBelongsToSite(string $address, Site $site): bool
    {
        $domain = explode('@', $address)[1] ?? '';

        if ($domain === $site->domain) {
            return true;
        }

        return $site->aliases()->where('domain', $domain)->exists();
    }
}
