<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Portal logins are one of three kinds:
//   client      – the injured person, sees only the case(s) linked to the login
//   ip_partner  – a partner at the instructing firm, sees all of the firm's cases
//   ip_handler  – a file handler at the firm, approved by the partner for "own" cases or the whole "firm"
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('portal_type', 20)->nullable()->after('contact_id');
            $t->string('portal_scope', 10)->nullable()->after('portal_type');
            $t->timestamp('portal_refused_at')->nullable()->after('portal_scope');
        });
        $this->backfill();
    }

    /** Existing portal logins keep what they could see: a firm login sees the firm's cases, any other only its own case. */
    public function backfill(): void
    {
        DB::table('users')->where('role', 'client')->whereNull('portal_type')->whereNotNull('contact_id')->update(['portal_type' => 'ip_handler', 'portal_scope' => 'firm']);
        DB::table('users')->where('role', 'client')->whereNull('portal_type')->update(['portal_type' => 'client']);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['portal_type', 'portal_scope', 'portal_refused_at']));
    }
};
