<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->string('view_mode')->default('grid')->after('per_page');
        });
    }

    public function down(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->dropColumn('view_mode');
        });
    }
};
