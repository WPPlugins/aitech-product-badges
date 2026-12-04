<?php
/**
 * Badge storage: custom post type, config schema, sanitizing and presets.
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Badge model.
 */
class AITPB_Badges {

	const POST_TYPE = 'aitpb_badge';
	const META_KEY  = '_aitpb_config';

	/**
	 * Request cache of active badges.
	 *
	 * @var array|null
	 */
	private static $active = null;

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Registers the badge post type under the Products menu.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Product Badges', 'aitech-product-badges' ),
					'singular_name' => __( 'Badge', 'aitech-product-badges' ),
					'add_new'       => __( 'Add badge', 'aitech-product-badges' ),
					'add_new_item'  => __( 'Add new badge', 'aitech-product-badges' ),
					'edit_item'     => __( 'Edit badge', 'aitech-product-badges' ),
					'menu_name'     => __( 'Badges', 'aitech-product-badges' ),
					'all_items'     => __( 'Badges', 'aitech-product-badges' ),
					'not_found'     => __( 'No badges yet.', 'aitech-product-badges' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => class_exists( 'WooCommerce' ) ? 'edit.php?post_type=product' : true,
				'supports'        => array( 'title', 'page-attributes' ),
				'capability_type' => 'product',
				'map_meta_cap'    => true,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Default config for one badge.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'text'        => __( 'Sale', 'aitech-product-badges' ),
			'shape'       => 'rounded',
			'bg'          => '#e11d48',
			'color'       => '#ffffff',
			'font_size'   => 13,
			'position'    => 'top-left',
			'show_loop'   => 1,
			'show_single' => 1,
			'rules'       => array(),
			'style'       => array(),
		);
	}

	/**
	 * Allowed shapes.
	 *
	 * @return array
	 */
	public static function shapes() {
		return apply_filters(
			'aitpb_shapes',
			array(
				'rectangle' => __( 'Rectangle', 'aitech-product-badges' ),
				'rounded'   => __( 'Rounded', 'aitech-product-badges' ),
				'pill'      => __( 'Pill', 'aitech-product-badges' ),
				'circle'    => __( 'Circle', 'aitech-product-badges' ),
				'tag'       => __( 'Tag', 'aitech-product-badges' ),
				'ribbon'    => __( 'Corner ribbon', 'aitech-product-badges' ),
			)
		);
	}

	/**
	 * Allowed positions.
	 *
	 * @return array
	 */
	public static function positions() {
		return array(
			'top-left'     => __( 'Top left', 'aitech-product-badges' ),
			'top-right'    => __( 'Top right', 'aitech-product-badges' ),
			'bottom-left'  => __( 'Bottom left', 'aitech-product-badges' ),
			'bottom-right' => __( 'Bottom right', 'aitech-product-badges' ),
		);
	}

	/**
	 * Returns a sanitized config for a badge post.
	 *
	 * @param int $post_id Badge ID.
	 * @return array
	 */
	public static function get_config( $post_id ) {
		$raw = get_post_meta( $post_id, self::META_KEY, true );
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		return self::sanitize_config( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Sanitizes a config array coming from the admin form or storage.
	 *
	 * @param array $in Raw config.
	 * @return array
	 */
	public static function sanitize_config( $in ) {
		$d   = self::defaults();
		$out = array();

		$out['text']      = isset( $in['text'] ) ? sanitize_text_field( $in['text'] ) : $d['text'];
		$out['shape']     = ( isset( $in['shape'] ) && array_key_exists( $in['shape'], self::shapes() ) ) ? $in['shape'] : $d['shape'];
		$out['bg']        = ( isset( $in['bg'] ) && sanitize_hex_color( $in['bg'] ) ) ? sanitize_hex_color( $in['bg'] ) : $d['bg'];
		$out['color']     = ( isset( $in['color'] ) && sanitize_hex_color( $in['color'] ) ) ? sanitize_hex_color( $in['color'] ) : $d['color'];
		$out['font_size'] = isset( $in['font_size'] ) ? max( 8, min( 40, absint( $in['font_size'] ) ) ) : $d['font_size'];
		$out['position']  = ( isset( $in['position'] ) && array_key_exists( $in['position'], self::positions() ) ) ? $in['position'] : $d['position'];
		// Missing keys fall back to defaults; the admin form always posts 0/1 via hidden fields.
		$out['show_loop']   = isset( $in['show_loop'] ) ? ( empty( $in['show_loop'] ) ? 0 : 1 ) : $d['show_loop'];
		$out['show_single'] = isset( $in['show_single'] ) ? ( empty( $in['show_single'] ) ? 0 : 1 ) : $d['show_single'];
		$out['rules']       = AITPB_Conditions::sanitize_rules( isset( $in['rules'] ) ? $in['rules'] : array() );
		/**
		 * Lets add-ons sanitize extra style keys (animation, image, etc.).
		 */
		$out['style'] = apply_filters( 'aitpb_sanitize_style', array(), isset( $in['style'] ) && is_array( $in['style'] ) ? $in['style'] : array() );
		return $out;
	}

	/**
	 * Saves a config.
	 *
	 * @param int   $post_id Badge ID.
	 * @param array $config  Config.
	 */
	public static function save_config( $post_id, $config ) {
		update_post_meta( $post_id, self::META_KEY, wp_slash( wp_json_encode( self::sanitize_config( $config ) ) ) );
		self::flush_cache();
	}

	/**
	 * All published badges, ordered by priority (menu_order) then ID.
	 *
	 * @return array List of array( 'id' => int, 'config' => array ).
	 */
	public static function get_active() {
		if ( null !== self::$active ) {
			return self::$active;
		}
		$cached = wp_cache_get( 'active', 'aitpb' );
		if ( false === $cached ) {
			$ids    = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'orderby'        => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$cached = array();
			foreach ( $ids as $id ) {
				$cached[] = array(
					'id'     => (int) $id,
					'config' => self::get_config( $id ),
				);
			}
			wp_cache_set( 'active', $cached, 'aitpb' );
		}
		self::$active = $cached;
		return self::$active;
	}

	/**
	 * Clears caches.
	 */
	public static function flush_cache() {
		self::$active = null;
		wp_cache_delete( 'active', 'aitpb' );
	}

	/**
	 * Plugin settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( 'aitpb_settings', array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'hide_sale_flash' => 1,
				'max_per_product' => 4,
				'delete_data'     => 0,
			)
		);
	}

	/**
	 * Creates three starter badges on first activation so the shop shows value immediately.
	 */
	public static function activate() {
		self::register_post_type();
		if ( get_option( 'aitpb_presets_created' ) ) {
			return;
		}
		$presets = array(
			array(
				'title'  => __( 'Sale percentage', 'aitech-product-badges' ),
				'status' => 'publish',
				'config' => array(
					'text'     => '-{discount}%',
					'shape'    => 'rounded',
					'bg'       => '#e11d48',
					'position' => 'top-left',
					'rules'    => array(
						array(
							array(
								'type'  => 'on_sale',
								'op'    => 'is',
								'value' => 'yes',
							),
						),
					),
				),
			),
			array(
				'title'  => __( 'New arrival', 'aitech-product-badges' ),
				'status' => 'publish',
				'config' => array(
					'text'     => __( 'New', 'aitech-product-badges' ),
					'shape'    => 'pill',
					'bg'       => '#111827',
					'position' => 'top-right',
					'rules'    => array(
						array(
							array(
								'type'  => 'is_new',
								'op'    => 'lte',
								'value' => '14',
							),
						),
					),
				),
			),
			array(
				'title'  => __( 'Low stock', 'aitech-product-badges' ),
				'status' => 'publish',
				'config' => array(
					/* translators: {stock} is replaced with the stock quantity. */
					'text'     => __( 'Only {stock} left', 'aitech-product-badges' ),
					'shape'    => 'rectangle',
					'bg'       => '#f59e0b',
					'color'    => '#111827',
					'position' => 'bottom-left',
					'rules'    => array(
						array(
							array(
								'type'  => 'stock_status',
								'op'    => 'is',
								'value' => 'instock',
							),
							array(
								'type'  => 'stock_qty',
								'op'    => 'lte',
								'value' => '5',
							),
						),
					),
				),
			),
		);
		$order   = 0;
		foreach ( $presets as $p ) {
			$id = wp_insert_post(
				array(
					'post_type'   => self::POST_TYPE,
					'post_title'  => $p['title'],
					'post_status' => $p['status'],
					'menu_order'  => $order++,
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				self::save_config( $id, array_merge( self::defaults(), $p['config'] ) );
			}
		}
		update_option( 'aitpb_presets_created', 1, false );
	}
}
