<?php

namespace Tests\Unit;

use App\Jobs\Email\CreateMailingListSSH;
use App\Jobs\Email\DeleteMailingListSSH;
use App\Models\EmailMailingList;
use App\Models\Site;
use App\Services\EmailMailingListService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Validation\ValidationException;

class EmailMailingListServiceTest extends UnitTestCase
{
    public function test_create_normalises_members_and_queues_the_daemon_alias(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        $list = $this->service()->createList($site, [
            'address' => ' TEAM@example.test ',
            'members' => " One@Example.com \n two@example.com \nONE@example.com",
            'description' => ' Support team ',
        ]);

        $this->assertSame('team@example.test', $list->address);
        $this->assertSame(['one@example.com', 'two@example.com'], $list->members);
        $this->assertSame('Support team', $list->description);
        Bus::assertDispatched(CreateMailingListSSH::class, fn ($job) => $job->address === 'team@example.test');
    }

    public function test_create_rejects_an_address_outside_the_site(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        try {
            $this->service()->createList($site, [
                'address' => 'team@other.test',
                'members' => ['one@example.com'],
            ]);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('address', $exception->errors());
        }

        $this->assertSame(0, EmailMailingList::count());
        Bus::assertNotDispatched(CreateMailingListSSH::class);
    }

    public function test_create_rejects_a_list_that_delivers_to_itself(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);

        try {
            $this->service()->createList($site, [
                'address' => 'team@example.test',
                'members' => ['team@example.test'],
            ]);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('members', $exception->errors());
        }
    }

    public function test_reusing_an_address_on_the_same_site_is_rejected(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $this->service()->createList($site, [
            'address' => 'team@example.test',
            'members' => ['one@example.com'],
        ]);

        $this->expectException(ValidationException::class);
        $this->service()->createList($site, [
            'address' => 'TEAM@example.test',
            'members' => ['two@example.com'],
        ]);
    }

    public function test_update_replaces_the_old_daemon_alias_when_the_address_changes(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $list = $this->service()->createList($site, [
            'address' => 'team@example.test',
            'members' => ['one@example.com'],
        ]);
        Bus::fake();

        $updated = $this->service()->updateList($site, $list, [
            'address' => 'help@example.test',
            'members' => ['two@example.com'],
            'description' => 'Help desk',
        ]);

        $this->assertSame('help@example.test', $updated->address);
        Bus::assertDispatched(DeleteMailingListSSH::class, fn ($job) => $job->address === 'team@example.test');
        Bus::assertDispatched(CreateMailingListSSH::class, fn ($job) => $job->address === 'help@example.test');
    }

    public function test_delete_queues_an_alias_removal(): void
    {
        Bus::fake();
        $site = Site::factory()->create(['domain' => 'example.test']);
        $list = $this->service()->createList($site, [
            'address' => 'team@example.test',
            'members' => ['one@example.com'],
        ]);
        Bus::fake();

        $this->assertTrue($this->service()->deleteList($site, $list));

        $this->assertSame(0, EmailMailingList::count());
        Bus::assertDispatched(DeleteMailingListSSH::class);
    }

    private function service(): EmailMailingListService
    {
        return app(EmailMailingListService::class);
    }
}
