<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('module_menu_items')
            ->where('route_name', 'wordpress.index')
            ->update(['route_name' => 'wordpress.overview']);
    }

    public function down(): void
    {
        DB::table('module_menu_items')
            ->where('route_name', 'wordpress.overview')
            ->update(['route_name' => 'wordpress.index']);
    }
};
