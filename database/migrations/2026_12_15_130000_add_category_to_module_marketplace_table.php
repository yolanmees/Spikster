<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_marketplace', function (Blueprint $table): void {
            $table->string('category')->nullable()->after('slug');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::table('module_marketplace', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
