<?php

namespace App\Support;

use App\Models\CrmRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Earlier cases for the same client, shown as "Prior Case Records Detected" on the case.
 *
 * The client name must be the same or nearly the same (titles, punctuation, word order and a letter or two
 * of spelling are ignored). On top of that the evidence is weighed:
 *   strong     - same date of birth, same phone number, same claim (IP ref, or accident date + IP)
 *   supporting - same postcode, same client email
 *
 *  - Match ('match'):           same DOB with the same name, or with a similar name and strong evidence;
 *                               or no DOB to compare but the same phone and the same claim.
 *  - Likely match ('possible'): needs a person to check, e.g. no DOB on one case, a DOB that differs only
 *                               slightly (a typo) or a different DOB while the phone or claim is the same.
 *  - Not shown:                 a different DOB and nothing else in common, or a different name.
 */
class PriorCases
{
    public const LIMIT = 10;

    private const TITLES = ['mr', 'mrs', 'ms', 'miss', 'mx', 'dr', 'prof', 'master', 'sir', 'madam'];

    /**
     * @return Collection<int, array{case: CrmRecord, kind: string, reasons: list<string>, name: string, dob: string, matched: list<string>}>
     *   kind 'match' or 'possible'; name 'same' or 'similar'; dob 'same', 'missing' or 'differs';
     *   matched: what is the same, in short words for the card ("date of birth", "phone", "IP ref", …).
     */
    public static function for(CrmRecord $case): Collection
    {
        $me = self::profile($case);
        if (! $me['tokens']) {
            return collect();
        }

        return self::candidates($case, $me)
            ->map(fn (CrmRecord $other) => self::compare($me, self::profile($other), $other))
            ->filter()
            ->sortBy(fn ($p) => [$p['kind'] === 'match' ? 0 : 1, -$p['score'], -$p['case']->created_at?->timestamp])
            ->take(self::LIMIT)
            ->map(fn ($p) => array_diff_key($p, ['score' => 1]))
            ->values();
    }

    /** Cases that could match: same surname or first name, or the same IP ref, postcode or phone. */
    private static function candidates(CrmRecord $case, array $me): Collection
    {
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';

        // Medical cases plus RX/DX records (Rehab/RX and Diagnostic records with a reference of their own);
        // referrals attached to this case are part of it, not earlier cases.
        return CrmRecord::withArchived()
            ->where(fn ($q) => $q->where('module', 'cases')
                ->orWhere(fn ($q) => $q->whereIn('module', ['rehab', 'diagnostics'])->whereNotNull('reference')))
            ->whereKeyNot($case->id)
            ->where(fn ($q) => $q->whereNull('case_id')->orWhere('case_id', '!=', $case->id))
            ->where(function ($q) use ($me, $like) {
                foreach (array_unique([$me['tokens'][0], end($me['tokens'])]) as $token) {
                    if (mb_strlen($token) >= 2) {
                        $q->orWhereRaw('LOWER(title) LIKE ?', [$like($token)]);
                    }
                }
                // Rough text search in the stored JSON (lower-cased); the exact checks are done in compare().
                $needles = array_map(fn ($phone) => substr($phone, -4), $me['phones']);
                foreach ([$me['postcode'], $me['ip_ref']] as $value) {
                    preg_match_all('/[A-Z0-9]{3,}/', $value, $m);
                    if ($m[0]) {
                        $needles[] = collect($m[0])->sortByDesc(fn ($run) => strlen($run))->first();
                    }
                }
                foreach (array_unique($needles) as $needle) {
                    $q->orWhereRaw('LOWER(CAST(data AS CHAR)) LIKE ?', [$like(mb_strtolower($needle))]);
                }
            })
            ->latest('created_at')
            ->limit(500)
            ->get();
    }

    private static function compare(array $me, array $o, CrmRecord $other): ?array
    {
        $name = self::nameRelation($me['tokens'], $o['tokens']);
        if (! $name) {
            return null;
        }

        // label => [weight, short word for the card's "Matched on" line]
        $evidence = [];
        if ($me['phones'] && array_intersect($me['phones'], $o['phones'])) {
            $evidence['Same phone'] = ['strong', 'phone'];
        }
        if ($me['ip_ref'] !== '' && $me['ip_ref'] === $o['ip_ref']) {
            $evidence['Same claim (IP ref)'] = ['strong', 'IP ref'];
        } elseif ($me['accident'] !== '' && $me['accident'] === $o['accident'] && $me['ip'] !== '' && $me['ip'] === $o['ip']) {
            $evidence['Same accident date & IP'] = ['strong', 'accident date & IP'];
        }
        if ($me['postcode'] !== '' && $me['postcode'] === $o['postcode']) {
            $evidence['Same postcode'] = ['supporting', 'postcode'];
        }
        if ($me['email'] !== '' && $me['email'] === $o['email']) {
            $evidence['Same email'] = ['supporting', 'email'];
        }
        $strong = count(array_filter($evidence, fn ($e) => $e[0] === 'strong'));

        $dob = self::dobRelation($me['dob'], $o['dob']);
        $kind = match ($dob) {
            'same' => $name === 'same' || $strong >= 1 ? 'match' : 'possible',
            'missing' => $strong >= 2 ? 'match' : ($name === 'same' || $strong >= 1 ? 'possible' : null),
            'near' => $evidence ? 'possible' : null,
            default => $strong >= 1 ? 'possible' : null,
        };
        if (! $kind) {
            return null;
        }

        $reasons = [$name === 'same' ? 'Same name' : 'Name spelt differently ('.$o['display'].')'];
        $reasons[] = match ($dob) {
            'same' => 'Same date of birth',
            'missing' => 'No date of birth',
            default => 'DOB differs ('.self::dmy($o['dob']).' vs '.self::dmy($me['dob']).')',
        };

        return ['case' => $other, 'kind' => $kind, 'reasons' => array_merge($reasons, array_keys($evidence)),
            'name' => $name, 'dob' => in_array($dob, ['same', 'missing'], true) ? $dob : 'differs',
            'matched' => array_merge($dob === 'same' ? ['date of birth'] : [], array_column($evidence, 1)),
            'score' => ($dob === 'same' ? 3 : 0) + 2 * $strong + count($evidence) - $strong];
    }

    private static function profile(CrmRecord $case): array
    {
        $d = $case->data ?? [];
        $display = trim(preg_replace('/\s+/', ' ', (string) ($d['client_name'] ?? $case->title)));
        $plain = preg_replace(['/[\'’`.]/u', '/[^\p{L}\p{N}]+/u'], ['', ' '], mb_strtolower($display));
        $tokens = array_values(array_filter(explode(' ', $plain), fn ($t) => $t !== ''));
        while (count($tokens) > 1 && in_array($tokens[0], self::TITLES, true)) {
            array_shift($tokens);
        }
        $dob = trim((string) ($d['date_of_birth'] ?? ''));

        return [
            'display' => preg_replace('/^(?:(?:'.implode('|', self::TITLES).')\.?\s+)+/i', '', $display),
            'tokens' => $tokens,
            'dob' => strtotime($dob) ? date('Y-m-d', strtotime($dob)) : '',
            'phones' => self::phones(($d['phone'] ?? '').' / '.($d['landline'] ?? '').' / '.($d['mobile'] ?? '')),
            'email' => mb_strtolower(trim((string) ($d['client_email'] ?? ''))),
            'postcode' => strtoupper(preg_replace('/\s+/', '', (string) ($d['postcode'] ?? ''))),
            'ip_ref' => strtoupper(preg_replace('/\s+/', '', (string) ($d['ip_reference'] ?? ''))),
            'ip' => mb_strtolower(trim((string) ($d['instructing_party'] ?? ''))),
            'accident' => strtotime((string) ($d['accident_date'] ?? '')) ? date('Y-m-d', strtotime($d['accident_date'])) : '',
        ];
    }

    /** UK numbers as their last 10 digits, so "0744 818 4805", "+44 7448 184805" and "07448184805" are equal. */
    private static function phones(string $value): array
    {
        $phones = [];
        foreach (preg_split('/[a-z,;\/|&]+|\s[-–]\s/i', $value) as $chunk) {
            $digits = preg_replace('/\D/', '', $chunk);
            if (strlen($digits) >= 10) {
                $phones[] = substr($digits, -10);
            }
        }

        return array_values(array_unique($phones));
    }

    /** 'same', 'similar' (titles, punctuation, order or a small spelling difference) or null. */
    private static function nameRelation(array $a, array $b): ?string
    {
        if (! $a || ! $b) {
            return null;
        }
        if ($a === $b) {
            return 'same';
        }
        $sa = $a;
        $sb = $b;
        sort($sa);
        sort($sb);
        if ($sa === $sb) {
            return 'same';
        }
        if (count($a) < 2 || count($b) < 2) {
            return null;
        }
        $close = fn (string $x, string $y) => $x === $y || levenshtein($x, $y) <= match (true) {
            min(mb_strlen($x), mb_strlen($y)) >= 6 => 2,
            min(mb_strlen($x), mb_strlen($y)) >= 4 => 1,
            default => 0,
        };
        [$af, $al, $bf, $bl] = [$a[0], end($a), $b[0], end($b)];

        return ($close($af, $bf) && $close($al, $bl)) || ($close($af, $bl) && $close($al, $bf)) ? 'similar' : null;
    }

    /** 'same', 'missing', 'near' (one of day/month/year differs, or day and month swapped) or 'different'. */
    private static function dobRelation(string $a, string $b): string
    {
        if ($a === '' || $b === '') {
            return 'missing';
        }
        if ($a === $b) {
            return 'same';
        }
        [$ay, $am, $ad] = explode('-', $a);
        [$by, $bm, $bd] = explode('-', $b);
        $differs = ($ay !== $by) + ($am !== $bm) + ($ad !== $bd);
        if ($differs === 1 || ($ay === $by && $ad === $bm && $am === $bd)) {
            return 'near';
        }

        return 'different';
    }

    private static function dmy(string $date): string
    {
        return $date === '' ? 'not recorded' : Carbon::parse($date)->format('d/m/Y');
    }
}
