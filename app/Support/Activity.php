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
    /** Values longer than this are folded behind "Text changed · Show" in Activity History. */
    private const SHORT = 80;

    /** Long text is kept up to this many characters for each of before and after. */
    private const KEEP = 2000;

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
        'report_type' => 'Report type', 'report_type_other' => 'Report type (other)', 'expertise_required' => 'Report / expertise required', 'service_area_other' => 'Service area (other)', 'rehab_treatment' => 'Rehab treatment', 'diagnostic_type' => 'Diagnostic type', 'sessions' => 'Sessions',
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
        $changes = self::changes($module, $before, $submitted, $fields);

        return $changes ? self::summary($changes) : null;
    }

    /**
     * Each submitted field whose value changed: ['field' => label, 'old' => shown value, 'new' => shown value],
     * with 'long' => true added when either value is longer than SHORT (kept up to KEEP characters).
     *
     * @return list<array{field: string, old: string, new: string, long?: true}>
     */
    public static function changes(string $module, array $before, array $submitted, array $fields): array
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
            $oldShown = self::show($old, $type);
            $newShown = self::show($new, $type);
            $change = ['field' => self::field($module, $key), 'old' => self::keep($oldShown), 'new' => self::keep($newShown)];
            if (mb_strlen($oldShown) > self::SHORT || mb_strlen($newShown) > self::SHORT) {
                $change['long'] = true;
            }
            $changes[] = $change;
        }

        return $changes;
    }

    private static function keep(string $text): string
    {
        return mb_strlen($text) > self::KEEP ? mb_substr($text, 0, self::KEEP).'…' : $text;
    }

    /** One-line preview of a change: "IP reference: — → EX/AB/000105/1", or "Case notes: text changed". */
    public static function preview(array $change): string
    {
        return $change['field'].': '.(! empty($change['long']) ? 'text changed' : $change['old'].' → '.$change['new']);
    }

    /** The text entry for a list of changes: "Updated: Status New → Active · Case notes (changed)". */
    public static function summary(array $changes): string
    {
        return 'Updated: '.implode(' · ', array_map(
            fn (array $c) => ! empty($c['long']) ? $c['field'].' (changed)' : $c['field'].' '.$c['old'].' → '.$c['new'],
            $changes,
        ));
    }

    /** Entry kind, for its icon, colour and filter: created, updated, document, viewed, appointment, note, invoice, archived, restored or other. */
    public static function kind(string $action): string
    {
        return match (true) {
            str_starts_with($action, 'Archived') => 'archived',
            str_starts_with($action, 'Restored') => 'restored',
            str_starts_with($action, 'Viewed') || str_starts_with($action, 'Downloaded') => 'viewed',
            // Field changes go by how they start: their text can name any field ("Invoice amount", "Appointment", …).
            str_starts_with($action, 'Updated') || str_starts_with($action, 'Saved') => 'updated',
            str_starts_with($action, 'Created') || str_starts_with($action, 'Quick-created') => 'created',
            (bool) preg_match('/document|attachment/i', $action) => 'document',
            str_starts_with($action, 'Rescheduled') || str_starts_with($action, 'Booked') || stripos($action, 'appointment') !== false => 'appointment',
            str_starts_with($action, 'Added case note') => 'note',
            stripos($action, 'invoice') !== false || stripos($action, 'payment') !== false => 'invoice',
            default => 'other',
        };
    }

    /** Short title for an entry: "Updated 5 fields" for field changes, otherwise the entry itself. */
    public static function title(string $action, ?string $changes = null): string
    {
        $count = $changes ? count(json_decode($changes, true) ?: []) : 0;
        if (! $count && str_starts_with($action, 'Updated: ')) {
            $count = count(explode(' · ', substr($action, strlen('Updated: '))));
        }

        return $count ? 'Updated '.$count.' '.($count === 1 ? 'field' : 'fields') : self::reword($action);
    }

    /** Entries written by the earlier CRM version, before they named the document or listed the fields. */
    private static function reword(string $action): string
    {
        return match (true) {
            $action === 'Viewed document' => 'Viewed a document (name not recorded)',
            (bool) preg_match('/^Saved [a-z_]+$/', $action) => 'Saved (details not recorded)',
            default => $action,
        };
    }

    /** "Sana Malik" → "SM". */
    public static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    }

    /**
     * Activity History rows, newest first, grouped by day ("Today", "Yesterday", "12 Dec 2026"). The same action by the
     * same person repeated in a row on one day (e.g. viewing a document three times) shows once, with a count.
     *
     * @param  iterable<object{action: string, changes: ?string, name: ?string, created_at: string}>  $events  newest first
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public static function timeline(iterable $events): array
    {
        $days = [];
        $last = null;
        foreach ($events as $event) {
            $at = Carbon::parse($event->created_at);
            $day = $at->toDateString();
            $changes = $event->changes ? (json_decode($event->changes, true) ?: []) : [];
            $lines = [];
            $title = self::reword($event->action);
            if ($changes) {
                $title = 'Updated '.count($changes).' '.(count($changes) === 1 ? 'field' : 'fields');
            } elseif (str_starts_with($event->action, 'Updated: ')) {
                // Older entries saved before the changes column: one line per change.
                $title = 'Updated';
                $lines = explode(' · ', substr($event->action, strlen('Updated: ')));
            }
            $user = $event->name ?? 'System';
            if ($last && ! $changes && ! $lines && $last['day'] === $day && $last['item']['action'] === $event->action && $last['item']['user'] === $user) {
                $days[$day]['items'][$last['index']]['count']++;
                $days[$day]['items'][$last['index']]['first'] = $at;

                continue;
            }
            $days[$day] ??= ['label' => $at->isToday() ? 'Today' : ($at->isYesterday() ? 'Yesterday' : $at->format('j M Y')), 'items' => []];
            $item = ['action' => $event->action, 'title' => $title, 'kind' => self::kind($event->action), 'user' => $user,
                'at' => $at, 'first' => $at, 'count' => 1, 'changes' => $changes, 'lines' => $lines];
            $days[$day]['items'][] = $item;
            $last = ['day' => $day, 'index' => count($days[$day]['items']) - 1, 'item' => $item];
        }

        return array_values($days);
    }

    public static function field(string $module, string $key): string
    {
        if ($key === 'provider') {
            return ['rehab' => 'Rehab company', 'diagnostics' => 'Diagnostic company'][$module] ?? 'Provider';
        }
        if ($key === 'notes') {
            return $module === 'cases' ? 'Case history' : 'Case notes';
        }
        if ($module === 'cases' && in_array($key, ['stage', 'status'], true)) {
            // Staff see the stage as the case's Status (as in the old CRM); the status it sets is its group.
            return $key === 'stage' ? 'Status' : 'Status group';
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
