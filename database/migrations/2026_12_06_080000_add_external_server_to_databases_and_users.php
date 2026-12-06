<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('databases', function (Blueprint $table): void {
            $table->foreignId('external_database_server_id')
                ->nullable()
                ->after('site_id')
                ->constrained()
                ->nullOnDelete();
        });

        Schema::table('database_users', function (Blueprint $table): void {
            $table->foreignId('external_database_server_id')
                ->nullable()
                ->after('site_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('databases', function (Blueprint $table): void {
            $table->dropForeign(['external_database_server_id']);
            $table->dropColumn('external_database_server_id');
        });

        Schema::table('database_users', function (Blueprint $table): void {
            $table->dropForeign(['external_database_server_id']);
            $table->dropColumn('external_database_server_id');
        });
    }
};
