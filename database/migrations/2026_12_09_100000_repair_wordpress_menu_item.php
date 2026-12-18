<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $module = DB::table('modules')->where('alias', 'wordpress')->first();

        if (! $module) {
            return;
        }

        $exists = DB::table('module_menu_items')
            ->where('module_id', $module->id)
            ->where('route_name', 'wordpress.index')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('module_menu_items')->insert([
            'id' => (string) Str::uuid(),
            'module_id' => $module->id,
            'parent_id' => null,
            'title' => 'WordPress',
            'route_name' => 'wordpress.index',
            'route_params' => null,
            'url' => null,
            'icon' => null,
            'icon_type' => 'heroicon',
            'permission' => 'wordpress.view',
            'order_index' => 10,
            'is_active' => true,
            'is_external' => false,
            'target' => '_self',
            'badge_type' => 'none',
            'badge_source' => null,
            'badge_color' => 'blue',
            'menu_location' => 'main',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('module_menu_items')->where('route_name', 'wordpress.index')->delete();
    }
};
