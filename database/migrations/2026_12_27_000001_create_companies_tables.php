<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('legal_name');
            $table->string('tax_id', 32)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('email')->nullable();
            $table->string('iban', 34)->nullable();
            $table->char('currency', 3);
            $table->string('timezone', 64);
            $table->string('invoice_prefix', 10);
            $table->string('credit_note_prefix', 10);
            $table->unsignedSmallInteger('payment_terms_days');
            $table->unsignedInteger('default_tax_rate_bp');
            $table->boolean('reminders_enabled')->default(true);
            // Days relative to the due date, for example [-3, 1, 7, 21].
            $table->json('reminder_offsets');
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('email');
            $table->string('role', 20);
            // Only a hash is stored, so a leaked database does not hand out access.
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('companies');
    }
};
