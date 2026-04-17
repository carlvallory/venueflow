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
