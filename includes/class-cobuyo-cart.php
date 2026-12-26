<?php
/**
 * Cart and orders: bundle labels, the bundle discount and learning pairs
 * from paid orders.
 *
 * Items added from a bundle box carry a small piece of cart data:
 * the bundle group (one click on "Add to cart") and the main product.
 * When enough items of one group are still in the cart, the discount
 * is added as one negative fee line.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Cart
 */
class Cobuyo_Cart {

	/**
	 * Cart item data key.
	 */
	const CART_KEY = 'cobuyo';

	/**
	 * Order item meta: main product of the bundle.
	 */
	const ITEM_KEY = '_cobuyo_bundle';

	/**
	 * Fee meta: this fee is the Cobuyo discount.
	 */
	const FEE_KEY = '_cobuyo_fee';

	/**
	 * Fee ID in the cart.
	 */
	const FEE_ID = 'cobuyo-bundle-discount';

	/**
	 * Engine.
	 *
	 * @var Cobuyo_Engine
	 */
	private $engine;

	/**
	 * Analytics.
	 *
	 * @var Cobuyo_Analytics
	 */
	private $analytics;

	/**
	 * Hooks.
	 *
	 * @param Cobuyo_Engine    $engine    Engine.
	 * @param Cobuyo_Analytics $analytics Analytics.
	 */
	public function __construct( Cobuyo_Engine $engine, Cobuyo_Analytics $analytics ) {
		$this->engine    = $engine;
		$this->analytics = $analytics;

		// Keep the bundle data when the cart is loaded from the session.
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'restore_from_session' ), 10, 2 );

		// "Bundle: …" line under the item name in cart and checkout.
		add_filter( 'woocommerce_get_item_data', array( $this, 'show_item_data' ), 10, 2 );

		// Discount.
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_discount' ) );

		// Orders.
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'copy_to_order_item' ), 10, 3 );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( $this, 'mark_fee' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_meta' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'learn_from_order' ), 10, 4 );
	}


	/*
	|----------------------------------------------------------------------
	| 1. Cart items
	|----------------------------------------------------------------------
	*/

	/**
	 * Cart data that marks an item as part of a bundle.
	 *
	 * @param string $group   Bundle group ID.
	 * @param int    $main_id Main product ID.
	 * @return array
	 */
	public static function item_data( $group, $main_id ) {
		return array(
			self::CART_KEY => array(
				'group' => sanitize_key( $group ),
				'main'  => absint( $main_id ),
			),
		);
	}

	/**
	 * Restore bundle data from the session.
	 *
	 * @param array $item   Cart item.
	 * @param array $values Session values.
	 * @return array
	 */
	public function restore_from_session( $item, $values ) {
		if ( isset( $values[ self::CART_KEY ] ) && is_array( $values[ self::CART_KEY ] ) ) {
			$item[ self::CART_KEY ] = $values[ self::CART_KEY ];
		}

		return $item;
	}

	/**
	 * Show which bundle an item belongs to.
	 *
	 * @param array $data Item data shown under the name.
	 * @param array $item Cart item.
	 * @return array
	 */
	public function show_item_data( $data, $item ) {
		if ( empty( $item[ self::CART_KEY ]['main'] ) ) {
			return $data;
		}

		$main = wc_get_product( $item[ self::CART_KEY ]['main'] );

		if ( $main ) {
			$data[] = array(
				'key'   => __( 'Bundle', 'cobuyo-smart-bundles-for-woocommerce' ),
				/* translators: %s: main product name. */
				'value' => sprintf( __( '%s set', 'cobuyo-smart-bundles-for-woocommerce' ), $main->get_name() ),
			);
		}

		return $data;
	}


	/*
	|----------------------------------------------------------------------
	| 2. Discount
	|----------------------------------------------------------------------
	*/

	/**
	 * Add one negative fee for all complete bundles in the cart.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public function add_discount( $cart ) {
		if ( 'yes' !== Cobuyo_Settings::get( 'discount_enabled' ) ) {
			return;
		}

		$total = 0;

		foreach ( $this->get_groups( $cart ) as $group ) {
			$total += $this->group_discount( $group );
		}

		// Not rounded here: WooCommerce rounds after tax, so a fixed amount
		// in a tax-inclusive store comes out exact.
		if ( $total <= 0 ) {
			return;
		}

		$cart->fees_api()->add_fee(
			array(
				'id'        => self::FEE_ID,
				'name'      => Cobuyo_Settings::get( 'discount_label' ),
				'amount'    => -1 * $total,
				'taxable'   => wc_tax_enabled(),
				'tax_class' => '',
			)
		);
	}

	/**
	 * Cart items grouped by bundle.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array[] main, lines (cart items).
	 */
	private function get_groups( $cart ) {
		$groups = array();

		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item[ self::CART_KEY ]['group'] ) ) {
				continue;
			}

			$id = $item[ self::CART_KEY ]['group'];

			if ( ! isset( $groups[ $id ] ) ) {
				$groups[ $id ] = array(
					'main'  => (int) $item[ self::CART_KEY ]['main'],
					'lines' => array(),
				);
			}

			$groups[ $id ]['lines'][] = $item;
		}

		return $groups;
	}

	/**
	 * Discount for one bundle group (before tax).
	 *
	 * A "set" is one of every item. Two of each item = two sets, so the
	 * discount follows the smallest quantity in the group.
	 *
	 * @param array $group main, lines.
	 * @return float
	 */
	private function group_discount( array $group ) {
		$rule = $this->engine->get_discount( $group['main'] );

		if ( ! $rule['enabled'] || count( $group['lines'] ) < $rule['min'] ) {
			return 0;
		}

		$sets      = PHP_INT_MAX;
		$set_price = 0;
		$set_tax   = 0;

		foreach ( $group['lines'] as $line ) {
			$qty = max( 1, (int) $line['quantity'] );

			$sets       = min( $sets, $qty );
			$set_price += (float) $line['line_subtotal'] / $qty;
			$set_tax   += (float) $line['line_subtotal_tax'] / $qty;
		}

		if ( $set_price <= 0 || PHP_INT_MAX === $sets ) {
			return 0;
		}

		if ( 'percent' === $rule['type'] ) {
			$per_set = $set_price * $rule['value'] / 100;
		} else {
			$per_set = $rule['value'];

			// The fixed amount is entered as shoppers see prices. When those
			// include tax, take the tax out because the fee adds it back.
			if ( wc_tax_enabled() && wc_prices_include_tax() && $set_tax > 0 ) {
				$per_set = $per_set * $set_price / ( $set_price + $set_tax );
			}

			$per_set = min( $per_set, $set_price );
		}

		/**
		 * Filter the discount of one bundle in the cart.
		 *
		 * @param float $discount Discount before tax.
		 * @param array $group    main, lines.
		 * @param array $rule     enabled, type, value, min.
		 */
		return (float) apply_filters( 'cobuyo_group_discount', $per_set * $sets, $group, $rule );
	}


	/*
	|----------------------------------------------------------------------
	| 3. Orders
	|----------------------------------------------------------------------
	*/

	/**
	 * Remember the bundle on the order item (used for revenue reports).
	 *
	 * @param WC_Order_Item_Product $item     Order item.
	 * @param string                $cart_key Cart item key.
	 * @param array                 $values   Cart item.
	 */
	public function copy_to_order_item( $item, $cart_key, $values ) {
		if ( ! empty( $values[ self::CART_KEY ]['main'] ) ) {
			$item->add_meta_data( self::ITEM_KEY, absint( $values[ self::CART_KEY ]['main'] ), true );
		}
	}

	/**
	 * Mark our discount fee on the order.
	 *
	 * @param WC_Order_Item_Fee $item    Fee item.
	 * @param string            $fee_key Fee key.
	 * @param object            $fee     Fee from the cart.
	 */
	public function mark_fee( $item, $fee_key, $fee ) {
		if ( isset( $fee->id ) && self::FEE_ID === $fee->id ) {
			$item->add_meta_data( self::FEE_KEY, 'yes', true );
		}
	}

	/**
	 * Hide our technical meta on the order screen.
	 *
	 * @param array $keys Hidden keys.
	 * @return array
	 */
	public function hide_meta( $keys ) {
		$keys[] = self::ITEM_KEY;
		$keys[] = self::FEE_KEY;

		return $keys;
	}

	/**
	 * Learn product pairs once an order is paid.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function learn_from_order( $order_id, $from, $to, $order ) {
		if ( in_array( $to, Cobuyo_Engine::paid_statuses(), true ) && $this->engine->record_order( $order ) ) {
			$this->engine->flush_cache();
		}
	}
}
