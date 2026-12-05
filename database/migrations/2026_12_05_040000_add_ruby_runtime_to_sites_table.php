<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('ruby_script', 255)->nullable()->after('python_status');
            $table->unsignedInteger('ruby_port')->nullable()->after('ruby_script');
            $table->boolean('ruby_status')->default(false)->after('ruby_port');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['ruby_script', 'ruby_port', 'ruby_status']);
        });
    }
};
