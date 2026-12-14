<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A client portal login belongs to an instructing party (a Clients directory entry) and sees that firm's cases.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('contact_id')->nullable()->after('role')->constrained('crm_records')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('contact_id');
        });
    }
};
