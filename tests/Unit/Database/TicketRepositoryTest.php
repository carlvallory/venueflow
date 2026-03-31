<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Database\TicketRepository;

final class TicketRepositoryTest extends TestCase
{
    private TicketRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->repo = new TicketRepository();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_find_by_uuid_returns_ticket(): void
    {
        $row = (object) [
            'ticket_id'     => 10,
            'uuid'          => 'abc-123',
            'slot_id'       => 5,
            'product_id'    => 42,
            'order_id'      => 100,
            'order_item_id' => 7,
            'attendee_name' => 'John Doe',
            'status'        => 'valid',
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

        $result = $this->repo->findByUuid('abc-123');

        $this->assertNotNull($result);
        $this->assertSame(10, $result->ticket_id);
        $this->assertSame('abc-123', $result->uuid);
        $this->assertSame('valid', $result->status);
    }

    public function test_find_by_uuid_returns_null_when_not_found(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';

            public function prepare(string $sql, mixed ...$args): string
            {
                return $sql;
            }

            public function get_row(string $sql): ?object
            {
                return null;
            }
        };

        $result = $this->repo->findByUuid('nonexistent-uuid');

        $this->assertNull($result);
    }

    public function test_find_by_uuid_with_slot_joins_slot_data(): void
    {
        $row = (object) [
            'ticket_id'   => 10,
            'uuid'        => 'abc-123',
            'slot_id'     => 5,
            'event_date'  => '2026-04-01',
            'start_time'  => '10:00:00',
            'end_time'    => '11:00:00',
            'label'       => 'Morning Session',
            'resource_id' => 3,
        ];

        $capture = (object) ['sql' => ''];

        $GLOBALS['wpdb'] = new class($row, $capture) {
            public string $prefix = 'wp_';
            private object $row;
            private object $capture;

            public function __construct(object $row, object $capture)
            {
                $this->row     = $row;
                $this->capture = $capture;
            }

            public function prepare(string $sql, mixed ...$args): string
            {
                $this->capture->sql = $sql;
                return $sql;
            }

            public function get_row(string $sql): ?object
            {
                return $this->row;
            }
        };

        $result = $this->repo->findByUuidWithSlot('abc-123');

        $this->assertNotNull($result);
        $this->assertSame('abc-123', $result->uuid);
        $this->assertSame('2026-04-01', $result->event_date);
        $this->assertStringContainsStringIgnoringCase('JOIN', $capture->sql);
    }

    public function test_create_ticket_returns_uuid(): void
    {
        $spy = new class {
            public string $prefix  = 'wp_';
            public int $insert_id  = 55;
            public array $insertedData = [];

            public function insert(string $table, array $data): int
            {
                $this->insertedData = $data;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        Functions\expect('wp_generate_uuid4')
            ->once()
            ->andReturn('generated-uuid');

        $uuid = $this->repo->create(
            slotId: 5,
            productId: 42,
            orderId: 100,
            orderItemId: 7,
            attendeeName: 'Jane Doe',
        );

        $this->assertSame('generated-uuid', $uuid);
        $this->assertSame('generated-uuid', $spy->insertedData['uuid']);
        $this->assertSame(5, $spy->insertedData['slot_id']);
        $this->assertSame('valid', $spy->insertedData['status']);
    }

    public function test_for_order_returns_tickets(): void
    {
        $rows = [
            (object) ['ticket_id' => 1, 'order_id' => 100, 'status' => 'valid'],
            (object) ['ticket_id' => 2, 'order_id' => 100, 'status' => 'checked_in'],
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

        $result = $this->repo->forOrder(100);

        $this->assertCount(2, $result);
        $this->assertSame(1, $result[0]->ticket_id);
        $this->assertSame(2, $result[1]->ticket_id);
    }

    public function test_valid_for_order_item_filters_by_status(): void
    {
        $rows = [
            (object) ['ticket_id' => 3, 'order_id' => 100, 'order_item_id' => 7, 'status' => 'valid'],
        ];

        $capture = (object) ['sql' => ''];

        $GLOBALS['wpdb'] = new class($rows, $capture) {
            public string $prefix = 'wp_';
            private array $rows;
            private object $capture;

            public function __construct(array $rows, object $capture)
            {
                $this->rows    = $rows;
                $this->capture = $capture;
            }

            public function prepare(string $sql, mixed ...$args): string
            {
                $this->capture->sql = $sql;
                return $sql;
            }

            public function get_results(string $sql): array
            {
                return $this->rows;
            }
        };

        $result = $this->repo->validForOrderItem(100, 7);

        $this->assertCount(1, $result);
        $this->assertSame(3, $result[0]->ticket_id);
        $this->assertStringContainsString("status = 'valid'", $capture->sql);
    }

    public function test_mark_checked_in_updates_status(): void
    {
        $spy = new class {
            public string $prefix   = 'wp_';
            public string $lastTable = '';
            public array $lastData   = [];
            public array $lastWhere  = [];

            public function update(string $table, array $data, array $where): int
            {
                $this->lastTable = $table;
                $this->lastData  = $data;
                $this->lastWhere = $where;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        Functions\expect('current_time')
            ->once()
            ->with('mysql')
            ->andReturn('2026-04-01 10:00:00');

        $this->repo->markCheckedIn(10);

        $this->assertSame('wp_vf_tickets', $spy->lastTable);
        $this->assertSame('checked_in', $spy->lastData['status']);
        $this->assertSame('2026-04-01 10:00:00', $spy->lastData['checked_in_at']);
        $this->assertSame(['ticket_id' => 10], $spy->lastWhere);
    }

    public function test_cancel_updates_status_to_cancelled(): void
    {
        $spy = new class {
            public string $prefix   = 'wp_';
            public string $lastTable = '';
            public array $lastData   = [];
            public array $lastWhere  = [];

            public function update(string $table, array $data, array $where): int
            {
                $this->lastTable = $table;
                $this->lastData  = $data;
                $this->lastWhere = $where;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        $this->repo->cancel(15);

        $this->assertSame('wp_vf_tickets', $spy->lastTable);
        $this->assertSame('cancelled', $spy->lastData['status']);
        $this->assertSame(['ticket_id' => 15], $spy->lastWhere);
    }
}
