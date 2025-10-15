<?php
/**
 * Plugin Name:         PamojaPay for WooCommerce
 * Plugin URI:          https://josephakaro.com/
 * Description:         Accept M-Pesa payments on your WooCommerce store via STK Push.
 * Version:             1.3.0
 * Author:              Joseph Akaro
 * Author URI:          https://josephakaro.com/
 * License:             GPL-2.0+
 * License URI:         http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires at least:   6.5
 * Tested up to:        7.0
 * Requires PHP:        7.4
 * WC requires at least: 8.0
 * WC tested up to:     9.5
 * Text Domain:         pamojapay-for-woocommerce
 * Domain Path:         /languages
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Define plugin constants
define('PAMOJAPAY_WC_PLUGIN_FILE', __FILE__);
define('PAMOJAPAY_WC_PLUGIN_PATH', plugin_dir_path(PAMOJAPAY_WC_PLUGIN_FILE));
define('PAMOJAPAY_WC_PLUGIN_URL', plugin_dir_url(PAMOJAPAY_WC_PLUGIN_FILE));

/**
 * The main class for the PamojaPay for WooCommerce plugin.
 */
final class PamojaPay_For_WooCommerce {

    /**
     * The single instance of the class.
     * @var PamojaPay_For_WooCommerce
     */
    private static $_instance = null;

    /**
     * Main PamojaPay_For_WooCommerce Instance.
     * Ensures only one instance of the class is loaded.
     */
    public static function instance() {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        add_action('plugins_loaded', [$this, 'init']);
    }

    /**
     * Initialize the plugin.
     * Checks for WooCommerce and loads necessary files.
     */
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', [$this, 'woocommerce_missing_notice']);
            return;
        }

        // Include required files
        $this->includes();

        // Hook to add the payment gateway to WooCommerce
        add_filter('woocommerce_payment_gateways', [$this, 'add_gateway_class']);
        
        // Add settings link on plugin page
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_settings_link']);
    }

    /**
     * Display a notice if WooCommerce is not installed or active.
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="error">
            <p><?php esc_html_e('PamojaPay for WooCommerce requires WooCommerce to be installed and active. Please install & activate WooCommerce.', 'pamojapay-for-woocommerce'); ?></p>
        </div>
        <?php
    }
    
    /**
     * Add a direct link to the gateway settings page from the plugins page.
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=wc-settings&tab=checkout&section=pamojapay') . '">' . __('Settings', 'pamojapay-for-woocommerce') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Include all the necessary files for the plugin to work.
     */
    public function includes() {
        require_once PAMOJAPAY_WC_PLUGIN_PATH . 'includes/gateway.php';
        require_once PAMOJAPAY_WC_PLUGIN_PATH . 'includes/api-handler.php';
        require_once PAMOJAPAY_WC_PLUGIN_PATH . 'includes/callback-handler.php';

        // Initialize the callback handler
        new PamojaPay_Callback_Handler();
    }

    /**
     * Add the PamojaPay Gateway to WooCommerce.
     *
     * @param array $gateways Existing gateways.
     * @return array Modified gateways.
     */
    public function add_gateway_class($gateways) {
        $gateways[] = 'WC_Gateway_PamojaPay';
        return $gateways;
    }
}

// Instantiate the plugin.
PamojaPay_For_WooCommerce::instance();