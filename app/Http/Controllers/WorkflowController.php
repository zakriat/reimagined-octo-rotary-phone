<?php

namespace App\Http\Controllers;

use App\Models\CrmRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    private function staff(Request $r): void
    {
        abort_unless($r->user()->canAccess('cases') && $r->user()->role !== 'client', 403);
    }

    private function caseRecord(int $id): CrmRecord
    {
        return CrmRecord::where('module', 'cases')->findOrFail($id);
    }

    private function access(Request $r, int $id): CrmRecord
    {
        $case = $this->caseRecord($id);
        abort_unless($r->user()->active, 403);
        if ($r->user()->role === 'client') {
            abort_unless(\App\Support\Portal::canSee($r->user(), $id), 404);
        } else {
            $this->staff($r);
        }

        return $case;
    }

    public function calendar(Request $r)
    {
        abort_unless($r->user()->active && $r->user()->canAccess('calendar'), 403);
        $month = $r->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $monthDate = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

        $allowedModules = array_keys(array_filter(config('crm'), fn ($v, $k) => $r->user()->canOpen($k), ARRAY_FILTER_USE_BOTH));
        // Blue: appointments, diagnostics, rehab. Red and green come from each case's own due dates (below).
        $records = CrmRecord::whereIn('module', array_intersect($allowedModules, ['appointments', 'diagnostics', 'rehab']))->get();
        $cases = in_array('cases', $allowedModules, true) ? CrmRecord::where('module', 'cases')->get()->keyBy('id') : collect();

        $items = [];
        $apptDays = []; // case id => days that already have an appointment record
        foreach ($records as $record) {
            $rawDate = $record->data['starts_at'] ?? $record->data['scheduled_at'] ?? $record->data['due_date'] ?? $record->due_date?->toDateString();
            if (! $rawDate) {
                continue;
            }
            $kind = 'appt';
            $title = $record->title;
            $hint = null;
            if ($record->module === 'appointments') {
                $apptDays[$record->case_id][substr($rawDate, 0, 10)] = true;
                $case = $cases->get($record->case_id);
                $time = strlen($rawDate) > 10 ? substr(str_replace('T', ' ', $rawDate), 11, 5) : null;
                $title = trim(($time ? $time.' · ' : '').($case ? $case->reference.' · '.$case->title : $record->title));
                $hint = 'Expert: '.$record->title;
            }
            $items[] = ['date' => $rawDate, 'kind' => $kind, 'title' => $title, 'hint' => $hint, 'module' => $record->module, 'id' => $record->id,
                'type' => config('crm.'.$record->module.'.label'), 'status' => $record->status];
        }
        $canSeeMoney = in_array('invoices', $allowedModules, true);
        foreach ($cases as $case) {
            $d = $case->data ?? [];
            $due = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d[$key] ?? '')) ? $d[$key] : null;
            $name = $case->reference.' · '.$case->title;
            // Red: Report Due (Report Tracking tab) until the report is received.
            if (($day = $due('report_due')) && blank($d['report_received'] ?? null)) {
                $items[] = ['date' => $day, 'kind' => 'report', 'title' => 'Report due · '.$name, 'hint' => ($d['expert'] ?? null) ? 'Expert: '.$d['expert'] : null,
                    'module' => 'cases', 'id' => $case->id, 'type' => 'Report due', 'status' => \App\Support\CaseStage::label($case)];
            }
            // Red: report received but not yet sent to the instructing party, on the day it came in.
            if (($day = $due('report_received')) && blank($d['report_sent_to_ip'] ?? null)) {
                $items[] = ['date' => $day, 'kind' => 'report', 'title' => 'Send report to IP · '.$name, 'hint' => ($d['instructing_party'] ?? null) ? 'IP: '.$d['instructing_party'] : null,
                    'module' => 'cases', 'id' => $case->id, 'type' => 'Send report to IP', 'status' => \App\Support\CaseStage::label($case)];
            }
            // Green: Financials tab due dates, until paid.
            if ($canSeeMoney && ($day = $due('invoice_due_date')) && ! in_array($d['invoice_status'] ?? '', ['Paid', 'Void'], true)) {
                $items[] = ['date' => $day, 'kind' => 'payment', 'title' => 'Invoice due · '.$name, 'hint' => $d['invoice_number'] ?? null,
                    'module' => 'cases', 'id' => $case->id, 'type' => 'Invoice payment due', 'status' => ($d['invoice_status'] ?? '') ?: '—'];
            }
            if ($canSeeMoney && ($day = $due('expert_payment_due')) && blank($d['expert_paid_date'] ?? null)) {
                $items[] = ['date' => $day, 'kind' => 'payment', 'title' => 'Expert payment due · '.$name, 'hint' => ($d['expert'] ?? null) ? 'Expert: '.$d['expert'] : null,
                    'module' => 'cases', 'id' => $case->id, 'type' => 'Expert payment due', 'status' => 'Unpaid'];
            }

            // Blue: appointments entered only on the case form (no appointment record for that day).
            $day = (string) ($case->data['appointment_date'] ?? '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || isset($apptDays[$case->id][$day])) {
                continue;
            }
            $time = substr((string) ($case->data['appointment_time'] ?? ''), 0, 5);
            $items[] = ['date' => trim($day.' '.$time), 'kind' => 'appt', 'title' => trim(($time ? $time.' · ' : '').$case->reference.' · '.$case->title),
                'hint' => ($case->data['expert'] ?? null) ? 'Expert: '.$case->data['expert'] : null, 'module' => 'cases', 'id' => $case->id,
                'type' => 'Appointment (case)', 'status' => \App\Support\CaseStage::label($case)];
        }

        $items = collect($items)->sortBy('date');
        $eventsByDate = $items->groupBy(fn ($i) => substr($i['date'], 0, 10))->map->values()->all();
        $events = $items->filter(fn ($i) => str_starts_with($i['date'], $month))->values();

        return view('calendar', compact('month', 'monthDate', 'events', 'eventsByDate'));
    }

    public function reports(Request $r)
    {
        abort_unless($r->user()->active && $r->user()->canAccess('mi_reports'), 403);
        $tab = $r->input('tab', 'appointment');
        $from = $r->input('from', now()->startOfMonth()->toDateString());
        $to = $r->input('to', now()->endOfMonth()->toDateString());
        $ip = $r->input('ip', '');
        $caseType = $r->input('case_type', '');

        $summary = [];
        foreach (config('crm') as $key => $def) {
            if ($r->user()->canAccess($key)) {
                $summary[$key] = CrmRecord::where('module', $key)->selectRaw('status, count(*) as total')->groupBy('status')->get();
            }
        }
        $finance = $r->user()->canAccess('invoices')
            ? CrmRecord::where('module', 'invoices')->selectRaw('status, sum(amount_minor) as amount')->groupBy('status')->get()
            : collect();

        $reportRecords = CrmRecord::whereRaw('1 = 0'); // nothing, unless a report below may be seen
        $exportModule = 'cases';

        if ($tab === 'payment' && $r->user()->canAccess('invoices')) {
            $exportModule = 'invoices';
            $reportRecords = CrmRecord::where('module', 'invoices')
                ->whereNotIn('status', ['Paid', 'Void'])
                ->orderBy('due_date')->orderBy('id');
        } elseif ($tab === 'paid' && $r->user()->canAccess('invoices')) {
            $exportModule = 'invoices';
            $reportRecords = CrmRecord::where('module', 'invoices')
                ->where('status', 'Paid')
                ->latest('updated_at')->latest('id');
        } elseif ($r->user()->canAccess('cases')) {
            $q = CrmRecord::where('module', 'cases');
            if ($tab === 'appointment') {
                $q->tap(\App\Support\CaseStage::awaitingAppointment(...));
            } elseif ($tab === 'report') {
                $q->where('status', 'Awaiting report');
            } elseif ($tab === 'date') {
                $q->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to);
            } elseif ($tab === 'ip' && $ip !== '') {
                $q->where('data->instructing_party', 'like', '%'.$ip.'%');
            } elseif ($tab === 'type' && $caseType !== '') {
                $q->where('data->case_type', 'like', '%'.$caseType.'%');
            }
            $reportRecords = $q->latest('updated_at')->latest('id');
        }
        $reportRecords = $reportRecords->paginate(20)->withQueryString();

        $instructingParties = CrmRecord::where('module', 'cases')->get()->pluck('data.instructing_party')->filter()->unique()->sort()->values();
        $caseTypes = CrmRecord::where('module', 'cases')->get()->pluck('data.case_type')->filter()->unique()->sort()->values();

        return view('reports', compact(
            'tab',
            'from',
            'to',
            'ip',
            'caseType',
            'summary',
            'finance',
            'reportRecords',
            'exportModule',
            'instructingParties',
            'caseTypes'
        ));
    }

    /** What has been paid on an invoice, in pence: all of it once Paid, else the payments received so far. */
    private static function receivedMinor(CrmRecord $invoice): int
    {
        return match ($invoice->status) {
            'Paid' => (int) $invoice->amount_minor,
            'Void' => 0,
            default => (int) round((float) preg_replace('/[^0-9.]/', '', (string) ($invoice->data['payments_received'] ?? '')) * 100),
        };
    }

    /** "Last payment" is free text such as "10 Dec 2026", "07/12/2026, BACS" or "2026-12-07 · Xero"; null when it holds no date. */
    private static function lastPaymentDate(CrmRecord $invoice): ?Carbon
    {
        $text = trim(preg_split('/[·,]/u', (string) ($invoice->data['last_payment'] ?? ''), 2)[0]);
        if (! preg_match('/\d{4}/', $text)) {
            return null;
        }
        try {
            return Carbon::parse(str_replace('/', '-', $text)); // with slashes it would be read as month first
        } catch (\Throwable) {
            return null;
        }
    }

    public function financials(Request $r)
    {
        abort_unless($r->user()->active && ($r->user()->canAccess('invoices') || $r->user()->canAccess('company_financials')), 403);
        $companyFinance = $r->user()->canAccess('company_financials');
        $invoiceAccess = $r->user()->canAccess('invoices');

        $invoices = CrmRecord::where('module', 'invoices')->latest('updated_at')->get();
        $today = now();
        $todayStr = $today->toDateString();

        $salesIssuedMinor = $invoices->where('status', '!=', 'Void')->sum('amount_minor');
        $overdueInvoices = $invoices->filter(fn ($i) => ! in_array($i->status, ['Paid', 'Void'], true) && $i->due_date && $i->due_date->toDateString() < $todayStr);
        $overdueMinor = $overdueInvoices->sum(fn ($i) => max(0, $i->amount_minor - self::receivedMinor($i)));
        $overdueCount = $overdueInvoices->count();
        $overdue1_30 = $overdueInvoices->filter(fn ($i) => $i->due_date->diffInDays($today) <= 30)->count();
        $overdue31_60 = $overdueInvoices->filter(fn ($i) => $i->due_date->diffInDays($today) > 30 && $i->due_date->diffInDays($today) <= 60)->count();
        $overdue60Plus = $overdueInvoices->filter(fn ($i) => $i->due_date->diffInDays($today) > 60)->count();

        $paymentsReceivedMinor = $invoices->sum(self::receivedMinor(...));
        // shortcut: only the last payment's date is kept, so an invoice paid in parts counts whole in that month; store each payment to split it.
        $collectedThisMonthMinor = $invoices->filter(fn ($i) => self::lastPaymentDate($i)?->isSameMonth($today))->sum(self::receivedMinor(...));
        $draftCount = $invoices->where('status', 'Draft')->count();
        $awaitingCount = $invoices->whereIn('status', ['Issued', 'Sent', 'Overdue'])->count();
        $creditNotesMinor = $invoices->where('status', 'Void')->sum('amount_minor');
        $unmatchedInvoicesCount = $invoices->filter(fn ($i) => empty($i->data['xero_ref']))->count();

        $casesWithCosts = CrmRecord::where('module', 'cases')->get(['id', 'reference', 'title', 'data']);
        $expertCosts = 0.0;
        $diagRehabCosts = 0.0;
        $disbursements = 0.0;
        $costRecords = collect();
        foreach ($casesWithCosts as $c) {
            $ef = (float) preg_replace('/[^0-9.]/', '', (string) ($c->data['expert_fee'] ?? '0'));
            $dr = (float) preg_replace('/[^0-9.]/', '', (string) ($c->data['diag_rehab_cost'] ?? '0'));
            $db = (float) preg_replace('/[^0-9.]/', '', (string) ($c->data['disbursements'] ?? '0'));
            $expertCosts += $ef;
            $diagRehabCosts += $dr;
            $disbursements += $db;
            if (($ef + $dr + $db) > 0) {
                $costRecords->push((object) [
                    'id' => $c->id,
                    'reference' => $c->reference ?? '#'.$c->id,
                    'title' => $c->title,
                    'total' => $ef + $dr + $db,
                ]);
            }
        }
        $totalCaseCosts = $expertCosts + $diagRehabCosts + $disbursements;
        $xeroConnection = \App\Models\XeroConnection::latest('id')->first();
        $xeroConfigured = app(\App\Services\XeroService::class)->isConfigured();

        return view('financials', compact(
            'companyFinance',
            'invoiceAccess',
            'invoices',
            'salesIssuedMinor',
            'overdueMinor',
            'overdueCount',
            'overdue1_30',
            'overdue31_60',
            'overdue60Plus',
            'paymentsReceivedMinor',
            'collectedThisMonthMinor',
            'draftCount',
            'awaitingCount',
            'creditNotesMinor',
            'unmatchedInvoicesCount',
            'expertCosts',
            'diagRehabCosts',
            'disbursements',
            'totalCaseCosts',
            'costRecords',
            'xeroConnection',
            'xeroConfigured'
        ));
    }

    public function time(Request $r, int $id)
    {
        // Timers run on Medical cases, Rehab/RX and Diagnostic records.
        $record = CrmRecord::whereIn('module', ['cases', 'rehab', 'diagnostics'])->findOrFail($id);
        abort_unless($r->user()->role !== 'client' && $r->user()->canAccess($record->module), 403);
        $r->validate(['action' => ['required', Rule::in(['start', 'stop'])]]);
        DB::transaction(function () use ($r, $id) {
            User::whereKey($r->user()->id)->lockForUpdate()->first();
            $running = DB::table('time_entries')->where('user_id', $r->user()->id)->whereNull('ended_at')->first();
            if ($r->input('action') === 'start') {
                abort_if($running, 422, 'Stop your running timer before starting another.');
                DB::table('time_entries')->insert(['case_id' => $id, 'user_id' => $r->user()->id, 'started_at' => now()]);
            } else {
                abort_unless($running && (int) $running->case_id === $id, 422, 'No running timer for this case.');
                DB::table('time_entries')->where('id', $running->id)->update([
                    'ended_at' => now(),
                    'seconds' => max(0, now()->timestamp - strtotime($running->started_at)),
                ]);
            }
        });

        return back()->with('success', 'Timer updated.');
    }

    /**
     * The client portal: a list of the login's cases and, for the open case, its progress timeline only.
     * Staff see the same pages as a read-only preview (?preview=client or ?preview=ip).
     */
    public function portal(Request $r, ?int $id = null)
    {
        abort_unless($r->user()->active, 403);
        $user = $r->user();
        if ($user->role === 'client') {
            $view = $user->isIp() ? 'ip' : 'client';
            $preview = null;
            $cases = CrmRecord::where('module', 'cases')->whereIn('id', \App\Support\Portal::caseIds($user));
        } else {
            $this->staff($r);
            $preview = in_array($r->query('preview'), ['client', 'ip'], true) ? $r->query('preview') : null;
            if (! $preview) {
                return redirect('/portal'.($id ? '/'.$id : '').'?preview=client');
            }
            $view = $preview;
            $cases = CrmRecord::where('module', 'cases');
        }
        $caseCount = $cases->count();
        $search = mb_strtolower(trim(mb_substr((string) $r->string('q'), 0, 100)));
        if ($search !== '') {
            // lower(): MySQL compares text inside JSON with capitals and small letters as different.
            $column = fn (string $name) => DB::raw('lower('.$cases->getGrammar()->wrap($name).')');
            $cases->where(function ($q) use ($column, $search) {
                foreach (['reference', 'title', 'data->client_name', 'data->instructing_party', 'status'] as $name) {
                    $q->orWhere($column($name), 'like', '%'.$search.'%');
                }
            });
        }
        $cases = $cases->latest('updated_at')->orderBy('id')->paginate(20)->withQueryString();

        $case = $id ? $this->access($r, $id) : null;
        $timeline = [];
        if ($case) {
            $related = CrmRecord::where('case_id', $case->id)->whereIn('module', ['invoices', 'appointments'])->get();
            $timeline = \App\Support\CaseWorkflow::completed($case, $related);
            if ($view === 'client') {
                // The injured client isn't billed: no invoice steps.
                $timeline = array_values(array_filter($timeline, fn ($step) => $step['key'] !== 'invoice_sent_to_ip'));
                foreach ($timeline as &$step) {
                    $step['title'] = trim(str_ireplace('with Invoice', '', $step['title']));
                    $step['description'] = trim(str_ireplace('with invoice', '', $step['description']));
                }
                unset($step);
            }
        }

        return view('portal', compact('cases', 'caseCount', 'case', 'timeline', 'view', 'preview'));
    }

    /** IP Partner: the firm's file handler logins, to approve, refuse or switch off. */
    public function team(Request $r)
    {
        $partner = $this->partner($r);
        $handlers = User::where('role', 'client')->where('portal_type', 'ip_handler')->where('contact_id', $partner->contact_id)->orderBy('name')->get();

        return view('portal-team', [
            'waiting' => $handlers->filter(fn ($u) => ! $u->active && ! $u->portal_refused_at)->values(),
            'approved' => $handlers->filter(fn ($u) => $u->active)->values(),
            'firm' => $partner->firm,
        ]);
    }

    public function teamAction(Request $r, int $user)
    {
        $partner = $this->partner($r);
        $handler = User::where('role', 'client')->where('portal_type', 'ip_handler')->where('contact_id', $partner->contact_id)->findOrFail($user);
        $action = $r->validate(['action' => ['required', Rule::in(['approve_own', 'approve_firm', 'refuse', 'switch_off'])]])['action'];

        $handler->update(match ($action) {
            'approve_own' => ['active' => true, 'portal_scope' => 'own', 'portal_refused_at' => null],
            'approve_firm' => ['active' => true, 'portal_scope' => 'firm', 'portal_refused_at' => null],
            'refuse' => ['active' => false, 'portal_refused_at' => now()],
            'switch_off' => ['active' => false],
        });
        if (! $handler->active) {
            DB::table('sessions')->where('user_id', $handler->id)->delete();
        }

        return back()->with('success', $handler->name.match ($action) {
            'approve_own' => ' approved: they can see the cases they handle.',
            'approve_firm' => ' approved: they can see all of the firm’s cases.',
            'refuse' => ' refused.',
            'switch_off' => ' switched off: they can no longer sign in.',
        });
    }

    private function partner(Request $r): User
    {
        $user = $r->user();
        abort_unless($user->active && $user->portalType() === 'ip_partner' && $user->contact_id, 403);

        return $user;
    }
}
