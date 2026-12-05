<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('dotnet_script', 255)->nullable()->after('ruby_status');
            $table->unsignedInteger('dotnet_port')->nullable()->after('dotnet_script');
            $table->boolean('dotnet_status')->default(false)->after('dotnet_port');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['dotnet_script', 'dotnet_port', 'dotnet_status']);
        });
    }
};
