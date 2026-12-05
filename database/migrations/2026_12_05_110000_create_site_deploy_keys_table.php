<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_deploy_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('site_id')->unique();
            $table->text('public_key');
            $table->string('fingerprint', 128);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_deploy_keys');
    }
};
