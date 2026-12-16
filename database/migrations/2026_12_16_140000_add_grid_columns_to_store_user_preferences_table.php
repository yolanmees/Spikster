<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->unsignedInteger('grid_columns')->default(3)->after('density');
        });
    }

    public function down(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->dropColumn('grid_columns');
        });
    }
};
