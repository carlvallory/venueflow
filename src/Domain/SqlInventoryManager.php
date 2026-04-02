<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\TicketRepositoryInterface;

final class SqlInventoryManager implements InventoryProvider
{
    public function __construct(
        private readonly SlotRepositoryInterface $slots,
        private readonly TicketRepositoryInterface $tickets,
    ) {}

    public function getAvailableSlots(int $resourceId, string $from, string $to): array
    {
        $rows = $this->slots->forResourceInRange($resourceId, $from, $to);
        foreach ($rows as $row) {
            $row->remaining = (int) $row->max_capacity - (int) $row->booked_count;
        }
        return $rows;
    }

    public function reserve(int $slotId, int $quantity, array $context): array
    {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        $success = $this->slots->atomicIncrement($slotId, $quantity);
        if (!$success) {
            $wpdb->query('ROLLBACK');
            throw new OverCapacityException($slotId, $quantity);
        }
        $uuids = [];
        $attendeeNames = $context['attendee_names'] ?? [];
        for ($i = 0; $i < $quantity; $i++) {
            $uuids[] = $this->tickets->create(
                slotId: $slotId,
                productId: $context['product_id'],
                orderId: $context['order_id'],
                orderItemId: $context['order_item_id'],
                attendeeName: $attendeeNames[$i] ?? null,
            );
        }
        $wpdb->query('COMMIT');
        return $uuids;
    }

    public function release(int $slotId, array $ticketIds): void
    {
        global $wpdb;
        $wpdb->query('START TRANSACTION');
        foreach ($ticketIds as $ticketId) {
            $this->tickets->cancel($ticketId);
        }
        $this->slots->atomicDecrement($slotId, count($ticketIds));
        $wpdb->query('COMMIT');
    }

    public function remaining(int $slotId): int
    {
        return $this->slots->remaining($slotId);
    }
}
