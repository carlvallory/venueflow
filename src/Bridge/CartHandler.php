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
        add_filter('woocommerce_add_to_cart_validation', [$this, 'validateAddToCart']);
        add_filter('woocommerce_add_cart_item_data', [$this, 'addCartItemData']);
        add_filter('woocommerce_get_item_data', [$this, 'displayCartItemData']);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'addOrderItemMeta']);
    }

    public function validateAddToCart(bool $passed, int $productId, int $quantity): bool
    {
        if (!$passed) {
            return false;
        }

        wc_get_product($productId);

        $resource = $this->resources->findByProductId($productId);
        if (!$resource || $resource->status !== 'active') {
            return $passed;
        }

        $slotId = isset($_POST['_venueflow_slot_id'])
            ? absint($_POST['_venueflow_slot_id'])
            : 0;

        if ($slotId === 0) {
            wc_add_notice(
                'Please select a date and time before adding to cart.',
                'error'
            );
            return false;
        }

        $remaining = $this->slots->remaining($slotId);
        if ($remaining < $quantity) {
            wc_add_notice(
                sprintf('Only %d spots remaining for the selected time slot.', $remaining),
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
