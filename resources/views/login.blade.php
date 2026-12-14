@extends('layout')

@section('content')
<div class="login-modal">
    <section class="login-dialog" aria-labelledby="loginHeading">
        @include('partials.auth-brand')

        <div class="login-form-panel">
            <span class="login-form-eyebrow">STAFF SIGN IN</span>
            <h2 id="loginHeading">Sign in to ML Doctors CMS</h2>
            <p class="subtitle" style="margin-bottom: 18px;">Enter your email and password to access your workspace.</p>

            @if(session('success'))
                <div class="login-success" role="status">{{ session('success') }}</div>
            @endif

            @if($errors->any())
                <div class="errors" role="alert">
                    <strong>Sign-in failed</strong>
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="/login">
                @csrf
                <div style="margin-bottom: 14px;">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
                <div style="margin-bottom: 16px;">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <button class="btn primary" type="submit">Sign in</button>
            </form>
        </div>
    </section>
</div>
@endsection
