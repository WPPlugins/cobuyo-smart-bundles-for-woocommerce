<?php
/**
 * Bundle engine: decides which products go together.
 *
 * Order of sources for one product:
 *   1. Products picked by hand on the product edit screen.
 *   2. Products bought together in real paid orders (learned pairs).
 *   3. Fallback: cross-sells, upsells, best sellers of the same category.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Engine
 */
class Cobuyo_Engine {

	/**
	 * Product meta keys.
	 */
	const META_MODE     = '_cobuyo_mode';
	const META_IDS      = '_cobuyo_ids';
	const META_DISCOUNT = '_cobuyo_discount';

	/**
	 * Order meta: pairs from this order were counted.
	 */
	const ORDER_PAIRED = '_cobuyo_paired';

	/**
	 * Orders read per "Rebuild" request.
	 */
	const BATCH_SIZE = 50;

	/**
	 * More products than this in one order are not paired (bulk orders).
	 */
	const MAX_ORDER_PRODUCTS = 15;

	/**
	 * Hooks.
	 */
	public function __construct() {
		// Any product change can change bundles, so start a fresh cache.
		add_action( 'save_post_product', array( $this, 'flush_cache' ) );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'flush_cache' ) );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'flush_cache' ) );
	}


	/*
	|----------------------------------------------------------------------
	| 1. Bundle for a product
	|----------------------------------------------------------------------
	*/

	/**
	 * Products to show with a product (the product itself is not included).
	 *
	 * @param int $product_id Product ID.
	 * @return WC_Product[]
	 */
	public function get_bundle( $product_id ) {
		$product_id = absint( $product_id );
		$limit      = (int) Cobuyo_Settings::get( 'max_items' );
		$cache_key  = 'cobuyo_b_' . $product_id . '_' . $this->cache_version();
		$ids        = get_transient( $cache_key );

		if ( ! is_array( $ids ) ) {
			$ids = $this->find_ids( $product_id, $limit );
			set_transient( $cache_key, $ids, 12 * HOUR_IN_SECONDS );
		}

		/**
		 * Filter the product IDs suggested for a product.
		 *
		 * @param int[] $ids        Suggested product IDs.
		 * @param int   $product_id Product being viewed.
		 */
		$ids = (array) apply_filters( 'cobuyo_bundle_ids', $ids, $product_id );

		// Stock and prices can change after caching, so check again (cheap).
		$products = array();

		foreach ( $ids as $id ) {
			$item = wc_get_product( $id );

			if ( $item && $this->is_eligible( $item ) ) {
				$products[] = $item;
			}

			if ( count( $products ) >= $limit ) {
				break;
			}
		}

		return $products;
	}

	/**
	 * Find suggested IDs from all sources (not cached).
	 *
	 * @param int $product_id Product ID.
	 * @param int $limit      How many.
	 * @return int[]
	 */
	public function find_ids( $product_id, $limit ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return array();
		}

		$mode = $this->get_mode( $product_id );

		if ( 'off' === $mode ) {
			return array();
		}

		$found   = array();
		$exclude = array( $product_id );

		// A few extra candidates make up for products that turn out unavailable.
		$want = $limit + 4;

		// 1. Picked by hand.
		$this->collect( $found, $exclude, $this->get_manual_ids( $product_id ), $want );

		if ( 'manual' === $mode ) {
			return array_slice( $found, 0, $want );
		}

		// 2. Learned from orders.
		if ( 'yes' === Cobuyo_Settings::get( 'use_orders' ) && count( $found ) < $want ) {
			$this->collect( $found, $exclude, $this->get_learned_ids( $product_id, $want ), $want );
		}

		// 3. Fallback.
		$fallback = Cobuyo_Settings::get( 'fallback' );

		if ( 'linked' === $fallback && count( $found ) < $want ) {
			$this->collect( $found, $exclude, array_merge( $product->get_cross_sell_ids(), $product->get_upsell_ids() ), $want );
		}

		if ( in_array( $fallback, array( 'linked', 'category' ), true ) && count( $found ) < $want ) {
			$this->collect( $found, $exclude, $this->get_best_sellers( $product->get_category_ids(), $want * 2, array_merge( $exclude, $found ) ), $want );
		}

		// Small categories: finish with the best sellers of the whole store.
		if ( in_array( $fallback, array( 'linked', 'category' ), true ) && count( $found ) < $limit ) {
			$this->collect( $found, $exclude, $this->get_best_sellers( array(), $want * 2, array_merge( $exclude, $found ) ), $limit );
		}

		return array_slice( $found, 0, $want );
	}

	/**
	 * Add eligible, new IDs to the list.
	 *
	 * @param int[] $found   List so far (by reference).
	 * @param int[] $exclude IDs that may not be added.
	 * @param int[] $ids     Candidates.
	 * @param int   $want    Stop at this many.
	 */
	private function collect( array &$found, array $exclude, array $ids, $want ) {
		foreach ( $ids as $id ) {
			$id = absint( $id );

			if ( count( $found ) >= $want ) {
				return;
			}

			if ( ! $id || in_array( $id, $found, true ) || in_array( $id, $exclude, true ) ) {
				continue;
			}

			$candidate = wc_get_product( $id );

			if ( $candidate && $this->is_eligible( $candidate ) ) {
				$found[] = $id;
			}
		}
	}

	/**
	 * Bundle setting of a product: default, manual or off.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public function get_mode( $product_id ) {
		$mode = get_post_meta( $product_id, self::META_MODE, true );

		return in_array( $mode, array( 'default', 'manual', 'off' ), true ) ? $mode : 'default';
	}

	/**
	 * Products picked by hand.
	 *
	 * @param int $product_id Product ID.
	 * @return int[]
	 */
	public function get_manual_ids( $product_id ) {
		$ids = get_post_meta( $product_id, self::META_IDS, true );

		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	/**
	 * Can this product be shown and bought from a bundle?
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public function is_eligible( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if ( ! in_array( $product->get_type(), array( 'simple', 'variable' ), true ) ) {
			return false;
		}

		// Published, not password protected, visible in the catalog.
		if ( 'publish' !== $product->get_status() || '' !== $product->get_post_password() || 'hidden' === $product->get_catalog_visibility() ) {
			return false;
		}

		if ( 'yes' === Cobuyo_Settings::get( 'hide_out_of_stock' ) && ( ! $product->is_purchasable() || ! $product->is_in_stock() ) ) {
			return false;
		}

		if ( '' === $product->get_price() && ! $product->is_type( 'variable' ) ) {
			return false;
		}

		// A variable product needs at least one variation we can add directly.
		if ( $product->is_type( 'variable' ) && empty( $this->get_variation_options( $product ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Variations of a variable product that can be added in one click.
	 *
	 * Variations with an "Any …" attribute need the shopper to pick a value
	 * on the product page, so they are skipped.
	 *
	 * @param WC_Product_Variable $product Variable product.
	 * @return array[] id, label, price (display), attributes.
	 */
	public function get_variation_options( $product ) {
		$options = array();

		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );

			if ( ! $variation || ! $variation->exists() || 'publish' !== $variation->get_status() || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
				continue;
			}

			$attributes = $variation->get_variation_attributes();

			if ( in_array( '', $attributes, true ) ) {
				continue;
			}

			$options[] = array(
				'id'         => $variation->get_id(),
				'label'      => wc_get_formatted_variation( $variation, true, false, false ),
				'price'      => (float) wc_get_price_to_display( $variation ),
				'regular'    => (float) wc_get_price_to_display( $variation, array( 'price' => $variation->get_regular_price() ) ),
				'attributes' => $attributes,
				'image'      => $variation->get_image_id() ? wp_get_attachment_image_url( $variation->get_image_id(), 'woocommerce_thumbnail' ) : '',
			);
		}

		return $options;
	}


	/*
	|----------------------------------------------------------------------
	| 2. Discount
	|----------------------------------------------------------------------
	*/

	/**
	 * Discount used for a bundle that starts at this product.
	 *
	 * @param int $product_id Main product ID.
	 * @return array enabled, type, value, min.
	 */
	public function get_discount( $product_id ) {
		$type     = Cobuyo_Settings::get( 'discount_type' );
		$value    = (float) Cobuyo_Settings::get( 'discount_value' );
		$override = get_post_meta( $product_id, self::META_DISCOUNT, true );

		if ( '' !== $override && is_numeric( $override ) ) {
			$value = (float) $override;
		}

		if ( 'percent' === $type ) {
			$value = min( 100, $value );
		}

		return array(
			'enabled' => 'yes' === Cobuyo_Settings::get( 'discount_enabled' ) && $value > 0,
			'type'    => $type,
			'value'   => max( 0, $value ),
			'min'     => (int) Cobuyo_Settings::get( 'discount_min_items' ),
		);
	}


	/*
	|----------------------------------------------------------------------
	| 3. Learned pairs
	|----------------------------------------------------------------------
	*/

	/**
	 * Products bought together with this one, strongest first.
	 *
	 * @param int $product_id Product ID.
	 * @param int $limit      How many.
	 * @return int[]
	 */
	public function get_learned_ids( $product_id, $limit ) {
		global $wpdb;

		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT related_id FROM %i WHERE product_id = %d AND total >= %d ORDER BY total DESC, updated_at DESC LIMIT %d',
				Cobuyo_Plugin::table( 'pairs' ),
				$product_id,
				(int) Cobuyo_Settings::get( 'min_pair_count' ),
				$limit
			)
		);

		return array_map( 'absint', (array) $rows );
	}

	/**
	 * Count the products of one order as bought together.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $force Count even if the order was counted before.
	 * @return bool True when pairs were counted.
	 */
	public function record_order( $order, $force = false ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}

		if ( ! $force && 'yes' === $order->get_meta( self::ORDER_PAIRED ) ) {
			return false;
		}

		$ids = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			// Variations count as their parent product.
			$id = $item->get_product_id();

			if ( $id ) {
				$ids[ $id ] = true;
			}
		}

		$ids = array_keys( $ids );

		$order->update_meta_data( self::ORDER_PAIRED, 'yes' );
		$order->save_meta_data();

		if ( count( $ids ) < 2 || count( $ids ) > self::MAX_ORDER_PRODUCTS ) {
			return false;
		}

		foreach ( $ids as $a ) {
			foreach ( $ids as $b ) {
				if ( $a !== $b ) {
					$this->add_pair( $a, $b );
				}
			}
		}

		return true;
	}

	/**
	 * +1 for one direction of a pair.
	 *
	 * @param int $product_id Product.
	 * @param int $related_id Bought with.
	 */
	private function add_pair( $product_id, $related_id ) {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (product_id, related_id, total, updated_at) VALUES (%d, %d, 1, %s) ON DUPLICATE KEY UPDATE total = total + 1, updated_at = VALUES(updated_at)',
				Cobuyo_Plugin::table( 'pairs' ),
				$product_id,
				$related_id,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * One step of "Rebuild from orders".
	 *
	 * Page 1 empties the pairs table, then every page reads one batch of
	 * paid orders (oldest first) inside the order history window.
	 *
	 * @param int $page Batch number, starting at 1.
	 * @return array page, orders, done, pairs.
	 */
	public function rebuild_batch( $page ) {
		global $wpdb;

		$page = max( 1, (int) $page );

		if ( 1 === $page ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Cobuyo_Plugin::table( 'pairs' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_option( 'cobuyo_rebuild_orders', 0, false );
		}

		$days = (int) Cobuyo_Settings::get( 'lookback_days' );

		$order_ids = wc_get_orders(
			array(
				'status'       => self::paid_statuses(),
				'type'         => 'shop_order',
				'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
				'limit'        => self::BATCH_SIZE,
				'paged'        => $page,
				'orderby'      => 'date',
				'order'        => 'ASC',
				'return'       => 'ids',
			)
		);

		foreach ( $order_ids as $order_id ) {
			$this->record_order( wc_get_order( $order_id ), true );
		}

		$read = (int) get_option( 'cobuyo_rebuild_orders', 0 ) + count( $order_ids );
		update_option( 'cobuyo_rebuild_orders', $read, false );

		$done = count( $order_ids ) < self::BATCH_SIZE;

		if ( $done ) {
			update_option(
				'cobuyo_last_rebuild',
				array(
					'time'   => time(),
					'orders' => $read,
				),
				false
			);

			$this->flush_cache();
		}

		$stats = $this->get_pair_stats();

		return array(
			'page'   => $page,
			'orders' => $read,
			'done'   => $done,
			'pairs'  => $stats['pairs'],
		);
	}

	/**
	 * How many pairs and products are learned.
	 *
	 * @return array pairs, products.
	 */
	public function get_pair_stats() {
		global $wpdb;

		$table = Cobuyo_Plugin::table( 'pairs' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$pairs    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id < related_id', $table ) );
		$products = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT product_id) FROM %i', $table ) );
		// phpcs:enable

		return array(
			'pairs'    => $pairs,
			'products' => $products,
		);
	}

	/**
	 * Strongest pairs (each pair once).
	 *
	 * @param int $limit How many.
	 * @return array[]
	 */
	public function get_top_pairs( $limit ) {
		global $wpdb;

		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT product_id, related_id, total FROM %i WHERE product_id < related_id ORDER BY total DESC LIMIT %d',
				Cobuyo_Plugin::table( 'pairs' ),
				$limit
			),
			ARRAY_A
		);
	}


	/*
	|----------------------------------------------------------------------
	| 4. Fallback and cart suggestions
	|----------------------------------------------------------------------
	*/

	/**
	 * Best sellers, of some categories or of the whole store.
	 *
	 * @param int[] $categories Category IDs, or empty for the whole store.
	 * @param int   $limit      How many.
	 * @param int[] $exclude    IDs to skip.
	 * @return int[]
	 */
	private function get_best_sellers( array $categories, $limit, array $exclude ) {
		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => $limit,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'post__not_in'        => array_map( 'absint', $exclude ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			'meta_key'            => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'             => 'meta_value_num',
			'order'               => 'DESC',
		);

		if ( ! empty( $categories ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => array_map( 'absint', $categories ),
				),
			);
		}

		$query = new WP_Query( $args );

		return array_map( 'absint', $query->posts );
	}

	/**
	 * Products that go with what is in the cart.
	 *
	 * @param int[] $cart_ids Product IDs in the cart (parents).
	 * @param int   $limit    How many.
	 * @return WC_Product[]
	 */
	public function get_cart_suggestions( array $cart_ids, $limit ) {
		global $wpdb;

		$cart_ids = array_values( array_unique( array_filter( array_map( 'absint', $cart_ids ) ) ) );

		if ( empty( $cart_ids ) ) {
			return array();
		}

		$candidates = array();

		// Learned pairs of every cart product, strongest overall first.
		if ( 'yes' === Cobuyo_Settings::get( 'use_orders' ) ) {
			$in = implode( ', ', array_fill( 0, count( $cart_ids ), '%d' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in only holds %d placeholders; values are passed as one array.
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT related_id FROM %i WHERE product_id IN ( {$in} ) AND total >= %d GROUP BY related_id ORDER BY SUM(total) DESC LIMIT %d",
					array_merge( array( Cobuyo_Plugin::table( 'pairs' ) ), $cart_ids, array( (int) Cobuyo_Settings::get( 'min_pair_count' ), $limit * 3 ) )
				)
			);
			// phpcs:enable

			$candidates = array_map( 'absint', (array) $rows );
		}

		// Then hand-picked bundles and cross-sells of the cart products.
		foreach ( $cart_ids as $id ) {
			$candidates = array_merge( $candidates, $this->get_manual_ids( $id ) );

			$product = wc_get_product( $id );

			if ( $product ) {
				$candidates = array_merge( $candidates, $product->get_cross_sell_ids() );
			}
		}

		$found = array();
		$this->collect( $found, $cart_ids, $candidates, $limit );

		/**
		 * Filter the product IDs suggested under the cart.
		 *
		 * @param int[] $found    Suggested IDs.
		 * @param int[] $cart_ids Products in the cart.
		 */
		$found = (array) apply_filters( 'cobuyo_cart_suggestion_ids', $found, $cart_ids );

		return array_values( array_filter( array_map( 'wc_get_product', array_slice( $found, 0, $limit ) ) ) );
	}


	/*
	|----------------------------------------------------------------------
	| 5. Cache and helpers
	|----------------------------------------------------------------------
	*/

	/**
	 * Current cache version. Bumping it makes every cached bundle stale.
	 *
	 * @return int
	 */
	private function cache_version() {
		return (int) get_option( 'cobuyo_cache_version', 1 );
	}

	/**
	 * Start a fresh bundle cache (old entries simply expire).
	 */
	public function flush_cache() {
		update_option( 'cobuyo_cache_version', $this->cache_version() + 1, true );
	}

	/**
	 * Order statuses that count as paid.
	 *
	 * @return string[]
	 */
	public static function paid_statuses() {
		return function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
	}
}
