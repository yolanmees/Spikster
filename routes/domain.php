<?php

use App\Http\Controllers\DomainCloudflareSyncController;
use App\Http\Controllers\DomainController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    // Domain list
    Route::get('/domains', [DomainController::class, 'index'])->name('domain.list');

    // Check if a name is free before creating it
    Route::post('/domains/availability', [DomainController::class, 'checkAvailability'])->name('domain.availability.check');

    // Register and transfer through a domain registrar
    Route::post('/domains/register', [DomainController::class, 'registerDomain'])->name('domain.registrar.register');
    Route::post('/domains/transfer', [DomainController::class, 'transferDomain'])->name('domain.registrar.transfer');

    // Nameservers and glue records through the registrar
    Route::post('/domains/{domain_id}/registrar/nameservers', [DomainController::class, 'updateRegistrarNameservers'])->name('domain.registrar.nameservers');
    Route::post('/domains/{domain_id}/registrar/glue-records', [DomainController::class, 'updateRegistrarGlueRecords'])->name('domain.registrar.glue');

    // Create domain
    Route::get('/domains/create', [DomainController::class, 'create'])->name('domain.create');
    Route::post('/domains', [DomainController::class, 'store'])->name('domain.store');

    // View domain with DNS records
    Route::get('/domains/{domain_id}', [DomainController::class, 'show'])->name('domain.show');

    // Update / delete domain
    Route::put('/domains/{domain_id}', [DomainController::class, 'update'])->name('domain.update');
    Route::delete('/domains/{domain_id}', [DomainController::class, 'destroy'])->name('domain.destroy');

    // Registrar expiry date
    Route::put('/domains/{domain_id}/expiry', [DomainController::class, 'updateExpiry'])->name('domain.expiry.update');

    // Domain purpose (web, email only or DNS only)
    Route::put('/domains/{domain_id}/purpose', [DomainController::class, 'updatePurpose'])->name('domain.purpose.update');

    // Issue an SSL certificate for an alias that serves a website
    Route::post('/domains/{domain_id}/secure-alias', [DomainController::class, 'secureAlias'])->name('domain.alias.secure');

    // Zone default TTL
    Route::put('/domains/{domain_id}/ttl', [DomainController::class, 'updateDefaultTtl'])->name('domain.ttl.update');

    // Zone SOA settings
    Route::put('/domains/{domain_id}/soa', [DomainController::class, 'updateSoa'])->name('domain.soa.update');

    // DNS record management
    Route::get('/domains/{domain_id}/dns/new', [DomainController::class, 'newDnsRecord'])->name('domain.dns.new');
    Route::post('/domains/{domain_id}/dns/create', [DomainController::class, 'createDnsRecord'])->name('domain.dns.create');
    Route::get('/domains/{domain_id}/dns/{dns_id}/edit', [DomainController::class, 'editDnsRecord'])->name('domain.dns.edit');
    Route::put('/domains/{domain_id}/dns/{dns_id}', [DomainController::class, 'updateDnsRecord'])->name('domain.dns.update');
    Route::delete('/domains/{domain_id}/dns/{dns_id}/delete', [DomainController::class, 'deleteDnsRecord'])->name('domain.dns.delete');
    Route::post('/domains/{domain_id}/dns/changes/{change_id}/rollback', [DomainController::class, 'rollbackDnsChange'])->name('domain.dns.changes.rollback');

    // Cloudflare DNS sync
    Route::post('/domains/{domain_id}/dns/cloudflare/preview', [DomainCloudflareSyncController::class, 'preview'])->name('domain.dns.cloudflare.preview');
    Route::post('/domains/{domain_id}/dns/cloudflare/sync', [DomainCloudflareSyncController::class, 'sync'])->name('domain.dns.cloudflare.sync');

    // DNS propagation check
    Route::post('/domains/{domain_id}/dns/check', [DomainController::class, 'checkPropagation'])->name('domain.dns.check');

    // BIND zone import
    Route::get('/domains/{domain_id}/dns/import', [DomainController::class, 'importZoneForm'])->name('domain.dns.import');
    Route::post('/domains/{domain_id}/dns/import/preview', [DomainController::class, 'previewZoneImport'])->name('domain.dns.import.preview');
    Route::post('/domains/{domain_id}/dns/import', [DomainController::class, 'importZone'])->name('domain.dns.import.store');

    // BIND zone export
    Route::get('/domains/{domain_id}/dns/export', [DomainController::class, 'exportZone'])->name('domain.dns.export');

    // Copy this zone to another domain
    Route::post('/domains/{domain_id}/dns/clone', [DomainController::class, 'cloneZone'])->name('domain.dns.clone');

    // Zone templates
    Route::post('/domains/{domain_id}/dns/templates', [DomainController::class, 'storeZoneTemplate'])->name('domain.dns.templates.store');
    Route::post('/domains/{domain_id}/dns/templates/apply', [DomainController::class, 'applyZoneTemplate'])->name('domain.dns.templates.apply');
    Route::delete('/domains/{domain_id}/dns/templates/{template_id}', [DomainController::class, 'deleteZoneTemplate'])->name('domain.dns.templates.delete');

    // DNSSEC zone signing
    Route::post('/domains/{domain_id}/dnssec', [DomainController::class, 'enableDnssec'])->name('domain.dnssec.enable');

    // Secondary DNS with TSIG
    Route::post('/domains/{domain_id}/dns/secondary', [DomainController::class, 'configureSecondaryDns'])->name('domain.dns.secondary');
});
