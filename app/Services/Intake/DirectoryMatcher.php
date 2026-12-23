<?php

namespace App\Services\Intake;

use App\Models\CrmRecord;

/**
 * Links names the AI found to records already in the directory.
 * Instructing party: SRA number, then email domain, then phone, then name.
 * Expert: name, ignoring titles.
 */
class DirectoryMatcher
{
    /** Email providers anyone can use: their domain says nothing about the firm. */
    private const PUBLIC_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'hotmail.co.uk', 'live.com', 'live.co.uk',
        'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'btinternet.com', 'msn.com', 'sky.com', 'virginmedia.com', 'mldoctors.com', 'mldoctors.co.uk'];

    /**
     * @param  array  $fields  cleaned AI fields (key => [value, …])
     * @param  string  $senderEmail  address the email came from, if any
     */
    public function match(array $fields, string $senderEmail = ''): array
    {
        return [
            'instructing_party' => $this->ip($fields, $senderEmail),
            'expert' => $this->expert($fields['expert']['value'] ?? null),
        ];
    }

    private function ip(array $fields, string $senderEmail): ?array
    {
        $name = $fields['instructing_party']['value'] ?? null;
        $sra = $fields['ip_sra_number']['value'] ?? null;
        $phone = self::digits($fields['ip_phone']['value'] ?? '');
        $domains = array_values(array_unique(array_filter(array_map([self::class, 'domain'], [
            $fields['ip_email']['value'] ?? '', $fields['file_handler_email']['value'] ?? '', $senderEmail,
        ]))));
        if (! $name && ! $sra && ! $domains && ! $phone) {
            return null;
        }

        $ips = CrmRecord::where('module', 'contacts')->where('data->type', 'Solicitor')->get(['id', 'title', 'data']);
        $found = null;
        $how = null;
        if ($sra) {
            $found = $ips->first(fn ($c) => self::digits($c->data['sra_id'] ?? '') === $sra);
            $how = 'SRA number';
        }
        if (! $found && $domains) {
            $found = $ips->first(fn ($c) => array_intersect($domains, array_filter([self::domain($c->data['email'] ?? ''), self::domain($c->data['secretary_email'] ?? '')])));
            $how = 'email address';
        }
        if (! $found && strlen($phone) >= 10) {
            $found = $ips->first(fn ($c) => collect([$c->data['phone'] ?? '', $c->data['mobile'] ?? ''])
                ->contains(fn ($p) => strlen(self::digits($p)) >= 10 && substr(self::digits($p), -10) === substr($phone, -10)));
            $how = 'phone number';
        }
        if (! $found && $name) {
            [$found, $how] = $this->byName($ips, $name, [self::class, 'firmKey']);
        }

        return $found
            ? ['status' => 'matched', 'id' => $found->id, 'name' => $found->title, 'how' => $how, 'ai_name' => $name]
            : ['status' => $name ? 'new' : 'none', 'id' => null, 'name' => $name, 'how' => null, 'ai_name' => $name];
    }

    private function expert(?string $name): ?array
    {
        if (! $name) {
            return null;
        }
        $experts = CrmRecord::where('module', 'contacts')->where('data->type', 'Expert')->get(['id', 'title', 'data']);
        [$found, $how] = $this->byName($experts, $name, [self::class, 'personKey']);

        return $found
            ? ['status' => 'matched', 'id' => $found->id, 'name' => $found->title, 'how' => $how, 'ai_name' => $name]
            : ['status' => 'new', 'id' => null, 'name' => $name, 'how' => null, 'ai_name' => $name];
    }

    private function byName($records, string $name, callable $key): array
    {
        $want = $key($name);
        if ($want === '') {
            return [null, null];
        }
        if ($exact = $records->first(fn ($c) => $key($c->title) === $want)) {
            return [$exact, 'name'];
        }
        $best = null;
        $bestScore = 0;
        foreach ($records as $c) {
            $have = $key($c->title);
            if ($have === '') {
                continue;
            }
            similar_text($want, $have, $score);
            if (strlen($want) >= 5 && strlen($have) >= 5 && (str_starts_with($have, $want) || str_starts_with($want, $have))) {
                $score = max($score, 92);
            }
            if ($score > $bestScore) {
                [$best, $bestScore] = [$c, $score];
            }
        }

        return $bestScore >= 88 ? [$best, 'similar name'] : [null, null];
    }

    /** "Bott & Co Solicitors Ltd" and "Bott and Co" become the same key. */
    public static function firmKey(string $name): string
    {
        $s = strtolower(html_entity_decode($name, ENT_QUOTES | ENT_HTML5));
        $s = str_replace('&', ' and ', $s);
        $s = preg_replace('/[^a-z0-9 ]+/', ' ', $s);
        $stop = ['solicitors', 'solicitor', 'llp', 'ltd', 'limited', 'plc', 'law', 'legal', 'services', 'the', 'co', 'company', 'uk', 'group', 'firm', 'and', 'lawyers'];
        $words = array_diff(preg_split('/\s+/', trim($s)), $stop);

        return implode(' ', $words);
    }

    /** A person's name without its title: "Mr Mohammed Iqbal" becomes "Mohammed Iqbal". */
    public static function withoutTitle(?string $name): string
    {
        return trim(preg_replace('/^(?:(?:dr|mr|mrs|ms|miss|prof|professor|sir)\b\.?\s+)+/i', '', trim(preg_replace('/\s+/', ' ', (string) $name))));
    }

    /** The Directory expert with this name, ignoring titles. Null when two experts differ only by title, so nobody is guessed. */
    public static function expertNamed(iterable $experts, ?string $name): ?CrmRecord
    {
        $experts = collect($experts);
        if ($exact = $experts->firstWhere('title', trim((string) $name))) {
            return $exact;
        }
        $want = mb_strtolower(self::withoutTitle($name));
        $found = $want === '' ? collect() : $experts->filter(fn ($c) => mb_strtolower(self::withoutTitle($c->title)) === $want);

        return $found->count() === 1 ? $found->first() : null;
    }

    /** "Dr Amelia J. Hart" and "Amelia Hart" become the same key. */
    public static function personKey(string $name): string
    {
        $s = strtolower(preg_replace('/[^A-Za-z\- ]+/', ' ', $name));
        $words = array_diff(preg_split('/\s+/', trim($s)), ['dr', 'mr', 'mrs', 'ms', 'miss', 'prof', 'professor', 'sir', 'consultant']);
        $words = array_values(array_filter($words, fn ($w) => strlen($w) > 1));

        // First and last name only: middle names and initials vary between letters.
        return count($words) > 2 ? $words[0].' '.end($words) : implode(' ', $words);
    }

    private static function domain(?string $email): string
    {
        $domain = strtolower(trim((string) substr(strrchr((string) $email, '@') ?: '', 1)));

        return $domain !== '' && ! in_array($domain, self::PUBLIC_DOMAINS, true) ? $domain : '';
    }

    private static function digits(?string $s): string
    {
        return preg_replace('/\D/', '', (string) $s);
    }
}
