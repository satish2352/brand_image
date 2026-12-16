<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Location Insights values set by hand (Super Admin or the media's vendor),
 * and the history of every value change.
 *
 * media_insight_overrides: one row per media. A NULL column means "use the
 *   calculated value"; a filled one replaces it on the website.
 * media_insight_history: previous and new value each time a value changes,
 *   from a Geoapify / TomTom refresh (kind = auto) or a manual edit (kind = manual).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('media_insight_overrides')) {
            Schema::create('media_insight_overrides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('media_id')->unique();
                $table->string('traffic_level', 40)->nullable();
                $table->decimal('visibility_score', 4, 1)->nullable();
                $table->decimal('premium_score', 4, 1)->nullable();
                $table->json('audience')->nullable();         // {"Students": 50, "Corporate": 30, ...}
                $table->json('recommendations')->nullable();  // {"FMCG": "Strong fit", ...}
                $table->string('updated_by_type', 20)->nullable(); // admin | vendor
                $table->unsignedBigInteger('updated_by_id')->nullable();
                $table->string('updated_by_name', 120)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('media_insight_history')) {
            Schema::create('media_insight_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('media_id');
                $table->string('field', 30);           // traffic | visibility | premium | audience | recommendations
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->string('kind', 10);            // auto | manual
                // auto: geoapify | tomtom | tomtom_traffic | recalculated; manual: admin | vendor
                $table->string('source', 20);
                $table->unsignedBigInteger('changed_by_id')->nullable();
                $table->string('changed_by_name', 120)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['media_id', 'created_at']);
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_insight_history');
        Schema::dropIfExists('media_insight_overrides');
    }
};
