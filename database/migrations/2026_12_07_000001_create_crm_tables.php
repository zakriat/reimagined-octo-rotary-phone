<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('staff');
            $t->boolean('active')->default(false);
            $t->json('permissions')->nullable();
        });
        Schema::create('crm_records', function (Blueprint $t) {
            $t->id();
            $t->string('module')->index();
            $t->foreignId('case_id')->nullable()->constrained('crm_records')->restrictOnDelete();
            $t->string('reference')->nullable()->unique();
            $t->string('title');
            $t->string('status')->nullable()->index();
            $t->date('due_date')->nullable()->index();
            $t->unsignedBigInteger('amount_minor')->nullable();
            $t->json('data');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
        });
        Schema::create('case_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('crm_records')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('crm_records')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->string('name');
            $t->string('path');
            $t->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action');
            $t->foreignId('record_id')->nullable()->constrained('crm_records')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['company_settings', 'audit_events', 'documents', 'case_notes', 'crm_records'] as $table) {
            Schema::dropIfExists($table);
        } Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'active', 'permissions']));
    }
};
