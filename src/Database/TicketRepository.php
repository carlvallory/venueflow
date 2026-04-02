<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class TicketRepository implements TicketRepositoryInterface
{
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'vf_tickets';
    }

    public function findByUuid(string $uuid): ?object
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table()} WHERE uuid = %s", $uuid)
        );
        return $row ?: null;
    }

    public function findByUuidWithSlot(string $uuid): ?object
    {
        global $wpdb;
        $slots = $wpdb->prefix . 'vf_slots';
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT t.*, s.event_date, s.start_time, s.end_time, s.label, s.resource_id
                 FROM {$this->table()} t
                 JOIN {$slots} s ON t.slot_id = s.slot_id
                 WHERE t.uuid = %s",
                $uuid
            )
        );
        return $row ?: null;
    }

    public function create(
        int $slotId,
        int $productId,
        int $orderId,
        int $orderItemId,
        ?string $attendeeName = null,
    ): string {
        global $wpdb;
        $uuid = wp_generate_uuid4();
        $wpdb->insert($this->table(), [
            'uuid'          => $uuid,
            'slot_id'       => $slotId,
            'product_id'    => $productId,
            'order_id'      => $orderId,
            'order_item_id' => $orderItemId,
            'attendee_name' => $attendeeName,
            'status'        => 'valid',
        ]);
        return $uuid;
    }

    public function forOrder(int $orderId): array
    {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE order_id = %d ORDER BY ticket_id ASC",
                $orderId
            )
        );
    }

    public function validForOrder(int $orderId): array
    {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE order_id = %d AND status = 'valid' ORDER BY ticket_id ASC",
                $orderId
            )
        );
    }

    public function validForOrderItem(int $orderId, int $orderItemId): array
    {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE order_id = %d AND order_item_id = %d AND status = 'valid' ORDER BY ticket_id ASC",
                $orderId, $orderItemId
            )
        );
    }

    public function markCheckedIn(int $ticketId): void
    {
        global $wpdb;
        $wpdb->update(
            $this->table(),
            [
                'status'        => 'checked_in',
                'checked_in_at' => current_time('mysql'),
            ],
            ['ticket_id' => $ticketId]
        );
    }

    public function cancel(int $ticketId): void
    {
        global $wpdb;
        $wpdb->update(
            $this->table(),
            ['status' => 'cancelled'],
            ['ticket_id' => $ticketId]
        );
    }
}
