<?php

namespace App\Http\Controllers;

use App\Models\CrmRecord;
use App\Services\XeroService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class XeroController extends Controller
{
    public function __construct(private readonly XeroService $xero)
    {
    }

    private function authorizeFinance(Request $r): void
    {
        abort_unless($r->user()->active && ($r->user()->role === 'admin' || $r->user()->canAccess('invoices')), 403);
    }

    /** Connecting, syncing and disconnecting Xero is Company Financials → Edit. */
    private function authorizeCompanyFinance(Request $r): void
    {
        abort_unless($r->user()->active && $r->user()->canEdit('company_financials'), 403);
    }

    public function connect(Request $r)
    {
        $this->authorizeCompanyFinance($r);

        if (! $this->xero->isConfigured()) {
            return redirect('/financials')->withErrors([
                'xero' => 'Add XERO_CLIENT_ID, XERO_CLIENT_SECRET, and XERO_REDIRECT_URI in .env to connect Xero.',
            ]);
        }

        $state = Str::random(40);
        $r->session()->put('xero_oauth_state', $state);

        return redirect()->away($this->xero->authorizeUrl($state));
    }

    public function callback(Request $r)
    {
        $this->authorizeCompanyFinance($r);

        if ($r->filled('error')) {
            return redirect('/financials')->withErrors(['xero' => 'Xero authorization was cancelled or denied.']);
        }

        $expectedState = (string) $r->session()->pull('xero_oauth_state', '');
        $actualState = (string) $r->query('state', '');
        if ($expectedState === '' || ! hash_equals($expectedState, $actualState)) {
            return redirect('/financials')->withErrors(['xero' => 'Invalid OAuth state. Please try connecting again.']);
        }

        $code = (string) $r->query('code', '');
        if ($code === '') {
            return redirect('/financials')->withErrors(['xero' => 'Missing authorization code from Xero.']);
        }

        try {
            $conn = $this->xero->exchangeCode($code, $r->user()->id);

            return redirect('/financials')->with('success', 'Connected to Xero organisation: '.$conn->tenant_name);
        } catch (Throwable $e) {
            return redirect('/financials')->withErrors(['xero' => $e->getMessage()]);
        }
    }

    public function sync(Request $r)
    {
        $this->authorizeCompanyFinance($r);

        try {
            $conn = $this->xero->validConnection();
            if (! $conn) {
                return redirect('/financials')->withErrors(['xero' => 'Connect Xero before syncing.']);
            }
            $result = $this->xero->syncInvoices($conn);
            $conn->refresh();

            if ($result['errors'] > 0) {
                return redirect('/financials')->withErrors([
                    'xero' => $conn->last_error ?: "Xero sync finished with {$result['errors']} error(s).",
                ]);
            }

            return redirect('/financials')->with(
                'success',
                "Xero sync finished: {$result['synced']} pushed, {$result['updated']} status(es) updated, {$result['errors']} error(s)."
            );
        } catch (Throwable $e) {
            return redirect('/financials')->withErrors(['xero' => $e->getMessage()]);
        }
    }

    private function invoice(int $id): CrmRecord
    {
        return CrmRecord::where('module', 'invoices')->findOrFail($id);
    }

    private function audit(Request $r, string $action, int $id): void
    {
        DB::table('audit_events')->insert([
            'user_id' => $r->user()->id,
            'action' => $action,
            'record_id' => $id,
            'created_at' => now(),
        ]);
    }

    public function sendInvoice(Request $r, int $id)
    {
        $this->authorizeFinance($r);
        abort_unless($r->user()->canEdit('invoices'), 403, 'You have view-only access to invoices.');
        $inv = $this->invoice($id);
        $back = '/records/invoices/'.$inv->id;

        try {
            $conn = $this->xero->validConnection();
            if (! $conn) {
                return redirect($back)->withErrors(['xero' => 'Connect Xero before sending invoices.']);
            }
            $this->xero->approveAndSend($conn, $inv);
            $this->audit($r, 'Approved and emailed invoice via Xero', $inv->id);

            return redirect($back)->with('success', 'Invoice approved in Xero and emailed to '.$inv->fresh()->data['xero_sent_to'].'.');
        } catch (Throwable $e) {
            return redirect($back)->withErrors(['xero' => $e->getMessage()]);
        }
    }

    public function recordPayment(Request $r, int $id)
    {
        $this->authorizeFinance($r);
        abort_unless($r->user()->canEdit('invoices'), 403, 'You have view-only access to invoices.');
        $inv = $this->invoice($id);
        $back = '/records/invoices/'.$inv->id;
        $data = $r->validate([
            'payment_amount' => 'required|numeric|min:0.01|max:99999999',
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_reference' => 'nullable|string|max:255',
        ]);

        try {
            $conn = $this->xero->validConnection();
            if (! $conn) {
                return redirect($back)->withErrors(['xero' => 'Connect Xero before recording payments.']);
            }
            $amount = round((float) $data['payment_amount'], 2);
            $this->xero->recordPayment(
                $conn,
                $inv,
                $amount,
                \Carbon\Carbon::parse($data['payment_date'])->toDateString(),
                $data['payment_reference'] ?? null
            );
            $this->audit($r, 'Recorded payment of £'.number_format($amount, 2).' in Xero', $inv->id);

            return redirect($back)->with('success', 'Payment of '.number_format($amount, 2).' recorded in Xero.');
        } catch (Throwable $e) {
            return redirect($back)->withErrors(['xero' => $e->getMessage()]);
        }
    }

    /**
     * Xero webhook: a bad signature must get 401 and a good one 200, both within 5 seconds.
     */
    public function webhook(Request $r)
    {
        $payload = $r->getContent();
        if (! $this->xero->verifyWebhookSignature($payload, (string) $r->header('x-xero-signature'))) {
            return response('', 401);
        }

        $events = json_decode($payload, true)['events'] ?? [];
        if (is_array($events) && $events !== []) {
            // Runs after Xero has its 200 response, so the 5-second limit is never at risk.
            $xero = $this->xero;
            app()->terminating(function () use ($xero, $events) {
                try {
                    $xero->handleWebhookEvents($events);
                } catch (Throwable $e) {
                    report($e);
                }
            });
        }

        return response('', 200);
    }

    public function disconnect(Request $r)
    {
        $this->authorizeCompanyFinance($r);
        $this->xero->disconnect();

        return redirect('/financials')->with('success', 'Xero accounting disconnected.');
    }
}
