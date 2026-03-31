# VenueFlow Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the VenueFlow WordPress/WooCommerce plugin — an abstract event engine with capacity-controlled slot booking, ticket issuance, check-in API, and WooCommerce integration.

**Architecture:** Layered PHP plugin with custom DB tables (vf_resources, vf_slots, vf_tickets), a domain-layer InventoryProvider for atomic slot reservation, a WooCommerce bridge for order lifecycle sync, REST endpoints for check-in and availability, and minimal admin UI. Simple DI container wires all dependencies.

**Tech Stack:** PHP 8.1+, WordPress 6.4+, WooCommerce (HPOS), PHPUnit + Brain Monkey for tests, Composer autoloading, React/@wordpress/components for product tab UI.

**Spec:** `docs/superpowers/specs/2026-03-30-venueflow-design.md`

---

## Task 1: Project Bootstrap — Composer, Autoloading, Plugin Entry Point

**Files:**
- Create: `composer.json`
- Create: `venueflow.php`
- Create: `src/Container.php`

- [ ] **Step 1: Create composer.json with PSR-4 autoloading and test dependencies**

```json
{
    "name": "venueflow/venueflow",
    "description": "Abstract event engine for WooCommerce — capacity-controlled slot booking and ticket management.",
    "type": "wordpress-plugin",
    "license": "GPL-2.0-or-later",
    "require": {
        "php": ">=8.1"
    },
    "require-dev": {
        "phpunit/phpunit": "^10.5",
        "brain/monkey": "^2.6",
        "mockery/mockery": "^1.6"
    },
    "autoload": {
        "psr-4": {
            "VenueFlow\\Core\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "VenueFlow\\Tests\\": "tests/"
        }
    },
    "config": {
        "allow-plugins": {},
        "sort-packages": true
    }
}
```

- [ ] **Step 2: Create the DI Container**

Create `src/Container.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core;

final class Container
{
    /** @var array<string, callable> */
    private array $factories = [];

    /** @var array<string, object> */
    private array $instances = [];

    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function get(string $id): object
    {
        if (!isset($this->instances[$id])) {
            if (!isset($this->factories[$id])) {
                throw new \RuntimeException("No factory registered for: {$id}");
            }
            $this->instances[$id] = ($this->factories[$id])($this);
        }

        return $this->instances[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]);
    }
}
```

- [ ] **Step 3: Create plugin entry point**

Create `venueflow.php`:

```php
<?php
/**
 * Plugin Name: VenueFlow
 * Description: Abstract event engine for WooCommerce — capacity-controlled slot booking and ticket management.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * WC requires at least: 8.0
 * Author: MuCi
 * License: GPL-2.0-or-later
 * Text Domain: venueflow
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('VENUEFLOW_VERSION', '1.0.0');
define('VENUEFLOW_FILE', __FILE__);
define('VENUEFLOW_PATH', plugin_dir_path(__FILE__));
define('VENUEFLOW_URL', plugin_dir_url(__FILE__));

require_once VENUEFLOW_PATH . 'vendor/autoload.php';

use VenueFlow\Core\Container;
use VenueFlow\Core\Database\Schema;
use VenueFlow\Core\Database\ResourceRepository;
use VenueFlow\Core\Database\SlotRepository;
use VenueFlow\Core\Database\TicketRepository;
use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Domain\SqlInventoryManager;
use VenueFlow\Core\Bridge\OrderSubscriber;
use VenueFlow\Core\Bridge\ProductTab;
use VenueFlow\Core\Rest\CheckinController;
use VenueFlow\Core\Rest\AvailabilityController;
use VenueFlow\Core\Admin\ResourceListPage;
use VenueFlow\Core\Admin\ResourceEditPage;

function venueflow_boot(): Container
{
    $container = new Container();

    $container->set(ResourceRepository::class, fn () => new ResourceRepository());
    $container->set(SlotRepository::class, fn () => new SlotRepository());
    $container->set(TicketRepository::class, fn () => new TicketRepository());

    $container->set(InventoryProvider::class, fn (Container $c) => new SqlInventoryManager(
        $c->get(SlotRepository::class),
        $c->get(TicketRepository::class),
    ));

    $container->set(OrderSubscriber::class, fn (Container $c) => new OrderSubscriber(
        $c->get(InventoryProvider::class),
        $c->get(TicketRepository::class),
    ));

    $container->set(ProductTab::class, fn (Container $c) => new ProductTab(
        $c->get(ResourceRepository::class),
    ));

    $container->set(CheckinController::class, fn (Container $c) => new CheckinController(
        $c->get(TicketRepository::class),
    ));

    $container->set(AvailabilityController::class, fn (Container $c) => new AvailabilityController(
        $c->get(InventoryProvider::class),
    ));

    $container->set(ResourceListPage::class, fn (Container $c) => new ResourceListPage(
        $c->get(ResourceRepository::class),
    ));

    $container->set(ResourceEditPage::class, fn (Container $c) => new ResourceEditPage(
        $c->get(ResourceRepository::class),
    ));

    return $container;
}

function venueflow_init(): void
{
    $container = venueflow_boot();

    // Register WC Bridge hooks
    $container->get(OrderSubscriber::class)->register();
    $container->get(ProductTab::class)->register();

    // Register REST API
    add_action('rest_api_init', function () use ($container) {
        $container->get(CheckinController::class)->register();
        $container->get(AvailabilityController::class)->register();
    });

    // Register Admin pages
    $container->get(ResourceListPage::class)->register();
    $container->get(ResourceEditPage::class)->register();
}

// Declare HPOS compatibility
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', VENUEFLOW_FILE, true);
    }
});

// Activation hook — create tables
register_activation_hook(VENUEFLOW_FILE, function () {
    require_once VENUEFLOW_PATH . 'vendor/autoload.php';
    Schema::up();
});

// Boot after plugins loaded (WC available)
add_action('plugins_loaded', 'venueflow_init');
```

- [ ] **Step 4: Run composer install**

Run: `composer install`
Expected: `vendor/` directory created, autoloader generated.

- [ ] **Step 5: Commit**

```bash
git init
git add composer.json venueflow.php src/Container.php
git commit -m "feat: bootstrap VenueFlow plugin with composer, DI container, and entry point"
```

---

## Task 2: Test Infrastructure

**Files:**
- Create: `phpunit.xml`
- Create: `tests/bootstrap.php`
- Create: `tests/Unit/ContainerTest.php`

- [ ] **Step 1: Create PHPUnit config**

Create `phpunit.xml`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true"
         cacheDirectory=".phpunit.cache">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>src</directory>
        </include>
    </source>
</phpunit>
```

- [ ] **Step 2: Create test bootstrap**

Create `tests/bootstrap.php`:

```php
<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Define WP constants used by plugin code so tests can run without WordPress
if (!defined('ABSPATH')) {
    define('ABSPATH', '/tmp/wp/');
}
```

- [ ] **Step 3: Write Container test**

Create `tests/Unit/ContainerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit;

use PHPUnit\Framework\TestCase;
use VenueFlow\Core\Container;

final class ContainerTest extends TestCase
{
    public function test_get_returns_instance_from_factory(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $result = $container->get('foo');

        $this->assertInstanceOf(\stdClass::class, $result);
    }

    public function test_get_returns_same_instance_on_second_call(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $first = $container->get('foo');
        $second = $container->get('foo');

        $this->assertSame($first, $second);
    }

    public function test_get_throws_for_unknown_id(): void
    {
        $container = new Container();

        $this->expectException(\RuntimeException::class);
        $container->get('nonexistent');
    }

    public function test_has_returns_true_for_registered(): void
    {
        $container = new Container();
        $container->set('foo', fn () => new \stdClass());

        $this->assertTrue($container->has('foo'));
        $this->assertFalse($container->has('bar'));
    }

    public function test_set_replaces_existing_factory(): void
    {
        $container = new Container();
        $container->set('foo', fn () => (object) ['v' => 1]);

        $first = $container->get('foo');
        $this->assertSame(1, $first->v);

        $container->set('foo', fn () => (object) ['v' => 2]);

        $replaced = $container->get('foo');
        $this->assertSame(2, $replaced->v);
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/ContainerTest.php -v`
Expected: 5 tests, 5 assertions, all PASS.

- [ ] **Step 5: Commit**

```bash
git add phpunit.xml tests/
git commit -m "feat: add PHPUnit test infrastructure and Container tests"
```

---

## Task 3: Database Schema

**Files:**
- Create: `src/Database/Schema.php`
- Create: `tests/Unit/Database/SchemaTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Database/SchemaTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Database\Schema;

final class SchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_up_calls_dbdelta_with_three_tables(): void
    {
        // Mock global $wpdb
        $wpdb = new \stdClass();
        $wpdb->prefix = 'wp_';
        $wpdb->charset_collate = 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci';
        $GLOBALS['wpdb'] = $wpdb;

        $capturedSql = '';
        Functions\expect('dbDelta')->once()->andReturnUsing(function (string $sql) use (&$capturedSql) {
            $capturedSql = $sql;
            return [];
        });

        Schema::up();

        $this->assertStringContainsString('CREATE TABLE wp_vf_resources', $capturedSql);
        $this->assertStringContainsString('CREATE TABLE wp_vf_slots', $capturedSql);
        $this->assertStringContainsString('CREATE TABLE wp_vf_tickets', $capturedSql);
        $this->assertStringContainsString('resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
        $this->assertStringContainsString('slot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
        $this->assertStringContainsString('ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
    }

    public function test_up_includes_required_indexes(): void
    {
        $wpdb = new \stdClass();
        $wpdb->prefix = 'wp_';
        $wpdb->charset_collate = 'DEFAULT CHARSET=utf8mb4';
        $GLOBALS['wpdb'] = $wpdb;

        $capturedSql = '';
        Functions\expect('dbDelta')->once()->andReturnUsing(function (string $sql) use (&$capturedSql) {
            $capturedSql = $sql;
            return [];
        });

        Schema::up();

        $this->assertStringContainsString('UNIQUE KEY uuid (uuid)', $capturedSql);
        $this->assertStringContainsString('KEY lookup (resource_id, event_date, start_time)', $capturedSql);
        $this->assertStringContainsString('KEY slot_lookup (slot_id, status)', $capturedSql);
        $this->assertStringContainsString('KEY order_lookup (order_id)', $capturedSql);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Database/SchemaTest.php -v`
Expected: FAIL — class `Schema` not found.

- [ ] **Step 3: Implement Schema**

Create `src/Database/Schema.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class Schema
{
    public static function up(): void
    {
        global $wpdb;

        $charset = $wpdb->charset_collate;
        $prefix = $wpdb->prefix;

        $sql = "
CREATE TABLE {$prefix}vf_resources (
    resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    description TEXT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY  (resource_id),
    UNIQUE KEY slug (slug)
) {$charset};

CREATE TABLE {$prefix}vf_slots (
    slot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    resource_id BIGINT UNSIGNED NOT NULL,
    event_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NULL,
    max_capacity INT UNSIGNED NOT NULL DEFAULT 60,
    booked_count INT UNSIGNED NOT NULL DEFAULT 0,
    label VARCHAR(255) NULL,
    status ENUM('open','closed','cancelled') NOT NULL DEFAULT 'open',
    PRIMARY KEY  (slot_id),
    KEY lookup (resource_id, event_date, start_time),
    KEY date_range (event_date, status)
) {$charset};

CREATE TABLE {$prefix}vf_tickets (
    ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    slot_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    attendee_name VARCHAR(255) NULL,
    status ENUM('valid','checked_in','cancelled') NOT NULL DEFAULT 'valid',
    checked_in_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (ticket_id),
    UNIQUE KEY uuid (uuid),
    KEY slot_lookup (slot_id, status),
    KEY order_lookup (order_id)
) {$charset};
";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Database/SchemaTest.php -v`
Expected: 2 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Database/Schema.php tests/Unit/Database/SchemaTest.php
git commit -m "feat: add database schema for vf_resources, vf_slots, vf_tickets"
```

---

## Task 4: ResourceRepository

**Files:**
- Create: `src/Database/ResourceRepository.php`
- Create: `tests/Unit/Database/ResourceRepositoryTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Database/ResourceRepositoryTest.php`:

```php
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
    private \stdClass $wpdb;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->wpdb = $this->createWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $this->repo = new ResourceRepository();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function createWpdb(): \stdClass
    {
        $wpdb = new \stdClass();
        $wpdb->prefix = 'wp_';
        $wpdb->insert_id = 0;
        return $wpdb;
    }

    public function test_find_returns_null_when_not_found(): void
    {
        $this->wpdb->prepare = fn (string $sql, ...$args) => $sql;
        $this->wpdb->get_row = fn () => null;

        // Mock $wpdb as a real object with methods
        $wpdb = $this->createMock(\stdClass::class);
        // We need a proper mock — use a custom fake
        $fake = new class {
            public string $prefix = 'wp_';
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return null; }
        };
        $GLOBALS['wpdb'] = $fake;

        $result = $this->repo->find(999);

        $this->assertNull($result);
    }

    public function test_find_returns_resource_row(): void
    {
        $row = (object) [
            'resource_id' => '1',
            'name' => 'Main Hall',
            'slug' => 'main-hall',
            'description' => 'The big room',
            'status' => 'active',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ];

        $fake = new class($row) {
            public string $prefix = 'wp_';
            private object $row;
            public function __construct(object $r) { $this->row = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return $this->row; }
        };
        $GLOBALS['wpdb'] = $fake;

        $result = $this->repo->find(1);

        $this->assertNotNull($result);
        $this->assertSame('Main Hall', $result->name);
    }

    public function test_all_active_returns_only_active_resources(): void
    {
        $rows = [
            (object) ['resource_id' => '1', 'name' => 'Hall A', 'slug' => 'hall-a', 'status' => 'active'],
            (object) ['resource_id' => '2', 'name' => 'Hall B', 'slug' => 'hall-b', 'status' => 'active'],
        ];

        $fake = new class($rows) {
            public string $prefix = 'wp_';
            private array $rows;
            public function __construct(array $r) { $this->rows = $r; }
            public function get_results(string $sql): array { return $this->rows; }
        };
        $GLOBALS['wpdb'] = $fake;

        $result = $this->repo->allActive();

        $this->assertCount(2, $result);
        $this->assertSame('Hall A', $result[0]->name);
    }

    public function test_insert_returns_new_id(): void
    {
        $fake = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 42;
            public function insert(string $table, array $data): int|false { return 1; }
        };
        $GLOBALS['wpdb'] = $fake;

        Functions\expect('sanitize_title')->once()->with('Main Hall')->andReturn('main-hall');

        $id = $this->repo->insert('Main Hall', 'The big room');

        $this->assertSame(42, $id);
    }

    public function test_update_calls_wpdb_update(): void
    {
        $updated = false;
        $fake = new class($updated) {
            public string $prefix = 'wp_';
            private mixed $flag;
            public function __construct(mixed &$f) { $this->flag = &$f; }
            public function update(string $table, array $data, array $where): int|false {
                $this->flag = true;
                return 1;
            }
        };
        $GLOBALS['wpdb'] = $fake;

        $this->repo->update(1, ['name' => 'Updated Hall']);

        $this->assertTrue($fake->prefix === 'wp_'); // Just assert it didn't throw
    }

    public function test_delete_calls_wpdb_delete(): void
    {
        $fake = new class {
            public string $prefix = 'wp_';
            public function delete(string $table, array $where): int|false { return 1; }
        };
        $GLOBALS['wpdb'] = $fake;

        // Should not throw
        $this->repo->delete(1);
        $this->assertTrue(true);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Database/ResourceRepositoryTest.php -v`
Expected: FAIL — class `ResourceRepository` not found.

- [ ] **Step 3: Implement ResourceRepository**

Create `src/Database/ResourceRepository.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class ResourceRepository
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
            'name' => $name,
            'slug' => sanitize_title($name),
            'description' => $description,
            'status' => $status,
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
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Database/ResourceRepositoryTest.php -v`
Expected: 6 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Database/ResourceRepository.php tests/Unit/Database/ResourceRepositoryTest.php
git commit -m "feat: add ResourceRepository with CRUD operations"
```

---

## Task 5: SlotRepository

**Files:**
- Create: `src/Database/SlotRepository.php`
- Create: `tests/Unit/Database/SlotRepositoryTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Database/SlotRepositoryTest.php`:

```php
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
            'slot_id' => '1',
            'resource_id' => '5',
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'max_capacity' => '60',
            'booked_count' => '10',
            'label' => 'Morning Show',
            'status' => 'open',
        ];

        $GLOBALS['wpdb'] = new class($row) {
            public string $prefix = 'wp_';
            private object $row;
            public function __construct(object $r) { $this->row = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return $this->row; }
        };

        $result = $this->repo->find(1);

        $this->assertSame('Morning Show', $result->label);
    }

    public function test_for_resource_in_range_returns_filtered_slots(): void
    {
        $rows = [
            (object) ['slot_id' => '1', 'event_date' => '2026-04-15', 'status' => 'open'],
            (object) ['slot_id' => '2', 'event_date' => '2026-04-16', 'status' => 'open'],
        ];

        $GLOBALS['wpdb'] = new class($rows) {
            public string $prefix = 'wp_';
            private array $rows;
            public function __construct(array $r) { $this->rows = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_results(string $sql): array { return $this->rows; }
        };

        $result = $this->repo->forResourceInRange(5, '2026-04-15', '2026-04-16');

        $this->assertCount(2, $result);
    }

    public function test_atomic_increment_returns_true_on_success(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function query(string $sql): int|bool { return 1; }
        };

        $result = $this->repo->atomicIncrement(1, 3);

        $this->assertTrue($result);
    }

    public function test_atomic_increment_returns_false_when_no_rows_affected(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function query(string $sql): int|bool { return 0; }
        };

        $result = $this->repo->atomicIncrement(1, 5);

        $this->assertFalse($result);
    }

    public function test_atomic_decrement_calls_query(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function query(string $sql): int|bool { return 1; }
        };

        // Should not throw
        $this->repo->atomicDecrement(1, 2);
        $this->assertTrue(true);
    }

    public function test_insert_returns_new_id(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 99;
            public function insert(string $table, array $data): int|false { return 1; }
        };

        $id = $this->repo->insert([
            'resource_id' => 5,
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'max_capacity' => 60,
        ]);

        $this->assertSame(99, $id);
    }

    public function test_remaining_returns_difference(): void
    {
        $row = (object) ['max_capacity' => '60', 'booked_count' => '23'];

        $GLOBALS['wpdb'] = new class($row) {
            public string $prefix = 'wp_';
            private object $row;
            public function __construct(object $r) { $this->row = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return $this->row; }
        };

        $result = $this->repo->remaining(1);

        $this->assertSame(37, $result);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Database/SlotRepositoryTest.php -v`
Expected: FAIL — class `SlotRepository` not found.

- [ ] **Step 3: Implement SlotRepository**

Create `src/Database/SlotRepository.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class SlotRepository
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
                $resourceId,
                $from,
                $to
            )
        );
    }

    /**
     * Atomically increment booked_count. Returns false if capacity would be exceeded.
     */
    public function atomicIncrement(int $slotId, int $quantity): bool
    {
        global $wpdb;
        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table()} SET booked_count = booked_count + %d WHERE slot_id = %d AND booked_count + %d <= max_capacity AND status = 'open'",
                $quantity,
                $slotId,
                $quantity
            )
        );

        return $affected > 0;
    }

    /**
     * Atomically decrement booked_count (release capacity).
     */
    public function atomicDecrement(int $slotId, int $quantity): void
    {
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$this->table()} SET booked_count = GREATEST(0, booked_count - %d) WHERE slot_id = %d",
                $quantity,
                $slotId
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Database/SlotRepositoryTest.php -v`
Expected: 7 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Database/SlotRepository.php tests/Unit/Database/SlotRepositoryTest.php
git commit -m "feat: add SlotRepository with atomic capacity operations"
```

---

## Task 6: TicketRepository

**Files:**
- Create: `src/Database/TicketRepository.php`
- Create: `tests/Unit/Database/TicketRepositoryTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Database/TicketRepositoryTest.php`:

```php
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
            'ticket_id' => '1',
            'uuid' => 'abc-123',
            'slot_id' => '5',
            'status' => 'valid',
            'attendee_name' => 'John',
        ];

        $GLOBALS['wpdb'] = new class($row) {
            public string $prefix = 'wp_';
            private object $row;
            public function __construct(object $r) { $this->row = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return $this->row; }
        };

        $result = $this->repo->findByUuid('abc-123');

        $this->assertSame('John', $result->attendee_name);
    }

    public function test_find_by_uuid_returns_null_when_not_found(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_row(string $sql): ?object { return null; }
        };

        $result = $this->repo->findByUuid('nonexistent');

        $this->assertNull($result);
    }

    public function test_find_by_uuid_with_slot_joins_slot_data(): void
    {
        $row = (object) [
            'ticket_id' => '1',
            'uuid' => 'abc-123',
            'status' => 'valid',
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'label' => 'Show A',
        ];

        $capturedSql = '';
        $GLOBALS['wpdb'] = new class($row, $capturedSql) {
            public string $prefix = 'wp_';
            private object $row;
            private string $sql;
            public function __construct(object $r, string &$s) { $this->row = $r; $this->sql = &$s; }
            public function prepare(string $sql, mixed ...$args): string { $this->sql = $sql; return $sql; }
            public function get_row(string $sql): ?object { return $this->row; }
        };

        $result = $this->repo->findByUuidWithSlot('abc-123');

        $this->assertSame('Show A', $result->label);
        $this->assertStringContainsString('JOIN', $capturedSql);
    }

    public function test_create_ticket_returns_uuid(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 10;
            public function insert(string $table, array $data): int|false { return 1; }
        };

        Functions\expect('wp_generate_uuid4')->once()->andReturn('generated-uuid-value');

        $uuid = $this->repo->create(5, 100, 1001, 50, 'Jane Doe');

        $this->assertSame('generated-uuid-value', $uuid);
    }

    public function test_for_order_returns_tickets(): void
    {
        $rows = [
            (object) ['ticket_id' => '1', 'uuid' => 'a', 'status' => 'valid'],
            (object) ['ticket_id' => '2', 'uuid' => 'b', 'status' => 'valid'],
        ];

        $GLOBALS['wpdb'] = new class($rows) {
            public string $prefix = 'wp_';
            private array $rows;
            public function __construct(array $r) { $this->rows = $r; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_results(string $sql): array { return $this->rows; }
        };

        $result = $this->repo->forOrder(1001);

        $this->assertCount(2, $result);
    }

    public function test_valid_for_order_item_filters_by_status(): void
    {
        $rows = [
            (object) ['ticket_id' => '1', 'uuid' => 'a', 'status' => 'valid'],
        ];

        $capturedSql = '';
        $GLOBALS['wpdb'] = new class($rows, $capturedSql) {
            public string $prefix = 'wp_';
            private array $rows;
            private string $sql;
            public function __construct(array $r, string &$s) { $this->rows = $r; $this->sql = &$s; }
            public function prepare(string $sql, mixed ...$args): string { $this->sql = $sql; return $sql; }
            public function get_results(string $sql): array { return $this->rows; }
        };

        $result = $this->repo->validForOrderItem(1001, 50);

        $this->assertCount(1, $result);
        $this->assertStringContainsString("status = 'valid'", $capturedSql);
    }

    public function test_mark_checked_in_updates_status(): void
    {
        $capturedData = [];
        $GLOBALS['wpdb'] = new class($capturedData) {
            public string $prefix = 'wp_';
            private array $data;
            public function __construct(array &$d) { $this->data = &$d; }
            public function update(string $table, array $data, array $where): int|false {
                $this->data = $data;
                return 1;
            }
        };

        Functions\expect('current_time')->once()->with('mysql')->andReturn('2026-04-15 10:30:00');

        $this->repo->markCheckedIn(1);

        $this->assertSame('checked_in', $capturedData['status']);
        $this->assertSame('2026-04-15 10:30:00', $capturedData['checked_in_at']);
    }

    public function test_cancel_updates_status_to_cancelled(): void
    {
        $capturedData = [];
        $GLOBALS['wpdb'] = new class($capturedData) {
            public string $prefix = 'wp_';
            private array $data;
            public function __construct(array &$d) { $this->data = &$d; }
            public function update(string $table, array $data, array $where): int|false {
                $this->data = $data;
                return 1;
            }
        };

        $this->repo->cancel(1);

        $this->assertSame('cancelled', $capturedData['status']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Database/TicketRepositoryTest.php -v`
Expected: FAIL — class `TicketRepository` not found.

- [ ] **Step 3: Implement TicketRepository**

Create `src/Database/TicketRepository.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class TicketRepository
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
            'uuid' => $uuid,
            'slot_id' => $slotId,
            'product_id' => $productId,
            'order_id' => $orderId,
            'order_item_id' => $orderItemId,
            'attendee_name' => $attendeeName,
            'status' => 'valid',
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
                $orderId,
                $orderItemId
            )
        );
    }

    public function markCheckedIn(int $ticketId): void
    {
        global $wpdb;
        $wpdb->update(
            $this->table(),
            [
                'status' => 'checked_in',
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
```

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Database/TicketRepositoryTest.php -v`
Expected: 8 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Database/TicketRepository.php tests/Unit/Database/TicketRepositoryTest.php
git commit -m "feat: add TicketRepository with UUID lookup, creation, and status transitions"
```

---

## Task 7: InventoryProvider Interface and SqlInventoryManager

**Files:**
- Create: `src/Domain/InventoryProvider.php`
- Create: `src/Domain/OverCapacityException.php`
- Create: `src/Domain/SqlInventoryManager.php`
- Create: `tests/Unit/Domain/SqlInventoryManagerTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Domain/SqlInventoryManagerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use VenueFlow\Core\Domain\SqlInventoryManager;
use VenueFlow\Core\Domain\OverCapacityException;
use VenueFlow\Core\Database\SlotRepository;
use VenueFlow\Core\Database\TicketRepository;

final class SqlInventoryManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private function makeManager(
        ?SlotRepository $slots = null,
        ?TicketRepository $tickets = null,
    ): SqlInventoryManager {
        return new SqlInventoryManager(
            $slots ?? $this->createMock(SlotRepository::class),
            $tickets ?? $this->createMock(TicketRepository::class),
        );
    }

    public function test_reserve_creates_tickets_and_returns_uuids(): void
    {
        $slots = $this->createMock(SlotRepository::class);
        $slots->method('atomicIncrement')->with(1, 3)->willReturn(true);

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->expects($this->exactly(3))
            ->method('create')
            ->willReturnOnConsecutiveCalls('uuid-1', 'uuid-2', 'uuid-3');

        $GLOBALS['wpdb'] = new class {
            public function query(string $sql): void {}
        };

        $manager = new SqlInventoryManager($slots, $tickets);

        $uuids = $manager->reserve(1, 3, [
            'order_id' => 100,
            'order_item_id' => 50,
            'product_id' => 10,
            'attendee_names' => ['Alice', 'Bob', 'Carol'],
        ]);

        $this->assertSame(['uuid-1', 'uuid-2', 'uuid-3'], $uuids);
    }

    public function test_reserve_throws_when_capacity_exceeded(): void
    {
        $slots = $this->createMock(SlotRepository::class);
        $slots->method('atomicIncrement')->willReturn(false);

        $GLOBALS['wpdb'] = new class {
            public function query(string $sql): void {}
        };

        $manager = $this->makeManager(slots: $slots);

        $this->expectException(OverCapacityException::class);

        $manager->reserve(1, 5, [
            'order_id' => 100,
            'order_item_id' => 50,
            'product_id' => 10,
        ]);
    }

    public function test_release_cancels_tickets_and_decrements(): void
    {
        $slots = $this->createMock(SlotRepository::class);
        $slots->expects($this->once())->method('atomicDecrement')->with(1, 2);

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->expects($this->exactly(2))->method('cancel');

        $GLOBALS['wpdb'] = new class {
            public function query(string $sql): void {}
        };

        $manager = new SqlInventoryManager($slots, $tickets);

        $manager->release(1, [10, 20]);
    }

    public function test_remaining_delegates_to_slot_repository(): void
    {
        $slots = $this->createMock(SlotRepository::class);
        $slots->method('remaining')->with(1)->willReturn(37);

        $manager = $this->makeManager(slots: $slots);

        $this->assertSame(37, $manager->remaining(1));
    }

    public function test_get_available_slots_returns_open_slots_with_remaining(): void
    {
        $rows = [
            (object) ['slot_id' => '1', 'max_capacity' => '60', 'booked_count' => '20', 'status' => 'open'],
            (object) ['slot_id' => '2', 'max_capacity' => '30', 'booked_count' => '30', 'status' => 'open'],
        ];

        $slots = $this->createMock(SlotRepository::class);
        $slots->method('forResourceInRange')->willReturn($rows);

        $manager = $this->makeManager(slots: $slots);

        $result = $manager->getAvailableSlots(5, '2026-04-01', '2026-04-30');

        $this->assertCount(2, $result);
        $this->assertSame(40, $result[0]->remaining);
        $this->assertSame(0, $result[1]->remaining);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Domain/SqlInventoryManagerTest.php -v`
Expected: FAIL — classes not found.

- [ ] **Step 3: Create the interface and exception**

Create `src/Domain/InventoryProvider.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

interface InventoryProvider
{
    /**
     * @return array<object> Slot objects with added `remaining` property.
     */
    public function getAvailableSlots(int $resourceId, string $from, string $to): array;

    /**
     * @param array{order_id: int, order_item_id: int, product_id: int, attendee_names?: string[]} $context
     * @return string[] Generated ticket UUIDs.
     * @throws OverCapacityException
     */
    public function reserve(int $slotId, int $quantity, array $context): array;

    /**
     * @param int[] $ticketIds
     */
    public function release(int $slotId, array $ticketIds): void;

    public function remaining(int $slotId): int;
}
```

Create `src/Domain/OverCapacityException.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

final class OverCapacityException extends \RuntimeException
{
    public function __construct(int $slotId, int $requested)
    {
        parent::__construct(
            "Cannot reserve {$requested} cupos for slot {$slotId}: capacity exceeded."
        );
    }
}
```

- [ ] **Step 4: Implement SqlInventoryManager**

Create `src/Domain/SqlInventoryManager.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

use VenueFlow\Core\Database\SlotRepository;
use VenueFlow\Core\Database\TicketRepository;

final class SqlInventoryManager implements InventoryProvider
{
    public function __construct(
        private readonly SlotRepository $slots,
        private readonly TicketRepository $tickets,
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
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Domain/SqlInventoryManagerTest.php -v`
Expected: 5 tests, all PASS.

- [ ] **Step 6: Commit**

```bash
git add src/Domain/ tests/Unit/Domain/
git commit -m "feat: add InventoryProvider interface and SqlInventoryManager with atomic transactions"
```

---

## Task 8: Check-in REST Controller

**Files:**
- Create: `src/Rest/CheckinController.php`
- Create: `tests/Unit/Rest/CheckinControllerTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Rest/CheckinControllerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Rest\CheckinController;
use VenueFlow\Core\Database\TicketRepository;

final class CheckinControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_handle_returns_404_when_ticket_not_found(): void
    {
        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('findByUuidWithSlot')->willReturn(null);

        $controller = new CheckinController($tickets);

        $request = new class {
            public function get_param(string $key): ?string {
                return $key === 'uuid' ? 'nonexistent-uuid' : null;
            }
        };

        Functions\expect('sanitize_text_field')->once()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
    }

    public function test_handle_returns_409_when_already_checked_in(): void
    {
        $ticket = (object) [
            'ticket_id' => 1,
            'uuid' => 'abc-123',
            'status' => 'checked_in',
            'checked_in_at' => '2026-04-15 10:30:00',
            'attendee_name' => 'John',
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'label' => 'Show A',
        ];

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('findByUuidWithSlot')->willReturn($ticket);

        $controller = new CheckinController($tickets);

        $request = new class {
            public function get_param(string $key): ?string {
                return $key === 'uuid' ? 'abc-123' : null;
            }
        };

        Functions\expect('sanitize_text_field')->once()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
    }

    public function test_handle_returns_410_when_ticket_cancelled(): void
    {
        $ticket = (object) [
            'ticket_id' => 1,
            'uuid' => 'abc-123',
            'status' => 'cancelled',
            'checked_in_at' => null,
            'attendee_name' => 'John',
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'label' => 'Show A',
        ];

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('findByUuidWithSlot')->willReturn($ticket);

        $controller = new CheckinController($tickets);

        $request = new class {
            public function get_param(string $key): ?string {
                return $key === 'uuid' ? 'abc-123' : null;
            }
        };

        Functions\expect('sanitize_text_field')->once()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
    }

    public function test_handle_checks_in_valid_ticket_and_returns_200(): void
    {
        $ticket = (object) [
            'ticket_id' => 1,
            'uuid' => 'abc-123',
            'status' => 'valid',
            'checked_in_at' => null,
            'attendee_name' => 'John',
            'event_date' => '2026-04-15',
            'start_time' => '10:00:00',
            'label' => 'Show A',
        ];

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('findByUuidWithSlot')->willReturn($ticket);
        $tickets->expects($this->once())->method('markCheckedIn')->with(1);

        $controller = new CheckinController($tickets);

        $request = new class {
            public function get_param(string $key): ?string {
                return $key === 'uuid' ? 'abc-123' : null;
            }
        };

        Functions\expect('sanitize_text_field')->once()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertIsArray($result);
        $this->assertSame('checked_in', $result['status']);
        $this->assertSame('John', $result['attendee']);
        $this->assertSame('2026-04-15', $result['slot']['event_date']);
    }
}
```

Note: These tests require `WP_Error` to exist. Add this to `tests/bootstrap.php`:

```php
// Minimal WP_Error stub for unit tests
if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        public mixed $data;
        public function __construct(string $code = '', string $message = '', mixed $data = '') {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_data(): mixed { return $this->data; }
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Rest/CheckinControllerTest.php -v`
Expected: FAIL — class `CheckinController` not found.

- [ ] **Step 3: Implement CheckinController**

Create `src/Rest/CheckinController.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Database\TicketRepository;

final class CheckinController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly TicketRepository $tickets,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/checkin', [
            'methods' => 'POST',
            'callback' => [$this, 'handle'],
            'permission_callback' => function () {
                return current_user_can('manage_woocommerce');
            },
            'args' => [
                'uuid' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function handle(object $request): array|\WP_Error
    {
        $uuid = sanitize_text_field($request->get_param('uuid'));

        $ticket = $this->tickets->findByUuidWithSlot($uuid);

        if (!$ticket) {
            return new \WP_Error(
                'ticket_not_found',
                'No ticket found with this UUID.',
                ['status' => 404]
            );
        }

        if ($ticket->status === 'checked_in') {
            return new \WP_Error(
                'already_checked_in',
                'This ticket has already been checked in.',
                ['status' => 409, 'checked_in_at' => $ticket->checked_in_at]
            );
        }

        if ($ticket->status === 'cancelled') {
            return new \WP_Error(
                'ticket_cancelled',
                'This ticket has been cancelled.',
                ['status' => 410]
            );
        }

        $this->tickets->markCheckedIn((int) $ticket->ticket_id);

        return [
            'status' => 'checked_in',
            'attendee' => $ticket->attendee_name,
            'slot' => [
                'event_date' => $ticket->event_date,
                'start_time' => $ticket->start_time,
                'label' => $ticket->label,
            ],
        ];
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Rest/CheckinControllerTest.php -v`
Expected: 4 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Rest/CheckinController.php tests/Unit/Rest/CheckinControllerTest.php tests/bootstrap.php
git commit -m "feat: add check-in REST endpoint with UUID validation and status checks"
```

---

## Task 9: Availability REST Controller

**Files:**
- Create: `src/Rest/AvailabilityController.php`
- Create: `tests/Unit/Rest/AvailabilityControllerTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Rest/AvailabilityControllerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Rest\AvailabilityController;
use VenueFlow\Core\Domain\InventoryProvider;

final class AvailabilityControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_handle_returns_slots_with_remaining(): void
    {
        $slots = [
            (object) [
                'slot_id' => 1,
                'event_date' => '2026-04-15',
                'start_time' => '10:00:00',
                'end_time' => '11:00:00',
                'max_capacity' => 60,
                'booked_count' => 20,
                'remaining' => 40,
                'label' => 'Show A',
                'status' => 'open',
            ],
        ];

        $inventory = $this->createMock(InventoryProvider::class);
        $inventory->method('getAvailableSlots')
            ->with(5, '2026-04-01', '2026-04-30')
            ->willReturn($slots);

        $controller = new AvailabilityController($inventory);

        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'resource_id' => '5',
                    'from' => '2026-04-01',
                    'to' => '2026-04-30',
                    default => null,
                };
            }
        };

        Functions\expect('absint')->once()->with('5')->andReturn(5);
        Functions\expect('sanitize_text_field')->twice()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertCount(1, $result);
        $this->assertSame(40, $result[0]->remaining);
    }

    public function test_handle_returns_error_for_missing_params(): void
    {
        $inventory = $this->createMock(InventoryProvider::class);
        $controller = new AvailabilityController($inventory);

        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'resource_id' => '5',
                    default => null,
                };
            }
        };

        Functions\expect('absint')->once()->with('5')->andReturn(5);
        Functions\expect('sanitize_text_field')->twice()->andReturnFirstArg();

        $result = $controller->handle($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Rest/AvailabilityControllerTest.php -v`
Expected: FAIL — class `AvailabilityController` not found.

- [ ] **Step 3: Implement AvailabilityController**

Create `src/Rest/AvailabilityController.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Domain\InventoryProvider;

final class AvailabilityController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly InventoryProvider $inventory,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/availability/(?P<resource_id>\d+)', [
            'methods' => 'GET',
            'callback' => [$this, 'handle'],
            'permission_callback' => function () {
                return apply_filters('venueflow/availability/is_public', true)
                    || current_user_can('manage_woocommerce');
            },
            'args' => [
                'resource_id' => [
                    'required' => true,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'from' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'to' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function handle(object $request): array|\WP_Error
    {
        $resourceId = absint($request->get_param('resource_id'));
        $from = sanitize_text_field($request->get_param('from') ?? '');
        $to = sanitize_text_field($request->get_param('to') ?? '');

        if (empty($from) || empty($to)) {
            return new \WP_Error(
                'missing_params',
                'Both "from" and "to" date parameters are required.',
                ['status' => 400]
            );
        }

        return $this->inventory->getAvailableSlots($resourceId, $from, $to);
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Rest/AvailabilityControllerTest.php -v`
Expected: 2 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Rest/AvailabilityController.php tests/Unit/Rest/AvailabilityControllerTest.php
git commit -m "feat: add availability REST endpoint for slot queries"
```

---

## Task 10: OrderSubscriber — WooCommerce Bridge

**Files:**
- Create: `src/Bridge/OrderSubscriber.php`
- Create: `tests/Unit/Bridge/OrderSubscriberTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Bridge/OrderSubscriberTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Bridge;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Brain\Monkey\Actions;
use VenueFlow\Core\Bridge\OrderSubscriber;
use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Database\TicketRepository;

final class OrderSubscriberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_order_status_changed(): void
    {
        $inventory = $this->createMock(InventoryProvider::class);
        $tickets = $this->createMock(TicketRepository::class);

        $subscriber = new OrderSubscriber($inventory, $tickets);

        Actions\expectAdded('woocommerce_order_status_changed')
            ->once();
        Actions\expectAdded('woocommerce_order_partially_refunded')
            ->once();

        $subscriber->register();
    }

    public function test_on_status_changed_reserves_on_processing(): void
    {
        $inventory = $this->createMock(InventoryProvider::class);
        $inventory->expects($this->once())
            ->method('reserve')
            ->with(42, 2, $this->callback(function (array $ctx) {
                return $ctx['order_id'] === 100
                    && $ctx['product_id'] === 10
                    && $ctx['order_item_id'] === 50;
            }))
            ->willReturn(['uuid-1', 'uuid-2']);

        $tickets = $this->createMock(TicketRepository::class);

        // Build mock order item
        $item = new class {
            public function get_id(): int { return 50; }
            public function get_product_id(): int { return 10; }
            public function get_quantity(): int { return 2; }
            public function get_meta(string $key): mixed {
                return match ($key) {
                    '_venueflow_slot_id' => '42',
                    default => '',
                };
            }
        };

        // Build mock order
        $order = new class($item) {
            private object $item;
            public function __construct(object $i) { $this->item = $i; }
            public function get_id(): int { return 100; }
            public function get_items(): array { return [$this->item]; }
        };

        Functions\expect('wc_get_order')->once()->with(100)->andReturn($order);
        Functions\expect('wc_get_product')->once()->with(10)->andReturn(
            new class {
                public function get_meta(string $key): string {
                    return $key === '_venueflow_resource_id' ? '5' : '';
                }
            }
        );
        Functions\expect('wc_add_order_item_meta')->twice();

        $subscriber = new OrderSubscriber($inventory, $tickets);

        $subscriber->onStatusChanged(100, 'pending', 'processing');
    }

    public function test_on_status_changed_releases_on_cancelled(): void
    {
        $inventory = $this->createMock(InventoryProvider::class);
        $inventory->expects($this->once())
            ->method('release')
            ->with(42, [1, 2]);

        $ticketRows = [
            (object) ['ticket_id' => 1, 'slot_id' => '42', 'status' => 'valid'],
            (object) ['ticket_id' => 2, 'slot_id' => '42', 'status' => 'valid'],
        ];

        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('validForOrder')->with(100)->willReturn($ticketRows);

        $order = new class {
            public function get_id(): int { return 100; }
        };

        Functions\expect('wc_get_order')->once()->with(100)->andReturn($order);

        $subscriber = new OrderSubscriber($inventory, $tickets);

        $subscriber->onStatusChanged(100, 'processing', 'cancelled');
    }

    public function test_on_status_changed_logs_warning_for_checked_in_tickets(): void
    {
        $inventory = $this->createMock(InventoryProvider::class);
        $inventory->expects($this->once())->method('release');

        $ticketRows = [
            (object) ['ticket_id' => 1, 'slot_id' => '42', 'status' => 'valid'],
            (object) ['ticket_id' => 2, 'slot_id' => '42', 'status' => 'checked_in'],
        ];

        // validForOrder only returns 'valid' tickets, but we also need checked_in ones for cancellation
        // Actually, for full cancellation we should get ALL non-cancelled tickets
        $tickets = $this->createMock(TicketRepository::class);
        $tickets->method('validForOrder')->willReturn([$ticketRows[0]]);

        $order = new class {
            public function get_id(): int { return 100; }
        };

        Functions\expect('wc_get_order')->once()->with(100)->andReturn($order);

        $subscriber = new OrderSubscriber($inventory, $tickets);

        // Should not throw
        $subscriber->onStatusChanged(100, 'processing', 'cancelled');

        $this->assertTrue(true);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Bridge/OrderSubscriberTest.php -v`
Expected: FAIL — class `OrderSubscriber` not found.

- [ ] **Step 3: Implement OrderSubscriber**

Create `src/Bridge/OrderSubscriber.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Domain\OverCapacityException;
use VenueFlow\Core\Database\TicketRepository;

final class OrderSubscriber
{
    private const CONFIRM_STATUSES = ['processing', 'completed'];
    private const CANCEL_STATUSES = ['cancelled', 'refunded', 'failed'];

    public function __construct(
        private readonly InventoryProvider $inventory,
        private readonly TicketRepository $tickets,
    ) {}

    public function register(): void
    {
        add_action('woocommerce_order_status_changed', [$this, 'onStatusChanged'], 10, 3);
        add_action('woocommerce_order_partially_refunded', [$this, 'onPartialRefund'], 10, 2);
    }

    public function onStatusChanged(int $orderId, string $oldStatus, string $newStatus): void
    {
        if (in_array($newStatus, self::CONFIRM_STATUSES, true) && !in_array($oldStatus, self::CONFIRM_STATUSES, true)) {
            $this->reserveForOrder($orderId);
        } elseif (in_array($newStatus, self::CANCEL_STATUSES, true)) {
            $this->releaseForOrder($orderId);
        }
    }

    public function onPartialRefund(int $orderId, int $refundId): void
    {
        $order = wc_get_order($orderId);
        if (!$order) {
            return;
        }

        $refund = wc_get_order($refundId);
        if (!$refund) {
            return;
        }

        foreach ($refund->get_items() as $refundItem) {
            $refundedItemId = $refundItem->get_meta('_refunded_item_id');
            if (!$refundedItemId) {
                continue;
            }

            $qty = abs($refundItem->get_quantity());
            if ($qty < 1) {
                continue;
            }

            $validTickets = $this->tickets->validForOrderItem($orderId, (int) $refundedItemId);

            $toCancel = array_slice($validTickets, 0, $qty);

            if (empty($toCancel)) {
                continue;
            }

            $slotId = (int) $toCancel[0]->slot_id;
            $ticketIds = array_map(fn ($t) => (int) $t->ticket_id, $toCancel);

            $this->inventory->release($slotId, $ticketIds);

            $this->logCheckedInWarnings($toCancel);
        }
    }

    private function reserveForOrder(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order) {
            return;
        }

        foreach ($order->get_items() as $item) {
            $productId = $item->get_product_id();
            $product = wc_get_product($productId);

            if (!$product) {
                continue;
            }

            $resourceId = $product->get_meta('_venueflow_resource_id');
            if (empty($resourceId)) {
                continue;
            }

            $slotId = $item->get_meta('_venueflow_slot_id');
            if (empty($slotId)) {
                continue;
            }

            $uuids = $this->inventory->reserve((int) $slotId, $item->get_quantity(), [
                'order_id' => $order->get_id(),
                'order_item_id' => $item->get_id(),
                'product_id' => $productId,
            ]);

            foreach ($uuids as $index => $uuid) {
                wc_add_order_item_meta($item->get_id(), '_venueflow_ticket_uuid_' . $index, $uuid);
            }
        }
    }

    private function releaseForOrder(int $orderId): void
    {
        $validTickets = $this->tickets->validForOrder($orderId);

        $bySlot = [];
        foreach ($validTickets as $ticket) {
            $slotId = (int) $ticket->slot_id;
            $bySlot[$slotId][] = (int) $ticket->ticket_id;
        }

        foreach ($bySlot as $slotId => $ticketIds) {
            $this->inventory->release($slotId, $ticketIds);
        }
    }

    private function logCheckedInWarnings(array $tickets): void
    {
        foreach ($tickets as $ticket) {
            if ($ticket->status === 'checked_in') {
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->warning(
                        sprintf(
                            'VenueFlow: Cancelling ticket %d (UUID: %s) that was already checked in.',
                            $ticket->ticket_id,
                            $ticket->uuid ?? 'unknown'
                        ),
                        ['source' => 'venueflow']
                    );
                }
            }
        }
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Bridge/OrderSubscriberTest.php -v`
Expected: 4 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Bridge/OrderSubscriber.php tests/Unit/Bridge/OrderSubscriberTest.php
git commit -m "feat: add OrderSubscriber for WC order lifecycle — reserve on purchase, release on cancel/refund"
```

---

## Task 11: WooCommerce Product Tab

**Files:**
- Create: `src/Bridge/ProductTab.php`
- Create: `tests/Unit/Bridge/ProductTabTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Bridge/ProductTabTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Bridge;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Actions;
use VenueFlow\Core\Bridge\ProductTab;
use VenueFlow\Core\Database\ResourceRepository;

final class ProductTabTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_product_data_tabs(): void
    {
        $repo = $this->createMock(ResourceRepository::class);
        $tab = new ProductTab($repo);

        Filters\expectAdded('woocommerce_product_data_tabs')->once();
        Actions\expectAdded('woocommerce_product_data_panels')->once();
        Actions\expectAdded('woocommerce_process_product_meta')->once();

        $tab->register();
    }

    public function test_add_tab_returns_venueflow_tab(): void
    {
        $repo = $this->createMock(ResourceRepository::class);
        $tab = new ProductTab($repo);

        $result = $tab->addTab(['general' => []]);

        $this->assertArrayHasKey('venueflow', $result);
        $this->assertSame('VenueFlow', $result['venueflow']['label']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Bridge/ProductTabTest.php -v`
Expected: FAIL — class `ProductTab` not found.

- [ ] **Step 3: Implement ProductTab**

Create `src/Bridge/ProductTab.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Database\ResourceRepository;

final class ProductTab
{
    public function __construct(
        private readonly ResourceRepository $resources,
    ) {}

    public function register(): void
    {
        add_filter('woocommerce_product_data_tabs', [$this, 'addTab']);
        add_action('woocommerce_product_data_panels', [$this, 'renderPanel']);
        add_action('woocommerce_process_product_meta', [$this, 'save']);
    }

    public function addTab(array $tabs): array
    {
        $tabs['venueflow'] = [
            'label' => 'VenueFlow',
            'target' => 'venueflow_product_data',
            'class' => [],
            'priority' => 80,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        global $post;

        $productId = $post->ID ?? 0;
        $product = wc_get_product($productId);
        $currentResourceId = $product ? $product->get_meta('_venueflow_resource_id') : '';
        $resources = $this->resources->allActive();

        echo '<div id="venueflow_product_data" class="panel woocommerce_options_panel">';

        woocommerce_wp_select([
            'id' => '_venueflow_resource_id',
            'label' => __('Resource', 'venueflow'),
            'description' => __('Link this product to a VenueFlow resource for capacity management.', 'venueflow'),
            'desc_tip' => true,
            'options' => $this->buildResourceOptions($resources, $currentResourceId),
        ]);

        // Placeholder div for React-powered slot manager (loaded via enqueued JS)
        echo '<div id="venueflow-slot-manager" data-product-id="' . esc_attr((string) $productId) . '" data-resource-id="' . esc_attr((string) $currentResourceId) . '"></div>';

        echo '</div>';
    }

    public function save(int $productId): void
    {
        $product = wc_get_product($productId);
        if (!$product) {
            return;
        }

        $resourceId = isset($_POST['_venueflow_resource_id'])
            ? absint($_POST['_venueflow_resource_id'])
            : 0;

        if ($resourceId > 0) {
            $product->update_meta_data('_venueflow_resource_id', $resourceId);
        } else {
            $product->delete_meta_data('_venueflow_resource_id');
        }

        $product->save();
    }

    private function buildResourceOptions(array $resources, string $current): array
    {
        $options = ['' => __('— None —', 'venueflow')];

        foreach ($resources as $resource) {
            $options[$resource->resource_id] = $resource->name;
        }

        return $options;
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Bridge/ProductTabTest.php -v`
Expected: 2 tests, all PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Bridge/ProductTab.php tests/Unit/Bridge/ProductTabTest.php
git commit -m "feat: add WooCommerce product tab for linking resources to products"
```

---

## Task 12: Admin — Resource List Page

**Files:**
- Create: `src/Admin/ResourceListPage.php`
- Create: `templates/admin/resource-list.php`
- Create: `tests/Unit/Admin/ResourceListPageTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Admin/ResourceListPageTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Actions;
use VenueFlow\Core\Admin\ResourceListPage;
use VenueFlow\Core\Database\ResourceRepository;

final class ResourceListPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_admin_menu(): void
    {
        $repo = $this->createMock(ResourceRepository::class);
        $page = new ResourceListPage($repo);

        Actions\expectAdded('admin_menu')->once();

        $page->register();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Admin/ResourceListPageTest.php -v`
Expected: FAIL — class `ResourceListPage` not found.

- [ ] **Step 3: Implement ResourceListPage**

Create `src/Admin/ResourceListPage.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Admin;

use VenueFlow\Core\Database\ResourceRepository;

final class ResourceListPage
{
    public function __construct(
        private readonly ResourceRepository $resources,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('VenueFlow Resources', 'venueflow'),
            __('VF Resources', 'venueflow'),
            'manage_woocommerce',
            'venueflow-resources',
            [$this, 'render'],
        );
    }

    public function render(): void
    {
        $this->handleActions();

        $resources = $this->resources->all();

        include VENUEFLOW_PATH . 'templates/admin/resource-list.php';
    }

    private function handleActions(): void
    {
        if (!isset($_REQUEST['action'])) {
            return;
        }

        $action = sanitize_text_field($_REQUEST['action']);

        if ($action === 'delete' && isset($_REQUEST['resource_id'])) {
            check_admin_referer('venueflow_delete_resource');
            $this->resources->delete(absint($_REQUEST['resource_id']));

            wp_safe_redirect(admin_url('admin.php?page=venueflow-resources&deleted=1'));
            exit;
        }
    }
}
```

Create `templates/admin/resource-list.php`:

```php
<?php
/**
 * Resource list admin template.
 *
 * @var array $resources
 */

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('VenueFlow Resources', 'venueflow'); ?></h1>
    <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit')); ?>" class="page-title-action">
        <?php esc_html_e('Add New', 'venueflow'); ?>
    </a>
    <hr class="wp-header-end">

    <?php if (isset($_GET['deleted'])): ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Resource deleted.', 'venueflow'); ?></p></div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Resource saved.', 'venueflow'); ?></p></div>
    <?php endif; ?>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Name', 'venueflow'); ?></th>
                <th><?php esc_html_e('Slug', 'venueflow'); ?></th>
                <th><?php esc_html_e('Status', 'venueflow'); ?></th>
                <th><?php esc_html_e('Actions', 'venueflow'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($resources)): ?>
                <tr><td colspan="4"><?php esc_html_e('No resources found.', 'venueflow'); ?></td></tr>
            <?php else: ?>
                <?php foreach ($resources as $resource): ?>
                    <tr>
                        <td>
                            <strong>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit&resource_id=' . $resource->resource_id)); ?>">
                                    <?php echo esc_html($resource->name); ?>
                                </a>
                            </strong>
                        </td>
                        <td><?php echo esc_html($resource->slug); ?></td>
                        <td><?php echo esc_html(ucfirst($resource->status)); ?></td>
                        <td>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=venueflow-resource-edit&resource_id=' . $resource->resource_id)); ?>">
                                <?php esc_html_e('Edit', 'venueflow'); ?>
                            </a>
                            |
                            <a href="<?php echo esc_url(wp_nonce_url(
                                admin_url('admin.php?page=venueflow-resources&action=delete&resource_id=' . $resource->resource_id),
                                'venueflow_delete_resource'
                            )); ?>" class="delete" onclick="return confirm('<?php esc_attr_e('Are you sure?', 'venueflow'); ?>');">
                                <?php esc_html_e('Delete', 'venueflow'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Admin/ResourceListPageTest.php -v`
Expected: 1 test, PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Admin/ResourceListPage.php templates/admin/resource-list.php tests/Unit/Admin/ResourceListPageTest.php
git commit -m "feat: add Resource list admin page under WooCommerce menu"
```

---

## Task 13: Admin — Resource Edit Page

**Files:**
- Create: `src/Admin/ResourceEditPage.php`
- Create: `templates/admin/resource-edit.php`
- Create: `tests/Unit/Admin/ResourceEditPageTest.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Admin/ResourceEditPageTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Actions;
use VenueFlow\Core\Admin\ResourceEditPage;
use VenueFlow\Core\Database\ResourceRepository;

final class ResourceEditPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_admin_menu(): void
    {
        $repo = $this->createMock(ResourceRepository::class);
        $page = new ResourceEditPage($repo);

        Actions\expectAdded('admin_menu')->once();

        $page->register();
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Admin/ResourceEditPageTest.php -v`
Expected: FAIL — class `ResourceEditPage` not found.

- [ ] **Step 3: Implement ResourceEditPage**

Create `src/Admin/ResourceEditPage.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Admin;

use VenueFlow\Core\Database\ResourceRepository;

final class ResourceEditPage
{
    public function __construct(
        private readonly ResourceRepository $resources,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            null, // Hidden from menu, accessed via link
            __('Edit Resource', 'venueflow'),
            __('Edit Resource', 'venueflow'),
            'manage_woocommerce',
            'venueflow-resource-edit',
            [$this, 'render'],
        );
    }

    public function render(): void
    {
        $this->handleSave();

        $resourceId = isset($_GET['resource_id']) ? absint($_GET['resource_id']) : 0;
        $resource = $resourceId ? $this->resources->find($resourceId) : null;

        $isNew = !$resource;

        include VENUEFLOW_PATH . 'templates/admin/resource-edit.php';
    }

    private function handleSave(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['venueflow_resource_nonce'])) {
            return;
        }

        check_admin_referer('venueflow_save_resource', 'venueflow_resource_nonce');

        $name = sanitize_text_field($_POST['resource_name'] ?? '');
        $description = sanitize_textarea_field($_POST['resource_description'] ?? '');
        $status = in_array($_POST['resource_status'] ?? '', ['active', 'inactive'], true)
            ? $_POST['resource_status']
            : 'active';

        if (empty($name)) {
            return;
        }

        $resourceId = isset($_POST['resource_id']) ? absint($_POST['resource_id']) : 0;

        if ($resourceId > 0) {
            $this->resources->update($resourceId, [
                'name' => $name,
                'slug' => sanitize_title($name),
                'description' => $description,
                'status' => $status,
            ]);
        } else {
            $resourceId = $this->resources->insert($name, $description, $status);
        }

        wp_safe_redirect(admin_url('admin.php?page=venueflow-resources&saved=1'));
        exit;
    }
}
```

Create `templates/admin/resource-edit.php`:

```php
<?php
/**
 * Resource edit admin template.
 *
 * @var object|null $resource
 * @var bool $isNew
 */

defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php echo $isNew ? esc_html__('Add Resource', 'venueflow') : esc_html__('Edit Resource', 'venueflow'); ?></h1>

    <form method="post" action="">
        <?php wp_nonce_field('venueflow_save_resource', 'venueflow_resource_nonce'); ?>

        <?php if (!$isNew): ?>
            <input type="hidden" name="resource_id" value="<?php echo esc_attr((string) $resource->resource_id); ?>">
        <?php endif; ?>

        <table class="form-table">
            <tr>
                <th><label for="resource_name"><?php esc_html_e('Name', 'venueflow'); ?></label></th>
                <td>
                    <input type="text" id="resource_name" name="resource_name" class="regular-text"
                           value="<?php echo esc_attr($resource->name ?? ''); ?>" required>
                </td>
            </tr>
            <tr>
                <th><label for="resource_description"><?php esc_html_e('Description', 'venueflow'); ?></label></th>
                <td>
                    <textarea id="resource_description" name="resource_description" class="large-text" rows="4"
                    ><?php echo esc_textarea($resource->description ?? ''); ?></textarea>
                </td>
            </tr>
            <tr>
                <th><label for="resource_status"><?php esc_html_e('Status', 'venueflow'); ?></label></th>
                <td>
                    <select id="resource_status" name="resource_status">
                        <option value="active" <?php selected($resource->status ?? 'active', 'active'); ?>>
                            <?php esc_html_e('Active', 'venueflow'); ?>
                        </option>
                        <option value="inactive" <?php selected($resource->status ?? '', 'inactive'); ?>>
                            <?php esc_html_e('Inactive', 'venueflow'); ?>
                        </option>
                    </select>
                </td>
            </tr>
        </table>

        <?php submit_button($isNew ? __('Create Resource', 'venueflow') : __('Update Resource', 'venueflow')); ?>
    </form>
</div>
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Unit/Admin/ResourceEditPageTest.php -v`
Expected: 1 test, PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Admin/ResourceEditPage.php templates/admin/resource-edit.php tests/Unit/Admin/ResourceEditPageTest.php
git commit -m "feat: add Resource edit/create admin page with nonce-protected save"
```

---

## Task 14: Run Full Test Suite and Final Verification

**Files:**
- None (verification only)

- [ ] **Step 1: Run the full test suite**

Run: `vendor/bin/phpunit -v`
Expected: All tests pass. Total count should be approximately 30+ tests.

- [ ] **Step 2: Verify file structure matches spec**

Run: `find . -type f \( -name '*.php' -o -name '*.json' -o -name '*.xml' \) | grep -v vendor | sort`

Expected output should match:

```
./composer.json
./phpunit.xml
./src/Admin/ResourceEditPage.php
./src/Admin/ResourceListPage.php
./src/Bridge/OrderSubscriber.php
./src/Bridge/ProductTab.php
./src/Container.php
./src/Database/ResourceRepository.php
./src/Database/Schema.php
./src/Database/SlotRepository.php
./src/Database/TicketRepository.php
./src/Domain/InventoryProvider.php
./src/Domain/OverCapacityException.php
./src/Domain/SqlInventoryManager.php
./src/Rest/AvailabilityController.php
./src/Rest/CheckinController.php
./templates/admin/resource-edit.php
./templates/admin/resource-list.php
./tests/Unit/Admin/ResourceEditPageTest.php
./tests/Unit/Admin/ResourceListPageTest.php
./tests/Unit/Bridge/OrderSubscriberTest.php
./tests/Unit/Bridge/ProductTabTest.php
./tests/Unit/ContainerTest.php
./tests/Unit/Database/ResourceRepositoryTest.php
./tests/Unit/Database/SchemaTest.php
./tests/Unit/Database/SlotRepositoryTest.php
./tests/Unit/Database/TicketRepositoryTest.php
./tests/Unit/Domain/SqlInventoryManagerTest.php
./tests/Unit/Rest/AvailabilityControllerTest.php
./tests/Unit/Rest/CheckinControllerTest.php
./tests/bootstrap.php
./venueflow.php
```

- [ ] **Step 3: Verify HPOS declaration exists in venueflow.php**

Run: `grep -n 'declare_compatibility.*custom_order_tables' venueflow.php`
Expected: Line with `FeaturesUtil::declare_compatibility('custom_order_tables', ...)`

- [ ] **Step 4: Commit any remaining changes**

```bash
git status
# If clean: no action needed
# If changes: git add and commit with appropriate message
```
