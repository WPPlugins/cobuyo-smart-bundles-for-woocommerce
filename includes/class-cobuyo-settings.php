<?php
/**
 * Settings: schema, admin page (Settings, Analytics, Tools) and handlers.
 *
 * Every setting is stored in one option: "cobuyo_settings".
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Settings
 */
class Cobuyo_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'cobuyo_settings';

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'cobuyo';

	/**
	 * Who may change settings.
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Nonce actions.
	 */
	const NONCE_SAVE    = 'cobuyo_save_settings';
	const NONCE_TOOLS   = 'cobuyo_tools';
	const NONCE_EXPORT  = 'cobuyo_export';
	const NONCE_CLEAR   = 'cobuyo_clear_stats';
	const NONCE_REBUILD = 'cobuyo_rebuild';

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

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

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_cobuyo_save_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_cobuyo_clear_stats', array( $this, 'handle_clear_stats' ) );
		add_action( 'admin_post_cobuyo_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_cobuyo_flush_cache', array( $this, 'handle_flush_cache' ) );
		add_action( 'wp_ajax_cobuyo_rebuild', array( $this, 'ajax_rebuild' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COBUYO_FILE ), array( $this, 'action_links' ) );
	}


	/*
	|----------------------------------------------------------------------
	| 1. Schema
	|----------------------------------------------------------------------
	*/

	/**
	 * All settings with type, default, label and help text.
	 *
	 * @return array
	 */
	public static function get_schema() {
		return array(

			/* ---------- Product page ---------- */
			'enabled'            => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Show bundles', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Show the "Frequently bought together" box on product pages.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'position'           => array(
				'type'    => 'select',
				'default' => 'after_summary',
				'label'   => __( 'Position', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Where the box appears on the product page. The Cobuyo block and [cobuyo_bundle] shortcode always work.', 'cobuyo-smart-bundles-for-woocommerce' ),
				'choices' => array(
					'after_cart'     => __( 'Below the "Add to cart" button', 'cobuyo-smart-bundles-for-woocommerce' ),
					'after_summary'  => __( 'Below the product summary (above the tabs)', 'cobuyo-smart-bundles-for-woocommerce' ),
					'before_related' => __( 'Above related products', 'cobuyo-smart-bundles-for-woocommerce' ),
					'tab'            => __( 'In its own product tab', 'cobuyo-smart-bundles-for-woocommerce' ),
					'none'           => __( 'Only where I add the block or shortcode', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
			),
			'layout'             => array(
				'type'    => 'select',
				'default' => 'cards',
				'label'   => __( 'Layout', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Cards show product images side by side with plus signs. List is compact and fits narrow columns.', 'cobuyo-smart-bundles-for-woocommerce' ),
				'choices' => array(
					'cards' => __( 'Cards with plus signs', 'cobuyo-smart-bundles-for-woocommerce' ),
					'list'  => __( 'Compact list', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
			),
			'max_items'          => array(
				'type'    => 'number',
				'default' => 3,
				'min'     => 1,
				'max'     => 6,
				'label'   => __( 'Products to suggest', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'How many extra products the bundle shows, not counting the product itself.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'include_main'       => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Include this product', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Show the product being viewed as the first item ("This item").', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'preselect'          => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Tick all items', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Every item starts selected. Shoppers can untick what they do not want.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'title'              => array(
				'type'    => 'text',
				'default' => __( 'Frequently bought together', 'cobuyo-smart-bundles-for-woocommerce' ),
				'label'   => __( 'Title', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Heading of the bundle box.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'button_text'        => array(
				'type'    => 'text',
				'default' => __( 'Add {count} to cart', 'cobuyo-smart-bundles-for-woocommerce' ),
				'label'   => __( 'Button text', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( '{count} is replaced with the number of selected items.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'accent_color'       => array(
				'type'    => 'color',
				'default' => '#0f766e',
				'label'   => __( 'Accent color', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Used for the button, checkboxes and savings badge.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),

			/* ---------- Which products ---------- */
			'use_orders'         => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Learn from orders', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Suggest products that customers really bought together. Every new paid order updates the pairs automatically.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'min_pair_count'     => array(
				'type'    => 'number',
				'default' => 2,
				'min'     => 1,
				'max'     => 50,
				'label'   => __( 'Minimum orders together', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Two products are paired only after they were bought together in at least this many orders.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'lookback_days'      => array(
				'type'    => 'number',
				'default' => 365,
				'min'     => 30,
				'max'     => 1095,
				'label'   => __( 'Order history (days)', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'How far back "Rebuild from orders" looks in Tools.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'fallback'           => array(
				'type'    => 'select',
				'default' => 'linked',
				'label'   => __( 'When there is not enough data', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'New stores have few orders. Fill the empty places with these products.', 'cobuyo-smart-bundles-for-woocommerce' ),
				'choices' => array(
					'linked'   => __( 'Cross-sells and upsells, then best sellers of the same category', 'cobuyo-smart-bundles-for-woocommerce' ),
					'category' => __( 'Best sellers of the same category', 'cobuyo-smart-bundles-for-woocommerce' ),
					'none'     => __( 'Nothing (only manual and learned bundles)', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
			),
			'hide_out_of_stock'  => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Skip unavailable products', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Never suggest products that are out of stock or cannot be bought.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),

			/* ---------- Discount ---------- */
			'discount_enabled'   => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Bundle discount', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Give a discount when products are bought together from the bundle box.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'discount_type'      => array(
				'type'    => 'select',
				'default' => 'percent',
				'label'   => __( 'Discount type', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Percentage of the bundle price, or a fixed amount off each bundle.', 'cobuyo-smart-bundles-for-woocommerce' ),
				'choices' => array(
					'percent' => __( 'Percentage (%)', 'cobuyo-smart-bundles-for-woocommerce' ),
					'fixed'   => __( 'Fixed amount per bundle', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
			),
			'discount_value'     => array(
				'type'    => 'decimal',
				'default' => 10,
				'min'     => 0,
				'max'     => 100000,
				'label'   => __( 'Discount', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'For example 10 = 10% off, or 10 off in your store currency. Each product can use its own value.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'discount_min_items' => array(
				'type'    => 'number',
				'default' => 2,
				'min'     => 2,
				'max'     => 7,
				'label'   => __( 'Items needed', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'The discount applies when at least this many items from one bundle are in the cart.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'discount_label'     => array(
				'type'    => 'text',
				'default' => __( 'Bundle discount', 'cobuyo-smart-bundles-for-woocommerce' ),
				'label'   => __( 'Discount label', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Name of the discount line in the cart, checkout and order.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'show_savings'       => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Show savings', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Show the old total and "You save" in the bundle box.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),

			/* ---------- Cart ---------- */
			'cart_suggestions'   => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Cart suggestions', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Below the cart, suggest products that go with what is already in the cart.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'cart_title'         => array(
				'type'    => 'text',
				'default' => __( 'Complete your order', 'cobuyo-smart-bundles-for-woocommerce' ),
				'label'   => __( 'Cart title', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Heading of the suggestions under the cart.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'cart_max'           => array(
				'type'    => 'number',
				'default' => 4,
				'min'     => 1,
				'max'     => 8,
				'label'   => __( 'Cart suggestions to show', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'How many products appear under the cart.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),

			/* ---------- Data ---------- */
			'analytics'          => array(
				'type'    => 'toggle',
				'default' => 'yes',
				'label'   => __( 'Collect analytics', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Count bundle views, add-to-carts and revenue. No personal data is stored.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
			'delete_data'        => array(
				'type'    => 'toggle',
				'default' => 'no',
				'label'   => __( 'Delete data on uninstall', 'cobuyo-smart-bundles-for-woocommerce' ),
				'desc'    => __( 'Remove settings, pairs and analytics when the plugin is deleted.', 'cobuyo-smart-bundles-for-woocommerce' ),
			),
		);
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return wp_list_pluck( self::get_schema(), 'default' );
	}

	/**
	 * Read one setting, or all of them.
	 *
	 * @param string|null $key Setting key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::get_defaults() );
		}

		if ( null === $key ) {
			return self::$cache;
		}

		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Forget the cached settings (after saving).
	 */
	public static function reset_cache() {
		self::$cache = null;
	}


	/*
	|----------------------------------------------------------------------
	| 2. Menu, assets, links
	|----------------------------------------------------------------------
	*/

	/**
	 * WooCommerce → Cobuyo.
	 */
	public function register_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cobuyo Bundles', 'cobuyo-smart-bundles-for-woocommerce' ),
			__( 'Cobuyo Bundles', 'cobuyo-smart-bundles-for-woocommerce' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Admin CSS/JS only on our own page.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		// admin.css – layout of the Cobuyo settings, analytics and tools screens.
		wp_enqueue_style( 'cobuyo-admin', COBUYO_URL . 'assets/css/admin.css', array(), COBUYO_VERSION );

		// admin.js – show/hide fields, color code, "Rebuild from orders" progress.
		wp_enqueue_script( 'cobuyo-admin', COBUYO_URL . 'assets/js/admin.js', array(), COBUYO_VERSION, true );

		wp_localize_script(
			'cobuyo-admin',
			'cobuyoAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_REBUILD ),
				'i18n'    => array(
					/* translators: %d: number of orders read so far. */
					'progress' => __( 'Reading orders… %d done', 'cobuyo-smart-bundles-for-woocommerce' ),
					/* translators: 1: orders read, 2: product pairs found. */
					'done'     => __( 'Done. %1$d orders read, %2$d product pairs found.', 'cobuyo-smart-bundles-for-woocommerce' ),
					'error'    => __( 'Something went wrong. Please reload the page and try again.', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'cobuyo-smart-bundles-for-woocommerce' ) )
		);

		return $links;
	}

	/**
	 * URL of our admin page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG ), $args ), admin_url( 'admin.php' ) );
	}


	/*
	|----------------------------------------------------------------------
	| 3. Page
	|----------------------------------------------------------------------
	*/

	/**
	 * Header, tabs and the active tab.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cobuyo-smart-bundles-for-woocommerce' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$notice = isset( $_GET['cobuyo-notice'] ) ? sanitize_key( wp_unslash( $_GET['cobuyo-notice'] ) ) : '';
		// phpcs:enable

		$tabs = array(
			'settings'  => array( __( 'Settings', 'cobuyo-smart-bundles-for-woocommerce' ), 'settings' ),
			'analytics' => array( __( 'Analytics', 'cobuyo-smart-bundles-for-woocommerce' ), 'chart' ),
			'tools'     => array( __( 'Tools', 'cobuyo-smart-bundles-for-woocommerce' ), 'tools' ),
		);

		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'settings';
		}

		$notices = array(
			'saved'   => __( 'Settings saved.', 'cobuyo-smart-bundles-for-woocommerce' ),
			'cleared' => __( 'Analytics deleted.', 'cobuyo-smart-bundles-for-woocommerce' ),
			'flushed' => __( 'Bundle cache cleared. Product pages now show fresh bundles.', 'cobuyo-smart-bundles-for-woocommerce' ),
		);
		?>
		<div class="wrap cobuyo-admin">

			<!-- Header -->
			<header class="cobuyo-header">
				<span class="cobuyo-header__logo"><?php self::the_icon( 'bundle', 24 ); ?></span>
				<div>
					<h1><?php esc_html_e( 'Cobuyo – Frequently Bought Together', 'cobuyo-smart-bundles-for-woocommerce' ); ?></h1>
					<p><?php esc_html_e( 'Smart bundles that learn from your orders and grow every cart.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>
				</div>
				<span class="cobuyo-header__version">v<?php echo esc_html( COBUYO_VERSION ); ?></span>
			</header>

			<hr class="wp-header-end">

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div>
			<?php endif; ?>

			<!-- Tabs -->
			<nav class="cobuyo-tabs" aria-label="<?php esc_attr_e( 'Cobuyo sections', 'cobuyo-smart-bundles-for-woocommerce' ); ?>">
				<?php foreach ( $tabs as $slug => $data ) : ?>
					<a href="<?php echo esc_url( self::page_url( array( 'tab' => $slug ) ) ); ?>" class="cobuyo-tabs__item<?php echo $slug === $tab ? ' is-active' : ''; ?>" <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>>
						<?php self::the_icon( $data[1], 16 ); ?>
						<?php echo esc_html( $data[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'analytics' === $tab ) {
				$this->render_analytics();
			} elseif ( 'tools' === $tab ) {
				$this->render_tools();
			} else {
				$this->render_settings();
			}
			?>

		</div>
		<?php
	}


	/*
	|----------------------------------------------------------------------
	| 4. Settings tab
	|----------------------------------------------------------------------
	*/

	/**
	 * Settings form and help box.
	 */
	private function render_settings() {
		?>
		<div class="cobuyo-layout">

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cobuyo-form">
				<input type="hidden" name="action" value="cobuyo_save_settings">
				<?php wp_nonce_field( self::NONCE_SAVE, 'cobuyo_nonce' ); ?>

				<?php
				$this->render_card( __( 'Product Page', 'cobuyo-smart-bundles-for-woocommerce' ), 'bundle', array( 'enabled', 'position', 'layout', 'max_items', 'include_main', 'preselect', 'title', 'button_text', 'accent_color' ) );
				$this->render_card( __( 'Which Products', 'cobuyo-smart-bundles-for-woocommerce' ), 'refresh', array( 'use_orders', 'min_pair_count', 'lookback_days', 'fallback', 'hide_out_of_stock' ) );
				$this->render_card( __( 'Bundle Discount', 'cobuyo-smart-bundles-for-woocommerce' ), 'tag', array( 'discount_enabled', 'discount_type', 'discount_value', 'discount_min_items', 'discount_label', 'show_savings' ) );
				$this->render_card( __( 'Cart Suggestions', 'cobuyo-smart-bundles-for-woocommerce' ), 'cart', array( 'cart_suggestions', 'cart_title', 'cart_max' ) );
				$this->render_card( __( 'Data', 'cobuyo-smart-bundles-for-woocommerce' ), 'chart', array( 'analytics', 'delete_data' ) );
				?>

				<p class="cobuyo-submit">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save changes', 'cobuyo-smart-bundles-for-woocommerce' ); ?></button>
				</p>
			</form>

			<!-- Side: how it chooses products -->
			<aside class="cobuyo-side">
				<div class="cobuyo-card">
					<h2 class="cobuyo-card__title">
						<span class="cobuyo-card__icon"><?php self::the_icon( 'book', 18 ); ?></span>
						<?php esc_html_e( 'How bundles are chosen', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
					</h2>

					<ol class="cobuyo-steps">
						<li><?php esc_html_e( 'Products you pick by hand on the product edit screen (Product data → Cobuyo).', 'cobuyo-smart-bundles-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Products customers really bought together, learned from paid orders.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Cross-sells, upsells and best sellers of the same category fill any empty place.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></li>
					</ol>

					<p class="description"><?php esc_html_e( 'Existing store? Open Tools and click "Rebuild from orders" once to learn from your past orders.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>
				</div>

				<div class="cobuyo-card">
					<h2 class="cobuyo-card__title">
						<span class="cobuyo-card__icon"><?php self::the_icon( 'plus', 18 ); ?></span>
						<?php esc_html_e( 'Show it anywhere', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
					</h2>

					<ul class="cobuyo-steps">
						<li><?php esc_html_e( 'Block editor: add the "Cobuyo Bundle" block.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></li>
						<li><?php esc_html_e( 'Shortcode on a product page:', 'cobuyo-smart-bundles-for-woocommerce' ); ?> <code>[cobuyo_bundle]</code></li>
						<li><?php esc_html_e( 'Shortcode for any product:', 'cobuyo-smart-bundles-for-woocommerce' ); ?> <code>[cobuyo_bundle id="123"]</code></li>
					</ul>
				</div>
			</aside>

		</div>
		<?php
	}

	/**
	 * Settings card.
	 *
	 * @param string $title  Card title.
	 * @param string $icon   Icon name.
	 * @param array  $fields Setting keys.
	 */
	private function render_card( $title, $icon, array $fields ) {
		?>
		<div class="cobuyo-card">
			<h2 class="cobuyo-card__title">
				<span class="cobuyo-card__icon"><?php self::the_icon( $icon, 18 ); ?></span>
				<?php echo esc_html( $title ); ?>
			</h2>

			<?php
			foreach ( $fields as $key ) {
				$this->render_field( $key );
			}
			?>
		</div>
		<?php
	}

	/**
	 * One field from the schema.
	 *
	 * @param string $key Setting key.
	 */
	private function render_field( $key ) {
		$schema = self::get_schema();
		$field  = $schema[ $key ];
		$id     = 'cobuyo-' . str_replace( '_', '-', $key );
		$name   = 'cobuyo[' . $key . ']';
		$value  = self::get( $key );

		// Fields that depend on a toggle are hidden by admin.js when it is off.
		$depends = array(
			'min_pair_count'     => 'use_orders',
			'lookback_days'      => 'use_orders',
			'discount_type'      => 'discount_enabled',
			'discount_value'     => 'discount_enabled',
			'discount_min_items' => 'discount_enabled',
			'discount_label'     => 'discount_enabled',
			'show_savings'       => 'discount_enabled',
			'cart_title'         => 'cart_suggestions',
			'cart_max'           => 'cart_suggestions',
		);

		$depends_attr = isset( $depends[ $key ] ) ? 'cobuyo-' . str_replace( '_', '-', $depends[ $key ] ) : '';
		?>
		<div class="cobuyo-field cobuyo-field--<?php echo esc_attr( $field['type'] ); ?>"<?php echo $depends_attr ? ' data-depends="' . esc_attr( $depends_attr ) . '"' : ''; ?>>
			<div class="cobuyo-field__info">
				<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
				<p class="description"><?php echo esc_html( $field['desc'] ); ?></p>
			</div>

			<div class="cobuyo-field__control">
				<?php
				switch ( $field['type'] ) {
					case 'toggle':
						?>
						<label class="cobuyo-switch">
							<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( 'yes', $value ); ?>>
							<span aria-hidden="true"></span>
						</label>
						<?php
						break;

					case 'select':
						?>
						<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
							<?php foreach ( $field['choices'] as $choice => $label ) : ?>
								<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $value, $choice ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php
						break;

					case 'color':
						?>
						<span class="cobuyo-color">
							<input type="color" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
							<code><?php echo esc_html( strtoupper( $value ) ); ?></code>
						</span>
						<?php
						break;

					case 'number':
					case 'decimal':
						?>
						<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( $field['min'] ); ?>" max="<?php echo esc_attr( $field['max'] ); ?>" step="<?php echo 'decimal' === $field['type'] ? '0.01' : '1'; ?>">
						<?php
						break;

					default:
						?>
						<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
						<?php
				}
				?>
			</div>
		</div>
		<?php
	}


	/*
	|----------------------------------------------------------------------
	| 5. Analytics tab
	|----------------------------------------------------------------------
	*/

	/**
	 * KPI cards, daily chart and tables.
	 */
	private function render_analytics() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;

		$report = $this->analytics->get_report( $days );
		$totals = $report['totals'];

		$view_rate = $totals['views'] > 0 ? round( $totals['adds'] / $totals['views'] * 100, 1 ) : 0;

		$cards = array(
			array( 'eye', __( 'Bundle views', 'cobuyo-smart-bundles-for-woocommerce' ), number_format_i18n( $totals['views'] ), '' ),
			/* translators: %s: percentage of views that led to an add to cart. */
			array( 'cart', __( 'Bundles added to cart', 'cobuyo-smart-bundles-for-woocommerce' ), number_format_i18n( $totals['adds'] ), sprintf( __( '%s%% of views', 'cobuyo-smart-bundles-for-woocommerce' ), number_format_i18n( $view_rate, 1 ) ) ),
			/* translators: %s: number of items. */
			array( 'bag', __( 'Orders with bundles', 'cobuyo-smart-bundles-for-woocommerce' ), number_format_i18n( $totals['orders'] ), sprintf( __( '%s items sold', 'cobuyo-smart-bundles-for-woocommerce' ), number_format_i18n( $totals['items'] ) ) ),
			array( 'money', __( 'Revenue from bundles', 'cobuyo-smart-bundles-for-woocommerce' ), wp_strip_all_tags( wc_price( $totals['revenue'] ) ), '' ),
			array( 'tag', __( 'Discount given', 'cobuyo-smart-bundles-for-woocommerce' ), wp_strip_all_tags( wc_price( $totals['discount'] ) ), '' ),
		);
		?>
		<div class="cobuyo-toolbar">
			<div class="cobuyo-period" role="group" aria-label="<?php esc_attr_e( 'Period', 'cobuyo-smart-bundles-for-woocommerce' ); ?>">
				<?php foreach ( array( 7, 30, 90 ) as $option ) : ?>
					<a href="
					<?php
					echo esc_url(
						self::page_url(
							array(
								'tab'  => 'analytics',
								'days' => $option,
							)
						)
					);
					?>
								" class="<?php echo $option === $days ? 'is-active' : ''; ?>">
						<?php
						/* translators: %d: number of days. */
						echo esc_html( sprintf( __( '%d days', 'cobuyo-smart-bundles-for-woocommerce' ), $option ) );
						?>
					</a>
				<?php endforeach; ?>
			</div>

			<div class="cobuyo-actions">
				<a class="button" href="
				<?php
				echo esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action' => 'cobuyo_export',
								'days'   => $days,
							),
							admin_url( 'admin-post.php' )
						),
						self::NONCE_EXPORT
					)
				);
				?>
										">
					<?php self::the_icon( 'download', 16 ); ?>
					<?php esc_html_e( 'Export CSV', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
				</a>
			</div>
		</div>

		<?php if ( 'yes' !== self::get( 'analytics' ) ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'Analytics is turned off in Settings, so no new data is collected.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p></div>
		<?php endif; ?>

		<!-- KPI cards -->
		<div class="cobuyo-stats">
			<?php foreach ( $cards as $card ) : ?>
				<div class="cobuyo-stat">
					<span class="cobuyo-stat__icon"><?php self::the_icon( $card[0], 18 ); ?></span>
					<span class="cobuyo-stat__label"><?php echo esc_html( $card[1] ); ?></span>
					<strong class="cobuyo-stat__value"><?php echo esc_html( $card[2] ); ?></strong>
					<?php if ( $card[3] ) : ?>
						<span class="cobuyo-stat__note"><?php echo esc_html( $card[3] ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<!-- Daily chart -->
		<div class="cobuyo-card">
			<h2 class="cobuyo-card__title">
				<span class="cobuyo-card__icon"><?php self::the_icon( 'chart', 18 ); ?></span>
				<?php esc_html_e( 'Views and add-to-carts per day', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
			</h2>
			<?php $this->render_chart( $report['daily'] ); ?>
		</div>

		<!-- Tables -->
		<div class="cobuyo-grid">
			<?php
			$this->render_table(
				__( 'Top bundles', 'cobuyo-smart-bundles-for-woocommerce' ),
				__( 'Product pages whose bundle was added to the cart most often.', 'cobuyo-smart-bundles-for-woocommerce' ),
				array( __( 'Product', 'cobuyo-smart-bundles-for-woocommerce' ), __( 'Views', 'cobuyo-smart-bundles-for-woocommerce' ), __( 'Added', 'cobuyo-smart-bundles-for-woocommerce' ) ),
				$report['top_bundles']
			);

			$this->render_table(
				__( 'Most added products', 'cobuyo-smart-bundles-for-woocommerce' ),
				__( 'Suggested products that shoppers added from bundles.', 'cobuyo-smart-bundles-for-woocommerce' ),
				array( __( 'Product', 'cobuyo-smart-bundles-for-woocommerce' ), __( 'Times added', 'cobuyo-smart-bundles-for-woocommerce' ) ),
				$report['top_items']
			);
			?>
		</div>

		<!-- Delete analytics -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cobuyo-danger">
			<input type="hidden" name="action" value="cobuyo_clear_stats">
			<?php wp_nonce_field( self::NONCE_CLEAR, 'cobuyo_nonce' ); ?>
			<button type="submit" class="button-link button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete all Cobuyo analytics? This cannot be undone.', 'cobuyo-smart-bundles-for-woocommerce' ) ); ?>');">
				<?php self::the_icon( 'trash', 16 ); ?>
				<?php esc_html_e( 'Delete all analytics', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Simple SVG chart: bars = views, line = add-to-carts.
	 *
	 * @param array $daily Rows of day, views, adds.
	 */
	private function render_chart( array $daily ) {
		$width  = 960;
		$height = 220;
		$pad    = 28;
		$count  = count( $daily );
		$max    = 1;

		foreach ( $daily as $row ) {
			$max = max( $max, $row['views'], $row['adds'] );
		}

		$slot   = ( $width - $pad * 2 ) / max( 1, $count );
		$bar_w  = max( 2, $slot * 0.6 );
		$points = array();
		?>
		<div class="cobuyo-chart">
			<svg viewBox="0 0 <?php echo esc_attr( $width ); ?> <?php echo esc_attr( $height ); ?>" role="img" aria-label="<?php esc_attr_e( 'Daily views and add-to-carts', 'cobuyo-smart-bundles-for-woocommerce' ); ?>" preserveAspectRatio="none">
				<line x1="<?php echo esc_attr( $pad ); ?>" y1="<?php echo esc_attr( $height - $pad ); ?>" x2="<?php echo esc_attr( $width - $pad ); ?>" y2="<?php echo esc_attr( $height - $pad ); ?>" class="cobuyo-chart__axis" />
				<?php
				foreach ( $daily as $i => $row ) {
					$x     = $pad + $i * $slot + ( $slot - $bar_w ) / 2;
					$bar_h = ( $height - $pad * 2 ) * $row['views'] / $max;
					$y     = $height - $pad - $bar_h;
					?>
					<rect x="<?php echo esc_attr( round( $x, 2 ) ); ?>" y="<?php echo esc_attr( round( $y, 2 ) ); ?>" width="<?php echo esc_attr( round( $bar_w, 2 ) ); ?>" height="<?php echo esc_attr( round( $bar_h, 2 ) ); ?>" rx="2" class="cobuyo-chart__bar">
						<title>
						<?php
						/* translators: 1: date, 2: views, 3: add-to-carts. */
						echo esc_html( sprintf( __( '%1$s: %2$d views, %3$d added', 'cobuyo-smart-bundles-for-woocommerce' ), $row['day'], $row['views'], $row['adds'] ) );
						?>
						</title>
					</rect>
					<?php
					$points[] = round( $pad + $i * $slot + $slot / 2, 2 ) . ',' . round( $height - $pad - ( $height - $pad * 2 ) * $row['adds'] / $max, 2 );
				}
				?>
				<polyline points="<?php echo esc_attr( implode( ' ', $points ) ); ?>" class="cobuyo-chart__line" />
			</svg>

			<div class="cobuyo-chart__legend">
				<span><i class="is-bar"></i><?php esc_html_e( 'Bundle views', 'cobuyo-smart-bundles-for-woocommerce' ); ?></span>
				<span><i class="is-line"></i><?php esc_html_e( 'Added to cart', 'cobuyo-smart-bundles-for-woocommerce' ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Small report table.
	 *
	 * @param string $title   Title.
	 * @param string $desc    Description.
	 * @param array  $columns Column headings.
	 * @param array  $rows    Rows (first cell is a product ID).
	 */
	private function render_table( $title, $desc, array $columns, array $rows ) {
		?>
		<div class="cobuyo-card">
			<h2 class="cobuyo-card__title"><?php echo esc_html( $title ); ?></h2>
			<p class="description"><?php echo esc_html( $desc ); ?></p>

			<?php if ( empty( $rows ) ) : ?>
				<p class="cobuyo-empty"><?php esc_html_e( 'No data yet.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>
			<?php else : ?>
				<table class="widefat striped cobuyo-table">
					<thead>
						<tr>
							<?php foreach ( $columns as $column ) : ?>
								<th><?php echo esc_html( $column ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<?php foreach ( array_values( $row ) as $i => $cell ) : ?>
									<td>
										<?php
										if ( 0 === $i ) {
											$this->the_product_link( (int) $cell );
										} else {
											echo esc_html( number_format_i18n( (int) $cell ) );
										}
										?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Product name linked to its edit screen.
	 *
	 * @param int $product_id Product ID.
	 */
	private function the_product_link( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			/* translators: %d: product ID. */
			echo esc_html( sprintf( __( 'Deleted product #%d', 'cobuyo-smart-bundles-for-woocommerce' ), $product_id ) );
			return;
		}

		printf( '<a href="%1$s">%2$s</a>', esc_url( get_edit_post_link( $product->get_id() ) ), esc_html( $product->get_name() ) );
	}


	/*
	|----------------------------------------------------------------------
	| 6. Tools tab
	|----------------------------------------------------------------------
	*/

	/**
	 * Rebuild pairs from orders, cache, learned pairs.
	 */
	private function render_tools() {
		$stats = $this->engine->get_pair_stats();
		$last  = get_option( 'cobuyo_last_rebuild', array() );
		?>
		<div class="cobuyo-grid">

			<!-- Rebuild -->
			<div class="cobuyo-card">
				<h2 class="cobuyo-card__title">
					<span class="cobuyo-card__icon"><?php self::the_icon( 'refresh', 18 ); ?></span>
					<?php esc_html_e( 'Rebuild from orders', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
				</h2>

				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of days. */
							__( 'Reads your paid orders from the last %d days and learns which products are bought together. New orders are added automatically, so you only need this once, or after changing the order history setting.', 'cobuyo-smart-bundles-for-woocommerce' ),
							(int) self::get( 'lookback_days' )
						)
					);
					?>
				</p>

				<p class="cobuyo-rebuild">
					<button type="button" class="button button-primary" id="cobuyo-rebuild"><?php esc_html_e( 'Rebuild from orders', 'cobuyo-smart-bundles-for-woocommerce' ); ?></button>
					<span class="cobuyo-rebuild__status" id="cobuyo-rebuild-status" aria-live="polite">
						<?php
						if ( ! empty( $last['time'] ) ) {
							echo esc_html(
								sprintf(
									/* translators: 1: date, 2: number of orders. */
									__( 'Last rebuild: %1$s (%2$d orders).', 'cobuyo-smart-bundles-for-woocommerce' ),
									wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ),
									isset( $last['orders'] ) ? (int) $last['orders'] : 0
								)
							);
						}
						?>
					</span>
				</p>

				<div class="cobuyo-progress" id="cobuyo-progress" hidden><span></span></div>

				<ul class="cobuyo-facts">
					<li>
						<strong><?php echo esc_html( number_format_i18n( $stats['pairs'] ) ); ?></strong>
						<?php esc_html_e( 'product pairs learned', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
					</li>
					<li>
						<strong><?php echo esc_html( number_format_i18n( $stats['products'] ) ); ?></strong>
						<?php esc_html_e( 'products with learned bundles', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
					</li>
				</ul>
			</div>

			<!-- Cache -->
			<div class="cobuyo-card">
				<h2 class="cobuyo-card__title">
					<span class="cobuyo-card__icon"><?php self::the_icon( 'settings', 18 ); ?></span>
					<?php esc_html_e( 'Bundle cache', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
				</h2>

				<p><?php esc_html_e( 'Bundles are cached for 12 hours so product pages stay fast. The cache clears itself when you save settings or a product. Clear it by hand if a bundle looks out of date.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cobuyo_flush_cache">
					<?php wp_nonce_field( self::NONCE_TOOLS, 'cobuyo_nonce' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Clear bundle cache', 'cobuyo-smart-bundles-for-woocommerce' ); ?></button>
				</form>
			</div>

		</div>

		<!-- Learned pairs -->
		<div class="cobuyo-card">
			<h2 class="cobuyo-card__title">
				<span class="cobuyo-card__icon"><?php self::the_icon( 'bundle', 18 ); ?></span>
				<?php esc_html_e( 'Strongest learned pairs', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
			</h2>

			<?php $top = $this->engine->get_top_pairs( 15 ); ?>

			<?php if ( empty( $top ) ) : ?>
				<p class="cobuyo-empty"><?php esc_html_e( 'No pairs yet. Click "Rebuild from orders", or wait for new orders.', 'cobuyo-smart-bundles-for-woocommerce' ); ?></p>
			<?php else : ?>
				<table class="widefat striped cobuyo-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Product', 'cobuyo-smart-bundles-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Bought together with', 'cobuyo-smart-bundles-for-woocommerce' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'cobuyo-smart-bundles-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $top as $row ) : ?>
							<tr>
								<td><?php $this->the_product_link( (int) $row['product_id'] ); ?></td>
								<td><?php $this->the_product_link( (int) $row['related_id'] ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $row['total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}


	/*
	|----------------------------------------------------------------------
	| 7. Handlers
	|----------------------------------------------------------------------
	*/

	/**
	 * Save the settings form.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cobuyo-smart-bundles-for-woocommerce' ) );
		}

		check_admin_referer( self::NONCE_SAVE, 'cobuyo_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field in sanitize_settings().
		$input = isset( $_POST['cobuyo'] ) && is_array( $_POST['cobuyo'] ) ? wp_unslash( $_POST['cobuyo'] ) : array();

		update_option( self::OPTION, $this->sanitize_settings( $input ) );
		self::reset_cache();
		$this->engine->flush_cache();

		wp_safe_redirect( self::page_url( array( 'cobuyo-notice' => 'saved' ) ) );
		exit;
	}

	/**
	 * Clean every field according to its type.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( array $input ) {
		$clean = array();

		foreach ( self::get_schema() as $key => $field ) {
			$raw = isset( $input[ $key ] ) ? $input[ $key ] : null;

			switch ( $field['type'] ) {
				case 'toggle':
					$clean[ $key ] = 'yes' === $raw ? 'yes' : 'no';
					break;

				case 'select':
					$raw           = is_string( $raw ) ? sanitize_key( $raw ) : '';
					$clean[ $key ] = array_key_exists( $raw, $field['choices'] ) ? $raw : $field['default'];
					break;

				case 'color':
					$color         = is_string( $raw ) ? sanitize_hex_color( $raw ) : '';
					$clean[ $key ] = $color ? $color : $field['default'];
					break;

				case 'number':
					$number        = is_numeric( $raw ) ? (int) $raw : (int) $field['default'];
					$clean[ $key ] = min( $field['max'], max( $field['min'], $number ) );
					break;

				case 'decimal':
					$number        = is_numeric( $raw ) ? round( (float) $raw, 2 ) : (float) $field['default'];
					$clean[ $key ] = min( $field['max'], max( $field['min'], $number ) );
					break;

				default:
					$text          = is_string( $raw ) ? sanitize_text_field( $raw ) : '';
					$clean[ $key ] = '' !== $text ? $text : $field['default'];
			}
		}

		// A percentage can never be more than 100.
		if ( 'percent' === $clean['discount_type'] ) {
			$clean['discount_value'] = min( 100, $clean['discount_value'] );
		}

		return $clean;
	}

	/**
	 * Delete analytics.
	 */
	public function handle_clear_stats() {
		$this->check_request( self::NONCE_CLEAR );

		$this->analytics->clear();

		wp_safe_redirect(
			self::page_url(
				array(
					'tab'           => 'analytics',
					'cobuyo-notice' => 'cleared',
				)
			)
		);
		exit;
	}

	/**
	 * Clear the bundle cache.
	 */
	public function handle_flush_cache() {
		$this->check_request( self::NONCE_TOOLS );

		$this->engine->flush_cache();

		wp_safe_redirect(
			self::page_url(
				array(
					'tab'           => 'tools',
					'cobuyo-notice' => 'flushed',
				)
			)
		);
		exit;
	}

	/**
	 * Download the analytics as CSV.
	 */
	public function handle_export() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cobuyo-smart-bundles-for-woocommerce' ) );
		}

		check_admin_referer( self::NONCE_EXPORT );

		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;

		$this->analytics->export_csv( $days );
	}

	/**
	 * One batch of "Rebuild from orders" (called again and again by admin.js).
	 */
	public function ajax_rebuild() {
		check_ajax_referer( self::NONCE_REBUILD, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}

		$page = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;

		wp_send_json_success( $this->engine->rebuild_batch( $page ) );
	}

	/**
	 * Capability + nonce check for admin-post forms.
	 *
	 * @param string $action Nonce action.
	 */
	private function check_request( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cobuyo-smart-bundles-for-woocommerce' ) );
		}

		check_admin_referer( $action, 'cobuyo_nonce' );
	}

	/**
	 * Echo an icon.
	 *
	 * @param string $name Icon.
	 * @param int    $size Size.
	 */
	private static function the_icon( $name, $size ) {
		Cobuyo_Plugin::the_icon( $name, $size );
	}
}
