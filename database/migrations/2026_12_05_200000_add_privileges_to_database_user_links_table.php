<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_user_links', function (Blueprint $table): void {
            $table->string('privileges', 16)->default('all')->after('database_id');
        });
    }

    public function down(): void
    {
        Schema::table('database_user_links', function (Blueprint $table): void {
            $table->dropColumn('privileges');
        });
    }
};
