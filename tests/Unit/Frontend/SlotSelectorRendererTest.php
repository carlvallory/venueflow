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
