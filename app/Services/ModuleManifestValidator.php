<?php

namespace App\Services;

class ModuleManifestValidator
{
    /**
     * Validate a module manifest array.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{valid: bool, errors: list<string>}
     */
    public function validate(array $manifest): array
    {
        $errors = [];

        $required = ['package_name', 'display_name', 'version', 'author', 'category'];

        foreach ($required as $field) {
            if (! isset($manifest[$field]) || (is_string($manifest[$field]) && trim($manifest[$field]) === '')) {
                $errors[] = "Missing required field: {$field}.";
            }
        }

        if (isset($manifest['package_name']) && ! is_string($manifest['package_name'])) {
            $errors[] = 'Field package_name must be a string.';
        }

        if (isset($manifest['display_name']) && ! is_string($manifest['display_name'])) {
            $errors[] = 'Field display_name must be a string.';
        }

        if (isset($manifest['version']) && ! is_string($manifest['version'])) {
            $errors[] = 'Field version must be a string.';
        } elseif (isset($manifest['version']) && ! preg_match('/^\d+\.\d+\.\d+(?:[-+].+)?$/', (string) $manifest['version'])) {
            $errors[] = 'Field version must use semantic versioning.';
        }

        if (isset($manifest['license_type']) && ! in_array($manifest['license_type'], ['free', 'paid', 'freemium', 'open-source'], true)) {
            $errors[] = 'Field license_type must be free, paid, freemium or open-source.';
        }

        if (isset($manifest['compatibility']) && ! is_array($manifest['compatibility'])) {
            $errors[] = 'Field compatibility must be an object.';
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }
}
