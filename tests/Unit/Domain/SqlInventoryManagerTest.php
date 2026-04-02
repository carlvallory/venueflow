<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use VenueFlow\Core\Domain\SqlInventoryManager;
use VenueFlow\Core\Domain\OverCapacityException;
use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\TicketRepositoryInterface;

final class SqlInventoryManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        // Minimal wpdb for transaction queries
        $GLOBALS['wpdb'] = new class {
            public function query(string $sql): void {}
        };
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_reserve_creates_tickets_and_returns_uuids(): void
    {
        $slots = $this->createMock(SlotRepositoryInterface::class);
        $slots->expects($this->once())
            ->method('atomicIncrement')
            ->with(42, 3)
            ->willReturn(true);

        $tickets = $this->createMock(TicketRepositoryInterface::class);
        $tickets->expects($this->exactly(3))
            ->method('create')
            ->willReturnOnConsecutiveCalls('uuid-1', 'uuid-2', 'uuid-3');

        $manager = new SqlInventoryManager($slots, $tickets);

        $uuids = $manager->reserve(42, 3, [
            'order_id'      => 100,
            'order_item_id' => 200,
            'product_id'    => 300,
            'attendee_names' => ['Alice', 'Bob', 'Carol'],
        ]);

        $this->assertSame(['uuid-1', 'uuid-2', 'uuid-3'], $uuids);
    }

    public function test_reserve_throws_when_capacity_exceeded(): void
    {
        $slots = $this->createMock(SlotRepositoryInterface::class);
        $slots->expects($this->once())
            ->method('atomicIncrement')
            ->with(7, 5)
            ->willReturn(false);

        $tickets = $this->createMock(TicketRepositoryInterface::class);
        $tickets->expects($this->never())->method('create');

        $manager = new SqlInventoryManager($slots, $tickets);

        $this->expectException(OverCapacityException::class);
        $this->expectExceptionMessage('Cannot reserve 5 cupos for slot 7: capacity exceeded.');

        $manager->reserve(7, 5, [
            'order_id'      => 1,
            'order_item_id' => 2,
            'product_id'    => 3,
        ]);
    }

    public function test_release_cancels_tickets_and_decrements(): void
    {
        $slots = $this->createMock(SlotRepositoryInterface::class);
        $slots->expects($this->once())
            ->method('atomicDecrement')
            ->with(10, 2);

        $cancelledIds = [];
        $tickets = $this->createMock(TicketRepositoryInterface::class);
        $tickets->expects($this->exactly(2))
            ->method('cancel')
            ->willReturnCallback(static function (int $ticketId) use (&$cancelledIds): void {
                $cancelledIds[] = $ticketId;
            });

        $manager = new SqlInventoryManager($slots, $tickets);
        $manager->release(10, [501, 502]);

        $this->assertSame([501, 502], $cancelledIds);
    }

    public function test_remaining_delegates_to_slot_repository(): void
    {
        $slots = $this->createMock(SlotRepositoryInterface::class);
        $slots->expects($this->once())
            ->method('remaining')
            ->with(15)
            ->willReturn(37);

        $tickets = $this->createMock(TicketRepositoryInterface::class);

        $manager = new SqlInventoryManager($slots, $tickets);

        $this->assertSame(37, $manager->remaining(15));
    }

    public function test_get_available_slots_returns_open_slots_with_remaining(): void
    {
        $row1 = (object) ['slot_id' => 1, 'max_capacity' => 60, 'booked_count' => 20];
        $row2 = (object) ['slot_id' => 2, 'max_capacity' => 30, 'booked_count' => 30];

        $slots = $this->createMock(SlotRepositoryInterface::class);
        $slots->expects($this->once())
            ->method('forResourceInRange')
            ->with(5, '2026-04-01', '2026-04-07')
            ->willReturn([$row1, $row2]);

        $tickets = $this->createMock(TicketRepositoryInterface::class);

        $manager = new SqlInventoryManager($slots, $tickets);

        $result = $manager->getAvailableSlots(5, '2026-04-01', '2026-04-07');

        $this->assertCount(2, $result);
        $this->assertSame(40, $result[0]->remaining);
        $this->assertSame(0, $result[1]->remaining);
    }
}
