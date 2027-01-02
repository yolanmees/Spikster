<div>
    <h2 class="text-lg font-semibold mb-4">Security Summary</h2>

    <div class="mb-4 flex items-center gap-2">
        <select wire:model="format" class="h-9 rounded-lg border border-zinc-200 bg-white px-3 text-sm">
            <option value="json">JSON</option>
            <option value="csv">CSV</option>
        </select>
        <button type="button" wire:click="export" class="px-3 py-1 rounded bg-blue-600 text-white">
            Download
        </button>
    </div>

    <ul>
        <li>Preflight missing items: {{ $preflightMissing }}</li>
        <li>Manifests: {{ $manifestTotal }} total, {{ $manifestInvalid }} invalid</li>
        <li>Integrity modules: {{ $integrityModules }}</li>
        <li>Outdated modules: {{ $outdatedCount }}</li>
        <li>Verification issues: {{ $verifyIssues }}</li>
        <li>Checksum entries: {{ $checksums }}</li>
    </ul>
</div>
