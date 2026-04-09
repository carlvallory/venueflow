<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Mockery;
use VenueFlow\Core\Rest\AdminSlotController;
use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class AdminSlotControllerTest extends TestCase
{
    private SlotRepositoryInterface $slots;
    private ResourceRepositoryInterface $resources;
    private AdminSlotController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        $this->slots = Mockery::mock(SlotRepositoryInterface::class);
        $this->resources = Mockery::mock(ResourceRepositoryInterface::class);
        $this->controller = new AdminSlotController($this->slots, $this->resources);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_list_returns_slots_for_resource(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'resource_id' => 1,
                    'from' => '2026-05-01',
                    'to' => '2026-05-31',
                    default => null,
                };
            }
        };

        $slots = [
            (object) ['slot_id' => 1, 'event_date' => '2026-05-01', 'start_time' => '10:00:00'],
            (object) ['slot_id' => 2, 'event_date' => '2026-05-01', 'start_time' => '12:00:00'],
        ];

        $this->slots->shouldReceive('forResourceInRange')
            ->once()
            ->with(1, '2026-05-01', '2026-05-31')
            ->andReturn($slots);

        $result = $this->controller->listSlots($request);

        $this->assertCount(2, $result);
        $this->assertSame(1, $result[0]->slot_id);
    }

    public function test_create_inserts_single_slot(): void
    {
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 1,
                    'event_date' => '2026-05-15',
                    'start_time' => '10:00',
                    'end_time' => '12:00',
                    'max_capacity' => 30,
                ];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->slots->shouldReceive('insert')
            ->once()
            ->with(Mockery::on(function (array $data): bool {
                return $data['resource_id'] === 1
                    && $data['event_date'] === '2026-05-15'
                    && $data['start_time'] === '10:00'
                    && $data['end_time'] === '12:00'
                    && $data['max_capacity'] === 30;
            }))
            ->andReturn(99);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(99)
            ->andReturn((object) ['slot_id' => 99, 'event_date' => '2026-05-15']);

        $result = $this->controller->createSlot($request);

        $this->assertSame(99, $result->slot_id);
    }

    public function test_bulk_generate_creates_correct_number_of_slots(): void
    {
        // 2026-05-04 is a Monday. Range Mon-Fri for one week = 5 days, 2 times each = 10 slots.
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 1,
                    'date_from' => '2026-05-04',
                    'date_to' => '2026-05-08',
                    'days_of_week' => [1, 2, 3, 4, 5],
                    'times' => [
                        ['start' => '10:00', 'end' => '12:00'],
                        ['start' => '14:00', 'end' => '16:00'],
                    ],
                    'max_capacity' => 30,
                ];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $insertCount = 0;
        $this->slots->shouldReceive('insert')
            ->times(10)
            ->andReturnUsing(function () use (&$insertCount) {
                return ++$insertCount;
            });

        $result = $this->controller->bulkGenerate($request);

        $this->assertSame(10, $result['created']);
    }

    public function test_update_slot_changes_fields(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 5,
                    default => null,
                };
            }
            public function get_json_params(): array {
                return ['max_capacity' => 50, 'status' => 'closed'];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->slots->shouldReceive('find')
            ->once()
            ->with(5)
            ->andReturn((object) ['slot_id' => 5]);

        $this->slots->shouldReceive('update')
            ->once()
            ->with(5, Mockery::on(function (array $data): bool {
                return $data['max_capacity'] === 50 && $data['status'] === 'closed';
            }));

        $this->slots->shouldReceive('find')
            ->once()
            ->with(5)
            ->andReturn((object) ['slot_id' => 5, 'max_capacity' => 50, 'status' => 'closed']);

        $result = $this->controller->updateSlot($request);

        $this->assertSame(5, $result->slot_id);
    }

    public function test_update_slot_returns_404_when_not_found(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 999,
                    default => null,
                };
            }
            public function get_json_params(): array {
                return ['max_capacity' => 50];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();

        $this->slots->shouldReceive('find')
            ->once()
            ->with(999)
            ->andReturn(null);

        $this->slots->shouldNotReceive('update');

        $result = $this->controller->updateSlot($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('not_found', $result->get_error_code());
    }

    public function test_delete_slot_with_bookings_returns_409(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 3,
                    default => null,
                };
            }
        };

        Monkey\Functions\expect('absint')->once()->with(3)->andReturn(3);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(3)
            ->andReturn((object) ['slot_id' => 3, 'booked_count' => 2]);

        $result = $this->controller->deleteSlot($request);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('has_bookings', $result->get_error_code());
    }

    public function test_delete_slot_without_bookings_succeeds(): void
    {
        $request = new class {
            public function get_param(string $key): mixed {
                return match ($key) {
                    'slot_id' => 3,
                    default => null,
                };
            }
        };

        Monkey\Functions\expect('absint')->once()->with(3)->andReturn(3);

        $this->slots->shouldReceive('find')
            ->once()
            ->with(3)
            ->andReturn((object) ['slot_id' => 3, 'booked_count' => 0]);

        $this->slots->shouldReceive('delete')
            ->once()
            ->with(3);

        $result = $this->controller->deleteSlot($request);

        $this->assertSame(['deleted' => true], $result);
    }

    public function test_save_config_updates_resource(): void
    {
        $request = new class {
            public function get_json_params(): array {
                return [
                    'resource_id' => 7,
                    'selector_type' => 'dropdown',
                    'show_availability' => false,
                    'availability_threshold' => 3,
                ];
            }
        };

        Monkey\Functions\expect('absint')->andReturnFirstArg();
        Monkey\Functions\expect('sanitize_text_field')->andReturnFirstArg();

        $this->resources->shouldReceive('updateConfig')
            ->once()
            ->with(7, Mockery::on(function (array $config): bool {
                return $config['selector_type'] === 'dropdown'
                    && $config['show_availability'] === 0
                    && $config['availability_threshold'] === 3;
            }));

        $this->resources->shouldReceive('find')
            ->once()
            ->with(7)
            ->andReturn((object) ['resource_id' => 7, 'selector_type' => 'dropdown']);

        $result = $this->controller->saveConfig($request);

        $this->assertSame(7, $result->resource_id);
    }
}
