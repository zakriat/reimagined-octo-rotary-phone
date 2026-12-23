<?php

namespace Tests\Feature;

use App\Models\CrmRecord;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Client portal: timeline/history only.
 *  - Client (injured person): one login per case, made from the case page, approved by a Super Admin.
 *  - IP Partner: sees all of the firm's cases, approved by a Super Admin.
 *  - IP File Handler: approved by the firm's Partner, who chooses "own cases" or "all firm cases".
 */
class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CrmRecord $firm;

    private CrmRecord $otherFirm;

    private CrmRecord $samCase;

    private CrmRecord $annCase;

    private CrmRecord $otherCase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin', 'role' => 'admin', 'active' => true]);
        $firm = fn ($name) => CrmRecord::create(['module' => 'contacts', 'title' => $name, 'created_by' => $this->admin->id, 'data' => ['type' => 'Solicitor', 'name' => $name]]);
        $this->firm = $firm('Harris & Co Solicitors');
        $this->otherFirm = $firm('Other Law LLP');
        $case = fn ($ref, $name, $ip, $handler) => CrmRecord::create(['module' => 'cases', 'reference' => $ref, 'title' => $name, 'status' => 'Active', 'created_by' => $this->admin->id,
            'data' => ['client_name' => $name, 'instructing_party' => $ip, 'file_handler_email' => $handler, 'client_email' => strtolower(str_replace(' ', '.', $name)).'@mail.test']]);
        $this->samCase = $case('MLD250279', 'Jane Doe', ' harris & co solicitors ', 'Sam@Harris.test');
        $this->annCase = $case('MLD250280', 'John Roe', 'Harris & Co Solicitors', 'ann@harris.test');
        // Same handler email, but another firm's case: never shown to Harris logins.
        $this->otherCase = $case('MLD250281', 'Mary Poe', 'Other Law LLP', 'sam@harris.test');
    }

    private function ip(string $type, array $attrs = []): User
    {
        return User::factory()->create($attrs + ['name' => $type === 'ip_partner' ? 'Pat Partner' : 'Sam Handler', 'email' => $type === 'ip_partner' ? 'pat@harris.test' : 'sam@harris.test',
            'role' => 'client', 'portal_type' => $type, 'portal_scope' => $type === 'ip_handler' ? 'own' : null, 'active' => true, 'contact_id' => $this->firm->id]);
    }

    private function seen(User $user): array
    {
        $html = $this->actingAs($user)->get('/portal')->assertOk()->getContent();
        preg_match_all('/MLD2502[78]\d/', $html, $m);

        return array_values(array_unique($m[0]));
    }

    public function test_admin_creates_ip_logins_with_a_firm(): void
    {
        Notification::fake();
        $this->actingAs($this->admin)->post('/settings/users', ['name' => 'Pat Partner', 'email' => 'pat@harris.test', 'role' => 'ip_partner', 'contact_id' => $this->firm->id])->assertRedirect();
        $pat = User::where('email', 'pat@harris.test')->sole();
        $this->assertSame(['client', 'ip_partner', $this->firm->id, false], [$pat->role, $pat->portal_type, $pat->contact_id, $pat->active]);
        Notification::assertSentTo($pat, AccountInvitation::class);

        $this->post('/settings/users', ['name' => 'Sam', 'email' => 'sam@harris.test', 'role' => 'ip_handler', 'contact_id' => $this->firm->id])->assertRedirect();
        $this->assertSame(['ip_handler', 'own'], [User::where('email', 'sam@harris.test')->value('portal_type'), User::where('email', 'sam@harris.test')->value('portal_scope')]);

        // IP logins must have a firm, and only an instructing party can be the firm.
        $this->post('/settings/users', ['name' => 'X', 'email' => 'x@x.test', 'role' => 'ip_handler'])->assertSessionHasErrors('contact_id');
        $expert = CrmRecord::create(['module' => 'contacts', 'title' => 'Dr X', 'created_by' => $this->admin->id, 'data' => ['type' => 'Expert']]);
        $this->post('/settings/users', ['name' => 'X', 'email' => 'x@x.test', 'role' => 'ip_partner', 'contact_id' => $expert->id])->assertSessionHasErrors('contact_id');

        $html = preg_replace('/\s+/', ' ', $this->get('/settings/access')->getContent());
        $this->assertStringContainsString('<td>IP Partner · Harris &amp; Co Solicitors</td>', $html);
        $this->assertStringContainsString('<td>IP File Handler · Harris &amp; Co Solicitors</td>', $html);
    }

    public function test_partner_sees_all_firm_cases_and_handler_sees_own_unless_allowed_all(): void
    {
        $this->assertSame(['MLD250279', 'MLD250280'], $this->seen($this->ip('ip_partner')));
        $sam = $this->ip('ip_handler');
        $this->assertSame(['MLD250279'], $this->seen($sam));
        $this->get('/portal/'.$this->annCase->id)->assertNotFound();
        $this->get('/portal/'.$this->otherCase->id)->assertNotFound();

        $sam->update(['portal_scope' => 'firm']);
        $this->assertSame(['MLD250279', 'MLD250280'], $this->seen($sam->fresh()));
        $this->get('/records/cases/'.$this->samCase->id)->assertForbidden();
    }

    public function test_partner_approves_or_refuses_their_own_firms_file_handlers(): void
    {
        $pat = $this->ip('ip_partner');
        $sam = $this->ip('ip_handler', ['active' => false, 'portal_scope' => null]);
        $ann = $this->ip('ip_handler', ['name' => 'Ann', 'email' => 'ann@harris.test', 'active' => false, 'portal_scope' => null]);
        $stranger = $this->ip('ip_handler', ['name' => 'Olly Other', 'email' => 'olly@other.test', 'active' => false, 'contact_id' => $this->otherFirm->id]);

        $this->actingAs($pat);
        $html = $this->get('/portal/team')->assertOk()->assertSee('Waiting for approval')->assertSee('Sam Handler')->assertDontSee('Olly Other')->getContent();
        $this->assertStringContainsString('href="/portal/team"', $html);

        $this->post('/portal/team/'.$sam->id, ['action' => 'approve_own'])->assertRedirect();
        $this->assertSame([true, 'own'], [$sam->fresh()->active, $sam->fresh()->portal_scope]);
        $this->post('/portal/team/'.$ann->id, ['action' => 'approve_firm']);
        $this->assertSame([true, 'firm'], [$ann->fresh()->active, $ann->fresh()->portal_scope]);
        $this->post('/portal/team/'.$sam->id, ['action' => 'switch_off']);
        $this->assertFalse($sam->fresh()->active);
        $this->post('/portal/team/'.$sam->id, ['action' => 'refuse']);
        $this->assertNotNull($sam->fresh()->portal_refused_at);
        $this->get('/portal/team'); // shows the one-off "Sam Handler refused." message
        $this->get('/portal/team')->assertDontSee('Sam Handler');

        // Not another firm's handler, not a partner, and handlers can't approve anyone.
        $this->post('/portal/team/'.$stranger->id, ['action' => 'approve_firm'])->assertNotFound();
        $this->post('/portal/team/'.$pat->id, ['action' => 'switch_off'])->assertNotFound();
        $this->assertFalse($stranger->fresh()->active);
        $this->actingAs($ann->fresh())->get('/portal/team')->assertForbidden();
        $this->post('/portal/team/'.$sam->id, ['action' => 'approve_own'])->assertForbidden();
    }

    public function test_admin_creates_a_client_login_in_access_and_users_for_one_case(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $html = preg_replace('/\s+/', ' ', $this->get('/settings/access')->getContent());
        $this->assertMatchesRegularExpression('/<option value="client"\s*>Client \(injured person\)<\/option>/', $html);
        $this->assertStringContainsString('data-name="Jane Doe" data-email="jane.doe@mail.test">MLD250279 · Jane Doe</option>', $html);

        $this->post('/settings/users', ['name' => 'Jane Doe', 'email' => 'jane@mail.test', 'role' => 'client'])->assertSessionHasErrors('case_id');
        $this->post('/settings/users', ['name' => 'Jane Doe', 'email' => 'jane@mail.test', 'role' => 'client', 'case_id' => $this->samCase->id])->assertRedirect();
        $jane = User::where('email', 'jane@mail.test')->sole();
        $this->assertSame(['client', 'client', false, null], [$jane->role, $jane->portal_type, $jane->active, $jane->contact_id]);
        Notification::assertSentTo($jane, AccountInvitation::class);
        $this->assertStringContainsString('<td>Client · MLD250279</td>', preg_replace('/\s+/', ' ', $this->get('/settings/access')->getContent()));

        $this->post('/settings/users/'.$jane->id.'/status', ['active' => 1]);
        $this->assertSame(['MLD250279'], $this->seen($jane->fresh()));

        // A wrong case can be corrected from Assign menu access.
        $this->actingAs($this->admin)->put('/settings/users/'.$jane->id, ['case_id' => $this->annCase->id])->assertRedirect();
        $this->assertSame(['MLD250280'], $this->seen($jane->fresh()));

        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases', 'cases:edit']]);
        $this->actingAs($staff)->post('/settings/users', ['name' => 'X', 'email' => 'x@mail.test', 'role' => 'client', 'case_id' => $this->samCase->id])->assertForbidden();
    }

    public function test_portal_shows_only_the_case_timeline(): void
    {
        $this->samCase->update(['data' => array_merge($this->samCase->data, ['appointment_date' => '2026-12-24', 'addendum_response_sent_to_ip' => '2026-12-28'])]);
        CrmRecord::create(['module' => 'invoices', 'title' => 'INV-1', 'status' => 'Issued', 'case_id' => $this->samCase->id, 'created_by' => $this->admin->id, 'data' => ['invoice_date' => '2026-12-10', 'amount' => 450.37]]);
        DB::table('case_notes')->insert(['case_id' => $this->samCase->id, 'user_id' => $this->admin->id, 'body' => 'Private staff note', 'created_at' => now(), 'updated_at' => now()]);

        $jane = User::factory()->create(['role' => 'client', 'portal_type' => 'client', 'active' => true]);
        DB::table('case_access')->insert(['case_id' => $this->samCase->id, 'user_id' => $jane->id]);
        $this->actingAs($jane)->get('/portal/'.$this->samCase->id)->assertOk()
            ->assertSee('Appointment Arranged')->assertSee('24 Dec 2026')->assertSee('Case Created')
            ->assertSee('Addendum/Part 35 Responses Sent to IP')->assertDontSee('with Invoice')
            ->assertDontSee('Invoice Sent to IP')->assertDontSee('Private staff note')->assertDontSee('450.37')
            ->assertDontSee('name="body"', false);
        $this->post('/portal/'.$this->samCase->id.'/messages', ['body' => 'Hi'])->assertNotFound();

        $this->actingAs($this->ip('ip_partner'))->get('/portal/'.$this->samCase->id)->assertSee('Invoice Sent to IP')->assertSee('with Invoice');
    }

    public function test_staff_side_has_no_portal_messages_and_previews_both_views(): void
    {
        $this->actingAs($this->admin);
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('PORTAL MESSAGES', $html);
        $this->assertStringContainsString('href="/portal?preview=client"', $html);
        $this->get('/records/cases/'.$this->samCase->id)->assertOk()->assertDontSee('CASE MESSAGES');

        CrmRecord::create(['module' => 'invoices', 'title' => 'INV-1', 'status' => 'Issued', 'case_id' => $this->samCase->id, 'created_by' => $this->admin->id, 'data' => ['invoice_date' => '2026-12-10']]);
        $this->get('/portal/'.$this->samCase->id.'?preview=client')->assertOk()->assertSee('Preview: what the injured client sees')->assertDontSee('Invoice Sent to IP');
        $this->get('/portal/'.$this->samCase->id.'?preview=ip')->assertOk()->assertSee('Preview: what the instructing party sees')->assertSee('Invoice Sent to IP');
        $this->get('/portal')->assertRedirect('/portal?preview=client');
    }

    public function test_envelope_counts_portal_logins_waiting_for_super_admin_approval(): void
    {
        $badge = function (): ?string {
            $html = preg_replace('/\s+/', ' ', $this->get('/')->getContent());
            if (! str_contains($html, 'href="/settings/access#portal-logins"')) {
                return null;
            }

            return preg_match('/<span class="portal-message-count">(\d+)<\/span>/', $html, $m) ? $m[1] : '0';
        };
        $this->actingAs($this->admin);
        $this->assertSame('0', $badge());

        $jane = User::factory()->create(['role' => 'client', 'portal_type' => 'client', 'active' => false]);
        $this->ip('ip_partner', ['active' => false]);
        $this->ip('ip_handler', ['active' => false]); // the firm's partner approves this one
        $this->ip('ip_partner', ['email' => 'p2@harris.test', 'active' => true]);
        $this->assertSame('2', $badge());

        // Switched off by a Super Admin: no longer waiting. Approving it again works as before.
        $this->post('/settings/users/'.$jane->id.'/status', ['active' => 1]);
        $this->post('/settings/users/'.$jane->id.'/status', ['active' => 0]);
        $this->assertSame('1', $badge());
        $this->get('/settings/access')->assertSee('id="portal-logins"', false);

        $staff = User::factory()->create(['role' => 'staff', 'active' => true, 'permissions' => ['cases']]);
        $this->actingAs($staff);
        $this->assertNull($badge());
    }

    public function test_case_page_has_no_client_portal_tab(): void
    {
        $this->actingAs($this->admin)->get('/records/cases/'.$this->samCase->id.'/edit')->assertOk()
            ->assertDontSee('data-overview-tab="portal"', false)->assertSee('data-overview-tab="documents"', false);
        $this->post('/cases/'.$this->samCase->id.'/portal-client', ['name' => 'X', 'email' => 'x@mail.test'])->assertNotFound();
    }

    public function test_existing_client_logins_get_a_portal_type(): void
    {
        $withFirm = User::factory()->create(['role' => 'client', 'contact_id' => $this->firm->id]);
        $single = User::factory()->create(['role' => 'client']);
        $migration = require database_path('migrations/2026_12_14_000008_add_portal_login_types.php');
        DB::table('users')->update(['portal_type' => null, 'portal_scope' => null]);
        $migration->backfill();
        $this->assertSame(['ip_handler', 'firm'], [$withFirm->fresh()->portal_type, $withFirm->fresh()->portal_scope]);
        $this->assertSame('client', $single->fresh()->portal_type);
        $this->assertNull($this->admin->fresh()->portal_type);
    }
}
