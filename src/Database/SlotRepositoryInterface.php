<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

interface SlotRepositoryInterface
{
    public function find(int $slotId): ?object;

    public function forResourceInRange(int $resourceId, string $from, string $to): array;

    /** Atomically increment booked_count. Returns false if capacity would be exceeded. */
    public function atomicIncrement(int $slotId, int $quantity): bool;

    /** Atomically decrement booked_count (release capacity). */
    public function atomicDecrement(int $slotId, int $quantity): void;

    public function insert(array $data): int;

    public function update(int $slotId, array $data): void;

    public function delete(int $slotId): void;

    public function remaining(int $slotId): int;
}
