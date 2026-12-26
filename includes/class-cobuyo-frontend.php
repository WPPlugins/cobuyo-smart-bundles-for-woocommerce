<?php
/**
 * Storefront: the bundle box, block, shortcode, cart suggestions and the
 * "add all to cart" request.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Frontend
 */
class Cobuyo_Frontend {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'cobuyo/v1';

	/**
	 * Nonce action for "add to cart".
	 */
	const NONCE_ADD = 'cobuyo_add_to_cart';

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
	 * Products whose bundle was already printed on this page.
	 *
	 * @var int[]
	 */
	private $printed = array();

	/**
	 * Hooks.
	 *
	 * @param Cobuyo_Engine    $engine    Engine.
	 * @param Cobuyo_Analytics $analytics Analytics.
	 */
	public function __construct( Cobuyo_Engine $engine, Cobuyo_Analytics $analytics ) {
		$this->engine    = $engine;
		$this->analytics = $analytics;

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp', array( $this, 'add_position_hooks' ) );
		add_shortcode( 'cobuyo_bundle', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ), 20 );

		// Cart suggestions: classic cart and the Cart block.
		add_action( 'woocommerce_after_cart_table', array( $this, 'print_cart_suggestions' ) );
		add_filter( 'render_block_woocommerce/cart', array( $this, 'append_cart_suggestions' ) );

		// Add to cart (wc-ajax works with page caches) and view counter.
		add_action( 'wc_ajax_cobuyo_add', array( $this, 'ajax_add' ) );
		add_action( 'wc_ajax_cobuyo_nonce', array( $this, 'ajax_nonce' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}


	/*
	|----------------------------------------------------------------------
	| 1. Assets
	|----------------------------------------------------------------------
	*/

	/**
	 * Register CSS/JS. They are enqueued only when a box is printed.
	 */
	public function register_assets() {
		// frontend.css – bundle box, cards layout, list layout and cart suggestions.
		wp_register_style( 'cobuyo', COBUYO_URL . 'assets/css/frontend.css', array(), COBUYO_VERSION );

		// frontend.js – ticking items, totals, savings, add all to cart, view counter.
		wp_register_script( 'cobuyo', COBUYO_URL . 'assets/js/frontend.js', array(), COBUYO_VERSION, true );

		wp_localize_script(
			'cobuyo',
			'cobuyoData',
			array(
				'addUrl'    => WC_AJAX::get_endpoint( 'cobuyo_add' ),
				'nonceUrl'  => WC_AJAX::get_endpoint( 'cobuyo_nonce' ),
				'nonce'     => wp_create_nonce( self::NONCE_ADD ),
				'viewUrl'   => esc_url_raw( rest_url( self::REST_NAMESPACE . '/view' ) ),
				'cartUrl'   => wc_get_cart_url(),
				'isCart'    => is_cart(),
				'redirect'  => 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ),
				'analytics' => 'yes' === Cobuyo_Settings::get( 'analytics' ),
				'currency'  => array(
					'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
					'format'    => get_woocommerce_price_format(),
					'decimals'  => wc_get_price_decimals(),
					'decimal'   => wc_get_price_decimal_separator(),
					'thousand'  => wc_get_price_thousand_separator(),
					'trimZeros' => (bool) apply_filters( 'woocommerce_price_trim_zeros', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
				),
				'i18n'      => array(
					'adding'     => __( 'Adding…', 'cobuyo-smart-bundles-for-woocommerce' ),
					'added'      => __( 'Added to your cart.', 'cobuyo-smart-bundles-for-woocommerce' ),
					'viewCart'   => __( 'View cart', 'cobuyo-smart-bundles-for-woocommerce' ),
					'error'      => __( 'Could not add to cart. Please try again.', 'cobuyo-smart-bundles-for-woocommerce' ),
					'pickOne'    => __( 'Select at least one item.', 'cobuyo-smart-bundles-for-woocommerce' ),
					/* translators: %s: amount saved. */
					'youSave'    => __( 'You save %s', 'cobuyo-smart-bundles-for-woocommerce' ),
					'buttonText' => Cobuyo_Settings::get( 'button_text' ),
				),
			)
		);
	}

	/**
	 * Load the assets.
	 */
	private function enqueue() {
		wp_enqueue_style( 'cobuyo' );
		wp_enqueue_script( 'cobuyo' );
	}


	/*
	|----------------------------------------------------------------------
	| 2. Where the box appears
	|----------------------------------------------------------------------
	*/

	/**
	 * Hook the box into the product page at the chosen position.
	 */
	public function add_position_hooks() {
		if ( 'yes' !== Cobuyo_Settings::get( 'enabled' ) || ! is_product() ) {
			return;
		}

		$position = Cobuyo_Settings::get( 'position' );

		if ( 'tab' === $position ) {
			add_filter( 'woocommerce_product_tabs', array( $this, 'add_tab' ), 25 );
			return;
		}

		$hooks = array(
			'after_cart'     => array( 'woocommerce_after_add_to_cart_form', 20 ),
			'after_summary'  => array( 'woocommerce_after_single_product_summary', 5 ),
			'before_related' => array( 'woocommerce_after_single_product_summary', 14 ),
		);

		if ( ! isset( $hooks[ $position ] ) ) {
			return;
		}

		// Classic themes: the WooCommerce product template hooks.
		if ( ! wp_is_block_theme() ) {
			add_action( $hooks[ $position ][0], array( $this, 'print_current' ), $hooks[ $position ][1] );
			return;
		}

		// Block themes build the product page from blocks: after the Add to
		// Cart form, before the tabs, or after the tabs.
		if ( 'after_cart' === $position ) {
			add_filter( 'render_block_woocommerce/add-to-cart-form', array( $this, 'append_to_block' ), 10, 2 );
		} elseif ( 'after_summary' === $position ) {
			add_filter( 'render_block_woocommerce/product-details', array( $this, 'prepend_to_block' ), 10, 2 );
		} else {
			add_filter( 'render_block_woocommerce/product-details', array( $this, 'append_to_block' ), 10, 2 );
		}
	}

	/**
	 * Print the box for the current product.
	 */
	public function print_current() {
		global $product;

		if ( $product instanceof WC_Product ) {
			echo $this->render( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render().
		}
	}

	/**
	 * Block themes: add the box after a product block.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block data.
	 * @return string
	 */
	public function append_to_block( $content, $block ) {
		$product_id = get_queried_object_id();

		// Only the main product of the page, not products in other blocks.
		if ( ! empty( $block['attrs']['productId'] ) && (int) $block['attrs']['productId'] !== $product_id ) {
			return $content;
		}

		return $content . $this->render( $product_id, array( 'wide' => 'after_cart' !== Cobuyo_Settings::get( 'position' ) ) );
	}

	/**
	 * Block themes: add the box before a product block.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block data.
	 * @return string
	 */
	public function prepend_to_block( $content, $block ) {
		$product_id = get_queried_object_id();

		if ( ! empty( $block['attrs']['productId'] ) && (int) $block['attrs']['productId'] !== $product_id ) {
			return $content;
		}

		return $this->render( $product_id, array( 'wide' => true ) ) . $content;
	}

	/**
	 * "Bought together" product tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		global $product;

		if ( ! $product instanceof WC_Product || empty( $this->engine->get_bundle( $product->get_id() ) ) ) {
			return $tabs;
		}

		$tabs['cobuyo'] = array(
			'title'    => Cobuyo_Settings::get( 'title' ),
			'priority' => 15,
			'callback' => array( $this, 'print_current' ),
		);

		return $tabs;
	}

	/**
	 * [cobuyo_bundle id="123"] – id is optional on product pages.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'title'  => '',
				'layout' => '',
			),
			$atts,
			'cobuyo_bundle'
		);

		$product_id = absint( $atts['id'] );

		if ( ! $product_id && is_product() ) {
			$product_id = get_queried_object_id();
		}

		return $product_id ? $this->render( $product_id, $atts ) : '';
	}

	/**
	 * Register the "Cobuyo Bundle" block (rendered by PHP).
	 */
	public function register_block() {
		// block.js – editor preview of the Cobuyo block (no build step needed).
		wp_register_script(
			'cobuyo-block-editor',
			COBUYO_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			COBUYO_VERSION,
			true
		);

		wp_set_script_translations( 'cobuyo-block-editor', 'cobuyo-smart-bundles-for-woocommerce', COBUYO_PATH . 'languages' );

		register_block_type(
			COBUYO_PATH . 'blocks/bundle',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Block output.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$product_id = ! empty( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;

		if ( ! $product_id ) {
			$product_id = is_product() ? get_queried_object_id() : absint( get_the_ID() );
		}

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			// In the editor, explain instead of showing nothing.
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return '<p class="cobuyo-placeholder">' . esc_html__( 'Cobuyo shows the bundle of the product on the product page. Pick a product in the block settings to preview it here.', 'cobuyo-smart-bundles-for-woocommerce' ) . '</p>';
			}

			return '';
		}

		return $this->render(
			$product_id,
			array(
				'title'  => isset( $attributes['title'] ) ? $attributes['title'] : '',
				'layout' => isset( $attributes['layout'] ) ? $attributes['layout'] : '',
			)
		);
	}


	/*
	|----------------------------------------------------------------------
	| 3. The bundle box
	|----------------------------------------------------------------------
	*/

	/**
	 * Build the box HTML.
	 *
	 * @param int   $product_id Main product.
	 * @param array $args       title, layout, wide (block themes).
	 * @return string
	 */
	public function render( $product_id, array $args = array() ) {
		$product_id = absint( $product_id );

		// One box per product per page, even if several positions are used.
		if ( in_array( $product_id, $this->printed, true ) ) {
			return '';
		}

		$main = wc_get_product( $product_id );

		if ( ! $main ) {
			return '';
		}

		$extras = $this->engine->get_bundle( $product_id );

		if ( empty( $extras ) ) {
			return '';
		}

		$items = array();

		if ( 'yes' === Cobuyo_Settings::get( 'include_main' ) && $this->engine->is_eligible( $main ) ) {
			$items[] = $this->item_data( $main, true );
		}

		foreach ( $extras as $extra ) {
			$items[] = $this->item_data( $extra, false );
		}

		$this->printed[] = $product_id;
		$this->enqueue();

		$layout   = ! empty( $args['layout'] ) && in_array( $args['layout'], array( 'cards', 'list' ), true ) ? $args['layout'] : Cobuyo_Settings::get( 'layout' );
		$title    = ! empty( $args['title'] ) ? $args['title'] : Cobuyo_Settings::get( 'title' );
		$discount = $this->engine->get_discount( $product_id );
		$checked  = 'yes' === Cobuyo_Settings::get( 'preselect' );

		$config = array(
			'main'        => $product_id,
			'discount'    => $discount,
			'showSavings' => 'yes' === Cobuyo_Settings::get( 'show_savings' ),
		);

		ob_start();
		?>
		<section class="cobuyo cobuyo--<?php echo esc_attr( $layout ); ?><?php echo ! empty( $args['wide'] ) ? ' alignwide' : ''; ?>" data-cobuyo="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" style="--cobuyo-accent: <?php echo esc_attr( Cobuyo_Settings::get( 'accent_color' ) ); ?>;">

			<div class="cobuyo__head">
				<h2 class="cobuyo__title"><?php echo esc_html( $title ); ?></h2>

				<?php if ( $discount['enabled'] ) : ?>
					<span class="cobuyo__offer">
						<?php Cobuyo_Plugin::the_icon( 'tag', 14 ); ?>
						<?php echo esc_html( $this->offer_text( $discount ) ); ?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( 'cards' === $layout ) : ?>
				<!-- Product images with plus signs -->
				<div class="cobuyo__visual" aria-hidden="true">
					<?php foreach ( $items as $i => $item ) : ?>
						<?php if ( $i > 0 ) : ?>
							<span class="cobuyo__plus"><?php Cobuyo_Plugin::the_icon( 'plus', 18 ); ?></span>
						<?php endif; ?>
						<a class="cobuyo__thumb<?php echo $checked ? '' : ' is-off'; ?>" href="<?php echo esc_url( $item['url'] ); ?>" data-thumb="<?php echo esc_attr( $item['id'] ); ?>" tabindex="-1">
							<?php echo wp_kses_post( $item['image'] ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="cobuyo__body">

				<!-- Items -->
				<ul class="cobuyo__items">
					<?php foreach ( $items as $item ) : ?>
						<li class="cobuyo-item<?php echo $item['main'] ? ' is-main' : ''; ?>" data-item="<?php echo esc_attr( wp_json_encode( $item['data'] ) ); ?>">
							<label class="cobuyo-item__check">
								<input type="checkbox" <?php checked( $checked ); ?> aria-label="<?php echo esc_attr( $item['name'] ); ?>">
								<span class="cobuyo-item__box" aria-hidden="true"><?php Cobuyo_Plugin::the_icon( 'check', 14 ); ?></span>
							</label>

							<?php if ( 'list' === $layout ) : ?>
								<a class="cobuyo-item__image" href="<?php echo esc_url( $item['url'] ); ?>" tabindex="-1"><?php echo wp_kses_post( $item['image'] ); ?></a>
							<?php endif; ?>

							<div class="cobuyo-item__info">
								<?php if ( $item['main'] ) : ?>
									<span class="cobuyo-item__badge"><?php esc_html_e( 'This item', 'cobuyo-smart-bundles-for-woocommerce' ); ?></span>
								<?php endif; ?>

								<a class="cobuyo-item__name" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['name'] ); ?></a>

								<?php if ( ! empty( $item['data']['variations'] ) ) : ?>
									<select class="cobuyo-item__variation" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name. */ __( 'Options for %s', 'cobuyo-smart-bundles-for-woocommerce' ), $item['name'] ) ); ?>">
										<?php foreach ( $item['data']['variations'] as $variation ) : ?>
											<option value="<?php echo esc_attr( $variation['id'] ); ?>"><?php echo esc_html( $variation['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
							</div>

							<span class="cobuyo-item__price"><?php echo wp_kses_post( $item['price_html'] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>

				<!-- Total and button -->
				<div class="cobuyo__summary">
					<div class="cobuyo__total">
						<span class="cobuyo__total-label"><?php esc_html_e( 'Total price:', 'cobuyo-smart-bundles-for-woocommerce' ); ?></span>
						<del class="cobuyo__old" hidden></del>
						<strong class="cobuyo__new"></strong>
					</div>

					<span class="cobuyo__save" hidden></span>

					<button type="button" class="cobuyo__button button alt">
						<?php Cobuyo_Plugin::the_icon( 'cart', 18 ); ?>
						<span class="cobuyo__button-text"><?php echo esc_html( str_replace( '{count}', (string) count( $items ), Cobuyo_Settings::get( 'button_text' ) ) ); ?></span>
					</button>

					<p class="cobuyo__message" role="status" aria-live="polite"></p>
				</div>

			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Data for one item in the box.
	 *
	 * @param WC_Product $product Product.
	 * @param bool       $is_main True for the product being viewed.
	 * @return array
	 */
	private function item_data( $product, $is_main ) {
		$data = array(
			'id'      => $product->get_id(),
			'price'   => (float) wc_get_price_to_display( $product ),
			'regular' => (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ),
		);

		if ( $product->is_type( 'variable' ) ) {
			$variations         = $this->engine->get_variation_options( $product );
			$data['variations'] = $variations;
			$data['price']      = $variations[0]['price'];
			$data['regular']    = $variations[0]['regular'];
		}

		$image = $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) );

		return array(
			'id'         => $product->get_id(),
			'main'       => $is_main,
			'name'       => $product->get_name(),
			'url'        => $product->get_permalink(),
			'image'      => $image,
			'price_html' => $product->get_price_html(),
			'data'       => $data,
		);
	}

	/**
	 * "Buy together and save 10%".
	 *
	 * @param array $discount Discount rule.
	 * @return string
	 */
	private function offer_text( array $discount ) {
		if ( 'percent' === $discount['type'] ) {
			$amount = wc_format_localized_decimal( wc_format_decimal( $discount['value'], 2, true ) ) . '%';
		} else {
			$amount = wp_strip_all_tags( wc_price( $discount['value'] ) );
		}

		/* translators: %s: discount, e.g. 10% or $5. */
		return sprintf( __( 'Buy together, save %s', 'cobuyo-smart-bundles-for-woocommerce' ), html_entity_decode( $amount, ENT_QUOTES, 'UTF-8' ) );
	}


	/*
	|----------------------------------------------------------------------
	| 4. Cart suggestions
	|----------------------------------------------------------------------
	*/

	/**
	 * Classic cart page.
	 */
	public function print_cart_suggestions() {
		echo $this->render_cart_suggestions(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}

	/**
	 * Cart block: add the suggestions below it.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public function append_cart_suggestions( $content ) {
		return $content . $this->render_cart_suggestions();
	}

	/**
	 * Suggestions HTML.
	 *
	 * @return string
	 */
	private function render_cart_suggestions() {
		if ( 'yes' !== Cobuyo_Settings::get( 'cart_suggestions' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return '';
		}

		$in_cart = array();

		foreach ( WC()->cart->get_cart() as $item ) {
			$in_cart[] = (int) $item['product_id'];
		}

		$products = $this->engine->get_cart_suggestions( $in_cart, (int) Cobuyo_Settings::get( 'cart_max' ) );

		if ( empty( $products ) ) {
			return '';
		}

		$this->enqueue();

		ob_start();
		?>
		<section class="cobuyo-cart" style="--cobuyo-accent: <?php echo esc_attr( Cobuyo_Settings::get( 'accent_color' ) ); ?>;">
			<h2 class="cobuyo-cart__title"><?php echo esc_html( Cobuyo_Settings::get( 'cart_title' ) ); ?></h2>

			<ul class="cobuyo-cart__list">
				<?php foreach ( $products as $product ) : ?>
					<li class="cobuyo-cart__item">
						<a class="cobuyo-cart__image" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) ); ?></a>
						<a class="cobuyo-cart__name" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
						<span class="cobuyo-cart__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></span>

						<?php if ( $product->is_type( 'simple' ) ) : ?>
							<button type="button" class="cobuyo-cart__add button" data-product="<?php echo esc_attr( $product->get_id() ); ?>">
								<?php Cobuyo_Plugin::the_icon( 'plus', 16 ); ?>
								<?php esc_html_e( 'Add', 'cobuyo-smart-bundles-for-woocommerce' ); ?>
							</button>
						<?php else : ?>
							<a class="cobuyo-cart__add button" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php esc_html_e( 'Select options', 'cobuyo-smart-bundles-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
		return ob_get_clean();
	}


	/*
	|----------------------------------------------------------------------
	| 5. Add to cart and view counter
	|----------------------------------------------------------------------
	*/

	/**
	 * A fresh "add to cart" nonce.
	 *
	 * Pages served from a page cache can carry an old nonce. When the
	 * check fails, frontend.js asks here for a fresh one and tries once
	 * more. Other sites cannot read this answer (same-origin policy), so
	 * the nonce still protects against cross-site requests.
	 */
	public function ajax_nonce() {
		nocache_headers();

		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE_ADD ) ) );
	}

	/**
	 * Add the selected bundle items (or one cart suggestion) to the cart.
	 *
	 * The request must carry a valid nonce. Every product is also checked
	 * on the server: only items of this product's bundle (or the current
	 * cart suggestions) can be added.
	 */
	public function ajax_add() {
		if ( ! check_ajax_referer( self::NONCE_ADD, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_nonce',
					'message' => __( 'Your session has expired. Please reload the page and try again.', 'cobuyo-smart-bundles-for-woocommerce' ),
				),
				403
			);
		}

		$main  = isset( $_POST['main'] ) ? absint( $_POST['main'] ) : 0;
		$items = isset( $_POST['items'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['items'] ) ), true ) : array();
		$mode  = isset( $_POST['mode'] ) && 'cart' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'cart' : 'bundle';

		if ( ! is_array( $items ) || empty( $items ) || count( $items ) > 8 ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one item.', 'cobuyo-smart-bundles-for-woocommerce' ) ), 400 );
		}

		$allowed = $this->allowed_ids( $mode, $main );
		$group   = 'bundle' === $mode ? substr( md5( uniqid( (string) $main, true ) ), 0, 12 ) : '';
		$added   = array();

		foreach ( $items as $item ) {
			$product_id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$variation_id = isset( $item['variation'] ) ? absint( $item['variation'] ) : 0;

			if ( ! in_array( $product_id, $allowed, true ) ) {
				continue;
			}

			$product = wc_get_product( $product_id );

			if ( ! $product || ! $this->engine->is_eligible( $product ) ) {
				continue;
			}

			$attributes = array();

			// A variation must belong to this product and be one-click ready.
			if ( $product->is_type( 'variable' ) ) {
				$options = wp_list_pluck( $this->engine->get_variation_options( $product ), 'attributes', 'id' );

				if ( ! isset( $options[ $variation_id ] ) ) {
					continue;
				}

				$attributes = $options[ $variation_id ];
			} else {
				$variation_id = 0;
			}

			$data = $group ? Cobuyo_Cart::item_data( $group, $main ) : array();
			$key  = WC()->cart->add_to_cart( $product_id, 1, $variation_id, $attributes, $data );

			if ( $key ) {
				$added[] = $product_id;
			}
		}

		// WooCommerce explains failures (stock, sold individually) as notices.
		$errors = wc_get_notices( 'error' );
		wc_clear_notices();

		if ( empty( $added ) ) {
			$message = ! empty( $errors[0]['notice'] ) ? wp_strip_all_tags( $errors[0]['notice'] ) : __( 'Could not add to cart. Please try again.', 'cobuyo-smart-bundles-for-woocommerce' );
			wp_send_json_error( array( 'message' => $message ), 400 );
		}

		if ( 'bundle' === $mode ) {
			$this->analytics->record( Cobuyo_Analytics::ADD, $main );
		}

		foreach ( $added as $product_id ) {
			if ( $product_id !== $main ) {
				$this->analytics->record( Cobuyo_Analytics::ITEM, $product_id );
			}
		}

		WC()->cart->calculate_totals();

		ob_start();
		woocommerce_mini_cart();
		$mini_cart = ob_get_clean();

		wp_send_json_success(
			array(
				'added'     => count( $added ),
				'errors'    => array_map( 'wp_strip_all_tags', wp_list_pluck( $errors, 'notice' ) ),
				// WooCommerce core filter, so themes can update their mini cart.
				'fragments' => apply_filters(
					'woocommerce_add_to_cart_fragments', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
					array(
						'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
					)
				),
				'cart_hash' => WC()->cart->get_cart_hash(),
			)
		);
	}

	/**
	 * Products that may be added in this request.
	 *
	 * @param string $mode    bundle or cart.
	 * @param int    $main_id Main product (bundle mode).
	 * @return int[]
	 */
	private function allowed_ids( $mode, $main_id ) {
		if ( 'cart' === $mode ) {
			$in_cart = array();

			foreach ( WC()->cart->get_cart() as $item ) {
				$in_cart[] = (int) $item['product_id'];
			}

			return array_map(
				function ( $product ) {
					return $product->get_id();
				},
				$this->engine->get_cart_suggestions( $in_cart, (int) Cobuyo_Settings::get( 'cart_max' ) )
			);
		}

		if ( ! $main_id ) {
			return array();
		}

		$ids = array( $main_id );

		foreach ( $this->engine->get_bundle( $main_id ) as $product ) {
			$ids[] = $product->get_id();
		}

		return $ids;
	}

	/**
	 * REST route for the view counter.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/view',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_view' ),
				// Public on purpose: shoppers are usually logged out. It only
				// adds 1 to a daily counter and is rate limited per visitor.
				'permission_callback' => '__return_true',
				'args'                => array(
					'product' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Count one bundle view.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_view( WP_REST_Request $request ) {
		$product_id = (int) $request->get_param( 'product' );

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) || ! $this->is_allowed_visitor() ) {
			return new WP_REST_Response( array( 'counted' => false ), 200 );
		}

		$this->analytics->record( Cobuyo_Analytics::VIEW, $product_id );

		return new WP_REST_Response( array( 'counted' => true ), 200 );
	}

	/**
	 * Simple rate limit: 60 views per visitor per 10 minutes.
	 *
	 * The visitor is a one-way hash of the IP address. The IP itself is
	 * never stored.
	 *
	 * @return bool
	 */
	private function is_allowed_visitor() {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'cobuyo_rl_' . substr( wp_hash( $ip ), 0, 16 );
		$count = (int) get_transient( $key );

		if ( $count >= 60 ) {
			return false;
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return true;
	}
}
