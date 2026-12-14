<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Activity entries list every changed field ("Updated: Status New → Active · …"), so they can be longer than 255 characters.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_events', fn (Blueprint $t) => $t->text('action')->change());
    }

    public function down(): void
    {
        Schema::table('audit_events', fn (Blueprint $t) => $t->string('action')->change());
    }
};
