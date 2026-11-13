<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

defined( 'ABSPATH' ) || exit;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Classes\Admin_Pages\Settings_Page;
use AdTribes\PFP\Factories\Vite_App;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Traits\Singleton_Trait;

/**
 * AI / MCP settings tab.
 *
 * The tab promotes StoreAgent, which serves the AdTribes abilities over MCP, and lets the store owner
 * allow or block every AdTribes write ability in StoreAgent's MCP allowlist at once.
 *
 * Every StoreAgent symbol used here is internal to StoreAgent (there is no public API for MCP settings),
 * so each call is guarded and the tab shows the "Update StoreAgent" state when one is missing.
 *
 * @since 13.5.9
 */
class AI_MCP extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Settings tab slug.
     *
     * @since 13.5.9
     * @var string
     */
    const TAB_SLUG = 'ai_mcp';

    /**
     * Ability name prefix shared by Product Feed Pro and Product Feed Elite.
     *
     * @since 13.5.9
     * @var string
     */
    const ABILITY_PREFIX = Abilities::CATEGORY . '/';

    /**
     * StoreAgent plugin slug on WordPress.org.
     *
     * @since 13.5.9
     * @var string
     */
    const STOREAGENT_SLUG = 'storeagent-ai-for-woocommerce';

    /**
     * StoreAgent plugin basename. Must match the StoreAgent entry in Plugin_Installer::$allowed_plugins.
     *
     * @since 13.5.9
     * @var string
     */
    const STOREAGENT_BASENAME = 'storeagent-ai-for-woocommerce/storeagent-ai-for-woocommerce.php';

    /**
     * Fallback for StoreAgent's MCP allowlist size limit (StoreAgent 1.1.9 `MCP::MAX_ALLOWLIST_ENTRIES`).
     *
     * @since 13.5.9
     * @var int
     */
    const DEFAULT_ALLOWLIST_LIMIT = 200;

    /**
     * StoreAgent state: plugin files are not present.
     *
     * @since 13.5.9
     * @var string
     */
    const STATE_NOT_INSTALLED = 'not_installed';

    /**
     * StoreAgent state: installed but not active.
     *
     * @since 13.5.9
     * @var string
     */
    const STATE_INACTIVE = 'inactive';

    /**
     * StoreAgent state: active, but older than the first release with MCP (1.1.9).
     *
     * @since 13.5.9
     * @var string
     */
    const STATE_OUTDATED = 'outdated';

    /**
     * StoreAgent state: active with MCP support, but not connected or MCP is off.
     *
     * @since 13.5.9
     * @var string
     */
    const STATE_SETUP = 'setup';

    /**
     * StoreAgent state: MCP is serving this store.
     *
     * @since 13.5.9
     * @var string
     */
    const STATE_READY = 'ready';

    /**
     * Memoised result of {@see self::has_mcp_api()}. Null until first evaluated.
     *
     * @since 13.5.9
     * @var bool|null
     */
    private $has_mcp_api = null;

    /*
    |--------------------------------------------------------------------------
    | Settings tab
    |--------------------------------------------------------------------------
     */

    /**
     * Add the AI / MCP tab after the General tab.
     *
     * @since 13.5.9
     *
     * @param array $tabs Settings tabs.
     * @return array Settings tabs.
     */
    public function add_tab( $tabs ) {
        array_splice(
            $tabs,
            1,
            0,
            array(
                array(
                    'slug'        => self::TAB_SLUG,
                    'label'       => __( 'AI / MCP', 'woo-product-feed-pro' ),
                    'header_text' => __( 'Plugin settings', 'woo-product-feed-pro' ),
                    'icon'        => 'adt-tw-icon-[lucide--sparkles]',
                    'badge'       => __( 'New', 'woo-product-feed-pro' ),
                ),
            )
        );

        return $tabs;
    }

    /**
     * Render the AI / MCP tab content.
     *
     * @since 13.5.9
     *
     * @param string $active_tab The active settings tab.
     */
    public function render_tab( $active_tab ) {
        if ( self::TAB_SLUG !== $active_tab ) {
            return;
        }

        Helper::locate_admin_template( 'settings/ai-mcp-tab.php', true, true, array( 'panel' => $this->get_panel_data() ) );
    }

    /**
     * Enqueue the AI / MCP tab script on the settings page.
     *
     * @since 13.5.9
     *
     * @param string $hook_suffix The current admin page hook suffix.
     */
    public function enqueue_scripts( $hook_suffix ) {
        if ( false === strpos( $hook_suffix, Settings_Page::MENU_SLUG ) || self::TAB_SLUG !== Settings_Page::instance()->active_tab ) {
            return;
        }

        $app = new Vite_App(
            'adt-ai-mcp-settings-script',
            'src/vanilla/ai-mcp-settings/index.ts',
            array( 'jquery', 'wp-i18n', 'wp-api-fetch' ),
            array(
                'pluginSlug'   => self::STOREAGENT_SLUG,
                'installNonce' => current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' ) ? wp_create_nonce( 'adt_install_plugin' ) : '',
                'writePath'    => '/adtribes/v1/ai-mcp/write-access',
            ),
            'adtAiMcp'
        );
        $app->enqueue();
    }

    /**
     * Build the data the AI / MCP tab renders.
     *
     * @since 13.5.9
     *
     * @return array Panel data.
     */
    public function get_panel_data() {
        $state          = $this->get_storeagent_state();
        $can_activate   = current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
        $can_install    = $can_activate && wp_is_file_mod_allowed( 'adt_install_plugin' );
        $write_names    = $this->get_write_abilities();
        $allowed_writes = array_intersect( $write_names, $this->get_allowlist() );
        $has_endpoint   = in_array( $state, array( self::STATE_SETUP, self::STATE_READY ), true );
        $is_connected   = $has_endpoint && \SAAI\Helpers\Connect::is_connected();
        $version        = defined( 'SAAI_VERSION' ) ? SAAI_VERSION : '';

        switch ( $state ) {
            case self::STATE_NOT_INSTALLED:
                $cta = $can_install
                    ? array(
                        'action' => 'install',
                        'label'  => __( 'Install StoreAgent Free', 'woo-product-feed-pro' ),
                        'note'   => __( 'Free on WordPress.org. Takes about a minute to set up.', 'woo-product-feed-pro' ),
                    )
                    : array(
                        'action' => 'link',
                        'label'  => __( 'Get StoreAgent on WordPress.org', 'woo-product-feed-pro' ),
                        'url'    => $this->get_wporg_url(),
                        'note'   => __( 'Your site does not allow plugin installs from the dashboard.', 'woo-product-feed-pro' ),
                    );
                break;

            case self::STATE_INACTIVE:
                $cta = $can_activate
                    ? array(
                        'action' => 'activate',
                        'label'  => __( 'Activate StoreAgent', 'woo-product-feed-pro' ),
                        'note'   => __( 'StoreAgent is installed but not active.', 'woo-product-feed-pro' ),
                    )
                    : array(
                        'action' => 'none',
                        'label'  => '',
                        'note'   => __( 'StoreAgent is installed but not active. Ask a site administrator to activate it.', 'woo-product-feed-pro' ),
                    );

                // The install AJAX needs install_plugins, which core denies with DISALLOW_FILE_MODS and on multisite
                // subsites. A user who can still activate plugins gets the core activation link instead.
                if ( ! $can_activate && current_user_can( 'activate_plugin', self::STOREAGENT_BASENAME ) ) {
                    $cta = array(
                        'action' => 'link',
                        'label'  => __( 'Activate StoreAgent', 'woo-product-feed-pro' ),
                        'url'    => wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::STOREAGENT_BASENAME ) ), 'activate-plugin_' . self::STOREAGENT_BASENAME ),
                        'note'   => __( 'StoreAgent is installed but not active.', 'woo-product-feed-pro' ),
                    );
                }
                break;

            case self::STATE_OUTDATED:
                $cta = array(
                    'action' => 'link',
                    'label'  => __( 'Update StoreAgent', 'woo-product-feed-pro' ),
                    'url'    => admin_url( 'plugins.php' ),
                    // A 1.1.9+ version that fails the API check has renamed an internal symbol, so make no version claim.
                    'note'   => '' !== $version && version_compare( $version, '1.1.9', '<' )
                        /* translators: %s: StoreAgent version number. */
                        ? sprintf( __( 'StoreAgent %s is active. MCP needs StoreAgent 1.1.9 or later.', 'woo-product-feed-pro' ), $version )
                        : __( 'This StoreAgent version does not work with the Product Feed Pro AI / MCP settings. Update StoreAgent to the latest version.', 'woo-product-feed-pro' ),
                );
                break;

            case self::STATE_SETUP:
                $cta = array(
                    'action' => 'link',
                    'label'  => __( 'Set Up StoreAgent MCP', 'woo-product-feed-pro' ),
                    // The account connection happens on the StoreAgent dashboard, so send unconnected stores there first.
                    'url'    => $is_connected ? admin_url( 'admin.php?page=storeagent-settings&tab=mcp&subtab=general' ) : admin_url( 'admin.php?page=storeagent-dashboard' ),
                    'note'   => $is_connected
                        /* translators: %s: StoreAgent version number. */
                        ? sprintf( __( 'StoreAgent %s is active. Turn on MCP to finish setup.', 'woo-product-feed-pro' ), $version )
                        /* translators: %s: StoreAgent version number. */
                        : sprintf( __( 'StoreAgent %s is active. Connect your StoreAgent account and turn on MCP to finish setup.', 'woo-product-feed-pro' ), $version ),
                );
                break;

            default:
                $cta = array(
                    'action' => 'link',
                    'label'  => __( 'Manage StoreAgent Connection', 'woo-product-feed-pro' ),
                    'url'    => admin_url( 'admin.php?page=storeagent-settings&tab=mcp&subtab=connections' ),
                    /* translators: %s: StoreAgent version number. */
                    'note'   => sprintf( __( 'StoreAgent %s is active. AI can only make changes through MCP connections you approve with read and write access.', 'woo-product-feed-pro' ), $version ),
                );
                break;
        }

        return array(
            'cta'           => $cta,
            'wporg_url'     => $this->get_wporg_url(),
            'write_access'  => array(
                // The page capability is filterable, so also check the capability the REST route needs.
                'available' => $is_connected && ! empty( $write_names ) && current_user_can( 'manage_woocommerce' ),
                // On WordPress < 6.9, AdTribes abilities register only when another plugin loads the Abilities API
                // before PFP boots. Without them there is nothing to allow.
                'note'      => $is_connected && empty( $write_names ) && version_compare( get_bloginfo( 'version' ), '6.9', '<' )
                    ? __( 'Product Feed Pro AI abilities need WordPress 6.9 or later.', 'woo-product-feed-pro' )
                    : '',
                'enabled'   => ! empty( $write_names ) && count( $allowed_writes ) === count( $write_names ),
                'allowed'   => count( $allowed_writes ),
                'total'     => count( $write_names ),
            ),
            'endpoint'      => array(
                'available' => self::STATE_READY === $state,
                'url'       => $has_endpoint
                    ? \SAAI\Helpers\MCP_Gateway_Client::get_endpoint_url()
                    : 'https://api.storeagent.ai/mcp/' . wp_parse_url( home_url(), PHP_URL_HOST ),
                'help'      => self::STATE_READY === $state
                    ? __( 'Paste this into any MCP client to connect it to your store.', 'woo-product-feed-pro' )
                    : ( $has_endpoint
                        ? __( 'This is your store\'s endpoint. It works in MCP clients once you connect StoreAgent and turn on MCP.', 'woo-product-feed-pro' )
                        : __( 'Available once StoreAgent 1.1.9 or later is installed and active.', 'woo-product-feed-pro' ) ),
            ),
            'clients'       => array(
                array(
                    'name'  => 'Claude',
                    'image' => ADT_PFP_IMAGES_URL . 'ai-clients/claude.svg',
                    'dark'  => false,
                ),
                array(
                    'name'  => 'ChatGPT',
                    'image' => ADT_PFP_IMAGES_URL . 'ai-clients/openai-chatgpt.svg',
                    'dark'  => false,
                ),
                array(
                    'name'  => 'Cursor',
                    'image' => ADT_PFP_IMAGES_URL . 'ai-clients/cursor.svg',
                    'dark'  => true,
                ),
            ),
            'categories'    => array(
                'launch'    => __( 'Launch', 'woo-product-feed-pro' ),
                'fix'       => __( 'Fix', 'woo-product-feed-pro' ),
                'optimise'  => __( 'Optimise', 'woo-product-feed-pro' ),
                'campaigns' => __( 'Campaigns', 'woo-product-feed-pro' ),
                'report'    => __( 'Report', 'woo-product-feed-pro' ),
            ),
            'recipes'       => $this->get_recipes(),
            'abilities_url' => Helper::get_utm_url( 'knowledge-base/ai-abilities', 'pfp', 'settings', 'aimcpabilitiesdocs' ),
        );
    }

    /**
     * Get the example prompts, with a lock label for each prompt that needs Elite or an administrator.
     *
     * @since 13.5.9
     *
     * @return array[] Prompt cards.
     */
    private function get_recipes() {
        $recipes = array(
            array(
                'category' => 'launch',
                'icon'     => 'adt-tw-icon-[lucide--rocket]',
                'title'    => __( 'Launch On A New Channel', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Create a Google Shopping XML feed for Australia, map the required fields to my product data, and tell me what\'s still missing.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-channels', 'create-feed', 'set-field-mapping', 'get-feed-validation' ),
            ),
            array(
                'category' => 'launch',
                'icon'     => 'adt-tw-icon-[lucide--globe]',
                'title'    => __( 'Go International', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Clone my US Google Shopping feed for Canada and the UK, then regenerate both.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-feeds', 'clone-feed', 'regenerate-feed' ),
            ),
            array(
                'category' => 'fix',
                'icon'     => 'adt-tw-icon-[lucide--search]',
                'title'    => __( 'Where\'s My Product?', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Why isn\'t the Blue Linen Shirt showing up in my Meta catalog feed?', 'woo-product-feed-pro' ),
                'steps'    => array( 'get-feed', 'get-excluded-products', 'get-feed-stats' ),
            ),
            array(
                'category' => 'fix',
                'icon'     => 'adt-tw-icon-[lucide--circle-check]',
                'title'    => __( 'Pre-Flight Check', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Check every active feed for missing required fields and tell me which ones Merchant Center will reject.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-feeds', 'get-feed-validation' ),
            ),
            array(
                'category' => 'optimise',
                'icon'     => 'adt-tw-icon-[lucide--list-tree]',
                'title'    => __( 'Map My Categories', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Match each of my store categories to the best Google product category and apply the mapping to my Google feed.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-google-taxonomy', 'set-category-mapping' ),
            ),
            array(
                'category' => 'optimise',
                'icon'     => 'adt-tw-icon-[lucide--filter]',
                'title'    => __( 'Only Send Winners', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Remove out-of-stock products and anything under $5 from my Google Shopping feed.', 'woo-product-feed-pro' ),
                'steps'    => array( 'add-filter-rule', 'regenerate-feed' ),
            ),
            array(
                'category' => 'campaigns',
                'icon'     => 'adt-tw-icon-[lucide--tag]',
                'title'    => __( 'Black Friday Tagging', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Add utm_campaign=black-friday to every Meta and TikTok feed so I can track the sale in Analytics.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-feeds', 'bulk-update-feeds' ),
            ),
            array(
                'category' => 'campaigns',
                'icon'     => 'adt-tw-icon-[lucide--pause]',
                'title'    => __( 'Stocktake Weekend', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Pause all feed refreshes while we do our stocktake this weekend, then tell me which feeds to switch back on Monday.', 'woo-product-feed-pro' ),
                'steps'    => array( 'list-feeds', 'pause-feed-schedule' ),
            ),
            array(
                'category' => 'campaigns',
                'icon'     => 'adt-tw-icon-[lucide--timer]',
                'title'    => __( 'Hourly Price Updates', 'woo-product-feed-pro' ),
                'prompt'   => __( 'During the sale, refresh my Google Shopping feed every 4 hours so prices stay accurate.', 'woo-product-feed-pro' ),
                'steps'    => array( 'set-feed-schedule' ),
                // Custom refresh intervals need Elite.
                'needs'    => Helper::has_paid_plugin_active() ? '' : __( 'Needs Elite', 'woo-product-feed-pro' ),
            ),
            array(
                'category' => 'report',
                'icon'     => 'adt-tw-icon-[lucide--chart-area]',
                'title'    => __( 'Channel Report', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Summarise my Google Shopping feeds: product counts, file sizes, and when each one last refreshed.', 'woo-product-feed-pro' ),
                'steps'    => array( 'get-channel-summary', 'get-feed-stats' ),
            ),
            array(
                'category' => 'report',
                'icon'     => 'adt-tw-icon-[lucide--radar]',
                'title'    => __( 'Tracking Audit', 'woo-product-feed-pro' ),
                'prompt'   => __( 'Is my Facebook Pixel and Google Ads remarketing set up correctly? Switch on anything that\'s off.', 'woo-product-feed-pro' ),
                'steps'    => array( 'get-tracking-status', 'set-facebook-pixel', 'set-google-tracking' ),
                // The tracking write abilities use Abilities::can_manage_settings().
                'needs'    => __( 'Admin only', 'woo-product-feed-pro' ),
            ),
        );

        return array_map(
            function ( $recipe ) {
                return wp_parse_args( $recipe, array( 'needs' => '' ) );
            },
            $recipes
        );
    }

    /*
    |--------------------------------------------------------------------------
    | StoreAgent helpers
    |--------------------------------------------------------------------------
     */

    /**
     * Get the StoreAgent state.
     *
     * @since 13.5.9
     *
     * @return string One of the STATE_* constants.
     */
    private function get_storeagent_state() {
        if ( ! Helper::is_plugin_active( self::STOREAGENT_BASENAME ) ) {
            return Helper::is_plugin_installed( self::STOREAGENT_BASENAME ) ? self::STATE_INACTIVE : self::STATE_NOT_INSTALLED;
        }

        if ( ! $this->has_mcp_api() ) {
            return self::STATE_OUTDATED;
        }

        return \SAAI\Helpers\MCP::is_available() ? self::STATE_READY : self::STATE_SETUP;
    }

    /**
     * Whether the active StoreAgent has every MCP helper this tab calls.
     *
     * @since 13.5.9
     *
     * @return bool True if every helper exists, false otherwise.
     */
    private function has_mcp_api() {
        if ( null !== $this->has_mcp_api ) {
            return $this->has_mcp_api;
        }

        $this->has_mcp_api = class_exists( '\SAAI\Helpers\MCP' )
            && class_exists( '\SAAI\Helpers\Connect' )
            && class_exists( '\SAAI\Helpers\MCP_Gateway_Client' )
            && class_exists( '\SAAI\Classes\MCP\Mcp_Gateway_Sync' )
            && method_exists( '\SAAI\Helpers\MCP', 'get_settings' )
            && method_exists( '\SAAI\Helpers\MCP', 'update_settings' )
            && method_exists( '\SAAI\Helpers\MCP', 'classify_ability' )
            && method_exists( '\SAAI\Helpers\MCP', 'is_available' )
            && method_exists( '\SAAI\Helpers\MCP', 'is_enabled' )
            && method_exists( '\SAAI\Helpers\Connect', 'is_connected' )
            && method_exists( '\SAAI\Helpers\MCP_Gateway_Client', 'get_endpoint_url' )
            && method_exists( '\SAAI\Classes\MCP\Mcp_Gateway_Sync', 'instance' )
            && method_exists( '\SAAI\Classes\MCP\Mcp_Gateway_Sync', 'sync' )
            && defined( '\SAAI\Helpers\MCP::CLASS_WRITE' );

        return $this->has_mcp_api;
    }

    /**
     * Get the names of every registered AdTribes ability that StoreAgent treats as a write.
     *
     * @since 13.5.9
     *
     * @return string[] Ability names.
     */
    private function get_write_abilities() {
        if ( ! $this->has_mcp_api() || ! function_exists( 'wp_get_abilities' ) ) {
            return array();
        }

        $names = array();

        foreach ( wp_get_abilities() as $ability ) {
            $name = $ability->get_name();

            if ( 0 === strpos( $name, self::ABILITY_PREFIX ) && \SAAI\Helpers\MCP::CLASS_WRITE === \SAAI\Helpers\MCP::classify_ability( $ability ) ) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Get StoreAgent's MCP write allowlist.
     *
     * @since 13.5.9
     *
     * @return string[] Allowed ability names.
     */
    private function get_allowlist() {
        if ( ! $this->has_mcp_api() ) {
            return array();
        }

        $settings = \SAAI\Helpers\MCP::get_settings();

        return isset( $settings['allowlist'] ) && is_array( $settings['allowlist'] ) ? $settings['allowlist'] : array();
    }

    /**
     * Get the StoreAgent WordPress.org URL.
     *
     * @since 13.5.9
     *
     * @return string WordPress.org plugin URL.
     */
    private function get_wporg_url() {
        return 'https://wordpress.org/plugins/' . self::STOREAGENT_SLUG . '/';
    }

    /*
    |--------------------------------------------------------------------------
    | REST API
    |--------------------------------------------------------------------------
     */

    /**
     * Register the write access REST route.
     *
     * @since 13.5.9
     */
    public function register_routes() {
        register_rest_route(
            'adtribes/v1',
            '/ai-mcp/write-access',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'permission_callback' => array( $this, 'write_access_permissions_check' ),
                'callback'            => array( $this, 'update_write_access' ),
                'args'                => array(
                    'enabled' => array(
                        'type'     => 'boolean',
                        'required' => true,
                    ),
                ),
            )
        );
    }

    /**
     * Check if the current user can change the MCP write access.
     *
     * Uses the same capability as StoreAgent's own MCP settings route.
     *
     * @since 13.5.9
     *
     * @return true|\WP_Error True if allowed, WP_Error otherwise.
     */
    public function write_access_permissions_check() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return new \WP_Error( 'rest_forbidden_context', __( 'Sorry, you are not allowed to change the AI write access.', 'woo-product-feed-pro' ), array( 'status' => rest_authorization_required_code() ) );
        }

        return true;
    }

    /**
     * Allow or block every AdTribes write ability in StoreAgent's MCP allowlist.
     *
     * Saves the allowlist, then syncs the gateway. This is the same sequence as StoreAgent's own settings
     * save route. Other allowlist entries, `enabled` and `read_denylist` are never changed.
     *
     * @since 13.5.9
     *
     * @param \WP_REST_Request $request Full details about the request.
     * @return \WP_REST_Response|\WP_Error Response object on success, WP_Error on failure.
     */
    public function update_write_access( $request ) {
        if ( ! Helper::is_plugin_active( self::STOREAGENT_BASENAME ) || ! $this->has_mcp_api() || ! \SAAI\Helpers\Connect::is_connected() ) {
            return new \WP_Error( 'adt_storeagent_not_connected', __( 'Connect StoreAgent 1.1.9 or later first.', 'woo-product-feed-pro' ), array( 'status' => 400 ) );
        }

        $error       = new \WP_Error( 'adt_ai_mcp_write_access_failed', __( 'The AI write access could not be changed. Please try again.', 'woo-product-feed-pro' ), array( 'status' => 500 ) );
        $enable      = (bool) $request->get_param( 'enabled' );
        $write_names = $this->get_write_abilities();
        $allowlist   = $this->get_allowlist();

        if ( $enable && empty( $write_names ) ) {
            return $error;
        }

        // Disabling removes every AdTribes entry, including Elite ones while Elite is inactive, so reactivating
        // Elite does not silently re-allow its writes. Read abilities never use the allowlist, so removing by
        // prefix cannot hide one.
        $allowlist = $enable
            ? array_values( array_unique( array_merge( $allowlist, $write_names ) ) )
            : array_values(
                array_filter(
                    $allowlist,
                    function ( $name ) {
                        return 0 !== strpos( $name, self::ABILITY_PREFIX );
                    }
                )
            );

        // StoreAgent silently truncates an oversized allowlist on save, so refuse before writing anything.
        $limit = defined( '\SAAI\Helpers\MCP::MAX_ALLOWLIST_ENTRIES' ) ? (int) \SAAI\Helpers\MCP::MAX_ALLOWLIST_ENTRIES : self::DEFAULT_ALLOWLIST_LIMIT;
        if ( $enable && count( $allowlist ) > $limit ) {
            return new \WP_Error( 'adt_ai_mcp_allowlist_full', __( 'The StoreAgent MCP allowlist is full. Remove some entries in StoreAgent > Settings > MCP, then try again.', 'woo-product-feed-pro' ), array( 'status' => 400 ) );
        }

        if ( ! \SAAI\Helpers\MCP::update_settings( array( 'allowlist' => $allowlist ) ) ) {
            return $error;
        }

        $sync     = \SAAI\Classes\MCP\Mcp_Gateway_Sync::instance()->sync( \SAAI\Helpers\MCP::get_settings() );
        $response = array(
            'status'  => 'success',
            'enabled' => $enable,
            'message' => $enable
                ? __( 'AI can now make changes to your product feeds through MCP.', 'woo-product-feed-pro' )
                : __( 'AI can no longer make changes to your product feeds through MCP.', 'woo-product-feed-pro' ),
        );

        // The allowlist can be saved before MCP is on. Say so, so the owner does not think AI can already make changes.
        if ( $enable && ! \SAAI\Helpers\MCP::is_enabled() ) {
            $response['message'] = __( 'Saved. AI can make changes once you turn on MCP in StoreAgent.', 'woo-product-feed-pro' );
        }

        // The allowlist is already saved, so this is a warning, not an error: the switch keeps the saved state.
        if ( is_array( $sync ) && isset( $sync['status'] ) && 'failed' === $sync['status'] ) {
            $response['status']  = 'warning';
            $response['message'] = __( 'The setting was saved, but StoreAgent could not sync it to the MCP gateway. Retry from StoreAgent > Settings > MCP.', 'woo-product-feed-pro' );
        }

        return rest_ensure_response( $response );
    }

    /**
     * Run the class.
     *
     * @since 13.5.9
     */
    public function run() {
        add_filter( 'adt_pfp_settings_page_tabs', array( $this, 'add_tab' ) );
        add_action( 'adt_pfp_settings_page_tab_content', array( $this, 'render_tab' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }
}
