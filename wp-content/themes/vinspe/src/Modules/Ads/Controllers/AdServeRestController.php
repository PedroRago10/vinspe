<?php

declare(strict_types=1);

namespace Vinspe\Modules\Ads\Controllers;

use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Services\AdSelectionService;

/**
 * REST controller: serve the next ad for a given position/type.
 *
 * GET /wp-json/mvp/v1/ads/next?position=pre_roll
 *
 * Returns the creative data needed by the client to render the ad.
 * This endpoint is public (no auth required) so it works for anonymous visitors.
 */
final class AdServeRestController
{
    private const NAMESPACE = 'mvp/v1';

    public function __construct(
        private readonly AdSelectionService $selectionService,
    ) {}

    public function registerRoutes(): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/ads/next',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'serveAd'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'position' => [
                        'required'          => true,
                        'type'              => 'string',
                        'validate_callback' => static function (string $val): bool {
                            $valid = array_map(
                                static fn (AdPosition $p) => $p->value,
                                AdPosition::cases()
                            );
                            return in_array($val, $valid, true);
                        },
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        );
    }

    public function serveAd(\WP_REST_Request $request): \WP_REST_Response
    {
        $positionStr = (string) $request->get_param('position');

        try {
            $position = AdPosition::from($positionStr);
        } catch (\ValueError $e) {
            return new \WP_REST_Response(['data' => null, 'errors' => [['message' => 'Invalid position']]], 400);
        }

        $userId    = get_current_user_id() ?: null;
        $sessionId = $this->getSessionId();

        $creative = $this->selectionService->selectForPosition($position, $userId, $sessionId);

        if ($creative === null) {
            return new \WP_REST_Response(['data' => null, 'meta' => [], 'errors' => []], 200);
        }

        $data = [
            'id'                  => $creative->id,
            'creative_type'       => $creative->creativeType,
            'content'             => $creative->content,
            'destination_url'     => $creative->destinationUrl,
            'video_url'           => $creative->videoUrl,
            'skip_after_seconds'  => $creative->skipAfterSeconds,
            'position'            => $creative->position->value,
        ];

        return new \WP_REST_Response(['data' => $data, 'meta' => [], 'errors' => []], 200);
    }

    private function getSessionId(): string
    {
        if (!session_id()) {
            @session_start();
        }
        if (!isset($_SESSION['vinspe_sid'])) {
            $_SESSION['vinspe_sid'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['vinspe_sid'];
    }
}
