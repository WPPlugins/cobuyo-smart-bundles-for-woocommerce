<?php
/**
 * Analytics: daily counters, revenue from bundles, report and CSV export.
 *
 * No personal data is stored: only dates, product IDs, counts and order
 * totals.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Analytics
 */
class Cobuyo_Analytics {

	/**
	 * Event names.
	 */
	const VIEW = 'view';
	const ADD  = 'add';
	const ITEM = 'item';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_status_changed', array( $this, 'track_order' ), 20, 4 );
		add_action( 'cobuyo_daily', array( $this, 'cleanup' ) );
	}

	/**
	 * Is collecting turned on?
	 *
	 * @return bool
	 */
	public function enabled() {
		return 'yes' === Cobuyo_Settings::get( 'analytics' );
	}


	/*
	|----------------------------------------------------------------------
	| 1. Counting
	|----------------------------------------------------------------------
	*/

	/**
	 * Add to today's counter.
	 *
	 * @param string $event      view, add or item.
	 * @param int    $product_id Product ID.
	 * @param int    $amount     How much to add.
	 */
	public function record( $event, $product_id, $amount = 1 ) {
		global $wpdb;

		if ( ! $this->enabled() || ! in_array( $event, array( self::VIEW, self::ADD, self::ITEM ), true ) ) {
			return;
		}

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (day, event, product_id, total) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE total = total + VALUES(total)',
				Cobuyo_Plugin::table( 'events' ),
				current_time( 'Y-m-d' ),
				$event,
				absint( $product_id ),
				max( 1, (int) $amount )
			)
		);
	}

	/**
	 * Save or remove an order's bundle revenue when its status changes.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function track_order( $order_id, $from, $to, $order ) {
		global $wpdb;

		$table = Cobuyo_Plugin::table( 'conversions' );

		// Cancelled, refunded or failed orders no longer count.
		if ( in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			$wpdb->delete( $table, array( 'order_id' => absint( $order_id ) ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}

		if ( ! $this->enabled() || ! in_array( $to, Cobuyo_Engine::paid_statuses(), true ) || ! $order instanceof WC_Order ) {
			return;
		}

		$revenue = 0;
		$items   = 0;

		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && $item->get_meta( Cobuyo_Cart::ITEM_KEY ) ) {
				$revenue += (float) $item->get_total();
				$items   += (int) $item->get_quantity();
			}
		}

		if ( $items < 1 ) {
			return;
		}

		$discount = 0;

		foreach ( $order->get_fees() as $fee ) {
			if ( 'yes' === $fee->get_meta( Cobuyo_Cart::FEE_KEY ) ) {
				$discount += abs( (float) $fee->get_total() );
			}
		}

		$created = $order->get_date_created();

		// INSERT IGNORE: an order is counted once, even if it is paid twice.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (order_id, revenue, discount, items, currency, created_at) VALUES (%d, %f, %f, %d, %s, %s)',
				$table,
				absint( $order_id ),
				max( 0, $revenue - $discount ),
				$discount,
				$items,
				$order->get_currency(),
				$created ? gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) : current_time( 'mysql', true )
			)
		);
	}


	/*
	|----------------------------------------------------------------------
	| 2. Report
	|----------------------------------------------------------------------
	*/

	/**
	 * Everything the Analytics tab shows.
	 *
	 * @param int $days 7, 30 or 90.
	 * @return array totals, daily, top_bundles, top_items.
	 */
	public function get_report( $days ) {
		global $wpdb;

		$days   = max( 1, (int) $days );
		$events = Cobuyo_Plugin::table( 'events' );
		$conv   = Cobuyo_Plugin::table( 'conversions' );
		$start  = gmdate( 'Y-m-d', current_time( 'timestamp' ) - ( $days - 1 ) * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Local day boundaries.
		$utc    = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$sums = $wpdb->get_results(
			$wpdb->prepare( 'SELECT event, SUM(total) AS total FROM %i WHERE day >= %s GROUP BY event', $events, $start ),
			OBJECT_K
		);

		$orders = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COUNT(*) AS orders, COALESCE(SUM(revenue),0) AS revenue, COALESCE(SUM(discount),0) AS discount, COALESCE(SUM(items),0) AS items FROM %i WHERE created_at >= %s', $conv, $utc ),
			ARRAY_A
		);

		$per_day = $wpdb->get_results(
			$wpdb->prepare( 'SELECT day, event, SUM(total) AS total FROM %i WHERE day >= %s AND event IN (%s, %s) GROUP BY day, event', $events, $start, self::VIEW, self::ADD ),
			ARRAY_A
		);

		$top_bundles = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, SUM(CASE WHEN event = %s THEN total ELSE 0 END) AS views, SUM(CASE WHEN event = %s THEN total ELSE 0 END) AS adds FROM %i WHERE day >= %s AND event IN (%s, %s) GROUP BY product_id ORDER BY adds DESC, views DESC LIMIT 10',
				self::VIEW,
				self::ADD,
				$events,
				$start,
				self::VIEW,
				self::ADD
			),
			ARRAY_A
		);

		$top_items = $wpdb->get_results(
			$wpdb->prepare( 'SELECT product_id, SUM(total) AS total FROM %i WHERE day >= %s AND event = %s GROUP BY product_id ORDER BY total DESC LIMIT 10', $events, $start, self::ITEM ),
			ARRAY_A
		);
		// phpcs:enable

		// One row for every day, also days without data.
		$daily = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day           = gmdate( 'Y-m-d', current_time( 'timestamp' ) - $i * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			$daily[ $day ] = array(
				'day'   => $day,
				'views' => 0,
				'adds'  => 0,
			);
		}

		foreach ( (array) $per_day as $row ) {
			if ( isset( $daily[ $row['day'] ] ) ) {
				$daily[ $row['day'] ][ self::VIEW === $row['event'] ? 'views' : 'adds' ] = (int) $row['total'];
			}
		}

		return array(
			'totals'      => array(
				'views'    => isset( $sums[ self::VIEW ] ) ? (int) $sums[ self::VIEW ]->total : 0,
				'adds'     => isset( $sums[ self::ADD ] ) ? (int) $sums[ self::ADD ]->total : 0,
				'orders'   => (int) $orders['orders'],
				'items'    => (int) $orders['items'],
				'revenue'  => (float) $orders['revenue'],
				'discount' => (float) $orders['discount'],
			),
			'daily'       => array_values( $daily ),
			'top_bundles' => (array) $top_bundles,
			'top_items'   => (array) $top_items,
		);
	}

	/**
	 * Send the report as a CSV download.
	 *
	 * @param int $days Period.
	 */
	public function export_csv( $days ) {
		$report = $this->get_report( $days );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cobuyo-analytics-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		fputcsv( $out, array( 'Date', 'Bundle views', 'Bundles added to cart' ) );

		foreach ( $report['daily'] as $row ) {
			fputcsv( $out, array( $row['day'], $row['views'], $row['adds'] ) );
		}

		fputcsv( $out, array() );
		fputcsv( $out, array( 'Top bundles', 'Views', 'Added' ) );

		foreach ( $report['top_bundles'] as $row ) {
			fputcsv( $out, array( $this->csv_name( $row['product_id'] ), $row['views'], $row['adds'] ) );
		}

		fputcsv( $out, array() );
		fputcsv( $out, array( 'Orders with bundles', 'Items sold', 'Revenue', 'Discount' ) );
		fputcsv(
			$out,
			array(
				$report['totals']['orders'],
				$report['totals']['items'],
				wc_format_decimal( $report['totals']['revenue'], wc_get_price_decimals() ),
				wc_format_decimal( $report['totals']['discount'], wc_get_price_decimals() ),
			)
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Product name for the CSV, safe against spreadsheet formulas.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private function csv_name( $product_id ) {
		$product = wc_get_product( $product_id );
		$name    = $product ? $product->get_name() : '#' . absint( $product_id );

		// A cell starting with = + - @ could run as a formula in Excel.
		if ( preg_match( '/^[=+\-@\t\r]/', $name ) ) {
			$name = "'" . $name;
		}

		return $name;
	}


	/*
	|----------------------------------------------------------------------
	| 3. Clean-up
	|----------------------------------------------------------------------
	*/

	/**
	 * Delete all analytics.
	 */
	public function clear() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Cobuyo_Plugin::table( 'events' ) ) );
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Cobuyo_Plugin::table( 'conversions' ) ) );
		// phpcs:enable
	}

	/**
	 * Daily: drop counters older than about a year so the table stays small.
	 */
	public function cleanup() {
		global $wpdb;

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'DELETE FROM %i WHERE day < %s',
				Cobuyo_Plugin::table( 'events' ),
				gmdate( 'Y-m-d', time() - 400 * DAY_IN_SECONDS )
			)
		);
	}
}
