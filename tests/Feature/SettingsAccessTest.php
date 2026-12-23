<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Settings split into Company / My Profile / Access & Users; invitations; approval; menu-section permissions. */
class SettingsAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin', 'role' => 'admin', 'active' => true]);
        $this->actingAs($this->admin);
    }

    private function flat(string $url): string
    {
        return preg_replace('/\s+/', ' ', $this->get($url)->assertOk()->getContent());
    }

    public function test_settings_has_three_pages_in_the_sidebar(): void
    {
        $company = $this->flat('/settings');
        $this->assertStringContainsString('Company Settings', $company);
        $this->assertStringNotContainsString('ACCESS &amp; USERS', $company);
        foreach (['href="/settings" class="active">Company Settings</a>', 'href="/profile" class="">My Profile &amp; Password</a>', 'href="/settings/access" class="">Access &amp; Users</a>'] as $link) {
            $this->assertStringContainsString($link, $company);
        }
        $this->assertStringContainsString('ACCESS &amp; USERS', $this->flat('/settings/access'));
        $this->get('/profile')->assertOk()->assertSee('MY PROFILE &amp; PASSWORD', false);
    }

    public function test_creating_a_login_sends_an_invitation_and_waits_for_approval(): void
    {
        Notification::fake();
        $this->post('/settings/users', ['name' => 'Case Manager', 'email' => 'case.manager@example.test', 'role' => 'staff',
            'permissions' => ['cases', 'cases:edit', 'company_financials']])->assertRedirect('/settings/access');

        $user = User::where('email', 'case.manager@example.test')->sole();
        $this->assertFalse($user->active);
        $this->assertNotNull($user->invited_at);
        $this->assertEqualsCanonicalizing(['cases', 'cases:edit', 'company_financials'], $user->permissions);
        $token = null;
        Notification::assertSentTo($user, AccountInvitation::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $html = $this->flat('/settings/access');
        $this->assertStringContainsString('<td>Case Manager</td> <td>case.manager@example.test</td> <td>Standard User</td> <td><span class="account-status is-pending">Invited · Pending approval</span></td>', $html);

        // The new user sets their own password from the link…
        auth()->logout();
        $this->get('/invitation/'.$token.'?email=case.manager%40example.test')->assertOk()->assertSee('Set your password');
        $this->post('/invitation', ['token' => $token, 'email' => 'case.manager@example.test', 'password' => 'A-very-long-pass-123', 'password_confirmation' => 'A-very-long-pass-123'])
            ->assertRedirect('/login')->assertSessionHas('success', 'Password set. You can sign in once an administrator approves your account.');
        $user->refresh();
        $this->assertTrue(Hash::check('A-very-long-pass-123', $user->password));
        $this->assertNull($user->invited_at);
        // …but can't sign in until approved.
        $this->post('/login', ['email' => 'case.manager@example.test', 'password' => 'A-very-long-pass-123'])->assertSessionHasErrors();

        $this->actingAs($this->admin)->post('/settings/users/'.$user->id.'/status', ['active' => 1])->assertRedirect();
        $this->assertTrue($user->fresh()->active);
        auth()->logout();
        $this->post('/login', ['email' => 'case.manager@example.test', 'password' => 'A-very-long-pass-123'])->assertRedirect('/');
    }

    public function test_invitation_link_can_be_used_once_and_resent(): void
    {
        Notification::fake();
        $this->post('/settings/users', ['name' => 'Finance User', 'email' => 'finance@example.test', 'role' => 'staff']);
        $user = User::where('email', 'finance@example.test')->sole();
        $this->post('/settings/users/'.$user->id.'/invite')->assertRedirect()->assertSessionHas('success', 'Invitation sent again to finance@example.test.');
        Notification::assertSentToTimes($user, AccountInvitation::class, 2);

        auth()->logout();
        $this->post('/invitation', ['token' => 'wrong', 'email' => 'finance@example.test', 'password' => 'A-very-long-pass-123', 'password_confirmation' => 'A-very-long-pass-123'])
            ->assertSessionHasErrors('email');
    }

    public function test_super_admin_logins_are_full_access_and_need_no_permissions(): void
    {
        Notification::fake();
        $this->post('/settings/users', ['name' => 'Second Admin', 'email' => 'boss@example.test', 'role' => 'admin', 'permissions' => ['cases']]);
        $this->assertSame([], User::where('email', 'boss@example.test')->sole()->permissions);
    }

    public function test_assign_menu_access_for_one_user_at_a_time(): void
    {
        $a = User::factory()->create(['name' => 'Case Manager', 'role' => 'staff', 'active' => true, 'permissions' => ['cases']]);
        $b = User::factory()->create(['name' => 'Finance User', 'role' => 'staff', 'active' => true, 'permissions' => ['invoices']]);

        $html = $this->flat('/settings/access?user='.$b->id);
        $this->assertStringContainsString('<option value="'.$b->id.'" selected>Finance User</option>', $html);
        $this->assertStringContainsString('action="/settings/users/'.$b->id.'"', $html);
        $this->assertStringNotContainsString('action="/settings/users/'.$a->id.'"', $html);
        foreach (['Company Financials', 'MI Reports', 'Calendar', 'Medical Experts', 'Clients', 'Master Directories'] as $row) {
            $this->assertStringContainsString($row, $html);
        }

        $this->put('/settings/users/'.$b->id, ['permissions' => ['invoices', 'mi_reports', 'calendar', 'company_financials:edit']])->assertRedirect('/settings/access?user='.$b->id);
        $this->assertEqualsCanonicalizing(['invoices', 'mi_reports', 'calendar', 'company_financials', 'company_financials:edit'], $b->fresh()->permissions);
        $this->assertTrue($b->fresh()->active, 'Saving access does not change approval.');
        $this->put('/settings/users/'.$b->id, ['permissions' => ['calendar:delete']])->assertSessionHasErrors('permissions.0');
    }

    public function test_new_sections_are_enforced(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'invoices']]);
        $this->actingAs($staff);
        $this->get('/mi-reports')->assertForbidden();
        $this->get('/calendar')->assertForbidden();
        $this->post('/xero/sync')->assertForbidden();
        $this->get('/financials')->assertOk()->assertDontSee('COMPANY FINANCIALS');

        $staff->update(['permissions' => ['cases', 'invoices', 'mi_reports', 'calendar', 'company_financials']]);
        $this->get('/mi-reports')->assertOk();
        $this->get('/calendar')->assertOk();
        $this->get('/financials')->assertOk()->assertSee('COMPANY FINANCIALS');
        $this->post('/xero/disconnect')->assertForbidden(); // needs Company Financials Edit
    }

    public function test_existing_staff_keep_mi_reports_calendar_and_company_financials(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'invoices', 'invoices:edit']]);
        $other = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases']]);
        $migration = require database_path('migrations/2026_12_14_000005_add_menu_section_permissions.php');
        $migration->up();
        $migration->up();
        $this->assertEqualsCanonicalizing(['cases', 'invoices', 'invoices:edit', 'mi_reports', 'calendar', 'company_financials', 'company_financials:edit'], $staff->fresh()->permissions);
        $this->assertEqualsCanonicalizing(['cases', 'mi_reports', 'calendar'], $other->fresh()->permissions);
    }

    public function test_only_admins_reach_settings_pages(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases']]);
        $this->actingAs($staff);
        $this->get('/settings')->assertForbidden();
        $this->get('/settings/access')->assertForbidden();
        $this->post('/settings/users/'.$this->admin->id.'/status', ['active' => 0])->assertForbidden();
        $this->get('/profile')->assertOk();
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $this->post('/settings/users/'.$this->admin->id.'/status', ['active' => 0])->assertUnprocessable();
    }

    public function test_profile_can_change_name_email_and_password(): void
    {
        $this->admin->update(['password' => 'old-password-123']);
        $this->get('/profile')->assertOk()->assertSee('name="email"', false)->assertDontSee('readonly', false);

        $this->post('/profile', ['name' => 'New Name', 'email' => ' New@MLDoctors.com ', 'current_password' => 'old-password-123',
            'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])->assertSessionHasNoErrors();

        $user = $this->admin->fresh();
        $this->assertSame(['New Name', 'new@mldoctors.com'], [$user->name, $user->email]);
        $this->assertTrue(Hash::check('new-password-456', $user->password));
    }

    public function test_profile_email_must_be_unused_and_password_checked(): void
    {
        $this->admin->update(['email' => 'admin@mldoctors.com', 'password' => 'old-password-123']);
        User::factory()->create(['email' => 'taken@mldoctors.com']);

        $this->post('/profile', ['name' => 'Admin', 'email' => 'taken@mldoctors.com', 'current_password' => 'old-password-123'])->assertSessionHasErrors('email');
        $this->post('/profile', ['name' => 'Admin', 'email' => 'other@mldoctors.com', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame('admin@mldoctors.com', $this->admin->fresh()->email);

        // Keeping the same email is fine.
        $this->post('/profile', ['name' => 'Admin 2', 'email' => 'admin@mldoctors.com', 'current_password' => 'old-password-123'])->assertSessionHasNoErrors();
    }

    public function test_admin_edits_a_users_details_and_password(): void
    {
        $this->admin->update(['password' => 'admin-password-123']);
        $user = User::factory()->create(['name' => 'Sam', 'email' => 'sam@example.test', 'role' => 'staff', 'active' => true, 'password' => 'old-password-123', 'permissions' => ['cases'], 'invited_at' => now()]);
        $token = \Illuminate\Support\Facades\Password::broker('invitations')->createToken($user);
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $url = '/settings/users/'.$user->id.'/edit';
        $form = ['name' => 'Sam', 'email' => 'sam@example.test', 'role' => 'staff', 'current_password' => 'admin-password-123'];
        $new = ['password' => 'brand-new-pass-456', 'password_confirmation' => 'brand-new-pass-456'];

        $this->post($url, ['name' => 'X', 'current_password' => 'wrong'] + $form)->assertSessionHasErrorsIn('editUser', 'current_password');
        $this->post($url, ['email' => $this->admin->email] + $form)->assertSessionHasErrorsIn('editUser', 'email');
        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'] + $form)->assertSessionHasErrorsIn('editUser', 'password');
        $this->post($url, ['password_confirmation' => 'different-pass-456'] + $form + $new)->assertSessionHasErrorsIn('editUser', 'password');
        $this->assertSame('Sam', $user->fresh()->name);

        // Name only: password, permissions and the invitation link stay as they were.
        $this->post($url, ['name' => 'Samira'] + $form)->assertSessionHasNoErrors()->assertRedirect('/settings/access');
        $user = $user->fresh();
        $this->assertSame(['Samira', ['cases']], [$user->name, $user->permissions]);
        $this->assertTrue(Hash::check('old-password-123', $user->password));
        $this->assertTrue(\Illuminate\Support\Facades\Password::broker('invitations')->tokenExists($user, $token));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);

        $this->post($url, ['email' => ' New@Example.test '] + $form + $new)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'sam@example.test']);
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertTrue(Hash::check('brand-new-pass-456', $user->fresh()->password));

        $this->post('/settings/users/'.$this->admin->id.'/edit', $form)->assertStatus(422);
        $this->actingAs($user->fresh())->post('/settings/users/'.$this->admin->id.'/edit', $form)->assertForbidden();
    }

    public function test_admin_changes_a_users_login_type(): void
    {
        $this->admin->update(['password' => 'admin-password-123']);
        $user = User::factory()->create(['email' => 'sam@example.test', 'role' => 'staff', 'active' => true, 'permissions' => ['financials']]);
        $firm = \App\Models\CrmRecord::create(['module' => 'contacts', 'title' => 'Harris', 'created_by' => $this->admin->id, 'data' => ['name' => 'Harris', 'type' => 'Solicitor']]);
        $case = \App\Models\CrmRecord::create(['module' => 'cases', 'title' => 'Jane Doe', 'reference' => 'MLD1', 'created_by' => $this->admin->id, 'data' => []]);
        $save = fn (array $change) => $this->post('/settings/users/'.$user->id.'/edit', $change + ['name' => 'Sam', 'email' => 'sam@example.test', 'current_password' => 'admin-password-123']);

        $save(['role' => 'ip_handler'])->assertSessionHasErrorsIn('editUser', 'contact_id');
        $save(['role' => 'client'])->assertSessionHasErrorsIn('editUser', 'case_id');

        $save(['role' => 'ip_handler', 'contact_id' => $firm->id])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(['client', 'ip_handler', 'own', $firm->id, []], [$user->role, $user->portal_type, $user->portal_scope, $user->contact_id, $user->permissions]);

        // "Every firm case" stays while the firm is the same, and is dropped when the handler moves firm.
        $user->update(['portal_scope' => 'firm']);
        $save(['role' => 'ip_handler', 'contact_id' => $firm->id])->assertSessionHasNoErrors();
        $this->assertSame('firm', $user->fresh()->portal_scope);
        $other = \App\Models\CrmRecord::create(['module' => 'contacts', 'title' => 'Other', 'created_by' => $this->admin->id, 'data' => ['name' => 'Other', 'type' => 'Solicitor']]);
        $save(['role' => 'ip_handler', 'contact_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame('own', $user->fresh()->portal_scope);

        $save(['role' => 'client', 'case_id' => $case->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('case_access', ['user_id' => $user->id, 'case_id' => $case->id]);
        $this->assertNull($user->fresh()->contact_id);

        // Back to Standard User: usual starting permissions, no portal links left.
        $save(['role' => 'staff'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame(['staff', null], [$user->role, $user->portal_type]);
        $this->assertNotContains('financials', $user->permissions);
        $this->assertDatabaseMissing('case_access', ['user_id' => $user->id]);

        $save(['role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertSame('admin', $user->fresh()->role);
    }
}
