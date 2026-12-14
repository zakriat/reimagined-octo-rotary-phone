<?php

namespace App\Support;

use App\Models\CrmRecord;
use Carbon\Carbon;

/**
 * Wording for Activity History entries: "Created Rehab/RX RX0008", or
 * "Updated: Status New → Active · Rehab company Simply Therapy → Geo Therapy · Case notes (changed)".
 */
class Activity
{
    /** Text values longer than this are reported as "(changed)" instead of repeated. */
    private const SHORT = 80;

    private const MODULES = [
        'cases' => 'Medical case', 'rehab' => 'Rehab/RX', 'diagnostics' => 'Diagnostic', 'appointments' => 'Appointment',
        'invoices' => 'Invoice', 'reports' => 'Report', 'assignments' => 'Assignment', 'tasks' => 'Task',
    ];

    private const CONTACT_TYPES = [
        'Expert' => 'Medical expert', 'Solicitor' => 'Instructing party', 'Rehab Company' => 'Rehab company',
        'Diagnostic Company' => 'Diagnostic company',
    ];

    private const FIELDS = [
        'client_name' => 'Client name', 'ip_reference' => 'IP reference', 'medical_ref_no' => 'Medical ref no', 'date_of_birth' => 'Date of birth',
        'accident_date' => 'Accident date', 'instructing_party' => 'Instructing party', 'case_id' => 'Linked medical case', 'amount' => 'Invoice amount',
        'due_date' => 'Payment due', 'scheduled_at' => 'Diagnostic date', 'starts_at' => 'Appointment', 'client_email' => 'Client email',
        'report_type' => 'Report type', 'rehab_treatment' => 'Rehab treatment', 'diagnostic_type' => 'Diagnostic type', 'sessions' => 'Sessions',
        'past_medical_history' => 'Past medical history', 'gmc_number' => 'GMC number', 'sra_id' => 'SRA ID', 'postcode' => 'Postcode',
        'address_line_1' => 'Address line 1', 'address_line_2' => 'Address line 2', 'expert' => 'Medical expert', 'email' => 'Email',
    ];

    /** "Medical case", "Rehab/RX", "Instructing party", … */
    public static function label(string $module, array $data = []): string
    {
        if ($module === 'contacts') {
            return self::CONTACT_TYPES[$data['type'] ?? ''] ?? 'Contact';
        }

        return self::MODULES[$module] ?? ucfirst($module);
    }

    /** "Rehab/RX RX0002" or "Instructing party Harris & Co". */
    public static function name(CrmRecord $record): string
    {
        return self::label($record->module, $record->data ?? []).' '.($record->reference ?: $record->title);
    }

    public static function created(CrmRecord $record): string
    {
        return 'Created '.self::name($record);
    }

    /**
     * "Updated: …" listing each submitted field whose value changed, or null when nothing changed.
     *
     * @param  array<string, mixed>  $before  the record's data before the save (with 'amount' from amount_minor)
     * @param  array<string, mixed>  $submitted  the validated values that were saved
     * @param  array<string, string>  $fields  the module's field types (config crm.<module>.fields)
     */
    public static function updated(string $module, array $before, array $submitted, array $fields): ?string
    {
        $changes = [];
        foreach ($submitted as $key => $new) {
            if (! isset($fields[$key]) || $key === 'reference') {
                continue;
            }
            $type = $fields[$key];
            $old = $before[$key] ?? null;
            if (self::normalise($old, $type) === self::normalise($new, $type)) {
                continue;
            }
            $label = self::field($module, $key);
            $long = $type === 'textarea' || mb_strlen((string) self::show($old, $type)) > self::SHORT || mb_strlen((string) self::show($new, $type)) > self::SHORT;
            $changes[] = $long ? $label.' (changed)' : $label.' '.self::show($old, $type).' → '.self::show($new, $type);
        }

        return $changes ? 'Updated: '.implode(' · ', $changes) : null;
    }

    public static function field(string $module, string $key): string
    {
        if ($key === 'provider') {
            return ['rehab' => 'Rehab company', 'diagnostics' => 'Diagnostic company'][$module] ?? 'Provider';
        }
        if ($key === 'notes') {
            return $module === 'cases' ? 'Case history' : 'Case notes';
        }
        if (str_ends_with($key, '_other')) {
            return self::field($module, substr($key, 0, -6)).' (other)';
        }

        return self::FIELDS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    private static function normalise(mixed $value, string $type): string
    {
        if (is_array($value)) {
            return json_encode(array_values(array_filter($value, fn ($v) => $v !== null && $v !== '')));
        }
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if ($type === 'money' || ($type === 'number' && is_numeric($value))) {
            return (string) round((float) $value, 2);
        }
        if (in_array($type, ['date', 'datetime-local'], true) && strtotime($value)) {
            return date($type === 'date' ? 'Y-m-d' : 'Y-m-d H:i', strtotime($value));
        }

        return $value;
    }

    private static function show(mixed $value, string $type): string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, fn ($v) => $v !== null && $v !== ''));
        }
        $value = trim((string) $value);
        if ($value === '') {
            return '—';
        }
        if ($type === 'money' && is_numeric($value)) {
            return '£'.number_format((float) $value, 2);
        }
        if ($type === 'case' && is_numeric($value)) {
            return CrmRecord::withArchived()->whereKey((int) $value)->value('reference') ?? '#'.$value;
        }
        if ($type === 'date' && strtotime($value)) {
            return Carbon::parse($value)->format('d/m/Y');
        }
        if ($type === 'datetime-local' && strtotime($value)) {
            return Carbon::parse($value)->format('d/m/Y H:i');
        }

        return $value;
    }
}
