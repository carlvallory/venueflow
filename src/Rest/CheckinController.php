<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Database\TicketRepositoryInterface;

final class CheckinController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly TicketRepositoryInterface $tickets,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/checkin', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle'],
            'permission_callback' => function () {
                return current_user_can('manage_woocommerce');
            },
            'args'                => [
                'uuid' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function handle(object $request): array|\WP_Error
    {
        $uuid = sanitize_text_field($request->get_param('uuid'));

        $ticket = $this->tickets->findByUuidWithSlot($uuid);

        if (!$ticket) {
            return new \WP_Error(
                'ticket_not_found',
                'No ticket found with this UUID.',
                ['status' => 404]
            );
        }

        if ($ticket->status === 'checked_in') {
            return new \WP_Error(
                'already_checked_in',
                'This ticket has already been checked in.',
                ['status' => 409, 'checked_in_at' => $ticket->checked_in_at]
            );
        }

        if ($ticket->status === 'cancelled') {
            return new \WP_Error(
                'ticket_cancelled',
                'This ticket has been cancelled.',
                ['status' => 410]
            );
        }

        $this->tickets->markCheckedIn((int) $ticket->ticket_id);

        return [
            'status'   => 'checked_in',
            'attendee' => $ticket->attendee_name,
            'slot'     => [
                'event_date' => $ticket->event_date,
                'start_time' => $ticket->start_time,
                'label'      => $ticket->label,
            ],
        ];
    }
}
