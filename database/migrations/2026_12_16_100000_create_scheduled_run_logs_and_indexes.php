<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 1. scheduled_run_logs: one row per automatic (cron) run, shown in
 *    Super Admin → API Request Manager → Automatic run log.
 * 2. Indexes for the nightly clean-up queries, which delete by date only:
 *    api_usage_logs.requested_at, notifications.created_at,
 *    panel_notifications.created_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('scheduled_run_logs')) {
            Schema::create('scheduled_run_logs', function (Blueprint $table) {
                $table->id();
                $table->string('task', 40);                 // places | traffic | prune-…
                $table->string('command', 160)->nullable();
                // running | success | stopped | failed
                $table->string('status', 20)->default('running')->index();
                $table->timestamp('started_at');
                $table->timestamp('finished_at')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->text('output')->nullable();         // last part of what the run printed
                $table->timestamp('alerted_at')->nullable(); // email alert sent
                $table->string('alert_error', 255)->nullable();
                $table->timestamps();

                $table->index(['task', 'started_at']);
                $table->index('started_at');
            });
        }

        $this->addIndex('api_usage_logs', 'requested_at', 'idx_api_usage_requested_at');
        $this->addIndex('notifications', 'created_at', 'idx_notif_created_at');
        $this->addIndex('panel_notifications', 'created_at', 'idx_panel_notif_created_at');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_run_logs');
        $this->dropIndex('api_usage_logs', 'idx_api_usage_requested_at');
        $this->dropIndex('notifications', 'idx_notif_created_at');
        $this->dropIndex('panel_notifications', 'idx_panel_notif_created_at');
    }

    private function addIndex(string $table, string $column, string $name): void
    {
        if (Schema::hasTable($table) && Schema::hasColumn($table, $column) && !Schema::hasIndex($table, $name)) {
            Schema::table($table, fn (Blueprint $t) => $t->index($column, $name));
        }
    }

    private function dropIndex(string $table, string $name): void
    {
        if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
        }
    }
};
