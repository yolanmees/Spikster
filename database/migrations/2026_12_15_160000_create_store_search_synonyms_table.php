<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_search_synonyms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('term', 255);
            $table->string('synonym', 255);
            $table->timestamps();

            $table->unique(['term', 'synonym']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_search_synonyms');
    }
};
