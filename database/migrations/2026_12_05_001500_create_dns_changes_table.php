<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dns_changes', function (Blueprint $table) {
            $table->id();
            $table->string('domain_id')->index();
            $table->unsignedBigInteger('dns_record_id')->nullable()->index();
            $table->string('action', 16);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dns_changes');
    }
};
