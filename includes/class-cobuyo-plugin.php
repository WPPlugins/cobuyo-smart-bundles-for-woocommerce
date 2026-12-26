<?php
/**
 * Main plugin class: loads the parts, creates tables, shared helpers.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Plugin
 */
final class Cobuyo_Plugin {

	/**
	 * Single instance.
	 *
	 * @var Cobuyo_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Bundle engine.
	 *
	 * @var Cobuyo_Engine|null
	 */
	public $engine = null;

	/**
	 * Analytics.
	 *
	 * @var Cobuyo_Analytics|null
	 */
	public $analytics = null;

	/**
	 * Settings page.
	 *
	 * @var Cobuyo_Settings|null
	 */
	public $settings = null;

	/**
	 * Product edit screen tab.
	 *
	 * @var Cobuyo_Product_Meta|null
	 */
	public $product_meta = null;

	/**
	 * Storefront output.
	 *
	 * @var Cobuyo_Frontend|null
	 */
	public $frontend = null;

	/**
	 * Cart, discount and orders.
	 *
	 * @var Cobuyo_Cart|null
	 */
	public $cart = null;


	/*
	|----------------------------------------------------------------------
	| 1. Boot
	|----------------------------------------------------------------------
	*/

	/**
	 * Get (or create) the instance.
	 *
	 * @return Cobuyo_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Wire everything up.
	 */
	private function __construct() {
		// WooCommerce is required. Explain instead of failing.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_woocommerce' ) );
			return;
		}

		$this->load_files();
		self::maybe_upgrade();

		$this->engine       = new Cobuyo_Engine();
		$this->analytics    = new Cobuyo_Analytics();
		$this->settings     = new Cobuyo_Settings( $this->engine, $this->analytics );
		$this->product_meta = new Cobuyo_Product_Meta( $this->engine );
		$this->cart         = new Cobuyo_Cart( $this->engine, $this->analytics );
		$this->frontend     = new Cobuyo_Frontend( $this->engine, $this->analytics );
	}

	/**
	 * Include the class files.
	 */
	private function load_files() {
		$files = array(
			'class-cobuyo-settings.php',
			'class-cobuyo-engine.php',
			'class-cobuyo-analytics.php',
			'class-cobuyo-product-meta.php',
			'class-cobuyo-cart.php',
			'class-cobuyo-frontend.php',
		);

		foreach ( $files as $file ) {
			require_once COBUYO_PATH . 'includes/' . $file;
		}
	}


	/*
	|----------------------------------------------------------------------
	| 2. Install
	|----------------------------------------------------------------------
	*/

	/**
	 * Activation: create tables and schedule the daily clean-up.
	 */
	public static function activate() {
		self::create_tables();

		if ( ! wp_next_scheduled( 'cobuyo_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cobuyo_daily' );
		}
	}

	/**
	 * Deactivation: stop the scheduled task. Data stays.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'cobuyo_daily' );
	}

	/**
	 * Create or update tables when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( COBUYO_DB_VERSION !== get_option( 'cobuyo_db_version' ) ) {
			self::create_tables();
		}
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Short name: pairs, events or conversions.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'cobuyo_' . $name;
	}

	/**
	 * Create the three tables with dbDelta().
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$pairs   = self::table( 'pairs' );
		$events  = self::table( 'events' );
		$conv    = self::table( 'conversions' );

		// Products bought together in real orders (both directions).
		dbDelta(
			"CREATE TABLE {$pairs} (
				product_id bigint(20) unsigned NOT NULL,
				related_id bigint(20) unsigned NOT NULL,
				total int(10) unsigned NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (product_id,related_id),
				KEY product_total (product_id,total)
			) {$charset};"
		);

		// Daily counters: views, add-to-carts, items added.
		dbDelta(
			"CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				event varchar(20) NOT NULL,
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				total int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_event_product (day,event,product_id)
			) {$charset};"
		);

		// Paid orders that contain bundle items.
		dbDelta(
			"CREATE TABLE {$conv} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_id bigint(20) unsigned NOT NULL,
				revenue decimal(19,4) NOT NULL DEFAULT 0,
				discount decimal(19,4) NOT NULL DEFAULT 0,
				items int(10) unsigned NOT NULL DEFAULT 0,
				currency varchar(10) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY order_id (order_id),
				KEY created_at (created_at)
			) {$charset};"
		);

		update_option( 'cobuyo_db_version', COBUYO_DB_VERSION, false );
	}


	/*
	|----------------------------------------------------------------------
	| 3. Notices
	|----------------------------------------------------------------------
	*/

	/**
	 * WooCommerce is not active.
	 */
	public function notice_missing_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p><?php esc_html_e( 'Cobuyo needs WooCommerce. Please install and activate WooCommerce to show bundles.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>
		</div>
		<?php
	}


	/*
	|----------------------------------------------------------------------
	| 4. Icons
	|----------------------------------------------------------------------
	*/

	/**
	 * Inline SVG icon (24x24 stroke icons).
	 *
	 * @param string $name Icon name.
	 * @param int    $size Size in pixels.
	 * @return string
	 */
	public static function icon( $name, $size = 20 ) {
		$paths = array(
			'bundle'   => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'cart'     => '<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
			'check'    => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'tag'      => '<path d="M20 12l-8 8-9-9V3h8l9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
			'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
			'tools'    => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6z"/>',
			'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'money'    => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
			'bag'      => '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
			'refresh'  => '<path d="M20 11a8 8 0 0 0-14.9-3M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.9 3M20 20v-4h-4"/>',
			'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
			'trash'    => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
			'book'     => '<path d="M4 5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2V5z"/><path d="M4 19a2 2 0 0 1 2-2h14"/>',
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		return '<svg class="cobuyo-icon" width="' . absint( $size ) . '" height="' . absint( $size ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed SVG tags for wp_kses().
	 *
	 * @return array
	 */
	public static function svg_kses() {
		return array(
			'svg'    => array(
				'class'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => array( 'd' => true ),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}

	/**
	 * Echo an icon (escaped).
	 *
	 * @param string $name Icon name.
	 * @param int    $size Size.
	 */
	public static function the_icon( $name, $size = 20 ) {
		echo wp_kses( self::icon( $name, $size ), self::svg_kses() );
	}
}
