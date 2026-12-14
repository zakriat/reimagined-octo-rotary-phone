<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Directory access is now three rows: Medical Experts, Clients and Master Directories.
// Anyone with directory access gets the same View / Edit / Delete on all three.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = json_decode((string) $user->permissions, true) ?: [];
            $out = [];
            foreach ($permissions as $key) {
                [$base, $level] = array_pad(explode(':', $key, 2), 2, null);
                if ($base === 'contacts') {
                    foreach (['experts', 'clients', 'directories'] as $section) {
                        $out[] = $level ? $section.':'.$level : $section;
                    }
                } else {
                    $out[] = $key;
                }
            }
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode(array_values(array_unique($out)))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $out = [];
            foreach (json_decode((string) $user->permissions, true) ?: [] as $key) {
                [$base, $level] = array_pad(explode(':', $key, 2), 2, null);
                $out[] = in_array($base, ['experts', 'clients', 'directories'], true) ? ($level ? 'contacts:'.$level : 'contacts') : $key;
            }
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode(array_values(array_unique($out)))]);
        }
    }
};
