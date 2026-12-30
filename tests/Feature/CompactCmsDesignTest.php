<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompactCmsDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_compact_dashboard_and_interactive_guide(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee('crm-compact.css')
            ->assertSee('SUPER ADMIN DASHBOARD')
            ->assertSee('data-submenu-toggle="casesSubnav"', false);

        $this->get('/user-guide')
            ->assertOk()
            ->assertSee('MLD CMS USER GUIDE')
            ->assertSee('id="guideSearch"', false)
            ->assertSee('data-guide-open="instructions"', false)
            ->assertSee('id="guide-dialog-instructions"', false)
            ->assertSee('id="guide-dialog-profile"', false)
            ->assertSee('id="mld-guide-interactions"', false);
    }

    public function test_staff_guide_only_renders_permitted_topics_and_client_is_denied(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases']]);

        $this->actingAs($staff)->get('/user-guide')
            ->assertOk()
            ->assertSee('data-guide-open="cases"', false)
            ->assertDontSee('data-guide-open="financials"', false)
            ->assertDontSee('id="guide-dialog-profile"', false)
            ->assertDontSee('id="guide-dialog-settings"', false);

        $client = User::factory()->create(['role' => 'client', 'active' => true]);
        $this->actingAs($client)->get('/user-guide')->assertForbidden();
    }
}
