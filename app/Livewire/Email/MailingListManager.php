<?php

namespace App\Livewire\Email;

use App\Models\EmailMailingList;
use App\Models\Site;
use App\Services\EmailMailingListService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class MailingListManager extends Component
{
    public Site $site;

    public string $address = '';

    public string $membersText = '';

    public string $description = '';

    /** @var array<int, mixed> */
    public array $lists = [];

    public string $message = '';

    public string $error = '';

    public function mount(Site $site, EmailMailingListService $lists): void
    {
        $this->site = $site;
        $this->refresh($lists);
    }

    public function create(EmailMailingListService $lists): void
    {
        $this->authorize('manageEmail', $this->site);
        $this->reset('message', 'error');

        try {
            $lists->createList($this->site, [
                'address' => $this->address,
                'members' => $this->membersText,
                'description' => $this->description,
            ]);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $first = reset($errors);
            $this->error = is_array($first) && $first !== [] ? (string) reset($first) : 'Invalid list.';

            return;
        }

        $this->refresh($lists);
        $this->message = 'Mailing list created.';
        $this->reset('address', 'membersText', 'description');
    }

    public function delete(int $id, EmailMailingListService $lists): void
    {
        $this->authorize('manageEmail', $this->site);
        $this->reset('message', 'error');

        $list = EmailMailingList::where('id', $id)
            ->where('site_id', $this->site->id)
            ->firstOrFail();

        $lists->deleteList($this->site, $list);
        $this->refresh($lists);
        $this->message = 'Mailing list deleted.';
    }

    private function refresh(EmailMailingListService $lists): void
    {
        $this->lists = $lists->getListsBySite($this->site)
            ->map(fn (EmailMailingList $list) => [
                'id' => $list->id,
                'address' => $list->address,
                'members' => implode(', ', $list->members),
                'description' => $list->description,
            ])
            ->all();
    }

    public function render(): View
    {
        return view('livewire.email.mailing-list-manager');
    }
}
