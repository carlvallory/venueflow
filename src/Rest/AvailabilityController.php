<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Domain\InventoryProvider;

final class AvailabilityController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly InventoryProvider $inventory,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/availability/(?P<resource_id>\d+)', [
            'methods' => 'GET',
            'callback' => [$this, 'handle'],
            'permission_callback' => function () {
                return apply_filters('venueflow/availability/is_public', true)
                    || current_user_can('manage_woocommerce');
            },
            'args' => [
                'resource_id' => [
                    'required' => true,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'from' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'to' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function handle(object $request): array|\WP_Error
    {
        $resourceId = absint($request->get_param('resource_id'));
        $from = sanitize_text_field($request->get_param('from') ?? '');
        $to = sanitize_text_field($request->get_param('to') ?? '');

        if (empty($from) || empty($to)) {
            return new \WP_Error(
                'missing_params',
                'Both "from" and "to" date parameters are required.',
                ['status' => 400]
            );
        }

        return $this->inventory->getAvailableSlots($resourceId, $from, $to);
    }
}
