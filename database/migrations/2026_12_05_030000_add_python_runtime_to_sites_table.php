<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('python_script', 255)->nullable()->after('node_status');
            $table->unsignedInteger('python_port')->nullable()->after('python_script');
            $table->boolean('python_status')->default(false)->after('python_port');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['python_script', 'python_port', 'python_status']);
        });
    }
};
