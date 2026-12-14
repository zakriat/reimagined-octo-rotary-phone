<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Records where a case document was uploaded (e.g. Expert Documents) and its type (e.g. Medical Report). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->string('source', 40)->nullable()->after('path');
            $t->string('category', 100)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->dropColumn(['source', 'category']);
        });
    }
};
