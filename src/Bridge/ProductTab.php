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
    }

    public function addTab(array $tabs): array
    {
        $tabs['venueflow'] = [
            'label' => 'VenueFlow',
            'target' => 'venueflow_product_data',
            'class' => [],
            'priority' => 80,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        global $post;

        $productId = $post->ID ?? 0;
        $product = wc_get_product($productId);
        $currentResourceId = $product ? $product->get_meta('_venueflow_resource_id') : '';
        $resources = $this->resources->allActive();

        echo '<div id="venueflow_product_data" class="panel woocommerce_options_panel">';

        woocommerce_wp_select([
            'id' => '_venueflow_resource_id',
            'label' => __('Resource', 'venueflow'),
            'description' => __('Link this product to a VenueFlow resource for capacity management.', 'venueflow'),
            'desc_tip' => true,
            'options' => $this->buildResourceOptions($resources, $currentResourceId),
        ]);

        echo '<div id="venueflow-slot-manager" data-product-id="' . esc_attr((string) $productId) . '" data-resource-id="' . esc_attr((string) $currentResourceId) . '"></div>';

        echo '</div>';
    }

    public function save(int $productId): void
    {
        $product = wc_get_product($productId);
        if (!$product) { return; }

        $resourceId = isset($_POST['_venueflow_resource_id'])
            ? absint($_POST['_venueflow_resource_id'])
            : 0;

        if ($resourceId > 0) {
            $product->update_meta_data('_venueflow_resource_id', $resourceId);
        } else {
            $product->delete_meta_data('_venueflow_resource_id');
        }

        $product->save();
    }

    private function buildResourceOptions(array $resources, string $current): array
    {
        $options = ['' => __('— None —', 'venueflow')];
        foreach ($resources as $resource) {
            $options[$resource->resource_id] = $resource->name;
        }
        return $options;
    }
}
