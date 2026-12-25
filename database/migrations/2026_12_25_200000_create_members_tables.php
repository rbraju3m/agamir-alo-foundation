<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The row of a sequence is locked while a number is given out, so people wait for each other.
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->string('name', 30)->primary();
            $table->unsignedBigInteger('next_number')->default(1);
        });
        DB::table('number_sequences')->insert(['name' => 'members']);

        Schema::create('member_types', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 100)->unique();
            $table->string('name_en', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->tracking($table);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('original_name');
            $table->char('file_hash', 64)->index();
            $table->json('headers');
            $table->json('mapping')->nullable();
            $table->json('defaults')->nullable();
            $table->string('status', 15)->default('uploaded');
            $table->unsignedInteger('row_count');
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $this->tracking($table);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            // Both are encrypted, because they can hold NID numbers.
            $table->longText('raw');
            $table->longText('cleaned')->nullable();
            $table->string('status', 15)->nullable();
            $table->json('errors')->nullable();
            // Someone looked at a possible duplicate and wants it imported anyway.
            $table->boolean('is_confirmed')->default(false);
            $table->string('skip_reason')->nullable();
            $table->string('record_type', 40)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->unique(['import_batch_id', 'row_no']);
            $table->index(['import_batch_id', 'status']);
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('member_no')->unique();
            $table->string('name_bn', 150)->index();
            $table->string('name_en', 150)->nullable()->index();
            $table->string('father_name', 150)->nullable();
            $table->string('mother_name', 150)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            // Not unique: families share phones.
            $table->string('mobile', 15)->nullable()->index();
            $table->string('alt_mobile', 15)->nullable();
            $table->string('email', 190)->nullable();

            foreach (['present', 'permanent'] as $address) {
                foreach (['village', 'post', 'thana', 'district'] as $part) {
                    $table->string("{$address}_{$part}", 150)->nullable();
                }
            }

            $table->string('photo_path')->nullable();
            $table->text('nid_encrypted')->nullable();
            // Finds duplicates without reading the number.
            $table->char('nid_hash', 64)->nullable()->unique();
            $table->string('occupation', 100)->nullable();
            $table->string('emergency_name', 150)->nullable();
            $table->string('emergency_mobile', 15)->nullable();
            $table->date('joined_on');
            $table->foreignId('member_type_id')->constrained()->restrictOnDelete();
            $table->string('status', 15);
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('import_batch_id')->nullable()->constrained()->restrictOnDelete();
            $this->tracking($table);
            $table->index(['status', 'member_type_id']);
        });

        Schema::create('member_type_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_type_id')->nullable()->constrained('member_types')->restrictOnDelete();
            $table->foreignId('to_type_id')->constrained('member_types')->restrictOnDelete();
            $table->date('effective_on');
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('member_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 15)->nullable();
            $table->string('to_status', 15);
            $table->date('effective_on');
            $table->string('reason', 500)->nullable();
            $table->text('hearing_note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('member_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $this->tracking($table);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('member_id')->nullable()->unique()->after('mobile')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('member_id'));

        foreach (['member_documents', 'member_status_histories', 'member_type_histories', 'members', 'import_rows', 'import_batches', 'member_types', 'number_sequences'] as $table) {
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
