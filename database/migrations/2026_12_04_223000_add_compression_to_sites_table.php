<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('compression_mode', 16)->default('gzip')->after('http3');
            $table->boolean('browser_cache')->default(false)->after('compression_mode');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['compression_mode', 'browser_cache']);
        });
    }
};
