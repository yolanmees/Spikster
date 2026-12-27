<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class HelpInstallWizardTest extends TestCase
{
    public function test_install_wizard_help_page_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/help/install-wizard')
            ->assertOk()
            ->assertSee('Install wizard steps')
            ->assertSee('module:validate-manifest');
    }
}
