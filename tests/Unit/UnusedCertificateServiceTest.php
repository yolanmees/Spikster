<?php

namespace Tests\Unit;

use App\Models\Alias;
use App\Models\Site;
use App\Services\UnusedCertificateService;
use Tests\TestCase;

class UnusedCertificateServiceTest extends TestCase
{
    public function test_lists_only_certificate_folders_without_a_site_or_alias(): void
    {
        $directory = sys_get_temp_dir().'/spikster-certs-'.uniqid();
        mkdir($directory.'/old.test', 0777, true);
        mkdir($directory.'/gone.test', 0777, true);
        mkdir($directory.'/alias.test', 0777, true);
        mkdir($directory.'/site.test', 0777, true);
        file_put_contents($directory.'/readme.txt', 'ignore me');

        $site = Site::factory()->create(['domain' => 'SITE.test']);
        Alias::factory()->create(['site_id' => $site->id, 'domain' => 'alias.test']);

        try {
            $result = (new UnusedCertificateService($directory))->find();

            $this->assertSame([
                ['domain' => 'gone.test', 'path' => $directory.'/gone.test'],
                ['domain' => 'old.test', 'path' => $directory.'/old.test'],
            ], $result);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function test_returns_an_empty_list_when_the_certificate_folder_is_missing(): void
    {
        $directory = sys_get_temp_dir().'/spikster-certs-missing-'.uniqid();

        $this->assertSame([], (new UnusedCertificateService($directory))->find());
    }

    public function test_does_not_delete_any_certificate_folder(): void
    {
        $directory = sys_get_temp_dir().'/spikster-certs-'.uniqid();
        mkdir($directory.'/old.test', 0777, true);

        try {
            (new UnusedCertificateService($directory))->find();

            $this->assertDirectoryExists($directory.'/old.test');
        } finally {
            $this->removeDirectory($directory);
        }
    }

    protected function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.'/'.$entry;
            is_dir($path) ? rmdir($path) : unlink($path);
        }

        rmdir($directory);
    }
}
