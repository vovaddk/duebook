<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('filename');
            $table->unsignedInteger('rows_added');
            $table->unsignedInteger('rows_duplicate');
            $table->unsignedInteger('rows_outgoing');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['company_id', 'id']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('bank_import_id');
            $table->date('booked_on');
            $table->unsignedBigInteger('amount_minor');
            $table->string('counterparty')->nullable();
            $table->string('counterparty_tax_id', 32)->nullable();
            $table->string('description', 1000)->nullable();
            // Same statement uploaded twice, or two overlapping ones: the row is kept once.
            $table->char('fingerprint', 64);
            $table->string('status', 20);
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'fingerprint']);
            $table->index(['company_id', 'status', 'booked_on']);
            $table->foreign(['company_id', 'bank_import_id'])->references(['company_id', 'id'])->on('bank_imports')->restrictOnDelete();
            $table->foreign(['company_id', 'payment_id'])->references(['company_id', 'id'])->on('payments')->restrictOnDelete();
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->smallInteger('offset_days');
            $table->string('status', 20);
            $table->string('email')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // One reminder per invoice and stage, however many times the planner runs.
            $table->unique(['invoice_id', 'offset_days']);
            $table->index(['company_id', 'status']);
            $table->foreign(['company_id', 'invoice_id'])->references(['company_id', 'id'])->on('invoices')->restrictOnDelete();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            // Empty for the system itself, for example a scheduled reminder.
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label')->nullable();
            $table->json('details');
            $table->timestamp('created_at');

            $table->index(['company_id', 'id']);
            $table->index(['company_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'reminders', 'bank_transactions', 'bank_imports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
