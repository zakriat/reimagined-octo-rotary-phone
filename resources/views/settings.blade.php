@extends('layout')

@section('content')
<div class="crumb">System Settings / Company Settings</div>
<div class="section-kicker">ADMINISTRATION</div>
<div class="titlebar">
    <div>
        <h1 class="title">SYSTEM SETTINGS</h1>
        <div class="subtitle">Company details used by portal workflows and generated documents.</div>
    </div>
</div>

<div class="route-page">
    <section class="route-card">
        <div class="headrow">
            <h2>Company Settings</h2>
            <span class="tag">Organisation</span>
        </div>
        <form method="post" action="/settings/company">
            @csrf
            <div class="fieldgrid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                <div>
                    <label for="companyName">Company name</label>
                    <input id="companyName" name="name" value="{{ old('name', $company->name ?? 'ML Doctors') }}" required>
                </div>
                <div>
                    <label for="companyEmail">Company email</label>
                    <input id="companyEmail" name="email" type="email" value="{{ old('email', $company->email ?? '') }}">
                </div>
                <div style="grid-column: 1 / -1;">
                    <label for="companyAddress">Registered or correspondence address</label>
                    <textarea id="companyAddress" name="address">{{ old('address', $company->address ?? '') }}</textarea>
                </div>
            </div>
            <div style="display:flex; justify-content:flex-end; margin-top:12px;">
                <button type="submit" class="btn primary">Save Company Settings</button>
            </div>
        </form>
    </section>
</div>
@endsection
