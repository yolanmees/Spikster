<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clean up duplicate menu items: keep the one with icon or newest updated_at
        $duplicates = DB::table('module_menu_items')
            ->select('module_id', 'title', 'parent_id')
            ->groupBy('module_id', 'title', 'parent_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $query = DB::table('module_menu_items')
                ->where('module_id', $dup->module_id)
                ->where('title', $dup->title);

            if ($dup->parent_id === null) {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', $dup->parent_id);
            }

            $items = $query->orderByDesc('updated_at')->get();

            // Keep the first (newest), delete the rest
            $keepId = $items->first()->id;
            foreach ($items->skip(1) as $item) {
                DB::table('module_menu_items')->where('id', $item->id)->delete();
            }
        }

        Schema::table('module_menu_items', function (Blueprint $table) {
            $table->unique(['module_id', 'title', 'parent_id'], 'unique_menu_item');
        });
    }

    public function down(): void
    {
        Schema::table('module_menu_items', function (Blueprint $table) {
            $table->dropUnique('unique_menu_item');
        });
    }
};
