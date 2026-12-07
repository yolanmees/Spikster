<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->string('soa_primary_ns')->nullable()->after('default_ttl');
            $table->string('soa_hostmaster')->nullable()->after('soa_primary_ns');
            $table->integer('soa_refresh')->nullable()->after('soa_hostmaster');
            $table->integer('soa_retry')->nullable()->after('soa_refresh');
            $table->integer('soa_expire')->nullable()->after('soa_retry');
            $table->integer('soa_minimum')->nullable()->after('soa_expire');
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn([
                'soa_primary_ns',
                'soa_hostmaster',
                'soa_refresh',
                'soa_retry',
                'soa_expire',
                'soa_minimum',
            ]);
        });
    }
};
