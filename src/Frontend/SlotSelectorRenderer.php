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

        echo '<div data-wp-interactive="venueflow" class="venueflow-slot-selector venueflow-selector-' . esc_attr($selectorType) . '">';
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
        echo '<button type="button" data-wp-on--click="actions.navigateMonth" data-direction="prev" aria-label="' . esc_attr(__('Previous month', 'venueflow')) . '">&laquo;</button>';
        echo '<span data-wp-text="state.currentMonth">' . esc_html(__('Loading…', 'venueflow')) . '</span>';
        echo '<button type="button" data-wp-on--click="actions.navigateMonth" data-direction="next" aria-label="' . esc_attr(__('Next month', 'venueflow')) . '">&raquo;</button>';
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

        wp_add_inline_script(
            'venueflow-slot-selector',
            'window.venueflowSettings = ' . wp_json_encode([
                'apiRoot' => esc_url_raw(rest_url('venueflow/v1')),
                'nonce'   => wp_create_nonce('wp_rest'),
            ]) . ';',
            'before'
        );
    }
}
