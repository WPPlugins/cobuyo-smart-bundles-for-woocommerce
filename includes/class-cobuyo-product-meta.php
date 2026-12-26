<?php
/**
 * Product edit screen: "Cobuyo" tab in the Product data box.
 *
 * Lets the store owner pick bundle products by hand, turn the bundle off
 * for one product, or give one product its own discount.
 *
 * @package Cobuyo
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Cobuyo_Product_Meta
 */
class Cobuyo_Product_Meta {

	/**
	 * Engine.
	 *
	 * @var Cobuyo_Engine
	 */
	private $engine;

	/**
	 * Hooks.
	 *
	 * @param Cobuyo_Engine $engine Engine.
	 */
	public function __construct( Cobuyo_Engine $engine ) {
		$this->engine = $engine;

		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'tab_icon' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs['cobuyo'] = array(
			'label'    => __( 'Cobuyo bundle', 'cobuyo-smart-bundles-for-woocommerce' ),
			'target'   => 'cobuyo_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 75,
		);

		return $tabs;
	}

	/**
	 * Tab icon (WordPress dashicon), only on the product edit screen.
	 *
	 * A few lines of CSS, added to WooCommerce's admin stylesheet with
	 * wp_add_inline_style().
	 */
	public function tab_icon() {
		$screen = get_current_screen();

		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		$css = '#woocommerce-product-data ul.wc-tabs li.cobuyo_options a::before { content: "\\f174"; }'
			. '#cobuyo_product_data .cobuyo-panel-note { margin: 4px 12px 12px; color: #646970; }';

		// Empty handle: inline CSS only, no extra file request.
		wp_register_style( 'cobuyo-product-tab', false, array(), COBUYO_VERSION );
		wp_enqueue_style( 'cobuyo-product-tab' );
		wp_add_inline_style( 'cobuyo-product-tab', $css );
	}

	/**
	 * Panel content.
	 */
	public function render_panel() {
		global $post;

		$product_id = $post ? (int) $post->ID : 0;
		$mode       = $this->engine->get_mode( $product_id );
		$ids        = $this->engine->get_manual_ids( $product_id );
		$discount   = get_post_meta( $product_id, Cobuyo_Engine::META_DISCOUNT, true );
		$global     = $this->engine->get_discount( 0 );
		?>
		<div id="cobuyo_product_data" class="panel woocommerce_options_panel hidden">

			<div class="options_group">
				<?php
				woocommerce_wp_select(
					array(
						'id'          => 'cobuyo_mode',
						'label'       => __( 'Bundle', 'cobuyo-smart-bundles-for-woocommerce' ),
						'value'       => $mode,
						'options'     => array(
							'default' => __( 'Automatic (my picks first, then learned)', 'cobuyo-smart-bundles-for-woocommerce' ),
							'manual'  => __( 'Only the products I pick below', 'cobuyo-smart-bundles-for-woocommerce' ),
							'off'     => __( 'Do not show a bundle for this product', 'cobuyo-smart-bundles-for-woocommerce' ),
						),
						'desc_tip'    => true,
						'description' => __( 'Choose how Cobuyo builds the "Frequently bought together" box for this product.', 'cobuyo-smart-bundles-for-woocommerce' ),
					)
				);
				?>

				<p class="form-field">
					<label for="cobuyo_ids"><?php esc_html_e( 'Bundle products', 'cobuyo-smart-bundles-for-woocommerce' ); ?></label>
					<select class="wc-product-search" multiple="multiple" style="width: 50%;" id="cobuyo_ids" name="cobuyo_ids[]" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'cobuyo-smart-bundles-for-woocommerce' ); ?>" data-action="woocommerce_json_search_products" data-exclude="<?php echo esc_attr( $product_id ); ?>">
						<?php foreach ( $ids as $id ) : ?>
							<?php $item = wc_get_product( $id ); ?>
							<?php if ( $item ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $item->get_formatted_name() ) ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
					<?php echo wc_help_tip( __( 'These products are shown first, in this order. Pick whole products, not single variations.', 'cobuyo-smart-bundles-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes. ?>
				</p>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'                => 'cobuyo_discount',
						'label'             => __( 'Bundle discount', 'cobuyo-smart-bundles-for-woocommerce' ),
						'value'             => $discount,
						'type'              => 'number',
						'placeholder'       => (string) $global['value'],
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '0.01',
						),
						'desc_tip'          => true,
						'description'       => 'percent' === $global['type']
							? __( 'Percentage off when bought together from this product page. Leave empty to use the value from Cobuyo settings.', 'cobuyo-smart-bundles-for-woocommerce' )
							: __( 'Amount off each bundle bought from this product page. Leave empty to use the value from Cobuyo settings.', 'cobuyo-smart-bundles-for-woocommerce' ),
					)
				);
				?>
			</div>

			<p class="cobuyo-panel-note">
				<?php
				printf(
					/* translators: %s: link to the settings page. */
					esc_html__( 'Layout, discount type and everything else: %s.', 'cobuyo-smart-bundles-for-woocommerce' ),
					'<a href="' . esc_url( Cobuyo_Settings::page_url() ) . '">' . esc_html__( 'Cobuyo settings', 'cobuyo-smart-bundles-for-woocommerce' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the fields.
	 *
	 * Checks the WooCommerce product nonce and the user's permission
	 * here as well, so this method is safe on its own.
	 *
	 * @param int $product_id Product ID.
	 */
	public function save( $product_id ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$mode = isset( $_POST['cobuyo_mode'] ) ? sanitize_key( wp_unslash( $_POST['cobuyo_mode'] ) ) : 'default';
		$ids  = isset( $_POST['cobuyo_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['cobuyo_ids'] ) ) : array();
		$disc = isset( $_POST['cobuyo_discount'] ) ? sanitize_text_field( wp_unslash( $_POST['cobuyo_discount'] ) ) : '';

		$mode = in_array( $mode, array( 'default', 'manual', 'off' ), true ) ? $mode : 'default';
		$ids  = array_values( array_unique( array_diff( array_filter( $ids ), array( (int) $product_id ) ) ) );

		update_post_meta( $product_id, Cobuyo_Engine::META_MODE, $mode );
		update_post_meta( $product_id, Cobuyo_Engine::META_IDS, $ids );

		if ( '' === $disc || ! is_numeric( $disc ) ) {
			delete_post_meta( $product_id, Cobuyo_Engine::META_DISCOUNT );
		} else {
			update_post_meta( $product_id, Cobuyo_Engine::META_DISCOUNT, max( 0, round( (float) $disc, 2 ) ) );
		}

		$this->engine->flush_cache();
	}
}
