<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The vendor's own tagline, shown beside the name in their website's menu bar. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vendors', 'tagline')) {
            Schema::table('vendors', function (Blueprint $table) {
                $table->string('tagline', 100)->nullable()->after('company_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vendors', 'tagline')) {
            Schema::table('vendors', function (Blueprint $table) {
                $table->dropColumn('tagline');
            });
        }
    }
};
