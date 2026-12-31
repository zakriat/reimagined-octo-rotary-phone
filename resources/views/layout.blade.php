<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', ($company->name ?? 'ML Doctors') . ' · Case Management')</title>
    <link rel="stylesheet" href="/crm.css?v={{ filemtime(public_path('crm.css')) }}">
    <link rel="stylesheet" href="/crm-compact.css?v={{ filemtime(public_path('crm-compact.css')) }}">
</head>
<body>
@auth
<div class="secure-strip">
    <b>PRIVATE STAFF PORTAL</b>
    <span>{{ $company->name ?? 'ML Doctors Ltd' }} · Live authenticated workspace</span>
</div>

<header class="top">
    <div class="role-login-actions" aria-label="Signed-in account">
        @if(auth()->user()->role !== 'client')
            <a class="client-view-toggle" href="/portal?preview=client" title="See the portal as a client sees it">
                <span aria-hidden="true">◉</span> CASE VIEW<span class="cv-extra"> (CLIENT VIEW)</span>
            </a>
            <a class="user-guide-link" href="/user-guide" title="Open the CRM user guide" aria-label="Open the CRM user guide">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 5.5c2.8-.9 5.3-.4 7.5 1.2 2.2-1.6 4.7-2.1 7.5-1.2v13c-2.8-.9-5.3-.4-7.5 1.2-2.2-1.6-4.7-2.1-7.5-1.2z"/><path d="M12 6.8v12.8"/></svg>
                USER GUIDE
            </a>
        @endif
        <span class="role-session-pill">{{ auth()->user()->role === 'admin' ? 'Super Admin' : (\App\Models\User::PORTAL_TYPES[auth()->user()->portalType()] ?? ucfirst(auth()->user()->role)) }}</span>
        <div class="session-menu-wrap">
            <button type="button" class="role-signout" id="sessionMenuToggle" aria-haspopup="menu" aria-expanded="false">
                Sign out <span class="signout-chevron" aria-hidden="true"><svg viewBox="0 0 12 8"><path d="M1.5 1.75 6 6.25l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
            </button>
            <div class="session-menu" id="sessionMenu" role="menu" hidden>
                <a href="/profile" role="menuitem">My Profile</a>
                @if(auth()->user()->role === 'admin')
                    <a href="/settings" role="menuitem">System Settings</a>
                @endif
                <form method="post" action="/logout" class="signout-divider">
                    @csrf
                    <button type="submit" role="menuitem">Sign Out</button>
                </form>
            </div>
        </div>
    </div>

    <a class="brand-card" href="/">
        <img class="header-logo" src="/images/ml-doctors-logo.jpg" alt="{{ $company->name ?? 'ML Doctors' }}">
    </a>

    @if(auth()->user()->role !== 'client')
        <a class="header-datetime" href="{{ auth()->user()->canAccess('calendar') ? '/calendar' : '/' }}" aria-label="Open calendar" title="Open calendar">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3.5" y="5" width="17" height="16" rx="2"/>
                <path d="M7.5 3v4M16.5 3v4M4 9.5h16M7.5 13h2M12 13h2M7.5 16.5h2"/>
            </svg>
            <span>
                <time id="headerToday">{{ now()->timezone('Europe/London')->format('D j M') }}</time>
                <strong id="headerClock">{{ now()->timezone('Europe/London')->format('H:i') }}</strong>
            </span>
        </a>

        <button type="button" class="notif-trigger" id="notifTrigger" aria-label="Notifications" aria-expanded="false" title="Notifications">
            <svg viewBox="0 0 32 32" aria-hidden="true">
                <path d="M8 22h16l-1.8-2.5v-6.1a6.2 6.2 0 0 0-12.4 0v6.1z" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round"/>
                <path d="M13 25a3 3 0 0 0 6 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
            @if(($headerTaskCount ?? 0) > 0)
                <span class="notif-count">{{ $headerTaskCount }}</span>
            @endif
        </button>

        @if(auth()->user()->role === 'admin')
            <a class="portal-messages-trigger" href="/settings/access#portal-logins" title="Portal approvals" data-tooltip="Portal approvals" aria-label="Portal approvals: {{ $portalApprovalCount }} waiting">
                <svg viewBox="0 0 32 32" aria-hidden="true">
                    <rect x="4" y="7" width="24" height="18" rx="3" fill="none" stroke="currentColor" stroke-width="2.3"/>
                    <path d="m6 10 10 8 10-8" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                @if($portalApprovalCount > 0)
                    <span class="portal-message-count">{{ $portalApprovalCount }}</span>
                @endif
            </a>
        @endif

    @endif

    <button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Open menu" aria-expanded="false">
        <span aria-hidden="true">☰</span>
    </button>

    <div class="user">
        <span class="user-dot"></span>
        {{ auth()->user()->role === 'admin' ? 'Super Admin' : 'Operations Team' }} · {{ auth()->user()->name }}
    </div>
</header>

<div class="notification-panel" id="notifPanel" role="dialog" aria-label="Today's tasks" hidden>
    <div class="headrow">
        <h2>Today’s Tasks</h2>
        <button type="button" class="btn" id="closeNotifPanel">Close</button>
    </div>
    <p class="notif-date">{{ now()->timezone('Europe/London')->format('l, j F Y') }} · Live queue</p>
    @forelse($headerTasks ?? [] as $task)
        <a class="task-item" href="{{ $task['url'] }}">
            <span class="task-dot" style="background: {{ $task['kind'] === 'appt' ? '#4d9cb4' : ($task['kind'] === 'report' ? '#CE524E' : '#388452') }}"></span>
            <span>
                <strong>{{ $task['title'] }}</strong>
                <small>{{ $task['detail'] }}</small>
            </span>
        </a>
    @empty
        <p style="font-size: 12px; color: #687787; margin: 10px 0;">All task queues are clear.</p>
    @endforelse
</div>

<button type="button" class="mobile-menu-shade" id="mobileMenuShade" aria-label="Close menu"></button>

<div class="app" id="app">
    <aside aria-label="Primary navigation">
        {{-- Subtle 3D for the menu icons: a soft light from the top left and a small shadow underneath. --}}
        <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
            <filter id="menuIcon3d" x="-25%" y="-25%" width="150%" height="160%" color-interpolation-filters="sRGB">
                <feGaussianBlur in="SourceAlpha" stdDeviation="1.1" result="blur"/>
                <feSpecularLighting in="blur" surfaceScale="2.2" specularConstant=".55" specularExponent="16" lighting-color="#ffffff" result="spec">
                    <feDistantLight azimuth="225" elevation="48"/>
                </feSpecularLighting>
                <feComposite in="spec" in2="SourceAlpha" operator="in" result="shine"/>
                <feComposite in="SourceGraphic" in2="shine" operator="arithmetic" k2="1" k3=".5" result="lit"/>
                <feDropShadow in="lit" dx="0" dy="1.3" stdDeviation=".9" flood-color="#05014a" flood-opacity=".24"/>
            </filter>
        </svg>
        <style>.motif svg, .feature-motif svg { filter: url(#menuIcon3d); overflow: visible; }</style>
        <div class="sidebrand">CASE MANAGEMENT</div>

            {{-- These menu items open a tab of the open case, or else of the current case (as Current Case does); lists stay under Directories. --}}
            @php($caseTabId = request()->is('records/cases/*') && isset($record) && $record->exists && $record->module === 'cases' && ! $record->archived_at ? $record->id : ($latestCaseId ?? null))
            @php($caseTab = $caseTabId ? '/records/cases/'.$caseTabId.'/edit?tab=' : null)
        @if(auth()->user()->role !== 'client')
            <a class="nav {{ request()->is('/') ? 'sel' : '' }}" href="/">
                <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="3" y="3" width="11" height="11" rx="3" fill="#6389c8"/><rect x="18" y="3" width="11" height="11" rx="3" fill="#CE524E"/><rect x="3" y="18" width="11" height="11" rx="3" fill="#65a483"/><rect x="18" y="18" width="11" height="11" rx="3" fill="#e6bf59"/></svg></span>
                DASHBOARD
            </a>

            @if(auth()->user()->canAccess('cases'))
                <a class="nav {{ request()->is('records/cases/*/edit') ? 'sel' : '' }}" data-menu="overview" href="{{ $caseTab ? $caseTab.'timeline' : '/records/cases' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M3.5 16s4.1-8.2 12.5-8.2 12.5 8.2 12.5 8.2-4.1 8.2-12.5 8.2S3.5 16 3.5 16Z" fill="#e8f1f5" stroke="#253246" stroke-width="2"/><circle cx="16" cy="16" r="5" fill="#CE524E" stroke="#253246" stroke-width="1.5"/><circle cx="16" cy="16" r="2" fill="#fff"/><circle cx="26" cy="6" r="3" fill="#e6bf59"/></svg></span>
                    OVERVIEW
                </a>

                <a class="nav {{ request()->is('records/cases/create') ? 'sel' : '' }}" href="/records/cases/create">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M8 4h11l6 6v18H8z" fill="#e8f1f5" stroke="#253246" stroke-width="2" stroke-linejoin="round"/><path d="M19 4v7h6" fill="#ffd15a" stroke="#253246" stroke-width="1.7" stroke-linejoin="round"/><path d="M16 15v9M11.5 19.5h9" stroke="#CE524E" stroke-width="2.4" stroke-linecap="round"/></svg></span>
                    NEW INSTRUCTIONS
                </a>

                @php($casesOpen = request()->is('records/cases') || (request()->is('records/cases/*') && !request()->is('records/cases/create') && !request()->is('records/cases/*/edit')))
                <button type="button" class="feature-nav {{ $casesOpen ? 'sel' : '' }}" data-submenu-toggle="casesSubnav" aria-expanded="{{ $casesOpen ? 'true' : 'false' }}">
                    <span class="feature-label">
                        <span class="feature-motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="6" y="5" width="20" height="24" rx="3" fill="#69a7ba" stroke="#111" stroke-width="2.2"/><rect x="11" y="3" width="10" height="5" rx="2" fill="#ffc72c" stroke="#111" stroke-width="2"/><path d="M11 14h10M11 18h10M11 22h6" stroke="#111" stroke-width="2" stroke-linecap="round"/><circle cx="23" cy="23" r="6" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M23 20v6M20 23h6" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg></span>
                        <span>MEDICAL CASES</span>
                    </span>
                    <span class="feature-chevron" aria-hidden="true"><svg viewBox="0 0 12 8"><path d="M1.5 1.75 6 6.25l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                </button>
                <div class="subnav" id="casesSubnav" {{ $casesOpen ? '' : 'hidden' }}>
                    <a href="{{ !empty($latestCaseId) ? '/records/cases/'.$latestCaseId : '/records/cases' }}" class="{{ request()->is('records/cases/*') && !request()->is('records/cases/create') && !request()->is('records/cases/*/edit') ? 'active' : '' }}">Current Case</a>
                    <a href="/records/cases" class="{{ request()->is('records/cases') ? 'active' : '' }}">List of Medical Cases</a>
                </div>
            @endif

            @if(auth()->user()->canAccess('appointments'))
                <a class="nav {{ request()->is('records/appointments*') ? 'sel' : '' }}" data-menu="appointments" href="{{ $caseTab ? $caseTab.'expert' : '/records/appointments' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="6" width="24" height="23" rx="4" fill="#72bed0" stroke="#111" stroke-width="2.2"/><path d="M4 12h24" stroke="#111" stroke-width="2"/><path d="M10 3v6M22 3v6" stroke="#111" stroke-width="2.5" stroke-linecap="round"/><rect x="9" y="16" width="5" height="5" rx="1" fill="#ffc72c" stroke="#111" stroke-width="1.5"/><rect x="18" y="16" width="5" height="5" rx="1" fill="#ef5269" stroke="#111" stroke-width="1.5"/></svg></span>
                    APPOINTMENTS
                </a>
            @endif

            @if(auth()->user()->canAccess('reports'))
                <a class="nav {{ request()->is('records/reports*') ? 'sel' : '' }}" data-menu="reports" href="{{ $caseTab ? $caseTab.'reports' : '/records/reports' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M7 3h13l6 6v20H7z" fill="#e8f5f8" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M20 3v7h6" fill="#ffc72c" stroke="#111" stroke-width="2" stroke-linejoin="round"/><path d="M11 15h11M11 19h11M11 23h7" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M10 12h5" stroke="#ef5269" stroke-width="2.5" stroke-linecap="round"/></svg></span>
                    REPORTS
                </a>
            @endif

            @if(auth()->user()->canAccess('invoices'))
                <a class="nav" data-menu="financials" href="{{ $caseTab ? $caseTab.'financials' : '/financials' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M5 5h22v22H5z" rx="3" fill="#ffc72c" stroke="#111" stroke-width="2.2"/><path d="M5 11h22" stroke="#111" stroke-width="2"/><circle cx="11" cy="18" r="3" fill="#ef5269" stroke="#111" stroke-width="1.7"/><path d="M17 17h6M17 21h6" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M8 27l2 3 2-3M20 27l2 3 2-3" fill="#72bed0" stroke="#111" stroke-width="1.5" stroke-linejoin="round"/></svg></span>
                    FINANCIALS
                </a>
            @endif

            @if(auth()->user()->canAccess('contacts') || auth()->user()->canAccess('diagnostics') || auth()->user()->canAccess('rehab'))
            <div class="group">DIRECTORIES</div>
            @endif

            @if(auth()->user()->canContact('Expert'))
                <a class="nav" data-menu="experts" href="{{ $caseTab ? $caseTab.'expert' : '/records/contacts?type=Expert' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="10" r="5" fill="#ffc72c" stroke="#111" stroke-width="2"/><path d="M6 28c.5-6 4-9 10-9s9.5 3 10 9" fill="#72bed0" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><circle cx="23" cy="22" r="6" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M23 19v6M20 22h6" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg></span>
                    MEDICAL EXPERTS
                </a>
            @endif

            @if(auth()->user()->canContact('Solicitor'))
                <a class="nav" data-menu="clients" href="{{ $caseTab ? $caseTab.'client' : '/records/contacts?type=Solicitor' }}">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="12" cy="11" r="5" fill="#ffc72c" stroke="#111" stroke-width="2"/><circle cx="22" cy="12" r="4" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M3 28c.5-6 3.5-9 9-9s8.5 3 9 9" fill="#72bed0" stroke="#111" stroke-width="2"/><path d="M19 21c5-2 9 1 10 6v1H20" fill="#8fcf8d" stroke="#111" stroke-width="2" stroke-linejoin="round"/></svg></span>
                    CLIENTS
                </a>
            @endif

            @if(auth()->user()->canAccess('diagnostics'))
                <a class="nav {{ request()->is('records/diagnostics*') ? 'sel' : '' }}" data-menu="diagnostics" href="/records/diagnostics">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="13" cy="13" r="8" fill="#72bed0" stroke="#111" stroke-width="2.2"/><path d="m19 19 8 8" stroke="#111" stroke-width="3" stroke-linecap="round"/><path d="M13 9v8M9 13h8" stroke="#ef5269" stroke-width="2.5" stroke-linecap="round"/></svg></span>
                    DIAGNOSTICS
                </a>
            @endif

            @if(auth()->user()->canAccess('rehab'))
                <a class="nav {{ request()->is('records/rehab*') ? 'sel' : '' }}" data-menu="rehab" href="/records/rehab">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 28S4 21 4 12c0-6 8-8 12-2 4-6 12-4 12 2 0 9-12 16-12 16Z" fill="#ef5269" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M7 17h5l2-4 4 8 2-4h5" fill="none" stroke="#ffc72c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    REHABILITATION
                </a>
            @endif

            @if(auth()->user()->canAccess('company_financials'))
                <a class="feature-nav company-finance-nav {{ request()->is('financials') || request()->is('records/invoices') ? 'sel' : '' }}" href="/financials">
                    <span class="feature-label">
                        <span class="feature-motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="5" width="24" height="22" rx="4" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M9 22v-6h4v6M16 22V11h4v11M23 22v-9h3v9" fill="#75aec0" stroke="#253246" stroke-width="1.3"/><circle cx="24" cy="8" r="3" fill="#CE524E"/></svg></span>
                        <span>COMPANY FINANCIALS</span>
                    </span>
                </a>
            @endif

            @if(auth()->user()->canContact('Rehab Company'))
                @php($dirOpen = request()->is('records/contacts*'))
                <button type="button" class="feature-nav {{ $dirOpen ? 'sel' : '' }}" data-submenu-toggle="dirSubnav" aria-expanded="{{ $dirOpen ? 'true' : 'false' }}">
                    <span class="feature-label">
                        <span class="feature-motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="3" y="6" width="12" height="21" rx="3" fill="#6da8bf" stroke="#253246" stroke-width="1.8"/><rect x="17" y="6" width="12" height="21" rx="3" fill="#ffd15a" stroke="#253246" stroke-width="1.8"/><path d="M7 12h5M7 16h5M21 12h5M21 16h5" stroke="#253246" stroke-width="1.6" stroke-linecap="round"/></svg></span>
                        <span>MASTER DIRECTORIES</span>
                    </span>
                    <span class="feature-chevron" aria-hidden="true"><svg viewBox="0 0 12 8"><path d="M1.5 1.75 6 6.25l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                </button>
                <div class="subnav" id="dirSubnav" {{ $dirOpen ? '' : 'hidden' }}>
                    @if(auth()->user()->canContact('Expert'))<a href="/records/contacts?type=Expert" class="{{ request()->fullUrlIs('*type=Expert*') ? 'active' : '' }}">List of Experts</a>@endif
                    @if(auth()->user()->canContact('Solicitor'))<a href="/records/contacts?type=Solicitor" class="{{ request()->fullUrlIs('*type=Solicitor*') ? 'active' : '' }}">List of IPs</a>@endif
                    <a href="/records/contacts?type=Diagnostic+Company" class="{{ request('type') === 'Diagnostic Company' ? 'active' : '' }}">Diagnostic Companies</a>
                    <a href="/records/contacts?type=Rehab+Company" class="{{ request('type') === 'Rehab Company' ? 'active' : '' }}">Rehab Companies</a>
                    <a href="/records/contacts" class="{{ request()->is('records/contacts') && !request('type') ? 'active' : '' }}">All Contacts</a>
                </div>
            @endif

            @if(auth()->user()->canAccess('mi_reports'))
            @php($miOpen = request()->is('mi-reports*'))
            @php($miTab = request('tab', 'appointment'))
            <button type="button" class="feature-nav {{ $miOpen ? 'sel' : '' }}" data-submenu-toggle="miSubnav" aria-expanded="{{ $miOpen ? 'true' : 'false' }}">
                <span class="feature-label">
                    <span class="feature-motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="5" width="24" height="23" rx="4" fill="#e8f1f5" stroke="#253246" stroke-width="1.8"/><path d="M9 22v-6h4v6M16 22V11h4v11M23 22v-9h3v9" fill="#6da8bf" stroke="#253246" stroke-width="1.3"/><circle cx="24" cy="8" r="3" fill="#CE524E"/></svg></span>
                    <span>MI REPORTS</span>
                </span>
                <span class="feature-chevron" aria-hidden="true"><svg viewBox="0 0 12 8"><path d="M1.5 1.75 6 6.25l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
            </button>
            <div class="subnav" id="miSubnav" {{ $miOpen ? '' : 'hidden' }}>
                @foreach(['date' => 'Cases by Date Range', 'ip' => 'Cases by IP', 'appointment' => 'Awaiting Appointment', 'report' => 'Awaiting Expert Report', 'payment' => 'Awaiting Payment', 'type' => 'Cases by Type', 'paid' => 'Paid Cases'] as $miKey => $miLabel)
                    <a href="/mi-reports?tab={{ $miKey }}" class="{{ $miOpen && $miTab === $miKey ? 'active' : '' }}">{{ $miLabel }}</a>
                @endforeach
            </div>
            @endif

            @if(auth()->user()->canAccess('calendar'))
            <a class="nav {{ request()->is('calendar*') ? 'sel' : '' }}" href="/calendar">
                <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="6" width="24" height="22" rx="4" fill="#f4f7fb" stroke="#253246" stroke-width="1.8"/><path d="M4 12h24M10 3v6M22 3v6" stroke="#253246" stroke-width="2" stroke-linecap="round"/><rect x="9" y="16" width="5" height="4" rx="1" fill="#ffd15a"/><rect x="18" y="16" width="5" height="4" rx="1" fill="#CE524E"/></svg></span>
                CALENDAR
            </a>
            @endif

            @if(auth()->user()->role === 'admin')
                @php($settingsOpen = request()->is('settings*') || request()->is('profile*'))
                <button type="button" class="feature-nav {{ $settingsOpen ? 'sel' : '' }}" data-submenu-toggle="settingsSubnav" aria-expanded="{{ $settingsOpen ? 'true' : 'false' }}">
                    <span class="feature-label">
                        <span class="feature-motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M13 3h6l1 4 3 1 3-2 4 5-3 3v4l3 3-4 5-4-2-3 1-1 4h-6l-1-4-3-1-3 2-4-5 3-3v-4l-3-3 4-5 4 2 3-1z" fill="#f1f3f7" stroke="#253246" stroke-width="1.7" stroke-linejoin="round"/><circle cx="16" cy="16" r="5" fill="#6da8bf" stroke="#253246" stroke-width="1.5"/></svg></span>
                        <span>SYSTEM SETTINGS</span>
                    </span>
                    <span class="feature-chevron" aria-hidden="true"><svg viewBox="0 0 12 8"><path d="M1.5 1.75 6 6.25l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                </button>
                <div class="subnav" id="settingsSubnav" {{ $settingsOpen ? '' : 'hidden' }}>
                    <a href="/settings" class="{{ request()->is('settings') ? 'active' : '' }}">Company Settings</a>
                    <a href="/profile" class="{{ request()->is('profile*') ? 'active' : '' }}">My Profile &amp; Password</a>
                    <a href="/settings/access" class="{{ request()->is('settings/access*') ? 'active' : '' }}">Access &amp; Users</a>
                </div>
            @endif

        @else
            <a class="nav {{ request()->is('portal') || request()->is('portal/*') && ! request()->is('portal/team') ? 'sel' : '' }}" href="/portal">
                <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="4" y="7" width="24" height="18" rx="3" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M9 12h14M9 16h14M9 20h9" fill="none" stroke="#CE524E" stroke-width="2" stroke-linecap="round"/></svg></span>
                MY CASE PORTAL
            </a>
            @if(auth()->user()->portalType() === 'ip_partner')
                <a class="nav {{ request()->is('portal/team') ? 'sel' : '' }}" href="/portal/team">
                    <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="12" cy="11" r="5" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M4 26c1-5 4-8 8-8s7 3 8 8" fill="none" stroke="#253246" stroke-width="1.8"/><path d="m20 15 3 3 5-6" fill="none" stroke="#CE524E" stroke-width="2" stroke-linecap="round"/></svg></span>
                    FILE HANDLERS
                </a>
            @endif
        @endif

        @if(auth()->user()->role !== 'client')
        <div class="group">HELP &amp; SUPPORT</div>
        <a class="nav {{ request()->is('user-guide') ? 'sel' : '' }}" href="/user-guide">
            <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M5 5.5c3.5-1 7.2-.5 11 2v19c-3.8-2.5-7.5-3-11-2zM27 5.5c-3.5-1-7.2-.5-11 2v19c3.8-2.5 7.5-3 11-2z" fill="#e8f1f5" stroke="#253246" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 11h4M8.5 15h4M19.5 11h4M19.5 15h4" stroke="#65a483" stroke-width="1.6" stroke-linecap="round"/></svg></span>
            USER GUIDE
        </a>
        @endif

        @if(auth()->user()->role !== 'admin')
        <a class="nav {{ request()->is('profile*') ? 'sel' : '' }}" href="/profile">
            <span class="motif"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="11" r="5" fill="#ffd15a" stroke="#253246" stroke-width="1.8"/><path d="M6 27c1-5.5 4.5-8.5 10-8.5s9 3 10 8.5" fill="#72bed0" stroke="#253246" stroke-width="1.8"/></svg></span>
            MY PROFILE
        </a>
        @endif
    </aside>

    <main class="main">
        {{-- Flash messages show as toasts (public/toast.js). Set with ->with('success'|'error'|'warning'|'info', '…'). --}}
        <div class="toast-region" data-toast-region aria-live="polite" aria-relevant="additions">
            @foreach(['success', 'error', 'warning', 'info'] as $toastType)
                @if(session()->has($toastType) && filled(session($toastType)))
                    <template data-toast="{{ $toastType }}">{{ session($toastType) }}</template>
                @endif
            @endforeach
        </div>
        @if($errors->any())
            <div class="errors" role="alert">
                <strong>Please check the form</strong>
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($readOnly ?? false)
            <div class="read-only-banner" role="status"><strong>View only</strong> You can open and read this record, but not change it. Ask an administrator for Edit access.</div>
        @endif
        <div @if($readOnly ?? false) data-read-only @endif>
        @yield('content')
        </div>
    </main>
</div>
@if($readOnly ?? false)
<script>
    // View-only: lock every form field and hide save buttons, except forms marked data-keep-enabled (timer, archive/delete when allowed).
    (() => {
        const root = document.querySelector('[data-read-only]');
        const kept = (el) => el.closest('[data-keep-enabled]') || el.form?.hasAttribute('data-keep-enabled');
        root?.querySelectorAll('form[method="post"] :is(input, select, textarea, button), :is(input, select, textarea, button)[form]').forEach((el) => {
            if (kept(el) || el.type === 'hidden') return;
            if (el.matches('button[type="submit"], button:not([type])')) { el.hidden = true; return; }
            el.disabled = true;
        });
    })();
</script>
@endif

<script>
(() => {
    const sessionToggle = document.getElementById('sessionMenuToggle');
    const sessionMenu = document.getElementById('sessionMenu');
    if (sessionToggle && sessionMenu) {
        sessionToggle.addEventListener('click', () => {
            const open = sessionMenu.hidden;
            sessionMenu.hidden = !open;
            sessionToggle.setAttribute('aria-expanded', String(open));
        });
        document.addEventListener('click', (e) => {
            if (!sessionToggle.contains(e.target) && !sessionMenu.contains(e.target)) {
                sessionMenu.hidden = true;
                sessionToggle.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !sessionMenu.hidden) {
                sessionMenu.hidden = true;
                sessionToggle.setAttribute('aria-expanded', 'false');
                sessionToggle.focus();
            }
        });
    }

    const notifTrigger = document.getElementById('notifTrigger');
    const notifPanel = document.getElementById('notifPanel');
    const closeNotifPanel = document.getElementById('closeNotifPanel');
    if (notifTrigger && notifPanel) {
        notifTrigger.addEventListener('click', () => {
            const open = notifPanel.hidden;
            notifPanel.hidden = !open;
            notifTrigger.setAttribute('aria-expanded', String(open));
        });
        closeNotifPanel?.addEventListener('click', () => {
            notifPanel.hidden = true;
            notifTrigger.setAttribute('aria-expanded', 'false');
        });
        document.addEventListener('click', (e) => {
            if (!notifTrigger.contains(e.target) && !notifPanel.contains(e.target)) {
                notifPanel.hidden = true;
                notifTrigger.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !notifPanel.hidden) {
                notifPanel.hidden = true;
                notifTrigger.setAttribute('aria-expanded', 'false');
                notifTrigger.focus();
            }
        });
    }

    document.querySelectorAll('[data-submenu-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.submenuToggle);
            if (!target) return;
            const expanded = btn.getAttribute('aria-expanded') === 'true';
            btn.setAttribute('aria-expanded', String(!expanded));
            target.hidden = expanded;
        });
    });

    const mobileToggle = document.getElementById('mobileMenuToggle');
    const mobileShade = document.getElementById('mobileMenuShade');
    const setMenu = (open) => {
        document.body.classList.toggle('mobile-menu-open', open);
        mobileToggle?.setAttribute('aria-expanded', String(open));
        mobileToggle?.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        if (mobileToggle) mobileToggle.firstElementChild.textContent = open ? '✕' : '☰';
    };
    mobileToggle?.addEventListener('click', () => setMenu(!document.body.classList.contains('mobile-menu-open')));
    mobileShade?.addEventListener('click', () => setMenu(false));

    const dateEl = document.getElementById('headerToday');
    const clockEl = document.getElementById('headerClock');
    if (dateEl && clockEl) {
        const updateClock = () => {
            const now = new Date();
            dateEl.textContent = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short' }).format(now);
            clockEl.textContent = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit', hour12: false }).format(now);
        };
        updateClock();
        setInterval(updateClock, 15000);
    }
})();
</script>
@else
    @yield('content')
@endauth
<script>
// Dropdowns with an "Other" option: show the "Please specify" box only when Other is chosen
// (data-other-value names the option when it isn't called "Other").
document.querySelectorAll('select[data-other-toggle]').forEach((sel) => {
    const target = document.querySelector(sel.dataset.otherToggle);
    const sync = () => {
        if (!target) return;
        target.hidden = sel.value !== (sel.dataset.otherValue || 'Other');
        if (!target.hidden && document.activeElement === sel) target.querySelector('input')?.focus();
    };
    sel.addEventListener('change', sync);
    sync();
});
</script>
<script>
// Info buttons (ⓘ): tap to show / hide the explanation on touch screens; tapping elsewhere closes it.
document.addEventListener('click', (e) => {
    const tip = e.target.closest('.info-tip');
    document.querySelectorAll('.info-tip.is-open').forEach((t) => { if (t !== tip) t.classList.remove('is-open'); });
    if (tip) tip.classList.toggle('is-open');
});
</script>
<script>
// Case timer: running sessions count up every second (seconds since the page loaded are added to the server's figure).
(() => {
    const clocks = [...document.querySelectorAll('[data-live-timer]')].filter((el) => Number(el.dataset.running) > 0);
    if (!clocks.length) return;
    const loadedAt = performance.now();
    const fmt = (t) => [Math.floor(t / 3600), Math.floor((t % 3600) / 60), t % 60].map((n) => String(n).padStart(2, '0')).join(':');
    const tick = () => {
        const passed = Math.floor((performance.now() - loadedAt) / 1000);
        clocks.forEach((el) => { el.textContent = fmt(Number(el.dataset.seconds) + passed * Number(el.dataset.running)); });
    };
    tick();
    setInterval(tick, 1000);
})();

// Keep fields in a form row level when one label wraps onto two lines: shorter labels get top padding.
(() => {
    const fieldOf = (item) => item.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not(.dropzone-input), select, textarea');
    const alignRows = () => {
        document.querySelectorAll('.fieldgrid, .intake-grid, .directory-form-grid').forEach((grid) => {
            const rows = new Map();
            [...grid.children].forEach((item) => {
                const field = fieldOf(item);
                if (!field) return; // read-only boxes keep their own padding
                item.style.paddingTop = '';
                if (!item.offsetParent || item.classList.contains('upload-section')) return;
                const top = Math.round(item.offsetTop);
                rows.set(top, [...(rows.get(top) || []), [item, field]]);
            });
            rows.forEach((list) => {
                if (list.length < 2) return;
                const offsets = list.map(([item, field]) => field.getBoundingClientRect().top - item.getBoundingClientRect().top);
                const max = Math.max(...offsets);
                list.forEach(([item], i) => { if (max - offsets[i] > 1) item.style.paddingTop = `${max - offsets[i]}px`; });
            });
        });
    };
    const later = () => requestAnimationFrame(alignRows);
    window.addEventListener('load', later);
    document.addEventListener('click', later);
    let t; window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(alignRows, 120); });
})();

// Clearing a search box with its × reloads the list with every record (keeps the status/type filters).
document.addEventListener('search', (e) => {
    const input = e.target;
    if (!input.matches?.('.medical-case-search input[type="search"]') || input.value !== '') return;
    const form = input.form;
    const params = new URLSearchParams(new FormData(form));
    params.delete('q');
    params.delete('field');
    [...params.keys()].forEach((k) => { if (params.get(k) === '') params.delete(k); });
    const action = form.getAttribute('action') || location.pathname;
    window.location.href = action + (params.toString() ? '?' + params : '');
}, true);
</script>
<script src="/search-select.js?v={{ filemtime(public_path('search-select.js')) }}"></script>
<script src="/date-picker.js?v={{ filemtime(public_path('date-picker.js')) }}"></script>
<script src="/toast.js?v={{ filemtime(public_path('toast.js')) }}" defer></script>
{{-- In-app confirm box. Any button or link with data-confirm="message" asks first
     (optional data-confirm-title, data-confirm-ok). Used instead of the browser's own confirm(),
     which Chrome can be told to stop showing. --}}
{{-- Document viewer: the eye button on a case document opens it here (Word files arrive as PDF, converted by Gotenberg). --}}
<dialog class="crm-dialog doc-viewer" id="docViewer" aria-labelledby="docViewerTitle">
    <div class="doc-viewer-head">
        <span class="document-symbol" aria-hidden="true">▤</span>
        <div class="doc-viewer-title">
            <h2 id="docViewerTitle"></h2>
            <small data-doc-viewer-note hidden>Word document · converted to PDF for viewing</small>
        </div>
        <div class="doc-viewer-actions">
            <a class="btn" data-doc-viewer-download href="#">Download</a>
            <a class="btn" data-doc-viewer-tab href="#" target="_blank" rel="noopener">Open in new tab ↗</a>
            <button type="button" class="doc-viewer-close" data-doc-viewer-close aria-label="Close viewer">✕</button>
        </div>
    </div>
    <div class="doc-viewer-body">
        <div class="doc-viewer-loading" data-doc-viewer-loading><span class="doc-viewer-spinner" aria-hidden="true"></span><span data-doc-viewer-loading-text>Loading document…</span></div>
        <iframe data-doc-viewer-frame title="Document preview"></iframe>
    </div>
</dialog>
<script>
(() => {
    const viewer = document.getElementById('docViewer');
    if (!viewer) return;
    const frame = viewer.querySelector('[data-doc-viewer-frame]');
    const loading = viewer.querySelector('[data-doc-viewer-loading]');
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-doc-view]');
        if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        const converted = link.hasAttribute('data-doc-converted');
        viewer.querySelector('h2').textContent = link.dataset.docView;
        viewer.querySelector('[data-doc-viewer-note]').hidden = !converted;
        viewer.querySelector('[data-doc-viewer-loading-text]').textContent = converted ? 'Converting to PDF…' : 'Loading document…';
        viewer.querySelector('[data-doc-viewer-download]').href = link.dataset.docDownload;
        viewer.querySelector('[data-doc-viewer-tab]').href = link.href;
        loading.hidden = false;
        frame.src = link.href;
        viewer.showModal();
    });
    frame.addEventListener('load', () => { if (frame.src && frame.src !== 'about:blank') loading.hidden = true; });
    const close = () => viewer.close();
    viewer.querySelector('[data-doc-viewer-close]').addEventListener('click', close);
    viewer.addEventListener('click', (e) => { if (e.target === viewer) close(); });
    viewer.addEventListener('close', () => { frame.src = 'about:blank'; });
})();
</script>
<script>
// A second click on Save while the first is still being sent would save twice, so a form goes out once.
(() => {
    const buttons = (form) => [...form.elements].filter((el) => el.type === 'submit');
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || form.method !== 'post') return;
        if (form.dataset.sending) { e.preventDefault(); return; }
        form.dataset.sending = '1';
        // After this event, so the clicked button's own value is still sent.
        setTimeout(() => buttons(form).filter((b) => !b.disabled).forEach((b) => { b.disabled = true; b.dataset.locked = '1'; }));
    });
    // Back button: the browser can show the page as it was left, still locked.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('[data-sending]').forEach((form) => delete form.dataset.sending);
        document.querySelectorAll('[data-locked]').forEach((b) => { b.disabled = false; delete b.dataset.locked; });
    });
})();
</script>
@if($errors->any())
<script>
// After a refused save: mark each box the message is about, open its tab and go to the first one.
window.addEventListener('load', () => {
    const boxes = @json($errors->keys()).flatMap((key) => {
        const name = key.replace(/\.\d+$/, '');
        return [...document.querySelectorAll('main :is(input, select, textarea):not([type="hidden"])')].filter((el) => el.name === name || el.name === `${name}[]`).slice(0, 1);
    });
    boxes.forEach((box) => {
        box.setAttribute('aria-invalid', 'true');
        const clear = () => box.removeAttribute('aria-invalid');
        box.addEventListener('input', clear);
        box.addEventListener('change', clear);
    });
    const pane = boxes[0]?.closest('[data-overview-pane]');
    if (pane?.hidden) document.querySelector(`[data-overview-tab="${pane.dataset.overviewPane}"]`)?.click();
    boxes[0]?.focus();
});
</script>
@endif
<script>
// Leaving a page with changes that aren't saved yet asks first. Forms marked data-warn-unsaved.
(() => {
    const forms = [...document.querySelectorAll('form[data-warn-unsaved]')];
    if (!forms.length || document.querySelector('[data-read-only]')) return;
    const values = (form) => JSON.stringify([...new FormData(form)].filter(([k]) => !k.startsWith('_'))
        .map(([k, v]) => [k, v instanceof File ? v.name + v.size : v]));
    const before = new Map();
    // What the page itself fills in while opening isn't a change: compare with the first click or key press.
    const remember = () => { forms.forEach((form) => before.has(form) || before.set(form, values(form))); };
    ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, remember, { capture: true, once: true }));
    const refused = @json(session()->hasOldInput()); // came back from a refused save: nothing typed is saved yet
    window.addEventListener('beforeunload', (e) => {
        if (forms.some((form) => !form.dataset.sending && (refused || (before.has(form) && before.get(form) !== values(form))))) e.preventDefault();
    });
})();
</script>
<dialog class="crm-dialog confirm-dialog" id="confirmDialog" aria-labelledby="confirmDialogTitle" aria-describedby="confirmDialogText">
    <div class="confirm-dialog-body">
        <span class="confirm-dialog-icon" aria-hidden="true">
            <svg data-icon="delete" viewBox="0 0 24 24"><path d="M6.5 7.5h11l-.9 12a1.5 1.5 0 0 1-1.5 1.4H8.9a1.5 1.5 0 0 1-1.5-1.4z" fill="#fde7e5" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="M4.5 7.5h15M9.5 7.5V5.2c0-.7.5-1.2 1.2-1.2h2.6c.7 0 1.2.5 1.2 1.2v2.3" fill="none" stroke="#253246" stroke-width="1.5" stroke-linecap="round"/><path d="M10.3 11v6M13.7 11v6" stroke="#CE524E" stroke-width="1.7" stroke-linecap="round"/></svg>
            <svg data-icon="archive" viewBox="0 0 24 24" hidden><rect x="3.5" y="4" width="17" height="4.5" rx="1.2" fill="#ffd15a" stroke="#253246" stroke-width="1.5"/><path d="M5 8.5h14v10a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 18.5z" fill="#e9f2f5" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="M10 12h4" stroke="#CE524E" stroke-width="1.8" stroke-linecap="round"/></svg>
            <svg data-icon="send" viewBox="0 0 24 24" hidden><path d="M3.5 11.5 20 4l-5.5 16-3.2-6.3z" fill="#e8f5ee" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="m11.3 13.7 4.2-4.2" stroke="#65a483" stroke-width="1.8" stroke-linecap="round"/></svg>
        </span>
        <div>
            <h2 id="confirmDialogTitle">Are you sure?</h2>
            <p id="confirmDialogText"></p>
        </div>
    </div>
    <div class="confirm-dialog-actions">
        <button type="button" class="btn" data-confirm-cancel>Cancel</button>
        <button type="button" class="btn primary danger" data-confirm-accept>Delete</button>
    </div>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('confirmDialog');
    if (!dialog) return;
    const accept = dialog.querySelector('[data-confirm-accept]');
    let pending = null;
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-confirm]');
        if (!trigger || trigger.dataset.confirmed === '1') return;
        e.preventDefault();
        e.stopPropagation();
        pending = trigger;
        const icon = trigger.dataset.confirmIcon || 'delete';
        dialog.querySelectorAll('[data-icon]').forEach((svg) => svg.toggleAttribute('hidden', svg.dataset.icon !== icon));
        dialog.dataset.tone = icon;
        accept.classList.toggle('danger', icon === 'delete');
        dialog.querySelector('h2').textContent = trigger.dataset.confirmTitle || 'Are you sure?';
        dialog.querySelector('p').textContent = trigger.dataset.confirm;
        accept.textContent = trigger.dataset.confirmOk || 'Confirm';
        dialog.showModal();
        dialog.querySelector('[data-confirm-cancel]').focus();
    }, true);
    dialog.querySelector('[data-confirm-cancel]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (dialog.returnValue !== 'ok') pending = null; dialog.returnValue = ''; });
    accept.addEventListener('click', () => {
        const trigger = pending;
        dialog.returnValue = 'ok';
        dialog.close();
        pending = null;
        if (!trigger) return;
        accept.disabled = true;
        trigger.dataset.confirmed = '1';
        trigger.click();
        delete trigger.dataset.confirmed;
        accept.disabled = false;
    });
})();
</script>
</body>
</html>
