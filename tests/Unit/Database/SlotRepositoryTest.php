<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use VenueFlow\Core\Database\SlotRepository;

final class SlotRepositoryTest extends TestCase
{
    private SlotRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->repo = new SlotRepository();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_find_returns_slot_row(): void
    {
        $row = (object) [
            'slot_id'      => 5,
            'resource_id'  => 1,
            'event_date'   => '2026-04-01',
            'start_time'   => '10:00:00',
            'max_capacity' => 60,
            'booked_count' => 10,
            'status'       => 'open',
        ];

        $GLOBALS['wpdb'] = new class($row) {
            public string $prefix = 'wp_';
            private object $row;

            public function __construct(object $row)
            {
                $this->row = $row;
            }

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function get_row(string $sql): ?object
            {
                return $this->row;
            }
        };

        $result = $this->repo->find(5);

        $this->assertNotNull($result);
        $this->assertSame(5, $result->slot_id);
        $this->assertSame('2026-04-01', $result->event_date);
    }

    public function test_for_resource_in_range_returns_filtered_slots(): void
    {
        $rows = [
            (object) ['slot_id' => 1, 'resource_id' => 3, 'event_date' => '2026-04-01', 'start_time' => '09:00:00'],
            (object) ['slot_id' => 2, 'resource_id' => 3, 'event_date' => '2026-04-02', 'start_time' => '11:00:00'],
        ];

        $GLOBALS['wpdb'] = new class($rows) {
            public string $prefix = 'wp_';
            private array $rows;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function get_results(string $sql): array
            {
                return $this->rows;
            }
        };

        $result = $this->repo->forResourceInRange(3, '2026-04-01', '2026-04-07');

        $this->assertCount(2, $result);
        $this->assertSame('2026-04-01', $result[0]->event_date);
        $this->assertSame('2026-04-02', $result[1]->event_date);
    }

    public function test_atomic_increment_returns_true_on_success(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function query(string $sql): int
            {
                return 1;
            }
        };

        $result = $this->repo->atomicIncrement(5, 2);

        $this->assertTrue($result);
    }

    public function test_atomic_increment_returns_false_when_no_rows_affected(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function query(string $sql): int
            {
                return 0;
            }
        };

        $result = $this->repo->atomicIncrement(5, 2);

        $this->assertFalse($result);
    }

    public function test_atomic_decrement_calls_query(): void
    {
        $spy = new class {
            public string $prefix = 'wp_';
            public bool $called = false;

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function query(string $sql): int
            {
                $this->called = true;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        $this->repo->atomicDecrement(5, 2);

        $this->assertTrue($spy->called);
    }

    public function test_insert_returns_new_id(): void
    {
        $spy = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 99;

            public function insert(string $table, array $data): int
            {
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        $id = $this->repo->insert([
            'resource_id'  => 1,
            'event_date'   => '2026-04-01',
            'start_time'   => '10:00:00',
            'max_capacity' => 60,
            'booked_count' => 0,
            'status'       => 'open',
        ]);

        $this->assertSame(99, $id);
    }

    public function test_remaining_returns_difference(): void
    {
        $row = (object) ['max_capacity' => 60, 'booked_count' => 23];

        $GLOBALS['wpdb'] = new class($row) {
            public string $prefix = 'wp_';
            private object $row;

            public function __construct(object $row)
            {
                $this->row = $row;
            }

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function get_row(string $sql): ?object
            {
                return $this->row;
            }
        };

        $result = $this->repo->remaining(7);

        $this->assertSame(37, $result);
    }
}
