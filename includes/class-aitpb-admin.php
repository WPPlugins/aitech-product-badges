<?php
/**
 * Admin UI: badge editor with live preview, list columns and settings page.
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin.
 */
class AITPB_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . AITPB_Badges::POST_TYPE, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . AITPB_Badges::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . AITPB_Badges::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . AITPB_Badges::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AITPB_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Notice when WooCommerce is missing.
	 */
	public static function missing_wc_notice() {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'AiTech Product Badges needs WooCommerce to be installed and active.', 'aitech-product-badges' ) . '</p></div>';
	}

	/**
	 * Is the add-on active?
	 *
	 * @return bool
	 */
	public static function pro_active() {
		return defined( 'AITPB_PRO_VERSION' );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . AITPB_Badges::POST_TYPE ) ) . '">' . esc_html__( 'Badges', 'aitech-product-badges' ) . '</a>' );
		if ( ! self::pro_active() ) {
			$links[] = '<a href="' . esc_url( 'https://aitech-product-badges.pages.dev/?ref=wporg-plugin#pricing' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'aitech-product-badges' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Settings submenu.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Badge settings', 'aitech-product-badges' ),
			__( 'Badge settings', 'aitech-product-badges' ),
			'manage_woocommerce',
			'aitpb-settings',
			array( __CLASS__, 'settings_page' )
		);
	}

	/**
	 * Registers settings.
	 */
	public static function register_settings() {
		register_setting(
			'aitpb_settings',
			'aitpb_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitizes settings.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function sanitize_settings( $in ) {
		$in = is_array( $in ) ? $in : array();
		return array(
			'hide_sale_flash' => empty( $in['hide_sale_flash'] ) ? 0 : 1,
			'max_per_product' => isset( $in['max_per_product'] ) ? min( 20, absint( $in['max_per_product'] ) ) : 4,
			'delete_data'     => empty( $in['delete_data'] ) ? 0 : 1,
		);
	}

	/**
	 * Settings page.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = AITPB_Badges::settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Badge settings', 'aitech-product-badges' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'aitpb_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Default "Sale!" flash', 'aitech-product-badges' ); ?></th>
						<td><label><input type="checkbox" name="aitpb_settings[hide_sale_flash]" value="1" <?php checked( $s['hide_sale_flash'] ); ?>> <?php esc_html_e( 'Hide the WooCommerce sale flash while at least one badge is published (avoids two sale labels).', 'aitech-product-badges' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="aitpb-max"><?php esc_html_e( 'Maximum badges per product', 'aitech-product-badges' ); ?></label></th>
						<td><input id="aitpb-max" type="number" min="0" max="20" name="aitpb_settings[max_per_product]" value="<?php echo esc_attr( $s['max_per_product'] ); ?>" class="small-text"> <span class="description"><?php esc_html_e( '0 = no limit. Badges with a lower "Order" value win.', 'aitech-product-badges' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'aitech-product-badges' ); ?></th>
						<td><label><input type="checkbox" name="aitpb_settings[delete_data]" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete all badges and settings when the plugin is deleted.', 'aitech-product-badges' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php if ( ! self::pro_active() ) : ?>
				<p class="description"><a href="<?php echo esc_url( 'https://aitech-product-badges.pages.dev/?ref=wporg-plugin#pricing' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'aitech-product-badges' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Admin assets on the badge editor only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || AITPB_Badges::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'aitpb-badges', AITPB_URL . 'assets/css/badges.css', array(), AITPB_VERSION );
		wp_enqueue_style( 'aitpb-admin', AITPB_URL . 'assets/css/admin.css', array( 'wp-color-picker' ), AITPB_VERSION );
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script( 'aitpb-admin', AITPB_URL . 'assets/js/admin.js', array( 'wp-color-picker' ), AITPB_VERSION, true );
			$types = AITPB_Conditions::types();
			foreach ( $types as $key => $t ) {
				if ( 'terms' === $t['input'] && ! empty( $t['taxonomy'] ) ) {
					$terms                    = get_terms(
						array(
							'taxonomy'   => $t['taxonomy'],
							'hide_empty' => false,
							'number'     => 500,
						)
					);
					$types[ $key ]['options'] = array();
					if ( ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$types[ $key ]['options'][ (string) $term->term_id ] = $term->name;
						}
					}
				}
			}
			wp_add_inline_script(
				'aitpb-admin',
				'window.aitpbData = ' . wp_json_encode(
					array(
						'types'    => $types,
						'ops'      => AITPB_Conditions::ops(),
						'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
						'i18n'     => array(
							'addCondition' => __( '+ AND condition', 'aitech-product-badges' ),
							'addGroup'     => __( '+ OR group', 'aitech-product-badges' ),
							'or'           => __( 'OR', 'aitech-product-badges' ),
							'remove'       => __( 'Remove', 'aitech-product-badges' ),
							'noRules'      => __( 'No rules: the badge shows on every product.', 'aitech-product-badges' ),
							'yes'          => __( 'Yes', 'aitech-product-badges' ),
							'no'           => __( 'No', 'aitech-product-badges' ),
						),
					)
				) . ';',
				'before'
			);
		}
	}

	/**
	 * Meta boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'aitpb-box-design', __( 'Badge design', 'aitech-product-badges' ), array( __CLASS__, 'box_design' ), null, 'normal', 'high' );
		add_meta_box( 'aitpb-box-rules', __( 'Show this badge when', 'aitech-product-badges' ), array( __CLASS__, 'box_rules' ), null, 'normal', 'default' );
		add_meta_box( 'aitpb-box-preview', __( 'Live preview', 'aitech-product-badges' ), array( __CLASS__, 'box_preview' ), null, 'side', 'high' );
		if ( ! self::pro_active() ) {
			add_meta_box( 'aitpb-box-pro', __( 'Badges Pro', 'aitech-product-badges' ), array( __CLASS__, 'box_pro' ), null, 'side', 'low' );
		}
	}

	/**
	 * Design box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_design( $post ) {
		$c = 'auto-draft' === $post->post_status ? AITPB_Badges::sanitize_config( AITPB_Badges::defaults() ) : AITPB_Badges::get_config( $post->ID );
		wp_nonce_field( 'aitpb_save', 'aitpb_nonce' );
		?>
		<table class="form-table aitpb-form" role="presentation">
			<tr>
				<th><label for="aitpb-text"><?php esc_html_e( 'Text', 'aitech-product-badges' ); ?></label></th>
				<td>
					<input type="text" id="aitpb-text" name="aitpb[text]" class="regular-text" value="<?php echo esc_attr( $c['text'] ); ?>" maxlength="80">
					<p class="description aitpb-vars"><?php esc_html_e( 'Variables:', 'aitech-product-badges' ); ?>
						<?php
						$vars = apply_filters( 'aitpb_admin_vars', array( '{discount}', '{saved}', '{price}', '{regular_price}', '{sale_price}', '{stock}', '{sku}', '{category}', '{title}' ) );
						foreach ( $vars as $var ) {
							echo '<button type="button" class="button-link aitpb-insert" data-var="' . esc_attr( $var ) . '">' . esc_html( $var ) . '</button> ';
						}
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th><label for="aitpb-shape"><?php esc_html_e( 'Shape', 'aitech-product-badges' ); ?></label></th>
				<td><select id="aitpb-shape" name="aitpb[shape]">
					<?php foreach ( AITPB_Badges::shapes() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['shape'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Colors', 'aitech-product-badges' ); ?></th>
				<td>
					<label><?php esc_html_e( 'Background', 'aitech-product-badges' ); ?> <input type="text" class="aitpb-color" id="aitpb-bg" name="aitpb[bg]" value="<?php echo esc_attr( $c['bg'] ); ?>"></label>
					<label><?php esc_html_e( 'Text', 'aitech-product-badges' ); ?> <input type="text" class="aitpb-color" id="aitpb-color" name="aitpb[color]" value="<?php echo esc_attr( $c['color'] ); ?>"></label>
				</td>
			</tr>
			<tr>
				<th><label for="aitpb-fs"><?php esc_html_e( 'Font size (px)', 'aitech-product-badges' ); ?></label></th>
				<td><input type="number" id="aitpb-fs" name="aitpb[font_size]" min="8" max="40" value="<?php echo esc_attr( $c['font_size'] ); ?>" class="small-text"></td>
			</tr>
			<tr>
				<th><label for="aitpb-position"><?php esc_html_e( 'Position on image', 'aitech-product-badges' ); ?></label></th>
				<td><select id="aitpb-position" name="aitpb[position]">
					<?php foreach ( AITPB_Badges::positions() as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $c['position'], $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Show on', 'aitech-product-badges' ); ?></th>
				<td>
					<input type="hidden" name="aitpb[show_loop]" value="0"><label><input type="checkbox" name="aitpb[show_loop]" value="1" <?php checked( $c['show_loop'] ); ?>> <?php esc_html_e( 'Shop, category and related-product grids', 'aitech-product-badges' ); ?></label><br>
					<input type="hidden" name="aitpb[show_single]" value="0"><label><input type="checkbox" name="aitpb[show_single]" value="1" <?php checked( $c['show_single'] ); ?>> <?php esc_html_e( 'Single product page image', 'aitech-product-badges' ); ?></label>
				</td>
			</tr>
			<?php do_action( 'aitpb_design_fields', $c, $post ); ?>
		</table>
		<?php
	}

	/**
	 * Rules box (rendered by admin.js from the hidden JSON field).
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box_rules( $post ) {
		$c = 'auto-draft' === $post->post_status ? array(
			'rules' => array(
				array(
					array(
						'type'  => 'on_sale',
						'op'    => 'is',
						'value' => 'yes',
					),
				),
			),
		) : AITPB_Badges::get_config( $post->ID );
		?>
		<input type="hidden" id="aitpb-rules-json" name="aitpb[rules]" value="<?php echo esc_attr( wp_json_encode( $c['rules'] ) ); ?>">
		<div id="aitpb-rules-ui"></div>
		<p class="description"><?php esc_html_e( 'Conditions inside a group must all match (AND). The badge shows when any group matches (OR).', 'aitech-product-badges' ); ?></p>
		<?php
	}

	/**
	 * Preview box.
	 */
	public static function box_preview() {
		?>
		<div class="aitpb-preview-card">
			<div class="aitpb-preview-img" id="aitpb-preview"></div>
			<div class="aitpb-preview-meta"><strong><?php esc_html_e( 'Sample product', 'aitech-product-badges' ); ?></strong><br><del>$60.00</del> $45.00</div>
		</div>
		<p class="description"><?php esc_html_e( 'Preview uses sample values: 25% off, $15 saved, 3 in stock.', 'aitech-product-badges' ); ?></p>
		<?php
	}

	/**
	 * Small, dismissable-by-design upsell (no nags elsewhere, per WordPress.org guidelines).
	 */
	public static function box_pro() {
		?>
		<ul class="aitpb-pro-list">
			<li><?php esc_html_e( 'Schedule badges by date and weekday', 'aitech-product-badges' ); ?></li>
			<li><?php esc_html_e( 'Bestseller and top-rated rules', 'aitech-product-badges' ); ?></li>
			<li><?php esc_html_e( 'Sale countdown text: {sale_ends}', 'aitech-product-badges' ); ?></li>
			<li><?php esc_html_e( 'Target logged-in users or roles', 'aitech-product-badges' ); ?></li>
			<li><?php esc_html_e( 'Pulse, bounce and shine animations', 'aitech-product-badges' ); ?></li>
		</ul>
		<p><a class="button" href="<?php echo esc_url( apply_filters( 'aitpb_pro_url', 'https://wordpress.org/plugins/aitech-product-badges/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro features', 'aitech-product-badges' ); ?></a></p>
		<?php
	}

	/**
	 * Saves the badge config.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['aitpb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aitpb_nonce'] ) ), 'aitpb_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// Each field is sanitized by AITPB_Badges::sanitize_config().
		$raw = isset( $_POST['aitpb'] ) && is_array( $_POST['aitpb'] ) ? wp_unslash( $_POST['aitpb'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		AITPB_Badges::save_config( $post_id, $raw );
	}

	/**
	 * List columns.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['aitpb_preview'] = __( 'Preview', 'aitech-product-badges' );
				$new['aitpb_rules']   = __( 'Rules', 'aitech-product-badges' );
				$new['aitpb_order']   = __( 'Order', 'aitech-product-badges' );
			}
		}
		return $new;
	}

	/**
	 * Column output.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $col, $post_id ) {
		$c = AITPB_Badges::get_config( $post_id );
		if ( 'aitpb_preview' === $col ) {
			printf(
				'<span class="aitpb-badge aitpb-shape-%1$s" style="%2$s">%3$s</span>',
				esc_attr( $c['shape'] ),
				esc_attr( sprintf( '--aitpb-bg:%s;--aitpb-fg:%s;--aitpb-fs:%dpx;', $c['bg'], $c['color'], $c['font_size'] ) ),
				esc_html( $c['text'] )
			);
		} elseif ( 'aitpb_rules' === $col ) {
			echo esc_html( self::rules_summary( $c['rules'] ) );
		} elseif ( 'aitpb_order' === $col ) {
			echo esc_html( (string) get_post_field( 'menu_order', $post_id ) );
		}
	}

	/**
	 * Human summary of rules.
	 *
	 * @param array $groups Groups.
	 * @return string
	 */
	public static function rules_summary( $groups ) {
		if ( empty( $groups ) ) {
			return __( 'All products', 'aitech-product-badges' );
		}
		$types = AITPB_Conditions::types();
		$ops   = AITPB_Conditions::ops();
		$parts = array();
		foreach ( $groups as $g ) {
			$and = array();
			foreach ( $g as $cond ) {
				$label = isset( $types[ $cond['type'] ] ) ? $types[ $cond['type'] ]['label'] : $cond['type'];
				$and[] = $label . ' ' . ( isset( $ops[ $cond['op'] ] ) ? $ops[ $cond['op'] ] : $cond['op'] ) . ' ' . $cond['value'];
			}
			$parts[] = implode( ' AND ', $and );
		}
		return implode( ' — OR — ', $parts );
	}
}
