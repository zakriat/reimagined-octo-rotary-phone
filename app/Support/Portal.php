<?php

namespace App\Support;

use App\Models\CrmRecord;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who sees which case in the client portal.
 *  - Client (injured person): the case(s) linked to the login on the case page.
 *  - IP Partner: every case the firm instructed.
 *  - IP File Handler: the firm's cases whose File handler email is theirs, or every firm case if the partner allowed it.
 */
class Portal
{
    /** Names are compared ignoring capitals and outer spaces. */
    public static function key(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /** All cases, keyed by nothing, that the firm instructed (matched on the instructing party name). */
    private static function firmCases(?CrmRecord $firm): Collection
    {
        // Only an instructing party's name is kept unique, so no other kind of contact may match cases by name.
        if (($firm?->data['type'] ?? null) !== 'Solicitor') {
            return collect();
        }

        return CrmRecord::where('module', 'cases')->get(['id', 'data'])
            ->filter(fn ($c) => self::key($c->data['instructing_party'] ?? '') === self::key($firm->title));
    }

    /** Ids of the cases this portal login can see. */
    public static function caseIds(User $user): array
    {
        $ids = match ($user->portalType()) {
            'client' => DB::table('case_access')->where('user_id', $user->id)->pluck('case_id')->all(),
            'ip_partner' => self::firmCases($user->firm)->pluck('id')->all(),
            'ip_handler' => self::firmCases($user->firm)
                ->when($user->portal_scope !== 'firm', fn ($cases) => $cases->filter(fn ($c) => self::key($c->data['file_handler_email'] ?? '') === self::key($user->email)))
                ->pluck('id')->all(),
            default => [],
        };

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public static function canSee(User $user, int $caseId): bool
    {
        return in_array($caseId, self::caseIds($user), true);
    }
}
