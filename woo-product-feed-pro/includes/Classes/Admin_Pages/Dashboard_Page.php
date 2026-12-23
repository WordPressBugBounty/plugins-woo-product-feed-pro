<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Admin_Pages
 */

namespace AdTribes\PFP\Classes\Admin_Pages;

use AdTribes\PFP\Abstracts\Admin_Page;
use AdTribes\PFP\Classes\Dashboard;
use AdTribes\PFP\Classes\Setup_Checklist;
use AdTribes\PFP\Factories\Vite_App;
use AdTribes\PFP\Traits\Singleton_Trait;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard_Page class.
 *
 * Shows the value the plugin adds to the store: revenue from feeds, products
 * in feeds, time saved and feed health.
 *
 * @since 13.6.0
 */
class Dashboard_Page extends Admin_Page {

    use Singleton_Trait;

    const MENU_SLUG = 'pfp-dashboard';

    /**
     * Holds the class instance object.
     *
     * @since 13.6.0
     * @access protected
     *
     * @var Singleton_Trait $instance object
     */
    protected static $instance;

    /**
     * Initialize the class.
     *
     * @since 13.6.0
     */
    public function init() {
        $this->parent_slug = Manage_Feeds_Page::MENU_SLUG;
        $this->page_title  = __( 'Dashboard', 'woo-product-feed-pro' );
        $this->menu_title  = __( 'Dashboard', 'woo-product-feed-pro' );
        $this->capability  = apply_filters( 'adt_pfp_admin_capability', 'manage_options' );
        $this->menu_slug   = self::MENU_SLUG;
        $this->template    = 'dashboard-page.php';

        // Position 0 puts the page first in the submenu, so the Product Feed menu item opens it.
        $this->position = 0;
    }

    /**
     * Get the admin menu priority.
     *
     * Runs after Manage_Feeds_Page (10), which registers the top-level menu this page sits under.
     *
     * @since 13.6.0
     * @return int
     */
    protected function get_priority() {
        return 11;
    }

    /**
     * Render the admin page.
     *
     * @since 13.6.0
     * @return void
     */
    public function load_admin_page() {
        $this->template_args = array(
            'data' => Dashboard::instance()->get_data(),
        );

        parent::load_admin_page();
    }

    /**
     * Enqueue admin scripts.
     *
     * @since 13.6.0
     * @return void
     */
    public function enqueue_scripts() {
        $app = new Vite_App(
            'adt-dashboard-script',
            'src/vanilla/dashboard/index.ts'
        );
        $app->enqueue();

        // Setup checklist onboarding card (only when it is actually shown).
        Setup_Checklist::instance()->enqueue();
    }

    /**
     * Mark the Dashboard as a plugin page for Product Feed Elite.
     *
     * Elite has its own list of plugin pages, and uses it to load the script of the
     * add-on Install Now button. The Dashboard is not in that list, so the button did
     * nothing here. Elite applies this same filter, so no Elite release is needed.
     *
     * @since 13.6.0
     * @access public
     *
     * @param bool $is_plugin_page Whether the current page is a plugin page.
     * @return bool
     */
    public function filter_is_plugin_page( $is_plugin_page ) {
        $screen = get_current_screen();

        return $is_plugin_page || ( $screen && str_contains( $screen->id, '_page_' . self::MENU_SLUG ) );
    }

    /**
     * Add hook handlers for rendering the admin page.
     *
     * @since 13.6.0
     * @access public
     */
    public function run() {
        parent::run();

        add_filter( 'adt_is_plugin_page', array( $this, 'filter_is_plugin_page' ) );
    }
}
