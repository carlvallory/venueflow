<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

interface InventoryProvider
{
    /** @return array<object> Slot objects with added `remaining` property. */
    public function getAvailableSlots(int $resourceId, string $from, string $to): array;

    /**
     * @param array{order_id: int, order_item_id: int, product_id: int, attendee_names?: string[]} $context
     * @return string[] Generated ticket UUIDs.
     * @throws OverCapacityException
     */
    public function reserve(int $slotId, int $quantity, array $context): array;

    /** @param int[] $ticketIds */
    public function release(int $slotId, array $ticketIds): void;

    public function remaining(int $slotId): int;
}
