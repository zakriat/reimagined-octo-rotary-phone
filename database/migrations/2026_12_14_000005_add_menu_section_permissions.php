<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// MI Reports, Calendar and Company Financials now have their own permissions. Staff keep what
// they could see before: everyone had MI Reports and Calendar; Finance users had Company Financials.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('users')->where('role', 'staff')->get(['id', 'permissions']) as $user) {
            $permissions = json_decode((string) $user->permissions, true) ?: [];
            $add = ['mi_reports', 'calendar'];
            if (in_array('invoices', $permissions, true)) {
                $add[] = 'company_financials';
                if (in_array('invoices:edit', $permissions, true)) {
                    $add[] = 'company_financials:edit';
                }
            }
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode(array_values(array_unique([...$permissions, ...$add])))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $user) {
            $permissions = array_values(array_filter(json_decode((string) $user->permissions, true) ?: [],
                fn ($key) => ! in_array(explode(':', $key)[0], ['mi_reports', 'calendar', 'company_financials'], true)));
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
