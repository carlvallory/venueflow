<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Database\ResourceRepository;

final class ResourceRepositoryTest extends TestCase
{
    private ResourceRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->repo = new ResourceRepository();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_find_returns_null_when_not_found(): void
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

        $result = $this->repo->find(99);

        $this->assertNull($result);
    }

    public function test_find_returns_resource_row(): void
    {
        $row = (object) ['resource_id' => 1, 'name' => 'Main Hall', 'status' => 'active'];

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

        $result = $this->repo->find(1);

        $this->assertNotNull($result);
        $this->assertSame(1, $result->resource_id);
        $this->assertSame('Main Hall', $result->name);
    }

    public function test_all_active_returns_only_active_resources(): void
    {
        $rows = [
            (object) ['resource_id' => 1, 'name' => 'Hall A', 'status' => 'active'],
            (object) ['resource_id' => 2, 'name' => 'Hall B', 'status' => 'active'],
        ];

        $GLOBALS['wpdb'] = new class($rows) {
            public string $prefix = 'wp_';
            private array $rows;

            public function __construct(array $rows)
            {
                $this->rows = $rows;
            }

            public function get_results(string $sql): array
            {
                return $this->rows;
            }
        };

        $result = $this->repo->allActive();

        $this->assertCount(2, $result);
        $this->assertSame('Hall A', $result[0]->name);
    }

    public function test_insert_returns_new_id(): void
    {
        $spy = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 42;
            public array $insertedData = [];

            public function insert(string $table, array $data): int
            {
                $this->insertedData = $data;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        Functions\expect('sanitize_title')
            ->once()
            ->with('New Resource')
            ->andReturn('new-resource');

        $id = $this->repo->insert('New Resource', 'A description');

        $this->assertSame(42, $id);
        $this->assertSame('New Resource', $spy->insertedData['name']);
        $this->assertSame('new-resource', $spy->insertedData['slug']);
        $this->assertSame('A description', $spy->insertedData['description']);
        $this->assertSame('active', $spy->insertedData['status']);
    }

    public function test_update_calls_wpdb_update(): void
    {
        $spy = new class {
            public string $prefix = 'wp_';
            public string $lastTable = '';
            public array $lastData  = [];
            public array $lastWhere = [];

            public function update(string $table, array $data, array $where): int
            {
                $this->lastTable = $table;
                $this->lastData  = $data;
                $this->lastWhere = $where;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        $this->repo->update(5, ['name' => 'Updated Name', 'status' => 'inactive']);

        $this->assertSame('wp_vf_resources', $spy->lastTable);
        $this->assertSame('Updated Name', $spy->lastData['name']);
        $this->assertSame(['resource_id' => 5], $spy->lastWhere);
    }

    public function test_delete_calls_wpdb_delete(): void
    {
        $spy = new class {
            public string $prefix = 'wp_';
            public string $lastTable = '';
            public array $lastWhere = [];

            public function delete(string $table, array $where): int
            {
                $this->lastTable = $table;
                $this->lastWhere = $where;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $spy;

        $this->repo->delete(7);

        $this->assertSame('wp_vf_resources', $spy->lastTable);
        $this->assertSame(['resource_id' => 7], $spy->lastWhere);
    }
}
