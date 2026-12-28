<?php

namespace App\Services;

use App\Models\Module;
use App\Models\ModuleDependency;
use App\Models\ModuleMarketplace;

class ModuleConflictService
{
    /**
     * @return array{has_conflicts: bool, conflicts: list<array{type: string, message: string}>}
     */
    public function check(ModuleMarketplace $package): array
    {
        $conflicts = [];

        $installed = Module::query()
            ->where('alias', $package->package_name)
            ->where('is_installed', true)
            ->first();

        if ($installed) {
            $conflicts[] = [
                'type' => 'installed',
                'message' => "Package {$package->package_name} is already installed.",
            ];
        }

        $dependencies = ModuleDependency::query()
            ->where('required_package', $package->package_name)
            ->with('module')
            ->get();

        foreach ($dependencies as $dependency) {
            if ($dependency->required_version && version_compare(
                (string) $package->version,
                $dependency->required_version,
                '<'
            )) {
                $conflicts[] = [
                    'type' => 'dependency',
                    'message' => "Installed module {$dependency->module->alias} requires {$dependency->required_package} {$dependency->required_version}.",
                ];
            }
        }

        return [
            'has_conflicts' => $conflicts !== [],
            'conflicts' => $conflicts,
        ];
    }
}
