<?php

declare(strict_types=1);

namespace Vinspe\Modules\Content;

use Vinspe\Container;
use Vinspe\Modules\Content\Repositories\ArtistRepository;
use Vinspe\Modules\Content\Repositories\CountryRepository;
use Vinspe\Modules\Content\Repositories\DirectorRepository;
use Vinspe\Modules\Content\Repositories\MusicVideoRepository;
use Vinspe\Modules\Content\Repositories\RelationshipRepository;
use Vinspe\Modules\Content\Services\MusicVideoService;

/**
 * Content module bootstrap.
 *
 * Registers CPTs (music_video, mv_artist, mv_director, mv_studio),
 * taxonomies (mv_genre, mv_tag) and rewrite rules.
 *
 * Requirement 1.1  — Music_Videos stored as CPT.
 * Requirement 1.2  — Artists, Directors and Studios as independent CPTs with unique slugs.
 * Requirement 1.6  — Genres stored as hierarchical WordPress taxonomy.
 * Requirement 1.7  — Tags stored as flat WordPress taxonomy.
 * Requirement 13.4 — CPTs, taxonomies and hooks registered in Bootstrap, not in Services.
 */
final class Bootstrap
{
    public function __construct(
        private readonly Container $container,
    ) {}

    /**
     * Bind services and repositories into the container.
     * Called before WordPress fires the 'init' action.
     */
    public function register(): void
    {
        $this->container->singleton(
            MusicVideoRepository::class,
            static fn(Container $c): MusicVideoRepository => new MusicVideoRepository(
                $GLOBALS['wpdb'],
                $c->make(\Vinspe\Support\CacheManager::class),
            ),
        );

        $this->container->singleton(
            ArtistRepository::class,
            static fn(Container $c): ArtistRepository => new ArtistRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            DirectorRepository::class,
            static fn(Container $c): DirectorRepository => new DirectorRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            CountryRepository::class,
            static fn(Container $c): CountryRepository => new CountryRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            RelationshipRepository::class,
            static fn(Container $c): RelationshipRepository => new RelationshipRepository($GLOBALS['wpdb']),
        );

        $this->container->singleton(
            MusicVideoService::class,
            static fn(Container $c): MusicVideoService => new MusicVideoService(
                $c->make(MusicVideoRepository::class),
                $c->make(RelationshipRepository::class),
                $c->make(\Vinspe\Support\CacheManager::class),
                $c->make(\Vinspe\Support\AuditLogger::class),
            ),
        );
    }

    /**
     * Register WordPress hooks, CPTs and taxonomies.
     * Called inside the 'init' action (or directly when already in 'init').
     */
    public function boot(): void
    {
        add_action('init', [$this, 'registerPostTypes']);
        add_action('init', [$this, 'registerTaxonomies']);
    }

    /**
     * Register all Custom Post Types for the Content module.
     *
     * Slugs:
     *   music_video  → public URL: /videoclipe/{slug}
     *   mv_artist    → public URL: /artista/{slug}
     *   mv_director  → public URL: /diretor/{slug}
     *   mv_studio    → public URL: /produtora/{slug}
     *
     * Requirement 1.1, 1.2, 13.4
     */
    public function registerPostTypes(): void
    {
        // ── music_video ──────────────────────────────────────────────────────
        register_post_type('music_video', [
            'labels'              => [
                'name'               => _x('Videoclipes', 'post type general name', 'vinspe'),
                'singular_name'      => _x('Videoclipe', 'post type singular name', 'vinspe'),
                'add_new'            => __('Adicionar Novo', 'vinspe'),
                'add_new_item'       => __('Adicionar Novo Videoclipe', 'vinspe'),
                'edit_item'          => __('Editar Videoclipe', 'vinspe'),
                'new_item'           => __('Novo Videoclipe', 'vinspe'),
                'view_item'          => __('Ver Videoclipe', 'vinspe'),
                'search_items'       => __('Buscar Videoclipes', 'vinspe'),
                'not_found'          => __('Nenhum videoclipe encontrado.', 'vinspe'),
                'not_found_in_trash' => __('Nenhum videoclipe na lixeira.', 'vinspe'),
                'menu_name'          => __('Videoclipes', 'vinspe'),
            ],
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true,
            'query_var'           => true,
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 5,
            'menu_icon'           => 'dashicons-video-alt3',
            'supports'            => ['title', 'editor', 'thumbnail', 'custom-fields'],
            'rewrite'             => [
                'slug'       => 'videoclipe',
                'with_front' => false,
                'feeds'      => false,
                'pages'      => true,
            ],
        ]);

        // ── mv_artist ────────────────────────────────────────────────────────
        register_post_type('mv_artist', [
            'labels'              => [
                'name'               => _x('Artistas', 'post type general name', 'vinspe'),
                'singular_name'      => _x('Artista', 'post type singular name', 'vinspe'),
                'add_new'            => __('Adicionar Novo', 'vinspe'),
                'add_new_item'       => __('Adicionar Novo Artista', 'vinspe'),
                'edit_item'          => __('Editar Artista', 'vinspe'),
                'new_item'           => __('Novo Artista', 'vinspe'),
                'view_item'          => __('Ver Artista', 'vinspe'),
                'search_items'       => __('Buscar Artistas', 'vinspe'),
                'not_found'          => __('Nenhum artista encontrado.', 'vinspe'),
                'not_found_in_trash' => __('Nenhum artista na lixeira.', 'vinspe'),
                'menu_name'          => __('Artistas', 'vinspe'),
            ],
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true,
            'query_var'           => true,
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 6,
            'menu_icon'           => 'dashicons-groups',
            'supports'            => ['title', 'editor', 'thumbnail', 'custom-fields'],
            'rewrite'             => [
                'slug'       => 'artista',
                'with_front' => false,
                'feeds'      => false,
                'pages'      => true,
            ],
        ]);

        // ── mv_director ──────────────────────────────────────────────────────
        register_post_type('mv_director', [
            'labels'              => [
                'name'               => _x('Diretores', 'post type general name', 'vinspe'),
                'singular_name'      => _x('Diretor', 'post type singular name', 'vinspe'),
                'add_new'            => __('Adicionar Novo', 'vinspe'),
                'add_new_item'       => __('Adicionar Novo Diretor', 'vinspe'),
                'edit_item'          => __('Editar Diretor', 'vinspe'),
                'new_item'           => __('Novo Diretor', 'vinspe'),
                'view_item'          => __('Ver Diretor', 'vinspe'),
                'search_items'       => __('Buscar Diretores', 'vinspe'),
                'not_found'          => __('Nenhum diretor encontrado.', 'vinspe'),
                'not_found_in_trash' => __('Nenhum diretor na lixeira.', 'vinspe'),
                'menu_name'          => __('Diretores', 'vinspe'),
            ],
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true,
            'query_var'           => true,
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 7,
            'menu_icon'           => 'dashicons-camera',
            'supports'            => ['title', 'editor', 'thumbnail', 'custom-fields'],
            'rewrite'             => [
                'slug'       => 'diretor',
                'with_front' => false,
                'feeds'      => false,
                'pages'      => true,
            ],
        ]);

        // ── mv_studio ────────────────────────────────────────────────────────
        register_post_type('mv_studio', [
            'labels'              => [
                'name'               => _x('Produtoras', 'post type general name', 'vinspe'),
                'singular_name'      => _x('Produtora', 'post type singular name', 'vinspe'),
                'add_new'            => __('Adicionar Novo', 'vinspe'),
                'add_new_item'       => __('Adicionar Nova Produtora', 'vinspe'),
                'edit_item'          => __('Editar Produtora', 'vinspe'),
                'new_item'           => __('Nova Produtora', 'vinspe'),
                'view_item'          => __('Ver Produtora', 'vinspe'),
                'search_items'       => __('Buscar Produtoras', 'vinspe'),
                'not_found'          => __('Nenhuma produtora encontrada.', 'vinspe'),
                'not_found_in_trash' => __('Nenhuma produtora na lixeira.', 'vinspe'),
                'menu_name'          => __('Produtoras', 'vinspe'),
            ],
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true,
            'query_var'           => true,
            'capability_type'     => 'post',
            'has_archive'         => true,
            'hierarchical'        => false,
            'menu_position'       => 8,
            'menu_icon'           => 'dashicons-building',
            'supports'            => ['title', 'editor', 'thumbnail', 'custom-fields'],
            'rewrite'             => [
                'slug'       => 'produtora',
                'with_front' => false,
                'feeds'      => false,
                'pages'      => true,
            ],
        ]);
    }

    /**
     * Register taxonomies for the Content module.
     *
     * mv_genre — hierarchical (like categories), associated with music_video.
     * mv_tag   — flat (like post tags), associated with music_video.
     *
     * Requirement 1.6, 1.7, 13.4
     */
    public function registerTaxonomies(): void
    {
        // ── mv_genre (hierarchical) ──────────────────────────────────────────
        register_taxonomy('mv_genre', ['music_video'], [
            'labels'            => [
                'name'              => _x('Gêneros', 'taxonomy general name', 'vinspe'),
                'singular_name'     => _x('Gênero', 'taxonomy singular name', 'vinspe'),
                'search_items'      => __('Buscar Gêneros', 'vinspe'),
                'all_items'         => __('Todos os Gêneros', 'vinspe'),
                'parent_item'       => __('Gênero Pai', 'vinspe'),
                'parent_item_colon' => __('Gênero Pai:', 'vinspe'),
                'edit_item'         => __('Editar Gênero', 'vinspe'),
                'update_item'       => __('Atualizar Gênero', 'vinspe'),
                'add_new_item'      => __('Adicionar Novo Gênero', 'vinspe'),
                'new_item_name'     => __('Nome do Novo Gênero', 'vinspe'),
                'menu_name'         => __('Gêneros', 'vinspe'),
            ],
            'hierarchical'      => true,
            'public'            => true,
            'publicly_queryable' => true,
            'show_ui'           => true,
            'show_in_menu'      => true,
            'show_in_rest'      => true,
            'show_tagcloud'     => false,
            'show_admin_column' => true,
            'query_var'         => true,
            'rewrite'           => [
                'slug'         => 'genero',
                'with_front'   => false,
                'hierarchical' => true,
            ],
        ]);

        // ── mv_tag (non-hierarchical) ────────────────────────────────────────
        register_taxonomy('mv_tag', ['music_video'], [
            'labels'            => [
                'name'          => _x('Tags', 'taxonomy general name', 'vinspe'),
                'singular_name' => _x('Tag', 'taxonomy singular name', 'vinspe'),
                'search_items'  => __('Buscar Tags', 'vinspe'),
                'all_items'     => __('Todas as Tags', 'vinspe'),
                'edit_item'     => __('Editar Tag', 'vinspe'),
                'update_item'   => __('Atualizar Tag', 'vinspe'),
                'add_new_item'  => __('Adicionar Nova Tag', 'vinspe'),
                'new_item_name' => __('Nome da Nova Tag', 'vinspe'),
                'menu_name'     => __('Tags', 'vinspe'),
            ],
            'hierarchical'      => false,
            'public'            => true,
            'publicly_queryable' => true,
            'show_ui'           => true,
            'show_in_menu'      => true,
            'show_in_rest'      => true,
            'show_tagcloud'     => true,
            'show_admin_column' => true,
            'query_var'         => true,
            'rewrite'           => [
                'slug'       => 'mv-tag',
                'with_front' => false,
            ],
        ]);
    }
}
