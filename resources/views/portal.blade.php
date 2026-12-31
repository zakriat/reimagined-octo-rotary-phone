@extends('layout')

@section('content')
@php($q = $preview ? '?preview='.$preview : '')
<div class="crumb">Client Portal{{ $case ? ' / '.($case->reference ?? '#'.$case->id) : '' }}</div>

<div class="route-page">
    @if($preview)
        <div class="read-only-banner portal-preview-banner" role="status">
            <strong>{{ $preview === 'client' ? 'Preview: what the injured client sees' : 'Preview: what the instructing party sees' }}</strong>
            <span>Read-only. Real portal logins only see their own cases.</span>
            <span class="portal-preview-switch">
                <a class="btn {{ $preview === 'client' ? 'primary' : '' }}" href="/portal{{ $case ? '/'.$case->id : '' }}?preview=client">Client view</a>
                <a class="btn {{ $preview === 'ip' ? 'primary' : '' }}" href="/portal{{ $case ? '/'.$case->id : '' }}?preview=ip">IP view</a>
                @if($case)<a class="btn" href="/records/cases/{{ $case->id }}/edit">Back to case</a>@endif
            </span>
        </div>
    @endif

    <div class="portal-messages-hero">
        <div>
            <div class="section-kicker">CLIENT PORTAL</div>
            <h2>VIEW YOUR CASE</h2>
            <p style="margin:6px 0 0;color:#687787;font-size:14px;">
                {{ $view === 'client' ? 'Follow the progress of your medical case.' : 'Follow the progress of the medical cases your firm has instructed.' }}
            </p>
        </div>
        <div class="portal-messages-hero-actions">
            <button type="button" class="portal-inbox-utility" id="portalLargerTextBtn" aria-pressed="false">A+&nbsp; LARGER TEXT</button>
        </div>
    </div>

    <div id="portalReadable">
    @if($case)
        <section class="card timeline portal-timeline">
            <div class="headrow">
                <div>
                    <div class="section-kicker" style="margin-bottom:2px;">CASE TIMELINE</div>
                    <h2>{{ $case->reference ?? '#'.$case->id }} · {{ $case->data['client_name'] ?? $case->title }}</h2>
                </div>
                <span class="status-pill" data-status="{{ $case->status }}">{{ $case->status ?? 'New' }}</span>
            </div>
            @forelse($timeline as $step)
                <div class="row workflow-step">
                    <span class="dot step-{{ $step['color'] }}" aria-hidden="true"></span>
                    <p>
                        {{ $step['title'] }}
                        <small class="step-description">{{ $step['description'] }}</small>
                        <small>{{ $step['when'] }}</small>
                    </p>
                </div>
            @empty
                <p class="portal-access-empty">No progress has been recorded for this case yet.</p>
            @endforelse
        </section>
    @endif

    <section class="portal-inbox-card">
        <div class="portal-inbox-intro">
            <div>
                <h3>{{ $view === 'client' ? 'Your case' : (auth()->user()->portalType() === 'ip_handler' && auth()->user()->portal_scope !== 'firm' ? 'Cases you handle' : 'Your firm’s cases') }}</h3>
                <p>Select a case to see its timeline.</p>
            </div>
        </div>

        @if($caseCount > 5)
            <form method="get" action="/portal{{ $case ? '/'.$case->id : '' }}" class="portal-message-search" role="search">
                @if($preview)<input type="hidden" name="preview" value="{{ $preview }}">@endif
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
                <input id="portalCaseSearch" name="q" type="search" value="{{ request('q') }}" maxlength="100" autocomplete="off" placeholder="Search case reference, client or instructing party" aria-label="Search cases">
                <button class="btn" type="submit">Search</button>
            </form>
        @endif

        <div class="portal-case-table-wrap">
            <table class="portal-case-table">
                <thead>
                    <tr>
                        <th>CASE REFERENCE</th>
                        <th>CLIENT</th>
                        <th>INSTRUCTING PARTY</th>
                        <th>STATUS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cases as $c)
                        <tr data-portal-case-row @class(['is-open' => $case?->id === $c->id])>
                            <td><strong>{{ $c->reference ?? '#'.$c->id }}</strong></td>
                            <td>{{ $c->data['client_name'] ?? $c->title }}</td>
                            <td>{{ $c->data['instructing_party'] ?? '—' }}</td>
                            <td><span class="status-pill" data-status="{{ $c->status }}">{{ $c->status ?? 'New' }}</span></td>
                            <td><a class="btn" href="/portal/{{ $c->id }}{{ $q }}">View timeline</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align:center; padding:22px; color:#687787;">{{ $caseCount ? 'No cases match your search.' : 'No cases are linked to this login yet.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($cases->total())
            <div class="portal-inbox-foot">
                <span>Showing {{ $cases->firstItem() ?? 0 }}–{{ $cases->lastItem() ?? 0 }} of {{ $cases->total() }} cases</span>
                {{ $cases->links('partials.pagination') }}
            </div>
        @endif
    </section>
    </div>
</div>

<script>
(() => {
    const largerBtn = document.getElementById('portalLargerTextBtn');
    const area = document.getElementById('portalReadable');
    if (largerBtn && area) {
        largerBtn.addEventListener('click', () => {
            const enabled = area.classList.toggle('larger-text');
            largerBtn.setAttribute('aria-pressed', String(enabled));
            largerBtn.innerHTML = enabled ? 'A−&nbsp; STANDARD TEXT' : 'A+&nbsp; LARGER TEXT';
        });
    }
    // Clearing the box with its × brings every case back.
    const search = document.getElementById('portalCaseSearch');
    search?.addEventListener('search', () => { if (search.value === '') search.form.submit(); });
})();
</script>
@endsection
