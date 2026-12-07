<?php

namespace Tests\Unit;

use App\Support\AliasDomain;
use PHPUnit\Framework\TestCase;

class AliasDomainTest extends TestCase
{
    public function test_normalizes_host_and_wildcard_names(): void
    {
        $this->assertSame('www.example.com', AliasDomain::normalize('  WWW.Example.COM  '));
        $this->assertSame('*.example.com', AliasDomain::normalize('*.Example.Com'));
        $this->assertSame('localhost', AliasDomain::normalize('localhost'));
    }

    public function test_rejects_invalid_names(): void
    {
        foreach ([
            '',
            '*.com',
            '*.*.example.com',
            'www.*.example.com',
            'foo*.example.com',
            '*.example.com/path',
            '-bad.example.com',
            'bad;domain',
            str_repeat('a', 250).'.com',
        ] as $domain) {
            $this->assertNull(AliasDomain::normalize($domain), $domain);
        }
    }

    public function test_detects_wildcards(): void
    {
        $this->assertTrue(AliasDomain::isWildcard('*.example.com'));
        $this->assertTrue(AliasDomain::isWildcard('*.EXAMPLE.COM'));
        $this->assertFalse(AliasDomain::isWildcard('www.example.com'));
    }
}
