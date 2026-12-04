<?php
/**
 * Front-end rendering for classic templates, block themes and a shortcode.
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderer.
 */
class AITPB_Renderer {

	/**
	 * Product IDs whose main single image already received badges in this request.
	 *
	 * @var array
	 */
	private static $single_done = array();

	/**
	 * Whether a loop thumbnail wrapper is open.
	 *
	 * @var bool
	 */
	private static $loop_open = false;

	/**
	 * Product IDs already badged by the Product Image block (block themes also fire the classic loop hooks).
	 *
	 * @var array
	 */
	private static $block_done = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		// Classic shop loops (shop, categories, related, upsells, shortcodes).
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'loop_badges' ), 9 );
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'loop_close' ), 11 );
		// Classic and block single-product gallery (the gallery block reuses the classic template).
		add_filter( 'woocommerce_single_product_image_thumbnail_html', array( __CLASS__, 'single_badges' ), 20, 2 );
		// Block themes: Product Image block inside Product Collection / All Products / Single Product.
		add_filter( 'render_block_woocommerce/product-image', array( __CLASS__, 'block_badges' ), 10, 3 );
		// Default WooCommerce "Sale!" flash.
		add_filter( 'woocommerce_sale_flash', array( __CLASS__, 'maybe_hide_sale_flash' ), 20 );
		add_filter( 'render_block_woocommerce/product-sale-badge', array( __CLASS__, 'maybe_hide_sale_flash' ), 20 );
		add_shortcode( 'aitpb_badges', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Enqueues the small stylesheet only on the front end.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'aitpb-badges', AITPB_URL . 'assets/css/badges.css', array(), AITPB_VERSION );
		if ( self::hide_sale_flash_enabled() ) {
			wp_add_inline_style( 'aitpb-badges', '.wc-block-components-product-image .wc-block-components-product-sale-badge{display:none!important}' );
		}
	}

	/**
	 * Whether the default WooCommerce sale flash should be hidden.
	 *
	 * @return bool
	 */
	public static function hide_sale_flash_enabled() {
		$s = AITPB_Badges::settings();
		return ! empty( $s['hide_sale_flash'] ) && count( AITPB_Badges::get_active() ) > 0;
	}

	/**
	 * Filter callback for the sale flash.
	 *
	 * @param string $html Original HTML.
	 * @return string
	 */
	public static function maybe_hide_sale_flash( $html ) {
		return self::hide_sale_flash_enabled() ? '' : $html;
	}

	/**
	 * Badges that apply to a product in a context ("loop" or "single").
	 *
	 * @param WC_Product $product Product.
	 * @param string     $context loop|single|inline.
	 * @return array
	 */
	public static function badges_for( $product, $context ) {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}
		$max = (int) AITPB_Badges::settings()['max_per_product'];
		$out = array();
		foreach ( AITPB_Badges::get_active() as $badge ) {
			$cfg = $badge['config'];
			if ( 'loop' === $context && empty( $cfg['show_loop'] ) ) {
				continue;
			}
			if ( 'single' === $context && empty( $cfg['show_single'] ) ) {
				continue;
			}
			if ( ! AITPB_Conditions::matches( $cfg['rules'], $product ) ) {
				continue;
			}
			$out[] = $badge;
			if ( $max > 0 && count( $out ) >= $max ) {
				break;
			}
		}
		return apply_filters( 'aitpb_badges_for_product', $out, $product, $context );
	}

	/**
	 * Replaces {variables} in badge text.
	 *
	 * @param string     $text    Text.
	 * @param WC_Product $product Product.
	 * @return string Plain text (not escaped).
	 */
	public static function replace_vars( $text, $product ) {
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$plain_price = function ( $amount ) {
			if ( '' === $amount || null === $amount ) {
				return '';
			}
			return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' );
		};
		$cats        = wc_get_product_terms( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		$qty         = AITPB_Conditions::stock_qty( $product );
		$vars        = array(
			'{discount}'      => (string) AITPB_Conditions::discount_percent( $product ),
			'{saved}'         => $plain_price( AITPB_Conditions::saved_amount( $product ) ),
			'{price}'         => $plain_price( $product->get_price() ),
			'{regular_price}' => $plain_price( $product->get_regular_price() ),
			'{sale_price}'    => $plain_price( $product->get_sale_price() ),
			'{stock}'         => null === $qty ? '' : (string) $qty,
			'{sku}'           => (string) $product->get_sku(),
			'{category}'      => $cats ? (string) $cats[0] : '',
			'{title}'         => $product->get_name(),
		);
		$vars        = apply_filters( 'aitpb_text_vars', $vars, $product );
		return strtr( $text, $vars );
	}

	/**
	 * Builds badge HTML.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $context loop|single|inline.
	 * @return string
	 */
	public static function render( $product, $context ) {
		$badges = self::badges_for( $product, $context );
		if ( ! $badges ) {
			return '';
		}
		$by_pos = array();
		foreach ( $badges as $badge ) {
			$cfg  = $badge['config'];
			$text = trim( self::replace_vars( $cfg['text'], $product ) );
			if ( '' === $text ) {
				continue;
			}
			$classes                      = array( 'aitpb-badge', 'aitpb-shape-' . $cfg['shape'], 'aitpb-badge-' . $badge['id'] );
			$classes                      = apply_filters( 'aitpb_badge_classes', $classes, $cfg, $product );
			$style                        = sprintf( '--aitpb-bg:%s;--aitpb-fg:%s;--aitpb-fs:%dpx;', $cfg['bg'], $cfg['color'], $cfg['font_size'] );
			$inner                        = apply_filters( 'aitpb_badge_inner_html', esc_html( $text ), $cfg, $product, $text );
			$html                         = '<span class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '">' . $inner . '</span>';
			$by_pos[ $cfg['position'] ][] = $html;
		}
		if ( ! $by_pos ) {
			return '';
		}
		$out = '<div class="aitpb-badges aitpb-ctx-' . esc_attr( $context ) . '">';
		foreach ( $by_pos as $pos => $items ) {
			$out .= '<div class="aitpb-pos aitpb-pos-' . esc_attr( $pos ) . '">' . implode( '', $items ) . '</div>';
		}
		$out .= '</div>';
		return $out;
	}

	/**
	 * Classic loop output.
	 */
	public static function loop_badges() {
		global $product;
		if ( $product instanceof WC_Product && isset( self::$block_done[ $product->get_id() ] ) ) {
			unset( self::$block_done[ $product->get_id() ] );
			return;
		}
		$html = self::render( $product, 'loop' );
		if ( '' === $html ) {
			return;
		}
		self::$loop_open = true;
		// Wrap the thumbnail (printed at priority 10) so badges are positioned on the image, not the whole card.
		echo '<div class="aitpb-thumb">' . $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}

	/**
	 * Closes the loop thumbnail wrapper.
	 */
	public static function loop_close() {
		if ( self::$loop_open ) {
			self::$loop_open = false;
			echo '</div>';
		}
	}

	/**
	 * Injects badges into the first (main) gallery image of a single product.
	 *
	 * @param string $html          Image HTML.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public static function single_badges( $html, $attachment_id ) {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return $html;
		}
		$pid = $product->get_id();
		if ( isset( self::$single_done[ $pid ] ) ) {
			return $html;
		}
		self::$single_done[ $pid ] = true;
		$badges                    = self::render( $product, 'single' );
		if ( '' === $badges ) {
			return $html;
		}
		$pos = strpos( $html, '>' );
		if ( false === $pos ) {
			return $html . $badges;
		}
		return substr( $html, 0, $pos + 1 ) . $badges . substr( $html, $pos + 1 );
	}

	/**
	 * Injects badges into the Product Image block.
	 *
	 * @param string   $content Block HTML.
	 * @param array    $parsed  Parsed block.
	 * @param WP_Block $block   Block instance.
	 * @return string
	 */
	public static function block_badges( $content, $parsed, $block = null ) {
		$pid = 0;
		if ( ! empty( $parsed['attrs']['productId'] ) ) {
			$pid = absint( $parsed['attrs']['productId'] );
		} elseif ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
			$pid = absint( $block->context['postId'] );
		}
		$product = $pid ? wc_get_product( $pid ) : null;
		if ( ! $product || '' === trim( $content ) ) {
			return $content;
		}
		$context                  = is_singular( 'product' ) && get_queried_object_id() === $pid ? 'single' : 'loop';
		self::$block_done[ $pid ] = true;
		$badges                   = self::render( $product, $context );
		if ( '' === $badges ) {
			return $content;
		}
		$pos = strpos( $content, '>' );
		if ( false === $pos ) {
			return $content;
		}
		return substr( $content, 0, $pos + 1 ) . $badges . substr( $content, $pos + 1 );
	}

	/**
	 * [aitpb_badges product_id="123"] prints badges inline (for page builders and custom templates).
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'product_id' => 0 ), $atts, 'aitpb_badges' );
		$product = $atts['product_id'] ? wc_get_product( absint( $atts['product_id'] ) ) : ( isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		return self::render( $product, 'inline' );
	}
}
