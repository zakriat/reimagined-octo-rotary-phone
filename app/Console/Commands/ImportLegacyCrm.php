<?php

namespace App\Console\Commands;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Imports the legacy "newmld" database. Safe to run again: every imported row is tagged with a
 * legacy_id, existing CRM records are only filled in (never overwritten), and records created by
 * earlier versions of this importer are repaired.
 */
class ImportLegacyCrm extends Command
{
    protected $signature = 'crm:import-legacy
        {--database=newmld : Legacy MySQL database name}
        {--dsn= : PDO DSN of the legacy database, instead of the MySQL settings in .env}
        {--dry-run : Show what would change, then roll everything back}';

    protected $description = 'Import (or re-import and repair) the legacy newmld database into the CRM';

    /** @var array<string, array{created: int, updated: int}> */
    private array $counts = [];

    /** @var string[] Things a person needs to look at. */
    private array $issues = [];

    private function cleanDate(?string $date): ?string
    {
        if (! $date || str_starts_with($date, '0000') || str_starts_with($date, '0001') || str_starts_with($date, '0024')) {
            return null;
        }
        $ts = strtotime($date);

        return $ts ? date('Y-m-d', $ts) : null;
    }

    /** A valid email, or null (an invalid one would stop the record being saved in the CRM). */
    private function email(?string $value, string $where): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->issues[] = "{$where}: \"{$value}\" is not a valid email, so it was left out.";

            return null;
        }

        return $value;
    }

    private function money(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function count(string $entity, string $what): void
    {
        $this->counts[$entity] ??= ['created' => 0, 'updated' => 0];
        $this->counts[$entity][$what]++;
    }

    /** Copy incoming values only into fields that are empty, so edits made in the CRM are kept. */
    private function fillBlanks(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (! array_key_exists($key, $existing) || $existing[$key] === null || $existing[$key] === '') {
                $existing[$key] = $value;
            }
        }

        return $existing;
    }

    /** Same numbering as the CRM forms, skipping any reference already in use. */
    private function uniqueReference(string $module, string $prefix, int $offset): string
    {
        $n = $offset + CrmRecord::withArchived()->where('module', $module)->count() + 1;
        do {
            $reference = $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (CrmRecord::withArchived()->where('reference', $reference)->exists());

        return $reference;
    }

    private function clientAddress(?array $client, bool $multiLine = true): ?string
    {
        if (! $client) {
            return null;
        }
        $parts = array_filter(array_map(
            fn ($k) => trim((string) ($client[$k] ?? '')),
            ['address_line_1', 'address_line_2', 'city', 'postcode']
        ));

        return $parts ? implode($multiLine ? "\n" : ', ', $parts) : null;
    }

    private function humanise(?string $code): ?string
    {
        $code = trim((string) $code);

        return $code === '' ? null : ucwords(str_replace(['_', '-'], ' ', $code));
    }

    private function diagnosticTests(?string $json): ?string
    {
        $tests = json_decode((string) $json, true);
        if (! is_array($tests) || $tests === []) {
            return null;
        }

        return implode(', ', array_filter(array_map(fn ($t) => is_string($t) ? $this->humanise($t) : null, $tests)));
    }

    private function treatment(?string $code, ?string $custom): ?string
    {
        $custom = trim((string) $custom);
        if ($custom !== '') {
            return $custom;
        }

        return match (strtolower(trim((string) $code))) {
            '' => null,
            'cbt' => 'CBT (Cognitive Behavioural Therapy)',
            'emdr' => 'EMDR (Eye Movement Desensitisation and Reprocessing)',
            'physiotherapy', 'physio' => 'Physiotherapy / Physical Therapy',
            'occupational_therapy', 'ot' => 'Occupational Therapy (OT)',
            'hydrotherapy' => 'Hydrotherapy / Aquatic Therapy',
            'speech_and_language_therapy', 'slt' => 'Speech & Language Therapy',
            'pain_management' => 'Pain Management Rehabilitation',
            default => $this->humanise($code),
        };
    }

    private function byLegacyId(string $module, string $legacyId): ?CrmRecord
    {
        return CrmRecord::withArchived()->where('module', $module)->where('data->legacy_id', $legacyId)->first();
    }

    private function legacyPdo(): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        if ($dsn = $this->option('dsn')) {
            return new PDO($dsn, null, null, $options);
        }

        $host = config('database.connections.mysql.host', '127.0.0.1');
        $port = config('database.connections.mysql.port', '3306');
        $user = config('database.connections.mysql.username', 'root');
        $pass = config('database.connections.mysql.password', '');

        return new PDO("mysql:host={$host};port={$port};dbname={$this->option('database')};charset=utf8mb4", $user, $pass, $options);
    }

    public function handle(): int
    {
        $pdo = $this->legacyPdo();

        $admin = User::where('role', 'admin')->first() ?? User::first();
        if (! $admin) {
            $this->error('No user found in users table to assign created_by.');

            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            $this->import($pdo, $admin->id);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        foreach ($this->counts as $entity => $c) {
            $this->line(sprintf('%-13s %4d created, %4d updated', $entity, $c['created'], $c['updated']));
        }
        if ($this->issues) {
            $this->newLine();
            $this->warn(count($this->issues).' record(s) need checking:');
            foreach ($this->issues as $issue) {
                $this->line(' - '.$issue);
            }
        }
        if ($this->option('dry-run')) {
            $this->newLine();
            $this->warn('Dry run: nothing was saved.');
        }

        return self::SUCCESS;
    }

    private function import(PDO $pdo, int $adminId): void
    {
        // 1. Company settings
        $cs = $pdo->query('SELECT * FROM company_settings LIMIT 1')->fetch();
        if ($cs) {
            $addr = collect([$cs['address_line_1'] ?? null, $cs['address_line_2'] ?? null, $cs['city'] ?? null, $cs['postcode'] ?? null])
                ->filter()
                ->implode(', ');
            DB::table('company_settings')->updateOrInsert(
                ['id' => 1],
                [
                    'name' => $cs['company_name'] ?? 'ML Doctors Ltd',
                    'email' => $cs['company_email'] ?? null,
                    'address' => $addr ?: null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        // 2. Contacts (Experts, Instructing Parties, Diagnostic & Rehab Companies)
        $insertContact = function (string $name, string $type, ?string $email, ?string $phone, ?string $speciality, ?string $address, array $extra = []) use ($adminId) {
            $name = trim($name);
            if ($name === '') {
                return;
            }
            $incoming = array_merge(compact('name', 'type', 'email', 'phone', 'speciality', 'address'), array_filter($extra, fn ($v) => $v !== null && $v !== ''));
            $existing = CrmRecord::withArchived()->where('module', 'contacts')->where('title', $name)->where('data->type', $type)->first();
            if (! $existing && in_array($type, ['Diagnostic Company', 'Rehab Company'], true)) {
                // Earlier imports saved these companies as "Clinic"; pick that entry up and give it its proper type.
                $existing = CrmRecord::withArchived()->where('module', 'contacts')->where('title', $name)->where('data->type', 'Clinic')
                    ->where('data->speciality', $speciality)->first();
                if ($existing) {
                    $existing->data = array_merge($existing->data ?? [], ['type' => $type]);
                    $existing->save();
                    $this->count('contacts', 'updated');
                }
            }
            if ($existing) {
                // Fill in details added to the importer since the first import (GMC number, rates, …); never overwrite CRM edits.
                $data = $this->fillBlanks($existing->data ?? [], $incoming);
                if ($data !== ($existing->data ?? [])) {
                    $existing->data = $data;
                    $existing->save();
                    $this->count('contacts', 'updated');
                }

                return;
            }
            CrmRecord::create([
                'module' => 'contacts',
                'title' => mb_substr($name, 0, 255),
                'status' => 'Active',
                'data' => $incoming,
                'created_by' => $adminId,
            ]);
            $this->count('contacts', 'created');
        };

        $expertsById = [];
        foreach ($pdo->query('SELECT * FROM medical_experts')->fetchAll() as $ex) {
            $fullName = trim(($ex['title'] ? $ex['title'].' ' : '').$ex['name']);
            $expertsById[$ex['id']] = $fullName;
            $insertContact($fullName, 'Expert', $ex['email'], ($ex['phone'] ?? null) ?: ($ex['mobile'] ?? null), ($ex['custom_specialization'] ?? null) ?: $this->humanise($ex['specialization']), $ex['address'], [
                'salutation' => in_array($ex['title'] ?? null, ['Dr', 'Mr', 'Mrs', 'Ms', 'Miss', 'Professor'], true) ? $ex['title'] : null,
                'mobile' => $ex['mobile'] ?? null,
                'gmc_number' => $ex['gmc_number'] ?? null,
                'qualifications' => $ex['qualifications'] ?? null,
                'practice_name' => $ex['practice_name'] ?? null,
                'secretary_email' => $ex['secretary_email'] ?? null,
                'secretary_phone' => $ex['secretary_phone'] ?? null,
                'areas_of_expertise' => $ex['areas_of_expertise'] ?? null,
                'standard_rate' => $this->money($ex['standard_rate'] ?? null),
                'urgent_rate' => $this->money($ex['urgent_rate'] ?? null),
                'court_rate' => $this->money($ex['court_rate'] ?? null),
                'active' => array_key_exists('is_active', $ex) ? ($ex['is_active'] ? 'Yes' : 'No') : null,
                'notes' => $ex['notes'] ?? null,
            ]);
        }

        $ipsById = [];
        foreach ($pdo->query('SELECT * FROM instructing_parties')->fetchAll() as $ip) {
            $ipsById[$ip['id']] = ['name' => $ip['name'], 'email' => $ip['email'] ?? null];
            $insertContact($ip['name'], 'Solicitor', $ip['email'], $ip['phone'], null, $ip['address'], [
                'contact_person' => $ip['contact_person'] ?? null,
                'reference_number' => $ip['reference_number'] ?? null,
                'active' => array_key_exists('is_active', $ip) ? ($ip['is_active'] ? 'Yes' : 'No') : null,
            ]);
        }

        $diagById = [];
        foreach ($pdo->query('SELECT * FROM diagnostic_companies')->fetchAll() as $dc) {
            $diagById[$dc['id']] = $dc['party_name'];
            if (empty($dc['deleted_at'])) {
                $insertContact($dc['party_name'], 'Diagnostic Company', $dc['email'], $dc['phone'], 'Diagnostics', $dc['address'], ['contact_person' => $dc['contact_person'] ?? null, 'postcode' => $dc['postcode'] ?? null]);
            }
        }

        $rehabById = [];
        foreach ($pdo->query('SELECT * FROM rehab_companies')->fetchAll() as $rc) {
            $rehabById[$rc['id']] = $rc['party_name'];
            if (empty($rc['deleted_at'])) {
                $insertContact($rc['party_name'], 'Rehab Company', $rc['email'], $rc['phone'], 'Rehabilitation', $rc['address'], ['contact_person' => $rc['contact_person'] ?? null, 'postcode' => $rc['postcode'] ?? null]);
            }
        }

        // 3. Medical cases + clients
        $clientsById = [];
        foreach ($pdo->query('SELECT * FROM clients')->fetchAll() as $cl) {
            $clientsById[$cl['id']] = $cl;
        }

        $apptsByCase = [];
        foreach ($pdo->query('SELECT * FROM case_appointments ORDER BY id DESC')->fetchAll() as $ap) {
            $apptsByCase[$ap['medical_case_id']][] = $ap;
        }

        /** @var array<int|string, array{record: CrmRecord, client: ?array, ip: ?array}> $cases legacy case id => CRM case */
        $cases = [];
        foreach ($pdo->query('SELECT * FROM medical_cases WHERE deleted_at IS NULL')->fetchAll() as $mc) {
            $client = $clientsById[$mc['client_id']] ?? null;
            $clientName = $client ? trim(($client['first_name'] ?? '').' '.($client['last_name'] ?? '')) : '';
            $clientName = $clientName !== '' ? $clientName : $mc['our_ref'];
            $ip = $ipsById[$mc['instructing_party_id']] ?? null;
            $latestAppt = $apptsByCase[$mc['id']][0] ?? null;
            $expertName = $latestAppt ? ($expertsById[$latestAppt['medical_expert_id']] ?? null) : null;

            $status = match ($mc['case_status']) {
                'report_sent' => 'Completed',
                'appointment_scheduled' => 'Awaiting report',
                'instructions_sent' => 'Active',
                default => 'New',
            };

            $caseType = match ($mc['case_type']) {
                'rehab_rx' => 'Rehabilitation',
                'diagnostic' => 'Diagnostic',
                default => $mc['accident_type'] ? strtoupper(str_replace('_', ' ', $mc['accident_type'])) : 'Personal Injury',
            };

            $reportType = $mc['custom_report_type'] ?: ($mc['report_type'] ? ucwords(str_replace('_', ' ', $mc['report_type'])) : null);

            $data = [
                'reference' => $mc['our_ref'],
                'ip_reference' => $mc['ip_reference_no'],
                'client_name' => $clientName,
                'client_email' => $this->email($client['email'] ?? null, "Case {$mc['our_ref']} client email"),
                'date_of_birth' => $this->cleanDate($client['dob'] ?? null),
                'phone' => ($client['mobile'] ?? null) ?: ($client['landline'] ?? null),
                'postcode' => $client['postcode'] ?? null,
                'address' => $this->clientAddress($client),
                'instructing_party' => $ip['name'] ?? null,
                'expert' => $expertName,
                'case_type' => $caseType,
                'report_type' => $reportType,
                'accident_date' => $this->cleanDate($mc['accident_date'] ?? null),
                'status' => $status,
                'notes' => $mc['case_history'] ?? null,
                'instructions_sent' => $this->cleanDate($mc['instructions_sent_date'] ?? null),
                'report_received' => $this->cleanDate($mc['report_received_date'] ?? null),
                'report_sent_to_ip' => $this->cleanDate($mc['report_sent_to_ip_date'] ?? null),
                'amendment_requested' => $this->cleanDate($mc['amendment_requested_date'] ?? null),
                'amendment_sent_to_me' => $this->cleanDate($mc['amendment_sent_to_me_date'] ?? null),
                'amended_report_sent_to_ip' => $this->cleanDate($mc['amended_report_sent_date'] ?? null),
                'addendum_received' => $this->cleanDate($mc['addendum_received_date'] ?? null),
                'addendum_sent_to_me' => $this->cleanDate($mc['addendum_sent_to_me_date'] ?? null),
                'addendum_response_received' => $this->cleanDate($mc['addendum_response_received_date'] ?? null),
                'addendum_response_sent_to_ip' => $this->cleanDate($mc['addendum_response_sent_date'] ?? null),
                'medical_ref_no' => $mc['medical_ref_no'] ?? null,
                'previous_reference' => $mc['previous_reference'] ?? null,
                'file_handler' => $mc['file_handler'] ?? null,
                'file_handler_email' => $this->email($mc['file_handler_email'] ?? null, "Case {$mc['our_ref']} file handler email"),
                'instructions_received' => $this->cleanDate($mc['instructions_received_date'] ?? null),
                'accident_type' => ($mc['custom_accident_type'] ?? null) ?: $this->humanise($mc['accident_type'] ?? null),
                'legacy_id' => 'case-'.$mc['id'],
            ];

            $record = CrmRecord::withArchived()->where('reference', $mc['our_ref'])->first();
            if ($record && $record->module !== 'cases') {
                $this->issues[] = "Case {$mc['our_ref']} skipped: that reference is already used by a {$record->module} record.";

                continue;
            }
            if (! $record) {
                $record = CrmRecord::create([
                    'module' => 'cases',
                    'reference' => $mc['our_ref'],
                    'title' => mb_substr($clientName, 0, 255),
                    'status' => $status,
                    'data' => $data,
                    'created_by' => $adminId,
                ]);
                $this->count('cases', 'created');
            } else {
                // Re-run: never overwrite status, title or anything already filled in the CRM.
                $merged = $this->fillBlanks($record->data ?? [], $data);
                if ($merged !== $record->data) {
                    $record->data = $merged;
                    $record->save();
                    $this->count('cases', 'updated');
                }
            }

            $cases[$mc['id']] = ['record' => $record, 'client' => $client, 'ip' => $ip];
        }

        // 4. Appointments: one CRM record per legacy appointment.
        foreach ($pdo->query('SELECT * FROM case_appointments ORDER BY id')->fetchAll() as $ap) {
            $caseRec = $cases[$ap['medical_case_id']]['record'] ?? null;
            if (! $caseRec) {
                continue;
            }
            $legacyId = 'appt-'.$ap['id'];
            $expertName = $expertsById[$ap['medical_expert_id']] ?? 'Unassigned Expert';
            $date = $this->cleanDate($ap['appointment_date'] ?? null);
            $time = $ap['appointment_time'] ?: '09:00:00';
            $startsAt = $date ? ($date.' '.substr($time, 0, 5)) : null;
            $status = match ($ap['appointment_status']) {
                'attended' => 'Attended',
                'cancelled', 'dna', 'rescheduled' => 'Cancelled',
                default => 'Scheduled',
            };
            $incoming = [
                'case_id' => $caseRec->id,
                'expert' => $expertName,
                'starts_at' => $startsAt,
                'location' => $ap['venue_name'] ?: ($ap['venue_address'] ?: $ap['venue_type']),
                'status' => $status,
                'notes' => $ap['special_instructions'] ?? null,
                'legacy_id' => $legacyId,
            ];

            // Earlier imports kept only one appointment per case and expert, without a legacy_id.
            $existing = $this->byLegacyId('appointments', $legacyId)
                ?? CrmRecord::withArchived()->where('module', 'appointments')->where('case_id', $caseRec->id)->where('title', $expertName)
                    ->whereNull('data->legacy_id')->where('data->starts_at', $startsAt)->first();

            if ($existing) {
                $data = $this->fillBlanks($existing->data ?? [], $incoming);
                $data['legacy_id'] = $legacyId;
                if ($data !== $existing->data) {
                    $existing->data = $data;
                    $existing->save();
                    $this->count('appointments', 'updated');
                }

                continue;
            }

            CrmRecord::create([
                'module' => 'appointments',
                'case_id' => $caseRec->id,
                'title' => mb_substr($expertName, 0, 255),
                'status' => $status,
                'due_date' => $date,
                'data' => $incoming,
                'created_by' => $adminId,
            ]);
            $this->count('appointments', 'created');
        }

        // 5. Diagnostics & Rehab: one CRM record per legacy row, with the client's details.
        $this->importReferrals($pdo, $cases, $adminId, 'diagnostics', 'case_diagnostics', 'Diagnostic Referral', function (array $row, array $case) use ($diagById) {
            $caseData = $case['record']->data ?? [];

            return [
                'provider' => $diagById[$row['diagnostic_company_id'] ?? null] ?? 'Diagnostic Provider',
                'diagnostic_type' => $this->diagnosticTests($row['diagnostic_tests'] ?? null),
                'medical_ref_no' => $caseData['medical_ref_no'] ?? null,
                'scheduled_at' => $this->cleanDate($row['diagnostic_date'] ?? null),
                'mobile' => $case['client']['mobile'] ?? null,
                'landline' => $case['client']['landline'] ?? null,
                'address' => $this->clientAddress($case['client']) ?? ($caseData['address'] ?? null),
                'report_type' => $caseData['report_type'] ?? null,
                'notes' => $row['notes'] ?? null,
            ];
        }, 'Requested');

        $this->importReferrals($pdo, $cases, $adminId, 'rehab', 'case_rehabs', 'Rehab Referral', function (array $row, array $case) use ($rehabById) {
            $caseData = $case['record']->data ?? [];

            return [
                'provider' => $rehabById[$row['rehab_company_id'] ?? null] ?? (($row['contact_person'] ?? null) ?: 'Rehab Provider'),
                'sessions' => is_numeric($row['number_of_sessions'] ?? null) ? (int) $row['number_of_sessions'] : null,
                'rehab_treatment' => $this->treatment($row['treatment_type'] ?? null, $row['custom_treatment_type'] ?? null),
                'medical_ref_no' => $caseData['medical_ref_no'] ?? null,
                'mobile' => $case['client']['mobile'] ?? null,
                'landline' => $case['client']['landline'] ?? null,
                'address_line_1' => $case['client']['address_line_1'] ?? null,
                'address_line_2' => $case['client']['address_line_2'] ?? null,
                'city' => $case['client']['city'] ?? null,
                'county' => $case['client']['county'] ?? null,
                'postcode' => $case['client']['postcode'] ?? null,
                'notes' => $row['notes'] ?? null,
            ];
        }, 'Active');

        // 6. Invoices: only the amount billed to the instructing party is a sales invoice.
        $seenRefs = [];
        foreach ($pdo->query('SELECT * FROM case_financials ORDER BY id')->fetchAll() as $cf) {
            $case = $cases[$cf['medical_case_id']] ?? null;
            if (! $case) {
                continue;
            }
            $caseRec = $case['record'];
            $legacyId = 'fin-'.$cf['id'];
            $ipAmount = $this->money($cf['ip_invoice_amount'] ?? null);
            $expertAmount = $this->money($cf['expert_invoice_amount'] ?? null);

            // The expert's invoice is a cost of the case, not something billed to the client.
            if ($expertAmount !== null) {
                $merged = $this->fillBlanks($caseRec->data ?? [], ['expert_fee' => number_format($expertAmount, 2, '.', '')]);
                if ($merged !== $caseRec->data) {
                    $caseRec->data = $merged;
                    $caseRec->save();
                }
            }

            $baseRef = 'INV-'.$caseRec->reference;
            $seenRefs[$baseRef] = ($seenRefs[$baseRef] ?? 0) + 1;
            $invRef = $seenRefs[$baseRef] === 1 ? $baseRef : $baseRef.'-'.$seenRefs[$baseRef];

            $existing = $this->byLegacyId('invoices', $legacyId)
                ?? CrmRecord::withArchived()->where('module', 'invoices')->where('reference', $invRef)->whereNull('data->legacy_id')->first();

            if ($ipAmount === null) {
                if ($existing) {
                    $this->repairWrongInvoice($existing, $legacyId, $expertAmount);
                }

                continue;
            }

            $paid = (bool) ($cf['is_paid'] ?? false);
            $amount = number_format($ipAmount, 2, '.', '');
            $incoming = [
                'case_id' => $caseRec->id,
                'reference' => $invRef,
                'instructing_party' => $case['ip']['name'] ?? null,
                'contact_email' => $case['ip']['email'] ?? null,
                'invoice_date' => $this->cleanDate($cf['invoice_date'] ?? null),
                'due_date' => $this->cleanDate($cf['ip_payment_due_date'] ?? null),
                'description' => ($cf['financial_notes'] ?? null) ?: ('Case fee for '.$caseRec->reference),
                'amount' => $amount,
                'expert_fee' => $expertAmount !== null ? number_format($expertAmount, 2, '.', '') : null,
                'status' => $paid ? 'Paid' : 'Issued',
                'payments_received' => $paid ? $amount : '0.00',
                'last_payment' => $this->cleanDate($cf['payment_received_date'] ?? null),
                'legacy' => true,
                'legacy_id' => $legacyId,
            ];

            if ($existing) {
                $data = $this->fillBlanks($existing->data ?? [], $incoming);
                $data['legacy'] = true;
                $data['legacy_id'] = $legacyId;
                if ($data !== $existing->data) {
                    $existing->data = $data;
                    $existing->due_date ??= $incoming['due_date'];
                    $existing->save();
                    $this->count('invoices', 'updated');
                }

                continue;
            }

            if (CrmRecord::withArchived()->where('reference', $invRef)->exists()) {
                $this->issues[] = "Invoice {$invRef} skipped: that reference is already used by another record.";

                continue;
            }

            CrmRecord::create([
                'module' => 'invoices',
                'case_id' => $caseRec->id,
                'reference' => $invRef,
                'title' => $invRef.' · '.$caseRec->title,
                'status' => $incoming['status'],
                'due_date' => $incoming['due_date'],
                'amount_minor' => (int) round($ipAmount * 100),
                'data' => $incoming,
                'created_by' => $adminId,
            ]);
            $this->count('invoices', 'created');
        }

        // 7. Case Notes
        foreach ($pdo->query('SELECT * FROM case_notes')->fetchAll() as $cn) {
            $caseRec = $cases[$cn['medical_case_id']]['record'] ?? null;
            if (! $caseRec || trim((string) $cn['note']) === '') {
                continue;
            }
            if (DB::table('case_notes')->where('case_id', $caseRec->id)->where('body', $cn['note'])->exists()) {
                continue;
            }
            DB::table('case_notes')->insert([
                'case_id' => $caseRec->id,
                'user_id' => $adminId,
                'body' => $cn['note'],
                'created_at' => $cn['created_at'] ?: now(),
                'updated_at' => $cn['updated_at'] ?: now(),
            ]);
            $this->count('notes', 'created');
        }

        // 8. Case Documents (metadata)
        foreach ($pdo->query('SELECT * FROM case_documents WHERE deleted_at IS NULL')->fetchAll() as $cdoc) {
            $caseRec = $cases[$cdoc['medical_case_id']]['record'] ?? null;
            if (! $caseRec) {
                continue;
            }
            if (DB::table('documents')->where('case_id', $caseRec->id)->where('path', $cdoc['file_path'])->exists()) {
                continue;
            }
            DB::table('documents')->insert([
                'case_id' => $caseRec->id,
                'user_id' => $adminId,
                'name' => mb_substr($cdoc['document_name'], 0, 255),
                'path' => mb_substr($cdoc['file_path'], 0, 255),
                'created_at' => $cdoc['created_at'] ?: now(),
                'updated_at' => $cdoc['updated_at'] ?: now(),
            ]);
            $this->count('documents', 'created');
        }
    }

    /**
     * @param  callable(array $row, array $case): array  $details  Module-specific fields for one legacy row.
     */
    private function importReferrals(PDO $pdo, array $cases, int $adminId, string $module, string $table, string $oldTitle, callable $details, string $status): void
    {
        $prefix = $module === 'diagnostics' ? 'DX' : 'RX';
        $offset = $module === 'diagnostics' ? 1000 : 0;
        $adopted = [];

        foreach ($pdo->query("SELECT * FROM {$table} ORDER BY id")->fetchAll() as $row) {
            $case = $cases[$row['medical_case_id']] ?? null;
            if (! $case) {
                continue;
            }
            $caseRec = $case['record'];
            $caseData = $caseRec->data ?? [];
            $legacyId = ($module === 'diagnostics' ? 'diag-' : 'rehab-').$row['id'];

            $incoming = array_merge([
                'case_id' => $caseRec->id,
                'client_name' => $caseData['client_name'] ?? $caseRec->title,
                'date_of_birth' => $caseData['date_of_birth'] ?? null,
                'client_email' => $caseData['client_email'] ?? null,
                'instructing_party' => $caseData['instructing_party'] ?? null,
                'ip_reference' => $caseData['ip_reference'] ?? null,
                'accident_date' => $caseData['accident_date'] ?? null,
                'legacy_id' => $legacyId,
            ], $details($row, $case));

            // The case overview shows the provider on the case itself; fill it from the first referral.
            $prefixKey = $module === 'diagnostics' ? 'diag_' : 'rehab_';
            $caseFields = $this->fillBlanks($caseData, [
                $prefixKey.'company' => $incoming['provider'] ?? null,
                $prefixKey.'contact_person' => $row['contact_person'] ?? null,
                $prefixKey.'email' => $row['email'] ?? null,
                $prefixKey.'phone' => $row['phone'] ?? null,
                $prefixKey.'address' => $row['address'] ?? null,
                $prefixKey.'postcode' => $row['postcode'] ?? null,
                $prefixKey.'source_type' => match ($row['type'] ?? null) {
                    'diagnose_from_ip', 'rehab_from_ip' => 'ip',
                    'diagnose_from_ml', 'rehab_from_ml' => 'ml',
                    default => null,
                },
                $prefixKey.'initial_assessment' => $this->cleanDate($row['initial_assessment_date'] ?? null),
                $prefixKey.'final_assessment' => $this->cleanDate($row['final_assessment_date'] ?? null),
                $prefixKey.'report_received' => $this->cleanDate($row['report_received_date'] ?? null),
                $prefixKey.'report_sent' => $this->cleanDate($row['report_sent_date'] ?? null),
            ] + ($module === 'diagnostics'
                ? ['diag_list' => $incoming['diagnostic_type'] ?? null]
                : ['rehab_treatment_type' => $incoming['rehab_treatment'] ?? null, 'rehab_sessions' => $incoming['sessions'] ?? null,
                    'rehab_instruction_date' => $this->cleanDate($row['date_of_instruction'] ?? null)]));
            if ($caseFields !== $caseData) {
                $caseRec->data = $caseFields;
                $caseRec->save();
            }

            // Earlier imports kept only the first row per case, titled "<oldTitle> · <case ref>".
            $existing = $this->byLegacyId($module, $legacyId);
            if (! $existing && ! isset($adopted[$caseRec->id])) {
                $existing = CrmRecord::withArchived()->where('module', $module)->where('case_id', $caseRec->id)
                    ->whereNull('data->legacy_id')->where('title', 'like', $oldTitle.'%')->first();
                if ($existing) {
                    $adopted[$caseRec->id] = true;
                }
            }

            if ($existing) {
                $data = $existing->data ?? [];
                foreach (['client_name', 'title'] as $junk) {
                    if (str_starts_with((string) ($data[$junk] ?? ''), $oldTitle)) {
                        unset($data[$junk]);
                    }
                }
                $data = $this->fillBlanks($data, $incoming);
                $data['legacy_id'] = $legacyId;
                if (str_starts_with((string) $existing->title, $oldTitle)) {
                    $existing->title = mb_substr($data['client_name'], 0, 255);
                }
                if (! $existing->reference) {
                    $existing->reference = $this->uniqueReference($module, $prefix, $offset);
                }
                $data['reference'] = $existing->reference;
                $existing->data = $data;
                if ($existing->isDirty()) {
                    $existing->save();
                    $this->count($module, 'updated');
                }

                continue;
            }

            $reference = $this->uniqueReference($module, $prefix, $offset);
            CrmRecord::create([
                'module' => $module,
                'case_id' => $caseRec->id,
                'reference' => $reference,
                'title' => mb_substr($incoming['client_name'], 0, 255),
                'status' => $status,
                'data' => array_merge($incoming, ['reference' => $reference, 'status' => $status]),
                'created_by' => $adminId,
            ]);
            $this->count($module, 'created');
        }
    }

    /** An earlier import created this invoice from the expert's fee (or with no amount at all). */
    private function repairWrongInvoice(CrmRecord $invoice, string $legacyId, ?float $expertAmount): void
    {
        $note = 'Imported in error: the old system has no client invoice amount for this case'
            .($expertAmount !== null ? ' (the amount was the expert fee of '.number_format($expertAmount, 2).')' : '').'.';
        $data = array_merge($invoice->data ?? [], ['legacy' => true, 'legacy_id' => $legacyId, 'import_issue' => $note]);

        if (! empty($data['xero_invoice_id'])) {
            // Already in Xero: leave it for a person to deal with there.
            $this->issues[] = "{$invoice->reference} is in Xero but should not exist. {$note} Void it in Xero, then in the CRM.";
        } elseif ($invoice->status !== 'Void') {
            $invoice->status = 'Void';
            $data['status'] = 'Void';
            $data['notes'] = trim(($data['notes'] ?? '')."\n".$note);
            $this->issues[] = "{$invoice->reference} set to Void. {$note}";
        }

        $invoice->data = $data;
        if ($invoice->isDirty()) {
            $invoice->save();
            $this->count('invoices', 'updated');
        }
    }
}
