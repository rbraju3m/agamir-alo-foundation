<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 100)->unique();
            $table->string('name_en', 100)->nullable();
            $table->boolean('is_exclusive')->default(false);
            $table->boolean('can_combine')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->tracking($table);
        });

        Schema::create('committees', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 150);
            $table->string('name_en', 150)->nullable();
            $table->string('type', 15);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 15)->index();
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        // An empty end date means the person holds the place now. Rows are ended, never overwritten.
        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('position_id')->constrained()->restrictOnDelete();
            $this->period($table);
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        Schema::create('advisory_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('designation', 150);
            $this->period($table);
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name_bn', 150)->unique();
            $table->string('name_en', 150)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('size');
            $table->date('formed_on');
            $table->string('status', 15)->index();
            $table->text('notes')->nullable();
            $this->tracking($table);
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('role', 10);
            $this->period($table);
            $this->tracking($table);
        });
    }

    public function down(): void
    {
        foreach (['team_members', 'teams', 'advisory_assignments', 'committee_members', 'committees', 'positions'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function period(Blueprint $table): void
    {
        $table->date('started_on');
        $table->date('ended_on')->nullable()->index();
        $table->string('end_reason')->nullable();
    }

    private function tracking(Blueprint $table): void
    {
        $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestamps();
    }
};
