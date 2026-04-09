<?php
/**
 * Plugin Name: VenueFlow
 * Description: Abstract event engine for WooCommerce — capacity-controlled slot booking and ticket management.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Requires at least: 6.4
 * WC requires at least: 8.0
 * Author: MuCi
 * License: GPL-2.0-or-later
 * Text Domain: venueflow
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('VENUEFLOW_VERSION', '1.0.0');
define('VENUEFLOW_FILE', __FILE__);
define('VENUEFLOW_PATH', plugin_dir_path(__FILE__));
define('VENUEFLOW_URL', plugin_dir_url(__FILE__));

require_once VENUEFLOW_PATH . 'vendor/autoload.php';

use VenueFlow\Core\Container;
use VenueFlow\Core\Database\Schema;
use VenueFlow\Core\Database\ResourceRepository;
use VenueFlow\Core\Database\SlotRepository;
use VenueFlow\Core\Database\TicketRepository;
use VenueFlow\Core\Domain\InventoryProvider;
use VenueFlow\Core\Domain\SqlInventoryManager;
use VenueFlow\Core\Bridge\CartHandler;
use VenueFlow\Core\Bridge\OrderSubscriber;
use VenueFlow\Core\Bridge\ProductTab;
use VenueFlow\Core\Rest\CheckinController;
use VenueFlow\Core\Rest\AvailabilityController;
use VenueFlow\Core\Rest\AdminSlotController;
use VenueFlow\Core\Frontend\SlotSelectorRenderer;

function venueflow_boot(): Container
{
    $container = new Container();

    $container->set(ResourceRepository::class, fn () => new ResourceRepository());
    $container->set(SlotRepository::class, fn () => new SlotRepository());
    $container->set(TicketRepository::class, fn () => new TicketRepository());

    $container->set(InventoryProvider::class, fn (Container $c) => new SqlInventoryManager(
        $c->get(SlotRepository::class),
        $c->get(TicketRepository::class),
    ));

    $container->set(OrderSubscriber::class, fn (Container $c) => new OrderSubscriber(
        $c->get(InventoryProvider::class),
        $c->get(TicketRepository::class),
    ));

    $container->set(ProductTab::class, fn (Container $c) => new ProductTab(
        $c->get(ResourceRepository::class),
    ));

    $container->set(CheckinController::class, fn (Container $c) => new CheckinController(
        $c->get(TicketRepository::class),
    ));

    $container->set(AvailabilityController::class, fn (Container $c) => new AvailabilityController(
        $c->get(InventoryProvider::class),
    ));

    $container->set(AdminSlotController::class, fn (Container $c) => new AdminSlotController(
        $c->get(SlotRepository::class),
        $c->get(ResourceRepository::class),
    ));

    $container->set(CartHandler::class, fn (Container $c) => new CartHandler(
        $c->get(SlotRepository::class),
        $c->get(ResourceRepository::class),
    ));

    $container->set(SlotSelectorRenderer::class, fn (Container $c) => new SlotSelectorRenderer(
        $c->get(ResourceRepository::class),
        $c->get(SlotRepository::class),
    ));

    return $container;
}

function venueflow_init(): void
{
    $container = venueflow_boot();

    // Register WC Bridge hooks
    $container->get(OrderSubscriber::class)->register();
    $container->get(ProductTab::class)->register();
    $container->get(CartHandler::class)->register();
    $container->get(SlotSelectorRenderer::class)->register();

    // Register REST API
    add_action('rest_api_init', function () use ($container) {
        $container->get(CheckinController::class)->register();
        $container->get(AvailabilityController::class)->register();
        $container->get(AdminSlotController::class)->register();
    });
}

// Declare HPOS compatibility
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', VENUEFLOW_FILE, true);
    }
});

// Activation hook — create tables
register_activation_hook(VENUEFLOW_FILE, function () {
    require_once VENUEFLOW_PATH . 'vendor/autoload.php';
    Schema::up();
});

// Boot after plugins loaded (WC available)
add_action('plugins_loaded', 'venueflow_init');
