<?php

namespace Tests\Unit;

use App\Services\SiteTemplateService;
use InvalidArgumentException;
use Tests\TestCase;

class SiteTemplateServiceTest extends TestCase
{
    public function test_it_lists_configured_templates(): void
    {
        $templates = (new SiteTemplateService)->templates();

        $this->assertArrayHasKey('laravel', $templates);
        $this->assertArrayHasKey('wordpress', $templates);
        $this->assertArrayHasKey('static', $templates);
        $this->assertSame('Laravel', $templates['laravel']['name']);
        $this->assertSame('8.4', $templates['laravel']['settings']['php']);
        $this->assertSame('/public', $templates['laravel']['settings']['basepath']);
    }

    public function test_apply_fills_missing_values_and_keeps_submitted_values(): void
    {
        $data = (new SiteTemplateService)->apply('laravel', [
            'php' => '8.3',
            'basepath' => '',
            'domain' => 'example.com',
        ]);

        $this->assertSame('8.3', $data['php']);
        $this->assertSame('/public', $data['basepath']);
        $this->assertSame('512M', $data['php_memory_limit']);
        $this->assertSame('120', $data['request_timeout']);
        $this->assertSame('example.com', $data['domain']);
    }

    public function test_apply_without_template_leaves_data_alone(): void
    {
        $service = new SiteTemplateService;

        $this->assertSame(['php' => '8.1'], $service->apply('', ['php' => '8.1']));
    }

    public function test_it_rejects_an_unknown_template(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown site template: missing');

        (new SiteTemplateService)->apply('missing', []);
    }

    public function test_it_rejects_bad_template_settings(): void
    {
        config()->set('site-templates.templates.broken', [
            'name' => 'Broken',
            'settings' => ['php' => '9.9'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid php in site template: broken');

        (new SiteTemplateService)->settings('broken');
    }
}
