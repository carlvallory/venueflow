# VenueFlow — Event Engine Design Spec

## Overview

VenueFlow is a WordPress/WooCommerce plugin that provides an abstract event engine for selling and managing time-slotted tickets with strict capacity control. It replaces the FooEvents suite with a configurable, scalable architecture.

**Namespace:** `VenueFlow\Core`
**PHP:** 8.1+ | **WordPress:** 6.4+ | **WooCommerce:** HPOS required

## Design Decisions

| Decision | Choice | Rationale |
|---|---|---|
| Plugin structure | Single plugin, client needs are configuration | Avoids multi-plugin deployment complexity |
| Resources | Custom table rows linked to WC products | Lean, no CPT bloat, shared capacity across products |
| Slot scheduling | Individual records + bulk generators | No modal logic in core, exceptions are trivial CRUD |
| Ticket emission | Engine-agnostic, capacity only | Pricing/discounts are WooCommerce concerns |
| Ticket granularity | 1 ticket = 1 attendee = 1 cupo | Simplifies check-in, cancellation, partial refunds |
| Check-in | REST API (UUID or QR payload) | UI can be layered later |
| Admin UI | Product tab + Resource list page | Minimal viable admin surface |

## Data Model

### vf_resources

Represents a bookable venue, space, or area. Multiple WC products can share one resource (shared capacity pool).

```sql
CREATE TABLE {$wpdb->prefix}vf_resources (
    resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (resource_id),
    UNIQUE KEY slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### vf_slots

Individual time slots with capacity. Every slot is an independent record — no scheduling modes. Bulk generators in the admin UI create slots from templates.

```sql
CREATE TABLE {$wpdb->prefix}vf_slots (
    slot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    resource_id BIGINT UNSIGNED NOT NULL,
    event_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NULL,
    max_capacity INT UNSIGNED NOT NULL DEFAULT 60,
    booked_count INT UNSIGNED NOT NULL DEFAULT 0,
    label VARCHAR(255) NULL,
    status ENUM('open', 'closed', 'cancelled') NOT NULL DEFAULT 'open',
    PRIMARY KEY (slot_id),
    KEY lookup (resource_id, event_date, start_time),
    KEY date_range (event_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### vf_tickets

One row per attendee per cupo. Each ticket has a unique UUID for check-in (typed or QR-scanned).

```sql
CREATE TABLE {$wpdb->prefix}vf_tickets (
    ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    slot_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    attendee_name VARCHAR(255) NULL,
    status ENUM('valid', 'checked_in', 'cancelled') NOT NULL DEFAULT 'valid',
    checked_in_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id),
    UNIQUE KEY uuid (uuid),
    KEY slot_lookup (slot_id, status),
    KEY order_lookup (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### WC Product Link

Each WC product stores `_venueflow_resource_id` via WC product meta API (not `wp_postmeta` directly). This links the sellable product to its capacity-managing resource.

**Relationships:**

```
Product ──(meta)──→ Resource ──(1:N)──→ Slots ──(1:N)──→ Tickets
Product ──(denorm, product_id)───────────────────────────→ Tickets
```

`product_id` on tickets is an intentional denormalization: it's immutable on order items and enables fast queries by product without joining WC tables.

## Architecture

### Layers

1. **Data Layer** — Repository classes wrapping `$wpdb` with prepared statements for each table.
2. **Domain Layer** — `InventoryProvider` interface + `SqlInventoryManager` implementation. Stateless, DI-friendly.
3. **WooCommerce Bridge** — `OrderSubscriber` (order lifecycle) + `ProductTab` (product editor).
4. **REST API** — Check-in and availability endpoints.
5. **Admin** — Resource CRUD pages using `WP_List_Table`.

### Dependency Injection

A simple `Container` class (array-based, no framework) wires all dependencies. Entry point `VenueFlow::init()` boots the container and registers WordPress hooks.

### Folder Structure

```
venueflow/
├── venueflow.php                    # Plugin bootstrap, autoload, Container init
├── src/
│   ├── Container.php                # Simple DI container
│   ├── Database/
│   │   ├── Schema.php               # Table creation and migration
│   │   ├── ResourceRepository.php
│   │   ├── SlotRepository.php
│   │   └── TicketRepository.php
│   ├── Domain/
│   │   ├── InventoryProvider.php    # Interface
│   │   └── SqlInventoryManager.php  # Implementation
│   ├── Bridge/
│   │   ├── ProductTab.php           # WC product editor tab
│   │   └── OrderSubscriber.php      # WC order lifecycle hooks
│   ├── Rest/
│   │   ├── CheckinController.php
│   │   └── AvailabilityController.php
│   └── Admin/
│       ├── ResourceListPage.php
│       └── ResourceEditPage.php
├── assets/
│   ├── js/                          # React for product tab UI
│   └── css/
└── templates/                       # Minimal admin view templates
```

## InventoryProvider Interface

```php
interface InventoryProvider {
    /**
     * Get available slots for a resource within a date range.
     *
     * @return array<SlotAvailability> Each entry contains slot info + remaining capacity.
     */
    public function getAvailableSlots(int $resourceId, string $from, string $to): array;

    /**
     * Atomically reserve N cupos in a slot.
     * Creates one ticket per cupo.
     *
     * @param array $context ['order_id', 'order_item_id', 'product_id', 'attendee_names']
     * @return string[] Array of generated ticket UUIDs.
     * @throws OverCapacityException If not enough capacity.
     */
    public function reserve(int $slotId, int $quantity, array $context): array;

    /**
     * Release cupos back to a slot (cancellation/refund).
     *
     * @param int[] $ticketIds Specific tickets to cancel and release.
     */
    public function release(int $slotId, array $ticketIds): void;

    /**
     * Get remaining capacity for a slot.
     */
    public function remaining(int $slotId): int;
}
```

`SqlInventoryManager` implements this with MySQL transactions:

- `reserve()`: `BEGIN → UPDATE vf_slots SET booked_count = booked_count + :qty WHERE slot_id = :id AND booked_count + :qty <= max_capacity → INSERT tickets → COMMIT`. If the UPDATE affects 0 rows, capacity is exceeded — rollback and throw `OverCapacityException`.
- `release()`: `BEGIN → UPDATE vf_tickets SET status='cancelled' → UPDATE vf_slots SET booked_count = booked_count - :count → COMMIT`.

## Order Lifecycle (WC Bridge)

`OrderSubscriber` hooks into WooCommerce order status transitions:

### Slot Selection Flow

The customer selects a slot during add-to-cart. The `slot_id` is stored as cart item data and transferred to order item meta (`_venueflow_slot_id`) when the order is created. This means slot selection happens before payment, not after.

### Purchase Confirmed (→ processing / completed)

1. Iterate order items with `_venueflow_resource_id`.
2. Read `_venueflow_slot_id` from order item meta and quantity.
3. Call `InventoryProvider::reserve()` with order context.
4. Generated UUIDs stored as order item meta for customer access.

### Full Cancellation / Refund (→ cancelled / refunded / failed)

1. Query `vf_tickets WHERE order_id = :id AND status = 'valid'`.
2. Call `InventoryProvider::release()` for each slot group.
3. Tickets marked `cancelled`, `booked_count` decremented.

### Partial Refund (woocommerce_order_partially_refunded)

1. Identify refunded line items.
2. For each refunded item: find its `valid` tickets (preferring non-checked-in, FIFO).
3. Cancel N tickets matching the refunded quantity.
4. Decrement `booked_count` by N.

### Edge Case: Already Checked-In Tickets

If a refunded ticket has `status = 'checked_in'`, it is still cancelled but a warning is logged via `wc_get_logger()` so the admin is aware the attendee already entered.

## REST API

### POST /wp-json/venueflow/v1/checkin

Validates a ticket UUID (typed manually or extracted from QR code) and marks it as checked in.

**Request:**
```json
{ "uuid": "550e8400-e29b-41d4-a716-446655440000" }
```

**Responses:**

| Code | Condition | Body |
|---|---|---|
| 200 | Success | `{ "status": "checked_in", "attendee": "...", "slot": { "event_date": "...", "start_time": "...", "label": "..." } }` |
| 404 | UUID not found | `{ "code": "ticket_not_found", "message": "..." }` |
| 409 | Already checked in | `{ "code": "already_checked_in", "checked_in_at": "..." }` |
| 410 | Ticket cancelled | `{ "code": "ticket_cancelled", "message": "..." }` |

**Auth:** Requires `manage_woocommerce` capability.

### GET /wp-json/venueflow/v1/availability/{resource_id}

Returns slot availability for a resource within a date range.

**Params:** `?from=2026-04-01&to=2026-04-30`

**Response 200:**
```json
[
  {
    "slot_id": 42,
    "event_date": "2026-04-01",
    "start_time": "10:00",
    "end_time": "11:00",
    "max_capacity": 60,
    "booked_count": 23,
    "remaining": 37,
    "label": "Show Planetario",
    "status": "open"
  }
]
```

**Auth:** Public (for frontend display). Filterable via `venueflow/availability/is_public` hook.

## Admin UI

### Resource List Page

- Registered under WooCommerce menu.
- Uses `WP_List_Table` with columns: Name, Slug, Status, Slot Count, Actions.
- CRUD operations: add, edit, delete (with confirmation).
- Edit page: simple form for name, slug, description, status.

### WooCommerce Product Tab

A "VenueFlow" tab in the product data panel:

- **Resource selector:** dropdown of active resources.
- **Slot manager:** table showing slots linked to the selected resource, filterable by date range. Columns: Date, Time, Label, Capacity, Booked, Status, Actions.
- **Bulk generators:**
  - "Weekly template": select days + times + capacity + label, generate for a date range.
  - "Date range": select specific dates + time + capacity + label.
- Built with React using `@wordpress/components` for consistency with Gutenberg admin.

## Security

- All REST endpoints validate nonces and user capabilities.
- All user inputs sanitized via `sanitize_text_field()`, `absint()`, etc.
- All DB queries use `$wpdb->prepare()`.
- UUID generation uses `wp_generate_uuid4()`.

## HPOS Compatibility

- No direct access to `wp_postmeta` for order data.
- All order interactions use `WC_Order` CRUD methods.
- Attendee data and ticket UUIDs stored as `wc_order_item_meta` via `wc_add_order_item_meta()`.
- Plugin declares HPOS compatibility via `before_woocommerce_init` hook.

## Out of Scope (Initial Build)

- Frontend check-in UI / PWA / QR scanner app
- Calendar view in admin
- Email/PDF ticket delivery (can hook into WC emails later)
- Multi-language support
- Reporting dashboard
