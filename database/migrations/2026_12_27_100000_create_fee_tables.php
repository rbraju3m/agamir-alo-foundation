<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_type_id')->constrained()->restrictOnDelete();
            // Always the first day of a month.
            $table->date('effective_from');
            $table->boolean('is_applicable')->default(true);
            $table->decimal('amount', 14, 2);
            $this->tracking($table);
            $table->unique(['member_type_id', 'effective_from']);
        });

        Schema::create('fee_exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->date('from_month');
            $table->date('to_month')->nullable();
            $table->string('reason', 500);
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $this->tracking($table);
        });

        Schema::create('membership_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->date('month');
            // Copied from the rate, so a new rate never changes an old month.
            $table->decimal('amount', 14, 2);
            $table->foreignId('fee_rate_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source', 10);
            // Only what was unpaid is waived. If a payment is reversed later, its part is due again.
            $table->decimal('waived_amount', 14, 2)->default(0);
            $table->timestamp('waived_at')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('waive_reason', 500)->nullable();
            $this->tracking($table);
            $table->unique(['member_id', 'month']);
            $table->index('month');
        });

        Schema::create('fee_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_due_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            // Set when the payment is reversed. The month is due again.
            $table->timestamp('released_at')->nullable();
            $table->unique(['transaction_id', 'membership_due_id']);
        });
        DB::statement('alter table fee_rates add constraint fee_rates_amount_fits check ((is_applicable = 1 and amount > 0) or (is_applicable = 0 and amount = 0))');
        DB::statement('alter table membership_dues add constraint membership_dues_amounts_fit check (amount > 0 and waived_amount >= 0 and waived_amount <= amount)');
        DB::statement('alter table fee_allocations add constraint fee_allocations_amount_above_zero check (amount > 0)');

        Schema::table('transactions', function (Blueprint $table) {
            // Joins payments that were saved together on the collection page.
            $table->char('collection_batch', 36)->nullable()->after('request_key')->index();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('collection_batch'));

        foreach (['fee_allocations', 'membership_dues', 'fee_exemptions', 'fee_rates'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function tracking(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestamps();
    }
};
