<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('node_script', 255)->nullable()->after('php');
            $table->unsignedInteger('node_port')->nullable()->after('node_script');
            $table->boolean('node_status')->default(false)->after('node_port');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['node_script', 'node_port', 'node_status']);
        });
    }
};
