<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_types', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 100)->unique();
            $table->string('name_en', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->tracking($table);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_type_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('location', 200)->nullable();
            $table->decimal('estimated_budget', 14, 2)->nullable();
            $table->string('status', 10);
            $table->text('notes')->nullable();
            $this->tracking($table);
            $table->index('starts_on');
        });

        Schema::create('activity_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->boolean('is_responsible')->default(false);
            $table->unique(['activity_id', 'team_id']);
        });

        Schema::create('activity_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('duty', 150)->nullable();
            // Empty until someone records whether the member came.
            $table->boolean('participated')->nullable();
            $this->tracking($table);
            $table->unique(['activity_id', 'member_id']);
        });

        Schema::create('activity_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $this->tracking($table);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->date('held_on');
            $table->string('place', 200)->nullable();
            $table->text('minutes')->nullable();
            $table->string('status', 10);
            $this->tracking($table);
            $table->index(['committee_id', 'held_on']);
        });

        Schema::create('meeting_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('status', 10);
            $table->string('explanation', 1000)->nullable();
            $table->date('explained_on')->nullable();
            $this->tracking($table);
            $table->unique(['meeting_id', 'member_id']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->after('fund_id')->constrained()->restrictOnDelete();
        });
        DB::statement("alter table transactions add constraint transactions_only_expenses_have_activity check (activity_id is null or type = 'expense')");
        DB::statement('alter table activities add constraint activities_budget_not_negative check (estimated_budget is null or estimated_budget >= 0)');
    }

    public function down(): void
    {
        DB::statement('alter table transactions drop check transactions_only_expenses_have_activity');
        Schema::table('transactions', fn (Blueprint $table) => $table->dropConstrainedForeignId('activity_id'));

        foreach (['meeting_attendances', 'meetings', 'activity_attachments', 'activity_members', 'activity_teams', 'activities', 'activity_types'] as $table) {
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
