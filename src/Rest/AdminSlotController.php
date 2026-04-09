<?php

declare(strict_types=1);

namespace VenueFlow\Core\Rest;

use VenueFlow\Core\Database\SlotRepositoryInterface;
use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class AdminSlotController
{
    private const NAMESPACE = 'venueflow/v1';

    public function __construct(
        private readonly SlotRepositoryInterface $slots,
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        register_rest_route(self::NAMESPACE, '/admin/slots', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'listSlots'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/bulk', [
            'methods'             => 'POST',
            'callback'            => [$this, 'bulkGenerate'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/bulk-delete', [
            'methods'             => 'POST',
            'callback'            => [$this, 'bulkDelete'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/slots/(?P<slot_id>\d+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'updateSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'deleteSlot'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/admin/resource/config', [
            'methods'             => 'POST',
            'callback'            => [$this, 'saveConfig'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
    }

    public function checkPermission(): bool
    {
        return current_user_can('manage_woocommerce');
    }

    public function listSlots(object $request): array
    {
        $resourceId = (int) $request->get_param('resource_id');
        $from = $request->get_param('from') ?? '';
        $to = $request->get_param('to') ?? '';

        return $this->slots->forResourceInRange($resourceId, $from, $to);
    }

    public function createSlot(object $request): object
    {
        $params = $request->get_json_params();

        $slotId = $this->slots->insert([
            'resource_id'  => absint($params['resource_id'] ?? 0),
            'event_date'   => sanitize_text_field($params['event_date'] ?? ''),
            'start_time'   => sanitize_text_field($params['start_time'] ?? ''),
            'end_time'     => sanitize_text_field($params['end_time'] ?? ''),
            'max_capacity' => absint($params['max_capacity'] ?? 60),
            'label'        => sanitize_text_field($params['label'] ?? ''),
        ]);

        return $this->slots->find($slotId);
    }

    public function bulkGenerate(object $request): array|\WP_Error
    {
        $params = $request->get_json_params();

        $resourceId  = absint($params['resource_id'] ?? 0);
        $dateFrom    = sanitize_text_field($params['date_from'] ?? '');
        $dateTo      = sanitize_text_field($params['date_to'] ?? '');
        $daysOfWeek  = array_map('intval', $params['days_of_week'] ?? []);
        $times       = $params['times'] ?? [];
        $maxCapacity = absint($params['max_capacity'] ?? 60);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            return new \WP_Error('invalid_dates', 'date_from and date_to must be YYYY-MM-DD.', ['status' => 400]);
        }

        $current = new \DateTimeImmutable($dateFrom);
        $end     = new \DateTimeImmutable($dateTo);

        if ($current > $end) {
            return new \WP_Error('invalid_range', 'date_from must be before or equal to date_to.', ['status' => 400]);
        }

        if ($current->diff($end)->days > 365) {
            return new \WP_Error('range_too_large', 'Date range cannot exceed 365 days.', ['status' => 400]);
        }

        while ($current <= $end) {
            $dayOfWeek = (int) $current->format('N'); // 1=Mon, 7=Sun
            if (in_array($dayOfWeek, $daysOfWeek, true)) {
                foreach ($times as $time) {
                    $this->slots->insert([
                        'resource_id'  => $resourceId,
                        'event_date'   => $current->format('Y-m-d'),
                        'start_time'   => sanitize_text_field($time['start'] ?? ''),
                        'end_time'     => sanitize_text_field($time['end'] ?? ''),
                        'max_capacity' => $maxCapacity,
                    ]);
                    $created++;
                }
            }
            $current = $current->modify('+1 day');
        }

        return ['created' => $created];
    }

    public function updateSlot(object $request): \stdClass|\WP_Error
    {
        $slotId = absint($request->get_param('slot_id'));

        if (!$this->slots->find($slotId)) {
            return new \WP_Error('not_found', 'Slot not found.', ['status' => 404]);
        }

        $params = $request->get_json_params();

        $allowed = ['max_capacity', 'status', 'start_time', 'end_time', 'label'];
        $data = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $params)) {
                $data[$key] = $key === 'max_capacity'
                    ? absint($params[$key])
                    : sanitize_text_field($params[$key]);
            }
        }

        $this->slots->update($slotId, $data);

        return $this->slots->find($slotId);
    }

    public function deleteSlot(object $request): array|\WP_Error
    {
        $slotId = absint($request->get_param('slot_id'));
        $slot = $this->slots->find($slotId);

        if (!$slot) {
            return new \WP_Error('not_found', 'Slot not found.', ['status' => 404]);
        }

        if ((int) $slot->booked_count > 0) {
            return new \WP_Error(
                'has_bookings',
                'Cannot delete a slot with existing bookings.',
                ['status' => 409]
            );
        }

        $this->slots->delete($slotId);

        return ['deleted' => true];
    }

    public function bulkDelete(object $request): array
    {
        $params = $request->get_json_params();
        $slotIds = array_map('absint', $params['slot_ids'] ?? []);

        $deleted = 0;
        $skipped = 0;
        foreach ($slotIds as $slotId) {
            $slot = $this->slots->find($slotId);
            if (!$slot || (int) $slot->booked_count > 0) {
                $skipped++;
                continue;
            }
            $this->slots->delete($slotId);
            $deleted++;
        }

        return ['deleted' => $deleted, 'skipped' => $skipped];
    }

    public function saveConfig(object $request): object
    {
        $params = $request->get_json_params();

        $resourceId = absint($params['resource_id'] ?? 0);

        $config = [
            'selector_type'          => sanitize_text_field($params['selector_type'] ?? 'calendar'),
            'show_availability'      => empty($params['show_availability']) ? 0 : 1,
            'availability_threshold' => absint($params['availability_threshold'] ?? 5),
        ];

        $this->resources->updateConfig($resourceId, $config);

        return $this->resources->find($resourceId);
    }
}
