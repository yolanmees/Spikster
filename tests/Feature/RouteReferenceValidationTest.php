<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteReferenceValidationTest extends TestCase
{
    public function test_blade_and_provider_route_references_exist(): void
    {
        $files = [];

        foreach ([
            base_path('resources/views'),
            base_path('Modules'),
        ] as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $path = $file->getPathname();

                if (str_contains($path, '/vendor/')) {
                    continue;
                }

                if (str_ends_with($path, '.blade.php') ||
                        str_ends_with($path, 'ServiceProvider.php')) {
                    $files[] = $path;
                }
            }
        }

        $missing = [];

        foreach ($files as $file) {
            $contents = file_get_contents($file);
            if ($contents === false) {
                continue;
            }

            preg_match_all("/(?<!->)\\broute\\(\\s*['\"]([^'\"]+)['\"]/", $contents, $matches);

            foreach ($matches[1] as $name) {
                if (! Route::has($name)) {
                    $missing[] = $name.' in '.$file;
                }
            }
        }

        $this->assertEmpty($missing, "Unknown route references:\n".implode("\n", $missing));
    }
}
