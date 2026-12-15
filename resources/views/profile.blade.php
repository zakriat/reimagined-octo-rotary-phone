@extends('layout')

@section('content')
<div class="crumb">System Settings / My Profile &amp; Password</div>
<div class="section-kicker">ACCOUNT SETTINGS</div>
<div class="titlebar">
    <div>
        <h1 class="title">MY PROFILE &amp; PASSWORD</h1>
        <div class="subtitle">Update your display name, sign-in email and password.</div>
    </div>
</div>

<div class="route-page">
    <form method="post" class="route-card" action="/profile" style="max-width:720px;">
        @csrf
        <div class="fieldgrid" style="grid-template-columns: 1fr;">
            <div>
                <label for="profileName">Display name</label>
                <input id="profileName" name="name" value="{{ old('name', auth()->user()->name) }}" required>
            </div>
            <div>
                <label for="profileEmail">Sign-in email</label>
                <input id="profileEmail" type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required autocomplete="email">
            </div>
            <div>
                <label for="currentPassword">Current password</label>
                <input id="currentPassword" type="password" name="current_password" required autocomplete="current-password">
            </div>
            <div>
                <label for="newPassword">New password (optional; at least 12 characters)</label>
                <input id="newPassword" type="password" name="password" autocomplete="new-password">
            </div>
            <div>
                <label for="confirmPassword">Confirm new password</label>
                <input id="confirmPassword" type="password" name="password_confirmation" autocomplete="new-password">
            </div>
        </div>
        <div style="display:flex; justify-content:flex-end; margin-top:14px;">
            <button type="submit" class="btn primary">Save Profile</button>
        </div>
    </form>
</div>
@endsection
