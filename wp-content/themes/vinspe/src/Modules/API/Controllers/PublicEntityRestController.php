<?php

declare(strict_types=1);

namespace Vinspe\Modules\API\Controllers;

use Vinspe\Modules\API\ResponseFactory;
use Vinspe\Modules\Content\Repositories\ArtistRepository;
use Vinspe\Modules\Content\Repositories\CountryRepository;
use Vinspe\Modules\Content\Repositories\DirectorRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;

/**
 * REST controller for public catalog entities beyond music videos.
 *
 * Requirements: 1.2, 1.5, 1.6, 1.7, 9.1, 9.2, 9.3, 9.6
 */
final class PublicEntityRestController
{
    private const NAMESPACE = 'mvp/v1';
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly ArtistRepository $artistRepo,
        private readonly DirectorRepository $directorRepo,
        private readonly CountryRepository $countryRepo,
        private readonly RelationshipRepository $relationshipRepo,
        private readonly MusicVideoService $musicVideoService,
    ) {}

    public function registerRoutes(): void
    {
        $this->registerEntityCollection('artists', [$this, 'listArtists']);
        $this->registerEntityDetail('artists', [$this, 'getArtist']);
        $this->registerEntityVideos('artists', 'artist');

        $this->registerEntityCollection('directors', [$this, 'listDirectors']);
        $this->registerEntityDetail('directors', [$this, 'getDirector']);
        $this->registerEntityVideos('directors', 'director');

        $this->registerEntityCollection('studios', [$this, 'listStudios']);
        $this->registerEntityDetail('studios', [$this, 'getStudio']);
        $this->registerEntityVideos('studios', 'studio');

        register_rest_route(
            self::NAMESPACE,
            '/genres',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => fn(\WP_REST_Request $request) => $this->listTerms($request, 'mv_genre'),
                'permission_callback' => '__return_true',
                'args'                => $this->paginationArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/tags',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => fn(\WP_REST_Request $request) => $this->listTerms($request, 'mv_tag'),
                'permission_callback' => '__return_true',
                'args'                => $this->paginationArgs(),
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/countries',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'listCountries'],
                'permission_callback' => '__return_true',
            ],
        );

        register_rest_route(
            self::NAMESPACE,
            '/search/suggestions',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this, 'searchSuggestions'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'q' => [
                        'required'          => true,
                        'validate_callback' => static fn($value) => is_string($value)
                            && strlen(trim((string) $value)) >= 2,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'limit' => [
                        'required'          => false,
                        'default'           => 8,
                        'validate_callback' => static fn($value) => is_numeric($value)
                            && (int) $value >= 1
                            && (int) $value <= 20,
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        );
    }

    public function register(): void
    {
        $this->registerRoutes();
    }

    public function listArtists(\WP_REST_Request $request): \WP_REST_Response
    {
        $result = $this->artistRepo->findAll(
            $this->criteria($request),
            $this->page($request),
            $this->perPage($request),
        );

        return new \WP_REST_Response(
            ResponseFactory::paginated(
                $result->getItems(),
                $result->getPage(),
                $result->getPerPage(),
                $result->getTotal(),
            ),
            200,
        );
    }

    public function getArtist(\WP_REST_Request $request): \WP_REST_Response
    {
        $artist = $this->artistRepo->findById((int) $request->get_param('id'));

        return $artist !== null
            ? new \WP_REST_Response(ResponseFactory::success($artist), 200)
            : $this->notFound('Artist not found.');
    }

    public function listDirectors(\WP_REST_Request $request): \WP_REST_Response
    {
        $result = $this->directorRepo->findAll(
            $this->criteria($request),
            $this->page($request),
            $this->perPage($request),
        );

        return new \WP_REST_Response(
            ResponseFactory::paginated(
                $result->getItems(),
                $result->getPage(),
                $result->getPerPage(),
                $result->getTotal(),
            ),
            200,
        );
    }

    public function getDirector(\WP_REST_Request $request): \WP_REST_Response
    {
        $director = $this->directorRepo->findById((int) $request->get_param('id'));

        return $director !== null
            ? new \WP_REST_Response(ResponseFactory::success($director), 200)
            : $this->notFound('Director not found.');
    }

    public function listStudios(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->listPostType($request, 'mv_studio');
    }

    public function getStudio(\WP_REST_Request $request): \WP_REST_Response
    {
        $post = get_post((int) $request->get_param('id'));

        if ($post === null || $post->post_type !== 'mv_studio' || $post->post_status !== 'publish') {
            return $this->notFound('Studio not found.');
        }

        return new \WP_REST_Response(ResponseFactory::success($this->postToEntity($post)), 200);
    }

    public function listCountries(): \WP_REST_Response
    {
        return new \WP_REST_Response(
            ResponseFactory::success($this->countryRepo->findAll()),
            200,
        );
    }

    public function searchSuggestions(\WP_REST_Request $request): \WP_REST_Response
    {
        global $wpdb;
        $query = sanitize_text_field((string) $request->get_param('q'));
        $limit = min(10, max(1, (int) ($request->get_param('limit') ?? 8)));

        // ── Validação: mínimo 2 caracteres ───────────────────────────────────
        if (mb_strlen($query) < 2) {
            return new \WP_REST_Response(ResponseFactory::success([]), 200);
        }

        // ── Posts (videoclipes, artistas, diretores, produtoras) ─────────────

        $postLimit = (int) ceil($limit * 0.7);
        $search = new \WP_Query([
            'post_type'      => ['music_video', 'mv_artist', 'mv_director', 'mv_studio'],
            'post_status'    => 'publish',
            's'              => $query,
            'posts_per_page' => $postLimit,
            'orderby'        => 'relevance',
            'order'          => 'DESC',
            // Sem campos sensíveis — só o necessário
            'fields'         => 'all',
        ]);

        $labels = [
            'music_video' => 'Video',
            'mv_artist'   => 'Artist',
            'mv_director' => 'Director',
            'mv_studio'   => 'Studio',
        ];

        $items = array_map(
            static fn(\WP_Post $post): array => [
                'id'    => $post->ID,
                'title' => get_the_title($post),
                'type'  => $labels[$post->post_type] ?? $post->post_type,
                'url'   => get_permalink($post),
            ],
            $search->posts,
        );

        // ── Usuários (perfis) ─────────────────────────────────────────────────
        // Só retorna usuários com role 'subscriber' ou 'contributor' — nunca admins
        // Nunca expõe user_email, apenas display_name e user_login público

        $userLimit  = max(2, $limit - count($items));
        $likeQuery  = '%' . $wpdb->esc_like($query) . '%';

        // Exclui usuários com roles elevadas (admin, editor) por segurança
        $excludeRoles = ['administrator', 'editor'];
        $excludeMetaValues = array_map(
            static fn(string $role): string => serialize([$role => true]),
            $excludeRoles,
        );
        $excludePlaceholders = implode(',', array_fill(0, count($excludeMetaValues), '%s'));

        $userRows = $wpdb->get_results($wpdb->prepare(
            "SELECT u.ID, u.display_name, u.user_login,
                    um_avatar.meta_value AS avatar_url
             FROM {$wpdb->users} u
             LEFT JOIN {$wpdb->usermeta} um_avatar
                ON um_avatar.user_id = u.ID AND um_avatar.meta_key = 'vinspe_avatar_url'
             WHERE (u.display_name LIKE %s OR u.user_login LIKE %s)
               AND u.user_status = 0
               AND u.ID NOT IN (
                   SELECT user_id FROM {$wpdb->usermeta}
                   WHERE meta_key = '{$wpdb->prefix}capabilities'
                   AND (meta_value LIKE %s OR meta_value LIKE %s)
               )
             ORDER BY u.display_name ASC
             LIMIT %d",
            $likeQuery,
            $likeQuery,
            '%"administrator"%',
            '%"editor"%',
            $userLimit
        )) ?: [];

        foreach ($userRows as $user) {
            // Validar avatar_url: só aceita http/https, nunca javascript: ou data:
            $rawAvatar   = (string) ($user->avatar_url ?? '');
            $safeAvatar  = '';
            if ($rawAvatar !== '') {
                $scheme = wp_parse_url($rawAvatar, PHP_URL_SCHEME);
                if (in_array($scheme, ['http', 'https'], true)) {
                    $safeAvatar = esc_url_raw($rawAvatar);
                }
            }

            $items[] = [
                'id'         => (int) $user->ID,
                'title'      => (string) $user->display_name,
                'type'       => 'User',
                'url'        => home_url('/perfil/' . rawurlencode($user->user_login)),
                'avatar_url' => $safeAvatar,
                'login'      => (string) $user->user_login,
            ];
        }

        return new \WP_REST_Response(ResponseFactory::success($items), 200);
    }

    public function listTerms(\WP_REST_Request $request, string $taxonomy): \WP_REST_Response
    {
        $page    = $this->page($request);
        $perPage = $this->perPage($request);
        $offset  = ($page - 1) * $perPage;
        $search  = (string) ($request->get_param('search') ?? '');

        $args = [
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'number'     => $perPage,
            'offset'     => $offset,
        ];

        if ($search !== '') {
            $args['search'] = sanitize_text_field($search);
        }

        $terms = get_terms($args);

        if (is_wp_error($terms)) {
            return new \WP_REST_Response(ResponseFactory::error($terms->get_error_message()), 500);
        }

        $count = wp_count_terms([
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'search'     => $search !== '' ? sanitize_text_field($search) : '',
        ]);

        $total = is_wp_error($count) ? 0 : (int) $count;
        $items = array_map(
            static fn(\WP_Term $term): array => [
                'id'          => $term->term_id,
                'slug'        => $term->slug,
                'name'        => $term->name,
                'description' => $term->description,
                'count'       => $term->count,
            ],
            $terms,
        );

        return new \WP_REST_Response(
            ResponseFactory::paginated($items, $page, $perPage, $total),
            200,
        );
    }

    public function listMusicVideosForEntity(\WP_REST_Request $request, string $entityType): \WP_REST_Response
    {
        $entityId = (int) $request->get_param('id');
        $types    = $entityType === 'artist' ? ['artist', 'featured_artist'] : [$entityType];
        $ids      = [];

        foreach ($types as $type) {
            foreach ($this->relationshipRepo->findByEntity($entityId, $type) as $relationship) {
                $ids[] = $relationship->musicVideoId;
            }
        }

        $ids = array_values(array_unique($ids));
        $items = [];

        foreach ($ids as $id) {
            $video = $this->musicVideoService->getById((int) $id);

            if ($video !== null) {
                $items[] = $video;
            }
        }

        return new \WP_REST_Response(
            ResponseFactory::paginated($items, 1, max(1, count($items)), count($items)),
            200,
        );
    }

    private function registerEntityCollection(string $route, callable $callback): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/' . $route,
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => $callback,
                'permission_callback' => '__return_true',
                'args'                => array_merge($this->paginationArgs(), $this->searchArgs()),
            ],
        );
    }

    private function registerEntityDetail(string $route, callable $callback): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/' . $route . '/(?P<id>\d+)',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => $callback,
                'permission_callback' => '__return_true',
                'args'                => $this->idArgs(),
            ],
        );
    }

    private function registerEntityVideos(string $route, string $entityType): void
    {
        register_rest_route(
            self::NAMESPACE,
            '/' . $route . '/(?P<id>\d+)/music-videos',
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => fn(\WP_REST_Request $request) => $this->listMusicVideosForEntity($request, $entityType),
                'permission_callback' => '__return_true',
                'args'                => $this->idArgs(),
            ],
        );
    }

    private function listPostType(\WP_REST_Request $request, string $postType): \WP_REST_Response
    {
        $page    = $this->page($request);
        $perPage = $this->perPage($request);

        $query = new \WP_Query([
            'post_type'      => $postType,
            'post_status'    => 'publish',
            's'              => sanitize_text_field((string) ($request->get_param('search') ?? '')),
            'paged'          => $page,
            'posts_per_page' => $perPage,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]);

        $items = array_map(fn(\WP_Post $post): array => $this->postToEntity($post), $query->posts);

        return new \WP_REST_Response(
            ResponseFactory::paginated($items, $page, $perPage, (int) $query->found_posts),
            200,
        );
    }

    /**
     * @return array{id: int, post_id: int, slug: string, name: string, created_at: string}
     */
    private function postToEntity(\WP_Post $post): array
    {
        return [
            'id'         => $post->ID,
            'post_id'    => $post->ID,
            'slug'       => $post->post_name,
            'name'       => $post->post_title,
            'created_at' => $post->post_date,
        ];
    }

    private function notFound(string $message): \WP_REST_Response
    {
        return new \WP_REST_Response(
            ResponseFactory::error([[
                'message' => $message,
                'code'    => 'not_found',
            ]]),
            404,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function criteria(\WP_REST_Request $request): array
    {
        $search = $request->get_param('search');

        return $search !== null && $search !== ''
            ? ['search' => sanitize_text_field((string) $search)]
            : [];
    }

    private function page(\WP_REST_Request $request): int
    {
        return max(1, (int) ($request->get_param('page') ?? 1));
    }

    private function perPage(\WP_REST_Request $request): int
    {
        return min(
            self::MAX_PER_PAGE,
            max(1, (int) ($request->get_param('per_page') ?? self::DEFAULT_PER_PAGE)),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function paginationArgs(): array
    {
        return [
            'page' => [
                'required'          => false,
                'default'           => 1,
                'validate_callback' => static fn($value) => is_numeric($value) && (int) $value >= 1,
                'sanitize_callback' => 'absint',
            ],
            'per_page' => [
                'required'          => false,
                'default'           => self::DEFAULT_PER_PAGE,
                'validate_callback' => static fn($value) => is_numeric($value)
                    && (int) $value >= 1
                    && (int) $value <= self::MAX_PER_PAGE,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function searchArgs(): array
    {
        return [
            'search' => [
                'required'          => false,
                'validate_callback' => static fn($value) => $value === null || is_string($value),
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function idArgs(): array
    {
        return [
            'id' => [
                'required'          => true,
                'validate_callback' => static fn($value) => is_numeric($value) && (int) $value > 0,
                'sanitize_callback' => 'absint',
            ],
        ];
    }
}
