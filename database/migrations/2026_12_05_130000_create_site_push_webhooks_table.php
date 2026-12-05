<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_push_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->string('site_id')->unique();
            $table->text('secret');
            $table->string('branch', 255)->default('main');
            $table->boolean('is_active')->default(true);
            $table->string('last_commit', 40)->nullable();
            $table->timestamp('last_push_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_push_webhooks');
    }
};
