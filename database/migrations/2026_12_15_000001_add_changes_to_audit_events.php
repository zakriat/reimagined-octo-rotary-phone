<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each changed field of an "Updated: …" entry (field, old, new), for the Before → After table in Activity History. */
    public function up(): void
    {
        Schema::table('audit_events', function (Blueprint $t) {
            $t->json('changes')->nullable()->after('action');
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', function (Blueprint $t) {
            $t->dropColumn('changes');
        });
    }
};
