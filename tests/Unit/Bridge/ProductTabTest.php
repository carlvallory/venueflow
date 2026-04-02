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

    // -------------------------------------------------------------------------
    // Test 1: register() hooks
    // -------------------------------------------------------------------------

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

        $this->tab->register();

        $this->addToAssertionCount(1);
    }

    // -------------------------------------------------------------------------
    // Test 2: addTab() returns venueflow tab entry
    // -------------------------------------------------------------------------

    public function test_add_tab_returns_venueflow_tab(): void
    {
        $existing = ['general' => ['label' => 'General']];

        $result = $this->tab->addTab($existing);

        $this->assertArrayHasKey('venueflow', $result);
        $this->assertSame('VenueFlow', $result['venueflow']['label']);
        $this->assertSame('venueflow_product_data', $result['venueflow']['target']);
        $this->assertSame(80, $result['venueflow']['priority']);
        $this->assertSame([], $result['venueflow']['class']);

        // Original tabs are preserved
        $this->assertArrayHasKey('general', $result);
    }
}
