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
