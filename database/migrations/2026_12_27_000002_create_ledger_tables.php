<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables that others refer to have a unique (company_id, id) pair, and the references use both
 * columns. The database itself then refuses a link from one company's row to another's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('tax_id', 32)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('locale', 5);
            $table->unsignedSmallInteger('payment_terms_days')->nullable();
            $table->boolean('reminders_enabled')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'name']);
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_value')->default(0);

            $table->primary(['company_id', 'kind', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('kind', 20);
            $table->string('status', 20);
            $table->unsignedBigInteger('corrects_invoice_id')->nullable();
            $table->string('correction_reason', 500)->nullable();

            $table->string('number', 40)->nullable();
            $table->unsignedSmallInteger('number_year')->nullable();
            $table->unsignedInteger('number_seq')->nullable();

            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->unsignedSmallInteger('payment_terms_days');
            $table->char('currency', 3);
            $table->string('discount_type', 10);
            $table->unsignedBigInteger('discount_value')->default(0);
            $table->string('notes', 1000)->nullable();

            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->json('tax_breakdown');

            // Copies of both parties' details as they were on the day of issue.
            $table->json('seller')->nullable();
            $table->json('buyer')->nullable();

            // Two people editing one draft: the second save is refused instead of overwriting.
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'id']);
            $table->unique(['company_id', 'number']);
            $table->unique(['company_id', 'kind', 'number_year', 'number_seq']);
            $table->index(['company_id', 'customer_id']);
            $table->index(['company_id', 'status', 'due_date']);
            $table->index('corrects_invoice_id');
            $table->foreign(['company_id', 'customer_id'])->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'corrects_invoice_id'])->references(['company_id', 'id'])->on('invoices')->restrictOnDelete();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            // On a credit note: the invoice line it takes back.
            $table->foreignId('source_line_id')->nullable()->constrained('invoice_lines')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 500);
            $table->unsignedBigInteger('quantity_milli');
            $table->string('unit', 20)->nullable();
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedInteger('tax_rate_bp');
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('discount_minor');
            $table->unsignedBigInteger('net_minor');

            $table->unique(['invoice_id', 'position']);
            $table->index('source_line_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('kind', 20);
            // For a refund or reversal: the payment it undoes.
            $table->unsignedBigInteger('refund_of_id')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('received_on');
            $table->string('method', 20);
            $table->string('reference', 140)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['company_id', 'id']);
            $table->index(['company_id', 'customer_id', 'received_on']);
            $table->index('refund_of_id');
            $table->foreign(['company_id', 'customer_id'])->references(['company_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['company_id', 'refund_of_id'])->references(['company_id', 'id'])->on('payments')->restrictOnDelete();
        });

        Schema::create('allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('invoice_id');
            // Positive moves money onto the invoice, negative takes it off again.
            $table->bigInteger('amount_minor');
            $table->string('reason', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index('payment_id');
            $table->index('invoice_id');
            $table->foreign(['company_id', 'payment_id'])->references(['company_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign(['company_id', 'invoice_id'])->references(['company_id', 'id'])->on('invoices')->restrictOnDelete();
        });

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->uuid('key');
            $table->string('operation', 40);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('result_id')->nullable();
            $table->timestamp('created_at');

            $table->primary(['company_id', 'key']);
        });

        Schema::create('invoice_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            // Empty when the link was made for a reminder email.
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('invoice_id');
            $table->foreign(['company_id', 'invoice_id'])->references(['company_id', 'id'])->on('invoices')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['invoice_links', 'idempotency_keys', 'allocations', 'payments', 'invoice_lines', 'invoices', 'number_sequences', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
