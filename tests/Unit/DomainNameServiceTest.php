<?php

namespace Tests\Unit;

use App\Services\DomainNameService;
use InvalidArgumentException;
use Tests\TestCase;

class DomainNameServiceTest extends TestCase
{
    public function test_unicode_name_is_normalized_to_punycode(): void
    {
        $service = new DomainNameService;

        $this->assertSame('xn--mnchen-3ya.de', $service->normalize('München.DE.'));
        $this->assertSame('xn--r8jz45g.xn--zckzah', $service->normalize('例え.テスト'));
    }

    public function test_plain_ascii_name_is_kept(): void
    {
        $service = new DomainNameService;

        $this->assertSame('example.com', $service->normalize(' Example.COM. '));
    }

    public function test_punycode_is_shown_as_a_readable_name(): void
    {
        $service = new DomainNameService;

        $this->assertSame('münchen.de', $service->display('xn--mnchen-3ya.de'));
        $this->assertSame('example.com', $service->display('example.com'));
        $this->assertSame('', $service->display(null));
    }

    public function test_invalid_names_are_rejected(): void
    {
        $service = new DomainNameService;

        foreach (['', '-bad.example', 'foo..com', 'example.com/path', 'bad name.com'] as $name) {
            try {
                $service->normalize($name);
                $this->fail('Expected an invalid domain error for '.$name);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Enter a valid domain name.', $e->getMessage());
            }
        }
    }
}
