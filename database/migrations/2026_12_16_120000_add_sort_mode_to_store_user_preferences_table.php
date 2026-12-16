<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->string('sort_mode')->default('name')->after('view_mode');
        });
    }

    public function down(): void
    {
        Schema::table('store_user_preferences', function (Blueprint $table) {
            $table->dropColumn('sort_mode');
        });
    }
};
