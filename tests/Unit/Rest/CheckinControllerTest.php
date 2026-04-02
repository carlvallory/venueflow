<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use VenueFlow\Core\Database\TicketRepositoryInterface;
use VenueFlow\Core\Rest\CheckinController;

final class CheckinControllerTest extends TestCase
{
    private TicketRepositoryInterface $tickets;
    private CheckinController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        $this->tickets = Mockery::mock(TicketRepositoryInterface::class);
        $this->controller = new CheckinController($this->tickets);

        // sanitize_text_field passes through its argument
        Functions\when('sanitize_text_field')->returnArg(1);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    private function makeRequest(string $uuid = 'abc-123'): object
    {
        return new class ($uuid) {
            public function __construct(private readonly string $uuid) {}

            public function get_param(string $key): ?string
            {
                return $key === 'uuid' ? $this->uuid : null;
            }
        };
    }

    public function test_handle_returns_404_when_ticket_not_found(): void
    {
        $this->tickets
            ->shouldReceive('findByUuidWithSlot')
            ->once()
            ->with('abc-123')
            ->andReturn(null);

        $result = $this->controller->handle($this->makeRequest());

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('ticket_not_found', $result->get_error_code());
        $this->assertSame(['status' => 404], $result->get_error_data());
    }

    public function test_handle_returns_409_when_already_checked_in(): void
    {
        $ticket = (object) [
            'ticket_id'      => 1,
            'uuid'           => 'abc-123',
            'status'         => 'checked_in',
            'attendee_name'  => 'Jane Doe',
            'checked_in_at'  => '2026-04-02 10:00:00',
            'event_date'     => '2026-04-05',
            'start_time'     => '14:00:00',
            'label'          => 'Main Hall',
        ];

        $this->tickets
            ->shouldReceive('findByUuidWithSlot')
            ->once()
            ->with('abc-123')
            ->andReturn($ticket);

        $result = $this->controller->handle($this->makeRequest());

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('already_checked_in', $result->get_error_code());
        $this->assertSame(409, $result->get_error_data()['status']);
        $this->assertSame('2026-04-02 10:00:00', $result->get_error_data()['checked_in_at']);
    }

    public function test_handle_returns_410_when_ticket_cancelled(): void
    {
        $ticket = (object) [
            'ticket_id'     => 2,
            'uuid'          => 'abc-123',
            'status'        => 'cancelled',
            'attendee_name' => 'Bob Smith',
            'checked_in_at' => null,
            'event_date'    => '2026-04-05',
            'start_time'    => '14:00:00',
            'label'         => 'Main Hall',
        ];

        $this->tickets
            ->shouldReceive('findByUuidWithSlot')
            ->once()
            ->with('abc-123')
            ->andReturn($ticket);

        $result = $this->controller->handle($this->makeRequest());

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('ticket_cancelled', $result->get_error_code());
        $this->assertSame(['status' => 410], $result->get_error_data());
    }

    public function test_handle_checks_in_valid_ticket_and_returns_200(): void
    {
        $ticket = (object) [
            'ticket_id'     => 3,
            'uuid'          => 'abc-123',
            'status'        => 'valid',
            'attendee_name' => 'Alice Green',
            'checked_in_at' => null,
            'event_date'    => '2026-04-05',
            'start_time'    => '14:00:00',
            'label'         => 'Planetarium A',
        ];

        $this->tickets
            ->shouldReceive('findByUuidWithSlot')
            ->once()
            ->with('abc-123')
            ->andReturn($ticket);

        $this->tickets
            ->shouldReceive('markCheckedIn')
            ->once()
            ->with(3);

        $result = $this->controller->handle($this->makeRequest());

        $this->assertIsArray($result);
        $this->assertSame('checked_in', $result['status']);
        $this->assertSame('Alice Green', $result['attendee']);
        $this->assertSame('2026-04-05', $result['slot']['event_date']);
        $this->assertSame('14:00:00', $result['slot']['start_time']);
        $this->assertSame('Planetarium A', $result['slot']['label']);
    }
}
