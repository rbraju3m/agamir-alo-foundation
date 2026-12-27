<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row from signing in to signing out, on one device.
        Schema::create('sign_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('device', 100)->nullable();
            $table->string('platform', 60)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->boolean('is_remembered')->default(false);
            $table->timestamp('created_at')->useCurrent()->index();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();

            $table->index(['user_id', 'created_at']);
        });

        // Pages that were opened. Changes are in the audit log. Removed after a year.
        Schema::create('page_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sign_in_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('subject')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('sign_in_id')->nullable()->after('user_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('sign_in_id'));
        Schema::dropIfExists('page_visits');
        Schema::dropIfExists('sign_ins');
    }
};
