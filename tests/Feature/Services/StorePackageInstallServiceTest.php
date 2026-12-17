<?php

namespace Tests\Feature\Services;

use App\Services\StoreCatalogService;
use App\Services\StorePackageInstaller;
use App\Services\StorePackageInstallService;
use App\Services\StorePackageVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StorePackageInstallServiceTest extends TestCase
{
    use RefreshDatabase;

    private StorePackageInstallService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $catalog = new StoreCatalogService;
        $verifier = new StorePackageVerifier;
        $installer = new StorePackageInstaller($catalog, $verifier);

        $this->service = new StorePackageInstallService($catalog, $installer, $verifier);
    }

    public function test_download_and_verify_succeeds_with_matching_checksum(): void
    {
        $content = 'test archive content';
        $sha256 = hash('sha256', $content);

        Http::fake([
            '*/download' => Http::response(['download_url' => 'http://test.com/archive', 'sha256' => $sha256], 200),
            'http://test.com/archive' => Http::response($content, 200),
        ]);

        $result = $this->service->downloadAndVerify('test-pkg', '1.0.0', $sha256);

        $this->assertTrue($result['success']);
        $this->assertEquals($content, $result['content']);
        $this->assertEquals($sha256, $result['sha256']);
    }

    public function test_download_and_verify_fails_on_checksum_mismatch(): void
    {
        $content = 'test archive content';
        $wrongSha256 = str_repeat('0', 64);

        Http::fake([
            '*/download' => Http::response(['download_url' => 'http://test.com/archive', 'sha256' => $wrongSha256], 200),
            'http://test.com/archive' => Http::response($content, 200),
        ]);

        $result = $this->service->downloadAndVerify('test-pkg', '1.0.0', $wrongSha256);

        $this->assertFalse($result['success']);
        $this->assertNotNull($result['error']);
    }

    public function test_verify_manifest_signature(): void
    {
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $secretKey = base64_encode(sodium_crypto_sign_secretkey($keyPair));
        $message = '{"key":"test","version":"1.0.0"}';
        $signature = base64_encode(sodium_crypto_sign_detached($message, base64_decode($secretKey)));

        $result = $this->service->verifyManifest($message, $signature, $publicKey);

        $this->assertTrue($result);
    }

    public function test_verify_manifest_signature_fails_with_wrong_key(): void
    {
        $keyPair1 = sodium_crypto_sign_keypair();
        $keyPair2 = sodium_crypto_sign_keypair();
        $publicKey2 = base64_encode(sodium_crypto_sign_publickey($keyPair2));
        $secretKey1 = base64_encode(sodium_crypto_sign_secretkey($keyPair1));
        $message = '{"key":"test","version":"1.0.0"}';
        $signature = base64_encode(sodium_crypto_sign_detached($message, base64_decode($secretKey1)));

        $result = $this->service->verifyManifest($message, $signature, $publicKey2);

        $this->assertFalse($result);
    }
}
