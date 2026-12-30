{{-- Existing ML Doctors navigation motifs reused in the dashboard and help centre. --}}
<span class="compact-motif" aria-hidden="true"><svg viewBox="0 0 32 32" focusable="false">
@switch($icon)
    @case('dashboard')
        <rect x="3" y="3" width="11" height="11" rx="3" fill="#6389c8"/><rect x="18" y="3" width="11" height="11" rx="3" fill="#CE524E"/><rect x="3" y="18" width="11" height="11" rx="3" fill="#65a483"/><rect x="18" y="18" width="11" height="11" rx="3" fill="#e6bf59"/>
        @break
    @case('overview')
        <path d="M3.5 16s4.1-8.2 12.5-8.2 12.5 8.2 12.5 8.2-4.1 8.2-12.5 8.2S3.5 16 3.5 16Z" fill="#e8f1f5" stroke="#253246" stroke-width="2"/><circle cx="16" cy="16" r="5" fill="#CE524E" stroke="#253246" stroke-width="1.5"/><circle cx="16" cy="16" r="2" fill="#fff"/><circle cx="26" cy="6" r="3" fill="#e6bf59"/>
        @break
    @case('instructions')
        <path d="M8 4h11l6 6v18H8z" fill="#e8f1f5" stroke="#253246" stroke-width="2" stroke-linejoin="round"/><path d="M19 4v7h6" fill="#ffd15a" stroke="#253246" stroke-width="1.7" stroke-linejoin="round"/><path d="M16 15v9M11.5 19.5h9" stroke="#CE524E" stroke-width="2.4" stroke-linecap="round"/>
        @break
    @case('cases')
        <rect x="6" y="5" width="20" height="24" rx="3" fill="#69a7ba" stroke="#111" stroke-width="2.2"/><rect x="11" y="3" width="10" height="5" rx="2" fill="#ffc72c" stroke="#111" stroke-width="2"/><path d="M11 14h10M11 18h10M11 22h6" stroke="#111" stroke-width="2" stroke-linecap="round"/><circle cx="23" cy="23" r="6" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M23 20v6M20 23h6" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
        @break
    @case('appointments')
        <rect x="4" y="6" width="24" height="23" rx="4" fill="#72bed0" stroke="#111" stroke-width="2.2"/><path d="M4 12h24" stroke="#111" stroke-width="2"/><path d="M10 3v6M22 3v6" stroke="#111" stroke-width="2.5" stroke-linecap="round"/><rect x="9" y="16" width="5" height="5" rx="1" fill="#ffc72c" stroke="#111" stroke-width="1.5"/><rect x="18" y="16" width="5" height="5" rx="1" fill="#ef5269" stroke="#111" stroke-width="1.5"/>
        @break
    @case('reports')
        <path d="M7 3h13l6 6v20H7z" fill="#e8f5f8" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M20 3v7h6" fill="#ffc72c" stroke="#111" stroke-width="2" stroke-linejoin="round"/><path d="M11 15h11M11 19h11M11 23h7" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M10 12h5" stroke="#ef5269" stroke-width="2.5" stroke-linecap="round"/>
        @break
    @case('financials')
        <path d="M5 5h22v22H5z" rx="3" fill="#ffc72c" stroke="#111" stroke-width="2.2"/><path d="M5 11h22" stroke="#111" stroke-width="2"/><circle cx="11" cy="18" r="3" fill="#ef5269" stroke="#111" stroke-width="1.7"/><path d="M17 17h6M17 21h6" stroke="#111" stroke-width="2" stroke-linecap="round"/><path d="M8 27l2 3 2-3M20 27l2 3 2-3" fill="#72bed0" stroke="#111" stroke-width="1.5" stroke-linejoin="round"/>
        @break
    @case('experts')
        <circle cx="16" cy="10" r="5" fill="#ffc72c" stroke="#111" stroke-width="2"/><path d="M6 28c.5-6 4-9 10-9s9.5 3 10 9" fill="#72bed0" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><circle cx="23" cy="22" r="6" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M23 19v6M20 22h6" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
        @break
    @case('clients')
        <circle cx="12" cy="11" r="5" fill="#ffc72c" stroke="#111" stroke-width="2"/><circle cx="22" cy="12" r="4" fill="#ef5269" stroke="#111" stroke-width="2"/><path d="M3 28c.5-6 3.5-9 9-9s8.5 3 9 9" fill="#72bed0" stroke="#111" stroke-width="2"/><path d="M19 21c5-2 9 1 10 6v1H20" fill="#8fcf8d" stroke="#111" stroke-width="2" stroke-linejoin="round"/>
        @break
    @case('diagnostics')
        <circle cx="13" cy="13" r="8" fill="#72bed0" stroke="#111" stroke-width="2.2"/><path d="m19 19 8 8" stroke="#111" stroke-width="3" stroke-linecap="round"/><path d="M13 9v8M9 13h8" stroke="#ef5269" stroke-width="2.5" stroke-linecap="round"/>
        @break
    @case('rehab')
        <path d="M16 28S4 21 4 12c0-6 8-8 12-2 4-6 12-4 12 2 0 9-12 16-12 16Z" fill="#ef5269" stroke="#111" stroke-width="2.2" stroke-linejoin="round"/><path d="M7 17h5l2-4 4 8 2-4h5" fill="none" stroke="#ffc72c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
        @break
    @case('company')
        <rect x="4" y="5" width="24" height="22" rx="4" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M9 22v-6h4v6M16 22V11h4v11M23 22v-9h3v9" fill="#75aec0" stroke="#253246" stroke-width="1.3"/><circle cx="24" cy="8" r="3" fill="#CE524E"/>
        @break
    @case('directories')
        <rect x="3" y="6" width="12" height="21" rx="3" fill="#6da8bf" stroke="#253246" stroke-width="1.8"/><rect x="17" y="6" width="12" height="21" rx="3" fill="#ffd15a" stroke="#253246" stroke-width="1.8"/><path d="M7 12h5M7 16h5M21 12h5M21 16h5" stroke="#253246" stroke-width="1.6" stroke-linecap="round"/>
        @break
    @case('mi')
        <rect x="4" y="5" width="24" height="23" rx="4" fill="#e8f1f5" stroke="#253246" stroke-width="1.8"/><path d="M9 22v-6h4v6M16 22V11h4v11M23 22v-9h3v9" fill="#6da8bf" stroke="#253246" stroke-width="1.3"/><circle cx="24" cy="8" r="3" fill="#CE524E"/>
        @break
    @case('calendar')
        <rect x="4" y="6" width="24" height="22" rx="4" fill="#f4f7fb" stroke="#253246" stroke-width="1.8"/><path d="M4 12h24M10 3v6M22 3v6" stroke="#253246" stroke-width="2" stroke-linecap="round"/><rect x="9" y="16" width="5" height="4" rx="1" fill="#ffd15a"/><rect x="18" y="16" width="5" height="4" rx="1" fill="#CE524E"/>
        @break
    @case('settings')
        <path d="M13 3h6l1 4 3 1 3-2 4 5-3 3v4l3 3-4 5-4-2-3 1-1 4h-6l-1-4-3-1-3 2-4-5 3-3v-4l-3-3 4-5 4 2 3-1z" fill="#f1f3f7" stroke="#253246" stroke-width="1.7" stroke-linejoin="round"/><circle cx="16" cy="16" r="5" fill="#6da8bf" stroke="#253246" stroke-width="1.5"/>
        @break
    @case('portal')
        <rect x="4" y="7" width="24" height="18" rx="3" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M9 12h14M9 16h14M9 20h9" fill="none" stroke="#CE524E" stroke-width="2" stroke-linecap="round"/>
        @break
    @case('handlers')
        <circle cx="12" cy="11" r="5" fill="#eef4f8" stroke="#253246" stroke-width="1.8"/><path d="M4 26c1-5 4-8 8-8s7 3 8 8" fill="none" stroke="#253246" stroke-width="1.8"/><path d="m20 15 3 3 5-6" fill="none" stroke="#CE524E" stroke-width="2" stroke-linecap="round"/>
        @break
    @case('guide')
        <path d="M5 5.5c3.5-1 7.2-.5 11 2v19c-3.8-2.5-7.5-3-11-2zM27 5.5c-3.5-1-7.2-.5-11 2v19c3.8-2.5 7.5-3 11-2z" fill="#e8f1f5" stroke="#253246" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 11h4M8.5 15h4M19.5 11h4M19.5 15h4" stroke="#65a483" stroke-width="1.6" stroke-linecap="round"/>
        @break
    @case('profile')
        <circle cx="16" cy="11" r="5" fill="#ffd15a" stroke="#253246" stroke-width="1.8"/><path d="M6 27c1-5.5 4.5-8.5 10-8.5s9 3 10 8.5" fill="#72bed0" stroke="#253246" stroke-width="1.8"/>
        @break
    @default
        <path d="M5 5.5c3.5-1 7.2-.5 11 2v19c-3.8-2.5-7.5-3-11-2zM27 5.5c-3.5-1-7.2-.5-11 2v19c3.8-2.5 7.5-3 11-2z" fill="#e8f1f5" stroke="#253246" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.5 11h4M8.5 15h4M19.5 11h4M19.5 15h4" stroke="#65a483" stroke-width="1.6" stroke-linecap="round"/>
@endswitch
</svg></span>
