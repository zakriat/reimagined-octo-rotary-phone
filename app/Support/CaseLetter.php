<?php

namespace App\Support;

use App\Models\CrmRecord;
use Illuminate\Support\Carbon;

/**
 * Builds the values the old system's letters expect ($case, $appointment, $expert, $reportType, $diagnostic, $rehab,
 * $company) from a medical case, its latest linked DX/RX referral and the Directory. Missing values are null, so each
 * letter shows its own fallback text ("N/A", "To be confirmed", …).
 */
class CaseLetter
{
    /** Template code → letter view. The invoices are not available yet. */
    public const VIEWS = [
        'instructions_letter_me' => 'letters.instructions-letter-me',
        'appointment_letter_client' => 'letters.appointment-letter-client',
        'appointment_letter_ip' => 'letters.appointment-letter-ip',
        'instructions_letter_diagnostic' => 'letters.instructions-letter-diagnostic',
        'instructions_letter_rehab' => 'letters.instructions-letter-rehab',
    ];

    /** Expert names that mean "nobody yet". */
    private const NO_EXPERT = ['tbc', 'unassigned expert', 'to be confirmed'];

    public static function data(CrmRecord $case): array
    {
        $d = $case->data ?? [];
        $expert = self::expert($d['expert'] ?? null);
        $client = self::client($case);
        $party = self::party($d['instructing_party'] ?? null);
        $accident = self::date($d['accident_date'] ?? null);

        return self::expertLetter($case, $client, $party, $accident) + [
            'case' => (object) [
                'id' => $case->id,
                'our_ref' => $case->reference ?? '#'.$case->id,
                'ip_reference_no' => self::text($d['ip_reference'] ?? null),
                'accident_date' => $accident,
                'client' => $client,
                'instructingParty' => $party,
                'currentAppointment' => $expert ? (object) ['medicalExpert' => $expert] : null,
            ],
            'appointment' => (object) [
                'appointment_date' => self::date($d['appointment_date'] ?? null),
                'appointment_time' => ($time = self::date($d['appointment_time'] ?? null)) ? $time->format('H:i') : null,
                'venue_name' => self::text($d['venue_name'] ?? null),
                'venue_address' => self::text($d['venue_address'] ?? null),
                'venue_type' => self::text($d['venue_type'] ?? null),
                'medicalExpert' => $expert,
            ],
            'expert' => $expert,
            'reportType' => $case->shown('report_type', 'Medical'),
            'diagnostic' => self::diagnostic($case),
            'rehab' => self::rehab($case),
            'company' => (object) ['company_phone' => null],
        ];
    }

    /**
     * The values the live site's expert instruction letter reads, built as it built them: dotted lines for anything
     * missing, the client's title before their name, the expert as named on the case, and the instructing party's
     * name in bold with its address, phone and email under it.
     */
    private static function expertLetter(CrmRecord $case, object $client, ?object $party, ?Carbon $accident): array
    {
        $d = $case->data ?? [];
        $dots = '.....................';
        $ip = $dots;
        if ($party) {
            $lines = ['<strong>'.e($party->name).'</strong>'];
            if ($party->address) {
                $lines[] = e($party->address);
            }
            if ($party->phone) {
                $lines[] = 'Tel:&nbsp;'.e($party->phone);
            }
            if ($party->email) {
                $lines[] = 'Email:&nbsp;'.e($party->email);
            }
            $ip = implode('<br>', $lines);
        }
        $expert = self::text($d['expert'] ?? null);

        return [
            'ourReference' => $case->reference ?? 'MLD..................',
            'solicitorReference' => self::text($d['ip_reference'] ?? null) ?? $dots,
            'clientName' => trim(self::text($d['client_title'] ?? null).' '.$client->full_name),
            'clientDOB' => $client->dob?->format('d/m/Y') ?? $dots,
            'incidentDate' => $accident?->format('d/m/Y') ?? $dots,
            'clientAddress' => $client->full_address ?? $dots,
            'instructingPartyDetails' => $ip,
            'claimantContact' => $client->mobile ?? $client->landline ?? $dots,
            'expertName' => $expert && ! in_array(strtolower($expert), self::NO_EXPERT, true) ? $expert : $dots,
            'companyName' => 'ML Doctors',
        ];
    }

    private static function client(CrmRecord $case): object
    {
        $d = $case->data ?? [];
        $name = self::text($d['client_name'] ?? null) ?? self::text($case->title);
        $line1 = self::text($d['address'] ?? ($d['address_line_1'] ?? null));
        // Older records often hold the whole address in the first line; don't repeat the town or postcode.
        $notIn = fn ($value) => ($value = self::text($value)) && ! ($line1 && stripos($line1, $value) !== false) ? $value : null;
        $line2 = $notIn($d['address_line_2'] ?? null);
        $city = $notIn($d['city'] ?? null);
        $postcode = $notIn($d['postcode'] ?? null);
        $parts = $name ? preg_split('/\s+/', $name) : [];

        return (object) [
            'full_name' => $name,
            'first_name' => count($parts) > 1 ? implode(' ', array_slice($parts, 0, -1)) : ($parts[0] ?? null),
            'last_name' => count($parts) > 1 ? end($parts) : null,
            'dob' => self::date($d['date_of_birth'] ?? null),
            'address_line_1' => $line1,
            'address_line_2' => $line2,
            'city' => $city,
            'postcode' => $postcode,
            'full_address' => implode(', ', array_filter([$line1, $line2, $city, $postcode])) ?: null,
            'mobile' => self::text($d['phone'] ?? ($d['mobile'] ?? null)),
            'landline' => self::text($d['landline'] ?? null),
        ];
    }

    /** The instructing party, with its address and contact details from the Directory when it is there. */
    private static function party(?string $name): ?object
    {
        if (! $name = self::text($name)) {
            return null;
        }
        $contact = CrmRecord::where('module', 'contacts')->where('data->name', $name)->latest('id')->first()?->data ?? [];

        return (object) [
            'name' => $name,
            'address' => self::text($contact['address'] ?? null),
            'phone' => self::text($contact['phone'] ?? null),
            'email' => self::text($contact['email'] ?? null),
        ];
    }

    /** The case's expert, named as in the Directory ("Dr Amir Khan") when found there. */
    private static function expert(?string $name): ?object
    {
        $name = self::text($name);
        if (! $name || in_array(strtolower($name), self::NO_EXPERT, true)) {
            return null;
        }
        $contact = CrmRecord::where('module', 'contacts')->where('data->type', 'Expert')->get(['id', 'data'])
            ->first(fn ($c) => in_array(strtolower($name), [strtolower($c->data['name'] ?? ''), strtolower(preg_replace('/^\S+\s+/', '', $c->data['name'] ?? ''))], true));
        $display = self::text($contact?->data['name'] ?? null) ?? $name;

        return (object) ['title' => null, 'name' => $display, 'display_name' => $display, 'address' => null,
            'practice_name' => self::text($contact?->data['practice_name'] ?? null)];
    }

    private static function diagnostic(CrmRecord $case): object
    {
        $dx = self::linked($case, 'diagnostics');

        return (object) [
            'diagnostic_tests' => $dx?->shown('diag_list') ?? $dx?->shown('diagnostic_type') ?? $case->shown('diag_list'),
            'notes' => self::text($dx?->data['notes'] ?? null),
            'diagnosticCompany' => ($company = self::first($dx?->data['diag_company'] ?? null, $dx?->data['provider'] ?? null,
                $case->data['diag_party_name'] ?? null, $case->data['diag_company'] ?? null)) ? (object) ['party_name' => $company] : null,
        ];
    }

    private static function rehab(CrmRecord $case): object
    {
        $rx = self::linked($case, 'rehab');

        return (object) [
            'effective_treatment_type' => $rx?->shown('rehab_treatment_type') ?? $rx?->shown('rehab_treatment') ?? $case->shown('rehab_treatment_type'),
            'number_of_sessions' => self::first($rx?->data['rehab_sessions'] ?? null, $rx?->data['sessions'] ?? null, $case->data['rehab_sessions'] ?? null),
            'rehabCompany' => ($company = self::first($rx?->data['rehab_company'] ?? null, $rx?->data['provider'] ?? null,
                $case->data['rehab_party_name'] ?? null, $case->data['rehab_company'] ?? null)) ? (object) ['party_name' => $company] : null,
        ];
    }

    /** The newest DX/RX referral linked to the case. */
    private static function linked(CrmRecord $case, string $module): ?CrmRecord
    {
        return CrmRecord::where('module', $module)->where('case_id', $case->id)->latest('id')->first();
    }

    private static function first(...$values): ?string
    {
        foreach ($values as $value) {
            if ($value = self::text($value)) {
                return $value;
            }
        }

        return null;
    }

    private static function text($value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    private static function date($value): ?Carbon
    {
        $value = self::text($value);

        return $value ? rescue(fn () => Carbon::parse($value), null, false) : null;
    }
}
