<?php

declare(strict_types=1);

namespace VenueFlow\Core\Database;

final class Schema
{
    public static function up(): void
    {
        global $wpdb;

        $charset = $wpdb->charset_collate;
        $prefix = $wpdb->prefix;

        $sql = "
CREATE TABLE {$prefix}vf_resources (
    resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    description TEXT NULL,
    selector_type ENUM('calendar','dropdown') NOT NULL DEFAULT 'calendar',
    show_availability TINYINT(1) NOT NULL DEFAULT 1,
    availability_threshold INT UNSIGNED NOT NULL DEFAULT 5,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY  (resource_id),
    UNIQUE KEY slug (slug),
    UNIQUE KEY product_id (product_id)
) {$charset};

CREATE TABLE {$prefix}vf_slots (
    slot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    resource_id BIGINT UNSIGNED NOT NULL,
    event_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NULL,
    max_capacity INT UNSIGNED NOT NULL DEFAULT 60,
    booked_count INT UNSIGNED NOT NULL DEFAULT 0,
    label VARCHAR(255) NULL,
    status ENUM('open','closed','cancelled') NOT NULL DEFAULT 'open',
    PRIMARY KEY  (slot_id),
    KEY lookup (resource_id, event_date, start_time),
    KEY date_range (event_date, status)
) {$charset};

CREATE TABLE {$prefix}vf_tickets (
    ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    slot_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    attendee_name VARCHAR(255) NULL,
    status ENUM('valid','checked_in','cancelled') NOT NULL DEFAULT 'valid',
    checked_in_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY  (ticket_id),
    UNIQUE KEY uuid (uuid),
    KEY slot_lookup (slot_id, status),
    KEY order_lookup (order_id)
) {$charset};
";

        $upgrade_file = ABSPATH . 'wp-admin/includes/upgrade.php';
        if (file_exists($upgrade_file)) {
            require_once $upgrade_file;
        }
        dbDelta($sql);
    }
}
