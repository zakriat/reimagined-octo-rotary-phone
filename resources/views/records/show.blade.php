@extends('layout')

@section('content')
@if($record->archived_at)
    <div class="archived-banner" role="status">
        <span><strong>Archived</strong> on {{ $record->archived_at->format('d M Y H:i') }}{{ $record->archivedBy ? ' by '.$record->archivedBy->name : '' }}. It is hidden from lists, pickers and reports.</span>
        <span class="archived-banner-actions">
        @if($module === 'cases' && auth()->user()->role === 'admin')
            <button type="button" class="btn danger-outline" data-purge-open aria-haspopup="dialog">Delete permanently</button>
        @endif
        @if($canDelete)
        <form method="post" action="/records/{{ $module }}/{{ $record->id }}/restore" data-keep-enabled>
            @csrf
            <button type="submit" class="btn primary">Restore</button>
        </form>
        @endif
        </span>
    </div>
    @if($module === 'cases' && auth()->user()->role === 'admin')
        @php($purgeLinked = \App\Models\CrmRecord::withArchived()->where('case_id', $record->id)->count())
        {{-- Super Admin only: delete this archived case for good, after re-entering their password. --}}
        <dialog class="crm-dialog confirm-dialog purge-dialog" id="purgeCaseDialog" aria-labelledby="purgeCaseTitle" aria-describedby="purgeCaseText" @if($errors->has('password')) data-open-on-load @endif>
            <form method="post" action="/records/cases/{{ $record->id }}/delete-permanently" data-keep-enabled>
                @csrf
                <div class="confirm-dialog-body">
                    <span class="confirm-dialog-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6.5 7.5h11l-.9 12a1.5 1.5 0 0 1-1.5 1.4H8.9a1.5 1.5 0 0 1-1.5-1.4z" fill="#fde7e5" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="M4.5 7.5h15M9.5 7.5V5.2c0-.7.5-1.2 1.2-1.2h2.6c.7 0 1.2.5 1.2 1.2v2.3" fill="none" stroke="#253246" stroke-width="1.5" stroke-linecap="round"/><path d="M10.3 11v6M13.7 11v6" stroke="#CE524E" stroke-width="1.7" stroke-linecap="round"/></svg></span>
                    <div>
                        <h2 id="purgeCaseTitle">Delete {{ $record->reference ?: $record->title }} permanently?</h2>
                        <p id="purgeCaseText">This deletes the case{{ $purgeLinked ? ' and its '.$purgeLinked.' linked '.($purgeLinked === 1 ? 'record' : 'records').' (DX/RX referrals, appointments, reports, invoices)' : '' }}, with all their documents, notes, time and activity. <strong>This cannot be undone.</strong></p>
                        <label class="purge-password" for="purgePassword">Enter your password to confirm</label>
                        <input id="purgePassword" type="password" name="password" required autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="purgePasswordError" @enderror>
                        @error('password')<p class="purge-error" id="purgePasswordError" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="confirm-dialog-actions">
                    <button type="button" class="btn" data-purge-cancel>Cancel</button>
                    <button type="submit" class="btn primary danger">Delete permanently</button>
                </div>
            </form>
        </dialog>
        <script>
            (() => {
                const dialog = document.getElementById('purgeCaseDialog');
                const open = () => { dialog.showModal(); dialog.querySelector('#purgePassword').focus(); };
                document.querySelector('[data-purge-open]').addEventListener('click', open);
                dialog.querySelector('[data-purge-cancel]').addEventListener('click', () => dialog.close());
                dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });
                dialog.querySelector('form').addEventListener('submit', (e) => { e.submitter && (e.submitter.disabled = true); });
                if (dialog.hasAttribute('data-open-on-load')) open();
            })();
        </script>
    @endif
@endif
@if($module === 'cases')
    <div class="crumb">Case Management / Medical Cases / Current Case</div>
    <div class="section-kicker">MEDICAL CASES</div>

    <div class="titlebar">
        <div>
            <h1 class="title">CURRENT CASE</h1>
            <div class="subtitle">Review the current case record and its workflow.</div>
        </div>

        <div class="case-header-right">
            @php($runningEntry = $timeEntries->firstWhere('ended_at', null))
            @php($completedSeconds = (int) $timeEntries->sum('seconds'))
            @php($runningEntries = $timeEntries->whereNull('ended_at'))
            @php($runningSeconds = (int) $runningEntries->sum(fn ($te) => max(0, now()->timestamp - strtotime($te->started_at))))
            @php($liveSeconds = $completedSeconds + $runningSeconds)
            @php($totalFormatted = sprintf('%02d:%02d:%02d', intdiv($liveSeconds, 3600), intdiv($liveSeconds % 3600, 60), $liveSeconds % 60))
            <div class="case-time-tracker">
                <div class="timer-pill">
                    <form method="post" action="/cases/{{ $record->id }}/time" style="display:inline;" data-keep-enabled>
                        @csrf
                        @if($runningEntry)
                            <input type="hidden" name="action" value="stop">
                            <button type="submit" class="timer-toggle is-running" aria-label="Stop case timer" title="Stop timer">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path d="M7 5h4v14H7zM15 5h4v14h-4z" fill="currentColor"/></svg>
                            </button>
                        @else
                            <input type="hidden" name="action" value="start">
                            <button type="submit" class="timer-toggle" aria-label="Start case timer" title="Start timer">
                                <svg viewBox="0 0 24 24" width="16" height="16"><path d="M8 5.5v13l10-6.5z" fill="currentColor"/></svg>
                            </button>
                        @endif
                    </form>
                    <output class="timer-counter" data-live-timer data-seconds="{{ $liveSeconds }}" data-running="{{ $runningEntries->count() }}" aria-live="off">{{ $totalFormatted }}</output>
                    <button type="button" class="timer-menu-toggle" id="caseTimerMenuToggle" aria-label="Open time log" aria-expanded="false">
                        <svg viewBox="0 0 24 24" width="16" height="16"><path d="M5 6h14M5 12h14M5 18h9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </div>

                <section class="timer-log-panel" id="caseTimerLog" aria-label="Case time log" hidden>
                    <div class="headrow" style="margin-bottom:8px;padding-bottom:8px;">
                        <div>
                            <strong style="color:#05014a;">Time log</strong>
                            <small style="display:block;color:#687787;">{{ $record->reference ?? '#'.$record->id }}</small>
                        </div>
                        <button type="button" class="btn" id="closeTimerLog">×</button>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:6px 0;font-size:12px;">
                        <span>Total tracked</span>
                        <strong data-live-timer data-seconds="{{ $liveSeconds }}" data-running="{{ $runningEntries->count() }}">{{ $totalFormatted }}</strong>
                    </div>
                    <div style="max-height:200px;overflow:auto;">
                        @forelse($timeEntries->take(8) as $te)
                            <div class="timer-log-entry">
                                <span>
                                    <strong>{{ $te->user_name ?? 'User #'.$te->user_id }}</strong>
                                    <small style="display:block;color:#738091;">{{ \Carbon\Carbon::parse($te->started_at)->format('d M Y H:i') }}{{ $te->ended_at ? ' – '.\Carbon\Carbon::parse($te->ended_at)->format('H:i') : ' (Running)' }}</small>
                                </span>
                                @if($te->ended_at)<b>{{ gmdate('H:i:s', (int) $te->seconds) }}</b>@else @php($teSecs = max(0, now()->timestamp - strtotime($te->started_at)))<b data-live-timer data-seconds="{{ $teSecs }}" data-running="1">{{ sprintf('%02d:%02d:%02d', intdiv($teSecs, 3600), intdiv($teSecs % 3600, 60), $teSecs % 60) }}</b>@endif
                            </div>
                        @empty
                            <p style="font-size:11px;color:#778394;margin:8px 0;">No time recorded yet.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </div>
    </div>

    @php($pct = \App\Http\Controllers\CrmController::caseProgressPercent($record, $related))
    @php($circ = 2 * pi() * 42)
    @php($milestones = [
        [20, 'Case Created'],
        [40, 'Appointment Arranged'],
        [60, 'Appointment Attended'],
        [70, 'Report Received'],
        [80, 'Report Sent to IP'],
        [90, 'Payment Received'],
        [100, 'Paid to ME'],
    ])
    @php($activeSteps = collect($milestones)->filter(fn($m) => $m[0] <= $pct)->count())
    @php($cancelled = \App\Support\CaseStage::isCancelled($record))

    <div class="route-page">
        <section class="route-card">
            <div class="headrow">
                <div>
                    <div class="section-kicker" style="margin-bottom:4px;">CURRENT CASE</div>
                    <h2 style="font-size:20px;">{{ $record->reference ?? '#'.$record->id }}</h2>
                    <p style="margin:4px 0 0;font-size:12px;color:#687787;">Most recently updated · {{ $record->updated_at->format('Y-m-d') }}</p>
                </div>
                <span class="status-pill" data-status="{{ $record->status }}">{{ \App\Support\CaseStage::label($record) }}</span>
            </div>

            <section class="case-progress-card" aria-label="Case progress">
                <div class="case-progress-overview">
                    <div class="case-progress-ring" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" style="--dash: {{ ($circ * $pct) / 100 }}">
                        <svg viewBox="0 0 100 100" aria-hidden="true">
                            <circle class="ring-track" cx="50" cy="50" r="42"/>
                            <circle class="ring-value" cx="50" cy="50" r="42"/>
                        </svg>
                        <div class="ring-copy">
                            <strong>{{ $cancelled ? '—' : $pct.'%' }}</strong>
                            <span>{{ $cancelled ? 'CANCELLED' : 'COMPLETE' }}</span>
                        </div>
                    </div>
                    <div>
                        <div class="section-kicker" style="margin-bottom:2px;">CASE JOURNEY</div>
                        <h3 style="margin:2px 0;color:#05014a;">{{ $cancelled ? 'Case cancelled' : ($pct === 100 ? 'Case complete' : $milestones[max(0, $activeSteps - 1)][1]) }}</h3>
                        <p style="margin:0;color:#64748b;font-size:12px;">{{ $activeSteps }} of {{ count($milestones) }} milestones reached</p>
                    </div>
                </div>
                <div class="case-progress-steps">
                    @foreach($milestones as [$mpct, $mlabel])
                        <div class="case-progress-step {{ $mpct <= $pct ? 'complete' : '' }} {{ $mpct === $pct ? 'current' : '' }}">
                            <span class="step-dot">{{ $mpct <= $pct ? '✓' : '' }}</span>
                            <strong>{{ $mlabel }}</strong>
                            <small>{{ $mpct }}%</small>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:12px;padding-top:10px;border-top:1px solid #e3e9ef;font-size:11.5px;color:#64748b;">
                    @if($cancelled)
                        Current stage: <strong style="color:#05014a;">Cancelled</strong>
                    @else
                        Current stage: <strong style="color:#05014a;">{{ $milestones[max(0, $activeSteps - 1)][1] }}</strong> · {{ $pct }}% complete
                    @endif
                </div>
            </section>

            <div class="fieldgrid">
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">IP Reference</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ $record->data['ip_reference'] ?? '—' }}</strong>
                </div>
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">Client</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ $record->data['client_name'] ?? $record->title }}</strong>
                </div>
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">Instructing Party</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ $record->data['instructing_party'] ?? '—' }}</strong>
                </div>
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">Medical Expert</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ $record->data['expert'] ?? '—' }}</strong>
                </div>
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">Report Type</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ $record->shown('report_type') ?? ($record->data['case_type'] ?? '—') }}</strong>
                </div>
                <div style="padding:13px;border:1px solid #d6e0e9;border-radius:11px;background:#f7f9fb;">
                    <small style="display:block;color:#718093;font-size:11px;">Current Status</small>
                    <strong style="display:block;margin-top:5px;color:#05014a;font-size:13.5px;">{{ \App\Support\CaseStage::label($record) }}</strong>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:16px; padding-top:14px; border-top:1px solid #e3e8ee;">
                <a class="btn" href="/records/cases">Back to Medical Cases</a>
                <div style="display:flex; gap:8px;">
                @if($canDelete && !$record->archived_at && in_array($module, \App\Models\CrmRecord::ARCHIVABLE, true))
                    <form method="post" action="/records/{{ $module }}/{{ $record->id }}/archive" style="display:inline;" data-keep-enabled>
                        @csrf
                        <button type="submit" class="btn archive-btn" data-confirm-icon="archive" data-confirm-title="Archive case {{ $record->reference }}"
                            data-confirm-ok="Archive" data-confirm="Its diagnostics, rehab, appointments and reports are archived with it. Invoices are kept. You can restore it later from the archived list.">Archive</button>
                    </form>
                @endif
                @unless($record->archived_at)
                    @php($editTab = in_array(request('tab'), ['timeline','client','details','expert','reports','diagnostics','rehab','financials','documents'], true) ? request('tab') : null)
                    <a class="btn primary" href="/records/cases/{{ $record->id }}/edit{{ $editTab ? '?tab='.$editTab : '' }}" data-edit-case-link>Edit Case</a>
                @endunless
                </div>
            </div>
        </section>

        @include('records.partials.activity')
    </div>

    <script>
    (() => {
        const timerToggle = document.getElementById('caseTimerMenuToggle');
        const timerLog = document.getElementById('caseTimerLog');
        const closeTimer = document.getElementById('closeTimerLog');
        if (timerToggle && timerLog) {
            timerToggle.addEventListener('click', () => {
                const open = timerLog.hidden;
                timerLog.hidden = !open;
                timerToggle.setAttribute('aria-expanded', String(open));
            });
            closeTimer?.addEventListener('click', () => {
                timerLog.hidden = true;
                timerToggle.setAttribute('aria-expanded', 'false');
            });
        }
    })();
    </script>
@else
    <div class="crumb">Case Management / {{ $def['label'] }} / {{ $record->reference ?? '#'.$record->id }}</div>
    <div class="section-kicker">{{ strtoupper($def['label']) }}</div>
    <div class="titlebar">
        <div>
            <h1 class="title">{{ strtoupper($record->title) }}</h1>
            <div class="subtitle">Updated {{ $record->updated_at->format('d M Y H:i') }}</div>
        </div>
        <div style="display:flex; gap:8px;">
            <a class="btn" href="/records/{{ $module }}">← Back to {{ $def['label'] }}</a>
            @if($canDelete && !$record->archived_at && in_array($module, \App\Models\CrmRecord::ARCHIVABLE, true))
                    <form method="post" action="/records/{{ $module }}/{{ $record->id }}/archive" style="display:inline;" data-keep-enabled>
                        @csrf
                        <button type="submit" class="btn archive-btn" data-confirm-icon="archive" data-confirm-title="Archive {{ $record->title }}"
                            data-confirm-ok="Archive" data-confirm="It will be hidden from lists and pickers. You can restore it later from the archived list.">Archive</button>
                    </form>
                @endif
            @unless($record->archived_at)
                <a class="btn primary" href="/records/{{ $module }}/{{ $record->id }}/edit">Edit Record</a>
            @endunless
        </div>
    </div>

    <div class="route-page">
        <section class="route-card">
            <div class="headrow"><h2>{{ $def['label'] }} Details</h2></div>
            <div class="fieldgrid">
                @php($companyFields = ($record->data['type'] ?? '') === 'Rehab Company'
                    ? ['name', 'type', 'contact_person', 'email', 'phone', 'address', 'postcode', 'active', 'billing_address', 'payment_terms', 'payment_method', 'invoice_contact', 'document_types', 'document_preferences', 'communication_preferences', 'treatment_types', 'specializations', 'service_areas']
                    : (($record->data['type'] ?? '') === 'Diagnostic Company' ? ['name', 'type', 'contact_person', 'email', 'phone', 'address', 'postcode', 'active', 'specializations']
                    : (($record->data['type'] ?? '') === 'Expert' ? ['salutation', 'name', 'type', 'gmc_number', 'speciality', 'qualifications', 'practice_name', 'email', 'phone', 'mobile', 'secretary_email', 'secretary_phone', 'secretary_mobile', 'address', 'areas_of_expertise', 'standard_rate', 'urgent_rate', 'court_rate', 'compliance_checks', 'active', 'notes']
                    : (($record->data['type'] ?? '') === 'Solicitor' ? ['name', 'type', 'contact_person', 'email', 'phone', 'address', 'sra_id', 'reference_number', 'active', 'notes'] : null))))
                @foreach($companyFields ? array_intersect_key($def['fields'], array_flip($companyFields)) : $def['fields'] as $key => $type)
                    @continue(in_array($key, \App\Models\CrmRecord::OTHER_FIELDS, true) || ($companyFields && str_ends_with($key, '_other')))
                    <div class="field">
                        <div class="label">{{ ucwords(str_replace('_', ' ', $key)) }}</div>
                        <div class="value">
                            @if($type === 'case' && $record->parentCase)
                                <a href="/records/cases/{{ $record->case_id }}">{{ $record->parentCase->reference }} · {{ $record->parentCase->title }}</a>
                            @else
                                {{ is_array($record->data[$key] ?? null) ? (implode(', ', $record->data[$key]) ?: '—') : $record->shown($key, '—') }}
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        @if($module === 'contacts' && !empty($record->data['compliance_documents']))
            <section class="route-card">
                <div class="headrow"><h2>Compliance Documents</h2></div>
                @foreach($record->data['compliance_documents'] as $i => $doc)
                    <p style="font-size:12.5px; margin:6px 0;">@if(!empty($doc['check']))<strong>{{ $doc['check'] }}:</strong> @endif<a href="/contacts/{{ $record->id }}/documents/{{ $i }}">{{ $doc['name'] ?? 'Document '.($i + 1) }}</a></p>
                @endforeach
            </section>
        @endif

        @if($module === 'invoices')
            @php($xeroLinked = !empty($record->data['xero_invoice_id']))
            @php($xeroConnected = \App\Models\XeroConnection::exists())
            @php($xeroStatus = strtoupper($record->data['xero_status'] ?? ''))
            @php($outstanding = $record->data['outstanding_balance'] ?? number_format(($record->amount_minor ?? 0) / 100, 2, '.', ''))
            @php($canSend = $xeroConnected && $record->status !== 'Void' && !in_array($xeroStatus, ['PAID', 'VOIDED', 'DELETED'], true))
            @php($sendTo = app(\App\Services\XeroService::class)->recipientEmail($record))
            @php($canPay = $xeroConnected && $record->status !== 'Void' && !in_array($xeroStatus, ['PAID', 'VOIDED', 'DELETED'], true))
            <section class="route-card">
                <div class="headrow"><h2>Xero</h2></div>
                @if(!$xeroConnected)
                    <p style="color:#687787;font-size:12.5px;">Xero is not connected. <a href="/financials">Connect it on the Financials page.</a></p>
                @else
                    <div class="fieldgrid">
                        <div class="field"><div class="label">Xero status</div><div class="value">{{ $xeroLinked ? ucfirst(strtolower($xeroStatus ?: 'linked')) : 'Not in Xero yet' }}</div></div>
                        <div class="field"><div class="label">Xero customer</div><div class="value">{{ !empty($record->data['xero_contact_id']) ? ($record->data['xero_contact_name'] ?? '—').(!empty($record->data['xero_contact_email']) ? ' · '.$record->data['xero_contact_email'] : ' · no email in Xero') : 'Matched when sent to Xero' }}</div></div>
                        <div class="field"><div class="label">Xero tax rate</div><div class="value">{{ $record->data['xero_tax_name'] ?? ($xeroLinked ? 'Account default' : 'Set when sent to Xero') }}</div></div>
                        <div class="field"><div class="label">Emailed to client</div><div class="value">{{ !empty($record->data['xero_sent_to_contact']) ? 'Yes'.(!empty($record->data['xero_sent_at']) ? ' · '.$record->data['xero_sent_at'] : '') : 'No' }}</div></div>
                        <div class="field"><div class="label">Paid</div><div class="value">{{ $record->data['payments_received'] ?? '0.00' }}</div></div>
                        <div class="field"><div class="label">Outstanding</div><div class="value">{{ $outstanding }}</div></div>
                        <div class="field"><div class="label">Last checked with Xero</div><div class="value">{{ $record->data['last_reconciliation'] ?? '—' }}</div></div>
                    </div>
                    @if(!empty($record->data['xero_warning']))
                        <div class="finance-note" style="border-left:3px solid #c98a1b; background:#fff8ec; color:#7a4f00; padding:8px 10px; margin-top:10px; font-size:12.5px;">
                            {{ $record->data['xero_warning'] }}
                        </div>
                    @endif
                    @if(!empty($record->data['xero_error']))
                        <div class="finance-note" style="border-left:3px solid #CE524E; background:#fff5f5; color:#9d3027; padding:8px 10px; margin-top:10px; font-size:12.5px;">
                            Last Xero problem ({{ $record->data['xero_error_at'] ?? '' }}): {{ $record->data['xero_error'] }}
                        </div>
                    @endif

                    @if($canSend)
                        <form method="post" action="/xero/invoices/{{ $record->id }}/send" style="margin-top:14px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                            @csrf
                            <button class="btn primary" type="submit" data-confirm-icon="send" data-confirm-title="Approve and email this invoice"
                                data-confirm-ok="Approve & email" data-confirm="The invoice is approved in Xero and emailed to {{ $sendTo ?? 'the contact' }}." @disabled(!$sendTo || empty($record->data['instructing_party']))>
                                {{ !empty($record->data['xero_sent_to_contact']) ? 'Email again via Xero' : 'Approve & email via Xero' }}
                            </button>
                            @if(empty($record->data['instructing_party']))
                                <small style="color:#9d3027;">Add the instructing party to the invoice first.</small>
                            @elseif(!$sendTo)
                                <small style="color:#9d3027;">Add a contact email to the invoice first.</small>
                            @else
                                <small style="color:#687787;">Sends to {{ $sendTo }}</small>
                            @endif
                        </form>
                    @endif

                    @if($canPay)
                        <form method="post" action="/xero/invoices/{{ $record->id }}/payment" style="margin-top:14px; display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
                            @csrf
                            <div>
                                <label class="label" for="payment_amount">Amount paid</label>
                                <input id="payment_amount" name="payment_amount" type="number" step="0.01" min="0.01" value="{{ old('payment_amount', $outstanding) }}" required>
                            </div>
                            <div>
                                <label class="label" for="payment_date">Date paid</label>
                                <input id="payment_date" name="payment_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('payment_date', now()->toDateString()) }}" required>
                            </div>
                            <div>
                                <label class="label" for="payment_reference">Reference (optional)</label>
                                <input id="payment_reference" name="payment_reference" type="text" maxlength="255" value="{{ old('payment_reference') }}">
                            </div>
                            <button class="btn" type="submit">Record payment in Xero</button>
                        </form>
                    @endif
                @endif
            </section>
        @endif

        @include('records.partials.activity')
    </div>
@endif
@endsection
