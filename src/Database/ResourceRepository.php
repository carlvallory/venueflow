<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class ResourceRepository implements ResourceRepositoryInterface
{
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'vf_resources';
    }

    public function find(int $resourceId): ?object
    {
        global $wpdb;
        $sql = $wpdb->prepare(
            "SELECT * FROM {$this->table()} WHERE resource_id = %d",
            $resourceId
        );
        $row = $wpdb->get_row($sql);

        return $row ?: null;
    }

    public function allActive(): array
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$this->table()} WHERE status = 'active' ORDER BY name ASC"
        );
    }

    public function all(): array
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$this->table()} ORDER BY name ASC"
        );
    }

    public function insert(string $name, ?string $description = null, string $status = 'active'): int
    {
        global $wpdb;
        $wpdb->insert($this->table(), [
            'name'        => $name,
            'slug'        => sanitize_title($name),
            'description' => $description,
            'status'      => $status,
        ]);

        return (int) $wpdb->insert_id;
    }

    public function update(int $resourceId, array $data): void
    {
        global $wpdb;
        $wpdb->update($this->table(), $data, ['resource_id' => $resourceId]);
    }

    public function delete(int $resourceId): void
    {
        global $wpdb;
        $wpdb->delete($this->table(), ['resource_id' => $resourceId]);
    }

    public function countSlots(int $resourceId): int
    {
        global $wpdb;
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}vf_slots WHERE resource_id = %d",
                $resourceId
            )
        );
    }

    public function findByProductId(int $productId): ?object
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE product_id = %d",
                $productId
            )
        );
        return $row ?: null;
    }

    public function insertForProduct(int $productId, string $name): int
    {
        global $wpdb;
        $wpdb->insert($this->table(), [
            'product_id'  => $productId,
            'name'        => $name,
            'slug'        => sanitize_title($name),
            'status'      => 'active',
        ]);
        return (int) $wpdb->insert_id;
    }

    public function updateConfig(int $resourceId, array $config): void
    {
        $allowed = ['selector_type', 'show_availability', 'availability_threshold', 'name', 'status'];
        $data = array_intersect_key($config, array_flip($allowed));
        if (!empty($data)) {
            $this->update($resourceId, $data);
        }
    }
}
