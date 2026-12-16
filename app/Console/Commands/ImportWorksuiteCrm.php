<?php

namespace App\Console\Commands;

use App\Models\CrmRecord;
use App\Support\KindRecords;
use App\Models\User;
use App\Services\Worksuite\FileArchive;
use App\Services\Worksuite\SqlDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Imports the old Worksuite-based CRM (phpMyAdmin .sql export + storage.zip / public.zip).
 *
 * The old data wins: a value from the old CRM replaces the value in this CRM. Fields the old CRM has no
 * value for keep what is here. Deleted old records are archived here. Safe to run again: records are
 * matched by reference (cases), legacy_id, or type + name (directories), and files are only copied once.
 * See docs/superpowers/specs/2026-12-14-worksuite-import-mapping.md.
 */
class ImportWorksuiteCrm extends Command
{
    protected $signature = 'crm:import-worksuite
        {sql : Path to the old CRM .sql export}
        {--storage-zip= : storage.zip from the old CRM (files under storage/app/public)}
        {--public-zip= : public.zip from the old CRM (files under public/user-uploads)}
        {--with-unlinked-files : Also add files found in a case folder that have no document record in the old CRM}
        {--dry-run : Show what would change, then roll everything back (no files are copied)}';

    protected $description = 'Import the old Worksuite CRM: old data replaces data here';

    private const SOURCE = 'worksuite';

    /** @var array<string, array{created: int, updated: int, archived: int, unchanged: int}> */
    private array $counts = [];

    /** @var list<string> */
    private array $issues = [];

    /** @var list<string> */
    private array $missingFiles = [];

    private int $filesCopied = 0;

    private int $adminId;

    private SqlDump $dump;

    private ?FileArchive $files = null;

    /** @var array<string, CrmRecord> "type|lower name" => contact */
    private array $contactsByName = [];

    /** @var array<string, CrmRecord> legacy_id => contact */
    private array $contactsByLegacy = [];

    /** @var array<int, string> contact id => the old legacy_id that updated it in this run */
    private array $contactClaimedBy = [];

    // ------------------------------------------------------------------ value helpers

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function date(?string $value): ?string
    {
        $value = $this->clean($value);
        if (! $value || preg_match('/^0{4}|^0001|^0024/', $value)) {
            return null;
        }
        $ts = strtotime($value);

        return $ts ? date('Y-m-d', $ts) : null;
    }

    private function email(?string $value, string $where): ?string
    {
        $value = $this->clean($value);
        if ($value === null) {
            return null;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->issues[] = "{$where}: \"{$value}\" is not a valid email, so it was left out.";

            return null;
        }

        return $value;
    }

    private function money(?string $value): ?string
    {
        return is_numeric($value) && (float) $value != 0.0 ? number_format((float) $value, 2, '.', '') : null;
    }

    private function humanise(?string $code): ?string
    {
        $code = $this->clean($code);

        return $code === null ? null : ucwords(str_replace('_', ' ', $code));
    }

    /** @return mixed The decoded JSON (decoding twice when the old CRM stored JSON inside a JSON string). */
    private function json(?string $value): mixed
    {
        $value = $this->clean($value);
        if ($value === null) {
            return null;
        }
        $decoded = json_decode($value, true);
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }

        return $decoded;
    }

    /**
     * A dropdown value and its "Please specify" text from an old code and custom text.
     * A custom text that is on the list is saved as that item, not as Other.
     *
     * @param  list<string>  $options
     * @param  array<string, string>  $aliases  old code => list item
     * @return array{0: ?string, 1: ?string} [value, other text]
     */
    private function pick(?string $code, ?string $custom, array $options, array $aliases = []): array
    {
        $code = $this->clean($code);
        $custom = $this->clean($custom);
        $find = function (?string $text) use ($options): ?string {
            if ($text === null) {
                return null;
            }
            foreach ($options as $opt) {
                if (strcasecmp($opt, $text) === 0) {
                    return $opt;
                }
            }

            return null;
        };

        if ($code === null || strtolower($code) === 'other') {
            if ($custom === null) {
                return [$code === null ? null : 'Other', null];
            }

            return ($hit = $find($custom)) ? [$hit, null] : ['Other', $custom];
        }
        $listed = $aliases[strtolower($code)] ?? $find($code) ?? $find($this->humanise($code));
        if ($listed) {
            return [$listed, null];
        }

        // Not on the new list: keep the old value as the "Please specify" text.
        return ['Other', $custom ?? $this->humanise($code)];
    }

    private function duration(?string $minutes): ?string
    {
        if (! is_numeric($minutes) || (int) $minutes <= 0) {
            return null;
        }

        return match ((int) $minutes) {
            30 => '0.5 hour', 60 => '1 hour', 90 => '1.5 hours', 120 => '2 hours', 180 => '3 hours',
            default => ((int) $minutes).' minutes',
        };
    }

    private function count(string $entity, string $what): void
    {
        $this->counts[$entity] ??= ['created' => 0, 'updated' => 0, 'archived' => 0, 'unchanged' => 0];
        $this->counts[$entity][$what]++;
    }

    /** The old data wins: every non-empty incoming value replaces the value here. */
    private function overwrite(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $existing[$key] = $value;
            }
        }

        return $existing;
    }

    /** Save a record created or changed by the import and count it. */
    private function saveRecord(CrmRecord $record, string $entity): void
    {
        $isNew = ! $record->exists;
        $wasArchived = $record->exists && $record->getOriginal('archived_at') !== null && $record->archived_at === null;
        if (! $isNew && ! $record->isDirty()) {
            $this->count($entity, 'unchanged');

            return;
        }
        $record->save();
        $this->count($entity, $isNew ? 'created' : 'updated');
        if ($wasArchived) {
            $this->issues[] = "{$entity} ".($record->reference ?: $record->title).' was archived here but is live in the old CRM, so it was restored.';
        }
    }

    // ------------------------------------------------------------------ command

    public function handle(): int
    {
        $admin = User::where('role', 'admin')->where('active', true)->orderBy('id')->first() ?? User::orderBy('id')->first();
        if (! $admin) {
            $this->error('Create an administrator first (php artisan crm:create-admin): imported notes and documents are attributed to them.');

            return self::FAILURE;
        }
        $this->adminId = $admin->id;

        $this->dump = new SqlDump($this->argument('sql'));
        foreach (['projects', 'case_documents', 'case_notes', 'instructing_parties', 'medical_experts', 'document_types'] as $table) {
            if (! $this->dump->hasTable($table)) {
                $this->error("This does not look like the Worksuite CRM export: table {$table} is missing.");

                return self::FAILURE;
            }
        }

        if ($this->option('storage-zip') || $this->option('public-zip')) {
            $this->files = new FileArchive;
            if ($zip = $this->option('storage-zip')) {
                $this->files->add($zip, ['storage/app/public/', 'storage/app/']);
            }
            if ($zip = $this->option('public-zip')) {
                $this->files->add($zip, ['public/user-uploads/', 'public/']);
            }
        } else {
            $this->warn('No --storage-zip or --public-zip given: document records are imported, files are not copied.');
        }

        DB::beginTransaction();
        try {
            $this->import();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $this->option('dry-run') ? DB::rollBack() : DB::commit();

        $this->report();

        return self::SUCCESS;
    }

    private function report(): void
    {
        $this->table(['Imported', 'Created', 'Updated', 'Archived', 'Unchanged'],
            collect($this->counts)->map(fn ($c, $k) => [$k, $c['created'], $c['updated'], $c['archived'], $c['unchanged']])->values()->all());
        $this->line(($this->option('dry-run') ? 'Files that would be copied: ' : 'Files copied: ').$this->filesCopied);

        if ($this->missingFiles) {
            $this->newLine();
            $this->warn(count($this->missingFiles).' file(s) are in the old database but not in the zips (record imported, no file):');
            foreach ($this->missingFiles as $path) {
                $this->line(' - '.$path);
            }
        }
        if ($this->issues) {
            $this->newLine();
            $this->warn(count($this->issues).' thing(s) to check:');
            foreach ($this->issues as $issue) {
                $this->line(' - '.$issue);
            }
        }
        if ($this->option('dry-run')) {
            $this->newLine();
            $this->warn('Dry run: nothing was saved and no files were copied.');
        }
    }

    private function import(): void
    {
        $this->loadContacts();
        $names = $this->importDirectories();

        $docTypes = collect($this->dump->rows('document_types'))->pluck('name', 'id')->all();
        $live = [];
        foreach ($this->dump->rows('projects') as $p) {
            if ($this->clean($p['deleted_at'] ?? null)) {
                $this->archiveDeletedCase($p);

                continue;
            }
            if (! $this->clean($p['our_ref'] ?? null)) {
                $this->issues[] = "Old case #{$p['id']} ({$p['client_name']}) has no reference, so it was skipped.";

                continue;
            }
            $case = $this->importCase($p, $names);
            if (! $case) {
                continue;
            }
            $live[$p['id']] = $case;
            $this->importRehab($p, $case, $names);
            $this->importDiagnostic($p, $case, $names);
            $this->importAppointment($p, $case);
        }

        $this->importNotes($live);
        $this->importDocuments($live, $docTypes);
        // RX/DX cases imported for the first time become Rehab/RX and Diagnostic records, like in the old CRM.
        foreach ($live as $pid => $record) {
            if ($record->module === 'cases' && KindRecords::moduleFor($record->reference)) {
                $live[$pid] = KindRecords::convert($record);
                $this->issues[] = "{$live[$pid]->reference} was made a {$live[$pid]->module} record (RX/DX are not medical cases).";
            }
        }
        $this->reportExtras($live);
    }

    // ------------------------------------------------------------------ directories

    private function loadContacts(): void
    {
        foreach (CrmRecord::withArchived()->where('module', 'contacts')->get() as $c) {
            $type = $c->data['type'] ?? '';
            $this->contactsByName[$type.'|'.mb_strtolower(trim((string) ($c->data['name'] ?? $c->title)))] ??= $c;
            if (! empty($c->data['legacy_id']) && ($c->data['legacy_source'] ?? null) === self::SOURCE) {
                $this->contactsByLegacy[$c->data['legacy_id']] = $c;
            }
        }
    }

    /** @param  list<string>  $altNames  other names the contact may already have here (e.g. without the title) */
    private function upsertContact(string $type, string $legacyId, string $name, array $data, bool $deleted, array $altNames = []): ?CrmRecord
    {
        $existing = $this->contactsByLegacy[$legacyId] ?? null;
        foreach (array_merge([$name], $altNames) as $candidate) {
            $existing ??= $this->contactsByName[$type.'|'.mb_strtolower(trim($candidate))] ?? null;
        }

        if ($deleted) {
            if ($existing && ! $existing->isArchived()) {
                $existing->forceFill(['archived_at' => now(), 'archived_by' => $this->adminId])->save();
                $this->count('contacts', 'archived');
            }

            return $existing;
        }

        // The old CRM has a few entries with the same name twice: the first one fills the contact, the rest join it.
        if ($existing && isset($this->contactClaimedBy[$existing->id]) && $this->contactClaimedBy[$existing->id] !== $legacyId) {
            $this->contactsByLegacy[$legacyId] = $existing;
            $this->count('contacts', 'unchanged');

            return $existing;
        }

        $record = $existing ?? new CrmRecord(['module' => 'contacts', 'created_by' => $this->adminId]);
        $incoming = array_merge($data, ['name' => $name, 'type' => $type, 'legacy_source' => self::SOURCE, 'legacy_id' => $legacyId]);
        $record->data = $this->overwrite($record->data ?? [], $incoming);
        $record->title = mb_substr($name, 0, 255);
        if ($record->isArchived()) {
            $record->archived_at = null;
            $record->archived_by = null;
        }
        $this->saveRecord($record, 'contacts');
        $this->contactClaimedBy[$record->id] = $legacyId;
        $this->contactsByLegacy[$legacyId] = $record;
        $this->contactsByName[$type.'|'.mb_strtolower($name)] = $record;

        return $record;
    }

    /** @return array{ip: array<string, array>, expert: array<string, string>, rehab: array<string, array>, diag: array<string, array>} */
    private function importDirectories(): array
    {
        $names = ['ip' => [], 'expert' => [], 'rehab' => [], 'diag' => []];

        foreach ($this->dump->rows('instructing_parties') as $ip) {
            $name = $this->clean($ip['name']) ?? 'Instructing party '.$ip['id'];
            $names['ip'][$ip['id']] = ['name' => $name, 'email' => $this->clean($ip['email'])];
            $this->upsertContact('Solicitor', 'ip-'.$ip['id'], $name, [
                'contact_person' => $this->clean($ip['contact_person']),
                'email' => $this->email($ip['email'], "Instructing party {$name}"),
                'phone' => $this->clean($ip['phone']),
                'address' => $this->clean($ip['address']),
                'sra_id' => $this->clean($ip['reference_number']),
                'active' => ($ip['is_active'] ?? '1') === '1' ? 'Yes' : 'No',
            ], false);
        }

        $complianceLabels = ['ico' => 'ICO', 'indemnity_insurance' => 'Indemnity Insurance', 'gmc_check' => 'GMC Check', 'cv' => 'CV',
            'consulting_room_pictures' => 'Consulting Room Pictures', 'sample_medical_report' => 'Sample Medical Report', 'agreement' => 'Agreement'];
        $specialityAliases = ['orthopaedic_surgeon' => 'Orthopaedic Surgeon', 'psychiatrist' => 'Consultant Psychiatrist', 'psychiatric' => 'Consultant Psychiatrist',
            'general_practitioners' => 'General Practitioner', 'neurologist' => 'Consultant Neurologist', 'ent' => 'ENT Specialist',
            'plastic_surgeon' => 'Plastic Surgeon', 'radiologist' => 'Radiologist'];
        foreach ($this->dump->rows('medical_experts') as $ex) {
            $bare = $this->clean($ex['name']) ?? 'Expert '.$ex['id'];
            $title = $this->clean($ex['title']);
            $name = trim(($title ? $title.' ' : '').$bare);
            $names['expert'][$ex['id']] = $name;
            [$speciality, $specialityOther] = $this->pick($ex['specialization'], $ex['custom_specialization'], config('crm_lists.specialisations'), $specialityAliases);
            // Two formats: ["ico", "gmc_check"], or {"ico": {"enabled": true, "documents": [{"filename", "original_name"}]}}.
            $raw = (array) ($this->json($ex['compliance_checks']) ?? []);
            $checkCodes = [];
            $originalNames = [];
            foreach ($raw as $key => $value) {
                if (is_array($value)) {
                    if ($value['enabled'] ?? true) {
                        $checkCodes[] = (string) $key;
                    }
                    foreach ((array) ($value['documents'] ?? []) as $doc) {
                        if (! empty($doc['filename'])) {
                            $originalNames[$doc['filename']] = $doc['original_name'] ?? $doc['filename'];
                        }
                    }
                } elseif (is_string($value)) {
                    $checkCodes[] = $value;
                }
            }
            $checks = collect($checkCodes)->map(fn ($c) => $complianceLabels[strtolower($c)] ?? $this->humanise($c))->filter()->unique()->values()->all();

            $contact = $this->upsertContact('Expert', 'expert-'.$ex['id'], $name, [
                'salutation' => in_array($title, ['Dr', 'Mr', 'Miss', 'Mrs', 'Ms', 'Prof', 'Professor'], true) ? $title : ($title ? 'Other' : null),
                'speciality' => $speciality,
                'speciality_other' => $specialityOther,
                'qualifications' => $this->clean($ex['qualifications']),
                'email' => $this->email($ex['email'], "Expert {$name}"),
                'phone' => $this->clean($ex['phone']),
                'mobile' => $this->clean($ex['mobile']),
                'secretary_email' => $this->email($ex['secretary_email'], "Expert {$name} secretary"),
                'secretary_phone' => $this->clean($ex['secretary_phone']),
                'secretary_mobile' => $this->clean($ex['secretary_mobile']),
                'address' => $this->clean($ex['address']),
                'practice_name' => $this->clean($ex['practice_name']),
                'gmc_number' => $this->clean($ex['gmc_number']),
                'areas_of_expertise' => $this->clean($ex['areas_of_expertise']),
                'standard_rate' => $this->money($ex['standard_rate']),
                'urgent_rate' => $this->money($ex['urgent_rate']),
                'court_rate' => $this->money($ex['court_rate']),
                'compliance_checks' => $checks ?: null,
                'active' => ($ex['is_active'] ?? '1') === '1' ? 'Yes' : 'No',
                'notes' => $this->clean($ex['notes']),
            ], false, [$bare]);
            if ($contact) {
                $this->importExpertFiles($contact, (string) $ex['id'], $complianceLabels, $originalNames);
            }
        }

        foreach (['rehab_instructing_parties' => ['Rehab Company', 'rehab', 'rehab-co-', 'supported_treatment_types'],
            'diagnostic_companies' => ['Diagnostic Company', 'diag', 'diag-co-', 'supported_diagnostic_types']] as $table => [$type, $key, $prefix, $supported]) {
            if (! $this->dump->hasTable($table)) {
                continue;
            }
            foreach ($this->dump->rows($table) as $co) {
                $name = $this->clean($co['party_name']) ?? $type.' '.$co['id'];
                $names[$key][$co['id']] = ['name' => $name, 'row' => $co];
                [$terms, $termsOther] = $this->pick($co['payment_terms'] ?? null, null,
                    ['Net 7 days', 'Net 14 days', 'Net 30 days', 'Net 60 days', 'Net 90 days', 'Due on Receipt', 'Other']);
                [$method, $methodOther] = $this->pick($co['preferred_payment_method'] ?? null, null,
                    ['Bank Transfer (BACS)', 'Cheque', 'Card', 'Direct Debit', 'Other'], ['bank_transfer' => 'Bank Transfer (BACS)', 'bacs' => 'Bank Transfer (BACS)', 'direct_debit' => 'Direct Debit']);
                $list = fn (?string $v) => ($d = $this->json($v)) && is_array($d) ? array_values(array_filter(array_map(fn ($x) => is_string($x) ? $this->humanise($x) : null, $d))) : null;
                $this->upsertContact($type, $prefix.$co['id'], $name, [
                    'contact_person' => $this->clean($co['contact_person']),
                    'email' => $this->email($co['email'], "{$type} {$name}"),
                    'phone' => $this->clean($co['phone']),
                    'address' => $this->clean($co['address']),
                    'postcode' => $this->clean($co['postcode']),
                    'billing_address' => $this->clean($co['billing_address'] ?? null),
                    'payment_terms' => $terms,
                    'payment_terms_other' => $termsOther,
                    'payment_method' => $method,
                    'payment_method_other' => $methodOther,
                    'invoice_contact' => $this->clean($co['invoice_contact'] ?? null),
                    'document_types' => $list($co['required_document_types'] ?? null) ?: null,
                    'document_preferences' => $this->clean($co['document_preferences'] ?? null),
                    'communication_preferences' => $this->clean($co['communication_preferences'] ?? null),
                    'treatment_types' => $list($co[$supported] ?? null) ?: null,
                    'specializations' => $this->clean($co['specializations'] ?? null),
                    'service_areas' => $this->clean($co['service_areas'] ?? null),
                    'speciality' => $type === 'Rehab Company' ? 'Rehabilitation' : 'Diagnostics',
                    'active' => ($co['status'] ?? 'active') === 'active' ? 'Yes' : 'No',
                ], $this->clean($co['deleted_at'] ?? null) !== null);
            }
        }

        return $names;
    }

    /** Compliance files from expert-documents/{old id}/, e.g. cv_1765536411_xxx.pdf, as the expert's documents. */
    /** @param  array<string, string>  $originalNames  stored file name => name it was uploaded with */
    private function importExpertFiles(CrmRecord $contact, string $oldId, array $labels, array $originalNames = []): void
    {
        if (! $this->files) {
            return;
        }
        $docs = $contact->data['compliance_documents'] ?? [];
        $known = array_column($docs, 'path');
        $changed = false;
        foreach ($this->files->filesUnder('expert-documents/'.$oldId) as $stored) {
            $target = 'contact-documents/worksuite/expert-'.$oldId.'/'.basename($stored);
            if (in_array($target, $known, true)) {
                continue;
            }
            $prefix = preg_match('/^([a-z_]+?)_\d{9,}/', basename($stored), $m) ? $m[1] : null;
            $this->copyFile($stored, $target);
            $docs[] = ['name' => $originalNames[basename($stored)] ?? basename($stored), 'path' => $target, 'check' => $prefix ? ($labels[$prefix] ?? $this->humanise($prefix)) : null];
            $changed = true;
        }
        if ($changed) {
            $contact->data = array_merge($contact->data ?? [], ['compliance_documents' => $docs]);
            $contact->save();
        }
    }

    // ------------------------------------------------------------------ cases

    private function archiveDeletedCase(array $p): void
    {
        $ref = $this->clean($p['our_ref'] ?? null);
        $case = $ref ? CrmRecord::whereIn('module', ['cases', 'rehab', 'diagnostics'])->where('reference', $ref)->first() : null;
        if (! $case) {
            return;
        }
        $now = now()->startOfSecond();
        $case->forceFill(['archived_at' => $now, 'archived_by' => $this->adminId])->save();
        CrmRecord::where('case_id', $case->id)->whereIn('module', CrmRecord::ARCHIVED_WITH_CASE)
            ->update(['archived_at' => $now, 'archived_by' => $this->adminId]);
        $this->count('cases', 'archived');
        $this->issues[] = "Case {$ref} ({$p['client_name']}) is deleted in the old CRM, so it was archived here.";
    }

    private function importCase(array $p, array $names): ?CrmRecord
    {
        $ref = $this->clean($p['our_ref']);
        $extra = (array) ($this->json($p['extra_data'] ?? null) ?? []);
        $ip = $names['ip'][$p['instructing_party_id'] ?? ''] ?? ($names['ip'][$extra['instructing_party_id'] ?? ''] ?? null);
        $caseType = $p['case_type'] ?? 'medical_case';

        [$accident, $accidentOther] = $this->pick($p['accident_type'], $p['custom_accident_type'], config('crm_lists.accident_types'), [
            'rta' => 'RTA (Road Traffic Accident)', 'injury_at_work' => 'Injury at Work', 'pedestrian_accident' => 'Pedestrian Accident',
        ]);
        [$report, $reportOther] = $this->pick($p['report_type'] ?: $p['reporttype_dia'] ?? null, $p['custom_report_type'], config('crm_lists.report_types'), [
            'psychiatric' => 'Psychiatrist', 'general_practitioners' => 'General Practitioners (GPs)', 'gp' => 'General Practitioners (GPs)',
        ]);

        $reportText = mb_strtolower(($report ?? '').' '.($reportOther ?? ''));
        $serviceArea = match ($caseType) {
            'rehab_rx' => 'Rehabilitation',
            'diagnostic' => 'Diagnostics',
            default => preg_match('/psych/', $reportText) ? 'Psychology / psychiatry' : 'Medical report',
        };
        $negligence = preg_match('/negligence|malpractice/', mb_strtolower(($accident ?? '').' '.($accidentOther ?? '').' '.$reportText));

        $status = match ($p['case_status'] ?? 'new') {
            'instructions_sent' => 'Active',
            'appointment_scheduled', 'appointment_completed', 'report_received', 'amendment_requested' => 'Awaiting report',
            'report_sent', 'completed' => 'Completed',
            'cancelled' => 'Archived',
            default => 'New',
        };

        $apptDate = $this->date($p['appointment_date'] ?? null);
        $apptTime = (($t = $this->clean($p['appointment_time'] ?? null)) && preg_match('/^(\d{1,2}):(\d{2})/', $t, $hm) ? sprintf('%02d:%s', $hm[1], $hm[2]) : null)
            ?? (($t = $this->clean($p['appointment_date'] ?? null)) && strlen($t) > 10 && substr($t, 11, 5) !== '00:00' ? substr($t, 11, 5) : null);
        [$rehabTreatment, $rehabTreatmentOther] = $this->rehabTreatment($p);
        [$diagList, $diagListOther] = $this->diagnosticList($p);
        $rehabCo = $names['rehab'][$p['rehab_instructing_party_id'] ?? ''] ?? null;
        $diagCo = $names['diag'][$p['diagnostic_company_id'] ?? ''] ?? null;
        $clientName = $this->clean($p['client_name']) ?? $ref;

        $data = [
            'reference' => $ref,
            'ip_reference' => $this->clean($p['ip_reference_no']),
            'medical_ref_no' => $this->clean($p['medical_ref_no']),
            'previous_reference' => $this->clean($p['previous_reference']),
            'client_title' => $this->clean($p['titles'] ?? null),
            'client_name' => $clientName,
            'client_profession' => $this->clean($p['client_profession']),
            'date_of_birth' => $this->date($p['client_dob']),
            'address' => $this->clean($p['address_line_1']) ?? $this->clean($p['client_address']),
            'address_line_2' => $this->clean($p['address_line_2']),
            'city' => $this->clean($p['city']),
            'county' => $this->clean($p['county']),
            'postcode' => $this->clean($p['postcode']),
            'phone' => $this->clean($p['client_mobile']),
            'landline' => $this->clean($p['client_landline']),
            'client_email' => $this->email($p['client_email'], "Case {$ref} client email"),
            'instructing_party' => $ip['name'] ?? null,
            'party_type' => $ip ? 'Solicitor' : null,
            'file_handler' => $this->clean($extra['file_handler'] ?? null),
            'file_handler_email' => $this->email($p['file_handler_email'] ?: ($extra['file_handler_email'] ?? null), "Case {$ref} file handler email"),
            'accident_date' => $this->date($p['accident_date']),
            'accident_type' => $accident,
            'accident_type_other' => $accidentOther,
            'report_type' => $report,
            'report_type_other' => $reportOther,
            'service_area' => $serviceArea,
            'case_type' => $negligence ? 'Clinical negligence' : 'Personal injury',
            'status' => $status,
            'notes' => $this->clean($p['case_history']),
            'past_medical_history' => $this->clean($p['previous_accident_history']),
            'expert' => $this->clean($p['expert_name']),
            'instructions_received' => $this->date($p['instructions_received_date']),
            'instructions_sent' => $this->date($p['instructions_sent_date']),
            'expert_instructions_sent' => $this->date($p['instructions_sent_date']),
            'appointment_date' => $apptDate,
            'appointment_time' => $apptDate ? $apptTime : null,
            'appointment_status' => $this->clean($p['appointment_status']),
            'appointment_duration' => $apptDate ? $this->duration($p['appointment_duration']) : null,
            // The venue list has no Other box: a value not on it is kept as text and shown as "previously recorded".
            'venue_type' => $this->humanise($p['venue_type']),
            'venue_name' => $this->clean($p['venue_name']),
            'venue' => $this->clean($p['venue_name']),
            'venue_phone' => $this->clean($p['venue_phone']),
            'venue_address' => $this->clean($p['venue_address']),
            'expert_special_instructions' => $this->clean($p['special_instructions']),
            'expert_document_type' => $this->clean($p['custom_document_name']),
            'report_received' => $this->date($p['report_received_date']),
            'report_sent_to_ip' => $this->date($p['report_sent_to_instructing_party_date']),
            'report_sent_to_expert' => $this->date($p['report_sent_to_expert_date']),
            'report_return_reason' => $this->clean($p['report_return_reason']),
            'post_report_type' => match ($p['filling_type'] ?? null) {
                'amended' => 'Amended', 'addendum' => 'Addendum', 'part_35' => 'Part 35', 'joint_report' => 'Joint Report', default => null,
            },
            'post_report_type_date' => $this->date($p['filling_type_date']),
            'amendment_requested' => $this->date($p['amendment_requested_date']),
            'amendment_sent_to_me' => $this->date($p['amendment_sent_to_me_date']),
            'amended_report_sent_to_ip' => $this->date($p['amended_report_sent_date']),
            'addendum_received' => $this->date($p['addendum_received_date']),
            'addendum_sent_to_me' => $this->date($p['addendum_sent_to_me_date']),
            'addendum_response_received' => $this->date($p['addendum_response_received_date']),
            'addendum_response_sent_to_ip' => $this->date($p['addendum_response_sent_date']),
            'expert_fee' => $this->money($p['expert_invoice_amount']),
            'expert_payment_due' => $this->date($p['expert_payment_due']),
            'expert_paid_date' => $this->date($p['expert_payment_date']),
            'fee_ex_vat' => $this->money($p['ip_invoice_amount']),
            'invoice_due_date' => $this->date($p['ip_payment_due']),
            'invoice_date' => $this->date($p['invoice_sent_date']),
            'last_payment_date' => $this->date($p['payment_received_date']),
            'invoice_status' => ($p['invoice_paid'] ?? 'no') === 'yes' ? 'Paid' : null,
            // Rehabilitation
            'rehab_company' => $rehabCo['name'] ?? $this->clean($p['rehab_treatment_company']),
            'rehab_source_type' => match ($p['rehab_type'] ?? null) { 'rehab_from_ml' => 'ml', 'rehab_from_ip' => 'ip', default => null },
            'rehab_treatment_type' => $rehabTreatment,
            'rehab_treatment_other' => $rehabTreatmentOther,
            'rehab_sessions' => is_numeric($p['number_of_sessions'] ?? null) ? (int) $p['number_of_sessions'] : null,
            'rehab_instruction_date' => $this->date($p['rehab_date_of_instruction']),
            'rehab_party_name' => $this->clean($p['rehab_ml_party_name']),
            'rehab_contact_person' => $this->clean($p['rehab_ml_contact_person']),
            'rehab_email' => $this->email($p['rehab_ml_email'], "Case {$ref} rehab email"),
            'rehab_phone' => $this->clean($p['rehab_ml_phone']),
            'rehab_address' => $this->clean($p['rehab_ml_address']),
            'rehab_postcode' => $this->clean($p['rehab_ml_postcode']),
            'rehab_report_received' => $this->date($p['rehab_ml_report_received']),
            'rehab_report_sent' => $this->date($p['rehab_ml_report_sent']),
            'rehab_ip_report_received' => $this->date($p['rehab_ip_report_received']),
            'rehab_ip_report_sent' => $this->date($p['rehab_ip_report_sent']),
            // Diagnostics
            'diag_company' => $diagCo['name'] ?? $this->clean($p['diagnostic_company']),
            'diag_source_type' => match ($p['diagnosis_type'] ?? null) { 'diagnose_from_ml' => 'ml', 'diagnose_from_ip' => 'ip', default => null },
            'diag_list' => $diagList,
            'diag_list_other' => $diagListOther,
            'diag_party_name' => $this->clean($p['diagnosis_ml_party_name']),
            'diag_contact_person' => $this->clean($p['diagnosis_ml_contact_person']),
            'diag_email' => $this->email($p['diagnosis_ml_email'], "Case {$ref} diagnostics email"),
            'diag_phone' => $this->clean($p['diagnosis_ml_phone']),
            'diag_address' => $this->clean($p['diagnosis_ml_address']),
            'diag_postcode' => $this->clean($p['diagnosis_ml_postcode']),
            'diag_report_received' => $this->date($p['diagnosis_ml_report_received']),
            'diag_report_sent' => $this->date($p['diagnosis_ml_report_sent']),
            'diag_ip_report_received' => $this->date($p['diagnosis_ip_report_received']),
            'diag_ip_report_sent' => $this->date($p['diagnosis_ip_report_sent']),
            'legacy_source' => self::SOURCE,
            'legacy_id' => 'case-'.$p['id'],
        ];

        foreach (['reschedule', 'reexamination'] as $kind) {
            if ($this->clean($p[$kind.'_appointment_date'] ?? null) || $this->clean($p[$kind.'_expert_name'] ?? null)) {
                $this->issues[] = "Case {$ref} has a {$kind} appointment in the old CRM; add it to the case by hand (the importer does not map these yet).";
            }
        }

        $record = CrmRecord::withArchived()->where('reference', $ref)->first();
        if ($record && $record->module !== 'cases' && $record->module === KindRecords::moduleFor($ref)) {
            // Already a Rehab/RX or Diagnostic record (converted on an earlier run): the old data goes onto it.
            $record->data = KindRecords::fill($this->overwrite($record->data ?? [], $data), $record->module);
            $record->title = mb_substr($clientName, 0, 255);
            $record->status = KindRecords::status($status);
            $record->data = array_merge($record->data, ['status' => $record->status]);
            if (($created = $this->clean($p['created_at'] ?? null)) && $record->created_at?->format('Y-m-d H:i:s') !== $created) {
                $record->created_at = $created;
            }
            if ($record->isArchived() && $status !== 'Archived') {
                $record->archived_at = null;
                $record->archived_by = null;
            }
            $this->saveRecord($record, $record->module);

            return $record;
        }
        if ($record && $record->module !== 'cases') {
            $this->issues[] = "Case {$ref} skipped: that reference is used by a {$record->module} record here.";

            return null;
        }
        $record ??= new CrmRecord(['module' => 'cases', 'reference' => $ref, 'created_by' => $this->adminId, 'created_at' => $p['created_at'] ?: now()]);
        $record->data = $this->overwrite($record->data ?? [], $data);
        $record->title = mb_substr($clientName, 0, 255);
        $record->status = $status;
        // The date the case was created in the old CRM (shown in the Rehab/RX and Diagnostics lists).
        if (($created = $this->clean($p['created_at'] ?? null)) && $record->created_at?->format('Y-m-d H:i:s') !== $created) {
            $record->created_at = $created;
        }
        if ($record->isArchived() && $status !== 'Archived') {
            $record->archived_at = null;
            $record->archived_by = null;
        }
        $this->saveRecord($record, 'cases');

        return $record;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function rehabTreatment(array $p): array
    {
        $code = $this->clean($p['rehab_treatment'] ?? null) ?? $this->clean($p['rehab_case_treatment'] ?? null) ?? $this->clean($p['rehab_type_mc'] ?? null);

        return $this->pick($code, $p['custom_rehab_treatment'] ?? null, config('crm.rehab.options'), [
            'cbt' => 'CBT (Cognitive Behavioural Therapy)', 'emdr' => 'EMDR (Eye Movement Desensitisation and Reprocessing)',
            'physiotherapy' => 'Physiotherapy / Physical Therapy', 'occupational_therapy' => 'Occupational Therapy (OT)',
            'speech_therapy' => 'Speech & Language Therapy', 'hydrotherapy' => 'Hydrotherapy / Aquatic Therapy',
            'psychological_therapy' => 'Psychological / Counselling / Psychotherapy', 'counselling' => 'Psychological / Counselling / Psychotherapy',
            'cognitive_therapy' => 'Neurorehabilitation / Cognitive Rehabilitation', 'dietitian' => 'Nutritional / Dietetic Rehabilitation',
            'pain_management' => 'Pain Management Rehabilitation',
        ]);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function diagnosticList(array $p): array
    {
        return $this->pick($p['list_of_diagnostics'] ?? null, null, config('crm.diagnostics.options'), [
            'x_ray' => 'X-Ray', 'xray' => 'X-Ray', 'mri' => 'MRI (Magnetic Resonance Imaging)', 'mri_scan' => 'MRI (Magnetic Resonance Imaging)',
            'ct' => 'CT Scan (Computed Tomography)', 'ct_scan' => 'CT Scan (Computed Tomography)', 'ultrasound' => 'Ultrasound Scan',
            'dexa' => 'DEXA / Bone Density Scan', 'dexa_scan' => 'DEXA / Bone Density Scan', 'emg' => 'Electromyography (EMG)',
            'ncs' => 'Nerve Conduction Studies (NCS)', 'hearing_test' => 'Hearing Tests',
        ]);
    }

    /** Client details shared by the rehab and diagnostic referral of a case. */
    private function referralClient(array $p, CrmRecord $case): array
    {
        $d = $case->data ?? [];

        return [
            'case_id' => $case->id,
            'client_name' => $d['client_name'] ?? $case->title,
            'title' => $this->clean($p['titles'] ?? null),
            'date_of_birth' => $this->date($p['client_dob']),
            'medical_ref_no' => $this->clean($p['medical_ref_no']),
            'ip_reference' => $this->clean($p['ip_reference_no']),
            'landline' => $this->clean($p['client_landline']),
            'mobile' => $this->clean($p['client_mobile']),
            'client_email' => $d['client_email'] ?? null,
            'accident_date' => $this->date($p['accident_date']),
            'report_type' => $d['report_type'] ?? null,
            'report_type_other' => $d['report_type_other'] ?? null,
            'instructing_party' => $d['instructing_party'] ?? null,
            'expert' => $this->clean($p['expert_name']),
        ];
    }

    private function referral(string $module, string $legacyId, CrmRecord $case, array $incoming, string $defaultStatus): void
    {
        if ($case->module !== 'cases') {
            // An RX/DX record is its own rehab/diagnostic record: its details go onto it, not onto a referral.
            if ($case->module === $module) {
                unset($incoming['status']);
                $case->data = KindRecords::fill($this->overwrite($case->data ?? [], $incoming + ['legacy_id_referral' => $legacyId]), $module);
                $this->saveRecord($case, $module);
            }

            return;
        }
        $existing = CrmRecord::withArchived()->where('module', $module)->where('data->legacy_id', $legacyId)->first()
            ?? CrmRecord::withArchived()->where('module', $module)->where('case_id', $case->id)->orderBy('id')->first();
        $record = $existing ?? new CrmRecord(['module' => $module, 'case_id' => $case->id, 'status' => $defaultStatus, 'created_by' => $this->adminId]);
        $data = $record->data ?? [];
        // Earlier imports put "Rehab Referral · RX0001" in the client title field.
        if (str_contains((string) ($data['title'] ?? ''), 'Referral')) {
            unset($data['title']);
        }
        $record->data = $this->overwrite($data, $incoming + ['legacy_source' => self::SOURCE, 'legacy_id' => $legacyId, 'status' => $record->status ?? $defaultStatus]);
        $record->title = mb_substr($incoming['client_name'] ?? $case->title, 0, 255);
        $record->case_id = $case->id;
        $this->saveRecord($record, $module);
    }

    private function importRehab(array $p, CrmRecord $case, array $names): void
    {
        $co = $names['rehab'][$p['rehab_instructing_party_id'] ?? ''] ?? null;
        if (($p['case_type'] ?? '') !== 'rehab_rx' && ! $co && ! $this->clean($p['rehab_type'] ?? null) && ! $this->clean($p['number_of_sessions'] ?? null)) {
            return;
        }
        [$treatment, $treatmentOther] = $this->rehabTreatment($p);
        $this->referral('rehab', 'rehab-'.$p['id'], $case, array_merge($this->referralClient($p, $case), [
            'reference' => null,
            'provider' => $co['name'] ?? $this->clean($p['rehab_ml_party_name']),
            'address_line_1' => $this->clean($p['address_line_1']) ?? $this->clean($p['client_address']),
            'address_line_2' => $this->clean($p['address_line_2']),
            'city' => $this->clean($p['city']),
            'county' => $this->clean($p['county']),
            'postcode' => $this->clean($p['postcode']),
            'rehab_treatment' => $treatment,
            'rehab_treatment_other' => $treatmentOther,
            'sessions' => is_numeric($p['number_of_sessions'] ?? null) ? (int) $p['number_of_sessions'] : null,
        ]), 'Active');
    }

    private function importDiagnostic(array $p, CrmRecord $case, array $names): void
    {
        $co = $names['diag'][$p['diagnostic_company_id'] ?? ''] ?? null;
        if (($p['case_type'] ?? '') !== 'diagnostic' && ! $co && ! $this->clean($p['list_of_diagnostics'] ?? null)) {
            return;
        }
        [$type, $typeOther] = $this->diagnosticList($p);
        $this->referral('diagnostics', 'diag-'.$p['id'], $case, array_merge($this->referralClient($p, $case), [
            'reference' => null,
            'provider' => $co['name'] ?? $this->clean($p['diagnosis_ml_party_name']),
            'address' => $this->clean($p['client_address']),
            'diagnostic_type' => $type,
            'diagnostic_type_other' => $typeOther,
            'scheduled_at' => $this->date($p['diagnostic_date'] ?? null),
        ]), 'Requested');
    }

    private function importAppointment(array $p, CrmRecord $case): void
    {
        $date = $case->data['appointment_date'] ?? null;
        if (! $date) {
            return;
        }
        $startsAt = $date.'T'.($case->data['appointment_time'] ?? '09:00');
        $old = $this->clean($p['appointment_status'] ?? null);
        $status = match ($old) { 'Attended' => 'Attended', 'DNA', 'Cancelled' => 'Cancelled', default => 'Scheduled' };
        $legacyId = 'appt-'.$p['id'];
        $existing = CrmRecord::withArchived()->where('module', 'appointments')->where('data->legacy_id', $legacyId)->first()
            ?? CrmRecord::withArchived()->where('module', 'appointments')->where('case_id', $case->id)->where('data->starts_at', 'like', $date.'%')->first();
        $expert = $this->clean($p['expert_name']) ?? 'Unassigned Expert';
        $record = $existing ?? new CrmRecord(['module' => 'appointments', 'case_id' => $case->id, 'created_by' => $this->adminId]);
        $record->data = $this->overwrite($record->data ?? [], [
            'case_id' => $case->id,
            'expert' => $expert,
            'starts_at' => $startsAt,
            'location' => $case->data['venue_name'] ?? $case->data['venue_address'] ?? $case->data['venue_type'] ?? null,
            'status' => $status,
            'notes' => trim(($old === 'DNA' ? "Did not attend (DNA).\n" : '').($this->clean($p['special_instructions']) ?? '')) ?: null,
            'legacy_source' => self::SOURCE,
            'legacy_id' => $legacyId,
        ]);
        $record->title = mb_substr($expert, 0, 255);
        $record->status = $status;
        $record->due_date = $date;
        $this->saveRecord($record, 'appointments');
    }

    // ------------------------------------------------------------------ notes and documents

    /** @param  array<string, CrmRecord>  $cases  old project id => case */
    private function importNotes(array $cases): void
    {
        $labels = ['status_change' => 'Status change', 'appointment' => 'Appointment', 'document_received' => 'Document received',
            'communication' => 'Communication', 'financial' => 'Financial', 'system' => 'System', 'Email_to_iP' => 'Email to IP',
            'Email_from_iP' => 'Email from IP', 'Email_from_mE' => 'Email from ME', 'Email_to_mE' => 'Email to ME', 'Contact_with_client' => 'Contact with client'];
        $used = [];
        foreach ($this->dump->rows('case_notes') as $n) {
            $case = $cases[$n['project_id']] ?? null;
            $text = $this->clean($n['note']);
            if (! $case || $text === null) {
                continue;
            }
            $label = $labels[$n['note_type'] ?? ''] ?? null;
            $body = $label ? "[{$label}] {$text}" : $text;
            $created = $n['created_at'] ?: now();
            // The same note can appear twice on a case: each old note is matched to a different note here.
            $existing = DB::table('case_notes')->where('case_id', $case->id)->whereIn('body', array_unique([$body, $text]))
                ->whereNotIn('id', array_keys($used))->orderBy('created_at')->orderBy('id')->first();
            if ($existing) {
                $used[$existing->id] = true;
            }
            if ($existing) {
                $changes = array_filter(['body' => $existing->body !== $body ? $body : null,
                    'created_at' => (string) $existing->created_at !== (string) $created ? $created : null]);
                if ($changes) {
                    DB::table('case_notes')->where('id', $existing->id)->update($changes + ['updated_at' => $n['updated_at'] ?: $created]);
                    $this->count('notes', 'updated');
                } else {
                    $this->count('notes', 'unchanged');
                }

                continue;
            }
            $used[DB::table('case_notes')->insertGetId(['case_id' => $case->id, 'user_id' => $this->adminId, 'body' => $body,
                'created_at' => $created, 'updated_at' => $n['updated_at'] ?: $created])] = true;
            $this->count('notes', 'created');
        }
    }

    /**
     * @param  array<string, CrmRecord>  $cases  old project id => case
     * @param  array<string, string>  $docTypes  old document type id => name
     */
    private function importDocuments(array $cases, array $docTypes): void
    {
        $linked = [];
        foreach ($this->dump->rows('case_documents') as $d) {
            $case = $cases[$d['project_id']] ?? null;
            $path = $this->clean($d['file_path']);
            if (! $case || ! $path) {
                continue;
            }
            $linked[strtolower($path)] = true;
            $type = $docTypes[$d['document_type_id'] ?? ''] ?? null;
            $custom = $this->clean($d['custom_name'] ?? null);
            if ($custom && ! $type) {
                $type = 'Other';
            }
            $this->upsertDocument($case, $path, $path, $this->clean($d['original_name']) ?? $this->clean($d['file_name']) ?? basename($path),
                $type, $type === 'Other' ? $custom : null, $d['uploaded_at'] ?: $d['created_at']);
        }

        if ($this->dump->hasTable('diagnostic_case_documents')) {
            foreach ($this->dump->rows('diagnostic_case_documents') as $d) {
                $case = $cases[$d['diagnostic_id']] ?? null;
                if (! $case || ! ($path = $this->clean($d['file_path']))) {
                    continue;
                }
                $target = preg_replace('#^public/#', '', $path);
                $this->upsertDocument($case, $path, $target, $this->clean($d['original_name']) ?? basename($path), null, null, $d['created_at']);
            }
        }

        if ($this->dump->hasTable('project_files')) {
            foreach ($this->dump->rows('project_files') as $f) {
                $case = $cases[$f['project_id']] ?? null;
                if (! $case || ! $this->clean($f['hashname'])) {
                    continue;
                }
                $path = 'project-files/'.$f['project_id'].'/'.$f['hashname'];
                $this->upsertDocument($case, $path, $path, $this->clean($f['filename']) ?? $f['hashname'], null, null, $f['created_at']);
            }
        }

        if ($this->files && $this->option('with-unlinked-files')) {
            foreach ($cases as $oldId => $case) {
                foreach ($this->files->filesUnder('medical-cases/'.$oldId) as $path) {
                    if (! isset($linked[strtolower($path)])) {
                        $this->upsertDocument($case, $path, $path, basename($path), null, null, null);
                    }
                }
            }
        }
    }

    private function upsertDocument(CrmRecord $case, string $oldPath, string $target, string $name, ?string $category, ?string $categoryOther, ?string $createdAt): void
    {
        $fileOk = $this->copyFile($oldPath, $target);
        if (! $fileOk) {
            $this->missingFiles[] = $case->reference.': '.$oldPath;
        }

        $values = ['name' => mb_substr($name, 0, 255), 'category' => $category, 'category_other' => $categoryOther, 'source' => null];
        $existing = DB::table('documents')->where('case_id', $case->id)->where('path', $target)->orderBy('id')->first();
        if ($existing) {
            $changes = [];
            foreach ($values as $col => $value) {
                // Old data wins, but an empty old type never clears a type set here.
                if (($value !== null || $col === 'source') && ($existing->{$col} ?? null) !== $value) {
                    $changes[$col] = $value;
                }
            }
            if ($createdAt && (string) $existing->created_at !== (string) $createdAt) {
                $changes['created_at'] = $createdAt;
            }
            if ($changes) {
                DB::table('documents')->where('id', $existing->id)->update($changes + ['updated_at' => now()]);
                $this->count('documents', 'updated');
            } else {
                $this->count('documents', 'unchanged');
            }

            return;
        }
        DB::table('documents')->insert(['case_id' => $case->id, 'user_id' => $this->adminId, 'path' => $target] + $values
            + ['created_at' => $createdAt ?: now(), 'updated_at' => now()]);
        $this->count('documents', 'created');
    }

    /** Copy a file from the zips into private storage. False when it is in neither zip nor already here. */
    private function copyFile(string $oldPath, string $target): bool
    {
        $disk = Storage::disk('local');
        if (! $this->files) {
            return $disk->exists($target);
        }
        if (! $this->files->exists($oldPath)) {
            return $disk->exists($target);
        }
        if ($disk->exists($target)) {
            return true;
        }
        if (! $this->option('dry-run')) {
            $stream = $this->files->stream($oldPath);
            if (! $stream || ! $disk->writeStream($target, $stream)) {
                $this->issues[] = "Could not copy {$oldPath}.";

                return false;
            }
            is_resource($stream) && fclose($stream);
        }
        $this->filesCopied++;

        return true;
    }

    /** Tell the user what this CRM holds that the old CRM does not. Nothing is changed. */
    private function reportExtras(array $cases): void
    {
        $ids = collect($cases)->map->id->all();
        $extraCases = CrmRecord::where('module', 'cases')->whereNotIn('id', $ids)->pluck('reference')->filter()->all();
        if ($extraCases) {
            $this->issues[] = count($extraCases).' case(s) here are not in the old CRM and were left as they are: '.implode(', ', $extraCases).'.';
        }
        foreach (['appointments', 'rehab', 'diagnostics'] as $module) {
            $n = CrmRecord::where('module', $module)->whereIn('case_id', $ids)
                ->where(fn ($q) => $q->whereNull('data->legacy_source')->orWhere('data->legacy_source', '!=', self::SOURCE))->count();
            if ($n) {
                $this->issues[] = "{$n} {$module} record(s) on imported cases are not in the old CRM and were left as they are.";
            }
        }
    }
}
