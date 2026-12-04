<?php
/**
 * Plugin Name:       AiTech Product Badges & Labels for WooCommerce
 * Description:       Sale, new, low-stock and custom product badges with display rules and live text variables. Create as many badge rules as you need; by default up to four badges show per product (adjustable). Works with classic and block themes.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            AiTech
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aitech-product-badges
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AITPB_VERSION', '1.0.1' );
define( 'AITPB_FILE', __FILE__ );
define( 'AITPB_DIR', plugin_dir_path( __FILE__ ) );
define( 'AITPB_URL', plugin_dir_url( __FILE__ ) );

require_once AITPB_DIR . 'includes/class-aitpb-badges.php';
require_once AITPB_DIR . 'includes/class-aitpb-conditions.php';
require_once AITPB_DIR . 'includes/class-aitpb-renderer.php';
require_once AITPB_DIR . 'includes/class-aitpb-admin.php';

// Declare compatibility with WooCommerce High-Performance Order Storage and the cart/checkout blocks.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		AITPB_Badges::init();
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( 'AITPB_Admin', 'missing_wc_notice' ) );
			return;
		}
		AITPB_Renderer::init();
		if ( is_admin() ) {
			AITPB_Admin::init();
		}
		/**
		 * Fires after the free plugin is fully loaded. Add-ons hook in here.
		 */
		do_action( 'aitpb_loaded' );
	}
);

register_activation_hook( __FILE__, array( 'AITPB_Badges', 'activate' ) );
