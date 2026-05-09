<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Middleware;

use Vinspe\Modules\API\ResponseFactory;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Ensures platform REST errors use the standard data/meta/errors envelope.
 *
 * WordPress serializes WP_Error as {code, message, data}. That is useful for
 * core routes, but the platform contract requires every /mvp/v1 response to
 * expose the same top-level keys.
 */
final class ErrorEnvelopeMiddleware
{
    private const ROUTE_PREFIX = '/mvp/v1';

    public function register(): void
    {
        add_filter('rest_pre_dispatch', [$this, 'wrapPreDispatchErrors'], 999, 3);
        add_filter('rest_request_after_callbacks', [$this, 'wrapCallbackErrors'], 99, 3);
        add_filter('rest_post_dispatch', [$this, 'wrapErrors'], 99, 3);
    }

    public function wrapPreDispatchErrors(
        mixed $result,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): mixed {
        if (!str_starts_with($request->get_route(), self::ROUTE_PREFIX) || !is_wp_error($result)) {
            return $result;
        }

        $response = new WP_REST_Response(
            ResponseFactory::error($this->normaliseWpError($result)),
            $this->statusFromWpError($result),
        );

        $retryAfter = $this->retryAfterFromWpError($result);
        if ($retryAfter !== null) {
            $response->header('Retry-After', (string) $retryAfter);
        }

        return $response;
    }

    public function wrapCallbackErrors(
        mixed $response,
        array $handler,
        WP_REST_Request $request,
    ): mixed {
        if (!str_starts_with($request->get_route(), self::ROUTE_PREFIX) || !is_wp_error($response)) {
            return $response;
        }

        return new WP_REST_Response(
            ResponseFactory::error($this->normaliseWpError($response)),
            $this->statusFromWpError($response),
        );
    }

    public function wrapErrors(
        WP_REST_Response $response,
        WP_REST_Server $server,
        WP_REST_Request $request,
    ): WP_REST_Response {
        if (!str_starts_with($request->get_route(), self::ROUTE_PREFIX)) {
            return $response;
        }

        $data = $response->get_data();

        if ($this->isEnvelope($data) || $response->get_status() < 400) {
            return $response;
        }

        $response->set_data(ResponseFactory::error($this->normaliseErrors($data)));

        return $response;
    }

    private function isEnvelope(mixed $data): bool
    {
        return is_array($data)
            && array_key_exists('data', $data)
            && array_key_exists('meta', $data)
            && array_key_exists('errors', $data);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normaliseErrors(mixed $data): array
    {
        if (is_array($data) && isset($data['code'], $data['message'])) {
            $error = [
                'code' => (string) $data['code'],
                'message' => (string) $data['message'],
            ];

            if (isset($data['data']) && is_array($data['data'])) {
                foreach ($data['data'] as $key => $value) {
                    if ($key !== 'status') {
                        $error[(string) $key] = $value;
                    }
                }
            }

            return [$error];
        }

        if (is_array($data) && array_is_list($data)) {
            return array_map(
                static fn (mixed $item): array => is_array($item)
                    ? $item
                    : ['code' => 'rest_error', 'message' => (string) $item],
                $data,
            );
        }

        return [[
            'code' => 'rest_error',
            'message' => is_string($data) ? $data : 'REST request failed.',
        ]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normaliseWpError(WP_Error $error): array
    {
        $errors = [];

        foreach ($error->get_error_codes() as $code) {
            $item = [
                'code' => $code,
                'message' => $error->get_error_message($code),
            ];

            $data = $error->get_error_data($code);
            if (is_array($data)) {
                foreach ($data as $key => $value) {
                    if ($key !== 'status') {
                        $item[(string) $key] = $value;
                    }
                }
            }

            $errors[] = $item;
        }

        return $errors !== [] ? $errors : [[
            'code' => 'rest_error',
            'message' => 'REST request failed.',
        ]];
    }

    private function statusFromWpError(WP_Error $error): int
    {
        foreach ($error->get_error_codes() as $code) {
            $data = $error->get_error_data($code);

            if (is_array($data) && isset($data['status'])) {
                return (int) $data['status'];
            }
        }

        return 500;
    }

    private function retryAfterFromWpError(WP_Error $error): ?int
    {
        foreach ($error->get_error_codes() as $code) {
            $data = $error->get_error_data($code);

            if (is_array($data) && isset($data['retry_after'])) {
                return (int) $data['retry_after'];
            }
        }

        return null;
    }
}
