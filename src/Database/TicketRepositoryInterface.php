<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

interface TicketRepositoryInterface
{
    public function findByUuid(string $uuid): ?object;

    public function findByUuidWithSlot(string $uuid): ?object;

    public function create(
        int $slotId,
        int $productId,
        int $orderId,
        int $orderItemId,
        ?string $attendeeName = null,
    ): string;

    public function forOrder(int $orderId): array;

    public function validForOrder(int $orderId): array;

    public function validForOrderItem(int $orderId, int $orderItemId): array;

    public function markCheckedIn(int $ticketId): void;

    public function cancel(int $ticketId): void;
}
