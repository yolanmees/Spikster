<?php

namespace App\Services\Providers;

interface CloudProviderInterface
{
    public function getName(): string;

    /** @return array<int, mixed> */
    public function listRegions(): array;

    /** @return array<int, mixed> */
    public function listSizes(): array;

    /** @return array<int, mixed> */
    public function listImages(): array;

    /** @return array<string, mixed> */
    public function createServer(string $name, string $region, string $size, string $image): array;

    public function deleteServer(string $providerId): bool;

    /** @return array<string, mixed> */
    public function getServer(string $providerId): array;

    public function rebootServer(string $providerId): bool;
}
