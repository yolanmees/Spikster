<?php

namespace App\Services;

use Illuminate\Support\Collection;

class SiteDiscoveryService
{
    /** @return Collection<int, array<string, mixed>> */
    public function discover(): Collection
    {
        $candidates = collect();
        $dir = '/etc/nginx/sites-enabled';

        if (! is_dir($dir)) {
            return $candidates;
        }

        $files = glob($dir.'/*');
        if ($files === false) {
            return $candidates;
        }
        foreach ($files as $file) {
            $content = @file_get_contents($file);
            if (! $content) {
                continue;
            }

            preg_match_all('/server_name\s+([^;]+);/', $content, $m);
            $names = [];
            foreach ($m[1] as $group) {
                $parts = preg_split('/\s+/', trim($group));
                if ($parts === false) {
                    continue;
                }
                foreach ($parts as $n) {
                    if ($n !== '' && $n !== '_') {
                        $names[] = $n;
                    }
                }
            }
            $names = array_values(array_unique($names));
            if (empty($names)) {
                continue;
            }

            preg_match('/root\s+([^;]+);/', $content, $rm);
            $root = isset($rm[1]) ? trim($rm[1]) : null;

            $php = null;
            if (preg_match('/php(\d+\.\d+)/', $content, $pm)) {
                $php = $pm[1];
            }

            $candidates->push([
                'domain' => $names[0],
                'aliases' => array_slice($names, 1),
                'basepath' => $root,
                'php' => $php,
                'source_file' => basename($file),
            ]);
        }

        return $candidates;
    }
}
