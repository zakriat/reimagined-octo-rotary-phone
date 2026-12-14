@extends('layout')

@section('content')
<div class="section-kicker">FINANCIAL MANAGEMENT</div>
<div class="titlebar">
    <div>
        <h1 class="title">{{ $companyFinance ? 'COMPANY FINANCIALS' : 'FINANCIALS' }}</h1>
        <div class="subtitle">{{ $companyFinance ? 'Track case income, company costs, receivables and Xero reconciliation.' : 'Client invoices and money due from instructing parties.' }}</div>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        @if($invoiceAccess)
        <a class="btn" href="/records/invoices/export">Export CSV</a>
        @endif
        @if(auth()->user()->canEdit('invoices'))
        <a class="btn primary" href="/records/invoices/create">＋ New Invoice</a>
        @endif
    </div>
</div>

<div class="route-page finance-page">
    @if($companyFinance)
    <div class="finance-connect-card">
        <div class="finance-connect-copy">
            <span class="xero-mark" aria-hidden="true">X</span>
            <div>
                <strong>Xero accounting</strong>
                <p>Connect invoices, payments and contacts to the company ledger.</p>
                @if($xeroConnection)
                    <small class="xero-state">
                        <i style="background:#168040;"></i>
                        CONNECTED · {{ strtoupper($xeroConnection->tenant_name ?? 'XERO ORGANISATION') }}
                    </small>
                @elseif($xeroConfigured)
                    <small class="xero-state"><i></i> NOT CONNECTED · {{ config('services.xero.mode') === 'demo' ? 'SANDBOX DEMO READY' : 'READY TO AUTHORISE' }}</small>
                @else
                    <small class="xero-state"><i></i> NOT CONNECTED · ADD XERO_CLIENT_ID &amp; XERO_CLIENT_SECRET IN .ENV</small>
                @endif
            </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            @if($xeroConnection)
                <form method="post" action="/xero/sync">
                    @csrf
                    <button class="btn primary" type="submit">Sync Now</button>
                </form>
                <form method="post" action="/xero/disconnect">
                    @csrf
                    <button class="btn" type="submit">Disconnect</button>
                </form>
            @else
                <a class="btn primary" href="/xero/connect">Connect Xero</a>
            @endif
        </div>
    </div>

    <div class="finance-kpis">
        <article class="finance-kpi">
            <span>Sales invoices issued</span>
            <strong>£{{ number_format($salesIssuedMinor / 100, 2) }}</strong>
            <small>Current period · live ledger</small>
        </article>
        <article class="finance-kpi overdue">
            <span>Receivables overdue</span>
            <strong>£{{ number_format($overdueMinor / 100, 2) }}</strong>
            <small>{{ $overdueCount }} invoice{{ $overdueCount === 1 ? '' : 's' }} past due</small>
        </article>
        <article class="finance-kpi">
            <span>Payments received</span>
            <strong>£{{ number_format($paymentsReceivedMinor / 100, 2) }}</strong>
            <small>Current period · live ledger</small>
        </article>
        <article class="finance-kpi costs">
            <span>Expert and case costs</span>
            <strong>£{{ number_format($totalCaseCosts, 2) }}</strong>
            <small>Current period · live ledger</small>
        </article>
    </div>

    @endif

    <div class="finance-columns">
        @if($invoiceAccess)
        <section class="route-card finance-section">
            <div class="headrow">
                <div>
                    <h3>INCOME &amp; RECEIVABLES</h3>
                    <p class="label">Monitor issued invoices and money due from instructing parties.</p>
                </div>
            </div>
            <div class="finance-metrics">
                <div>
                    <span>Draft / awaiting payment</span>
                    <b>{{ $draftCount }} / {{ $awaitingCount }}</b>
                </div>
                <div>
                    <span>Overdue 1–30 / 31–60 / 60+ days</span>
                    <b>{{ $overdue1_30 }} / {{ $overdue31_60 }} / {{ $overdue60Plus }}</b>
                </div>
                <div>
                    <span>Credit notes / refunds</span>
                    <b>£{{ number_format($creditNotesMinor / 100, 2) }}</b>
                </div>
                <div>
                    <span>Collected this month</span>
                    <b>£{{ number_format($collectedThisMonthMinor / 100, 2) }}</b>
                </div>
            </div>

            @if($invoices->isEmpty())
                <div class="finance-empty">No invoice records yet.</div>
            @else
                <div class="table-scroll" style="margin-top:12px;">
                    <table class="sample-table">
                        <thead>
                            <tr>
                                <th>Invoice Ref</th>
                                <th>Description</th>
                                <th>Amount</th>
                                <th>Due Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $inv)
                                <tr>
                                    <td><strong>{{ $inv->reference ?? '#'.$inv->id }}</strong></td>
                                    <td>{{ $inv->data['description'] ?? $inv->title }}</td>
                                    <td><strong>£{{ number_format(($inv->amount_minor ?? 0) / 100, 2) }}</strong></td>
                                    <td>{{ $inv->due_date ? $inv->due_date->format('d M Y') : '—' }}</td>
                                    <td>
                                        <span class="status-pill">{{ $inv->status }}</span>
                                        @if(!empty($inv->data['xero_invoice_id']))
                                            <small style="display:block; margin-top:3px; font-size:10px; color:{{ ($inv->data['xero_status'] ?? '') === 'PAID' ? '#168040' : '#a9533f' }};">
                                                Xero: {{ ($inv->data['xero_status'] ?? '') === 'PAID' ? 'Paid' : (in_array($inv->data['xero_status'] ?? '', ['VOIDED', 'DELETED'], true) ? 'Void' : (($inv->data['xero_status'] ?? '') === 'DRAFT' ? 'Draft' : 'Unpaid')) }}{{ !empty($inv->data['xero_sent_to_contact']) ? ' · Sent' : '' }}
                                            </small>
                                        @endif
                                        @if(!empty($inv->data['xero_warning']))
                                            <small style="display:block; margin-top:3px; font-size:10px; color:#7a4f00;" title="{{ $inv->data['xero_warning'] }}">Xero total differs · see invoice</small>
                                        @endif
                                        @if(!empty($inv->data['xero_error']))
                                            <small style="display:block; margin-top:3px; font-size:10px; color:#9d3027;" title="{{ $inv->data['xero_error'] }}">Xero problem · see invoice</small>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="case-row-actions">
                                            <a class="case-icon-action" href="/records/invoices/{{ $inv->id }}" title="View invoice" aria-label="View invoice {{ $inv->reference ?? '#'.$inv->id }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                    <path d="M2 12s3.8-6.5 10-6.5S22 12 22 12s-3.8 6.5-10 6.5S2 12 2 12Z" />
                                                    <circle cx="12" cy="12" r="2.8" />
                                                </svg>
                                            </a>
                                            <a class="case-icon-action edit" href="/records/invoices/{{ $inv->id }}/edit" title="Edit invoice" aria-label="Edit invoice {{ $inv->reference ?? '#'.$inv->id }}">
                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                    <path d="M12 20h9" />
                                                    <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />
                                                </svg>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        @endif

        @if($companyFinance)
        <section class="route-card finance-section">
            <div class="headrow">
                <div>
                    <h3>EXPERT &amp; CASE COSTS</h3>
                    <p class="label">Track expert invoices, diagnostics, rehabilitation and disbursements.</p>
                </div>
            </div>
            <div class="finance-metrics">
                <div>
                    <span>Expert fees payable</span>
                    <b>£{{ number_format($expertCosts, 2) }}</b>
                </div>
                <div>
                    <span>Due this month</span>
                    <b>£{{ number_format($totalCaseCosts, 2) }}</b>
                </div>
                <div>
                    <span>Diagnostics / rehabilitation</span>
                    <b>£{{ number_format($diagRehabCosts, 2) }}</b>
                </div>
                <div>
                    <span>Travel / other disbursements</span>
                    <b>£{{ number_format($disbursements, 2) }}</b>
                </div>
            </div>

            @if($costRecords->isEmpty())
                <div class="finance-empty">No supplier bills recorded yet.</div>
            @else
                <div class="table-scroll" style="margin-top:12px;">
                    <table class="sample-table">
                        <thead>
                            <tr>
                                <th>Case Ref</th>
                                <th>Client</th>
                                <th>Total Costs</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($costRecords->take(6) as $cost)
                                <tr>
                                    <td><strong>{{ $cost->reference }}</strong></td>
                                    <td>{{ $cost->title }}</td>
                                    <td><strong>£{{ number_format($cost->total, 2) }}</strong></td>
                                    <td>
                                        <a class="case-icon-action edit" href="/records/cases/{{ $cost->id }}/edit" title="Edit case financials" aria-label="Edit {{ $cost->reference }}">
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M12 20h9" />
                                                <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />
                                            </svg>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="route-card finance-section">
            <div class="headrow">
                <div>
                    <h3>COMPANY OVERHEADS &amp; TAX</h3>
                    <p class="label">Monitor operating expenses and tax-related balances.</p>
                </div>
            </div>
            <div class="finance-chips">
                <span>Staff and payroll</span>
                <span>Premises</span>
                <span>Software and subscriptions</span>
                <span>Professional indemnity</span>
                <span>Marketing</span>
                <span>Bank and card fees</span>
                <span>VAT collected / reclaimable</span>
                <span>PAYE / corporation tax</span>
            </div>
            <p class="finance-note">Company overheads and tax balances should come from Xero or approved accounting records, separate from case fees.</p>
        </section>

        <section class="route-card finance-section">
            <div class="headrow">
                <div>
                    <h3>RECONCILIATION &amp; CONTROLS</h3>
                    <p class="label">Keep each CMS case, invoice and Xero transaction traceable.</p>
                </div>
            </div>
            <div class="finance-metrics">
                <div>
                    <span>Unmatched CMS invoices</span>
                    <b>{{ $unmatchedInvoicesCount }}</b>
                </div>
                <div>
                    <span>Unmatched payments</span>
                    <b>0</b>
                </div>
                <div>
                    <span>Last successful sync</span>
                    <b>{{ $xeroConnection?->last_synced_at ? $xeroConnection->last_synced_at->format('d M Y H:i') : ($xeroConnection ? 'Connected · Not synced yet' : 'Not connected') }}</b>
                </div>
                <div>
                    <span>Sync exceptions</span>
                    <b>{{ $xeroConnection?->last_error ? '1' : '0' }}</b>
                </div>
            </div>
            @if($xeroConnection?->last_error)
                <div class="finance-note" style="border-left-color:#CE524E; background:#fff5f5; color:#9d3027;">{{ $xeroConnection->last_error }}</div>
            @else
                <div class="finance-note">Controls: prevent duplicate invoices on retries; retain Xero IDs, sync times and errors; require review before posting or emailing invoices.</div>
            @endif
        </section>
        @endif
    </div>
</div>
@endsection
