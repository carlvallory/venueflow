<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class SlotRepository implements SlotRepositoryInterface
{
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'vf_slots';
    }

    public function find(int $slotId): ?object
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$this->table()} WHERE slot_id = %d", $slotId)
        );
        return $row ?: null;
    }

    public function forResourceInRange(int $resourceId, string $from, string $to): array
    {
        global $wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE resource_id = %d AND event_date BETWEEN %s AND %s ORDER BY event_date ASC, start_time ASC",
                $resourceId, $from, $to
            )
        );
    }

    /** Atomically increment booked_count. Returns false if capacity would be exceeded. */
    public function atomicIncrement(int $slotId, int $quantity): bool
    {
        global $wpdb;
        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table()} SET booked_count = booked_count + %d WHERE slot_id = %d AND booked_count + %d <= max_capacity AND status = 'open'",
                $quantity, $slotId, $quantity
            )
        );
        return $affected > 0;
    }

    /** Atomically decrement booked_count (release capacity). */
    public function atomicDecrement(int $slotId, int $quantity): void
    {
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table()} SET booked_count = GREATEST(0, booked_count - %d) WHERE slot_id = %d",
                $quantity, $slotId
            )
        );
    }

    public function insert(array $data): int
    {
        global $wpdb;
        $wpdb->insert($this->table(), $data);
        return (int) $wpdb->insert_id;
    }

    public function update(int $slotId, array $data): void
    {
        global $wpdb;
        $wpdb->update($this->table(), $data, ['slot_id' => $slotId]);
    }

    public function delete(int $slotId): void
    {
        global $wpdb;
        $wpdb->delete($this->table(), ['slot_id' => $slotId]);
    }

    public function remaining(int $slotId): int
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT max_capacity, booked_count FROM {$this->table()} WHERE slot_id = %d",
                $slotId
            )
        );
        if (!$row) {
            return 0;
        }
        return (int) $row->max_capacity - (int) $row->booked_count;
    }
}
