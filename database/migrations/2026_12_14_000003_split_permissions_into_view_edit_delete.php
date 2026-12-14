<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Module access is now View / Edit / Delete. Everyone keeps what they had: each module they could open gets Edit and Delete too.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = json_decode($user->permissions, true) ?: [];
            $full = $permissions;
            foreach ($permissions as $key) {
                if (! str_contains($key, ':')) {
                    $full[] = $key.':edit';
                    $full[] = $key.':delete';
                }
            }
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode(array_values(array_unique($full)))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = array_values(array_filter(json_decode($user->permissions, true) ?: [], fn ($key) => ! str_contains($key, ':')));
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
