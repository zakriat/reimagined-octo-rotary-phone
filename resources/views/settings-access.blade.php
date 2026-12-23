@extends('layout')

@section('content')
@php($sections = config('crm_access.sections'))
@php($loginTypes = ['staff' => 'Standard User', 'admin' => 'Super Admin', 'ip_partner' => 'IP Partner', 'ip_handler' => 'IP File Handler', 'client' => 'Client'])
@php($levelNames = ['view' => 'View', 'edit' => 'Edit', 'delete' => 'Delete'])
<div class="crumb">System Settings / Access &amp; Users</div>
<div class="section-kicker">ADMINISTRATION</div>
<div class="titlebar">
    <div>
        <h1 class="title">SYSTEM SETTINGS</h1>
        <div class="subtitle">Create logins, approve accounts and choose what each Standard User can see and change.</div>
    </div>
</div>

<div class="route-page access-page">
    <section class="route-card">
        <div class="headrow">
            <div>
                <h2>ACCESS &amp; USERS</h2>
                <p class="admin-panel-copy">Create logins for Standard Users or Super Admins, then approve each account and set its permissions.</p>
            </div>
            <span class="tag">Super Admin control</span>
        </div>
        <div class="access-note"><strong>Super Admin only.</strong> Only an approved Super Admin can create or approve accounts. Super Admin accounts have full access, including Company Financials. Standard User access is chosen below.</div>

        <form method="post" action="/settings/users" class="access-create">
            @csrf
            <div class="fieldgrid access-create-fields">
                <div>
                    <label for="newName">Team member name</label>
                    <input id="newName" name="name" value="{{ old('name') }}" placeholder="Full name" required>
                </div>
                <div>
                    <label for="newEmail">Work email</label>
                    <input id="newEmail" type="email" name="email" value="{{ old('email') }}" placeholder="name@company.co.uk" required>
                </div>
                <div>
                    <label for="newRole">Login type</label>
                    <select id="newRole" name="role" data-login-type>
                        @foreach($loginTypes as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', 'staff') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="access-permissions" data-client-only hidden>
                <strong>Instructing party (firm)</strong>
                <p>An IP Partner sees all of the firm’s cases once you approve the login. An IP File Handler is approved by the firm’s partner and sees the cases where they are the file handler, or all firm cases if the partner allows it.</p>
                @include('settings.partials.firm-select', ['id' => 'newFirm', 'value' => old('contact_id')])
            </div>
            <div class="access-permissions" data-case-only hidden>
                <strong>Case</strong>
                <p>The client’s case. They only see this case’s progress timeline once you approve the login. Choosing a case fills in their name and email from it.</p>
                @include('settings.partials.case-select', ['id' => 'newCase', 'value' => old('case_id'), 'fill' => true])
            </div>
            <div class="access-permissions" data-standard-only>
                <strong>Standard User permissions</strong>
                <p>Choose what this user may open and change. Financials and Company Financials are off unless selected.</p>
                @include('settings.partials.permission-grid', ['granted' => old('permissions', config('crm_access.new_user_defaults'))])
            </div>
            <p class="access-help">The new user is emailed an invitation to set their own password. You can also set a password for them below with “Edit user”.</p>
            <button type="submit" class="btn primary">Create login for approval</button>
        </form>

        <div class="table-scroll access-accounts">
            <table class="sample-table" id="portal-logins">
                <thead>
                    <tr><th>User</th><th>Email</th><th>Login type</th><th>Account status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                        @php($status = $user->active ? ['Approved', 'is-approved'] : ($user->invited_at ? ['Invited · Pending approval', 'is-pending'] : ['Pending approval', 'is-pending']))
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>{{ $user->role === 'client' ? \App\Models\User::PORTAL_TYPES[$user->portalType()].' · '.($user->isIp() ? ($user->firm?->title ?? 'no firm') : ($cases->firstWhere('id', $clientCase[$user->id] ?? 0)?->reference ?? 'no case')) : ($loginTypes[$user->role] ?? ucfirst($user->role)) }}</td>
                            <td><span class="account-status {{ $status[1] }}">{{ $status[0] }}</span></td>
                            <td>
                                @if($user->id === auth()->id())
                                    <span class="access-you">You</span>
                                @else
                                    <div class="access-actions">
                                        <form method="post" action="/settings/users/{{ $user->id }}/status">
                                            @csrf
                                            <input type="hidden" name="active" value="{{ $user->active ? 0 : 1 }}">
                                            @if($user->active)
                                                <button type="submit" class="btn" data-confirm="{{ $user->name }} will be signed out and can't sign in until approved again." data-confirm-title="Deactivate {{ $user->name }}" data-confirm-ok="Deactivate">Deactivate</button>
                                            @else
                                                <button type="submit" class="btn primary">Approve</button>
                                            @endif
                                        </form>
                                        @if($user->invited_at || ! $user->active)
                                            <form method="post" action="/settings/users/{{ $user->id }}/invite">
                                                @csrf
                                                <button type="submit" class="btn" title="Email a new link to set a password">Resend invitation</button>
                                            </form>
                                        @endif
                                        <button type="button" class="btn" data-edit-user="{{ json_encode(['edit_user' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->portalType() ?? $user->role, 'contact_id' => $user->contact_id, 'case_id' => $clientCase[$user->id] ?? null]) }}">Edit user</button>
                                        @if(in_array($user->role, ['staff', 'client'], true))
                                            <a class="btn" href="/settings/access?user={{ $user->id }}#assign-access">Access</a>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="route-card" id="assign-access">
        <div class="headrow">
            <div>
                <h2>Assign menu access</h2>
                <p class="admin-panel-copy">Update permissions for a Standard User, or the firm of an IP portal login. Super Admin accounts always keep full access.</p>
            </div>
        </div>
        @if($standard->isEmpty())
            <div class="dashboard-state"><span><strong>No Standard Users or client logins yet</strong><small>Create a login above; it appears here to set its access.</small></span></div>
        @else
            <form method="get" action="/settings/access#assign-access" class="access-pick">
                <label for="accessUser">Select user</label>
                <select id="accessUser" name="user" onchange="this.form.submit()">
                    @foreach($standard->groupBy('role') as $role => $group)
                        <optgroup label="{{ $role === 'client' ? 'Portal logins' : 'Standard Users' }}">
                            @foreach($group as $user)
                                <option value="{{ $user->id }}" @selected($selected?->id === $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn">Show</button></noscript>
            </form>
            <form method="post" action="/settings/users/{{ $selected->id }}">
                @csrf
                @method('PUT')
                @if($selected->role === 'client' && ! $selected->isIp())
                    <p class="permission-help"><strong>Client</strong>: portal only, this case’s timeline/history.</p>
                    <label for="editCase">Case</label>
                    @include('settings.partials.case-select', ['id' => 'editCase', 'value' => $clientCase[$selected->id] ?? null, 'fill' => false])
                @elseif($selected->role === 'client')
                    <p class="permission-help"><strong>{{ \App\Models\User::PORTAL_TYPES[$selected->portalType()] }}</strong>: portal only, case timeline/history.</p>
                    <label for="editFirm">Instructing party (firm)</label>
                    @include('settings.partials.firm-select', ['id' => 'editFirm', 'value' => $selected->contact_id])
                    @if($selected->portalType() === 'ip_handler')
                        <label for="editScope">Cases they see</label>
                        <select id="editScope" name="portal_scope">
                            <option value="own" @selected($selected->portal_scope !== 'firm')>Own cases (where they are the file handler)</option>
                            <option value="firm" @selected($selected->portal_scope === 'firm')>All firm cases</option>
                        </select>
                        <p class="permission-help">Normally the firm’s partner approves file handlers and chooses this from their portal.</p>
                    @endif
                @else
                    @include('settings.partials.permission-grid', ['granted' => $selected->permissions ?? []])
                @endif
                <button type="submit" class="btn primary">Save User Access</button>
            </form>
        @endif
    </section>
</div>

@php($editErrors = $errors->editUser)
@php($editAgain = $editErrors->any() ? \Illuminate\Support\Arr::only(old(), ['edit_user', 'name', 'email', 'role', 'contact_id', 'case_id']) : null)
<dialog class="crm-dialog edit-user-dialog" id="editUserDialog" aria-labelledby="editUserTitle" @if($editAgain) data-reopen="{{ json_encode($editAgain) }}" @endif>
    <form method="post" data-keep-enabled>
        @csrf
        <input type="hidden" name="edit_user">
        <h2 id="editUserTitle">Edit user</h2>
        <p>Saving signs this user out everywhere.</p>
        @if($editErrors->any())
            <div class="directory-form-error" role="alert" data-edit-errors>
                @foreach($editErrors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        <div class="edit-user-grid">
            <div>
                <label for="editUserName">Name</label>
                <input id="editUserName" name="name" required maxlength="255" autocomplete="off">
            </div>
            <div>
                <label for="editUserEmail">Email (used to sign in)</label>
                <input id="editUserEmail" type="email" name="email" required maxlength="254" autocomplete="off">
            </div>
            <div class="is-wide">
                <label for="editUserRole">Login type</label>
                <select id="editUserRole" name="role">
                    @foreach($loginTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <small data-edit-role-note="admin" hidden>Super Admins have full access, including Company Financials and these settings.</small>
                <small data-edit-role-note="staff" hidden>Choose what a Standard User can see and change under “Assign menu access”.</small>
            </div>
            <div class="is-wide" data-edit-firm hidden>
                <label for="editUserFirm">Instructing party (firm)</label>
                @include('settings.partials.firm-select', ['id' => 'editUserFirm', 'value' => null])
            </div>
            <div class="is-wide" data-edit-case hidden>
                <label for="editUserCase">Case</label>
                @include('settings.partials.case-select', ['id' => 'editUserCase', 'value' => null, 'fill' => false])
            </div>
            <div>
                <label for="editUserPassword">New password (optional)</label>
                <input id="editUserPassword" type="password" name="password" minlength="12" autocomplete="new-password" aria-describedby="editUserPasswordHelp">
                <small id="editUserPasswordHelp">At least 12 characters. Leave blank to keep the current one.</small>
            </div>
            <div>
                <label for="editUserPasswordConfirm">Confirm new password</label>
                <input id="editUserPasswordConfirm" type="password" name="password_confirmation" minlength="12" autocomplete="new-password">
            </div>
            <div class="is-wide edit-user-own">
                <label for="editUserOwnPassword">Your own password, to confirm</label>
                <input id="editUserOwnPassword" type="password" name="current_password" required autocomplete="current-password">
            </div>
        </div>
        <div class="confirm-dialog-actions">
            <button type="button" class="btn" data-edit-cancel>Cancel</button>
            <button type="submit" class="btn primary">Save user</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('editUserDialog');
        const form = dialog.querySelector('form');
        const fields = form.elements;
        const syncRole = () => {
            const role = fields.role.value;
            dialog.querySelector('[data-edit-firm]').hidden = !role.startsWith('ip_');
            dialog.querySelector('[data-edit-case]').hidden = role !== 'client';
            dialog.querySelectorAll('[data-edit-role-note]').forEach((n) => { n.hidden = n.dataset.editRoleNote !== role; });
        };
        const open = (user) => {
            form.reset();
            form.action = `/settings/users/${encodeURIComponent(user.edit_user)}/edit`;
            Object.entries(user).forEach(([key, value]) => {
                fields[key].value = value ?? '';
                fields[key].dispatchEvent(new Event('change', { bubbles: true })); // searchable dropdowns show the new value
            });
            syncRole();
            dialog.showModal();
        };
        fields.role.addEventListener('change', syncRole);
        document.querySelectorAll('[data-edit-user]').forEach((btn) => btn.addEventListener('click', () => {
            dialog.querySelector('[data-edit-errors]')?.remove(); // errors from an earlier try don't belong to this user
            open(JSON.parse(btn.dataset.editUser));
        }));
        dialog.querySelector('[data-edit-cancel]').addEventListener('click', () => dialog.close());
        // Reopen after a failed save, once the searchable dropdowns are ready.
        if (dialog.dataset.reopen) window.addEventListener('DOMContentLoaded', () => open(JSON.parse(dialog.dataset.reopen)));
    })();
    // Edit or Delete ticks View on the same row; unticking View clears the rest.
    document.querySelectorAll('.permission-table tbody tr').forEach((row) => {
        const view = row.querySelector('[data-level="view"]');
        const others = row.querySelectorAll('[data-level="edit"], [data-level="delete"]');
        others.forEach((box) => box.addEventListener('change', () => { if (box.checked && view) view.checked = true; }));
        view?.addEventListener('change', () => { if (!view.checked) others.forEach((box) => { box.checked = false; }); });
    });
    // Super Admin and Client portal logins don't use these permissions.
    const loginType = document.querySelector('[data-login-type]');
    const standardOnly = document.querySelector('[data-standard-only]');
    const clientOnly = document.querySelector('[data-client-only]');
    const caseOnly = document.querySelector('[data-case-only]');
    const syncType = () => {
        if (standardOnly) standardOnly.hidden = loginType.value !== 'staff';
        if (clientOnly) clientOnly.hidden = !loginType.value.startsWith('ip_');
        if (caseOnly) caseOnly.hidden = loginType.value !== 'client';
    };
    // Picking the client's case fills in their name and email.
    document.querySelector('[data-case-fill]')?.addEventListener('change', (event) => {
        const option = event.target.selectedOptions[0];
        const name = document.getElementById('newName');
        const email = document.getElementById('newEmail');
        if (option?.dataset.name && name) name.value = option.dataset.name;
        if (option?.dataset.email && email) email.value = option.dataset.email;
    });
    loginType?.addEventListener('change', syncType);
    syncType();
</script>
@endsection
