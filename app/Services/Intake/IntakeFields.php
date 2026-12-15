<?php

namespace App\Services\Intake;

/**
 * The fields the AI is asked to find. Keys match the case form's input names where the case
 * stores them; ip_* fields are only used to match (or add) the instructing party.
 */
class IntakeFields
{
    public const TITLES = ['Mr', 'Mrs', 'Ms', 'Miss', 'Master', 'Dr', 'Sir', 'Lady', 'Lord', 'Cllr'];

    public const PARTY_TYPES = ['Solicitor', 'Insurer', 'Local authority', 'Individual / litigant in person', 'Other organisation'];

    public const SECTORS = ['Personal injury', 'Clinical negligence', 'Employment', 'Family', 'Criminal', 'Other'];

    public const SERVICE_AREAS = ['Medical report', 'Psychology / psychiatry', 'Diagnostics', 'Rehabilitation', 'Other expert service'];

    public const DATES = ['date_of_birth', 'accident_date', 'due_date', 'instructions_received'];

    /** Case fields in New Instructions' "More client and instruction details" section. */
    public const EXTRA = ['client_title', 'date_of_birth', 'address', 'city', 'county', 'postcode', 'landline', 'client_profession',
        'accident_type', 'report_type', 'report_type_other', 'file_handler', 'file_handler_email', 'instructions_received', 'notes'];

    /** The case form's Report Type list, without "Other". */
    public static function reportTypes(): array
    {
        return array_values(array_diff(config('crm_lists.report_types', []), ['Other']));
    }

    /** key => [what to look for, allowed values or null, max length] */
    public static function all(): array
    {
        return [
            'instructing_party' => ['Name of the firm or organisation instructing ML Doctors (from the letterhead, footer or email signature)', null, 255],
            'party_type' => ['Kind of instructing party', self::PARTY_TYPES, 60],
            'ip_reference' => ['The instructing party’s own reference for this matter (“Our ref”)', null, 255],
            'ip_sra_number' => ['The firm’s SRA number (digits only), usually in the footer', null, 20],
            'ip_email' => ['The firm’s or file handler’s email address', null, 254],
            'ip_phone' => ['The firm’s telephone number', null, 40],
            'ip_address' => ['The firm’s postal address from the letterhead', null, 500],
            'file_handler' => ['Name of the person at the firm handling the file', null, 255],
            'file_handler_email' => ['Email of that person', null, 254],
            'client_title' => ['Client’s title', self::TITLES, 10],
            'client_name' => ['Client (claimant / injured person) full name, without the title', null, 255],
            'date_of_birth' => ['Client’s date of birth, YYYY-MM-DD', null, 10],
            'client_email' => ['Client’s own email address', null, 254],
            'phone' => ['Client’s mobile or main telephone number', null, 40],
            'landline' => ['Client’s landline, if a second number is given', null, 40],
            'address' => ['Client’s street address (lines before the town, no postcode)', null, 500],
            'city' => ['Client’s town or city', null, 100],
            'county' => ['Client’s county', null, 100],
            'postcode' => ['Client’s UK postcode', null, 10],
            'client_profession' => ['Client’s job or occupation', null, 255],
            'case_type' => ['Sector of the matter', self::SECTORS, 40],
            'service_area' => ['Service needed: Medical report (GP, orthopaedic, A&E…), Psychology / psychiatry, Diagnostics (MRI, X-ray, scans), Rehabilitation (physio, therapy), or Other expert service', self::SERVICE_AREAS, 40],
            'report_type' => ['Report type, only if one of the listed specialties clearly matches the report asked for', self::reportTypes(), 60],
            'expertise_required' => ['The report or expert discipline asked for, in the instruction’s own words, e.g. “Orthopaedic report”', null, 255],
            'claim_number' => ['Court claim or case number', null, 255],
            'venue' => ['Court or hearing venue', null, 255],
            'accident_date' => ['Date of the accident or incident, YYYY-MM-DD', null, 10],
            'accident_type' => ['Kind of accident or incident, e.g. Road traffic accident, Work accident, Slip/trip', null, 255],
            'due_date' => ['Deadline for the report, YYYY-MM-DD', null, 10],
            'instructions_received' => ['Date of the instruction letter or email, YYYY-MM-DD', null, 10],
            'expert' => ['Name of a medical expert the instructions ask for, if any', null, 255],
            'notes' => ['Case history: the client’s injuries, symptoms, treatment to date and current complaints, as stated in the documents. Short factual notes in professional English, no diagnosis or opinion. Null if the documents give no medical details', null, 3000],
            'expert_scope' => ['Questions or scope the expert must address, briefly', null, 3000],
            'matter_summary' => ['One to three neutral sentences describing the matter', null, 1000],
        ];
    }

    /** OpenAI strict JSON schema: every field is {value, confidence, source, from}. */
    public static function schema(): array
    {
        $fieldProps = [];
        foreach (self::all() as $key => [$description, $enum]) {
            $value = ['type' => ['string', 'null'], 'description' => $description];
            if ($enum) {
                $value = ['type' => ['string', 'null'], 'enum' => array_merge($enum, [null]), 'description' => $description];
            }
            $fieldProps[$key] = [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['value', 'confidence', 'source', 'from'],
                'properties' => [
                    'value' => $value,
                    'confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                    'source' => ['type' => ['string', 'null'], 'description' => 'Short exact quote (under 120 characters) the value came from'],
                    'from' => ['type' => ['string', 'null'], 'description' => 'File name the value came from'],
                ],
            ];
        }

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['is_instruction', 'fields', 'warnings'],
            'properties' => [
                'is_instruction' => ['type' => 'boolean', 'description' => 'True if this is an instruction (or request) for a medico-legal report'],
                'fields' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => array_keys($fieldProps),
                    'properties' => $fieldProps,
                ],
                'warnings' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Short notes staff must check, e.g. conflicting dates of birth or two different clients',
                ],
            ],
        ];
    }

    /** Keeps only well-formed values: valid dates, allowed options, sensible lengths. */
    public static function clean(array $fields): array
    {
        $out = [];
        foreach (self::all() as $key => [, $enum, $max]) {
            $f = $fields[$key] ?? null;
            $value = is_array($f) ? $f['value'] ?? null : null;
            $value = is_string($value) ? trim(preg_replace('/[ \t]+/', ' ', $value)) : null;
            if ($value === null || $value === '' || in_array(strtolower($value), ['null', 'n/a', 'unknown', 'not stated', 'not provided'], true)) {
                continue;
            }
            if ($enum && ! in_array($value, $enum, true)) {
                continue;
            }
            if (in_array($key, self::DATES, true)) {
                $d = \DateTime::createFromFormat('!Y-m-d', $value);
                if (! $d || $d->format('Y-m-d') !== $value || $d->format('Y') < 1900 || $d->format('Y') > 2100) {
                    continue;
                }
            }
            if (in_array($key, ['client_email', 'ip_email', 'file_handler_email'], true)) {
                $value = strtolower($value);
                if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
            }
            if ($key === 'postcode') {
                $value = strtoupper($value);
            }
            if ($key === 'ip_sra_number') {
                $value = preg_replace('/\D/', '', $value);
                if ($value === '') {
                    continue;
                }
            }
            $out[$key] = [
                'value' => mb_substr($value, 0, $max),
                'confidence' => in_array($f['confidence'] ?? '', ['high', 'medium', 'low'], true) ? $f['confidence'] : 'low',
                'source' => is_string($f['source'] ?? null) ? mb_substr(trim($f['source']), 0, 200) : null,
                'from' => is_string($f['from'] ?? null) ? mb_substr(trim($f['from']), 0, 150) : null,
            ];
        }

        return $out;
    }
}
