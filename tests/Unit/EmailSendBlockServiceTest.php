<?php

namespace Tests\Unit;

use App\Models\EmailSendBlock;
use App\Models\Site;
use App\Services\EmailSendBlockService;
use InvalidArgumentException;
use Tests\TestCase;

class EmailSendBlockServiceTest extends TestCase
{
    public function test_block_normalizes_the_mailbox_and_updates_the_same_row(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailSendBlockService::class);

        $block = $service->block($site, [
            'email' => '  Owner@Example.Test ',
            'reason' => 'suspicious mail',
            'minutes' => 30,
        ]);

        $this->assertSame('owner@example.test', $block->email);
        $this->assertSame('suspicious mail', $block->reason);
        $this->assertTrue($block->isActive());
        $this->assertTrue($service->isBlocked($site, 'owner@example.test'));

        $updated = $service->block($site, [
            'email' => 'owner@example.test',
            'reason' => '',
            'minutes' => 5,
        ]);

        $this->assertSame($block->id, $updated->id);
        $this->assertNull($updated->reason);
        $this->assertSame(1, EmailSendBlock::count());
    }

    public function test_a_block_without_a_duration_lasts_until_it_is_released(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailSendBlockService::class);

        $block = $service->block($site, ['email' => 'owner@example.test']);

        $this->assertNull($block->blocked_until);
        $this->assertTrue($block->isActive());
        $this->assertTrue($service->isBlocked($site, 'owner@example.test'));
    }

    public function test_an_expired_block_no_longer_stops_sending(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailSendBlockService::class);

        $service->block($site, ['email' => 'owner@example.test', 'minutes' => 10]);
        $this->travel(11)->minutes();

        $this->assertFalse($service->isBlocked($site, 'owner@example.test'));
        $this->assertFalse($service->statusForSite($site)[0]['active']);
    }

    public function test_a_mailbox_from_another_site_is_rejected(): void
    {
        $site = Site::factory()->create(['domain' => 'example.test']);
        $service = app(EmailSendBlockService::class);

        try {
            $service->block($site, ['email' => 'owner@other.test', 'minutes' => 10]);
            $this->fail('A foreign mailbox should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('belong to this site', $exception->getMessage());
        }

        $this->assertSame(0, EmailSendBlock::count());
    }

    public function test_a_block_from_another_site_cannot_be_released(): void
    {
        $site = Site::factory()->create(['domain' => 'one.test']);
        $other = Site::factory()->create(['domain' => 'two.test']);
        $service = app(EmailSendBlockService::class);

        $block = $service->block($site, ['email' => 'owner@one.test', 'minutes' => 10]);

        $this->assertFalse($service->unblock($other, $block->id));
        $this->assertTrue($service->unblock($site, $block->id));
        $this->assertSame(0, EmailSendBlock::count());
    }
}
