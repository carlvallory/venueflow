<?php

declare(strict_types=1);

namespace VenueFlow\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use VenueFlow\Core\Database\Schema;

final class SchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_up_calls_dbdelta_with_three_tables(): void
    {
        $wpdb = new \stdClass();
        $wpdb->prefix = 'wp_';
        $wpdb->charset_collate = 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci';
        $GLOBALS['wpdb'] = $wpdb;

        $capturedSql = '';
        Functions\expect('dbDelta')->once()->andReturnUsing(function (string $sql) use (&$capturedSql) {
            $capturedSql = $sql;
            return [];
        });

        Schema::up();

        $this->assertStringContainsString('CREATE TABLE wp_vf_resources', $capturedSql);
        $this->assertStringContainsString('CREATE TABLE wp_vf_slots', $capturedSql);
        $this->assertStringContainsString('CREATE TABLE wp_vf_tickets', $capturedSql);
        $this->assertStringContainsString('resource_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
        $this->assertStringContainsString('slot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
        $this->assertStringContainsString('ticket_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', $capturedSql);
    }

    public function test_up_includes_required_indexes(): void
    {
        $wpdb = new \stdClass();
        $wpdb->prefix = 'wp_';
        $wpdb->charset_collate = 'DEFAULT CHARSET=utf8mb4';
        $GLOBALS['wpdb'] = $wpdb;

        $capturedSql = '';
        Functions\expect('dbDelta')->once()->andReturnUsing(function (string $sql) use (&$capturedSql) {
            $capturedSql = $sql;
            return [];
        });

        Schema::up();

        $this->assertStringContainsString('UNIQUE KEY uuid (uuid)', $capturedSql);
        $this->assertStringContainsString('KEY lookup (resource_id, event_date, start_time)', $capturedSql);
        $this->assertStringContainsString('KEY slot_lookup (slot_id, status)', $capturedSql);
        $this->assertStringContainsString('KEY order_lookup (order_id)', $capturedSql);
    }
}
