<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Enable patchwork so Mockery can mock final classes (e.g. ReviewRepository).
WP_Mock::setUsePatchwork(true);
WP_Mock::bootstrap();

/**
 * Minimal wpdb stub so PHPUnit createMock(\wpdb::class) works without a
 * real WordPress installation.
 *
 * Only the properties and methods actually referenced by the production code
 * and tests are declared here. PHPUnit will generate the full mock at runtime.
 */
/**
 * Minimal WP_Error stub for unit tests.
 */
if (!class_exists('WP_Error')) {
    class WP_Error
    {
        private string $code;
        private string $message;
        private mixed $data;

        public function __construct(string $code = '', string $message = '', mixed $data = '')
        {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(string $code = ''): string
        {
            return $this->message;
        }

        public function get_error_data(string $code = ''): mixed
        {
            return $this->data;
        }
    }
}

/**
 * Minimal WP_REST_Request stub for unit tests.
 */
if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        public function get_method(): string { return 'GET'; }
        public function get_header(string $name): ?string { return null; }
        public function get_body(): mixed { return ''; }
        public function get_param(string $key): mixed { return null; }
        public function get_params(): array { return []; }
    }
}

/**
 * Minimal WP_REST_Server stub for unit tests.
 */
if (!class_exists('WP_REST_Server')) {
    class WP_REST_Server
    {
        public function dispatch(WP_REST_Request $request): WP_REST_Response
        {
            return new WP_REST_Response();
        }
    }
}

/**
 * Minimal WP_REST_Response stub for unit tests.
 */
if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        private int $status = 200;
        private array $headers = [];
        private mixed $data = null;

        public function get_status(): int { return $this->status; }
        public function set_status(int $status): void { $this->status = $status; }
        public function header(string $name, string $value): void { $this->headers[$name] = $value; }
        public function get_headers(): array { return $this->headers; }
        public function get_data(): mixed { return $this->data; }
        public function set_data(mixed $data): void { $this->data = $data; }
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title(string $title): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? $title);
    }
}

if (!function_exists('current_time')) {
    function current_time(string $type = 'mysql'): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!class_exists('wpdb')) {
    class wpdb
    {
        /** @var string Table prefix, e.g. 'wp_'. */
        public string $prefix = 'wp_';

        /** @var int|string Auto-increment ID of the last INSERT. */
        public int|string $insert_id = 0;

        /** @var string|null Last error message. */
        public ?string $last_error = null;

        public function prepare(string $query, mixed ...$args): string
        {
            return $query;
        }

        public function query(string $query): int|bool
        {
            return false;
        }

        public function get_var(string $query, int $column_offset = 0, int $row_offset = 0): mixed
        {
            return null;
        }

        public function get_row(string $query, string $output = OBJECT, int $y = 0): mixed
        {
            return null;
        }

        public function get_results(string $query, string $output = OBJECT): array
        {
            return [];
        }

        public function insert(string $table, array $data, array|string $format = []): int|bool
        {
            return false;
        }

        public function update(string $table, array $data, array $where, array|string $format = [], array|string $where_format = []): int|bool
        {
            return false;
        }

        public function delete(string $table, array $where, array|string $where_format = []): int|bool
        {
            return false;
        }
    }
}
