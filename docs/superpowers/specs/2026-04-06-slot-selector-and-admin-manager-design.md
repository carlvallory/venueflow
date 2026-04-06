# Frontend Slot Selector, Build System & Admin Slot Manager

**Date:** 2026-04-06
**Status:** Approved
**Approach:** Hybrid — React admin + Interactivity API frontend

## Overview

Add the missing UI layer to VenueFlow: a frontend slot selector on the product page (so customers can choose date/time before adding to cart) and an admin slot manager inside the WooCommerce product tab (so admins can generate and manage slots). Includes the `@wordpress/scripts` build system to compile both React and Interactivity API assets.

## 1. Data Model Changes

### 1.1 Resource ↔ Product relationship

Resources are now 1:1 with products. A resource is auto-created when the admin activates VenueFlow on a product and auto-linked via `_venueflow_resource_id` product meta. Admins never manage resources separately.

Eliminate:
- `src/Admin/ResourceListPage.php`
- `src/Admin/ResourceEditPage.php`
- `templates/admin/resource-list.php`
- `templates/admin/resource-edit.php`
- Associated tests

### 1.2 New columns on `vf_resources`

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `product_id` | `BIGINT UNSIGNED NOT NULL` | — | WC product this resource belongs to |
| `selector_type` | `ENUM('calendar','dropdown')` | `'calendar'` | Frontend selector style |
| `show_availability` | `TINYINT(1)` | `1` | Show availability indicators to customers |
| `availability_threshold` | `INT UNSIGNED` | `5` | Below this number, show "Últimos X lugares" |

Add a unique key on `product_id` to enforce the 1:1 constraint.

### 1.3 Existing tables unchanged

`vf_slots` and `vf_tickets` remain as-is. No schema changes needed.

## 2. Admin Slot Manager (React + @wordpress/components)

### 2.1 Product Tab Rewrite

The existing `ProductTab.php` is rewritten. Instead of a resource dropdown, it renders:

1. **Activation toggle** — Checkbox "Activar VenueFlow". On activate: auto-creates a resource linked to the product. On deactivate: keeps the resource but sets status to `inactive`.
2. **Mount point** — `<div id="venueflow-slot-manager" data-resource-id="..." data-config="...">` where the React app mounts.
3. **Enqueue** — Loads the admin JS/CSS bundle only on the product edit screen.

### 2.2 React Components

**`SlotManager`** (root) — Reads resource config from `data-*` attributes, manages state.

**`Activation`** — Toggle + configuration controls:
- Radio: Calendar + horarios / Dropdown escalonado (`selector_type`)
- Checkbox: Mostrar disponibilidad (`show_availability`)
- Number input: Umbral "Últimos lugares" (`availability_threshold`, visible only when `show_availability` is on)

**`RecurrenceForm`** — Bulk slot generator:
- Date range picker (from / to)
- Day-of-week checkboxes (L, M, Mi, J, V, S, D)
- Editable list of time slots (e.g., 10:00, 12:00, 14:00)
- Capacity per slot (number input)
- "Generar" button → preview count → confirm
- Supports multiple rules (e.g., Rule 1 for weekdays, Rule 2 for weekends with different times)

**`SlotTable`** — Paginated, filterable list of existing slots:
- Columns: Fecha, Hora inicio, Hora fin, Capacidad, Reservados, Estado
- Per-row actions: edit capacity, toggle status (open/closed), delete
- Date range filter
- Bulk action: delete selected

### 2.3 Admin REST Endpoints

All require `manage_woocommerce` capability.

**`GET /venueflow/v1/admin/slots`**
- Query params: `resource_id` (required), `from`, `to`, `page`, `per_page`
- Returns: paginated array of slots with total count header

**`POST /venueflow/v1/admin/slots`**
- Body: `{ resource_id, event_date, start_time, end_time, max_capacity, label? }`
- Creates a single slot

**`POST /venueflow/v1/admin/slots/bulk`**
- Body: `{ resource_id, date_from, date_to, days_of_week: [1,2,3,4,5], times: [{start: "10:00", end: "12:00"}, ...], max_capacity }`
- Generates all matching slots. Returns count created.

**`PUT /venueflow/v1/admin/slots/{slot_id}`**
- Body: partial update (`max_capacity`, `status`, `start_time`, `end_time`, `label`)

**`DELETE /venueflow/v1/admin/slots/{slot_id}`**
- Deletes a single slot (only if `booked_count == 0`, else returns 409)

**`POST /venueflow/v1/admin/slots/bulk-delete`**
- Body: `{ slot_ids: [1, 2, 3] }`
- Same constraint: only deletes slots with `booked_count == 0`

**`POST /venueflow/v1/admin/resource/config`**
- Body: `{ resource_id, selector_type, show_availability, availability_threshold }`
- Updates resource configuration

## 3. Frontend Slot Selector (Interactivity API)

### 3.1 Rendering Strategy

A new class `SlotSelectorRenderer` handles:
- Detecting VenueFlow products on `woocommerce_before_add_to_cart_button`
- Rendering the SSR markup with `wp_interactivity_state('venueflow', $initial_state)`
- Enqueuing the `view.js` module

### 3.2 Calendar + Horarios Mode (`selector_type = 'calendar'`)

1. Mini-calendar rendered server-side for the current month
2. Days with available slots are enabled; others are disabled (gray)
3. Click on a day → time pills appear below the calendar
4. Click on a time → `slot_id` saved to hidden input `_venueflow_slot_id`
5. Month navigation via Interactivity API (fetches `/venueflow/v1/availability/{resource_id}?from=&to=`)

### 3.3 Dropdown Mode (`selector_type = 'dropdown'`)

1. First `<select>`: available dates (e.g., "Jueves 15 de Mayo 2026")
2. On date select → second `<select>` populates with available times
3. On time select → `slot_id` saved to hidden input

### 3.4 Availability Indicators

When `show_availability = true`:
- `remaining > threshold` → "Disponible" (green)
- `remaining <= threshold && remaining > 0` → "Últimos X lugares" (orange)
- `remaining == 0` → "Agotado" (gray, disabled)

When `show_availability = false`:
- No indicators shown. Sold-out slots are hidden entirely.

### 3.5 Interactivity API Store

```js
// store name: 'venueflow'
{
  state: {
    resourceId: 0,
    selectorType: 'calendar',       // 'calendar' | 'dropdown'
    showAvailability: true,
    availabilityThreshold: 5,
    currentMonth: '2026-05',        // YYYY-MM
    slots: [],                       // slots for current month
    selectedDate: null,              // 'YYYY-MM-DD'
    selectedSlotId: null,            // slot_id
    loading: false,
  },
  actions: {
    selectDate,                      // click day in calendar or change date dropdown
    selectSlot,                      // click time pill or change time dropdown
    navigateMonth,                   // prev/next month in calendar mode
  }
}
```

## 4. Cart Integration (PHP)

New class: `CartHandler`

### 4.1 Hooks

**`woocommerce_add_to_cart_validation`** (`$passed, $product_id, $quantity`)
- If product has VenueFlow active and `$_POST['_venueflow_slot_id']` is missing → return `false` + `wc_add_notice` error
- If slot exists, validate remaining capacity >= quantity (pre-check, not atomic — atomic check happens at order confirmation)

**`woocommerce_add_cart_item_data`** (`$cart_item_data, $product_id`)
- Adds `$cart_item_data['venueflow_slot_id']` from `$_POST['_venueflow_slot_id']`

**`woocommerce_get_item_data`** (`$item_data, $cart_item`)
- Displays the selected slot's date/time in the cart as a visible line item

**`woocommerce_checkout_create_order_line_item`** (`$item, $cart_item_key, $values, $order`)
- Transfers `venueflow_slot_id` to order item meta `_venueflow_slot_id`

### 4.2 Existing OrderSubscriber

No changes needed. `OrderSubscriber` already reads `_venueflow_slot_id` from order item meta.

## 5. Build System

### 5.1 Toolchain

`@wordpress/scripts` — webpack + Babel + PostCSS. Generates `.asset.php` files for WP dependency management.

### 5.2 File Structure

```
src/
  js/
    admin/
      slot-manager/
        index.js              ← Entry: mounts React app on #venueflow-slot-manager
        components/
          SlotManager.js
          Activation.js
          RecurrenceForm.js
          SlotTable.js
    frontend/
      slot-selector/
        view.js               ← Entry: Interactivity API store + actions
        render.php            ← SSR template (calendar + dropdown markup)
  css/
    admin/
      slot-manager.scss
    frontend/
      slot-selector.scss

build/                        ← Output (gitignored)
```

### 5.3 package.json

```json
{
  "name": "venueflow",
  "scripts": {
    "build": "wp-scripts build",
    "start": "wp-scripts start"
  },
  "devDependencies": {
    "@wordpress/scripts": "^28.0"
  },
  "dependencies": {
    "@wordpress/components": "^28.0",
    "@wordpress/element": "^6.0",
    "@wordpress/api-fetch": "^7.0",
    "@wordpress/i18n": "^5.0",
    "@wordpress/interactivity": "^6.0"
  }
}
```

### 5.4 webpack.config.js

Extends `@wordpress/scripts` default config with two entry points:
- `admin-slot-manager` → `src/js/admin/slot-manager/index.js`
- `frontend-slot-selector` → `src/js/frontend/slot-selector/view.js`

### 5.5 Enqueue Strategy

**Admin** (`admin_enqueue_scripts`):
- Only on `post.php` and `post-new.php` for product post type
- Loads `build/admin-slot-manager.js` + `build/admin-slot-manager.css`
- Uses `.asset.php` for dependency array

**Frontend** (`wp_enqueue_scripts`):
- Only on `is_product()` pages where the product has VenueFlow active
- Loads `build/frontend-slot-selector.js` + `build/frontend-slot-selector.css`
- Uses `wp_interactivity` as module dependency

## 6. Modified Files Summary

| Action | File | Change |
|--------|------|--------|
| Delete | `src/Admin/ResourceListPage.php` | Remove entirely |
| Delete | `src/Admin/ResourceEditPage.php` | Remove entirely |
| Delete | `templates/admin/resource-list.php` | Remove entirely |
| Delete | `templates/admin/resource-edit.php` | Remove entirely |
| Delete | `tests/Unit/Admin/ResourceListPageTest.php` | Remove entirely |
| Delete | `tests/Unit/Admin/ResourceEditPageTest.php` | Remove entirely |
| Rewrite | `src/Bridge/ProductTab.php` | Toggle + mount point + enqueue |
| Modify | `src/Database/Schema.php` | Add columns to `vf_resources` |
| Modify | `src/Database/ResourceRepository.php` | Add `findByProductId()` |
| Modify | `src/Database/ResourceRepositoryInterface.php` | Add `findByProductId()` |
| Modify | `venueflow.php` | Remove admin page registrations, add CartHandler |
| Create | `src/Rest/AdminSlotController.php` | CRUD REST for slots |
| Create | `src/Bridge/CartHandler.php` | Add-to-cart validation + cart item data |
| Create | `src/Frontend/SlotSelectorRenderer.php` | SSR render + enqueue Interactivity API |
| Create | `src/js/admin/slot-manager/` | React admin app (4 components) |
| Create | `src/js/frontend/slot-selector/` | Interactivity API store |
| Create | `src/css/admin/slot-manager.scss` | Admin styles |
| Create | `src/css/frontend/slot-selector.scss` | Frontend styles |
| Create | `package.json` | npm config |
| Create | `webpack.config.js` | Build config |
