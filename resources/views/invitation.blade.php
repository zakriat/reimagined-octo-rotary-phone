@extends('layout')

@section('content')
<div class="login-modal">
    <section class="login-dialog" aria-labelledby="inviteHeading">
        @include('partials.auth-brand')

        <div class="login-form-panel">
            <span class="login-form-eyebrow">NEW ACCOUNT</span>
            <h2 id="inviteHeading">Set your password</h2>
            <p class="subtitle" style="margin-bottom: 18px;">Choose the password you will use to sign in. Use at least 12 characters.</p>

            @if($errors->any())
                <div class="errors" role="alert">
                    <strong>Password not set</strong>
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="/invitation">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div style="margin-bottom: 14px;">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" required readonly>
                </div>
                <div style="margin-bottom: 14px;">
                    <label for="password">New password</label>
                    <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required autofocus>
                </div>
                <div style="margin-bottom: 16px;">
                    <label for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
                </div>
                <button class="btn primary" type="submit">Set password</button>
            </form>
        </div>
    </section>
</div>
@endsection
