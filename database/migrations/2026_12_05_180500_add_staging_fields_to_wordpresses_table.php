<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wordpresses', function (Blueprint $table): void {
            $table->string('staging_domain')->nullable()->after('site_id');
            $table->unsignedBigInteger('staging_of')->nullable()->after('staging_domain');
            $table->index('staging_of');
        });
    }

    public function down(): void
    {
        Schema::table('wordpresses', function (Blueprint $table): void {
            $table->dropIndex(['staging_of']);
            $table->dropColumn(['staging_domain', 'staging_of']);
        });
    }
};
