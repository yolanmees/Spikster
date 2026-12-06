<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SwaggerGenerationTest extends TestCase
{
    public function test_openapi_spec_generates_without_duplicate_path_errors(): void
    {
        $docsPath = sys_get_temp_dir().'/spikster-swagger-'.Str::random(10);
        File::makeDirectory($docsPath, 0755, true);
        config()->set('l5-swagger.defaults.paths.docs', $docsPath);

        try {
            $this->artisan('l5-swagger:generate')->assertSuccessful();

            $specPath = $docsPath.'/swagger.json';
            $this->assertFileExists($specPath);

            $spec = json_decode((string) file_get_contents($specPath), true);
            $this->assertIsArray($spec);
            $this->assertArrayHasKey('/files', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/files']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/export', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/domains/{domain_id}/dns/export']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/import', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/domains/{domain_id}/dns/import']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/import/preview', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/domains/{domain_id}/dns/import/preview']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/cloudflare/preview', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/domains/{domain_id}/dns/cloudflare/preview']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/cloudflare/sync', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/domains/{domain_id}/dns/cloudflare/sync']);
            $this->assertArrayHasKey('/sites/{site_id}/databases/{database_id}/sql/import/preview', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/databases/{database_id}/sql/import/preview']);
            $this->assertArrayHasKey('/sites/{site_id}/databases/{database_id}/sql/import', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/databases/{database_id}/sql/import']);
            $this->assertArrayHasKey('/sites/{site_id}/databases/links/{link_id}/privileges', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/databases/links/{link_id}/privileges']);
            $rights = $spec['paths']['/sites/{site_id}/databases/links/{link_id}/privileges']['post'];
            $this->assertStringContainsString('read gives SELECT only', $rights['description']);
            $this->assertStringContainsString('admin gives all rights', $rights['description']);
            $this->assertStringContainsString('old name for admin', $rights['description']);
            $this->assertStringContainsString('old name for admin', $rights['requestBody']['content']['application/json']['schema']['properties']['privileges']['description']);
            $this->assertArrayHasKey('/sites/{site_id}/email/queue', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/queue']);
            $this->assertArrayHasKey('/sites/{site_id}/email/queue/{queue_id}/hold', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/queue/{queue_id}/hold']);
            $this->assertArrayHasKey('/sites/{site_id}/email/queue/{queue_id}/release', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/queue/{queue_id}/release']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/queue/{queue_id}/trace']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/ip-reputation']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/quarantine']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/quarantine/{id}']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/quarantine/{id}/release']);
            $this->assertArrayHasKey('delete', $spec['paths']['/sites/{site_id}/email/quarantine/{id}']);
            $this->assertArrayHasKey('/sites/{site_id}/email/rate-limits', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/email/rate-limits']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/rate-limits']);
            $this->assertArrayHasKey('/sites/{site_id}/email/rate-limits/check', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/rate-limits/check']);
            $this->assertArrayHasKey('/sites/{site_id}/email/rate-limits/register', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/email/rate-limits/register']);
            $this->assertArrayHasKey('delete', $spec['paths']['/sites/{site_id}/email/rate-limits/{id}']);
            $this->assertArrayHasKey('/dns/templates', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/dns/templates']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/templates', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/domains/{domain_id}/dns/templates']);
            $this->assertArrayHasKey('/domains/{domain_id}/dns/templates/apply', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/domains/{domain_id}/dns/templates/apply']);
            $this->assertArrayHasKey('/sites/{site_id}/release/activate', $spec['paths']);
            $this->assertArrayHasKey('/sites/{site_id}/preview/pr', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/preview/pr']);
            $this->assertArrayHasKey('/sites/{site_id}/preview/pr/{pull_request}', $spec['paths']);
            $this->assertArrayHasKey('delete', $spec['paths']['/sites/{site_id}/preview/pr/{pull_request}']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/release/activate']);
            $this->assertArrayHasKey('/sites/{site_id}/release/rollback', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/release/rollback']);
            $this->assertArrayHasKey('/webhooks/github/push/{site_id}', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/webhooks/github/push/{site_id}']);
            $this->assertArrayHasKey('/sites/{site_id}/push-webhook', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/push-webhook']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/push-webhook']);
            $this->assertArrayHasKey('patch', $spec['paths']['/sites/{site_id}/push-webhook']);
            $this->assertArrayHasKey('delete', $spec['paths']['/sites/{site_id}/push-webhook']);
            $this->assertArrayHasKey('/sites/templates', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/templates']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/templates']);
            $this->assertArrayHasKey('/sites/templates/{id}', $spec['paths']);
            $this->assertArrayHasKey('delete', $spec['paths']['/sites/templates/{id}']);
            $this->assertArrayHasKey('/api/sites/{site_id}/ssl/wildcard', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/api/sites/{site_id}/ssl/wildcard']);
            $this->assertArrayHasKey('/sites/{site_id}/wordpress/{wordpress}/staging', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/sites/{site_id}/wordpress/{wordpress}/staging']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/wordpress/{wordpress}/staging']);
            $this->assertArrayHasKey('/sites/{site_id}/wordpress/{wordpress}/staging/{staging}/push', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/wordpress/{wordpress}/staging/{staging}/push']);
            $this->assertArrayHasKey('/servers/{server_id}/disks', $spec['paths']);
            $this->assertArrayHasKey('get', $spec['paths']['/servers/{server_id}/disks']);
            $this->assertArrayHasKey('/servers/{server_id}/disks/mounts', $spec['paths']);
            $this->assertArrayHasKey('patch', $spec['paths']['/servers/{server_id}/disks/mounts']);
            $this->assertArrayHasKey('/servers/{server_id}/disks/partitions', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/servers/{server_id}/disks/partitions']);
            $this->assertArrayHasKey('/sites/{site_id}/files/image-convert', $spec['paths']);
            $this->assertArrayHasKey('post', $spec['paths']['/sites/{site_id}/files/image-convert']);
        } finally {
            File::deleteDirectory($docsPath);
        }
    }
}
