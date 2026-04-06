# Slot Selector, Build System & Admin Slot Manager — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a frontend slot selector on the product page, a React-based admin slot manager in the WC product tab, and the `@wordpress/scripts` build system.

**Architecture:** Hybrid approach — React + `@wordpress/components` for the admin slot manager (complex CRUD UI), Interactivity API for the frontend slot selector (lightweight, SSR). PHP CartHandler bridges the slot selection into the WC order flow.

**Tech Stack:** PHP 8.1, WordPress 6.5+, WooCommerce 8.0+, `@wordpress/scripts` (webpack), React, `@wordpress/components`, Interactivity API, PHPUnit 10, Brain Monkey, Mockery.

**Spec:** `docs/superpowers/specs/2026-04-06-slot-selector-and-admin-manager-design.md`

---

### Task 1: Cleanup — Remove standalone resource admin pages

Remove the admin pages that managed resources independently. Resources are now 1:1 with products and managed from the product tab.

**Files:**
- Delete: `src/Admin/ResourceListPage.php`
- Delete: `src/Admin/ResourceEditPage.php`
- Delete: `templates/admin/resource-list.php`
- Delete: `templates/admin/resource-edit.php`
- Delete: `tests/Unit/Admin/ResourceListPageTest.php`
- Delete: `tests/Unit/Admin/ResourceEditPageTest.php`
- Modify: `venueflow.php`

- [ ] **Step 1: Delete admin page files and their templates**

```bash
rm src/Admin/ResourceListPage.php src/Admin/ResourceEditPage.php
rm -rf templates/
rm tests/Unit/Admin/ResourceListPageTest.php tests/Unit/Admin/ResourceEditPageTest.php
```

- [ ] **Step 2: Remove admin page registrations from venueflow.php**

In `venueflow.php`, remove these `use` statements:

```php
use VenueFlow\Core\Admin\ResourceListPage;
use VenueFlow\Core\Admin\ResourceEditPage;
```

Remove these container registrations from `venueflow_boot()`:

```php
    $container->set(ResourceListPage::class, fn (Container $c) => new ResourceListPage(
        $c->get(ResourceRepository::class),
    ));

    $container->set(ResourceEditPage::class, fn (Container $c) => new ResourceEditPage(
        $c->get(ResourceRepository::class),
    ));
```

Remove these lines from `venueflow_init()`:

```php
    // Register Admin pages
    $container->get(ResourceListPage::class)->register();
    $container->get(ResourceEditPage::class)->register();
```

- [ ] **Step 3: Run tests to verify nothing broke**

Run: `vendor/bin/phpunit --testdox`
Expected: All remaining tests pass (the deleted test files are gone, other tests unaffected).

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "refactor: remove standalone resource admin pages

Resources are now managed 1:1 from the WC product tab.
Removed ResourceListPage, ResourceEditPage, and their templates/tests."
```

---

### Task 2: Schema — Add new columns to vf_resources

Add `product_id`, `selector_type`, `show_availability`, and `availability_threshold` columns.

**Files:**
- Modify: `src/Database/Schema.php`
- Test: `tests/Unit/Database/SchemaTest.php`

- [ ] **Step 1: Update the Schema SQL**

In `src/Database/Schema.php`, replace the `vf_resources` CREATE TABLE statement:

```php
CREATE TABLE {$prefix}vf_resources (
    resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    description TEXT NULL,
    selector_type ENUM('calendar','dropdown') NOT NULL DEFAULT 'calendar',
    show_availability TINYINT(1) NOT NULL DEFAULT 1,
    availability_threshold INT UNSIGNED NOT NULL DEFAULT 5,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY  (resource_id),
    UNIQUE KEY slug (slug),
    UNIQUE KEY product_id (product_id)
) {$charset};
```

- [ ] **Step 2: Run tests to verify schema test still captures SQL**

Run: `vendor/bin/phpunit --testdox tests/Unit/Database/SchemaTest.php`
Expected: PASS (the test verifies `dbDelta` is called, not exact SQL content).

- [ ] **Step 3: Commit**

```bash
git add src/Database/Schema.php
git commit -m "feat: add product_id, selector_type, availability columns to vf_resources"
```

---

### Task 3: Repository — Add findByProductId and insertForProduct

Add methods for the 1:1 resource-product relationship.

**Files:**
- Modify: `src/Database/ResourceRepositoryInterface.php`
- Modify: `src/Database/ResourceRepository.php`
- Test: `tests/Unit/Database/ResourceRepositoryTest.php`

- [ ] **Step 1: Write the failing tests**

Add these test methods to `tests/Unit/Database/ResourceRepositoryTest.php`:

```php
// -------------------------------------------------------------------------
// Test: findByProductId returns resource
// -------------------------------------------------------------------------

public function test_find_by_product_id_returns_resource(): void
{
    $expected = (object) ['resource_id' => 1, 'product_id' => 42, 'name' => 'Sala A'];

    $this->wpdb->method('prepare')
        ->willReturn('prepared_sql');
    $this->wpdb->method('get_row')
        ->willReturn($expected);

    $result = $this->repository->findByProductId(42);

    $this->assertSame($expected, $result);
}

// -------------------------------------------------------------------------
// Test: findByProductId returns null when not found
// -------------------------------------------------------------------------

public function test_find_by_product_id_returns_null_when_missing(): void
{
    $this->wpdb->method('prepare')
        ->willReturn('prepared_sql');
    $this->wpdb->method('get_row')
        ->willReturn(null);

    $result = $this->repository->findByProductId(999);

    $this->assertNull($result);
}

// -------------------------------------------------------------------------
// Test: insertForProduct creates resource linked to product
// -------------------------------------------------------------------------

public function test_insert_for_product_creates_linked_resource(): void
{
    $this->wpdb->insert_id = 5;

    $this->wpdb->expects($this->once())
        ->method('insert')
        ->with(
            'wp_vf_resources',
            $this->callback(function (array $data): bool {
                return $data['product_id'] === 42
                    && $data['name'] === 'Product #42'
                    && $data['status'] === 'active';
            })
        );

    $result = $this->repository->insertForProduct(42, 'Product #42');

    $this->assertSame(5, $result);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit --testdox tests/Unit/Database/ResourceRepositoryTest.php --filter="find_by_product|insert_for_product"`
Expected: FAIL — methods don't exist yet.

- [ ] **Step 3: Add methods to the interface**

In `src/Database/ResourceRepositoryInterface.php`, add:

```php
    public function findByProductId(int $productId): ?object;

    public function insertForProduct(int $productId, string $name): int;

    public function updateConfig(int $resourceId, array $config): void;
```

- [ ] **Step 4: Implement the methods**

In `src/Database/ResourceRepository.php`, add these methods:

```php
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
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit --testdox tests/Unit/Database/ResourceRepositoryTest.php`
Expected: All tests PASS.

- [ ] **Step 6: Commit**

```bash
git add src/Database/ResourceRepositoryInterface.php src/Database/ResourceRepository.php tests/Unit/Database/ResourceRepositoryTest.php
git commit -m "feat: add findByProductId, insertForProduct, updateConfig to ResourceRepository"
```

---

### Task 4: Build system — package.json, webpack, .gitignore

Set up `@wordpress/scripts` with two entry points.

**Files:**
- Create: `package.json`
- Create: `webpack.config.js`
- Modify: `.gitignore`

- [ ] **Step 1: Create package.json**

Create `package.json` at project root:

```json
{
  "name": "venueflow",
  "private": true,
  "scripts": {
    "build": "wp-scripts build",
    "start": "wp-scripts start",
    "lint:js": "wp-scripts lint-js",
    "lint:css": "wp-scripts lint-style"
  },
  "devDependencies": {
    "@wordpress/scripts": "^28.0"
  },
  "dependencies": {
    "@wordpress/api-fetch": "^7.0",
    "@wordpress/components": "^28.0",
    "@wordpress/element": "^6.0",
    "@wordpress/i18n": "^5.0",
    "@wordpress/interactivity": "^6.0"
  }
}
```

- [ ] **Step 2: Create webpack.config.js**

Create `webpack.config.js` at project root:

```js
const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const path = require('path');

module.exports = {
    ...defaultConfig,
    entry: {
        'admin-slot-manager': path.resolve(
            __dirname,
            'src/js/admin/slot-manager/index.js'
        ),
        'frontend-slot-selector': path.resolve(
            __dirname,
            'src/js/frontend/slot-selector/view.js'
        ),
    },
    output: {
        ...defaultConfig.output,
        path: path.resolve(__dirname, 'build'),
    },
};
```

- [ ] **Step 3: Update .gitignore**

Add these entries to `.gitignore`:

```
node_modules/
build/
```

- [ ] **Step 4: Create minimal entry point files so build succeeds**

Create `src/js/admin/slot-manager/index.js`:

```js
/**
 * VenueFlow Admin Slot Manager — entry point.
 *
 * Mounts the React app on #venueflow-slot-manager in the WC product tab.
 */
console.log('VenueFlow admin slot manager loaded');
```

Create `src/js/frontend/slot-selector/view.js`:

```js
/**
 * VenueFlow Frontend Slot Selector — Interactivity API entry point.
 */
console.log('VenueFlow slot selector loaded');
```

- [ ] **Step 5: Install dependencies and run build**

```bash
npm install
npm run build
```

Expected: Build succeeds, creates `build/admin-slot-manager.js`, `build/admin-slot-manager.asset.php`, `build/frontend-slot-selector.js`, `build/frontend-slot-selector.asset.php`.

- [ ] **Step 6: Verify build output**

```bash
ls build/
```

Expected output includes: `admin-slot-manager.js`, `admin-slot-manager.asset.php`, `frontend-slot-selector.js`, `frontend-slot-selector.asset.php`.

- [ ] **Step 7: Commit**

```bash
git add package.json webpack.config.js .gitignore src/js/admin/slot-manager/index.js src/js/frontend/slot-selector/view.js
git commit -m "feat: add @wordpress/scripts build system with admin and frontend entry points"
```

---

### Task 5: ProductTab rewrite — activation toggle + mount point + enqueue

Replace the resource dropdown with an activation toggle and React mount point.

**Files:**
- Rewrite: `src/Bridge/ProductTab.php`
- Rewrite: `tests/Unit/Bridge/ProductTabTest.php`

- [ ] **Step 1: Write the failing tests**

Replace `tests/Unit/Bridge/ProductTabTest.php` entirely:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Bridge;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Mockery;
use VenueFlow\Core\Bridge\ProductTab;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ProductTabTest extends TestCase
{
    private ResourceRepositoryInterface $resources;
    private ProductTab $tab;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->resources = Mockery::mock(ResourceRepositoryInterface::class);
        $this->tab = new ProductTab($this->resources);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_into_product_data_tabs(): void
    {
        Filters\expectAdded('woocommerce_product_data_tabs')
            ->once()
            ->with([$this->tab, 'addTab']);

        Actions\expectAdded('woocommerce_product_data_panels')
            ->once()
            ->with([$this->tab, 'renderPanel']);

        Actions\expectAdded('woocommerce_process_product_meta')
            ->once()
            ->with([$this->tab, 'save']);

        Actions\expectAdded('admin_enqueue_scripts')
            ->once()
            ->with([$this->tab, 'enqueueAssets']);

        $this->tab->register();

        $this->addToAssertionCount(1);
    }

    public function test_add_tab_returns_venueflow_tab(): void
    {
        $existing = ['general' => ['label' => 'General']];

        $result = $this->tab->addTab($existing);

        $this->assertArrayHasKey('venueflow', $result);
        $this->assertSame('VenueFlow', $result['venueflow']['label']);
        $this->assertSame('venueflow_product_data', $result['venueflow']['target']);
    }

    public function test_save_creates_resource_when_activated_and_none_exists(): void
    {
        $_POST['venueflow_active'] = '1';
        $_POST['venueflow_nonce'] = 'valid';

        Monkey\Functions\expect('wp_verify_nonce')
            ->once()
            ->with('valid', 'venueflow_product_tab')
            ->andReturn(true);

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn(null);

        Monkey\Functions\expect('get_the_title')
            ->once()
            ->with(42)
            ->andReturn('Planetario Show');

        $this->resources->shouldReceive('insertForProduct')
            ->once()
            ->with(42, 'Planetario Show')
            ->andReturn(7);

        $product = new class(42) {
            private int $id;
            private array $meta = [];
            public function __construct(int $id) { $this->id = $id; }
            public function get_id(): int { return $this->id; }
            public function get_meta(string $key): string { return ''; }
            public function update_meta_data(string $key, mixed $value): void {
                $this->meta[$key] = $value;
            }
            public function save(): void {}
        };

        Monkey\Functions\expect('wc_get_product')
            ->once()
            ->with(42)
            ->andReturn($product);

        $this->tab->save(42);

        $this->addToAssertionCount(1);
    }

    public function test_save_deactivates_existing_resource(): void
    {
        $_POST['venueflow_nonce'] = 'valid';
        unset($_POST['venueflow_active']);

        Monkey\Functions\expect('wp_verify_nonce')
            ->once()
            ->with('valid', 'venueflow_product_tab')
            ->andReturn(true);

        $resource = (object) ['resource_id' => 7, 'product_id' => 42];

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn($resource);

        $this->resources->shouldReceive('update')
            ->once()
            ->with(7, ['status' => 'inactive']);

        $this->tab->save(42);

        $this->addToAssertionCount(1);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit --testdox tests/Unit/Bridge/ProductTabTest.php`
Expected: FAIL — new methods (`enqueueAssets`, new `save` logic) don't exist yet.

- [ ] **Step 3: Rewrite ProductTab.php**

Replace `src/Bridge/ProductTab.php` entirely:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ProductTab
{
    public function __construct(
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        add_filter('woocommerce_product_data_tabs', [$this, 'addTab']);
        add_action('woocommerce_product_data_panels', [$this, 'renderPanel']);
        add_action('woocommerce_process_product_meta', [$this, 'save']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addTab(array $tabs): array
    {
        $tabs['venueflow'] = [
            'label'    => 'VenueFlow',
            'target'   => 'venueflow_product_data',
            'class'    => [],
            'priority' => 80,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        global $post;

        $productId = $post->ID ?? 0;
        $resource = $this->resources->findByProductId($productId);
        $isActive = $resource && $resource->status === 'active';

        $config = $resource ? [
            'resourceId'            => (int) $resource->resource_id,
            'selectorType'          => $resource->selector_type ?? 'calendar',
            'showAvailability'      => (bool) ($resource->show_availability ?? true),
            'availabilityThreshold' => (int) ($resource->availability_threshold ?? 5),
        ] : [];

        echo '<div id="venueflow_product_data" class="panel woocommerce_options_panel">';

        wp_nonce_field('venueflow_product_tab', 'venueflow_nonce');

        echo '<div class="options_group">';
        woocommerce_wp_checkbox([
            'id'    => 'venueflow_active',
            'label' => __('Activar VenueFlow', 'venueflow'),
            'value' => $isActive ? 'yes' : 'no',
        ]);
        echo '</div>';

        echo '<div id="venueflow-slot-manager"'
            . ' data-product-id="' . esc_attr((string) $productId) . '"'
            . ' data-config="' . esc_attr(wp_json_encode($config)) . '"'
            . '></div>';

        echo '</div>';
    }

    public function save(int $productId): void
    {
        if (!isset($_POST['venueflow_nonce'])) {
            return;
        }
        if (!wp_verify_nonce($_POST['venueflow_nonce'], 'venueflow_product_tab')) {
            return;
        }

        $isActive = !empty($_POST['venueflow_active']);
        $resource = $this->resources->findByProductId($productId);

        if ($isActive && !$resource) {
            $name = get_the_title($productId);
            $resourceId = $this->resources->insertForProduct($productId, $name);

            $product = wc_get_product($productId);
            if ($product) {
                $product->update_meta_data('_venueflow_resource_id', $resourceId);
                $product->save();
            }
        } elseif ($isActive && $resource) {
            $this->resources->update((int) $resource->resource_id, ['status' => 'active']);
        } elseif (!$isActive && $resource) {
            $this->resources->update((int) $resource->resource_id, ['status' => 'inactive']);
        }
    }

    public function enqueueAssets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'product') {
            return;
        }

        $assetFile = VENUEFLOW_PATH . 'build/admin-slot-manager.asset.php';
        if (!file_exists($assetFile)) {
            return;
        }

        $asset = require $assetFile;

        wp_enqueue_script(
            'venueflow-admin-slot-manager',
            VENUEFLOW_URL . 'build/admin-slot-manager.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_enqueue_style(
            'venueflow-admin-slot-manager',
            VENUEFLOW_URL . 'build/admin-slot-manager.css',
            ['wp-components'],
            $asset['version']
        );
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit --testdox tests/Unit/Bridge/ProductTabTest.php`
Expected: All tests PASS.

- [ ] **Step 5: Commit**

```bash
git add src/Bridge/ProductTab.php tests/Unit/Bridge/ProductTabTest.php
git commit -m "feat: rewrite ProductTab with activation toggle, mount point, and asset enqueue"
```

---

### Task 6: AdminSlotController — REST CRUD for slots

Admin REST API for listing, creating, updating, deleting, and bulk-generating slots.

**Files:**
- Create: `src/Rest/AdminSlotController.php`
- Create: `tests/Unit/Rest/AdminSlotControllerTest.php`
- Modify: `venueflow.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Rest/AdminSlotControllerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Mockery;
use VenueFlow\Core\Rest\AdminSlotController;
use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class AdminSlotControllerTest extends TestCase
{
    private SlotRepositoryInterface $slots;
    private ResourceRepositoryInterface $resources;
    private AdminSlotController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->slots = Mockery::mock(SlotRepositoryInterface::class);
        $this->resources = Mockery::mock(ResourceRepositoryInterface::class);
        $this->controller = new AdminSlotController($this->slots, $this->resources);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_list_returns_slots_for_resource(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'resource_id' => 1,
                    'from' => '2026-05-01',
                    'to' => '2026-05-31',
                    default => null,
                };
            }
        };

        $slots = [
            (object) ['slot_id' => 1, 'event_date' => '2026-05-01', 'start_time' => '10:00:00'],
            (object) ['slot_id' => 2, 'event_date' => '2026-05-01', 'start_time' => '12:00:00'],
        ];

        $this->slots->shouldReceive('forResourceInRange')
            ->once()
            ->with(1, '2026-05-01', '2026-05-31')
            ->andReturn($slots);

        $result = $this->controller->listSlots($request);

        $this->assertCount(2, $result);
        $this->assertSame(1, $result[0]->slot_id);
    }

    public function test_create_inserts_single_slot(): void
    {
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 1,
                    'event_date' => '2026-05-15',
                    'start_time' => '10:00',
                    'end_time' => '12:00',
                    'max_capacity' => 30,
                ];
            }
        };

        Monkey\Functions\expect('absint')->once()->with(1)->andReturn(1);
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->slots->shouldReceive('insert')
            ->once()
            ->with(Mockery::on(function (array $data): bool {
                return $data['resource_id'] === 1
                    && $data['event_date'] === '2026-05-15'
                    && $data['start_time'] === '10:00'
                    && $data['end_time'] === '12:00'
                    && $data['max_capacity'] === 30;
            }))
            ->andReturn(99);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(99)
            ->andReturn((object) ['slot_id' => 99, 'event_date' => '2026-05-15']);

        $result = $this->controller->createSlot($request);

        $this->assertSame(99, $result->slot_id);
    }

    public function test_bulk_generate_creates_correct_number_of_slots(): void
    {
        // 2026-05-04 is a Monday. Range Mon-Fri for one week = 5 days, 2 times each = 10 slots.
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 1,
                    'date_from' => '2026-05-04',
                    'date_to' => '2026-05-08',
                    'days_of_week' => [1, 2, 3, 4, 5],
                    'times' => [
                        ['start' => '10:00', 'end' => '12:00'],
                        ['start' => '14:00', 'end' => '16:00'],
                    ],
                    'max_capacity' => 30,
                ];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $insertCount = 0;
        $this->slots->shouldReceive('insert')
            ->times(10)
            ->andReturnUsing(function () use (&$insertCount) {
                return ++$insertCount;
            });

        $result = $this->controller->bulkGenerate($request);

        $this->assertSame(10, $result['created']);
    }

    public function test_update_slot_changes_fields(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 5,
                    default => null,
                };
            }
            public function get_json_params(): array {
                return ['max_capacity' => 50, 'status' => 'closed'];
            }
        };

        Monkey\Functions\expect('absint')->once()->with(5)->andReturn(5);
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->slots->shouldReceive('find')
            ->once()
            ->with(5)
            ->andReturn((object) ['slot_id' => 5]);

        $this->slots->shouldReceive('update')
            ->once()
            ->with(5, Mockery::on(function (array $data): bool {
                return $data['max_capacity'] === 50 && $data['status'] === 'closed';
            }));

        $this->slots->shouldReceive('find')
            ->once()
            ->with(5)
            ->andReturn((object) ['slot_id' => 5, 'max_capacity' => 50, 'status' => 'closed']);

        $result = $this->controller->updateSlot($request);

        $this->assertSame(5, $result->slot_id);
    }

    public function test_delete_slot_with_bookings_returns_409(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 3,
                    default => null,
                };
            }
        };

        Monkey\Functions\expect('absint')->once()->with(3)->andReturn(3);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(3)
            ->andReturn((object) ['slot_id' => 3, 'booked_count' => 2]);

        $result = $this->controller->deleteSlot($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('has_bookings', $result->get_error_code());
    }

    public function test_delete_slot_without_bookings_succeeds(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 3,
                    default => null,
                };
            }
        };

        Monkey\Functions\expect('absint')->once()->with(3)->andReturn(3);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(3)
            ->andReturn((object) ['slot_id' => 3, 'booked_count' => 0]);

        $this->slots->shouldReceive('delete')
            ->once()
            ->with(3);

        $result = $this->controller->deleteSlot($request);

        $this->assertSame(['deleted' => true], $result);
    }

    public function test_save_config_updates_resource(): void
    {
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 7,
                    'selector_type' => 'dropdown',
                    'show_availability' => false,
                    'availability_threshold' => 3,
                ];
            }
        };

        Monkey\Functions\expect('absint')->once()->with(7)->andReturn(7);
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->resources->shouldReceive('updateConfig')
            ->once()
            ->with(7, Mockery::on(function (array $config): bool {
                return $config['selector_type'] === 'dropdown'
                    && $config['show_availability'] === 0
                    && $config['availability_threshold'] === 3;
            }));

        $this->resources->shouldReceive('find')
            ->once()
            ->with(7)
            ->andReturn((object) ['resource_id' => 7, 'selector_type' => 'dropdown']);

        $result = $this->controller->saveConfig($request);

        $this->assertSame(7, $result->resource_id);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit --testdox tests/Unit/Rest/AdminSlotControllerTest.php`
Expected: FAIL — class doesn't exist yet.

- [ ] **Step 3: Implement AdminSlotController**

Create `src/Rest/AdminSlotController.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class AdminSlotController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly SlotRepositoryInterface $slots,
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/admin/slots', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'listSlots'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/bulk', [
            'methods'             => 'POST',
            'callback'            => [$this, 'bulkGenerate'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/bulk-delete', [
            'methods'             => 'POST',
            'callback'            => [$this, 'bulkDelete'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/(?P<slot_id>\d+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'updateSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'deleteSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/resource/config', [
            'methods'             => 'POST',
            'callback'            => [$this, 'saveConfig'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
    }

    public function checkPermission(): bool
    {
        return current_user_can('manage_woocommerce');
    }

    public function listSlots(object $request): array
    {
        $resourceId = (int) $request->get_param('resource_id');
        $from = $request->get_param('from') ?? '';
        $to = $request->get_param('to') ?? '';

        return $this->slots->forResourceInRange($resourceId, $from, $to);
    }

    public function createSlot(object $request): object
    {
        $params = $request->get_json_params();

        $slotId = $this->slots->insert([
            'resource_id'  => absint($params['resource_id'] ?? 0),
            'event_date'   => sanitize_text_field($params['event_date'] ?? ''),
            'start_time'   => sanitize_text_field($params['start_time'] ?? ''),
            'end_time'     => sanitize_text_field($params['end_time'] ?? ''),
            'max_capacity' => absint($params['max_capacity'] ?? 60),
            'label'        => sanitize_text_field($params['label'] ?? ''),
        ]);

        return $this->slots->find($slotId);
    }

    public function bulkGenerate(object $request): array
    {
        $params = $request->get_json_params();

        $resourceId  = absint($params['resource_id'] ?? 0);
        $dateFrom    = sanitize_text_field($params['date_from'] ?? '');
        $dateTo      = sanitize_text_field($params['date_to'] ?? '');
        $daysOfWeek  = array_map('intval', $params['days_of_week'] ?? []);
        $times       = $params['times'] ?? [];
        $maxCapacity = absint($params['max_capacity'] ?? 60);

        $created = 0;
        $current = new \DateTimeImmutable($dateFrom);
        $end     = new \DateTimeImmutable($dateTo);

        while ($current <= $end) {
            $dayOfWeek = (int) $current->format('N'); // 1=Mon, 7=Sun
            if (in_array($dayOfWeek, $daysOfWeek, true)) {
                foreach ($times as $time) {
                    $this->slots->insert([
                        'resource_id'  => $resourceId,
                        'event_date'   => $current->format('Y-m-d'),
                        'start_time'   => sanitize_text_field($time['start'] ?? ''),
                        'end_time'     => sanitize_text_field($time['end'] ?? ''),
                        'max_capacity' => $maxCapacity,
                    ]);
                    $created++;
                }
            }
            $current = $current->modify('+1 day');
        }

        return ['created' => $created];
    }

    public function updateSlot(object $request): object
    {
        $slotId = absint($request->get_param('slot_id'));
        $params = $request->get_json_params();

        $allowed = ['max_capacity', 'status', 'start_time', 'end_time', 'label'];
        $data = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $params)) {
                $data[$key] = $key === 'max_capacity'
                    ? absint($params[$key])
                    : sanitize_text_field($params[$key]);
            }
        }

        $this->slots->find($slotId); // existence check
        $this->slots->update($slotId, $data);

        return $this->slots->find($slotId);
    }

    public function deleteSlot(object $request): array|\WP_Error
    {
        $slotId = absint($request->get_param('slot_id'));
        $slot = $this->slots->find($slotId);

        if (!$slot) {
            return new \WP_Error('not_found', 'Slot not found.', ['status' => 404]);
        }

        if ((int) $slot->booked_count > 0) {
            return new \WP_Error(
                'has_bookings',
                'Cannot delete a slot with existing bookings.',
                ['status' => 409]
            );
        }

        $this->slots->delete($slotId);

        return ['deleted' => true];
    }

    public function bulkDelete(object $request): array
    {
        $params = $request->get_json_params();
        $slotIds = array_map('absint', $params['slot_ids'] ?? []);

        $deleted = 0;
        $skipped = 0;
        foreach ($slotIds as $slotId) {
            $slot = $this->slots->find($slotId);
            if (!$slot || (int) $slot->booked_count > 0) {
                $skipped++;
                continue;
            }
            $this->slots->delete($slotId);
            $deleted++;
        }

        return ['deleted' => $deleted, 'skipped' => $skipped];
    }

    public function saveConfig(object $request): object
    {
        $params = $request->get_json_params();

        $resourceId = absint($params['resource_id'] ?? 0);

        $config = [
            'selector_type'          => sanitize_text_field($params['selector_type'] ?? 'calendar'),
            'show_availability'      => empty($params['show_availability']) ? 0 : 1,
            'availability_threshold' => absint($params['availability_threshold'] ?? 5),
        ];

        $this->resources->updateConfig($resourceId, $config);

        return $this->resources->find($resourceId);
    }
}
```

- [ ] **Step 4: Register in venueflow.php**

Add this `use` statement at the top of `venueflow.php`:

```php
use VenueFlow\Core\Rest\AdminSlotController;
```

Add this to `venueflow_boot()`:

```php
    $container->set(AdminSlotController::class, fn (Container $c) => new AdminSlotController(
        $c->get(SlotRepository::class),
        $c->get(ResourceRepository::class),
    ));
```

Add this inside the `rest_api_init` callback in `venueflow_init()`:

```php
        $container->get(AdminSlotController::class)->register();
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit --testdox tests/Unit/Rest/AdminSlotControllerTest.php`
Expected: All 7 tests PASS.

- [ ] **Step 6: Run full test suite**

Run: `vendor/bin/phpunit --testdox`
Expected: All tests PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Rest/AdminSlotController.php tests/Unit/Rest/AdminSlotControllerTest.php venueflow.php
git commit -m "feat: add AdminSlotController with CRUD, bulk generate, and config endpoints"
```

---

### Task 7: CartHandler — add-to-cart validation and cart item data

Bridge the frontend slot selection into WooCommerce's cart and order flow.

**Files:**
- Create: `src/Bridge/CartHandler.php`
- Create: `tests/Unit/Bridge/CartHandlerTest.php`
- Modify: `venueflow.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Bridge/CartHandlerTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Bridge;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Mockery;
use VenueFlow\Core\Bridge\CartHandler;
use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class CartHandlerTest extends TestCase
{
    private SlotRepositoryInterface $slots;
    private ResourceRepositoryInterface $resources;
    private CartHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->slots = Mockery::mock(SlotRepositoryInterface::class);
        $this->resources = Mockery::mock(ResourceRepositoryInterface::class);
        $this->handler = new CartHandler($this->slots, $this->resources);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_cart_filters(): void
    {
        Monkey\Filters\expectAdded('woocommerce_add_to_cart_validation')
            ->once()
            ->with([$this->handler, 'validateAddToCart']);

        Monkey\Filters\expectAdded('woocommerce_add_cart_item_data')
            ->once()
            ->with([$this->handler, 'addCartItemData']);

        Monkey\Filters\expectAdded('woocommerce_get_item_data')
            ->once()
            ->with([$this->handler, 'displayCartItemData']);

        Monkey\Actions\expectAdded('woocommerce_checkout_create_order_line_item')
            ->once()
            ->with([$this->handler, 'addOrderItemMeta']);

        $this->handler->register();

        $this->addToAssertionCount(1);
    }

    public function test_validate_rejects_missing_slot_for_vf_product(): void
    {
        $_POST = []; // no slot_id

        $product = new class {
            public function get_meta(string $key): string { return '7'; }
        };

        Monkey\Functions\expect('wc_get_product')
            ->once()
            ->with(42)
            ->andReturn($product);

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn((object) ['resource_id' => 7, 'status' => 'active']);

        Monkey\Functions\expect('wc_add_notice')
            ->once();

        $result = $this->handler->validateAddToCart(true, 42, 1);

        $this->assertFalse($result);
    }

    public function test_validate_passes_for_non_vf_product(): void
    {
        $product = new class {
            public function get_meta(string $key): string { return ''; }
        };

        Monkey\Functions\expect('wc_get_product')
            ->once()
            ->with(42)
            ->andReturn($product);

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn(null);

        $result = $this->handler->validateAddToCart(true, 42, 1);

        $this->assertTrue($result);
    }

    public function test_validate_passes_with_valid_slot(): void
    {
        $_POST['_venueflow_slot_id'] = '5';

        $product = new class {
            public function get_meta(string $key): string { return '7'; }
        };

        Monkey\Functions\expect('wc_get_product')
            ->once()
            ->with(42)
            ->andReturn($product);

        Monkey\Functions\expect('absint')
            ->once()
            ->with('5')
            ->andReturn(5);

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn((object) ['resource_id' => 7, 'status' => 'active']);

        $this->slots->shouldReceive('remaining')
            ->once()
            ->with(5)
            ->andReturn(10);

        $result = $this->handler->validateAddToCart(true, 42, 2);

        $this->assertTrue($result);
    }

    public function test_add_cart_item_data_stores_slot_id(): void
    {
        $_POST['_venueflow_slot_id'] = '5';

        Monkey\Functions\expect('absint')
            ->once()
            ->with('5')
            ->andReturn(5);

        $data = $this->handler->addCartItemData([], 42);

        $this->assertSame(5, $data['venueflow_slot_id']);
    }

    public function test_display_cart_item_data_shows_slot_info(): void
    {
        $cartItem = ['venueflow_slot_id' => 5];

        $this->slots->shouldReceive('find')
            ->once()
            ->with(5)
            ->andReturn((object) [
                'slot_id' => 5,
                'event_date' => '2026-05-15',
                'start_time' => '10:00:00',
            ]);

        Monkey\Functions\expect('esc_html')
            ->andReturnFirstArg();

        Monkey\Functions\expect('__')
            ->andReturnFirstArg();

        $result = $this->handler->displayCartItemData([], $cartItem);

        $this->assertCount(1, $result);
        $this->assertSame('Fecha / Hora', $result[0]['name']);
        $this->assertStringContainsString('2026-05-15', $result[0]['value']);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit --testdox tests/Unit/Bridge/CartHandlerTest.php`
Expected: FAIL — class doesn't exist yet.

- [ ] **Step 3: Implement CartHandler**

Create `src/Bridge/CartHandler.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class CartHandler
{
    public function __construct(
        private readonly SlotRepositoryInterface $slots,
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validateAddToCart'], 10, 3);
        add_filter('woocommerce_add_cart_item_data', [$this, 'addCartItemData'], 10, 2);
        add_filter('woocommerce_get_item_data', [$this, 'displayCartItemData'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'addOrderItemMeta'], 10, 4);
    }

    public function validateAddToCart(bool $passed, int $productId, int $quantity): bool
    {
        if (!$passed) {
            return false;
        }

        $resource = $this->resources->findByProductId($productId);
        if (!$resource || $resource->status !== 'active') {
            return $passed;
        }

        $slotId = isset($_POST['_venueflow_slot_id'])
            ? absint($_POST['_venueflow_slot_id'])
            : 0;

        if ($slotId === 0) {
            wc_add_notice(
                __('Please select a date and time before adding to cart.', 'venueflow'),
                'error'
            );
            return false;
        }

        $remaining = $this->slots->remaining($slotId);
        if ($remaining < $quantity) {
            wc_add_notice(
                sprintf(
                    __('Only %d spots remaining for the selected time slot.', 'venueflow'),
                    $remaining
                ),
                'error'
            );
            return false;
        }

        return true;
    }

    public function addCartItemData(array $cartItemData, int $productId): array
    {
        if (isset($_POST['_venueflow_slot_id'])) {
            $cartItemData['venueflow_slot_id'] = absint($_POST['_venueflow_slot_id']);
        }

        return $cartItemData;
    }

    public function displayCartItemData(array $itemData, array $cartItem): array
    {
        if (empty($cartItem['venueflow_slot_id'])) {
            return $itemData;
        }

        $slot = $this->slots->find((int) $cartItem['venueflow_slot_id']);
        if (!$slot) {
            return $itemData;
        }

        $itemData[] = [
            'name'  => __('Fecha / Hora', 'venueflow'),
            'value' => esc_html($slot->event_date . ' ' . $slot->start_time),
        ];

        return $itemData;
    }

    public function addOrderItemMeta(object $item, string $cartItemKey, array $values, object $order): void
    {
        if (!empty($values['venueflow_slot_id'])) {
            $item->add_meta_data('_venueflow_slot_id', (int) $values['venueflow_slot_id'], true);
        }
    }
}
```

- [ ] **Step 4: Register in venueflow.php**

Add `use` statement:

```php
use VenueFlow\Core\Bridge\CartHandler;
```

Add to `venueflow_boot()`:

```php
    $container->set(CartHandler::class, fn (Container $c) => new CartHandler(
        $c->get(SlotRepository::class),
        $c->get(ResourceRepository::class),
    ));
```

Add to `venueflow_init()` (after the WC Bridge hooks section):

```php
    $container->get(CartHandler::class)->register();
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit --testdox tests/Unit/Bridge/CartHandlerTest.php`
Expected: All 6 tests PASS.

- [ ] **Step 6: Run full test suite**

Run: `vendor/bin/phpunit --testdox`
Expected: All tests PASS.

- [ ] **Step 7: Commit**

```bash
git add src/Bridge/CartHandler.php tests/Unit/Bridge/CartHandlerTest.php venueflow.php
git commit -m "feat: add CartHandler for slot validation, cart data, and order item meta"
```

---

### Task 8: React Admin — SlotManager root component

Mount the React app and read configuration from the DOM.

**Files:**
- Create: `src/js/admin/slot-manager/index.js`
- Create: `src/js/admin/slot-manager/components/SlotManager.js`
- Create: `src/css/admin/slot-manager.scss`

- [ ] **Step 1: Create the SCSS file**

Create `src/css/admin/slot-manager.scss`:

```scss
.venueflow-slot-manager {
  padding: 12px;

  .venueflow-section {
    margin-bottom: 20px;
    padding: 12px 0;
    border-bottom: 1px solid #ddd;

    &:last-child {
      border-bottom: none;
    }
  }

  .venueflow-section-title {
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 12px;
  }

  .venueflow-config-row {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 8px;
  }
}
```

- [ ] **Step 2: Create SlotManager component**

Create `src/js/admin/slot-manager/components/SlotManager.js`:

```js
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Activation from './Activation';
import RecurrenceForm from './RecurrenceForm';
import SlotTable from './SlotTable';

export default function SlotManager({ productId, initialConfig }) {
    const [config, setConfig] = useState(initialConfig);
    const [refreshKey, setRefreshKey] = useState(0);

    const resourceId = config.resourceId || 0;

    const handleConfigChange = (newConfig) => {
        setConfig((prev) => ({ ...prev, ...newConfig }));
    };

    const handleSlotsGenerated = () => {
        setRefreshKey((k) => k + 1);
    };

    if (!resourceId) {
        return (
            <div className="venueflow-slot-manager">
                <p>{__('Save the product with VenueFlow activated to manage slots.', 'venueflow')}</p>
            </div>
        );
    }

    return (
        <div className="venueflow-slot-manager">
            <div className="venueflow-section">
                <Activation
                    resourceId={resourceId}
                    config={config}
                    onChange={handleConfigChange}
                />
            </div>
            <div className="venueflow-section">
                <div className="venueflow-section-title">
                    {__('Generate Slots', 'venueflow')}
                </div>
                <RecurrenceForm
                    resourceId={resourceId}
                    onGenerated={handleSlotsGenerated}
                />
            </div>
            <div className="venueflow-section">
                <div className="venueflow-section-title">
                    {__('Existing Slots', 'venueflow')}
                </div>
                <SlotTable
                    resourceId={resourceId}
                    refreshKey={refreshKey}
                />
            </div>
        </div>
    );
}
```

- [ ] **Step 3: Update the entry point**

Replace `src/js/admin/slot-manager/index.js`:

```js
import { createRoot } from '@wordpress/element';
import SlotManager from './components/SlotManager';
import '../../css/admin/slot-manager.scss';

document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('venueflow-slot-manager');
    if (!container) {
        return;
    }

    const productId = parseInt(container.dataset.productId, 10) || 0;
    const initialConfig = JSON.parse(container.dataset.config || '{}');

    const root = createRoot(container);
    root.render(
        <SlotManager productId={productId} initialConfig={initialConfig} />
    );
});
```

- [ ] **Step 4: Create placeholder components so build succeeds**

Create `src/js/admin/slot-manager/components/Activation.js`:

```js
import { RadioControl, CheckboxControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Activation({ resourceId, config, onChange }) {
    return (
        <div>
            <div className="venueflow-section-title">
                {__('Selector Settings', 'venueflow')}
            </div>
            <RadioControl
                label={__('Frontend selector type', 'venueflow')}
                selected={config.selectorType || 'calendar'}
                options={[
                    { label: __('Calendar + time slots', 'venueflow'), value: 'calendar' },
                    { label: __('Cascading dropdowns', 'venueflow'), value: 'dropdown' },
                ]}
                onChange={(value) => onChange({ selectorType: value })}
            />
            <CheckboxControl
                label={__('Show availability to customers', 'venueflow')}
                checked={config.showAvailability ?? true}
                onChange={(value) => onChange({ showAvailability: value })}
            />
            {config.showAvailability && (
                <TextControl
                    label={__('Low availability threshold', 'venueflow')}
                    help={__('Show "Last spots" when remaining is at or below this number', 'venueflow')}
                    type="number"
                    min={1}
                    value={config.availabilityThreshold ?? 5}
                    onChange={(value) => onChange({ availabilityThreshold: parseInt(value, 10) || 5 })}
                />
            )}
        </div>
    );
}
```

Create `src/js/admin/slot-manager/components/RecurrenceForm.js`:

```js
import { __ } from '@wordpress/i18n';

export default function RecurrenceForm({ resourceId, onGenerated }) {
    return <p>{__('Recurrence form placeholder — implemented in Task 9.', 'venueflow')}</p>;
}
```

Create `src/js/admin/slot-manager/components/SlotTable.js`:

```js
import { __ } from '@wordpress/i18n';

export default function SlotTable({ resourceId, refreshKey }) {
    return <p>{__('Slot table placeholder — implemented in Task 10.', 'venueflow')}</p>;
}
```

- [ ] **Step 5: Build and verify**

```bash
npm run build
```

Expected: Build succeeds, `build/admin-slot-manager.js` and `build/admin-slot-manager.css` generated.

- [ ] **Step 6: Commit**

```bash
git add src/js/ src/css/
git commit -m "feat: add SlotManager React root with Activation component and build scaffolding"
```

---

### Task 9: React Admin — RecurrenceForm component

Bulk slot generator with date range, days of week, time slots, and capacity.

**Files:**
- Rewrite: `src/js/admin/slot-manager/components/RecurrenceForm.js`

- [ ] **Step 1: Implement RecurrenceForm**

Replace `src/js/admin/slot-manager/components/RecurrenceForm.js`:

```js
import { useState } from '@wordpress/element';
import {
    Button,
    TextControl,
    CheckboxControl,
    Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

const DAYS = [
    { label: __('Mon', 'venueflow'), value: 1 },
    { label: __('Tue', 'venueflow'), value: 2 },
    { label: __('Wed', 'venueflow'), value: 3 },
    { label: __('Thu', 'venueflow'), value: 4 },
    { label: __('Fri', 'venueflow'), value: 5 },
    { label: __('Sat', 'venueflow'), value: 6 },
    { label: __('Sun', 'venueflow'), value: 7 },
];

export default function RecurrenceForm({ resourceId, onGenerated }) {
    const [rules, setRules] = useState([createEmptyRule()]);
    const [loading, setLoading] = useState(false);
    const [notice, setNotice] = useState(null);

    function createEmptyRule() {
        return {
            dateFrom: '',
            dateTo: '',
            daysOfWeek: [],
            times: [{ start: '', end: '' }],
            maxCapacity: 60,
        };
    }

    function updateRule(index, field, value) {
        setRules((prev) => {
            const updated = [...prev];
            updated[index] = { ...updated[index], [field]: value };
            return updated;
        });
    }

    function toggleDay(ruleIndex, day) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            const days = [...rule.daysOfWeek];
            const idx = days.indexOf(day);
            if (idx === -1) {
                days.push(day);
            } else {
                days.splice(idx, 1);
            }
            rule.daysOfWeek = days.sort();
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function updateTime(ruleIndex, timeIndex, field, value) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            const times = [...rule.times];
            times[timeIndex] = { ...times[timeIndex], [field]: value };
            rule.times = times;
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function addTime(ruleIndex) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            rule.times = [...rule.times, { start: '', end: '' }];
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function removeTime(ruleIndex, timeIndex) {
        setRules((prev) => {
            const updated = [...prev];
            const rule = { ...updated[ruleIndex] };
            rule.times = rule.times.filter((_, i) => i !== timeIndex);
            updated[ruleIndex] = rule;
            return updated;
        });
    }

    function addRule() {
        setRules((prev) => [...prev, createEmptyRule()]);
    }

    function removeRule(index) {
        setRules((prev) => prev.filter((_, i) => i !== index));
    }

    async function handleGenerate() {
        setLoading(true);
        setNotice(null);
        let totalCreated = 0;

        try {
            for (const rule of rules) {
                const response = await apiFetch({
                    path: '/venueflow/v1/admin/slots/bulk',
                    method: 'POST',
                    data: {
                        resource_id: resourceId,
                        date_from: rule.dateFrom,
                        date_to: rule.dateTo,
                        days_of_week: rule.daysOfWeek,
                        times: rule.times,
                        max_capacity: rule.maxCapacity,
                    },
                });
                totalCreated += response.created;
            }

            setNotice({
                status: 'success',
                message: `${totalCreated} slots created.`,
            });
            onGenerated();
        } catch (err) {
            setNotice({
                status: 'error',
                message: err.message || __('Failed to generate slots.', 'venueflow'),
            });
        } finally {
            setLoading(false);
        }
    }

    return (
        <div>
            {notice && (
                <Notice
                    status={notice.status}
                    isDismissible
                    onDismiss={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            {rules.map((rule, ri) => (
                <div
                    key={ri}
                    style={{
                        border: '1px solid #ddd',
                        padding: '12px',
                        marginBottom: '12px',
                        borderRadius: '4px',
                    }}
                >
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                        <strong>{__('Rule', 'venueflow')} {ri + 1}</strong>
                        {rules.length > 1 && (
                            <Button
                                isDestructive
                                variant="tertiary"
                                size="small"
                                onClick={() => removeRule(ri)}
                            >
                                {__('Remove', 'venueflow')}
                            </Button>
                        )}
                    </div>

                    <div className="venueflow-config-row">
                        <TextControl
                            label={__('From', 'venueflow')}
                            type="date"
                            value={rule.dateFrom}
                            onChange={(v) => updateRule(ri, 'dateFrom', v)}
                        />
                        <TextControl
                            label={__('To', 'venueflow')}
                            type="date"
                            value={rule.dateTo}
                            onChange={(v) => updateRule(ri, 'dateTo', v)}
                        />
                    </div>

                    <div style={{ marginBottom: '8px' }}>
                        <label style={{ display: 'block', marginBottom: '4px', fontWeight: 600 }}>
                            {__('Days of week', 'venueflow')}
                        </label>
                        <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                            {DAYS.map((day) => (
                                <CheckboxControl
                                    key={day.value}
                                    label={day.label}
                                    checked={rule.daysOfWeek.includes(day.value)}
                                    onChange={() => toggleDay(ri, day.value)}
                                />
                            ))}
                        </div>
                    </div>

                    <div style={{ marginBottom: '8px' }}>
                        <label style={{ display: 'block', marginBottom: '4px', fontWeight: 600 }}>
                            {__('Time slots', 'venueflow')}
                        </label>
                        {rule.times.map((time, ti) => (
                            <div key={ti} className="venueflow-config-row">
                                <TextControl
                                    label={__('Start', 'venueflow')}
                                    type="time"
                                    value={time.start}
                                    onChange={(v) => updateTime(ri, ti, 'start', v)}
                                />
                                <TextControl
                                    label={__('End', 'venueflow')}
                                    type="time"
                                    value={time.end}
                                    onChange={(v) => updateTime(ri, ti, 'end', v)}
                                />
                                {rule.times.length > 1 && (
                                    <Button
                                        isDestructive
                                        variant="tertiary"
                                        size="small"
                                        onClick={() => removeTime(ri, ti)}
                                    >
                                        ✕
                                    </Button>
                                )}
                            </div>
                        ))}
                        <Button variant="secondary" size="small" onClick={() => addTime(ri)}>
                            {__('+ Add time', 'venueflow')}
                        </Button>
                    </div>

                    <TextControl
                        label={__('Capacity per slot', 'venueflow')}
                        type="number"
                        min={1}
                        value={rule.maxCapacity}
                        onChange={(v) => updateRule(ri, 'maxCapacity', parseInt(v, 10) || 60)}
                    />
                </div>
            ))}

            <div style={{ display: 'flex', gap: '8px' }}>
                <Button variant="secondary" onClick={addRule}>
                    {__('+ Add rule', 'venueflow')}
                </Button>
                <Button variant="primary" isBusy={loading} onClick={handleGenerate}>
                    {__('Generate slots', 'venueflow')}
                </Button>
            </div>
        </div>
    );
}
```

- [ ] **Step 2: Build and verify**

```bash
npm run build
```

Expected: Build succeeds.

- [ ] **Step 3: Commit**

```bash
git add src/js/admin/slot-manager/components/RecurrenceForm.js
git commit -m "feat: add RecurrenceForm component with multi-rule bulk slot generation"
```

---

### Task 10: React Admin — SlotTable component

Paginated, filterable table of existing slots with inline edit and delete.

**Files:**
- Rewrite: `src/js/admin/slot-manager/components/SlotTable.js`

- [ ] **Step 1: Implement SlotTable**

Replace `src/js/admin/slot-manager/components/SlotTable.js`:

```js
import { useState, useEffect } from '@wordpress/element';
import {
    Button,
    TextControl,
    SelectControl,
    Spinner,
    Notice,
    CheckboxControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function SlotTable({ resourceId, refreshKey }) {
    const [slots, setSlots] = useState([]);
    const [loading, setLoading] = useState(false);
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [selected, setSelected] = useState([]);
    const [editingId, setEditingId] = useState(null);
    const [editData, setEditData] = useState({});
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        fetchSlots();
    }, [resourceId, refreshKey]);

    async function fetchSlots() {
        setLoading(true);
        try {
            const from = dateFrom || '1970-01-01';
            const to = dateTo || '2099-12-31';
            const result = await apiFetch({
                path: `/venueflow/v1/admin/slots?resource_id=${resourceId}&from=${from}&to=${to}`,
            });
            setSlots(result);
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        } finally {
            setLoading(false);
        }
    }

    function startEdit(slot) {
        setEditingId(slot.slot_id);
        setEditData({
            max_capacity: slot.max_capacity,
            status: slot.status,
        });
    }

    async function saveEdit(slotId) {
        try {
            await apiFetch({
                path: `/venueflow/v1/admin/slots/${slotId}`,
                method: 'PUT',
                data: editData,
            });
            setEditingId(null);
            fetchSlots();
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    async function deleteSlot(slotId) {
        try {
            const result = await apiFetch({
                path: `/venueflow/v1/admin/slots/${slotId}`,
                method: 'DELETE',
            });
            if (result.deleted) {
                fetchSlots();
            }
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    async function bulkDelete() {
        if (selected.length === 0) return;
        try {
            const result = await apiFetch({
                path: '/venueflow/v1/admin/slots/bulk-delete',
                method: 'POST',
                data: { slot_ids: selected },
            });
            setNotice({
                status: 'success',
                message: `${result.deleted} deleted, ${result.skipped} skipped (have bookings).`,
            });
            setSelected([]);
            fetchSlots();
        } catch (err) {
            setNotice({ status: 'error', message: err.message });
        }
    }

    function toggleSelect(id) {
        setSelected((prev) =>
            prev.includes(id) ? prev.filter((s) => s !== id) : [...prev, id]
        );
    }

    function toggleAll() {
        if (selected.length === slots.length) {
            setSelected([]);
        } else {
            setSelected(slots.map((s) => s.slot_id));
        }
    }

    return (
        <div>
            {notice && (
                <Notice
                    status={notice.status}
                    isDismissible
                    onDismiss={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            <div className="venueflow-config-row" style={{ marginBottom: '12px' }}>
                <TextControl
                    label={__('From', 'venueflow')}
                    type="date"
                    value={dateFrom}
                    onChange={setDateFrom}
                />
                <TextControl
                    label={__('To', 'venueflow')}
                    type="date"
                    value={dateTo}
                    onChange={setDateTo}
                />
                <Button variant="secondary" onClick={fetchSlots}>
                    {__('Filter', 'venueflow')}
                </Button>
                {selected.length > 0 && (
                    <Button isDestructive variant="secondary" onClick={bulkDelete}>
                        {__('Delete selected', 'venueflow')} ({selected.length})
                    </Button>
                )}
            </div>

            {loading ? (
                <Spinner />
            ) : slots.length === 0 ? (
                <p>{__('No slots found.', 'venueflow')}</p>
            ) : (
                <table className="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <td style={{ width: '30px' }}>
                                <CheckboxControl
                                    checked={selected.length === slots.length && slots.length > 0}
                                    onChange={toggleAll}
                                />
                            </td>
                            <th>{__('Date', 'venueflow')}</th>
                            <th>{__('Start', 'venueflow')}</th>
                            <th>{__('End', 'venueflow')}</th>
                            <th>{__('Capacity', 'venueflow')}</th>
                            <th>{__('Booked', 'venueflow')}</th>
                            <th>{__('Status', 'venueflow')}</th>
                            <th>{__('Actions', 'venueflow')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {slots.map((slot) => (
                            <tr key={slot.slot_id}>
                                <td>
                                    <CheckboxControl
                                        checked={selected.includes(slot.slot_id)}
                                        onChange={() => toggleSelect(slot.slot_id)}
                                    />
                                </td>
                                <td>{slot.event_date}</td>
                                <td>{slot.start_time}</td>
                                <td>{slot.end_time || '\u2014'}</td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <TextControl
                                            type="number"
                                            min={1}
                                            value={editData.max_capacity}
                                            onChange={(v) =>
                                                setEditData((d) => ({
                                                    ...d,
                                                    max_capacity: parseInt(v, 10),
                                                }))
                                            }
                                        />
                                    ) : (
                                        slot.max_capacity
                                    )}
                                </td>
                                <td>{slot.booked_count}</td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <SelectControl
                                            value={editData.status}
                                            options={[
                                                { label: __('Open', 'venueflow'), value: 'open' },
                                                { label: __('Closed', 'venueflow'), value: 'closed' },
                                            ]}
                                            onChange={(v) =>
                                                setEditData((d) => ({ ...d, status: v }))
                                            }
                                        />
                                    ) : (
                                        slot.status
                                    )}
                                </td>
                                <td>
                                    {editingId === slot.slot_id ? (
                                        <>
                                            <Button
                                                variant="primary"
                                                size="small"
                                                onClick={() => saveEdit(slot.slot_id)}
                                            >
                                                {__('Save', 'venueflow')}
                                            </Button>{' '}
                                            <Button
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => setEditingId(null)}
                                            >
                                                {__('Cancel', 'venueflow')}
                                            </Button>
                                        </>
                                    ) : (
                                        <>
                                            <Button
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => startEdit(slot)}
                                            >
                                                {__('Edit', 'venueflow')}
                                            </Button>{' '}
                                            <Button
                                                isDestructive
                                                variant="tertiary"
                                                size="small"
                                                onClick={() => deleteSlot(slot.slot_id)}
                                            >
                                                {__('Delete', 'venueflow')}
                                            </Button>
                                        </>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}
```

- [ ] **Step 2: Build and verify**

```bash
npm run build
```

Expected: Build succeeds.

- [ ] **Step 3: Commit**

```bash
git add src/js/admin/slot-manager/components/SlotTable.js
git commit -m "feat: add SlotTable component with inline edit, delete, and bulk actions"
```

---

### Task 11: React Admin — Activation config save

Wire the Activation component to save config via REST when settings change.

**Files:**
- Modify: `src/js/admin/slot-manager/components/Activation.js`

- [ ] **Step 1: Update Activation with save behavior**

Replace `src/js/admin/slot-manager/components/Activation.js`:

```js
import { useState, useCallback } from '@wordpress/element';
import {
    RadioControl,
    CheckboxControl,
    TextControl,
    Button,
    Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

export default function Activation({ resourceId, config, onChange }) {
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState(null);

    const handleSave = useCallback(async () => {
        setSaving(true);
        setNotice(null);
        try {
            await apiFetch({
                path: '/venueflow/v1/admin/resource/config',
                method: 'POST',
                data: {
                    resource_id: resourceId,
                    selector_type: config.selectorType || 'calendar',
                    show_availability: config.showAvailability ?? true,
                    availability_threshold: config.availabilityThreshold ?? 5,
                },
            });
            setNotice({ status: 'success', message: __('Settings saved.', 'venueflow') });
        } catch (err) {
            setNotice({
                status: 'error',
                message: err.message || __('Failed to save settings.', 'venueflow'),
            });
        } finally {
            setSaving(false);
        }
    }, [resourceId, config]);

    return (
        <div>
            <div className="venueflow-section-title">
                {__('Selector Settings', 'venueflow')}
            </div>

            {notice && (
                <Notice
                    status={notice.status}
                    isDismissible
                    onDismiss={() => setNotice(null)}
                >
                    {notice.message}
                </Notice>
            )}

            <RadioControl
                label={__('Frontend selector type', 'venueflow')}
                selected={config.selectorType || 'calendar'}
                options={[
                    { label: __('Calendar + time slots', 'venueflow'), value: 'calendar' },
                    { label: __('Cascading dropdowns', 'venueflow'), value: 'dropdown' },
                ]}
                onChange={(value) => onChange({ selectorType: value })}
            />

            <CheckboxControl
                label={__('Show availability to customers', 'venueflow')}
                checked={config.showAvailability ?? true}
                onChange={(value) => onChange({ showAvailability: value })}
            />

            {config.showAvailability && (
                <TextControl
                    label={__('Low availability threshold', 'venueflow')}
                    help={__('Show "Last spots" when remaining is at or below this number', 'venueflow')}
                    type="number"
                    min={1}
                    value={config.availabilityThreshold ?? 5}
                    onChange={(value) =>
                        onChange({ availabilityThreshold: parseInt(value, 10) || 5 })
                    }
                />
            )}

            <Button variant="primary" isBusy={saving} onClick={handleSave}>
                {__('Save settings', 'venueflow')}
            </Button>
        </div>
    );
}
```

- [ ] **Step 2: Build and verify**

```bash
npm run build
```

Expected: Build succeeds.

- [ ] **Step 3: Commit**

```bash
git add src/js/admin/slot-manager/components/Activation.js
git commit -m "feat: wire Activation component to save config via REST API"
```

---

### Task 12: SlotSelectorRenderer — PHP SSR + enqueue

Server-side renders the slot selector on the product page and enqueues Interactivity API assets.

**Files:**
- Create: `src/Frontend/SlotSelectorRenderer.php`
- Create: `tests/Unit/Frontend/SlotSelectorRendererTest.php`
- Modify: `venueflow.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Frontend/SlotSelectorRendererTest.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Frontend;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Mockery;
use VenueFlow\Core\Frontend\SlotSelectorRenderer;
use VenueFlow\Core\Database\ResourceRepositoryInterface;
use VenueFlow\Core\Database\SlotRepositoryInterface;

final class SlotSelectorRendererTest extends TestCase
{
    private ResourceRepositoryInterface $resources;
    private SlotRepositoryInterface $slots;
    private SlotSelectorRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->resources = Mockery::mock(ResourceRepositoryInterface::class);
        $this->slots = Mockery::mock(SlotRepositoryInterface::class);
        $this->renderer = new SlotSelectorRenderer($this->resources, $this->slots);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_hooks_before_add_to_cart_and_enqueue(): void
    {
        Monkey\Actions\expectAdded('woocommerce_before_add_to_cart_button')
            ->once()
            ->with([$this->renderer, 'render']);

        Monkey\Actions\expectAdded('wp_enqueue_scripts')
            ->once()
            ->with([$this->renderer, 'enqueueAssets']);

        $this->renderer->register();

        $this->addToAssertionCount(1);
    }

    public function test_render_outputs_nothing_for_non_vf_product(): void
    {
        global $post;
        $post = (object) ['ID' => 42];

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn(null);

        ob_start();
        $this->renderer->render();
        $output = ob_get_clean();

        $this->assertEmpty($output);
    }

    public function test_render_outputs_interactive_markup_for_active_product(): void
    {
        global $post;
        $post = (object) ['ID' => 42];

        $resource = (object) [
            'resource_id' => 7,
            'product_id' => 42,
            'selector_type' => 'calendar',
            'show_availability' => 1,
            'availability_threshold' => 5,
            'status' => 'active',
        ];

        $this->resources->shouldReceive('findByProductId')
            ->once()
            ->with(42)
            ->andReturn($resource);

        $this->slots->shouldReceive('forResourceInRange')
            ->once()
            ->andReturn([
                (object) [
                    'slot_id' => 1,
                    'event_date' => '2026-05-15',
                    'start_time' => '10:00:00',
                    'max_capacity' => 30,
                    'booked_count' => 5,
                    'status' => 'open',
                ],
            ]);

        Monkey\Functions\expect('wp_interactivity_state')
            ->once();

        Monkey\Functions\expect('esc_attr')
            ->andReturnFirstArg();

        Monkey\Functions\expect('esc_html')
            ->andReturnFirstArg();

        Monkey\Functions\expect('__')
            ->andReturnFirstArg();

        Monkey\Functions\expect('wp_date')
            ->andReturnUsing(function (string $format) {
                return date($format);
            });

        ob_start();
        $this->renderer->render();
        $output = ob_get_clean();

        $this->assertStringContainsString('data-wp-interactive="venueflow"', $output);
        $this->assertStringContainsString('_venueflow_slot_id', $output);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit --testdox tests/Unit/Frontend/SlotSelectorRendererTest.php`
Expected: FAIL — class doesn't exist yet.

- [ ] **Step 3: Implement SlotSelectorRenderer**

Create `src/Frontend/SlotSelectorRenderer.php`:

```php
<?php

declare(strict_types=1);

namespace VenueFlow\Core\Frontend;

use VenueFlow\Core\Database\ResourceRepositoryInterface;
use VenueFlow\Core\Database\SlotRepositoryInterface;

final class SlotSelectorRenderer
{
    public function __construct(
        private readonly ResourceRepositoryInterface $resources,
        private readonly SlotRepositoryInterface $slots,
    ) {}

    public function register(): void
    {
        add_action('woocommerce_before_add_to_cart_button', [$this, 'render']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function render(): void
    {
        global $post;
        $productId = $post->ID ?? 0;
        if (!$productId) {
            return;
        }

        $resource = $this->resources->findByProductId($productId);
        if (!$resource || $resource->status !== 'active') {
            return;
        }

        $now = wp_date('Y-m');
        $from = $now . '-01';
        $to = $now . '-' . wp_date('t');

        $slotsData = $this->slots->forResourceInRange(
            (int) $resource->resource_id,
            $from,
            $to
        );

        $slotsForState = array_map(function ($slot) {
            $remaining = (int) $slot->max_capacity - (int) $slot->booked_count;
            return [
                'slotId'    => (int) $slot->slot_id,
                'eventDate' => $slot->event_date,
                'startTime' => $slot->start_time,
                'remaining' => $remaining,
                'status'    => $slot->status,
            ];
        }, array_filter($slotsData, fn ($s) => $s->status === 'open'));

        $state = [
            'resourceId'            => (int) $resource->resource_id,
            'selectorType'          => $resource->selector_type ?? 'calendar',
            'showAvailability'      => (bool) ($resource->show_availability ?? true),
            'availabilityThreshold' => (int) ($resource->availability_threshold ?? 5),
            'currentMonth'          => $now,
            'slots'                 => array_values($slotsForState),
            'selectedDate'          => null,
            'selectedSlotId'        => null,
            'loading'               => false,
        ];

        wp_interactivity_state('venueflow', $state);

        $selectorType = $resource->selector_type ?? 'calendar';

        echo '<div data-wp-interactive="venueflow" class="venueflow-slot-selector">';
        echo '<input type="hidden" name="_venueflow_slot_id" data-wp-bind--value="state.selectedSlotId" value="" />';

        if ($selectorType === 'calendar') {
            $this->renderCalendar();
        } else {
            $this->renderDropdown();
        }

        echo '</div>';
    }

    private function renderCalendar(): void
    {
        echo '<div class="venueflow-calendar">';

        echo '<div class="venueflow-calendar-nav">';
        echo '<button type="button" data-wp-on--click="actions.navigateMonth" data-direction="prev">&laquo;</button>';
        echo '<span data-wp-text="state.currentMonth"></span>';
        echo '<button type="button" data-wp-on--click="actions.navigateMonth" data-direction="next">&raquo;</button>';
        echo '</div>';

        echo '<div class="venueflow-calendar-grid" data-wp-watch="callbacks.renderCalendarGrid"></div>';

        echo '<div class="venueflow-time-pills" data-wp-watch="callbacks.renderTimePills"></div>';

        echo '</div>';
    }

    private function renderDropdown(): void
    {
        echo '<div class="venueflow-dropdown">';

        echo '<div class="venueflow-dropdown-date">';
        echo '<label>' . esc_html(__('Select date', 'venueflow')) . '</label>';
        echo '<select data-wp-on--change="actions.selectDate" data-wp-watch="callbacks.renderDateOptions">';
        echo '<option value="">' . esc_html(__('— Choose a date —', 'venueflow')) . '</option>';
        echo '</select>';
        echo '</div>';

        echo '<div class="venueflow-dropdown-time">';
        echo '<label>' . esc_html(__('Select time', 'venueflow')) . '</label>';
        echo '<select data-wp-on--change="actions.selectSlot" data-wp-watch="callbacks.renderTimeOptions">';
        echo '<option value="">' . esc_html(__('— Choose a time —', 'venueflow')) . '</option>';
        echo '</select>';
        echo '</div>';

        echo '</div>';
    }

    public function enqueueAssets(): void
    {
        if (!is_product()) {
            return;
        }

        $assetFile = VENUEFLOW_PATH . 'build/frontend-slot-selector.asset.php';
        if (!file_exists($assetFile)) {
            return;
        }

        $asset = require $assetFile;

        wp_enqueue_script_module(
            'venueflow-slot-selector',
            VENUEFLOW_URL . 'build/frontend-slot-selector.js',
            $asset['dependencies'] ?? [],
            $asset['version'] ?? VENUEFLOW_VERSION
        );

        wp_enqueue_style(
            'venueflow-slot-selector',
            VENUEFLOW_URL . 'build/frontend-slot-selector.css',
            [],
            $asset['version'] ?? VENUEFLOW_VERSION
        );
    }
}
```

- [ ] **Step 4: Register in venueflow.php**

Add `use` statement:

```php
use VenueFlow\Core\Frontend\SlotSelectorRenderer;
```

Add to `venueflow_boot()`:

```php
    $container->set(SlotSelectorRenderer::class, fn (Container $c) => new SlotSelectorRenderer(
        $c->get(ResourceRepository::class),
        $c->get(SlotRepository::class),
    ));
```

Add to `venueflow_init()`:

```php
    $container->get(SlotSelectorRenderer::class)->register();
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit --testdox tests/Unit/Frontend/SlotSelectorRendererTest.php`
Expected: All 3 tests PASS.

- [ ] **Step 6: Commit**

```bash
git add src/Frontend/SlotSelectorRenderer.php tests/Unit/Frontend/SlotSelectorRendererTest.php venueflow.php
git commit -m "feat: add SlotSelectorRenderer with SSR calendar/dropdown and asset enqueue"
```

---

### Task 13: Frontend — Interactivity API store and actions

Implement the Interactivity API store that powers the slot selector on the product page.

**Files:**
- Rewrite: `src/js/frontend/slot-selector/view.js`
- Create: `src/css/frontend/slot-selector.scss`

- [ ] **Step 1: Create the SCSS file**

Create `src/css/frontend/slot-selector.scss`:

```scss
.venueflow-slot-selector {
  margin: 16px 0;
  padding: 16px;
  border: 1px solid #ddd;
  border-radius: 4px;
}

.venueflow-calendar-nav {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;

  button {
    background: none;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 4px 12px;
    cursor: pointer;
    font-size: 16px;

    &:hover {
      background: #f0f0f0;
    }
  }

  span {
    font-weight: 600;
  }
}

.venueflow-calendar-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 4px;
  margin-bottom: 16px;

  .venueflow-day-header {
    text-align: center;
    font-weight: 600;
    font-size: 12px;
    padding: 4px;
    color: #666;
  }

  .venueflow-day {
    text-align: center;
    padding: 8px 4px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;

    &:hover:not(.disabled) {
      background: #e8f0fe;
    }

    &.has-slots {
      font-weight: 600;
    }

    &.selected {
      background: #2271b1;
      color: #fff;
    }

    &.disabled {
      color: #ccc;
      cursor: default;
    }

    &.empty {
      cursor: default;
    }
  }
}

.venueflow-time-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;

  .venueflow-pill {
    padding: 8px 16px;
    border: 1px solid #ddd;
    border-radius: 20px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.15s ease;

    &:hover:not(.sold-out) {
      border-color: #2271b1;
      background: #e8f0fe;
    }

    &.selected {
      background: #2271b1;
      color: #fff;
      border-color: #2271b1;
    }

    &.sold-out {
      color: #999;
      background: #f5f5f5;
      cursor: default;
      text-decoration: line-through;
    }

    .venueflow-availability {
      font-size: 11px;
      margin-left: 4px;

      &.available {
        color: #00a32a;
      }

      &.low {
        color: #dba617;
      }

      &.sold-out {
        color: #999;
      }
    }
  }
}

.venueflow-dropdown {
  display: flex;
  flex-direction: column;
  gap: 12px;

  label {
    display: block;
    font-weight: 600;
    margin-bottom: 4px;
  }

  select {
    width: 100%;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
  }
}
```

- [ ] **Step 2: Implement the Interactivity API store**

Replace `src/js/frontend/slot-selector/view.js`:

```js
/**
 * VenueFlow Frontend Slot Selector — Interactivity API store.
 *
 * Security note: All data rendered via DOM manipulation comes from
 * the plugin's own REST API (dates, times, slot IDs, numeric counts).
 * No user-supplied HTML is rendered. Values are interpolated into
 * safe attribute/text contexts only.
 */
import { store, getElement } from '@wordpress/interactivity';

function escapeText(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.textContent;
}

store('venueflow', {
    actions: {
        selectDate(event) {
            const el = getElement();
            const date =
                el.ref.dataset?.date || event?.target?.value || null;

            const { state } = store('venueflow');
            if (!date) {
                state.selectedDate = null;
                state.selectedSlotId = null;
                return;
            }

            state.selectedDate = date;
            state.selectedSlotId = null;
        },

        selectSlot(event) {
            const el = getElement();
            const slotId = parseInt(
                el.ref.dataset?.slotId || event?.target?.value || '0',
                10
            );

            const { state } = store('venueflow');
            state.selectedSlotId = slotId || null;
        },

        async navigateMonth() {
            const el = getElement();
            const direction = el.ref.dataset?.direction;
            const { state } = store('venueflow');
            const [year, month] = state.currentMonth.split('-').map(Number);

            let newYear = year;
            let newMonth = month;

            if (direction === 'prev') {
                newMonth--;
                if (newMonth < 1) {
                    newMonth = 12;
                    newYear--;
                }
            } else {
                newMonth++;
                if (newMonth > 12) {
                    newMonth = 1;
                    newYear++;
                }
            }

            const mm = String(newMonth).padStart(2, '0');
            state.currentMonth = `${newYear}-${mm}`;
            state.selectedDate = null;
            state.selectedSlotId = null;
            state.loading = true;

            try {
                const lastDay = new Date(newYear, newMonth, 0).getDate();
                const from = `${newYear}-${mm}-01`;
                const to = `${newYear}-${mm}-${String(lastDay).padStart(2, '0')}`;

                const response = await fetch(
                    `/wp-json/venueflow/v1/availability/${state.resourceId}?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`
                );
                const slots = await response.json();

                state.slots = slots.map((s) => ({
                    slotId: s.slot_id,
                    eventDate: s.event_date,
                    startTime: s.start_time,
                    remaining: (s.max_capacity || 0) - (s.booked_count || 0),
                    status: s.status,
                }));
            } catch (err) {
                // Silently fail — calendar stays on current data
            } finally {
                state.loading = false;
            }
        },
    },

    callbacks: {
        renderCalendarGrid() {
            const el = getElement();
            const container = el.ref;
            if (!container) return;

            const { state } = store('venueflow');
            const [year, month] = state.currentMonth.split('-').map(Number);
            const firstDay = new Date(year, month - 1, 1);
            const lastDay = new Date(year, month, 0).getDate();
            let startDow = firstDay.getDay();
            if (startDow === 0) startDow = 7; // ISO: Mon=1

            const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            const slotDates = new Set(
                state.slots
                    .filter((s) => s.status === 'open')
                    .map((s) => s.eventDate)
            );

            // Clear and rebuild using DOM methods
            container.replaceChildren();

            dayNames.forEach((name) => {
                const header = document.createElement('div');
                header.className = 'venueflow-day-header';
                header.textContent = name;
                container.appendChild(header);
            });

            for (let i = 1; i < startDow; i++) {
                const empty = document.createElement('div');
                empty.className = 'venueflow-day empty';
                container.appendChild(empty);
            }

            for (let d = 1; d <= lastDay; d++) {
                const dd = String(d).padStart(2, '0');
                const mm = String(month).padStart(2, '0');
                const dateStr = `${year}-${mm}-${dd}`;
                const hasSlots = slotDates.has(dateStr);
                const isSelected = state.selectedDate === dateStr;

                const dayEl = document.createElement('div');
                dayEl.className = 'venueflow-day';
                if (hasSlots) dayEl.classList.add('has-slots');
                if (isSelected) dayEl.classList.add('selected');
                if (!hasSlots) dayEl.classList.add('disabled');
                dayEl.dataset.date = dateStr;
                dayEl.textContent = String(d);

                if (hasSlots) {
                    dayEl.addEventListener('click', () => {
                        const { state: s } = store('venueflow');
                        s.selectedDate = dateStr;
                        s.selectedSlotId = null;
                    });
                }

                container.appendChild(dayEl);
            }
        },

        renderTimePills() {
            const el = getElement();
            const container = el.ref;
            if (!container) return;

            const { state } = store('venueflow');
            container.replaceChildren();

            if (!state.selectedDate) return;

            const daySlots = state.slots.filter(
                (s) => s.eventDate === state.selectedDate && s.status === 'open'
            );

            if (daySlots.length === 0) {
                const p = document.createElement('p');
                p.style.color = '#999';
                p.textContent = 'No available times for this date.';
                container.appendChild(p);
                return;
            }

            daySlots.forEach((slot) => {
                const isSoldOut = slot.remaining <= 0;

                if (isSoldOut && !state.showAvailability) return;

                const isSelected = state.selectedSlotId === slot.slotId;
                const pill = document.createElement('div');
                pill.className = 'venueflow-pill';
                if (isSelected) pill.classList.add('selected');
                if (isSoldOut) pill.classList.add('sold-out');
                pill.dataset.slotId = String(slot.slotId);

                const time = slot.startTime.substring(0, 5);
                pill.textContent = time;

                if (state.showAvailability && !isSoldOut) {
                    const badge = document.createElement('span');
                    badge.className = 'venueflow-availability';
                    if (slot.remaining <= state.availabilityThreshold) {
                        badge.classList.add('low');
                        badge.textContent = ` (${slot.remaining} left)`;
                    } else {
                        badge.classList.add('available');
                        badge.textContent = ' Available';
                    }
                    pill.appendChild(badge);
                }

                if (!isSoldOut) {
                    pill.addEventListener('click', () => {
                        const { state: s } = store('venueflow');
                        s.selectedSlotId = slot.slotId;
                    });
                }

                container.appendChild(pill);
            });
        },

        renderDateOptions() {
            const el = getElement();
            const select = el.ref;
            if (!select || select.tagName !== 'SELECT') return;

            const { state } = store('venueflow');

            // Preserve the first default option, remove the rest
            while (select.options.length > 1) {
                select.remove(1);
            }

            const dates = [
                ...new Set(
                    state.slots
                        .filter((s) => s.status === 'open')
                        .map((s) => s.eventDate)
                ),
            ].sort();

            dates.forEach((date) => {
                const slotsForDate = state.slots.filter(
                    (s) => s.eventDate === date && s.status === 'open'
                );
                const allSoldOut = slotsForDate.every((s) => s.remaining <= 0);
                if (allSoldOut && !state.showAvailability) return;

                const option = document.createElement('option');
                option.value = date;
                option.textContent = date;
                if (state.selectedDate === date) option.selected = true;
                select.appendChild(option);
            });
        },

        renderTimeOptions() {
            const el = getElement();
            const select = el.ref;
            if (!select || select.tagName !== 'SELECT') return;

            const { state } = store('venueflow');

            while (select.options.length > 1) {
                select.remove(1);
            }

            if (!state.selectedDate) return;

            const daySlots = state.slots.filter(
                (s) => s.eventDate === state.selectedDate && s.status === 'open'
            );

            daySlots.forEach((slot) => {
                const isSoldOut = slot.remaining <= 0;
                if (isSoldOut && !state.showAvailability) return;

                const time = slot.startTime.substring(0, 5);
                let label = time;

                if (state.showAvailability) {
                    if (isSoldOut) {
                        label += ' \u2014 Sold out';
                    } else if (slot.remaining <= state.availabilityThreshold) {
                        label += ` \u2014 ${slot.remaining} left`;
                    }
                }

                const option = document.createElement('option');
                option.value = String(slot.slotId);
                option.textContent = label;
                if (isSoldOut) option.disabled = true;
                if (state.selectedSlotId === slot.slotId) option.selected = true;
                select.appendChild(option);
            });
        },
    },
});
```

- [ ] **Step 3: Build and verify**

```bash
npm run build
```

Expected: Build succeeds. `build/frontend-slot-selector.js` generated.

- [ ] **Step 4: Commit**

```bash
git add src/js/frontend/slot-selector/view.js src/css/frontend/slot-selector.scss
git commit -m "feat: add Interactivity API store with calendar, dropdown, and availability indicators"
```

---

### Task 14: Final integration — run full test suite and build

Verify everything works together.

**Files:** None (verification only)

- [ ] **Step 1: Run full PHP test suite**

Run: `vendor/bin/phpunit --testdox`
Expected: All tests PASS.

- [ ] **Step 2: Run full JS build**

```bash
npm run build
```

Expected: Build succeeds with no errors.

- [ ] **Step 3: Verify build output contains all expected files**

```bash
ls -la build/
```

Expected: `admin-slot-manager.js`, `admin-slot-manager.asset.php`, `admin-slot-manager.css`, `frontend-slot-selector.js`, `frontend-slot-selector.asset.php`, `frontend-slot-selector.css`.

- [ ] **Step 4: Verify venueflow.php has all registrations**

Run: `grep -n 'container->set\|container->get' venueflow.php`

Expected output should show registrations for: `ResourceRepository`, `SlotRepository`, `TicketRepository`, `InventoryProvider`, `OrderSubscriber`, `ProductTab`, `CheckinController`, `AvailabilityController`, `AdminSlotController`, `CartHandler`, `SlotSelectorRenderer`.

- [ ] **Step 5: Commit any final adjustments**

If any adjustments were needed:

```bash
git add -A
git commit -m "chore: final integration adjustments"
```
