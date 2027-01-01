<div>
    <h2 class="text-lg font-semibold mb-4">Security Summary</h2>

    <button type="button" wire:click="export" class="mb-4 px-3 py-1 rounded bg-blue-600 text-white">
        Download JSON
    </button>

    <ul>
        <li>Preflight missing items: {{ $preflightMissing }}</li>
        <li>Manifests: {{ $manifestTotal }} total, {{ $manifestInvalid }} invalid</li>
        <li>Integrity modules: {{ $integrityModules }}</li>
        <li>Outdated modules: {{ $outdatedCount }}</li>
        <li>Verification issues: {{ $verifyIssues }}</li>
        <li>Checksum entries: {{ $checksums }}</li>
    </ul>
</div>
