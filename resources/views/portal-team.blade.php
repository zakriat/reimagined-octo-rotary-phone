@extends('layout')

@section('content')
<div class="crumb">Client Portal / File Handlers</div>

<div class="route-page">
    <div class="portal-messages-hero">
        <div>
            <div class="section-kicker">{{ $firm?->title }}</div>
            <h2>FILE HANDLERS</h2>
            <p style="margin:6px 0 0;color:#687787;font-size:14px;">Approve who at your firm can use the portal, and whether they see only the cases they handle or all of the firm’s cases.</p>
        </div>
    </div>

    <section class="route-card">
        <h2>Waiting for approval</h2>
        <div class="portal-access-list">
            @forelse($waiting as $handler)
                <div class="portal-access-row">
                    <span><strong>{{ $handler->name }}</strong><small>{{ $handler->email }}</small></span>
                    @foreach(['approve_own' => 'Approve: own cases', 'approve_firm' => 'Approve: all firm cases', 'refuse' => 'Refuse'] as $action => $label)
                        <form method="post" action="/portal/team/{{ $handler->id }}">
                            @csrf
                            <input type="hidden" name="action" value="{{ $action }}">
                            <button type="submit" class="btn {{ $action === 'approve_own' ? 'primary' : '' }}"
                                @if($action === 'refuse') data-confirm="{{ $handler->name }} won’t be able to sign in to the portal." data-confirm-title="Refuse {{ $handler->name }}" data-confirm-ok="Refuse" @endif>{{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            @empty
                <p class="portal-access-empty">No file handlers are waiting for approval.</p>
            @endforelse
        </div>
    </section>

    <section class="route-card">
        <h2>Approved file handlers</h2>
        <div class="portal-access-list">
            @forelse($approved as $handler)
                <div class="portal-access-row">
                    <span><strong>{{ $handler->name }}</strong><small>{{ $handler->email }}</small></span>
                    <span class="portal-access-why">{{ $handler->portal_scope === 'firm' ? 'All firm cases' : 'Own cases only' }}</span>
                    <form method="post" action="/portal/team/{{ $handler->id }}">
                        @csrf
                        <input type="hidden" name="action" value="{{ $handler->portal_scope === 'firm' ? 'approve_own' : 'approve_firm' }}">
                        <button type="submit" class="btn">{{ $handler->portal_scope === 'firm' ? 'Change to own cases' : 'Allow all firm cases' }}</button>
                    </form>
                    <form method="post" action="/portal/team/{{ $handler->id }}">
                        @csrf
                        <input type="hidden" name="action" value="switch_off">
                        <button type="submit" class="btn" data-confirm="{{ $handler->name }} will be signed out and can’t sign in until you approve them again." data-confirm-title="Switch off {{ $handler->name }}" data-confirm-ok="Switch off">Switch off</button>
                    </form>
                </div>
            @empty
                <p class="portal-access-empty">No file handlers have been approved yet.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
