<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Define WP constants used by plugin code so tests can run without WordPress
if (!defined('ABSPATH')) {
    define('ABSPATH', '/tmp/wp/');
}

// Minimal WP_Error stub for unit tests
if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        public mixed $data;
        public function __construct(string $code = '', string $message = '', mixed $data = '') {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
        public function get_error_data(): mixed { return $this->data; }
    }
}
