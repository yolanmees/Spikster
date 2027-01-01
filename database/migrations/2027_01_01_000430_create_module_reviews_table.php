<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('module_name');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('review')->nullable();
            $table->timestamps();

            $table->unique(['module_name', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_reviews');
    }
};
