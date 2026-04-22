<?php
/**
 * Plugin Name: Cart Upsells Woocommerce
 * Plugin URI: https://goweb.pl
 * Description: Dodaje do koszyka karuzele produktów upsellowych opartą o relacje przypisane bezpośrednio do produktów.
 * Version: 1.0
 * Author: goweb.pl
 * Author URI: https://goweb.pl
 * Text Domain: cart-upsells-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cart_Upsells_WooCommerce {
	const VERSION              = '1.0';
	const MENU_SLUG            = 'cart-upsells-woocommerce';
	const OPTION_SETTINGS      = 'cuw_settings';
	const CSV_COLUMN_CART_DESCRIPTION = 'cart_upsell_description';
	const CSV_MAX_UPSELL_SLOTS  = 50;
	const CSV_UPSELL_PRODUCT_PREFIX = 'cart_upsell_product_';
	const CSV_UPSELL_WEIGHT_PREFIX = 'cart_upsell_weight_';
	const PRODUCT_CART_DESCRIPTION_META = '_cuw_cart_description';
	const PRODUCT_UPSELLS_META = '_cuw_product_upsells';

	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'bootstrap' ) );
	}

	public function bootstrap() {
		add_action( 'admin_notices', array( $this, 'maybe_render_missing_woocommerce_notice' ) );

		if ( ! $this->is_woocommerce_active() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'maybe_handle_settings_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_enqueue_assets' ) );
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'register_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_upsells_data' ) );
		add_filter( 'woocommerce_product_export_column_names', array( $this, 'register_csv_export_columns' ) );
		add_filter( 'woocommerce_product_export_product_default_columns', array( $this, 'register_csv_export_columns' ) );
		add_filter( 'woocommerce_product_export_product_column_' . self::CSV_COLUMN_CART_DESCRIPTION, array( $this, 'get_csv_export_cart_description' ), 10, 2 );
		add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'register_csv_import_mapping_options' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'register_csv_import_mapping_default_columns' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'import_csv_product_data' ), 10, 2 );
		add_action( 'wp_ajax_cuw_refresh_cart_sections', array( $this, 'ajax_refresh_cart_sections' ) );
		add_action( 'wp_ajax_nopriv_cuw_refresh_cart_sections', array( $this, 'ajax_refresh_cart_sections' ) );
			add_action( 'woocommerce_after_cart', array( $this, 'render_cart_upsells' ), 20 );
			add_action( 'woocommerce_mini_cart_contents', array( $this, 'render_mini_cart_upsells' ), 20 );

		for ( $index = 1; $index <= self::CSV_MAX_UPSELL_SLOTS; $index++ ) {
			add_filter( 'woocommerce_product_export_product_column_' . self::CSV_UPSELL_PRODUCT_PREFIX . $index, array( $this, 'get_csv_export_dynamic_upsell_value' ), 10, 2 );
			add_filter( 'woocommerce_product_export_product_column_' . self::CSV_UPSELL_WEIGHT_PREFIX . $index, array( $this, 'get_csv_export_dynamic_upsell_value' ), 10, 2 );
		}
	}

	private function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	public function maybe_render_missing_woocommerce_notice() {
		if ( $this->is_woocommerce_active() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		?>
		<div class="notice notice-error">
			<p><?php echo esc_html__( 'Cart Upsells Woocommerce wymaga aktywnej wtyczki WooCommerce.', 'cart-upsells-woocommerce' ); ?></p>
		</div>
		<?php
	}

	public function register_admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cart Upsells', 'cart-upsells-woocommerce' ),
			__( 'Cart Upsells', 'cart-upsells-woocommerce' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	public function admin_enqueue_assets( $hook ) {
		$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_settings     = 'woocommerce_page_' . self::MENU_SLUG === $hook;
		$is_product_edit = $screen && 'product' === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_settings && ! $is_product_edit ) {
			return;
		}

		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style(
			'cuw-admin',
			plugins_url( 'assets/css/admin.css', __FILE__ ),
			array(),
			self::VERSION
		);

		if ( $is_product_edit ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_script(
				'cuw-admin',
				plugins_url( 'assets/js/admin.js', __FILE__ ),
				array( 'jquery', 'wc-enhanced-select' ),
				self::VERSION,
				true
			);
		}
	}

	public function frontend_enqueue_assets() {
		wp_enqueue_style(
			'cuw-frontend',
			plugins_url( 'assets/css/frontend.css', __FILE__ ),
			array(),
			self::VERSION
		);
		wp_enqueue_script(
			'cuw-frontend',
			plugins_url( 'assets/js/frontend.js', __FILE__ ),
			array(),
			self::VERSION,
			true
		);
		wp_localize_script(
			'cuw-frontend',
			'cuwFrontend',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'cuw_refresh_cart_sections' ),
				'paginationLabel' => __( 'Przejdz do slajdu %d', 'cart-upsells-woocommerce' ),
			)
		);
	}

	public function maybe_handle_settings_save() {
		if ( ! isset( $_POST['cuw_action'] ) ) {
			return;
		}

		$action = sanitize_text_field( wp_unslash( $_POST['cuw_action'] ) );

		if ( 'save_settings' !== $action ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Nie masz uprawnień do zapisania tych ustawień.', 'cart-upsells-woocommerce' ) );
		}

		check_admin_referer( 'cuw_save_settings' );

		$limit              = isset( $_POST['cuw_limit'] ) ? max( 1, absint( wp_unslash( $_POST['cuw_limit'] ) ) ) : 8;
		$cart_title         = isset( $_POST['cuw_cart_title'] ) ? sanitize_text_field( wp_unslash( $_POST['cuw_cart_title'] ) ) : '';
		$cart_description   = isset( $_POST['cuw_cart_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cuw_cart_description'] ) ) : '';
		$new_badge_text     = isset( $_POST['cuw_new_badge_text'] ) ? sanitize_text_field( wp_unslash( $_POST['cuw_new_badge_text'] ) ) : '';
		$new_badge_days     = isset( $_POST['cuw_new_badge_days'] ) ? max( 1, absint( wp_unslash( $_POST['cuw_new_badge_days'] ) ) ) : 60;

		update_option(
			self::OPTION_SETTINGS,
			array(
				'limit'            => $limit,
				'cart_title'       => $cart_title,
				'cart_description' => $cart_description,
				'new_badge_text'   => $new_badge_text,
				'new_badge_days'   => $new_badge_days,
			)
		);

		$redirect_url = add_query_arg(
			array(
				'page'        => self::MENU_SLUG,
				'cuw-updated' => 1,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	private function get_settings() {
		$settings = get_option( self::OPTION_SETTINGS, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$settings = wp_parse_args(
			$settings,
			array(
				'limit'            => 8,
				'cart_title'       => __( 'Polecane do koszyka', 'cart-upsells-woocommerce' ),
				'cart_description' => __( 'Kolejność produktów wynika z sumy wag przypisanych do upselli przez produkty znajdujące się w koszyku.', 'cart-upsells-woocommerce' ),
				'new_badge_text'   => __( 'Nowość', 'cart-upsells-woocommerce' ),
				'new_badge_days'   => 60,
			)
		);

		$settings['limit']            = max( 1, absint( $settings['limit'] ) );
		$settings['cart_title']       = sanitize_text_field( $settings['cart_title'] );
		$settings['cart_description'] = sanitize_textarea_field( $settings['cart_description'] );
		$settings['new_badge_text']   = sanitize_text_field( $settings['new_badge_text'] );
		$settings['new_badge_days']   = max( 1, absint( $settings['new_badge_days'] ) );

		return $settings;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = $this->get_settings();
		?>
		<div class="wrap woocommerce cuw-settings">
			<h1><?php echo esc_html__( 'Cart Upsells Woocommerce', 'cart-upsells-woocommerce' ); ?></h1>

			<?php if ( isset( $_GET['cuw-updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Ustawienia zostały zapisane.', 'cart-upsells-woocommerce' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="cuw-settings__card">
				<p class="description">
					<?php echo esc_html__( 'Przypisywanie upselli odbywa się bezpośrednio w edycji produktu, w zakładce "Cart Upsells Woocommerce". Tutaj ustawiasz globalne opcje widoku karuzeli koszyka.', 'cart-upsells-woocommerce' ); ?>
				</p>

				<form method="post" action="">
					<input type="hidden" name="cuw_action" value="save_settings" />
					<?php wp_nonce_field( 'cuw_save_settings' ); ?>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="cuw_limit"><?php echo esc_html__( 'Limit wyświetlanych produktów', 'cart-upsells-woocommerce' ); ?></label>
								</th>
								<td>
									<input
										type="number"
										min="1"
										step="1"
										id="cuw_limit"
										name="cuw_limit"
										value="<?php echo esc_attr( $settings['limit'] ); ?>"
										class="small-text"
									/>
									<p class="description"><?php echo esc_html__( 'Tyle najwyżej ocenionych upselli pokaże się w koszyku.', 'cart-upsells-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cuw_cart_title"><?php echo esc_html__( 'Nagłówek karuzeli', 'cart-upsells-woocommerce' ); ?></label>
								</th>
								<td>
									<input
										type="text"
										id="cuw_cart_title"
										name="cuw_cart_title"
										value="<?php echo esc_attr( $settings['cart_title'] ); ?>"
										class="regular-text"
									/>
									<p class="description"><?php echo esc_html__( 'Tekst wyświetlany jako nagłówek sekcji upselli w koszyku.', 'cart-upsells-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cuw_cart_description"><?php echo esc_html__( 'Opis pod nagłówkiem', 'cart-upsells-woocommerce' ); ?></label>
								</th>
								<td>
									<textarea
										id="cuw_cart_description"
										name="cuw_cart_description"
										rows="4"
										class="large-text"
									><?php echo esc_textarea( $settings['cart_description'] ); ?></textarea>
									<p class="description"><?php echo esc_html__( 'Opis widoczny pod nagłówkiem sekcji upselli w koszyku.', 'cart-upsells-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cuw_new_badge_text"><?php echo esc_html__( 'Tekst plakietki nowości', 'cart-upsells-woocommerce' ); ?></label>
								</th>
								<td>
									<input
										type="text"
										id="cuw_new_badge_text"
										name="cuw_new_badge_text"
										value="<?php echo esc_attr( $settings['new_badge_text'] ); ?>"
										class="regular-text"
									/>
									<p class="description"><?php echo esc_html__( 'Tekst małej plakietki widocznej na nowych produktach w karuzeli, np. "Nowość".', 'cart-upsells-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="cuw_new_badge_days"><?php echo esc_html__( 'Liczba dni dla nowości', 'cart-upsells-woocommerce' ); ?></label>
								</th>
								<td>
									<input
										type="number"
										min="1"
										step="1"
										id="cuw_new_badge_days"
										name="cuw_new_badge_days"
										value="<?php echo esc_attr( $settings['new_badge_days'] ); ?>"
										class="small-text"
									/>
									<p class="description"><?php echo esc_html__( 'Jeśli produkt został opublikowany w ciągu tylu ostatnich dni, pokaże się na nim plakietka nowości.', 'cart-upsells-woocommerce' ); ?></p>
								</td>
							</tr>
						</tbody>
					</table>

					<?php submit_button( __( 'Zapisz ustawienia', 'cart-upsells-woocommerce' ) ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public function register_product_data_tab( $tabs ) {
		$tabs['cuw_cart_upsells'] = array(
			'label'    => __( 'Cart Upsells Woocommerce', 'cart-upsells-woocommerce' ),
			'target'   => 'cuw_cart_upsells_product_data',
			'priority' => 80,
		);

		return $tabs;
	}

	public function render_product_data_panel() {
		global $post;

		$product_id       = $post ? absint( $post->ID ) : 0;
		$upsells          = $this->get_product_upsells( $product_id );
		$cart_description = $this->get_product_cart_description( $product_id );

		if ( empty( $upsells ) ) {
			$upsells = array(
				array(
					'product_id' => 0,
					'weight'     => '',
				),
			);
		}

		?>
		<div id="cuw_cart_upsells_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field">
					<label><?php echo esc_html__( 'Zasada działania', 'cart-upsells-woocommerce' ); ?></label>
					<span class="wrap">
						<?php echo esc_html__( 'Dla tego produktu możesz dodać dowolną liczbę upselli. Każdy upsell ma własną wagę przypisaną tylko do tej relacji. W koszyku wagi z różnych produktów są sumowane, ale nigdy nie są mnożone przez ilość sztuk.', 'cart-upsells-woocommerce' ); ?>
					</span>
				</p>
			</div>

			<div class="options_group cuw-product-panel">
				<p class="form-field cuw-cart-description-field">
					<label for="<?php echo esc_attr( self::PRODUCT_CART_DESCRIPTION_META ); ?>"><?php echo esc_html__( 'Opis w koszyku', 'cart-upsells-woocommerce' ); ?></label>
					<textarea
						id="<?php echo esc_attr( self::PRODUCT_CART_DESCRIPTION_META ); ?>"
						name="<?php echo esc_attr( self::PRODUCT_CART_DESCRIPTION_META ); ?>"
						rows="4"
						maxlength="72"
						placeholder="<?php echo esc_attr__( 'Ten opis będzie widoczny wyłącznie w karuzeli Cart Upsells Woocommerce.', 'cart-upsells-woocommerce' ); ?>"
					><?php echo esc_textarea( $cart_description ); ?></textarea>
					<span class="description"><?php echo esc_html__( 'Jeśli pole zostanie puste, w karuzeli pokaże się standardowy krótki opis produktu. Zalecana długość: do 72 znaków.', 'cart-upsells-woocommerce' ); ?></span>
				</p>

				<div class="cuw-product-upsells" data-next-index="<?php echo esc_attr( count( $upsells ) ); ?>">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php echo esc_html__( 'Produkt upsellowy', 'cart-upsells-woocommerce' ); ?></th>
								<th class="cuw-product-upsells__weight-column"><?php echo esc_html__( 'Waga', 'cart-upsells-woocommerce' ); ?></th>
								<th class="cuw-product-upsells__actions-column"><?php echo esc_html__( 'Akcje', 'cart-upsells-woocommerce' ); ?></th>
							</tr>
						</thead>
						<tbody id="cuw-product-upsells-body">
							<?php foreach ( $upsells as $index => $upsell_row ) : ?>
								<?php
								$this->render_product_upsell_row(
									$index,
									isset( $upsell_row['product_id'] ) ? absint( $upsell_row['product_id'] ) : 0,
									isset( $upsell_row['weight'] ) ? $upsell_row['weight'] : ''
								);
								?>
							<?php endforeach; ?>
						</tbody>
					</table>

					<p class="cuw-product-upsells__footer">
						<button type="button" class="button button-secondary" id="cuw-add-product-upsell"><?php echo esc_html__( 'Dodaj upsell', 'cart-upsells-woocommerce' ); ?></button>
					</p>

					<script type="text/html" id="tmpl-cuw-product-upsell-row">
						<?php
						ob_start();
						$this->render_product_upsell_row( '__INDEX__', 0, '' );
						echo trim( ob_get_clean() );
						?>
					</script>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_product_upsell_row( $index, $upsell_id, $weight ) {
		?>
		<tr class="cuw-product-upsell-row">
			<td>
				<?php
				$this->render_product_search_select(
					sprintf( 'cuw_product_upsells[%s][product_id]', $index ),
					$upsell_id,
					__( 'Wyszukaj produkt upsellowy', 'cart-upsells-woocommerce' )
				);
				?>
			</td>
			<td class="cuw-product-upsell-row__weight">
				<input
					type="number"
					min="1"
					step="1"
					class="short"
					name="<?php echo esc_attr( sprintf( 'cuw_product_upsells[%s][weight]', $index ) ); ?>"
					value="<?php echo '' === $weight ? '' : esc_attr( $weight ); ?>"
					placeholder="<?php echo esc_attr__( 'np. 500', 'cart-upsells-woocommerce' ); ?>"
				/>
			</td>
			<td class="cuw-product-upsell-row__actions">
				<button type="button" class="button-link-delete cuw-remove-product-upsell"><?php echo esc_html__( 'Usuń', 'cart-upsells-woocommerce' ); ?></button>
			</td>
		</tr>
		<?php
	}

	private function render_product_search_select( $name, $selected_id, $placeholder ) {
		$selected_id = absint( $selected_id );
		?>
		<select
			class="wc-product-search cuw-product-search"
			name="<?php echo esc_attr( $name ); ?>"
			data-action="woocommerce_json_search_products"
			data-security="<?php echo esc_attr( wp_create_nonce( 'search-products' ) ); ?>"
			data-placeholder="<?php echo esc_attr( $placeholder ); ?>"
			data-allow_clear="true"
			style="width: 100%;"
		>
			<option value=""></option>
			<?php if ( $selected_id ) : ?>
				<?php $product = wc_get_product( $selected_id ); ?>
				<?php if ( $product ) : ?>
					<option value="<?php echo esc_attr( $selected_id ); ?>" selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
				<?php endif; ?>
			<?php endif; ?>
		</select>
		<?php
	}

	public function save_product_upsells_data( $product ) {
		$raw_upsells      = isset( $_POST['cuw_product_upsells'] ) ? wp_unslash( $_POST['cuw_product_upsells'] ) : array();
		$upsells          = $this->sanitize_posted_product_upsells( $raw_upsells, $product->get_id() );
		$cart_description = isset( $_POST[ self::PRODUCT_CART_DESCRIPTION_META ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ self::PRODUCT_CART_DESCRIPTION_META ] ) ) : '';

		$product->update_meta_data( self::PRODUCT_CART_DESCRIPTION_META, $cart_description );
		$product->update_meta_data( self::PRODUCT_UPSELLS_META, $upsells );
	}

	private function sanitize_posted_product_upsells( $raw_upsells, $source_product_id ) {
		$sanitized = array();

		if ( ! is_array( $raw_upsells ) ) {
			return array();
		}

		foreach ( $raw_upsells as $upsell_row ) {
			if ( ! is_array( $upsell_row ) ) {
				continue;
			}

			$upsell_id = isset( $upsell_row['product_id'] ) ? absint( $upsell_row['product_id'] ) : 0;
			$weight    = isset( $upsell_row['weight'] ) ? absint( $upsell_row['weight'] ) : 0;

			if ( ! $upsell_id || ! $weight || $source_product_id === $upsell_id || ! wc_get_product( $upsell_id ) ) {
				continue;
			}

			$sanitized[ $upsell_id ] = array(
				'product_id' => $upsell_id,
				'weight'     => $weight,
			);
		}

		return array_values( $sanitized );
	}

	private function sanitize_saved_product_upsells( $raw_upsells, $source_product_id = 0 ) {
		$sanitized = array();

		if ( ! is_array( $raw_upsells ) ) {
			return array();
		}

		foreach ( $raw_upsells as $upsell_row ) {
			if ( ! is_array( $upsell_row ) ) {
				continue;
			}

			$upsell_id = isset( $upsell_row['product_id'] ) ? absint( $upsell_row['product_id'] ) : 0;
			$weight    = isset( $upsell_row['weight'] ) ? absint( $upsell_row['weight'] ) : 0;

			if ( ! $upsell_id || ! $weight || $source_product_id === $upsell_id || ! wc_get_product( $upsell_id ) ) {
				continue;
			}

			$sanitized[ $upsell_id ] = array(
				'product_id' => $upsell_id,
				'weight'     => $weight,
			);
		}

		return array_values( $sanitized );
	}

	private function get_product_upsells( $product_id ) {
		if ( ! $product_id ) {
			return array();
		}

		$stored_upsells = get_post_meta( $product_id, self::PRODUCT_UPSELLS_META, true );

		return $this->sanitize_saved_product_upsells( $stored_upsells, $product_id );
	}

	private function get_product_cart_description( $product_id ) {
		if ( ! $product_id ) {
			return '';
		}

		return sanitize_textarea_field( (string) get_post_meta( $product_id, self::PRODUCT_CART_DESCRIPTION_META, true ) );
	}

	public function register_csv_export_columns( $columns ) {
		$columns[ self::CSV_COLUMN_CART_DESCRIPTION ] = self::CSV_COLUMN_CART_DESCRIPTION;

		for ( $index = 1; $index <= $this->get_csv_export_upsell_slots_count(); $index++ ) {
			$columns[ self::CSV_UPSELL_PRODUCT_PREFIX . $index ] = sprintf( 'cart_upsell_product_%d', $index );
			$columns[ self::CSV_UPSELL_WEIGHT_PREFIX . $index ]  = sprintf( 'cart_upsell_weight_%d', $index );
		}

		return $columns;
	}

	public function get_csv_export_cart_description( $value, $product ) {
		return $this->get_product_cart_description( $product->get_id() );
	}

	public function get_csv_export_dynamic_upsell_value( $value, $product ) {
		$filter_name = current_filter();
		$upsells     = $this->get_product_upsells( $product->get_id() );

		if ( preg_match( '/cart_upsell_product_(\d+)$/', $filter_name, $matches ) ) {
			$index = max( 0, absint( $matches[1] ) - 1 );

			if ( empty( $upsells[ $index ]['product_id'] ) ) {
				return '';
			}

			$upsell_product = wc_get_product( absint( $upsells[ $index ]['product_id'] ) );

			return $upsell_product ? (string) $upsell_product->get_sku() : '';
		}

		if ( preg_match( '/cart_upsell_weight_(\d+)$/', $filter_name, $matches ) ) {
			$index = max( 0, absint( $matches[1] ) - 1 );

			return isset( $upsells[ $index ]['weight'] ) ? (string) absint( $upsells[ $index ]['weight'] ) : '';
		}

		return $value;
	}

	public function register_csv_import_mapping_options( $options ) {
		$options[ self::CSV_COLUMN_CART_DESCRIPTION ] = self::CSV_COLUMN_CART_DESCRIPTION;

		for ( $index = 1; $index <= self::CSV_MAX_UPSELL_SLOTS; $index++ ) {
			$options[ self::CSV_UPSELL_PRODUCT_PREFIX . $index ] = sprintf( 'cart_upsell_product_%d', $index );
			$options[ self::CSV_UPSELL_WEIGHT_PREFIX . $index ]  = sprintf( 'cart_upsell_weight_%d', $index );
		}

		return $options;
	}

	public function register_csv_import_mapping_default_columns( $columns ) {
		$columns['cart_upsell_description'] = self::CSV_COLUMN_CART_DESCRIPTION;

		for ( $index = 1; $index <= self::CSV_MAX_UPSELL_SLOTS; $index++ ) {
			$product_column = self::CSV_UPSELL_PRODUCT_PREFIX . $index;
			$weight_column  = self::CSV_UPSELL_WEIGHT_PREFIX . $index;

			$columns[ $product_column ] = $product_column;
			$columns[ $weight_column ]  = $weight_column;
		}

		return $columns;
	}

	public function import_csv_product_data( $product, $data ) {
		if ( array_key_exists( self::CSV_COLUMN_CART_DESCRIPTION, $data ) ) {
			$product->update_meta_data(
				self::PRODUCT_CART_DESCRIPTION_META,
				sanitize_textarea_field( wp_unslash( $data[ self::CSV_COLUMN_CART_DESCRIPTION ] ) )
			);
		}

		$imported_upsells = array();
		$source_product_id = $product->get_id();

		for ( $index = 1; $index <= self::CSV_MAX_UPSELL_SLOTS; $index++ ) {
			$product_key = self::CSV_UPSELL_PRODUCT_PREFIX . $index;
			$weight_key  = self::CSV_UPSELL_WEIGHT_PREFIX . $index;

			if ( ! array_key_exists( $product_key, $data ) && ! array_key_exists( $weight_key, $data ) ) {
				continue;
			}

			$upsell_reference = array_key_exists( $product_key, $data ) ? trim( (string) wp_unslash( $data[ $product_key ] ) ) : '';
			$weight           = array_key_exists( $weight_key, $data ) ? absint( wp_unslash( $data[ $weight_key ] ) ) : 0;
			$upsell_id        = $this->resolve_csv_upsell_product_reference( $upsell_reference );

			if ( ! $upsell_id || ! $weight || ( $source_product_id && $source_product_id === $upsell_id ) ) {
				continue;
			}

			$imported_upsells[ $upsell_id ] = array(
				'product_id' => $upsell_id,
				'weight'     => $weight,
			);
		}

		if ( ! empty( $imported_upsells ) || $this->csv_contains_upsell_columns( $data ) ) {
			$product->update_meta_data( self::PRODUCT_UPSELLS_META, array_values( $imported_upsells ) );
		}

		return $product;
	}

	private function get_csv_export_upsell_slots_count() {
		static $slots_count = null;

		if ( null !== $slots_count ) {
			return $slots_count;
		}

		$slots_count = 1;
		$product_ids = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => self::PRODUCT_UPSELLS_META,
			)
		);

		foreach ( $product_ids as $product_id ) {
			$slots_count = max( $slots_count, count( $this->get_product_upsells( $product_id ) ) );
		}

		$slots_count = min( max( 1, $slots_count ), self::CSV_MAX_UPSELL_SLOTS );

		return $slots_count;
	}

	private function resolve_csv_upsell_product_reference( $reference ) {
		$reference = trim( (string) $reference );

		if ( '' === $reference ) {
			return 0;
		}

		$product_id = wc_get_product_id_by_sku( $reference );

		return $product_id && wc_get_product( $product_id ) ? absint( $product_id ) : 0;
	}

	private function csv_contains_upsell_columns( $data ) {
		for ( $index = 1; $index <= self::CSV_MAX_UPSELL_SLOTS; $index++ ) {
			if ( array_key_exists( self::CSV_UPSELL_PRODUCT_PREFIX . $index, $data ) || array_key_exists( self::CSV_UPSELL_WEIGHT_PREFIX . $index, $data ) ) {
				return true;
			}
		}

		return false;
	}

	private function build_upsell_engine_data() {
		$empty_state = array(
			'ranked_upsells' => array(),
		);

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return $empty_state;
		}

		$settings           = $this->get_settings();
		$cart_product_ids   = array();
		$processed_products = array();
		$upsell_scores      = array();

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product_id = isset( $cart_item['product_id'] ) ? absint( $cart_item['product_id'] ) : 0;

			if ( ! $product_id ) {
				continue;
			}

			$cart_product_ids[] = $product_id;

			if ( isset( $processed_products[ $product_id ] ) ) {
				continue;
			}

			$processed_products[ $product_id ] = true;

			foreach ( $this->get_product_upsells( $product_id ) as $upsell_row ) {
				$upsell_id = isset( $upsell_row['product_id'] ) ? absint( $upsell_row['product_id'] ) : 0;
				$weight    = isset( $upsell_row['weight'] ) ? absint( $upsell_row['weight'] ) : 0;

				if ( ! $upsell_id || ! $weight ) {
					continue;
				}

				$upsell_product = wc_get_product( $upsell_id );
				$upsell_name    = $upsell_product ? $upsell_product->get_name() : sprintf( 'ID #%d', $upsell_id );

				if ( ! isset( $upsell_scores[ $upsell_id ] ) ) {
					$upsell_scores[ $upsell_id ] = array(
						'product_id'   => $upsell_id,
						'product_name' => $upsell_name,
						'score'        => 0,
						'price'        => $upsell_product ? (float) $upsell_product->get_price() : 0,
					);
				}

				$upsell_scores[ $upsell_id ]['score'] += $weight;
			}
		}

		$cart_product_ids = array_values( array_unique( $cart_product_ids ) );
		$ranked_upsells   = array();

		foreach ( $upsell_scores as $upsell_id => $score_data ) {
			$upsell_id = absint( $upsell_id );
			$product   = wc_get_product( $upsell_id );

			if ( ! $this->is_eligible_upsell_product( $product, $upsell_id, $cart_product_ids ) ) {
				continue;
			}

			$ranked_upsells[] = array(
				'product' => $product,
				'score'   => $score_data['score'],
				'price'   => $product ? (float) $product->get_price() : 0,
			);
		}

		usort(
			$ranked_upsells,
			function ( $first_item, $second_item ) {
				return $this->compare_ranked_upsell_items( $first_item, $second_item );
			}
		);

		return array(
			'ranked_upsells' => array_slice( $ranked_upsells, 0, $settings['limit'] ),
		);
	}

	private function compare_ranked_upsell_items( array $first_item, array $second_item ) {
		$first_score  = isset( $first_item['score'] ) ? (int) $first_item['score'] : 0;
		$second_score = isset( $second_item['score'] ) ? (int) $second_item['score'] : 0;

		if ( $first_score !== $second_score ) {
			return $second_score <=> $first_score;
		}

		$first_price  = isset( $first_item['price'] ) ? (float) $first_item['price'] : 0;
		$second_price = isset( $second_item['price'] ) ? (float) $second_item['price'] : 0;

		if ( $first_price !== $second_price ) {
			return $second_price <=> $first_price;
		}

		$first_name  = isset( $first_item['product_name'] ) ? $first_item['product_name'] : ( isset( $first_item['product'] ) && $first_item['product'] ? $first_item['product']->get_name() : '' );
		$second_name = isset( $second_item['product_name'] ) ? $second_item['product_name'] : ( isset( $second_item['product'] ) && $second_item['product'] ? $second_item['product']->get_name() : '' );

		return strnatcasecmp( $first_name, $second_name );
	}

	private function is_eligible_upsell_product( $product, $upsell_id, array $cart_product_ids ) {
		return $product
			&& ! in_array( $upsell_id, $cart_product_ids, true )
			&& $product->is_visible()
			&& $product->is_purchasable()
			&& $product->is_in_stock();
	}

	public function render_cart_upsells() {
		echo $this->get_upsells_root_html( 'cart' );
	}

	public function render_mini_cart_upsells() {
		echo $this->get_upsells_root_html( 'mini-cart' );
	}

	private function normalize_upsells_context( $context ) {
		$allowed_contexts = array( 'cart', 'mini-cart' );

		if ( in_array( $context, $allowed_contexts, true ) ) {
			return $context;
		}

		return 'cart';
	}

	private function get_upsells_context_columns( $context ) {
		switch ( $this->normalize_upsells_context( $context ) ) {
			case 'mini-cart':
				return array(
					'desktop' => 1,
					'tablet'  => 1,
					'mobile'  => 1,
				);
			case 'cart':
			default:
				return array(
					'desktop' => 3,
					'tablet'  => 2,
					'mobile'  => 1,
				);
		}
	}

	private function get_upsells_root_html( $context ) {
		$context = $this->normalize_upsells_context( $context );
		$content = $this->get_upsells_content_html( $context );
		$classes = array(
			'cuw-cart-upsells-wrap',
			'cuw-cart-upsells-wrap--' . $context,
		);

		if ( '' === trim( $content ) ) {
			$classes[] = 'is-empty';
		}

		$tag = 'mini-cart' === $context ? 'li' : 'div';

		return sprintf(
			'<%1$s class="%2$s" data-cuw-upsells-root="%3$s">%4$s</%1$s>',
			esc_html( $tag ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $context ),
			$content
		);
	}

	private function get_upsells_content_html( $context ) {
		$context         = $this->normalize_upsells_context( $context );
		$settings        = $this->get_settings();
		$engine_data     = $this->build_upsell_engine_data();
		$ranked_upsells  = $engine_data['ranked_upsells'];
		$columns         = $this->get_upsells_context_columns( $context );
		$left_arrow_url   = plugins_url( 'assets/img/angle-left.svg', __FILE__ );
		$right_arrow_url  = plugins_url( 'assets/img/angle-right.svg', __FILE__ );
		$header_icon_url  = plugins_url( 'assets/img/ashopping-cart.svg', __FILE__ );
		$title_id        = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'cuw-cart-upsells-title-' . $context . '-' ) : uniqid( 'cuw-cart-upsells-title-' . $context . '-', false );

		if ( empty( $ranked_upsells ) ) {
			return '';
		}

		ob_start();
		?>
		<section
			class="cuw-cart-upsells cuw-cart-upsells--<?php echo esc_attr( $context ); ?>"
			aria-labelledby="<?php echo esc_attr( $title_id ); ?>"
			data-cuw-columns-desktop="<?php echo esc_attr( $columns['desktop'] ); ?>"
			data-cuw-columns-tablet="<?php echo esc_attr( $columns['tablet'] ); ?>"
			data-cuw-columns-mobile="<?php echo esc_attr( $columns['mobile'] ); ?>"
			>
				<div class="cuw-cart-upsells__header">
					<div class="cuw-cart-upsells__header-main">
						<div class="cuw-cart-upsells__icon-wrap" aria-hidden="true">
							<span class="cuw-cart-upsells__icon-bg">
								<span class="cuw-cart-upsells__icon" style="<?php echo esc_attr( "--cuw-icon-url: url('" . esc_url_raw( $header_icon_url ) . "');" ); ?>"></span>
							</span>
						</div>

						<div class="cuw-cart-upsells__intro">
							<h2 id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( $settings['cart_title'] ); ?></h2>
							<?php if ( $settings['cart_description'] ) : ?>
								<p><?php echo esc_html( $settings['cart_description'] ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<span class="cuw-cart-upsells__badge"><?php echo esc_html__( 'Polecane', 'cart-upsells-woocommerce' ); ?></span>
				</div>

			<div class="cuw-carousel">
				<div class="cuw-carousel__stage">
					<div class="cuw-carousel__overlay-controls">
						<button type="button" class="cuw-carousel__nav cuw-carousel__nav--prev" aria-label="<?php echo esc_attr__( 'Pokaż poprzednie produkty', 'cart-upsells-woocommerce' ); ?>">
							<span class="cuw-carousel__nav-icon" style="<?php echo esc_attr( "--cuw-icon-url: url('" . esc_url_raw( $left_arrow_url ) . "');" ); ?>" aria-hidden="true"></span>
						</button>
						<button type="button" class="cuw-carousel__nav cuw-carousel__nav--next" aria-label="<?php echo esc_attr__( 'Pokaż kolejne produkty', 'cart-upsells-woocommerce' ); ?>">
							<span class="cuw-carousel__nav-icon" style="<?php echo esc_attr( "--cuw-icon-url: url('" . esc_url_raw( $right_arrow_url ) . "');" ); ?>" aria-hidden="true"></span>
						</button>
					</div>

					<div class="cuw-carousel__viewport">
						<div class="cuw-carousel__track">
							<?php foreach ( $ranked_upsells as $upsell_item ) : ?>
								<?php $this->render_upsell_card( $upsell_item['product'] ); ?>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<div class="cuw-carousel__footer">
					<div class="cuw-carousel__pagination" aria-label="<?php echo esc_attr__( 'Paginacja karuzeli upselli', 'cart-upsells-woocommerce' ); ?>"></div>
					<div class="cuw-carousel__controls">
						<button type="button" class="cuw-carousel__nav cuw-carousel__nav--prev" aria-label="<?php echo esc_attr__( 'Pokaż poprzednie produkty', 'cart-upsells-woocommerce' ); ?>">
							<span class="cuw-carousel__nav-icon" style="<?php echo esc_attr( "--cuw-icon-url: url('" . esc_url_raw( $left_arrow_url ) . "');" ); ?>" aria-hidden="true"></span>
						</button>
						<button type="button" class="cuw-carousel__nav cuw-carousel__nav--next" aria-label="<?php echo esc_attr__( 'Pokaż kolejne produkty', 'cart-upsells-woocommerce' ); ?>">
							<span class="cuw-carousel__nav-icon" style="<?php echo esc_attr( "--cuw-icon-url: url('" . esc_url_raw( $right_arrow_url ) . "');" ); ?>" aria-hidden="true"></span>
						</button>
					</div>
				</div>
			</div>
		</section>
		<?php

		return ob_get_clean();
	}

	private function render_upsell_card( $product ) {
		$product_id         = $product->get_id();
		$product_url        = get_permalink( $product_id );
		$product_name_limit = wp_is_mobile() ? 55 : 60;
		$product_name       = $this->truncate_text_by_characters( wp_strip_all_tags( $product->get_name() ), $product_name_limit );
		$product_excerpt    = $this->get_product_cart_description( $product_id );
		$product_excerpt    = $product_excerpt ? wp_strip_all_tags( $product_excerpt ) : wp_strip_all_tags( $product->get_short_description() );
		$product_excerpt    = $this->truncate_text_by_characters( $product_excerpt, 72 );
		$new_badge_label    = $this->get_product_new_badge_label( $product );
		$previous_product   = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		$GLOBALS['product'] = $product;
		?>
		<article class="cuw-card">
			<?php if ( $new_badge_label ) : ?>
				<span class="cuw-card__badge cuw-card__badge--new"><?php echo esc_html( $new_badge_label ); ?></span>
			<?php endif; ?>

			<a class="cuw-card__image" href="<?php echo esc_url( $product_url ); ?>" draggable="false">
				<?php echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ); ?>
			</a>

			<div class="cuw-card__body">
				<h3 class="cuw-card__title">
					<a href="<?php echo esc_url( $product_url ); ?>" draggable="false"><?php echo esc_html( $product_name ); ?></a>
				</h3>

				<p class="cuw-card__excerpt"><?php echo esc_html( $product_excerpt ); ?></p>

				<?php $card_price_html = $this->get_card_price_html( $product ); ?>
				<?php if ( $card_price_html ) : ?>
					<div class="cuw-card__price"><?php echo wp_kses_post( $card_price_html ); ?></div>
				<?php endif; ?>
			</div>

			<div class="cuw-card__actions">
				<?php woocommerce_template_loop_add_to_cart(); ?>
			</div>
		</article>
		<?php

		if ( $previous_product ) {
			$GLOBALS['product'] = $previous_product;
		} else {
			unset( $GLOBALS['product'] );
		}
	}

	private function truncate_text_by_characters( $text, $limit ) {
		$text  = trim( wp_strip_all_tags( (string) $text ) );
		$limit = max( 0, (int) $limit );

		if ( '' === $text || 0 === $limit ) {
			return '';
		}

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text ) <= $limit ) {
				return $text;
			}

			return rtrim( mb_substr( $text, 0, $limit ) ) . '...';
		}

		if ( strlen( $text ) <= $limit ) {
			return $text;
		}

		return rtrim( substr( $text, 0, $limit ) ) . '...';
	}

	private function get_product_new_badge_label( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$settings   = $this->get_settings();
		$badge_text = trim( (string) $settings['new_badge_text'] );
		$badge_days = max( 1, absint( $settings['new_badge_days'] ) );

		if ( '' === $badge_text ) {
			return '';
		}

		$published_timestamp = get_post_time( 'U', true, $product->get_id() );
		$current_timestamp   = current_time( 'timestamp', true );

		if ( empty( $published_timestamp ) || $published_timestamp > $current_timestamp ) {
			return '';
		}

		$age_in_seconds = $current_timestamp - $published_timestamp;
		$age_in_days    = $age_in_seconds / DAY_IN_SECONDS;

		if ( $age_in_days > $badge_days ) {
			return '';
		}

		return $badge_text;
	}

	private function get_card_price_html( $product ) {
		if ( ! $product ) {
			return '';
		}

		$current_price = 0.0;
		$regular_price = 0.0;
		$has_price     = false;

		if ( $product->is_type( 'variable' ) ) {
			$current_price = (float) $product->get_variation_price( 'min', true );
			$regular_price = (float) $product->get_variation_regular_price( 'min', true );
			$has_price     = '' !== (string) $product->get_variation_price( 'min', false );
		} else {
			$current_raw = $product->get_price();

			if ( '' === $current_raw || null === $current_raw ) {
				return '';
			}

			$has_price     = true;
			$current_price = (float) wc_get_price_to_display(
				$product,
				array(
					'price' => (float) $current_raw,
				)
			);

			$regular_raw = $product->get_regular_price();

			if ( '' !== $regular_raw && null !== $regular_raw ) {
				$regular_price = (float) wc_get_price_to_display(
					$product,
					array(
						'price' => (float) $regular_raw,
					)
				);
			}
		}

		if ( ! $has_price ) {
			return '';
		}

		if ( $product->is_on_sale() && $regular_price > $current_price ) {
			return sprintf(
				'<span class="price"><del>%1$s</del><ins>%2$s</ins></span>',
				wc_price( $regular_price ),
				wc_price( $current_price )
			);
		}

		return sprintf(
			'<span class="price">%s</span>',
			wc_price( $current_price )
		);
	}

	public function ajax_refresh_cart_sections() {
		check_ajax_referer( 'cuw_refresh_cart_sections', 'nonce' );

			wp_send_json_success(
				array(
					'cart_upsells_html'      => $this->get_upsells_root_html( 'cart' ),
					'mini_cart_upsells_html' => $this->get_upsells_root_html( 'mini-cart' ),
				)
			);
		}
}

new Cart_Upsells_WooCommerce();
