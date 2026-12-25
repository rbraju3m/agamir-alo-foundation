<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('number_sequences')->insert([['name' => 'transactions'], ['name' => 'receipts'], ['name' => 'vouchers']]);

        Schema::create('funds', function (Blueprint $table) {
            $this->named($table);
            $table->string('system_key', 30)->nullable()->unique();
            $table->boolean('is_restricted')->default(false);
            $this->tracking($table);
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $this->named($table);
            $this->tracking($table);
        });

        Schema::create('categories', function (Blueprint $table) {
            $this->named($table, false);
            $table->string('type', 10);
            $table->string('system_key', 30)->nullable()->unique();
            $this->tracking($table);
            $table->unique(['type', 'name_bn']);
        });

        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 100)->unique();
            $table->string('name_en', 100)->nullable();
            $table->string('type', 15);
            $table->string('provider', 100)->nullable();
            $table->text('identifier_encrypted')->nullable();
            // There is no balance column: a balance is always calculated.
            $table->date('opened_on');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        Schema::create('account_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['financial_account_id', 'fund_id']);
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->index();
            $table->string('mobile', 15)->nullable()->index();
            $table->string('address', 500)->nullable();
            $table->text('nid_encrypted')->nullable();
            $table->char('nid_hash', 64)->nullable()->unique();
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            $table->string('type', 15);
            $table->string('status', 10);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2);
            $table->boolean('is_reversal')->default(false);
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('transactions')->restrictOnDelete();
            // What the entry does to its account. The database calculates it, so it cannot disagree with the amount.
            $table->decimal('effect', 14, 2)->storedAs("case when (type in ('income', 'transfer_in')) = (is_reversal = 0) then amount else -amount end");
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('party_name', 150)->nullable();
            $table->char('transfer_group', 36)->nullable()->index();
            $table->unsignedInteger('document_no')->nullable();
            $table->string('reference_no', 100)->nullable()->index();
            $table->string('description', 500)->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('return_reason', 500)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->char('request_key', 36)->nullable()->unique();
            $this->tracking($table);
            $table->unique(['type', 'document_no']);
            $table->index(['transaction_date', 'id']);
            $table->index(['status', 'transaction_date']);
            $table->index(['financial_account_id', 'transaction_date']);
            $table->index(['fund_id', 'transaction_date']);
            $table->index(['category_id', 'transaction_date']);
            $table->index(['member_id', 'transaction_date']);
            $table->index(['beneficiary_id', 'transaction_date']);
        });
        DB::statement('alter table transactions add constraint transactions_amount_above_zero check (amount > 0)');
        DB::statement('alter table account_openings add constraint account_openings_not_below_zero check (amount >= 0)');

        Schema::create('transaction_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $this->tracking($table);
        });

        Schema::create('reversal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('status', 10)->default('waiting')->index();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('account_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->date('as_of');
            $table->decimal('statement_balance', 14, 2);
            $table->decimal('book_balance', 14, 2);
            $table->decimal('difference', 14, 2);
            $table->string('reason', 500)->nullable();
            $this->tracking($table);
        });
    }

    public function down(): void
    {
        foreach (['account_reconciliations', 'reversal_requests', 'transaction_attachments', 'transactions', 'beneficiaries', 'account_openings', 'financial_accounts', 'categories', 'payment_methods', 'funds'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::table('number_sequences')->whereIn('name', ['transactions', 'receipts', 'vouchers'])->delete();
    }

    private function named(Blueprint $table, bool $unique = true): void
    {
        $table->id();
        $name = $table->string('name_bn', 100);
        $unique ? $name->unique() : null;
        $table->string('name_en', 100)->nullable();
        $table->unsignedInteger('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
    }

    private function tracking(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestamps();
    }
};
