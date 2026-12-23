<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** System Settings: Company Settings, Access & Users (My Profile & Password is /profile). */
class SettingsController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless($r->user()->active && $r->user()->role === 'admin', 403);
    }

    /** Allowed permission values from config/crm_access.php: "cases" (view), "cases:edit", "cases:delete". */
    private function permissionValues(): array
    {
        return collect(config('crm_access.sections'))
            ->flatMap(fn ($row, $key) => array_map(fn ($level) => $level === 'view' ? $key : $key.':'.$level, $row['levels']))
            ->values()->all();
    }

    /** Edit or Delete on a section also gives View on it. */
    private function withView(array $permissions): array
    {
        foreach ($permissions as $key) {
            $permissions[] = explode(':', $key)[0];
        }

        return array_values(array_unique($permissions));
    }

    /** A client login's firm must be an instructing party in the Clients directory. */
    private function firmRule(): array
    {
        return ['nullable', 'integer', Rule::exists('crm_records', 'id')->where('module', 'contacts')->where('data->type', 'Solicitor')->whereNull('archived_at')];
    }

    public function index(Request $r)
    {
        $this->admin($r);

        return view('settings', ['company' => DB::table('company_settings')->first()]);
    }

    public function accessPage(Request $r)
    {
        $this->admin($r);
        $users = User::with('firm')->orderBy('name')->get();
        // Standard Users get the permission grid; client portal logins get their firm.
        $standard = $users->whereIn('role', ['staff', 'client'])->values();
        $selected = $standard->firstWhere('id', (int) $r->query('user')) ?? $standard->firstWhere('role', 'staff') ?? $standard->first();
        $firms = \App\Models\CrmRecord::where('module', 'contacts')->where('data->type', 'Solicitor')->orderBy('title')->get(['id', 'title']);
        // Client (injured person) logins: the case each one is linked to.
        $cases = \App\Models\CrmRecord::where('module', 'cases')->orderByDesc('id')->get(['id', 'reference', 'title', 'data']);
        $clientCase = DB::table('case_access')->whereIn('user_id', $users->where('role', 'client')->pluck('id'))->pluck('case_id', 'user_id');

        return view('settings-access', ['users' => $users, 'standard' => $standard, 'selected' => $selected, 'firms' => $firms, 'cases' => $cases, 'clientCase' => $clientCase]);
    }

    public function user(Request $r)
    {
        $this->admin($r);
        $data = $r->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:254|unique:users',
            'role' => ['required', Rule::in(['admin', 'staff', 'ip_partner', 'ip_handler', 'client'])],
            'case_id' => ['required_if:role,client', 'nullable', 'integer', Rule::exists('crm_records', 'id')->where('module', 'cases')->whereNull('archived_at')],
            'permissions' => 'array',
            'permissions.*' => Rule::in($this->permissionValues()),
            'contact_id' => [...$this->firmRule(), Rule::requiredIf(fn () => in_array($r->input('role'), ['ip_partner', 'ip_handler'], true))],
        ]);
        // Portal logins have the client role: IP logins are tied to their firm, client (injured person) logins to one case.
        $portalType = in_array($data['role'], ['ip_partner', 'ip_handler', 'client'], true) ? $data['role'] : null;
        // No password is chosen here: the new user sets it from the invitation. Until then the account has a random one.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $portalType ? 'client' : $data['role'],
            'portal_type' => $portalType,
            'portal_scope' => $portalType === 'ip_handler' ? 'own' : null,
            'contact_id' => in_array($portalType, ['ip_partner', 'ip_handler'], true) ? $data['contact_id'] : null,
            'password' => Str::password(40),
            'active' => false,
            'permissions' => $data['role'] === 'staff' ? $this->withView($data['permissions'] ?? []) : [],
        ]);
        if ($portalType === 'client') {
            DB::table('case_access')->insert(['case_id' => $data['case_id'], 'user_id' => $user->id]);
        }
        $sent = $this->invite($r, $user);

        return redirect('/settings/access')->with($sent ? 'success' : 'error', $sent
            ? 'Login created for '.$user->email.'. An invitation to set a password has been emailed; approve the account when ready.'
            : 'Login created, but the invitation email could not be sent. Check the mail settings, then use “Resend invitation”.');
    }

    public function resendInvite(Request $r, User $user)
    {
        $this->admin($r);
        abort_if($user->id === $r->user()->id, 422);

        return back()->with(...($this->invite($r, $user)
            ? ['success', 'Invitation sent again to '.$user->email.'.']
            : ['error', 'The invitation email could not be sent. Check the mail settings.']));
    }

    private function invite(Request $r, User $user): bool
    {
        $token = PasswordBroker::broker('invitations')->createToken($user);
        try {
            $user->notify(new AccountInvitation($token, $r->user()->name));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
        $user->forceFill(['invited_at' => now()])->save();

        return true;
    }

    /**
     * Edit another user's name, email, login type and (optionally) password. The Super Admin confirms with their own
     * password; the user is signed out everywhere.
     */
    public function updateUser(Request $r, User $user)
    {
        $this->admin($r);
        abort_if($user->id === $r->user()->id, 422, 'Change your own details in My Profile.');
        $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        $data = $r->validateWithBag('editUser', [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['admin', 'staff', 'ip_partner', 'ip_handler', 'client'])],
            'contact_id' => [...$this->firmRule(), Rule::requiredIf(fn () => in_array($r->input('role'), ['ip_partner', 'ip_handler'], true))],
            'case_id' => ['required_if:role,client', 'nullable', 'integer', Rule::exists('crm_records', 'id')->where('module', 'cases')->whereNull('archived_at')],
            'password' => ['nullable', 'string', 'confirmed', Password::min(12)],
            'current_password' => 'required|current_password',
        ], [
            'contact_id.required' => 'Choose the instructing party (firm).',
            'case_id.required_if' => 'Choose the client’s case.',
            'current_password.current_password' => 'Your own password is not correct. Nothing was changed.',
        ]);
        $portalType = in_array($data['role'], ['ip_partner', 'ip_handler', 'client'], true) ? $data['role'] : null;
        $isIp = in_array($portalType, ['ip_partner', 'ip_handler'], true);
        $sameFirm = $isIp && (int) $user->contact_id === (int) $data['contact_id'];
        $newEmail = $data['email'] !== $user->email;
        $newPassword = filled($data['password'] ?? null);

        DB::transaction(function () use ($user, $data, $portalType, $isIp, $sameFirm, $newEmail, $newPassword) {
            if ($newEmail || $newPassword) {
                PasswordBroker::broker('invitations')->deleteToken($user); // an unused invitation link must stop working
            }
            $changes = [
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $portalType ? 'client' : $data['role'],
                'portal_type' => $portalType,
                // "Every firm case" was granted by the old firm: at a new firm the handler starts with their own cases.
                'portal_scope' => $portalType === 'ip_handler' ? ($sameFirm ? ($user->portal_scope ?? 'own') : 'own') : null,
                'portal_refused_at' => $portalType ? $user->portal_refused_at : null,
                'contact_id' => $isIp ? $data['contact_id'] : null,
                // A new Standard User starts with the usual permissions; the grid below changes them.
                'permissions' => $data['role'] !== 'staff' ? [] : ($user->role === 'staff' ? $user->permissions : $this->withView(config('crm_access.new_user_defaults'))),
            ];
            if ($newPassword) {
                $changes += ['password' => $data['password'], 'remember_token' => Str::random(60), 'invited_at' => null];
            }
            $user->forceFill($changes)->save();

            $links = DB::table('case_access')->where('user_id', $user->id);
            if ($portalType !== 'client') {
                $links->delete();
            } elseif (! (clone $links)->where('case_id', $data['case_id'])->exists()) {
                $links->delete();
                DB::table('case_access')->insert(['case_id' => $data['case_id'], 'user_id' => $user->id]);
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });

        return redirect('/settings/access')->with('success', $user->name.' updated. They have been signed out'
            .($newPassword ? ' and need the new password to sign in.' : '.')
            .($newEmail && ! $newPassword && $user->invited_at ? ' Use “Resend invitation” to send the link to the new email.' : ''));
    }

    /** Approve (active = 1) or deactivate an account. */
    public function status(Request $r, User $user)
    {
        $this->admin($r);
        abort_if($user->id === $r->user()->id, 422, 'You cannot change your own access here.');
        $active = (bool) $r->validate(['active' => 'required|boolean'])['active'];
        // A portal login a Super Admin switches off is no longer "waiting for approval".
        $user->update(['active' => $active, 'portal_refused_at' => $active ? null : ($user->role === 'client' ? now() : $user->portal_refused_at)]);
        if (! $active) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return back()->with('success', $user->name.($active ? ' approved: they can now sign in.' : ' deactivated: they can no longer sign in.'));
    }

    public function access(Request $r, User $user)
    {
        $this->admin($r);
        abort_if($user->id === $r->user()->id, 422, 'You cannot change your own access here.');
        if ($user->role === 'client' && ! $user->isIp()) {
            $caseId = $r->validate(['case_id' => ['required', 'integer', Rule::exists('crm_records', 'id')->where('module', 'cases')->whereNull('archived_at')]])['case_id'];
            DB::transaction(function () use ($user, $caseId) {
                DB::table('case_access')->where('user_id', $user->id)->delete();
                DB::table('case_access')->insert(['case_id' => $caseId, 'user_id' => $user->id]);
            });
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return redirect('/settings/access?user='.$user->id)->with('success', 'Case updated for '.$user->name.'.');
        }
        if ($user->role === 'client') {
            $data = $r->validate(['contact_id' => [...$this->firmRule(), 'required'], 'portal_scope' => ['nullable', Rule::in(['own', 'firm'])]]);
            $user->update(['contact_id' => $data['contact_id']] + ($user->portalType() === 'ip_handler' ? ['portal_scope' => $data['portal_scope'] ?? 'own'] : []));
            DB::table('sessions')->where('user_id', $user->id)->delete();

            return redirect('/settings/access?user='.$user->id)->with('success', 'Portal access updated for '.$user->name.'.');
        }
        $data = $r->validate(['active' => 'sometimes|boolean', 'permissions' => 'array', 'permissions.*' => Rule::in($this->permissionValues())]);
        $user->update(['permissions' => $this->withView($data['permissions'] ?? [])] + (array_key_exists('active', $data) ? ['active' => (bool) $data['active']] : []));
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return redirect('/settings/access?user='.$user->id)->with('success', 'Access updated for '.$user->name.'.');
    }

    public function company(Request $r)
    {
        $this->admin($r);
        $data = $r->validate(['name' => 'required|string|max:255', 'email' => 'nullable|email|max:254', 'address' => 'nullable|string|max:2000']);
        DB::table('company_settings')->updateOrInsert(['id' => 1], [...$data, 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('success', 'Company details saved.');
    }

    public function profile(Request $r)
    {
        $r->merge($r->has('email') ? ['email' => strtolower(trim((string) $r->input('email')))] : []);
        $data = $r->validate(['name' => 'required|string|max:255', 'email' => ['sometimes', 'required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($r->user()->id)], 'password' => ['nullable', 'confirmed', Password::min(12)], 'current_password' => 'required|current_password']);
        if (empty($data['password'])) {
            unset($data['password']);
        }unset($data['current_password']);
        $r->user()->update($data);

        return back()->with('success', 'Profile saved.');
    }
}
