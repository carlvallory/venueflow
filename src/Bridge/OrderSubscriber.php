<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Domain\OverCapacityException;
use VenueFlow\Core\Database\TicketRepositoryInterface;

final class OrderSubscriber
{
    private const CONFIRM_STATUSES = ['processing', 'completed'];
    private const CANCEL_STATUSES = ['cancelled', 'refunded', 'failed'];

    public function __construct(
        private readonly InventoryProvider $inventory,
        private readonly TicketRepositoryInterface $tickets,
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
        if (!$order) { return; }
        $refund = wc_get_order($refundId);
        if (!$refund) { return; }

        foreach ($refund->get_items() as $refundItem) {
            $refundedItemId = $refundItem->get_meta('_refunded_item_id');
            if (!$refundedItemId) { continue; }

            $qty = abs($refundItem->get_quantity());
            if ($qty < 1) { continue; }

            $validTickets = $this->tickets->validForOrderItem($orderId, (int) $refundedItemId);
            $toCancel = array_slice($validTickets, 0, $qty);
            if (empty($toCancel)) { continue; }

            $slotId = (int) $toCancel[0]->slot_id;
            $ticketIds = array_map(fn ($t) => (int) $t->ticket_id, $toCancel);
            $this->inventory->release($slotId, $ticketIds);
            $this->logCheckedInWarnings($toCancel);
        }
    }

    private function reserveForOrder(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if (!$order) { return; }

        foreach ($order->get_items() as $item) {
            $productId = $item->get_product_id();
            $product = wc_get_product($productId);
            if (!$product) { continue; }

            $resourceId = $product->get_meta('_venueflow_resource_id');
            if (empty($resourceId)) { continue; }

            $slotId = $item->get_meta('_venueflow_slot_id');
            if (empty($slotId)) { continue; }

            try {
                $uuids = $this->inventory->reserve((int) $slotId, $item->get_quantity(), [
                    'order_id'      => $order->get_id(),
                    'order_item_id' => $item->get_id(),
                    'product_id'    => $productId,
                ]);
            } catch (OverCapacityException $e) {
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->error(
                        sprintf(
                            'VenueFlow: Over-capacity on slot %d for order %d. %s',
                            $slotId,
                            $orderId,
                            $e->getMessage()
                        ),
                        ['source' => 'venueflow']
                    );
                }
                $order->add_order_note(
                    sprintf(
                        __('VenueFlow: Could not reserve slot %d — capacity exceeded. Review manually.', 'venueflow'),
                        $slotId
                    )
                );
                continue;
            }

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
