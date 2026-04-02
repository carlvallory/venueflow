<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Bridge;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use VenueFlow\Core\Bridge\OrderSubscriber;
use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Database\TicketRepositoryInterface;

final class OrderSubscriberTest extends TestCase
{
    private InventoryProvider $inventory;
    private TicketRepositoryInterface $tickets;
    private OrderSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->inventory = Mockery::mock(InventoryProvider::class);
        $this->tickets   = Mockery::mock(TicketRepositoryInterface::class);
        $this->subscriber = new OrderSubscriber($this->inventory, $this->tickets);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // Test 1: register() hooks
    // -------------------------------------------------------------------------

    public function test_register_hooks_into_order_status_changed(): void
    {
        Actions\expectAdded('woocommerce_order_status_changed')
            ->once()
            ->with([$this->subscriber, 'onStatusChanged'], 10, 3);

        Actions\expectAdded('woocommerce_order_partially_refunded')
            ->once()
            ->with([$this->subscriber, 'onPartialRefund'], 10, 2);

        $this->subscriber->register();

        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Test 2: onStatusChanged — reserves when transitioning into processing
    // -------------------------------------------------------------------------

    public function test_on_status_changed_reserves_on_processing(): void
    {
        $item = new class {
            public function get_id(): int { return 50; }
            public function get_product_id(): int { return 10; }
            public function get_quantity(): int { return 2; }
            public function get_meta(string $key): mixed {
                return match ($key) { '_venueflow_slot_id' => '42', default => '' };
            }
        };

        $order = new class($item) {
            private object $item;
            public function __construct(object $i) { $this->item = $i; }
            public function get_id(): int { return 100; }
            public function get_items(): array { return [$this->item]; }
        };

        $product = new class {
            public function get_meta(string $key): mixed {
                return match ($key) { '_venueflow_resource_id' => '7', default => '' };
            }
        };

        Functions\when('wc_get_order')->justReturn($order);
        Functions\when('wc_get_product')->justReturn($product);

        $this->inventory
            ->shouldReceive('reserve')
            ->once()
            ->with(42, 2, [
                'order_id'      => 100,
                'order_item_id' => 50,
                'product_id'    => 10,
            ])
            ->andReturn(['uuid-a', 'uuid-b']);

        Functions\expect('wc_add_order_item_meta')
            ->twice()
            ->withArgs(function (int $itemId, string $metaKey, string $uuid): bool {
                return $itemId === 50
                    && in_array($metaKey, ['_venueflow_ticket_uuid_0', '_venueflow_ticket_uuid_1'], true)
                    && in_array($uuid, ['uuid-a', 'uuid-b'], true);
            });

        $this->subscriber->onStatusChanged(100, 'pending', 'processing');

        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Test 3: onStatusChanged — releases on cancelled
    // -------------------------------------------------------------------------

    public function test_on_status_changed_releases_on_cancelled(): void
    {
        $ticket1 = (object) ['ticket_id' => 501, 'slot_id' => 10, 'status' => 'valid'];
        $ticket2 = (object) ['ticket_id' => 502, 'slot_id' => 10, 'status' => 'valid'];

        $this->tickets
            ->shouldReceive('validForOrder')
            ->once()
            ->with(100)
            ->andReturn([$ticket1, $ticket2]);

        $this->inventory
            ->shouldReceive('release')
            ->once()
            ->with(10, [501, 502]);

        $this->subscriber->onStatusChanged(100, 'processing', 'cancelled');

        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Test 4: items without _venueflow_resource_id are skipped
    // -------------------------------------------------------------------------

    public function test_on_status_changed_ignores_non_venueflow_items(): void
    {
        $item = new class {
            public function get_id(): int { return 50; }
            public function get_product_id(): int { return 10; }
            public function get_quantity(): int { return 1; }
            public function get_meta(string $key): mixed { return ''; }
        };

        $order = new class($item) {
            private object $item;
            public function __construct(object $i) { $this->item = $i; }
            public function get_id(): int { return 100; }
            public function get_items(): array { return [$this->item]; }
        };

        $product = new class {
            public function get_meta(string $key): mixed { return ''; } // no _venueflow_resource_id
        };

        Functions\when('wc_get_order')->justReturn($order);
        Functions\when('wc_get_product')->justReturn($product);

        $this->inventory->shouldNotReceive('reserve');

        $this->subscriber->onStatusChanged(100, 'pending', 'processing');

        $this->addToAssertionCount(1);
    }
}
