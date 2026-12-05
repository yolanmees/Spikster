<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoring_alert_thresholds', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('cpu_warning')->default(70);
            $table->unsignedTinyInteger('cpu_critical')->default(90);
            $table->unsignedTinyInteger('memory_warning')->default(80);
            $table->unsignedTinyInteger('memory_critical')->default(95);
            $table->unsignedTinyInteger('disk_warning')->default(80);
            $table->unsignedTinyInteger('disk_critical')->default(90);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_alert_thresholds');
    }
};
