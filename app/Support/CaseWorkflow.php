<?php

namespace App\Support;

use App\Models\CrmRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The case timeline: the workflow steps a case has reached, in reverse chronological order.
 * Lower order number = shows at the TOP (most recent stage); higher = at the BOTTOM (oldest).
 */
class CaseWorkflow
{
    public const STEPS = [
        'addendum_response_sent_to_ip' => ['order' => 1, 'title' => 'Addendum/Part 35 Responses Sent to IP with Invoice', 'color' => 'primary', 'description' => 'Addendum/Part 35 responses sent to Instructing Party with invoice'],
        'addendum_response_received_from_me' => ['order' => 2, 'title' => 'Addendum/Part 35 Responses Received from ME', 'color' => 'success', 'description' => 'Addendum/Part 35 responses received from Medical Expert'],
        'addendum_sent_to_me' => ['order' => 3, 'title' => 'Addendum/Part 35 Qs Sent to ME', 'color' => 'warning', 'description' => 'Addendum/Part 35 questions sent to Medical Expert'],
        'addendum_received' => ['order' => 4, 'title' => 'Addendum/Part 35 Qs Received', 'color' => 'info', 'description' => 'Addendum/Part 35 questions received'],
        'amended_report_sent_to_ip' => ['order' => 5, 'title' => 'Amended Report Sent to IP', 'color' => 'success', 'description' => 'Amended report sent to Instructing Party'],
        'amendment_sent_to_me' => ['order' => 6, 'title' => 'Amendment Request Sent to ME', 'color' => 'warning', 'description' => 'Amendment request sent to Medical Expert'],
        'amendment_request_from_ip' => ['order' => 7, 'title' => 'Amendment Requested from IP', 'color' => 'danger', 'description' => 'Amendment requested by Instructing Party'],
        'invoice_sent_to_ip' => ['order' => 8, 'title' => 'Invoice Sent to IP', 'color' => 'warning', 'description' => 'Invoice sent to Instructing Party for payment'],
        'report_sent_to_ip' => ['order' => 9, 'title' => 'Report Sent to IP', 'color' => 'primary', 'description' => 'Medical report sent to Instructing Party'],
        'report_received_from_me' => ['order' => 10, 'title' => 'Report Received from ME', 'color' => 'success', 'description' => 'Medical report received from Medical Expert'],
        'appointment_attended' => ['order' => 11, 'title' => 'Appointment Attended', 'color' => 'success', 'description' => 'Client attended appointment with medical expert'],
        'appointment_arranged' => ['order' => 12, 'title' => 'Appointment Arranged', 'color' => 'info', 'description' => 'Appointment scheduled with medical expert'],
        'me_instructed' => ['order' => 13, 'title' => 'ME Instructed', 'color' => 'warning', 'description' => 'Medical Expert instructed and case assigned'],
        'instructions_received_from_ip' => ['order' => 14, 'title' => 'Instructions Received from IP', 'color' => 'info', 'description' => 'Instructions received from Instructing Party'],
        'case_created' => ['order' => 15, 'title' => 'Case Created', 'color' => 'primary', 'description' => 'Medical case created with reference: '],
    ];

    /** Case fields that record the date a step happened (simple one-field steps). */
    private const DATE_FIELDS = [
        'addendum_response_sent_to_ip' => ['addendum_response_sent_to_ip'],
        'addendum_response_received_from_me' => ['addendum_response_received'],
        'addendum_sent_to_me' => ['addendum_sent_to_me'],
        'addendum_received' => ['addendum_received'],
        'amended_report_sent_to_ip' => ['amended_report_sent_to_ip'],
        'amendment_sent_to_me' => ['amendment_sent_to_me'],
        'amendment_request_from_ip' => ['amendment_requested'],
        'report_sent_to_ip' => ['report_sent_to_ip'],
        'report_received_from_me' => ['report_received'],
        'me_instructed' => ['expert_instructions_sent', 'instructions_sent'],
        'instructions_received_from_ip' => ['instructions_received'],
    ];

    /**
     * Steps the case has reached, top (most recent stage) first.
     *
     * @param  Collection<int, CrmRecord>  $related  records linked to the case (invoices, appointments)
     * @return list<array{key: string, order: int, title: string, color: string, description: string, date: ?Carbon, when: string}>
     */
    public static function completed(CrmRecord $case, Collection $related): array
    {
        $data = $case->data ?? [];
        $reached = [];

        foreach (self::DATE_FIELDS as $key => $fields) {
            foreach ($fields as $field) {
                if (($value = trim((string) ($data[$field] ?? ''))) !== '') {
                    $reached[$key] = $value;
                    break;
                }
            }
        }

        $appointments = $related->where('module', 'appointments');
        $apptDate = trim((string) ($data['appointment_date'] ?? ''))
            ?: $appointments->pluck('data.starts_at')->filter()->sort()->first();
        if ($apptDate) {
            $reached['appointment_arranged'] = $apptDate;
        }
        if (($data['appointment_status'] ?? null) === 'Attended') {
            $reached['appointment_attended'] = $data['appointment_date'] ?? '';
        } elseif ($attended = $appointments->firstWhere('status', 'Attended')) {
            $reached['appointment_attended'] = $attended->data['starts_at'] ?? '';
        }

        $sentInvoice = $related->where('module', 'invoices')
            ->filter(fn (CrmRecord $inv) => in_array($inv->status, ['Issued', 'Paid'], true) || ! empty($inv->data['xero_sent_to_contact']))
            ->sortBy(fn (CrmRecord $inv) => $inv->data['invoice_date'] ?? $inv->created_at?->toDateString())
            ->first();
        if ($sentInvoice) {
            $reached['invoice_sent_to_ip'] = $sentInvoice->data['invoice_date'] ?? $sentInvoice->created_at?->toDateString() ?? '';
        }

        $reached['case_created'] = $case->created_at?->toDateString() ?? '';

        $steps = [];
        foreach ($reached as $key => $raw) {
            $step = self::STEPS[$key];
            $date = self::parseDate($raw);
            $steps[] = [
                'key' => $key,
                'order' => $step['order'],
                'title' => $step['title'],
                'color' => $step['color'],
                'description' => $key === 'case_created' ? $step['description'].($case->reference ?? '#'.$case->id) : $step['description'],
                'date' => $date,
                // A date we can't read (e.g. "Received") is still shown as entered.
                'when' => $date ? $date->format('d M Y') : ($raw !== '' ? $raw : 'Date not recorded'),
            ];
        }
        usort($steps, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $steps;
    }

    /**
     * Case journey percentage (20/40/60/70/80/90/100): the highest milestone with evidence (dates, and payments
     * on the Financials tab), but never below the milestone of the case's status (as in the old CRM's flow).
     *
     * @param  Collection<int, CrmRecord>  $related  invoices/appointments linked to the case
     */
    public static function progressPercent(CrmRecord $case, Collection $related): int
    {
        return max(self::evidencePercent($case, $related), CaseStage::progressFloor($case));
    }

    /** The highest milestone the case's dates and payments show. */
    private static function evidencePercent(CrmRecord $case, Collection $related): int
    {
        $data = $case->data ?? [];
        $invoices = $related->where('module', 'invoices');
        $appointments = $related->where('module', 'appointments');
        $hasDate = fn (string $field) => self::isRealDate((string) ($data[$field] ?? ''));
        $saysPaid = fn ($value) => (bool) preg_match('/\bpaid\b/i', (string) $value) && ! preg_match('/\b(un|not)\s*paid\b/i', (string) $value);
        $amount = fn ($value) => (float) preg_replace('/[^0-9.]/', '', (string) $value);

        $paidToMe = $hasDate('expert_paid_date')
            || $saysPaid($data['expert_payment_status'] ?? '')
            || $invoices->contains(fn (CrmRecord $inv) => $saysPaid($inv->data['expert_payment_status'] ?? ''));
        if ($paidToMe) {
            return 100;
        }

        $paymentReceived = $invoices->contains(fn (CrmRecord $inv) => $inv->status === 'Paid' || $amount($inv->data['payments_received'] ?? '') > 0)
            || strcasecmp(trim((string) ($data['invoice_status'] ?? '')), 'Paid') === 0
            || $amount($data['payments_received'] ?? '') > 0;
        if ($paymentReceived) {
            return 90;
        }
        if ($hasDate('report_sent_to_ip')) {
            return 80;
        }
        if ($hasDate('report_received')) {
            return 70;
        }
        if (($data['appointment_status'] ?? null) === 'Attended'
            || $appointments->contains(fn (CrmRecord $a) => $a->status === 'Attended')) {
            return 60;
        }
        if (trim((string) ($data['appointment_date'] ?? '')) !== '' || $appointments->contains(fn (CrmRecord $a) => filled($a->data['starts_at'] ?? null))) {
            return 40;
        }

        return 20;
    }

    /** A value that reads as a calendar date (has a 4-digit year), so "1" or "Sent" don't count. */
    private static function isRealDate(string $value): bool
    {
        return (bool) preg_match('/\d{4}/', $value) && self::parseDate($value) !== null;
    }

    private static function parseDate(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '' || ! preg_match('/\d/', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
