<?php

declare(strict_types=1);

namespace VenueFlow\Core\Admin;

use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ResourceEditPage
{
    public function __construct(
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
    }

    public function addMenu(): void
    {
        add_submenu_page(
            null,
            __('Edit Resource', 'venueflow'),
            __('Edit Resource', 'venueflow'),
            'manage_woocommerce',
            'venueflow-resource-edit',
            [$this, 'render'],
        );
    }

    public function render(): void
    {
        $this->handleSave();

        $resourceId = isset($_GET['resource_id']) ? absint($_GET['resource_id']) : 0;
        $resource = $resourceId ? $this->resources->find($resourceId) : null;
        $isNew = !$resource;

        include VENUEFLOW_PATH . 'templates/admin/resource-edit.php';
    }

    private function handleSave(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['venueflow_resource_nonce'])) {
            return;
        }

        check_admin_referer('venueflow_save_resource', 'venueflow_resource_nonce');

        $name = sanitize_text_field($_POST['resource_name'] ?? '');
        $description = sanitize_textarea_field($_POST['resource_description'] ?? '');
        $status = in_array($_POST['resource_status'] ?? '', ['active', 'inactive'], true)
            ? $_POST['resource_status']
            : 'active';

        if (empty($name)) { return; }

        $resourceId = isset($_POST['resource_id']) ? absint($_POST['resource_id']) : 0;

        if ($resourceId > 0) {
            $this->resources->update($resourceId, [
                'name' => $name,
                'slug' => sanitize_title($name),
                'description' => $description,
                'status' => $status,
            ]);
        } else {
            $resourceId = $this->resources->insert($name, $description, $status);
        }

        wp_safe_redirect(admin_url('admin.php?page=venueflow-resources&saved=1'));
        exit;
    }
}
