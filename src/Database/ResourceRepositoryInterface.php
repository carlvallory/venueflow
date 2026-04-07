<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

interface ResourceRepositoryInterface
{
    public function find(int $resourceId): ?object;

    public function allActive(): array;

    public function all(): array;

    public function insert(string $name, ?string $description = null, string $status = 'active'): int;

    public function update(int $resourceId, array $data): void;

    public function delete(int $resourceId): void;

    public function countSlots(int $resourceId): int;

    public function findByProductId(int $productId): ?object;

    public function insertForProduct(int $productId, string $name): int;

    public function updateConfig(int $resourceId, array $config): void;
}
