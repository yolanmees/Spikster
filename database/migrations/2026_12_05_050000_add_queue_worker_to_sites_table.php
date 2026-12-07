<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('queue_name', 255)->nullable()->after('dotnet_status');
            $table->unsignedInteger('queue_processes')->nullable()->after('queue_name');
            $table->boolean('queue_status')->default(false)->after('queue_processes');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['queue_name', 'queue_processes', 'queue_status']);
        });
    }
};
