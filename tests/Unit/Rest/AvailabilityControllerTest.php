<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Rest\AvailabilityController;

final class AvailabilityControllerTest extends TestCase
{
    private InventoryProvider $inventory;
    private AvailabilityController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->inventory = Mockery::mock(InventoryProvider::class);
        $this->controller = new AvailabilityController($this->inventory);

        Functions\when('sanitize_text_field')->returnArg(1);
        Functions\when('absint')->alias(fn($v) => abs((int) $v));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_handle_returns_slots_with_remaining(): void
    {
        $request = new class {
            public function get_param(string $key): mixed
            {
                return match ($key) {
                    'resource_id' => '5',
                    'from' => '2026-04-01',
                    'to' => '2026-04-30',
                    default => null,
                };
            }
        };

        $expectedSlots = [
            (object) ['slot_id' => 1, 'event_date' => '2026-04-05', 'remaining' => 10],
            (object) ['slot_id' => 2, 'event_date' => '2026-04-12', 'remaining' => 5],
        ];

        $this->inventory
            ->shouldReceive('getAvailableSlots')
            ->once()
            ->with(5, '2026-04-01', '2026-04-30')
            ->andReturn($expectedSlots);

        $result = $this->controller->handle($request);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        $this->assertSame($expectedSlots, $result);
        $this->assertSame(10, $result[0]->remaining);
        $this->assertSame(5, $result[1]->remaining);
    }

    public function test_handle_returns_error_for_missing_params(): void
    {
        $request = new class {
            public function get_param(string $key): mixed
            {
                return match ($key) {
                    'resource_id' => '5',
                    default => null,
                };
            }
        };

        $result = $this->controller->handle($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('missing_params', $result->get_error_code());
        $this->assertSame(['status' => 400], $result->get_error_data());
    }
}
