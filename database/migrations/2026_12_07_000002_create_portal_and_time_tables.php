<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_access', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('crm_records')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unique(['case_id', 'user_id']);
        });
        Schema::create('case_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('crm_records')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('time_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('crm_records')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->timestamp('started_at');
            $t->timestamp('ended_at')->nullable();
            $t->unsignedInteger('seconds')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['time_entries', 'case_messages', 'case_access'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
