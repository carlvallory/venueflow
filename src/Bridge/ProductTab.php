<?php

declare(strict_types=1);

namespace VenueFlow\Core\Bridge;

use VenueFlow\Core\Database\ResourceRepositoryInterface;

final class ProductTab
{
    public function __construct(
        private readonly ResourceRepositoryInterface $resources,
    ) {}

    public function register(): void
    {
        add_filter('woocommerce_product_data_tabs', [$this, 'addTab']);
        add_action('woocommerce_product_data_panels', [$this, 'renderPanel']);
        add_action('woocommerce_process_product_meta', [$this, 'save']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addTab(array $tabs): array
    {
        $tabs['venueflow'] = [
            'label'    => 'VenueFlow',
            'target'   => 'venueflow_product_data',
            'class'    => [],
            'priority' => 80,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        global $post;

        $productId = $post->ID ?? 0;
        $resource = $this->resources->findByProductId($productId);
        $isActive = $resource && $resource->status === 'active';

        $config = $resource ? [
            'resourceId'            => (int) $resource->resource_id,
            'selectorType'          => $resource->selector_type ?? 'calendar',
            'showAvailability'      => (bool) ($resource->show_availability ?? true),
            'availabilityThreshold' => (int) ($resource->availability_threshold ?? 5),
        ] : [];

        echo '<div id="venueflow_product_data" class="panel woocommerce_options_panel">';

        wp_nonce_field('venueflow_product_tab', 'venueflow_nonce');

        echo '<div class="options_group">';
        woocommerce_wp_checkbox([
            'id'    => 'venueflow_active',
            'label' => __('Activar VenueFlow', 'venueflow'),
            'value' => $isActive ? 'yes' : 'no',
        ]);
        echo '</div>';

        echo '<div id="venueflow-slot-manager"'
            . ' data-product-id="' . esc_attr((string) $productId) . '"'
            . ' data-config="' . esc_attr(wp_json_encode($config)) . '"'
            . '></div>';

        echo '</div>';
    }

    public function save(int $productId): void
    {
        if (!isset($_POST['venueflow_nonce'])) {
            return;
        }
        if (!wp_verify_nonce($_POST['venueflow_nonce'], 'venueflow_product_tab')) {
            return;
        }

        $isActive = !empty($_POST['venueflow_active']);
        $resource = $this->resources->findByProductId($productId);

        if ($isActive && !$resource) {
            $name = get_the_title($productId);
            $resourceId = $this->resources->insertForProduct($productId, $name);

            $product = wc_get_product($productId);
            if ($product) {
                $product->update_meta_data('_venueflow_resource_id', $resourceId);
                $product->save();
            }
        } elseif ($isActive && $resource) {
            $this->resources->update((int) $resource->resource_id, ['status' => 'active']);
        } elseif (!$isActive && $resource) {
            $this->resources->update((int) $resource->resource_id, ['status' => 'inactive']);
        }
    }

    public function enqueueAssets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'product') {
            return;
        }

        $assetFile = VENUEFLOW_PATH . 'build/admin-slot-manager.asset.php';
        if (!file_exists($assetFile)) {
            return;
        }

        $asset = require $assetFile;

        wp_enqueue_script(
            'venueflow-admin-slot-manager',
            VENUEFLOW_URL . 'build/admin-slot-manager.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_enqueue_style(
            'venueflow-admin-slot-manager',
            VENUEFLOW_URL . 'build/admin-slot-manager.css',
            ['wp-components'],
            $asset['version']
        );
    }
}
