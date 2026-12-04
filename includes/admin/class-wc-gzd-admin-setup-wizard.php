<?php
/**
 * WC GZD Setup Wizard Class
 *
 * @package  woocommerce-germanized
 * @since    2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_GZD_Admin_Setup_Wizard' ) ) :

	/**
	 * The Storefront NUX Admin class
	 */
	class WC_GZD_Admin_Setup_Wizard {

		/**
		 * Current step
		 *
		 * @var string
		 */
		private $step = '';

		/**
		 * Steps for the setup wizard
		 *
		 * @var array
		 */
		private $steps = array();

		/**
		 * Setup class.
		 *
		 * @since 2.2.0
		 */
		public function __construct() {
			if ( did_action( 'plugins_loaded' ) ) {
				$this->load();
			} else {
				add_action( 'plugins_loaded', array( $this, 'load' ) );
			}
		}

		public function load() {
			if ( current_user_can( 'manage_options' ) ) {
				add_action( 'admin_menu', array( $this, 'admin_menus' ), 20 );
				add_action( 'admin_init', array( $this, 'initialize' ), 10 );
				add_action( 'admin_init', array( $this, 'setup_wizard' ), 20 );

				// Load after base has registered scripts
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ), 5 );
				add_action( 'admin_post_wc_gzd_setup', array( $this, 'save' ) );
			}
		}

		public function initialize() {
			$default_steps = array(
				'germanize'   => array(
					'name'    => __( 'Germanize', 'woocommerce-germanized' ),
					'view'    => 'germanize.php',
					'handler' => array( $this, 'wc_gzd_setup_germanize_save' ),
					'errors'  => array(
						'oss_install' => current_user_can( 'install_plugins' ) ? sprintf( __( 'There was an error while automatically installing %1$s. %2$s', 'woocommerce-germanized' ), esc_html__( 'One Stop Shop', 'woocommerce-germanized' ), \Vendidero\Germanized\PluginsHelper::get_plugin_manual_install_message( 'one-stop-shop-woocommerce' ) ) : '',
					),
					'order'   => 1,
				),
				'settings'    => array(
					'name'    => __( 'Settings', 'woocommerce-germanized' ),
					'view'    => 'settings.php',
					'handler' => array( $this, 'wc_gzd_setup_settings_save' ),
					'order'   => 2,
					'errors'  => array(),
				),
				'first_steps' => array(
					'name'             => __( 'First Steps', 'woocommerce-germanized' ),
					'view'             => 'first-steps.php',
					'order'            => 10,
					'errors'           => array(),
					'button_next'      => __( 'Start tutorial', 'woocommerce-germanized' ),
					'button_next_link' => admin_url( 'admin.php?page=wc-settings&tab=germanized&tutorial=yes' ),
				),
			);

			if ( class_exists( 'WC_GZD_Secret_Box_Helper' ) ) {
				if ( ! WC_GZD_Secret_Box_Helper::has_valid_encryption_key() ) {
					$new_key = WC_GZD_Secret_Box_Helper::get_random_encryption_key();

					if ( ! is_wp_error( $new_key ) ) {
						$default_steps['encrypt'] = array(
							'name'        => __( 'Encryption', 'woocommerce-germanized' ),
							'view'        => 'encrypt.php',
							'handler'     => array( $this, 'wc_gzd_setup_encrypt_save' ),
							'order'       => 3,
							'errors'      => array(),
							'button_next' => ( ! WC_GZD_Secret_Box_Helper::has_valid_encryption_key() && WC_GZD_Secret_Box_Helper::supports_auto_insert() ) ? esc_attr__( 'Insert key', 'woocommerce-germanized' ) : esc_attr__( 'Continue', 'woocommerce-germanized' ),
						);
					}
				}
			}

			if ( ! \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_active() && current_user_can( 'install_plugins' ) ) {
				$default_steps['shiptastic'] = array(
					'name'        => __( 'Shiptastic', 'woocommerce-germanized' ),
					'view'        => 'shiptastic.php',
					'handler'     => array( $this, 'wc_gzd_setup_shiptastic_save' ),
					'order'       => 5,
					'button_next' => __( 'Install & continue', 'woocommerce-germanized' ),
					'errors'      => array(
						'shiptastic_install' => current_user_can( 'install_plugins' ) ? sprintf( __( 'There was an error while automatically installing %1$s. %2$s', 'woocommerce-germanized' ), esc_html__( 'Shiptastic', 'woocommerce-germanized' ), \Vendidero\Germanized\PluginsHelper::get_plugin_manual_install_message( 'shiptastic-for-woocommerce' ) ) : '',
					),
				);
			}

			if ( \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_loaded() ) {
				$integrations = self::get_available_shipping_provider_integrations();

				if ( ! empty( $integrations ) ) {
					$default_steps['shipping_provider'] = array(
						'name'    => __( 'Shipping Provider', 'woocommerce-germanized' ),
						'view'    => 'provider.php',
						'handler' => array( $this, 'wc_gzd_setup_provider_save' ),
						'order'   => 6,
						'errors'  => array(),
					);
				}
			}

			$this->steps = $default_steps;
			uasort( $this->steps, array( $this, 'uasort_callback' ) );

			$order = 0;

			foreach ( $this->steps as $key => $step ) {
				$this->steps[ $key ]['order'] = ++$order;
			}

			$this->step = isset( $_REQUEST['step'] ) ? sanitize_key( wp_unslash( $_REQUEST['step'] ) ) : current( array_keys( $this->steps ) );

			// Check if a step has been skipped and maybe delete som tmp options
			if ( isset( $_GET['skip'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'wc-gzd-setup-skip' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$skipped_step = sanitize_key( wp_unslash( $_GET['skip'] ) );
			}
		}

		protected function uasort_callback( $step1, $step2 ) {
			if ( $step1['order'] === $step2['order'] ) {
				return 0;
			}

			return ( $step1['order'] < $step2['order'] ) ? -1 : 1;
		}

		protected function get_settings( $step = '' ) {
			$settings = array();

			if ( 'germanize' === $step ) {
				$pages = wc_get_page_id( 'revocation' ) < 1 ? array(
					'title'   => __( 'Pages', 'woocommerce-germanized' ),
					'desc'    => __( 'Create legal pages placeholders e.g. terms & conditions.', 'woocommerce-germanized' ),
					'id'      => 'woocommerce_gzd_create_legal_pages',
					'default' => 'yes',
					'type'    => 'gzd_toggle',
				) : array();

				$settings = array(
					array(
						'title'    => __( 'Settings', 'woocommerce-germanized' ),
						'desc'     => __( 'Germanize WooCommerce settings (e.g. currency, tax display).', 'woocommerce-germanized' ),
						'id'       => 'woocommerce_gzd_germanize_settings',
						'default'  => ( ( wc_gzd_base_country_is_eu() || wc_gzd_base_country_is_swiss_vat_area() ) && 'no' === get_option( 'woocommerce_gzd_updated_default_settings', 'no' ) ) ? 'yes' : 'no',
						'type'     => 'gzd_toggle',
						'desc_tip' => __( 'In case you\'ve already adjusted your WooCommerce settings (tax display, currency, ship to countries etc) you should skip this option.', 'woocommerce-germanized' ),
					),
					$pages,
					array(
						'title'   => _x( 'OSS status', 'install', 'woocommerce-germanized' ),
						'desc'    => sprintf( __( 'I\'m participating in the <a href="%s" target="_blank" rel="noopener">One Stop Shop (OSS) procedure</a>.', 'woocommerce-germanized' ), 'https://vat-one-stop-shop.ec.europa.eu/?prefLang=de' ) . ( ! \Vendidero\Germanized\PluginsHelper::is_oss_plugin_active() ? '<div class="wc-gzd-additional-desc">' . __( 'Activating this option will automatically install the <a href="https://wordpress.org/plugins/one-stop-shop-woocommerce/" target="_blank">One Stop Shop Plugin</a> developed by us.', 'woocommerce-germanized' ) . '</div>' : '' ),
						'id'      => 'oss_use_oss_procedure',
						'default' => 'no',
						'type'    => 'gzd_toggle',
					),
					array(
						'title'             => _x( 'OSS observer', 'install', 'woocommerce-germanized' ),
						'desc'              => __( 'Observe the OSS delivery threshold of the current year.', 'woocommerce-germanized' ) . ( ! \Vendidero\Germanized\PluginsHelper::is_oss_plugin_active() ? '<div class="wc-gzd-additional-desc">' . __( 'Get notified automatically when you are close to reaching the delivery threshold.', 'woocommerce-germanized' ) . ' ' . __( 'Activating this option will automatically install the <a href="https://wordpress.org/plugins/one-stop-shop-woocommerce/" target="_blank">One Stop Shop Plugin</a> developed by us.', 'woocommerce-germanized' ) . '</div>' : '' ),
						'id'                => 'oss_enable_auto_observation',
						'default'           => 'no',
						'type'              => 'gzd_toggle',
						'custom_attributes' => array(
							'data-show_if_oss_use_oss_procedure' => 'no',
						),
					),
					array(
						'title'   => _x( 'VAT', 'install', 'woocommerce-germanized' ),
						'desc'    => wc_gzd_base_country_is_swiss_vat_area() ? __( 'Let Germanized insert Swiss VAT rates.', 'woocommerce-germanized' ) : __( 'Let Germanized insert EU VAT rates.', 'woocommerce-germanized' ),
						'id'      => 'woocommerce_gzd_vat_rates',
						'default' => ( wc_gzd_base_country_is_eu() || wc_gzd_base_country_is_swiss_vat_area() ) ? 'yes' : 'no',
						'type'    => 'gzd_toggle',
					),
				);

				/**
				 * The EU One Stop Shop procedure is not available for Swiss (and Liechtenstein) based shops.
				 */
				if ( wc_gzd_base_country_is_swiss_vat_area() ) {
					$settings = array_values(
						array_filter(
							$settings,
							function ( $setting ) {
								return ! isset( $setting['id'] ) || ! in_array( $setting['id'], array( 'oss_use_oss_procedure', 'oss_enable_auto_observation' ), true );
							}
						)
					);
				}
			} elseif ( 'settings' === $step ) {
				$settings = array(
					array(
						'title'   => __( 'Small-Enterprise-Regulation', 'woocommerce-germanized' ),
						'desc'    => WC_GZD_Admin::instance()->get_small_business_setting_desc(),
						'id'      => 'woocommerce_gzd_small_enterprise',
						'default' => 'no',
						'type'    => 'gzd_toggle',
					),
					array(
						'title'   => __( 'Double Opt In', 'woocommerce-germanized' ),
						'desc'    => __( 'Enable customer double opt in during registration.', 'woocommerce-germanized' ) . '<div class="wc-gzd-additional-desc">' . sprintf( __( 'Sends an email to the customer after registration to verify his account. <strong>By default unactivated customers will be deleted after 7 days</strong>. You may adjust your DOI <a href="%s" target="_blank">settings</a> accordingly.', 'woocommerce-germanized' ), admin_url( 'admin.php?page=wc-settings&tab=germanized-double_opt_in' ) ) . '</div>',
						'id'      => 'woocommerce_gzd_customer_activation',
						'default' => 'no',
						'type'    => 'gzd_toggle',
					),
					array(
						'title'   => __( 'b2b exclusively?', 'woocommerce-germanized' ),
						'desc'    => __( 'Are you selling b2b exclusively?', 'woocommerce-germanized' ) . '<div class="wc-gzd-additional-desc">' . __( 'Enable this option in case you are NOT selling to consumers. Enabling this option will disable placing the withdrawal button and EU legal guarantee labels.', 'woocommerce-germanized' ) . '</div>',
						'id'      => 'woocommerce_gzd_b2b_exclusively',
						'default' => 'no',
						'type'    => 'gzd_toggle',
					),
					array(
						'title'   => __( 'Virtual only?', 'woocommerce-germanized' ),
						'desc'    => __( 'Are you selling virtual products only?', 'woocommerce-germanized' ) . '<div class="wc-gzd-additional-desc">' . __( 'Enable this option in case you are selling virtual products only. Enabling this option will disable EU legal guarantee labels.', 'woocommerce-germanized' ) . '</div>',
						'id'      => 'woocommerce_gzd_virtual_only',
						'default' => 'no',
						'type'    => 'gzd_toggle',
					),
				);
			}

			return $settings;
		}

		/**
		 * Add admin menus/screens.
		 */
		public function admin_menus() {
			add_submenu_page( '', __( 'Setup', 'woocommerce-germanized' ), __( 'Setup', 'woocommerce-germanized' ), 'manage_options', 'wc-gzd-setup' );
		}

		/**
		 * Register/enqueue scripts and styles for the Setup Wizard.
		 *
		 * Hooked onto 'admin_enqueue_scripts'.
		 */
		public function enqueue_scripts() {
			if ( $this->is_setup_wizard() ) {
				$gzd = WC_germanized();

				wp_register_style( 'woocommerce-gzd-admin', $gzd->get_assets_build_url( 'static/admin.css' ), false, WC_GERMANIZED_VERSION );
				wp_enqueue_style( 'woocommerce-gzd-admin' );

				// Register admin styles.
				wp_register_style( 'woocommerce-gzd-admin-setup-wizard', $gzd->get_assets_build_url( 'static/admin-wizard.css' ), array( 'wp-admin', 'dashicons', 'buttons', 'woocommerce-gzd-admin-settings' ), WC_GERMANIZED_VERSION );
				wp_enqueue_style( 'woocommerce-gzd-admin-setup-wizard' );

				wp_register_script( 'wc-gzd-admin', $gzd->get_assets_build_url( 'static/admin.js' ), array( 'jquery' ), WC_GERMANIZED_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
				wp_register_script( 'wc-gzd-admin-settings', $gzd->get_assets_build_url( 'static/admin-settings.js' ), array( 'wc-gzd-admin' ), WC_GERMANIZED_VERSION, true );
				wp_register_script( 'wc-gzd-admin-setup', $gzd->get_assets_build_url( 'static/admin-setup.js' ), array( 'jquery', 'wc-gzd-admin-settings', $gzd->get_wc_asset_dep_handle( 'jquery-tiptip' ) ), WC_GERMANIZED_VERSION, true );

				wp_enqueue_script( 'wc-gzd-admin-setup' );
			}
		}

		private function is_setup_wizard() {
			return ( isset( $_GET['page'] ) && 'wc-gzd-setup' === wc_clean( wp_unslash( $_GET['page'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		public function get_error_message( $step = false ) {
			if ( isset( $_GET['error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$error_key    = sanitize_key( wp_unslash( $_GET['error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$current_step = $this->get_step( $step );

				if ( isset( $current_step['errors'][ $error_key ] ) ) {
					return $current_step['errors'][ $error_key ];
				}
			}

			return false;
		}

		/**
		 * Show the setup wizard.
		 */
		public function setup_wizard() {
			if ( ! $this->is_setup_wizard() ) {
				return;
			}

			$step = $this->get_step();

			if ( ! $step ) {
				return;
			}

			ob_start();
			$this->header();
			$this->content();
			$this->footer();
			exit;
		}

		public function get_step( $key = false ) {
			if ( ! $key ) {
				$key = $this->step;
			}

			return ( isset( $this->steps[ $key ] ) ? $this->steps[ $key ] : false );
		}

		public function get_step_url( $key ) {
			if ( ! $step = $this->get_step( $key ) ) {
				return false;
			}

			return admin_url( 'admin.php?page=wc-gzd-setup&step=' . $key );
		}

		public function get_next_step() {
			$current = $this->get_step();
			$next    = $this->step;

			if ( $current['order'] < count( $this->steps ) ) {
				$order_next = $current['order'] + 1;

				foreach ( $this->steps as $step_key => $step ) {
					if ( $step['order'] === $order_next ) {
						$next = $step_key;
					}
				}
			}

			return $next;
		}

		protected function header() {
			set_current_screen( 'wc-gzd-setup' );

			$current  = $this->get_step();
			$step_pct = ceil( $current['order'] / count( $this->steps ) * 100 );
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta name="viewport" content="width=device-width" />
				<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
				<title><?php esc_html_e( 'Germanized &rsaquo; Setup Wizard', 'woocommerce-germanized' ); ?></title>
				<?php do_action( 'admin_enqueue_scripts' ); ?>
				<?php wp_print_scripts( 'wc-gzd-admin-setup-wizard' ); ?>
				<?php do_action( 'admin_print_styles' ); ?>
				<?php do_action( 'admin_print_scripts' ); ?>
				<?php do_action( 'admin_head' ); ?>
			</head>
			<body class="wc-gzd-wizard wp-core-ui wc-gzd-wizard-step-<?php echo esc_attr( $this->step ); ?>">
				<div class="wc-gzd-wizard-header">
					<div class="wc-gzd-wizard-progress-bar">
						<div class="wc-gzd-wizard-progress-bar-container">
							<div class="wc-gzd-wizard-progress-bar-filler" style="width: <?php echo esc_attr( $step_pct ); ?>%;"></div>
						</div>
					</div>
					<div class="wc-gzd-wizard-header-nav">
						<div class="wc-gzd-wizard-logo">
							<img src="<?php echo esc_url( WC_germanized()->plugin_url() . '/assets/images/germanized.svg' ); ?>" alt="<?php esc_attr_e( 'Germanized', 'woocommerce-germanized' ); ?>" />
						</div>
						<?php if ( $current['order'] < count( $this->steps ) ) : ?>
							<a class="wc-gzd-wizard-link wc-gzd-wizard-link-skip" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'skip' => esc_attr( $this->step ) ), $this->get_step_url( $this->get_next_step() ) ), 'wc-gzd-setup-skip' ) ); ?>"><?php esc_html_e( 'Skip Step', 'woocommerce-germanized' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			<?php
		}

		protected function content() {
			?>
			<form class="wc-gzd-wizard-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<div class="wc-gzd-wizard-content">
					<?php
					if ( ! empty( $this->steps[ $this->step ]['view'] ) ) {
						if ( file_exists( WC_GERMANIZED_ABSPATH . 'includes/admin/views/setup/' . $this->steps[ $this->step ]['view'] ) ) {

							// Extract the variables to a local namespace
							extract( // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
								array(
									'steps'    => $this->steps,
									'step'     => $this->step,
									'wizard'   => $this,
									'settings' => $this->get_settings( $this->step ),
								)
							);

							include 'views/setup/' . $this->steps[ $this->step ]['view'];
						}
					}
					?>

					<input type="hidden" name="action" value="wc_gzd_setup" />
					<input type="hidden" name="step" value="<?php echo esc_attr( $this->step ); ?>" />

					<?php wp_nonce_field( 'wc-gzd-setup' ); ?>
				</div>
			</form>
			<?php
		}

		/**
		 * Output the error wrapper (including the current error message, if any) within a step view.
		 */
		public function output_errors() {
			?>
			<div class="wc-gzd-wizard-error-wrapper">
				<?php if ( $error_message = $this->get_error_message() ) : ?>
					<div class="notice notice-error inline">
						<p><?php echo wp_kses_post( $error_message ); ?></p>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Output the primary step action (continue button or link) within a step view.
		 */
		public function output_links() {
			$current     = $this->get_step();
			$button_text = isset( $current['button_next'] ) ? $current['button_next'] : __( 'Continue', 'woocommerce-germanized' );
			?>
			<div class="wc-gzd-wizard-links">
				<?php if ( ! empty( $current['button_next_link'] ) ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( $current['button_next_link'] ); ?>"><?php echo esc_html( $button_text ); ?></a>
				<?php else : ?>
					<button class="button button-primary button-submit" type="submit"><?php echo esc_html( $button_text ); ?></button>
				<?php endif; ?>
			</div>
			<?php
		}

		protected function footer() {
			?>
			<div class="wc-gzd-wizard-footer">
				<div class="escape">
					<a href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'Return to WP Admin', 'woocommerce-germanized' ); ?></a>
				</div>
			</div>
			<?php do_action( 'admin_footer', '' ); ?>
			<?php do_action( 'admin_print_footer_scripts' ); ?>
			</body>
			</html>
			<?php
		}

		public function save() {
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['_wpnonce'] ), 'wc-gzd-setup' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				wp_die();
			} elseif ( ! current_user_can( 'manage_options' ) ) {
				wp_die();
			}

			$current_step = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : $this->step;

			if ( ! $step = $this->get_step( $current_step ) ) {
				wp_die();
			}

			call_user_func( $step['handler'] );
		}

		public function wc_gzd_setup_shiptastic_save() {
			$current_url = $this->get_step_url( $this->step );

			if ( ! \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_active() && current_user_can( 'install_plugins' ) ) {
				$result = \Vendidero\Germanized\PluginsHelper::install_or_activate_shiptastic();

				if ( ! \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_active() ) {
					wp_safe_redirect( esc_url_raw( add_query_arg( array( 'error' => 'shiptastic_install' ), $current_url ) ) );
					exit();
				} else {
					update_option( '_wc_gzd_setup_installed_shiptastic', 'yes', false );
				}
			}

			$this->initialize();

			if ( $this->get_step( 'shipping_provider' ) ) {
				$redirect = $this->get_step_url( 'shipping_provider' );
			} else {
				$redirect = $this->get_step_url( 'first_steps' );
			}

			wp_safe_redirect( esc_url_raw( $redirect ) );
			exit();
		}

		public function get_available_shipping_provider_integrations() {
			$integrations = array();

			if ( \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_loaded() ) {
				$helper       = \Vendidero\Shiptastic\ShippingProvider\Helper::instance();
				$integrations = $helper->get_available_shipping_provider_integrations();
			}

			foreach ( $integrations as $name => $provider ) {
				$is_installed = is_callable( array( $provider, 'is_installed' ) ) ? $provider->is_installed() : false;

				if ( ! $is_installed && ! current_user_can( 'install_plugins' ) ) {
					unset( $integrations[ $name ] );
				}
			}

			return $integrations;
		}

		public function wc_gzd_setup_provider_save() {
			$redirect    = $this->get_step_url( $this->get_next_step() );
			$current_url = $this->get_step_url( $this->step );
			$providers   = self::get_available_shipping_provider_integrations();

			foreach ( $providers as $provider ) {
				if ( isset( $_POST[ "woocommerce_gzd_{$provider->get_name()}_activate" ] ) && 'yes' === wc_bool_to_string( wc_clean( wp_unslash( $_POST[ "woocommerce_gzd_{$provider->get_name()}_activate" ] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					if ( ! $provider->is_installed() && current_user_can( 'install_plugins' ) ) {
						if ( $provider->get_extension_name() && \Vendidero\Shiptastic\Extensions::is_plugin_whitelisted( $provider->get_extension_name() ) ) {
							$result = \Vendidero\Shiptastic\Extensions::install_or_activate_extension( $provider->get_extension_name() );

							\Vendidero\Shiptastic\ShippingProvider\Helper::instance()->load_shipping_providers();
						}
					}

					if ( $provider = wc_stc_get_shipping_provider( $provider->get_original_name() ) ) {
						$provider->activate();
					}

					update_option( '_wc_gzd_setup_shipping_provider_activated', 'yes', false );
				} elseif ( $provider->is_installed() ) {
					$provider->deactivate();
				}
			}

			wp_safe_redirect( esc_url_raw( $redirect ) );
			exit();
		}

		public function wc_gzd_setup_encrypt_save() {
			$redirect    = $this->get_step_url( $this->get_next_step() );
			$current_url = $this->get_step_url( $this->step );

			if ( WC_GZD_Secret_Box_Helper::supports_auto_insert() && ! WC_GZD_Secret_Box_Helper::has_valid_encryption_key() ) {
				$result   = WC_GZD_Secret_Box_Helper::maybe_insert_missing_key();
				$redirect = add_query_arg( array( 'encrypt-success' => wc_bool_to_string( $result ) ), $redirect );
			}

			wp_safe_redirect( esc_url_raw( $redirect ) );
			exit();
		}

		public function wc_gzd_setup_germanize_save() {
			$redirect    = $this->get_step_url( $this->get_next_step() );
			$current_url = $this->get_step_url( $this->step );

			$enable_oss          = isset( $_POST['oss_use_oss_procedure'] ) && ! empty( $_POST['oss_use_oss_procedure'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$enable_oss_observer = isset( $_POST['oss_enable_auto_observation'] ) && ! empty( $_POST['oss_enable_auto_observation'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

			if ( ! \Vendidero\Germanized\PluginsHelper::is_oss_plugin_active() && current_user_can( 'install_plugins' ) ) {
				if ( $enable_oss || $enable_oss_observer ) {
					$result = \Vendidero\Germanized\PluginsHelper::install_or_activate_oss();

					if ( ! \Vendidero\Germanized\PluginsHelper::is_oss_plugin_active() ) {
						wp_safe_redirect( esc_url_raw( add_query_arg( array( 'error' => 'oss_install' ), $current_url ) ) );
						exit();
					}
				}
			}

			if ( $enable_oss ) {
				update_option( 'oss_use_oss_procedure', 'yes' );
			}

			if ( $enable_oss_observer ) {
				update_option( 'oss_enable_auto_observation', 'yes' );
			}

			if ( isset( $_POST['woocommerce_gzd_germanize_settings'] ) && ! empty( $_POST['woocommerce_gzd_germanize_settings'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				WC_GZD_Install::set_default_settings();
			}

			if ( isset( $_POST['woocommerce_gzd_create_legal_pages'] ) && ! empty( $_POST['woocommerce_gzd_create_legal_pages'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				WC_GZD_Install::create_pages();
			}

			if ( isset( $_POST['woocommerce_gzd_vat_rates'] ) && ! empty( $_POST['woocommerce_gzd_vat_rates'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				WC_GZD_Install::create_tax_rates();
			}

			wp_safe_redirect( esc_url_raw( $redirect ) );
			exit();
		}

		public function wc_gzd_setup_settings_save() {
			$redirect    = $this->get_step_url( $this->get_next_step() );
			$current_url = $this->get_step_url( $this->step );
			$settings    = $this->get_settings( $this->step );

			if ( ! empty( $settings ) ) {
				WC_Admin_Settings::save_fields( $settings );
			}

			if ( isset( $_POST['woocommerce_gzd_small_enterprise'] ) && ! empty( $_POST['woocommerce_gzd_small_enterprise'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				WC_GZD_Admin::instance()->enable_small_business_options();
			} elseif ( wc_gzd_is_small_business() ) {
				WC_GZD_Admin::instance()->disable_small_business_options();
			}

			if ( isset( $_POST['woocommerce_gzd_b2b_exclusively'] ) && ! empty( $_POST['woocommerce_gzd_b2b_exclusively'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_option( 'eu_owb_woocommerce_enable_embed', 'no' );
				update_option( 'woocommerce_gzd_legal_guarantee_enabled', 'no' );
				update_option( 'woocommerce_gzd_garan_label_enabled', 'no' );
			}

			if ( isset( $_POST['woocommerce_gzd_virtual_only'] ) && ! empty( $_POST['woocommerce_gzd_virtual_only'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_option( 'woocommerce_gzd_legal_guarantee_enabled', 'no' );
				update_option( 'woocommerce_gzd_garan_label_enabled', 'no' );
			}

			wp_safe_redirect( esc_url_raw( $redirect ) );
			exit();
		}
	}

endif;

return new WC_GZD_Admin_Setup_Wizard();
