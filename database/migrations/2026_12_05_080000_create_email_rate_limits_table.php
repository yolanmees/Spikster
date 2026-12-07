<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_rate_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 16);
            $table->string('target', 255);
            $table->unsignedInteger('hourly_limit')->nullable();
            $table->unsignedInteger('daily_limit')->nullable();
            $table->unsignedTinyInteger('warn_percent')->default(80);
            $table->boolean('enabled')->default(true);
            $table->json('alert_keys')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'scope', 'target']);
        });

        Schema::create('email_rate_limit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_rate_limit_id')->constrained('email_rate_limits')->cascadeOnDelete();
            $table->timestamp('sent_at');

            $table->index(['email_rate_limit_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_rate_limit_events');
        Schema::dropIfExists('email_rate_limits');
    }
};
