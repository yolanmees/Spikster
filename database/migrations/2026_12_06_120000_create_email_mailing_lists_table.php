<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_mailing_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->onDelete('cascade');
            $table->string('address');
            $table->json('members');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'address']);
            $table->index('site_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_mailing_lists');
    }
};
