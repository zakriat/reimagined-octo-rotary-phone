<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CrmRecord extends Model
{
    /** Modules staff can archive. Invoices stay put because they are financial records tied to Xero. */
    public const ARCHIVABLE = ['cases', 'contacts', 'diagnostics', 'rehab'];

    /** Linked records archived and restored together with their case. */
    public const ARCHIVED_WITH_CASE = ['diagnostics', 'rehab', 'appointments', 'reports'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'due_date' => 'date', 'archived_at' => 'datetime'];
    }

    /** Archived records are hidden everywhere unless a query asks for them with withArchived() / onlyArchived(). */
    protected static function booted(): void
    {
        static::addGlobalScope('notArchived', fn (Builder $q) => $q->whereNull($q->getModel()->qualifyColumn('archived_at')));
    }

    public function scopeWithArchived(Builder $q): Builder
    {
        return $q->withoutGlobalScope('notArchived');
    }

    public function scopeOnlyArchived(Builder $q): Builder
    {
        return $q->withoutGlobalScope('notArchived')->whereNotNull($q->getModel()->qualifyColumn('archived_at'));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** Changes whenever the record does, also when its "last updated" is kept (a firm rename). Starts with that time. */
    public function version(): string
    {
        return $this->updated_at?->timestamp.'-'.substr(md5(json_encode($this->data)), 0, 12);
    }

    public function archivedBy()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function parentCase()
    {
        return $this->belongsTo(self::class, 'case_id')->withArchived();
    }

    /** Next free reference such as DX1003, counting archived records so a number is never reused. */
    public static function nextReference(string $module, string $prefix, int $offset = 0, int $pad = 4): string
    {
        $n = $offset + static::withArchived()->where('module', $module)->count() + 1;
        do {
            $reference = $prefix.str_pad((string) $n++, $pad, '0', STR_PAD_LEFT);
        } while (static::withArchived()->where('reference', $reference)->exists());

        return $reference;
    }

    /** Case kind by reference prefix: MLD… = medical, RX… = rehab, DX… = diagnostic. */
    public const CASE_KINDS = ['MLD' => 'medical', 'RX' => 'rehab', 'DX' => 'diagnostic'];

    /** The first reference of each kind, used only when none exists yet. */
    private const FIRST_CASE_REFERENCE = ['RX' => 'RX0001', 'DX' => 'DX1001'];

    /**
     * Next MLD / RX / DX reference: one more than the highest number used so far in any record,
     * archived ones included (MLD250278 → MLD250279, RX0007 → RX0008), so a number is never reused.
     */
    public static function nextCaseReference(string $prefix): string
    {
        $prefix = strtoupper($prefix);
        $highest = null;
        $width = 0;
        foreach (static::withArchived()->where('reference', 'like', $prefix.'%')->pluck('reference') as $reference) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/i', (string) $reference, $m) && ($highest === null || (int) $m[1] > $highest)) {
                $highest = (int) $m[1];
                $width = strlen($m[1]);
            }
        }
        if ($highest === null) {
            return self::FIRST_CASE_REFERENCE[$prefix] ?? $prefix.now()->format('y').'0001';
        }
        do {
            $reference = $prefix.str_pad((string) ++$highest, $width, '0', STR_PAD_LEFT);
        } while (static::withArchived()->where('reference', $reference)->exists());

        return $reference;
    }

    /** The kind of case a reference belongs to, or null when it has none of the prefixes. */
    public static function caseKind(?string $reference): ?string
    {
        $reference = strtoupper(trim((string) $reference));
        foreach (self::CASE_KINDS as $prefix => $kind) {
            if (preg_match('/^'.$prefix.'\d/', $reference)) {
                return $kind;
            }
        }

        return null;
    }

    /** This record's case kind (medical, rehab or diagnostic), from its reference. */
    public function kind(): ?string
    {
        return self::caseKind($this->reference);
    }

    /** Where a dropdown's "Please specify" text is saved when "Other" is chosen. */
    public const OTHER_FIELDS = [
        'report_type' => 'report_type_other',
        'accident_type' => 'accident_type_other',
        'diag_list' => 'diag_list_other',
        'diagnostic_type' => 'diagnostic_type_other',
        'rehab_treatment_type' => 'rehab_treatment_other',
        'rehab_treatment' => 'rehab_treatment_other',
        'payment_terms' => 'payment_terms_other',
        'payment_method' => 'payment_method_other',
        'speciality' => 'speciality_other',
    ];

    /** A case document's type for display: the typed text instead of "Other" when one was given. */
    public static function documentType(object $doc): ?string
    {
        $type = $doc->category ?? null;
        $other = trim((string) ($doc->category_other ?? ''));

        return $type === 'Other' && $other !== '' ? $other : ($type ?: null);
    }

    /** A field's value for display: the typed text instead of "Other" when one was given. */
    public function shown(string $key, ?string $default = null): ?string
    {
        $value = $this->data[$key] ?? null;
        $other = trim((string) ($this->data[self::OTHER_FIELDS[$key] ?? $key.'_other'] ?? ''));

        if ($value === 'Other' && $other !== '') {
            return $other;
        }

        return filled($value) ? (string) $value : $default;
    }
}
