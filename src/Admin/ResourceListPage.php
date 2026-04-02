<?php

declare(strict_types=1);

namespace VenueFlow\Core\Admin;

use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ResourceListPage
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
            'woocommerce',
            __('VenueFlow Resources', 'venueflow'),
            __('VF Resources', 'venueflow'),
            'manage_woocommerce',
            'venueflow-resources',
            [$this, 'render'],
        );
    }

    public function render(): void
    {
        $this->handleActions();
        $resources = $this->resources->all();
        include VENUEFLOW_PATH . 'templates/admin/resource-list.php';
    }

    private function handleActions(): void
    {
        if (!isset($_REQUEST['action'])) { return; }

        $action = sanitize_text_field($_REQUEST['action']);

        if ($action === 'delete' && isset($_REQUEST['resource_id'])) {
            check_admin_referer('venueflow_delete_resource');
            $this->resources->delete(absint($_REQUEST['resource_id']));
            wp_safe_redirect(admin_url('admin.php?page=venueflow-resources&deleted=1'));
            exit;
        }
    }
}
