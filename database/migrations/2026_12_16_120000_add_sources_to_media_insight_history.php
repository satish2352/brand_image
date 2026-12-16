<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Where the previous and the new value came from, shown in the AI Insights
 * value history: geoapify | tomtom | serpapi | tomtom_traffic | calculated | manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media_insight_history') && !Schema::hasColumn('media_insight_history', 'old_source')) {
            Schema::table('media_insight_history', function (Blueprint $table) {
                $table->string('old_source', 20)->nullable()->after('old_value');
                $table->string('new_source', 20)->nullable()->after('new_value');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('media_insight_history', 'old_source')) {
            Schema::table('media_insight_history', fn (Blueprint $t) => $t->dropColumn(['old_source', 'new_source']));
        }
    }
};
