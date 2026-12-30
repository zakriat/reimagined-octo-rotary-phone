@extends('layout')

@section('content')
<div class="crumb">Case Management / User Guide</div>
<div class="titlebar user-guide-titlebar">
    <div>
        <h1 class="title">MLD CMS USER GUIDE</h1>
        <div class="subtitle">Find guidance for your day-to-day case management tasks.</div>
    </div>
</div>

@php
    $guideCards = [
        ['icon' => 'dashboard', 'title' => 'Dashboard', 'description' => 'See case activity and outstanding work.', 'href' => '/', 'permission' => null, 'steps' => ['Open Dashboard.', 'Review the outstanding work and case activity.', 'Use a shortcut or recent case link to open a record.']],
        ['icon' => 'overview', 'title' => 'Case Overview', 'description' => 'Review the current case and its timeline.', 'href' => '/records/cases', 'permission' => 'cases', 'steps' => ['Open Medical Cases and select a case.', 'Review its timeline and case information.', 'Open the appropriate tab to see more details.']],
        ['icon' => 'instructions', 'title' => 'New Instructions', 'description' => 'Enter a referral or upload it for AI extraction.', 'href' => '/records/cases/create', 'permission' => 'cases', 'steps' => ['Open New Instructions.', 'Enter the referral manually or upload the instruction file.', 'Verify any extracted details and select the instructing party and expert.', 'Create the case.']],
        ['icon' => 'cases', 'title' => 'Medical Cases', 'description' => 'Search, review and update case records.', 'href' => '/records/cases', 'permission' => 'cases', 'steps' => ['Expand Medical Cases.', 'Choose List of Medical Cases or Current Case.', 'Open the case and use its tabs to update details, documents, appointments and notes.']],
        ['icon' => 'appointments', 'title' => 'Appointments', 'description' => 'Review scheduled examinations and case activity.', 'href' => '/records/appointments', 'permission' => 'appointments', 'steps' => ['Open the Appointments section.', 'Find the relevant appointment or linked case.', 'Review the scheduled examination and update the record where permitted.']],
        ['icon' => 'reports', 'title' => 'Reports', 'description' => 'Review reports and outstanding expert actions.', 'href' => '/records/reports', 'permission' => 'reports', 'steps' => ['Open Reports.', 'Find the relevant report record.', 'Review its status and follow up as needed.']],
        ['icon' => 'financials', 'title' => 'Financials', 'description' => 'Follow invoice and payment status.', 'href' => '/financials', 'permission' => 'invoices', 'steps' => ['Open Financials.', 'Review the invoice and payment status.', 'Check outstanding amounts against case records.']],
        ['icon' => 'experts', 'title' => 'Medical Experts', 'description' => 'Find experts and their specialisms.', 'href' => '/records/contacts?type=Expert', 'permission' => 'expert', 'steps' => ['Open Medical Experts or List of Experts.', 'Search by name or specialism.', 'Review the expert profile and contact details.']],
        ['icon' => 'clients', 'title' => 'Clients & IPs', 'description' => 'Find client and instructing party records.', 'href' => '/records/contacts?type=Solicitor', 'permission' => 'solicitor', 'steps' => ['Open Clients or List of IPs.', 'Search for the instructing party.', 'Review the saved details and update where authorised.']],
        ['icon' => 'diagnostics', 'title' => 'Diagnostics', 'description' => 'Manage diagnostic service records.', 'href' => '/records/diagnostics', 'permission' => 'diagnostics', 'steps' => ['Open Diagnostics.', 'Find the relevant referral or case service.', 'Review the record and status.']],
        ['icon' => 'rehab', 'title' => 'Rehabilitation', 'description' => 'Review rehabilitation service records.', 'href' => '/records/rehab', 'permission' => 'rehab', 'steps' => ['Open Rehabilitation.', 'Find the relevant service record.', 'Review provider details and case status.']],
        ['icon' => 'company', 'title' => 'Company Financials', 'description' => 'Review company-level financial records.', 'href' => '/financials', 'permission' => 'company_financials', 'steps' => ['Open Company Financials.', 'Review the financial records.', 'Check invoice and payment information.']],
        ['icon' => 'directories', 'title' => 'Master Directories', 'description' => 'Maintain experts, IPs and providers.', 'href' => '/records/contacts', 'permission' => 'contacts', 'steps' => ['Expand Master Directories.', 'Choose the relevant directory.', 'Search before adding a new entry to avoid duplication.', 'Add or update the record if permitted.']],
        ['icon' => 'mi', 'title' => 'MI Reports', 'description' => 'Review management information by date and stage.', 'href' => '/mi-reports', 'permission' => 'mi_reports', 'steps' => ['Expand MI Reports.', 'Choose a report such as Awaiting Appointment or Cases by IP.', 'Review the results using the appropriate filters.']],
        ['icon' => 'calendar', 'title' => 'Calendar', 'description' => 'View scheduled appointments and case work.', 'href' => '/calendar', 'permission' => 'calendar', 'steps' => ['Open Calendar.', 'Choose the required date.', 'Review scheduled appointments and case work.']],
        ['icon' => 'settings', 'title' => 'System Settings', 'description' => 'Manage company and CMS configuration.', 'href' => '/settings', 'permission' => 'admin', 'steps' => ['Expand System Settings.', 'Select Company Settings or Access & Users.', 'Review settings and change them only when authorised.']],
        ['icon' => 'profile', 'title' => 'Access & Users', 'description' => 'Manage team logins and permissions.', 'href' => '/settings/access', 'permission' => 'admin', 'steps' => ['Open System Settings, then Access & Users.', 'Review team accounts and approval status.', 'Assign the appropriate menu and action permissions.']],
    ];
    $user = auth()->user();
    $guideCards = collect($guideCards)->filter(fn ($card) => match($card['permission']) {
        null => true,
        'admin' => $user->role === 'admin',
        'expert' => $user->canContact('Expert'),
        'solicitor' => $user->canContact('Solicitor'),
        default => $user->canAccess($card['permission']),
    })->values();
    $quickLinks = ['instructions' => 'Receive an instruction', 'cases' => 'Keep a case up to date', 'directories' => 'Add a missing directory record', 'profile' => 'Manage team access'];
@endphp
<div class="user-guide-page compact-guide" id="mldGuide">
    <label class="guide-search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5" stroke-linecap="round"/></svg>
        <input id="guideSearch" type="search" aria-label="Search the user guide" placeholder="Search the user guide…" autocomplete="off">
    </label>
    <section class="guide-explore" aria-labelledby="guideExploreTitle">
        <h2 id="guideExploreTitle">EXPLORE THE WORKSPACE</h2>
        <div class="guide-explore-grid">
            @foreach($guideCards as $card)
                <button type="button" class="guide-explore-card" data-guide-open="{{ $card['icon'] }}" aria-haspopup="dialog" aria-controls="guide-dialog-{{ $card['icon'] }}" data-guide-search="{{ $card['title'].' '.$card['description'].' '.implode(' ', $card['steps']) }}">
                    @include('partials.compact-motif', ['icon' => $card['icon']])
                    <span class="guide-card-copy"><strong>{{ $card['title'] }}</strong><span>{{ $card['description'] }}</span></span>
                    <span class="guide-card-arrow" aria-hidden="true">›</span>
                </button>
            @endforeach
        </div>
        <p id="guideNoResults" class="guide-no-results" role="status" hidden>No matching guide topics. Try a different search.</p>
    </section>

    @if($guideCards->contains(fn ($card) => isset($quickLinks[$card['icon']])))
    <section class="guide-workflows" aria-labelledby="guideWorkflowTitle">
        <h2 id="guideWorkflowTitle">COMMON WORKFLOWS</h2>
        <div class="guide-quick-list">
            @foreach($guideCards as $card)
                @if(isset($quickLinks[$card['icon']]))
                <button type="button" data-guide-open="{{ $card['icon'] }}" aria-haspopup="dialog" aria-controls="guide-dialog-{{ $card['icon'] }}">
                    <span>{{ $quickLinks[$card['icon']] }}</span><span aria-hidden="true">›</span>
                </button>
                @endif
            @endforeach
        </div>
    </section>
    @endif
    <p class="guide-help-note">Menu availability depends on your permissions. If a menu item is missing, ask your Super Admin.</p>

    @foreach($guideCards as $card)
        <dialog class="guide-dialog" id="guide-dialog-{{ $card['icon'] }}" aria-labelledby="guide-title-{{ $card['icon'] }}">
            <div class="guide-dialog-head">
                @include('partials.compact-motif', ['icon' => $card['icon']])
                <h2 id="guide-title-{{ $card['icon'] }}">{{ $card['title'] }}</h2>
                <button type="button" class="guide-dialog-close" data-guide-close aria-label="Close guidance">×</button>
            </div>
            <p>{{ $card['description'] }}</p>
            <h3>HOW TO USE</h3>
            <ol>
                @foreach($card['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            <p class="guide-dialog-tip">{{ $card['icon'] === 'instructions' ? 'Always check AI-extracted details against the instruction before saving.' : 'Only access or amend records for which you have authorisation.' }}</p>
            <div class="guide-dialog-actions">
                <button type="button" class="btn" data-guide-close>Back to User Guide</button>
                <a href="{{ $card['href'] }}" class="btn primary">Open {{ $card['title'] }}</a>
            </div>
        </dialog>
    @endforeach
</div>
<script id="mld-guide-interactions">
@include('partials.guide-interactions')
</script>
@endsection
