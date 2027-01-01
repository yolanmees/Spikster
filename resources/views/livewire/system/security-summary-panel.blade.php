<div>
    <h2 class="text-lg font-semibold mb-4">Security Summary</h2>

    <ul>
        <li>Preflight missing items: {{ $preflightMissing }}</li>
        <li>Manifests: {{ $manifestTotal }} total, {{ $manifestInvalid }} invalid</li>
        <li>Integrity modules: {{ $integrityModules }}</li>
        <li>Outdated modules: {{ $outdatedCount }}</li>
        <li>Verification issues: {{ $verifyIssues }}</li>
        <li>Checksum entries: {{ $checksums }}</li>
    </ul>
</div>
