<?php
declare(strict_types=1);

namespace Vinspe\Modules\Ads\Controllers;

use Vinspe\Modules\Ads\Models\AdPosition;
use Vinspe\Modules\Ads\Repositories\AdCampaignRepository;
use Vinspe\Modules\Ads\Repositories\AdCreativeRepository;

/**
 * Full CRUD admin controller for Ad Campaigns and Creatives.
 *
 * Pages registered:
 *   /wp-admin/admin.php?page=vinspe-ads            — Campaign list
 *   /wp-admin/admin.php?page=vinspe-ads&action=new — New campaign form
 *   /wp-admin/admin.php?page=vinspe-ads&action=edit&id=N — Edit campaign
 *   /wp-admin/admin.php?page=vinspe-creatives&campaign=N — Creatives list
 *   /wp-admin/admin.php?page=vinspe-creatives&action=new&campaign=N — New creative
 *   /wp-admin/admin.php?page=vinspe-creatives&action=edit&id=N — Edit creative
 */
final class AdCrudAdminController
{
    private const CAP        = 'manage_options';
    private const MENU_SLUG  = 'vinspe-ads';
    private const CREAT_SLUG = 'vinspe-creatives';

    public function __construct(
        private readonly AdCampaignRepository  $campaignRepo,
        private readonly AdCreativeRepository  $creativeRepo,
    ) {}

    public function register(): void
    {
        add_menu_page(
            page_title: 'Vinspe Ads',
            menu_title: 'Vinspe Ads',
            capability: self::CAP,
            menu_slug:  self::MENU_SLUG,
            callback:   [$this, 'renderCampaigns'],
            icon_url:   'dashicons-megaphone',
            position:   30,
        );

        add_submenu_page(
            parent_slug: self::MENU_SLUG,
            page_title:  'Campanhas',
            menu_title:  'Campanhas',
            capability:  self::CAP,
            menu_slug:   self::MENU_SLUG,
            callback:    [$this, 'renderCampaigns'],
        );

        add_submenu_page(
            parent_slug: self::MENU_SLUG,
            page_title:  'Peças (Creatives)',
            menu_title:  'Peças',
            capability:  self::CAP,
            menu_slug:   self::CREAT_SLUG,
            callback:    [$this, 'renderCreatives'],
        );

        // Handle form submissions
        add_action('admin_post_vinspe_save_campaign',  [$this, 'handleSaveCampaign']);
        add_action('admin_post_vinspe_delete_campaign',[$this, 'handleDeleteCampaign']);
        add_action('admin_post_vinspe_save_creative',  [$this, 'handleSaveCreative']);
        add_action('admin_post_vinspe_delete_creative',[$this, 'handleDeleteCreative']);
    }

    // ── Campaign pages ───────────────────────────────────────────────────────

    public function renderCampaigns(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);

        $action = sanitize_key($_GET['action'] ?? 'list');
        $id     = (int) ($_GET['id'] ?? 0);

        if ($action === 'edit' && $id > 0) {
            $campaign = $this->campaignRepo->findById($id);
            if (!$campaign) wp_die('Campanha não encontrada', 404);
            include get_template_directory() . '/templates/admin/ads/campaign-form.php';
            return;
        }

        if ($action === 'new') {
            $campaign = null;
            include get_template_directory() . '/templates/admin/ads/campaign-form.php';
            return;
        }

        // List all
        $campaigns = $this->campaignRepo->findAll();
        include get_template_directory() . '/templates/admin/ads/campaign-list.php';
    }

    public function handleSaveCampaign(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);
        check_admin_referer('vinspe_save_campaign');

        global $wpdb;
        $table = $wpdb->prefix . 'mv_ad_campaigns';

        $id         = (int) ($_POST['id'] ?? 0);
        $title      = sanitize_text_field($_POST['title'] ?? '');
        $advertiser = sanitize_text_field($_POST['advertiser'] ?? '');
        $startDate  = sanitize_text_field($_POST['start_date'] ?? '');
        $endDate    = sanitize_text_field($_POST['end_date'] ?? '');
        $status     = in_array($_POST['status'] ?? '', ['active','paused','ended'], true)
            ? sanitize_key($_POST['status'])
            : 'active';
        $budget     = isset($_POST['budget']) && $_POST['budget'] !== ''
            ? (float) $_POST['budget']
            : null;
        $notes      = sanitize_textarea_field($_POST['notes'] ?? '');

        if ($title === '' || $startDate === '' || $endDate === '') {
            wp_redirect(add_query_arg(['page' => self::MENU_SLUG, 'error' => 'missing_fields'], admin_url('admin.php')));
            exit;
        }

        $data   = compact('title','advertiser','status','notes');
        $data['start_date'] = $startDate;
        $data['end_date']   = $endDate;
        if ($budget !== null) $data['budget'] = $budget;

        if ($id > 0) {
            $wpdb->update($table, $data, ['id' => $id]);
        } else {
            $wpdb->insert($table, $data);
            $id = (int) $wpdb->insert_id;
        }

        wp_redirect(add_query_arg(['page' => self::MENU_SLUG, 'saved' => '1'], admin_url('admin.php')));
        exit;
    }

    public function handleDeleteCampaign(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);
        $id = (int) ($_POST['id'] ?? 0);
        check_admin_referer('vinspe_delete_campaign_' . $id);

        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'mv_ad_campaigns',  ['id' => $id]);
        $wpdb->delete($wpdb->prefix . 'mv_ad_creatives', ['campaign_id' => $id]);

        wp_redirect(add_query_arg(['page' => self::MENU_SLUG, 'deleted' => '1'], admin_url('admin.php')));
        exit;
    }

    // ── Creative pages ───────────────────────────────────────────────────────

    public function renderCreatives(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);

        $action     = sanitize_key($_GET['action'] ?? 'list');
        $id         = (int) ($_GET['id'] ?? 0);
        $campaignId = (int) ($_GET['campaign'] ?? 0);

        if ($action === 'edit' && $id > 0) {
            $creative = $this->creativeRepo->findById($id);
            if (!$creative) wp_die('Peça não encontrada', 404);
            $campaign = $this->campaignRepo->findById($creative->campaignId);
            include get_template_directory() . '/templates/admin/ads/creative-form.php';
            return;
        }

        if ($action === 'new') {
            $creative = null;
            $campaign = $campaignId > 0 ? $this->campaignRepo->findById($campaignId) : null;
            include get_template_directory() . '/templates/admin/ads/creative-form.php';
            return;
        }

        // List creatives — optionally filtered by campaign
        $creatives = $this->creativeRepo->findAll($campaignId ?: null);
        $campaigns = $this->campaignRepo->findAll();
        include get_template_directory() . '/templates/admin/ads/creative-list.php';
    }

    public function handleSaveCreative(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);
        check_admin_referer('vinspe_save_creative');

        global $wpdb;
        $table = $wpdb->prefix . 'mv_ad_creatives';

        $id           = (int) ($_POST['id'] ?? 0);
        $campaignId   = (int) ($_POST['campaign_id'] ?? 0);
        $title        = sanitize_text_field($_POST['title'] ?? '');
        $position     = sanitize_key($_POST['position'] ?? 'sidebar');
        $creativeType = in_array($_POST['creative_type'] ?? '', ['image','html','video'], true)
            ? sanitize_key($_POST['creative_type'])
            : 'image';
        $content        = sanitize_text_field($_POST['content'] ?? '');
        $destUrl        = esc_url_raw($_POST['destination_url'] ?? '');
        $videoUrl       = esc_url_raw($_POST['video_url'] ?? '');
        $skipAfter      = max(0, (int) ($_POST['skip_after_seconds'] ?? 5));
        $impressionLim  = isset($_POST['impression_limit']) && $_POST['impression_limit'] !== ''
            ? (int) $_POST['impression_limit']
            : null;
        $clickLim       = isset($_POST['click_limit']) && $_POST['click_limit'] !== ''
            ? (int) $_POST['click_limit']
            : null;
        $status         = in_array($_POST['status'] ?? '', ['active','paused'], true)
            ? sanitize_key($_POST['status'])
            : 'active';

        // Validate position is a known enum
        $validPositions = array_map(fn (AdPosition $p) => $p->value, AdPosition::cases());
        if (!in_array($position, $validPositions, true)) {
            $position = 'sidebar';
        }

        $data = [
            'campaign_id'        => $campaignId,
            'title'              => $title,
            'position'           => $position,
            'creative_type'      => $creativeType,
            'content'            => $content,
            'destination_url'    => $destUrl,
            'video_url'          => $videoUrl,
            'skip_after_seconds' => $skipAfter,
            'status'             => $status,
        ];
        if ($impressionLim !== null) $data['impression_limit'] = $impressionLim;
        if ($clickLim !== null)      $data['click_limit']      = $clickLim;

        if ($id > 0) {
            $wpdb->update($table, $data, ['id' => $id]);
        } else {
            $wpdb->insert($table, $data);
        }

        $redirect = add_query_arg(
            ['page' => self::CREAT_SLUG, 'campaign' => $campaignId, 'saved' => '1'],
            admin_url('admin.php')
        );
        wp_redirect($redirect);
        exit;
    }

    public function handleDeleteCreative(): void
    {
        if (!current_user_can(self::CAP)) wp_die('Access denied', 403);
        $id = (int) ($_POST['id'] ?? 0);
        check_admin_referer('vinspe_delete_creative_' . $id);

        global $wpdb;
        $creative = $this->creativeRepo->findById($id);
        $campId   = $creative?->campaignId ?? 0;
        $wpdb->delete($wpdb->prefix . 'mv_ad_creatives', ['id' => $id]);

        wp_redirect(add_query_arg(['page' => self::CREAT_SLUG, 'campaign' => $campId, 'deleted' => '1'], admin_url('admin.php')));
        exit;
    }
}
