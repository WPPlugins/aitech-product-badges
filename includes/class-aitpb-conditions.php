<?php
/**
 * Display rules: rule groups are OR-ed, conditions inside a group are AND-ed.
 *
 * @package AiTech_Product_Badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Condition registry and evaluator.
 */
class AITPB_Conditions {

	/**
	 * Condition types. Add-ons extend this through the aitpb_condition_types filter.
	 *
	 * Each type: label, ops (list of operator keys), input (yesno|number|select|terms|products|text), options (for select).
	 *
	 * @return array
	 */
	public static function types() {
		$types = array(
			'on_sale'          => array(
				'label' => __( 'Is on sale', 'aitech-product-badges' ),
				'ops'   => array( 'is' ),
				'input' => 'yesno',
			),
			'discount_percent' => array(
				'label' => __( 'Discount (%)', 'aitech-product-badges' ),
				'ops'   => array( 'gte', 'lte' ),
				'input' => 'number',
			),
			'is_new'           => array(
				'label' => __( 'Product age (days since published)', 'aitech-product-badges' ),
				'ops'   => array( 'lte', 'gte' ),
				'input' => 'number',
			),
			'featured'         => array(
				'label' => __( 'Is featured', 'aitech-product-badges' ),
				'ops'   => array( 'is' ),
				'input' => 'yesno',
			),
			'stock_status'     => array(
				'label'   => __( 'Stock status', 'aitech-product-badges' ),
				'ops'     => array( 'is', 'is_not' ),
				'input'   => 'select',
				'options' => array(
					'instock'     => __( 'In stock', 'aitech-product-badges' ),
					'outofstock'  => __( 'Out of stock', 'aitech-product-badges' ),
					'onbackorder' => __( 'On backorder', 'aitech-product-badges' ),
				),
			),
			'stock_qty'        => array(
				'label' => __( 'Stock quantity', 'aitech-product-badges' ),
				'ops'   => array( 'lte', 'gte' ),
				'input' => 'number',
			),
			'price'            => array(
				'label' => __( 'Price', 'aitech-product-badges' ),
				'ops'   => array( 'gte', 'lte' ),
				'input' => 'number',
			),
			'category'         => array(
				'label'    => __( 'Category', 'aitech-product-badges' ),
				'ops'      => array( 'in', 'not_in' ),
				'input'    => 'terms',
				'taxonomy' => 'product_cat',
			),
			'tag'              => array(
				'label'    => __( 'Tag', 'aitech-product-badges' ),
				'ops'      => array( 'in', 'not_in' ),
				'input'    => 'terms',
				'taxonomy' => 'product_tag',
			),
			'product'          => array(
				'label' => __( 'Specific products (IDs)', 'aitech-product-badges' ),
				'ops'   => array( 'in', 'not_in' ),
				'input' => 'text',
			),
			'product_type'     => array(
				'label'   => __( 'Product type', 'aitech-product-badges' ),
				'ops'     => array( 'is', 'is_not' ),
				'input'   => 'select',
				'options' => array(
					'simple'   => __( 'Simple', 'aitech-product-badges' ),
					'variable' => __( 'Variable', 'aitech-product-badges' ),
					'grouped'  => __( 'Grouped', 'aitech-product-badges' ),
					'external' => __( 'External/Affiliate', 'aitech-product-badges' ),
				),
			),
		);
		return apply_filters( 'aitpb_condition_types', $types );
	}

	/**
	 * Operator labels.
	 *
	 * @return array
	 */
	public static function ops() {
		return array(
			'is'     => __( 'is', 'aitech-product-badges' ),
			'is_not' => __( 'is not', 'aitech-product-badges' ),
			'gte'    => __( 'at least', 'aitech-product-badges' ),
			'lte'    => __( 'at most', 'aitech-product-badges' ),
			'in'     => __( 'is any of', 'aitech-product-badges' ),
			'not_in' => __( 'is none of', 'aitech-product-badges' ),
		);
	}

	/**
	 * Sanitizes rule groups.
	 *
	 * @param mixed $groups Raw groups.
	 * @return array
	 */
	public static function sanitize_rules( $groups ) {
		if ( is_string( $groups ) ) {
			$groups = json_decode( $groups, true );
		}
		if ( ! is_array( $groups ) ) {
			return array();
		}
		$types = self::types();
		$out   = array();
		foreach ( array_slice( $groups, 0, 20 ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$g = array();
			foreach ( array_slice( $group, 0, 20 ) as $c ) {
				if ( ! is_array( $c ) || empty( $c['type'] ) || ! isset( $types[ $c['type'] ] ) ) {
					continue;
				}
				$t  = $types[ $c['type'] ];
				$op = ( isset( $c['op'] ) && in_array( $c['op'], $t['ops'], true ) ) ? $c['op'] : $t['ops'][0];
				$v  = isset( $c['value'] ) ? $c['value'] : '';
				switch ( $t['input'] ) {
					case 'yesno':
						$v = ( 'no' === $v ) ? 'no' : 'yes';
						break;
					case 'number':
						$v = is_numeric( $v ) ? (string) ( 0 + $v ) : '0';
						break;
					case 'select':
						$v = ( is_string( $v ) && isset( $t['options'][ $v ] ) ) ? $v : (string) key( $t['options'] );
						break;
					case 'terms':
						$v = implode( ',', array_filter( array_map( 'absint', is_array( $v ) ? $v : explode( ',', (string) $v ) ) ) );
						break;
					case 'date':
						$v = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ? $v : '';
						break;
					default:
						$v = sanitize_text_field( (string) $v );
				}
				$g[] = array(
					'type'  => $c['type'],
					'op'    => $op,
					'value' => $v,
				);
			}
			if ( $g ) {
				$out[] = $g;
			}
		}
		return $out;
	}

	/**
	 * True when the product matches the rules. No rules = matches every product.
	 *
	 * @param array      $groups  Rule groups.
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function matches( $groups, $product ) {
		if ( empty( $groups ) ) {
			return true;
		}
		foreach ( $groups as $group ) {
			$all = true;
			foreach ( $group as $c ) {
				if ( ! self::evaluate( $c, $product ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Compares numbers with an operator.
	 *
	 * @param float  $actual   Actual.
	 * @param string $op       Operator.
	 * @param float  $expected Expected.
	 * @return bool
	 */
	public static function compare( $actual, $op, $expected ) {
		$actual   = (float) $actual;
		$expected = (float) $expected;
		if ( 'gte' === $op ) {
			return $actual >= $expected;
		}
		if ( 'lte' === $op ) {
			return $actual <= $expected;
		}
		if ( 'is_not' === $op ) {
			return $actual !== $expected;
		}
		return $actual === $expected;
	}

	/**
	 * Evaluates one condition.
	 *
	 * @param array      $c       Condition.
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function evaluate( $c, $product ) {
		$op = $c['op'];
		$v  = $c['value'];
		switch ( $c['type'] ) {
			case 'on_sale':
				return $product->is_on_sale() === ( 'yes' === $v );
			case 'discount_percent':
				return $product->is_on_sale() && self::compare( self::discount_percent( $product ), $op, $v );
			case 'is_new':
				$created = $product->get_date_created();
				if ( ! $created ) {
					return false;
				}
				$days = ( time() - $created->getTimestamp() ) / DAY_IN_SECONDS;
				return self::compare( $days, $op, $v );
			case 'featured':
				return $product->is_featured() === ( 'yes' === $v );
			case 'stock_status':
				$is = $product->get_stock_status() === $v;
				return 'is_not' === $op ? ! $is : $is;
			case 'stock_qty':
				$qty = self::stock_qty( $product );
				return null !== $qty && self::compare( $qty, $op, $v );
			case 'price':
				$price = $product->get_price();
				return '' !== $price && self::compare( $price, $op, $v );
			case 'category':
			case 'tag':
				$tax  = 'category' === $c['type'] ? 'product_cat' : 'product_tag';
				$want = array_filter( array_map( 'absint', explode( ',', $v ) ) );
				$pid  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
				$have = wc_get_product_term_ids( $pid, $tax );
				$hit  = (bool) array_intersect( $want, $have );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'product':
				$want = array_filter( array_map( 'absint', explode( ',', $v ) ) );
				$hit  = in_array( $product->get_id(), $want, true ) || ( $product->get_parent_id() && in_array( $product->get_parent_id(), $want, true ) );
				return 'not_in' === $op ? ! $hit : $hit;
			case 'product_type':
				$is = $product->is_type( $v );
				return 'is_not' === $op ? ! $is : $is;
		}
		/**
		 * Evaluate add-on condition types. Return true/false.
		 */
		return (bool) apply_filters( 'aitpb_evaluate_condition', false, $c, $product );
	}

	/**
	 * Highest discount percentage (variable products: best variation), rounded.
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	public static function discount_percent( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$best   = 0;
			foreach ( $prices['regular_price'] as $vid => $reg ) {
				$sale = isset( $prices['sale_price'][ $vid ] ) ? $prices['sale_price'][ $vid ] : $reg;
				if ( $reg > 0 && $sale < $reg ) {
					$best = max( $best, ( $reg - $sale ) / $reg * 100 );
				}
			}
			return (int) round( $best );
		}
		if ( $product->is_type( 'grouped' ) ) {
			$best = 0;
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child ) {
					$best = max( $best, self::discount_percent( $child ) );
				}
			}
			return (int) $best;
		}
		$reg  = (float) $product->get_regular_price();
		$sale = (float) $product->get_sale_price();
		if ( $reg <= 0 || '' === $product->get_sale_price() || $sale >= $reg ) {
			return 0;
		}
		return (int) round( ( $reg - $sale ) / $reg * 100 );
	}

	/**
	 * Amount saved (highest for variable products).
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	public static function saved_amount( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$best   = 0;
			foreach ( $prices['regular_price'] as $vid => $reg ) {
				$sale = isset( $prices['sale_price'][ $vid ] ) ? $prices['sale_price'][ $vid ] : $reg;
				$best = max( $best, $reg - $sale );
			}
			return (float) $best;
		}
		$reg  = (float) $product->get_regular_price();
		$sale = '' === $product->get_sale_price() ? $reg : (float) $product->get_sale_price();
		return max( 0, $reg - $sale );
	}

	/**
	 * Stock quantity; for variable products the sum of managed variations. Null when stock is not managed.
	 *
	 * @param WC_Product $product Product.
	 * @return int|null
	 */
	public static function stock_qty( $product ) {
		if ( $product->managing_stock() ) {
			return (int) $product->get_stock_quantity();
		}
		if ( $product->is_type( 'variable' ) ) {
			$sum     = 0;
			$managed = false;
			foreach ( $product->get_children() as $vid ) {
				$var = wc_get_product( $vid );
				if ( $var && $var->managing_stock() ) {
					$managed = true;
					$sum    += max( 0, (int) $var->get_stock_quantity() );
				}
			}
			return $managed ? $sum : null;
		}
		return null;
	}
}
