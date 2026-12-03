<?php

namespace Tests\Unit;

use App\Services\LogSearchService;
use PHPUnit\Framework\TestCase;

class LogSearchServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/spikster-log-search-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/logs', 0777, true);
        mkdir($this->directory.'/server_logs/nginx', 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);

        parent::tearDown();
    }

    public function test_finds_a_domain_and_an_ip_in_application_and_server_logs(): void
    {
        $this->writeLog('logs/laravel.log', [
            'first line without a match',
            'GET https://example.test/page from 192.0.2.10',
        ]);
        $this->writeLog('server_logs/nginx/access.log', [
            '192.0.2.10 - - "GET / HTTP/1.1" 200 host=example.test',
        ]);

        $domain = (new LogSearchService($this->directory))->search('example.test');

        $this->assertSame('example.test', $domain['term']);
        $this->assertFalse($domain['truncated']);
        $this->assertCount(2, $domain['matches']);
        $this->assertSame('laravel.log', $domain['matches'][0]['log']);
        $this->assertSame(2, $domain['matches'][0]['line']);
        $this->assertSame('nginx_access.log', $domain['matches'][1]['log']);
        $this->assertSame(1, $domain['matches'][1]['line']);

        $ip = (new LogSearchService($this->directory))->search('192.0.2.10');
        $this->assertCount(2, $ip['matches']);
    }

    public function test_search_ignores_case_and_trims_the_term(): void
    {
        $this->writeLog('logs/laravel.log', ['Blocked EXAMPLE.TEST request']);

        $result = (new LogSearchService($this->directory))->search('  example.test  ');

        $this->assertSame('example.test', $result['term']);
        $this->assertCount(1, $result['matches']);
    }

    public function test_results_are_capped_and_long_lines_are_shortened(): void
    {
        $longLine = str_repeat('x', 600).' example.test';
        $lines = array_fill(0, LogSearchService::MAX_RESULTS + 10, $longLine);
        $this->writeLog('logs/laravel.log', $lines);

        $result = (new LogSearchService($this->directory))->search('example.test');

        $this->assertCount(LogSearchService::MAX_RESULTS, $result['matches']);
        $this->assertTrue($result['truncated']);
        $this->assertSame(LogSearchService::MAX_LINE_LENGTH, mb_strlen($result['matches'][0]['content']));
    }

    public function test_non_log_files_are_ignored(): void
    {
        file_put_contents($this->directory.'/logs/notes.txt', 'example.test');
        $this->writeLog('logs/laravel.log', ['no match here']);

        $result = (new LogSearchService($this->directory))->search('example.test');

        $this->assertSame([], $result['matches']);
        $this->assertFalse($result['truncated']);
    }

    public function test_empty_term_returns_no_matches(): void
    {
        $this->writeLog('logs/laravel.log', ['example.test']);

        $result = (new LogSearchService($this->directory))->search('   ');

        $this->assertSame([], $result['matches']);
        $this->assertFalse($result['truncated']);
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function writeLog(string $relativePath, array $lines): void
    {
        file_put_contents($this->directory.'/'.$relativePath, implode("\n", $lines)."\n");
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.'/'.$entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}
