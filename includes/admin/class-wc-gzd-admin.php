<?php

use Vendidero\Shiptastic\DHL\Admin\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

class WC_GZD_Admin {

	/**
	 * Single instance of WooCommerce Germanized Main Class
	 *
	 * @var object
	 */
	protected static $_instance = null;

	protected $wizard = null;

	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 1.0
	 */
	public function __clone() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheating huh?', 'woocommerce-germanized' ), '1.0' );
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 1.0
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheating huh?', 'woocommerce-germanized' ), '1.0' );
	}

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_legal_page_metabox' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'register_product_meta_boxes' ), 10, 2 );

		add_action( 'admin_enqueue_scripts', array( $this, 'add_scripts' ) );
		add_action( 'save_post', array( $this, 'save_legal_page_content' ), 10, 3 );

		add_filter( 'woocommerce_admin_status_tabs', array( $this, 'set_gzd_status_tab' ) );
		add_action( 'woocommerce_admin_status_content_germanized', array( $this, 'status_tab' ) );

		add_action( 'admin_init', array( $this, 'tool_actions' ) );
		add_action( 'admin_init', array( $this, 'check_resend_activation_email' ) );

		add_filter( 'woocommerce_order_actions', array( $this, 'order_actions' ), 10, 1 );
		add_action( 'woocommerce_order_action_order_confirmation', array( $this, 'resend_order_confirmation' ), 10, 1 );
		add_action(
			'woocommerce_order_action_paid_for_order_notification',
			array(
				$this,
				'send_paid_for_order_notification',
			),
			10,
			1
		);

		add_filter(
			'pre_update_option_wp_page_for_privacy_policy',
			array(
				$this,
				'pre_update_wp_privacy_option_page',
			),
			10,
			2
		);
		add_filter(
			'pre_update_option_woocommerce_data_security_page_id',
			array(
				$this,
				'pre_update_gzd_privacy_option_page',
			),
			10,
			2
		);

		add_action( 'woocommerce_admin_field_gzd_toggle', array( $this, 'toggle_input_field' ), 5 );
		add_action( 'woocommerce_admin_field_gzd_select_term', array( $this, 'term_field' ), 5 );
		add_action( 'woocommerce_admin_field_image', array( $this, 'image_field' ), 10, 1 );
		add_action( 'woocommerce_admin_field_gzd_pro_preview', array( $this, 'pro_preview_field' ), 10, 1 );
		add_action( 'woocommerce_admin_field_html', array( $this, 'html_field' ), 10, 1 );
		add_action( 'woocommerce_admin_field_hidden', array( $this, 'hidden_field' ), 10, 1 );
		add_filter( 'woocommerce_admin_settings_sanitize_option', array( $this, 'save_fields' ), 0, 3 );

		add_action( 'woocommerce_oss_enabled_oss_procedure', array( $this, 'oss_enable_hide_tax_percentage' ), 10 );

		$this->wizard = require 'class-wc-gzd-admin-setup-wizard.php';
	}

	public function tool_actions() {
		$actions = array(
			'language_install',
			'text_options_deletion',
			'complaints_shortcode_append',
			'insert_vat_rates',
			'disable_notices',
			'encryption_key_insert',
			'enable_debug_mode',
			'disable_food_options',
			'install_oss',
			'install_ts',
			'install_shiptastic',
			'update_database',
			'migrate_to_shiptastic',
			'remove_shiptastic_migration_notices',
		);

		if ( current_user_can( 'manage_woocommerce' ) ) {
			foreach ( $actions as $action ) {
				$nonce_action = "wc-gzd-check-{$action}";

				/**
				 * Legacy notice support
				 */
				if ( 'encryption_key_insert' === $action && isset( $_GET['insert-encryption-key'] ) ) {
					$nonce_action                     = 'wc-gzd-insert-encryption-key';
					$_GET[ "wc-gzd-check-{$action}" ] = true;
				}

				if ( isset( $_GET[ "wc-gzd-check-{$action}" ] ) && isset( $_GET['_wpnonce'] ) && check_admin_referer( $nonce_action ) ) {
					$method = "check_{$action}";

					if ( is_callable( array( $this, $method ) ) ) {
						$this->$method();

						wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-status&tab=germanized' ) ) );
						exit();
					}
				}
			}
		}
	}

	protected function check_remove_shiptastic_migration_notices() {
		if ( current_user_can( 'manage_options' ) ) {
			delete_option( 'woocommerce_gzd_shiptastic_migration_has_errors' );
			delete_option( 'woocommerce_gzd_shiptastic_migration_errors' );

			update_option( 'woocommerce_gzd_shiptastic_ignore_migration_errors', 'yes', false );
		}
	}

	protected function check_migrate_to_shiptastic() {
		if ( current_user_can( 'manage_options' ) ) {
			$force = false;

			if ( isset( $_GET['force'] ) && 'yes' === wc_clean( wp_unslash( $_GET['force'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$force = true;
			}

			WC_GZD_Install::migrate_shipments_to_shiptastic( $force );
		}
	}

	protected function check_install_oss() {
		if ( current_user_can( 'install_plugins' ) ) {
			\Vendidero\Germanized\PluginsHelper::install_or_activate_oss();

			if ( \Vendidero\Germanized\PluginsHelper::is_oss_plugin_active() ) {
				wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=germanized-oss' ) ) );
				exit();
			}
		}

		wp_safe_redirect( esc_url_raw( admin_url( 'plugin-install.php?s=one+stop+shop+woocommerce&tab=search&type=term' ) ) );
		exit();
	}

	protected function check_install_shiptastic() {
		if ( current_user_can( 'install_plugins' ) ) {
			if ( $note = WC_GZD_Admin_Notices::instance()->get_note( 'shiptastic_install' ) ) {
				$note->dismiss();
			}

			\Vendidero\Germanized\PluginsHelper::install_or_activate_shiptastic();

			if ( 'yes' === get_option( 'woocommerce_gzd_is_shiptastic_dhl_standalone_update' ) || isset( $_GET['install-dhl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['install-dhl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					/**
					 * Make sure that the shiptastic country reflects the current WC country to actually load DHL.
					 */
					$current_wc_country = WC()->countries->get_base_country();

					if ( 'DE' === $current_wc_country ) {
						update_option( 'woocommerce_shiptastic_shipper_address_country', get_option( 'woocommerce_default_country', 'DE:BE' ) );
					}
				}

				\Vendidero\Germanized\PluginsHelper::install_or_activate_shiptastic_dhl();
			}

			if ( \Vendidero\Germanized\PluginsHelper::is_shiptastic_plugin_active() ) {
				wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=shiptastic' ) ) );
				exit();
			}
		}

		wp_safe_redirect( esc_url_raw( admin_url( 'plugin-install.php?s=shiptastic+for+woocommerce&tab=search&type=term' ) ) );
		exit();
	}

	protected function check_install_ts() {
		if ( current_user_can( 'install_plugins' ) ) {
			\Vendidero\Germanized\PluginsHelper::install_or_activate_trusted_shops();

			if ( \Vendidero\Germanized\PluginsHelper::is_trusted_shops_plugin_active() ) {
				wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=germanized-trusted_shops_easy_integration' ) ) );
				exit();
			}
		}

		wp_safe_redirect( esc_url_raw( admin_url( 'plugin-install.php?s=trusted+shops+easy+integration+for+woocommerce&tab=search&type=term' ) ) );
		exit();
	}

	protected function check_enable_debug_mode() {
		if ( 'yes' === get_option( 'woocommerce_gzd_extended_debug_mode' ) ) {
			update_option( 'woocommerce_gzd_extended_debug_mode', 'no' );
		} else {
			update_option( 'woocommerce_gzd_extended_debug_mode', 'yes' );
		}
	}

	protected function check_disable_food_options() {
		if ( ! WC_GZD_Food_Helper::enable_food_options() ) {
			update_option( 'woocommerce_gzd_disable_food_options', 'no' );
		} else {
			update_option( 'woocommerce_gzd_disable_food_options', 'yes' );
		}
	}

	public function oss_enable_hide_tax_percentage() {
		update_option( 'woocommerce_gzd_hide_tax_rate_shop', 'yes' );
	}

	public function save_fields( $value, $option, $raw_value ) {
		$option = wp_parse_args(
			$option,
			array(
				'type' => '',
			)
		);

		if ( 'gzd_toggle' === $option['type'] ) {
			$value = '1' === $raw_value || 'yes' === $raw_value ? 'yes' : 'no';
		} elseif ( 'gzd_select_term' === $option['type'] ) {
			$option = wp_parse_args(
				$option,
				array(
					'multiple' => false,
				)
			);

			if ( $option['multiple'] ) {
				$value = is_array( $value ) ? $value : array( $value );
				$value = array_map( 'absint', $value );
				$value = array_filter( $value );
			} else {
				if ( is_array( $value ) ) {
					$value = $value[0];
				}

				$value = absint( $value );
			}
		} elseif ( isset( $option['class'] ) && strstr( $option['class'], 'wc_input_decimal' ) ) {
			/**
			 * Woo does not support a decimal field in admin settings by default. In case we do find wc_input_decimal
			 * as a input class, make sure to format the decimal accordingly while saving.
			 */
			$value = ( '' === $raw_value ) ? '' : wc_format_decimal( trim( stripslashes( $raw_value ) ) );
		}

		return $value;
	}

	public function save_decimal_field( $value, $option, $raw_value ) {
		if ( isset( $option['class'] ) && strstr( $option['class'], 'wc_input_decimal' ) ) {
			$value = ( '' === $raw_value ) ? '' : wc_format_decimal( trim( stripslashes( $raw_value ) ) );
		}

		return $value;
	}

	public function save_toggle_input_field( $value, $option, $raw_value ) {
		if ( 'gzd_toggle' === $option['type'] ) {
			$value = '1' === $raw_value || 'yes' === $raw_value ? 'yes' : 'no';
		}

		return $value;
	}

	public function image_field( $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc titledesc-image" colspan="2" id="<?php echo esc_attr( $value['id'] ); ?>">
				<a href="<?php echo esc_url( $value['href'] ); ?>" target="_blank"><img src="<?php echo esc_url( $value['img'] ); ?>"/></a>
			</th>
		</tr>
		<?php
	}

	/**
	 * Renders a pro feature preview: A blurred, non-interactive placeholder settings table
	 * with an upgrade card (title, description and main features) placed on top.
	 *
	 * @param array $value The field args.
	 */
	public function pro_preview_field( $value ) {
		$value = wp_parse_args(
			$value,
			array(
				'id'           => '',
				'title'        => __( 'Get Germanized Pro to unlock', 'woocommerce-germanized' ),
				'desc'         => '',
				'features'     => array(),
				'href'         => '',
				'upgrade_href' => 'https://vendidero.de/woocommerce-germanized',
				'placeholders' => array(),
			)
		);
		?>
		<tr valign="top" class="wc-gzd-pro-preview-row">
			<td colspan="2" class="wc-gzd-pro-preview-cell" id="<?php echo esc_attr( $value['id'] ); ?>">
				<div class="wc-gzd-pro-preview">
					<div class="wc-gzd-pro-preview-placeholder" aria-hidden="true" inert>
						<table class="form-table">
							<colgroup><col class="wc-gzd-pro-preview-col-label" /><col /></colgroup>
							<?php
							foreach ( $value['placeholders'] as $placeholder ) {
								$this->render_pro_preview_placeholder( $placeholder );
							}
							?>
						</table>
					</div>
					<?php self::render_pro_preview_card( $value ); ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders the pro upgrade card (title, description, feature list and actions).
	 * Used by the blurred settings previews and the pro product data tabs.
	 *
	 * @param array $args
	 */
	public static function render_pro_preview_card( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'title'        => __( 'Get Germanized Pro to unlock', 'woocommerce-germanized' ),
				'desc'         => '',
				'features'     => array(),
				'href'         => '',
				'upgrade_href' => 'https://vendidero.de/woocommerce-germanized',
			)
		);
		?>
		<div class="wc-gzd-pro-preview-card">
			<h3><?php echo esc_html( $args['title'] ); ?> <span class="wc-gzd-pro">pro</span></h3>
			<?php if ( ! empty( $args['desc'] ) ) : ?>
				<p class="wc-gzd-pro-preview-desc"><?php echo wp_kses_post( $args['desc'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $args['features'] ) ) : ?>
				<ul class="wc-gzd-pro-preview-features">
					<?php foreach ( $args['features'] as $feature ) : ?>
						<li><span class="dashicons dashicons-yes"></span><?php echo wp_kses_post( $feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="wc-gzd-pro-preview-actions">
				<a class="button button-primary wc-gzd-button" href="<?php echo esc_url( $args['upgrade_href'] ); ?>" target="_blank"><?php esc_html_e( 'Upgrade now', 'woocommerce-germanized' ); ?></a>
				<?php if ( ! empty( $args['href'] ) ) : ?>
					<a class="button button-secondary" href="<?php echo esc_url( $args['href'] ); ?>" target="_blank"><?php esc_html_e( 'Learn more', 'woocommerce-germanized' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders a single, purely decorative placeholder setting row. Fields have no name
	 * attribute and are disabled to make sure they are never submitted.
	 *
	 * @param array $placeholder
	 */
	protected function render_pro_preview_placeholder( $placeholder ) {
		$placeholder = wp_parse_args(
			$placeholder,
			array(
				'title' => '',
				'type'  => 'text',
				'value' => '',
				'desc'  => '',
			)
		);

		if ( 'title' === $placeholder['type'] ) {
			?>
			<tr class="wc-gzd-pro-preview-placeholder-title">
				<th colspan="2"><h2><?php echo esc_html( $placeholder['title'] ); ?></h2></th>
			</tr>
			<?php
			return;
		}
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><span class="wc-gzd-label-wrap"><?php echo esc_html( $placeholder['title'] ); ?></span></th>
			<td class="forminp forminp-<?php echo esc_attr( $placeholder['type'] ); ?>">
				<?php if ( 'toggle' === $placeholder['type'] ) : ?>
					<span class="woocommerce-input-toggle woocommerce-input-toggle--<?php echo esc_attr( wc_string_to_bool( $placeholder['value'] ) ? 'enabled' : 'disabled' ); ?>"></span>
				<?php elseif ( 'select' === $placeholder['type'] ) : ?>
					<select disabled tabindex="-1"><option><?php echo esc_html( $placeholder['value'] ); ?></option></select>
				<?php elseif ( 'textarea' === $placeholder['type'] ) : ?>
					<textarea disabled tabindex="-1" rows="3"><?php echo esc_textarea( $placeholder['value'] ); ?></textarea>
				<?php elseif ( 'checkbox' === $placeholder['type'] ) : ?>
					<label><input type="checkbox" disabled tabindex="-1" <?php checked( true ); ?> /> <?php echo esc_html( $placeholder['value'] ); ?></label>
				<?php else : ?>
					<input type="text" disabled tabindex="-1" value="<?php echo esc_attr( $placeholder['value'] ); ?>" />
				<?php endif; ?>
				<?php if ( ! empty( $placeholder['desc'] ) ) : ?>
					<p class="description"><?php echo esc_html( $placeholder['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public function html_field( $value ) {
		$value = wp_parse_args(
			$value,
			array(
				'id'                => '',
				'custom_attributes' => array(),
			)
		);

		?>
		<tr valign="top">
			<th scope="row" class="titledesc titledesc-html" id="<?php echo esc_attr( $value['id'] ); ?>">
				<label><?php echo esc_attr( $value['title'] ); ?><?php echo( isset( $value['desc_tip'] ) && ! empty( $value['desc_tip'] ) ? wc_help_tip( $value['desc_tip'] ) : '' ); ?></label>
			</th>
			<td class="forminp forminp-html">
				<?php echo wp_kses_post( $value['html'] ); ?>
				<input
					type="hidden"
					name="<?php echo esc_attr( $value['id'] ); ?>"
					id="<?php echo esc_attr( $value['id'] ); ?>"
					<?php
					if ( ! empty( $value['custom_attributes'] ) && is_array( $value['custom_attributes'] ) ) {
						foreach ( $value['custom_attributes'] as $attribute => $attribute_value ) {
							echo esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '" ';
						}
					}
					?>
				/>
			</td>
		</tr>
		<?php
	}

	public function hidden_field( $value ) {
		$option_value = WC_Admin_Settings::get_option( $value['id'], $value['default'] );
		?>
		<tr valign="top" style="display: none" aria-hidden="true">
			<th scope="row" class="titledesc titledesc-hidden">
				<input type="hidden" id="<?php echo esc_attr( $value['id'] ); ?>" value="<?php echo esc_attr( $option_value ); ?>" name="<?php echo esc_attr( $value['id'] ); ?>"/>
			</th>
		</tr>
		<?php
	}

	/**
	 * Show a notice highlighting bad template files.
	 */
	public function get_template_version_check_result() {
		/**
		 * Filter to include certain packages or plugins while checking for outdated templates.
		 *
		 * @param array $template_data Template data in key => value pairs.
		 *
		 * @since 3.0.0
		 */
		$template_data = array(
			'germanized' => array(
				'title'             => __( 'Germanized for WooCommerce', 'woocommerce-germanized' ),
				'path'              => array( WC_germanized()->plugin_path() . '/templates' ),
				'template_path'     => WC_germanized()->template_path(),
				'outdated_help_url' => 'https://vendidero.de/doc/woocommerce-germanized/veraltete-germanized-templates-aktualisieren',
				'files'             => array(),
				'has_outdated'      => false,
			),
		);

		if ( class_exists( '\Vendidero\OrderWithdrawalButton\Package' ) ) {
			$template_data['order_withdrawal_button'] = array(
				'title'             => __( 'EU Order Withdrawal Button for WooCommerce', 'woocommerce-germanized' ),
				'path'              => array( \Vendidero\OrderWithdrawalButton\Package::get_path( 'templates' ) ),
				'template_path'     => \Vendidero\OrderWithdrawalButton\Package::get_template_path(),
				'outdated_help_url' => 'https://vendidero.de/doc/woocommerce-germanized/veraltete-germanized-templates-aktualisieren',
				'files'             => array(),
				'has_outdated'      => false,
			);
		}

		$template_data = apply_filters( 'woocommerce_gzd_template_check', $template_data );

		foreach ( $template_data as $plugin => $path_data ) {
			$path_data = wp_parse_args(
				$path_data,
				array(
					'title'             => '',
					'path'              => '',
					'template_path'     => '',
					'outdated_help_url' => 'https://vendidero.de/doc/woocommerce-germanized/veraltete-germanized-templates-aktualisieren',
					'files'             => array(),
					'has_outdated'      => false,
				)
			);

			if ( ! is_array( $path_data['path'] ) ) {
				$path_data['path'] = array( $path_data['path'] );
			}

			$template_data[ $plugin ] = $path_data;
			$core_templates           = array();

			foreach ( $path_data['path'] as $path ) {
				$core_templates[ $path ] = WC_Admin_Status::scan_template_files( $path );
			}

			$template_path = $path_data['template_path'];

			foreach ( $core_templates as $core_path => $files ) {
				foreach ( $files as $file ) {
					if ( '.DS_Store' === $file ) {
						continue;
					}

					$theme_file = false;

					if ( file_exists( get_stylesheet_directory() . '/' . $file ) ) {
						$theme_file = get_stylesheet_directory() . '/' . $file;
					} elseif ( file_exists( get_stylesheet_directory() . '/' . $template_path . $file ) ) {
						$theme_file = get_stylesheet_directory() . '/' . $template_path . $file;
					} elseif ( file_exists( get_template_directory() . '/' . $file ) ) {
						$theme_file = get_template_directory() . '/' . $file;
					} elseif ( file_exists( get_template_directory() . '/' . $template_path . $file ) ) {
						$theme_file = get_template_directory() . '/' . $template_path . $file;
					}

					if ( false !== $theme_file ) {
						$core_version  = WC_Admin_Status::get_file_version( trailingslashit( $core_path ) . $file );
						$theme_version = WC_Admin_Status::get_file_version( $theme_file );

						if ( ! $theme_version ) {
							$theme_version = '1.0';
						}

						$file_data = array(
							'core_file'     => trailingslashit( $core_path ) . $file,
							'template'      => $file,
							'theme_file'    => $theme_file,
							'theme_version' => $theme_version,
							'core_version'  => $core_version,
							'outdated'      => false,
						);

						if ( $core_version && $theme_version && version_compare( $theme_version, $core_version, '<' ) ) {
							$file_data['outdated']                    = true;
							$template_data[ $plugin ]['has_outdated'] = true;
						}

						$template_data[ $plugin ]['files'][] = $file_data;
					}
				}
			}
		}

		return $template_data;
	}

	public function toggle_input_field( $value ) {
		// Description handling.
		$field_description_data = WC_Admin_Settings::get_field_description( $value );

		if ( ! isset( $value['value'] ) ) {
			$value['value'] = WC_Admin_Settings::get_option( $value['id'], $value['default'] );
		}

		$option_value = $value['value'];

		if ( ! isset( $value['checkboxgroup'] ) || 'start' === $value['checkboxgroup'] ) {
			?>
			<tr valign="top">
			<th scope="row" class="titledesc">
				<span class="wc-gzd-label-wrap"><?php echo esc_html( $value['title'] ); ?><?php echo wp_kses_post( $field_description_data['tooltip_html'] ); ?></span>
			</th>
			<td class="forminp forminp-<?php echo esc_attr( sanitize_title( $value['type'] ) ); ?>">
			<fieldset>
			<?php
		} else {
			?>
			<fieldset>
			<?php
		}
		?>
		<?php $this->render_toggle( $value ); ?>
		</fieldset>
		<?php
		if ( ! isset( $value['checkboxgroup'] ) || 'end' === $value['checkboxgroup'] ) {
			?>
			</td>
			</tr>
			<?php
		}
	}

	public function render_toggle( $args ) {
		$args          = wp_parse_args(
			$args,
			array(
				'id'                => '',
				'css'               => '',
				'value'             => '',
				'class'             => '',
				'name'              => '',
				'suffix'            => '',
				'desc_tip'          => false,
				'desc'              => '',
				'custom_attributes' => array(),
			)
		);
		$args['value'] = wc_bool_to_string( $args['value'] );
		$args['name']  = empty( $args['name'] ) ? $args['id'] : $args['name'];
		// Description handling.
		$field_description_data = WC_Admin_Settings::get_field_description( $args );
		?>
		<a href="#" class="woocommerce-gzd-input-toggle-trigger">
			<span id="<?php echo esc_attr( $args['id'] ); ?>-toggle" class="woocommerce-gzd-input-toggle woocommerce-input-toggle woocommerce-input-toggle--<?php echo esc_attr( 'yes' === $args['value'] ? 'enabled' : 'disabled' ); ?>"><?php echo ( ( 'yes' === $args['value'] ) ? esc_html__( 'Yes', 'woocommerce-germanized' ) : esc_html__( 'No', 'woocommerce-germanized' ) ); ?></span>
		</a>
		<input
		name="<?php echo esc_attr( $args['name'] ); ?>"
		id="<?php echo esc_attr( $args['id'] ); ?>"
		type="checkbox"
		style="display: none; <?php echo esc_attr( $args['css'] ); ?>"
		value="1"
		class="<?php echo esc_attr( $args['class'] ); ?>"
		<?php checked( $args['value'], 'yes' ); ?>
		<?php
		if ( ! empty( $args['custom_attributes'] ) && is_array( $args['custom_attributes'] ) ) {
			foreach ( $args['custom_attributes'] as $attribute => $attribute_value ) {
				echo esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '" ';
			}
		}
		?>
		/><?php echo esc_html( $args['suffix'] ); ?><?php echo wp_kses_post( $field_description_data['description'] ); ?>
		<?php
	}

	public function term_field( $value ) {
		$value = wp_parse_args(
			$value,
			array(
				'multiple' => false,
				'taxonomy' => 'product_category',
			)
		);

		// Description handling.
		$field_description_data = WC_Admin_Settings::get_field_description( $value );

		if ( ! isset( $value['value'] ) ) {
			$value['value'] = WC_Admin_Settings::get_option( $value['id'], $value['default'] );
		}

		$option_value = $value['value'];
		$placeholder  = __( 'Search for a term&hellip;', 'woocommerce-germanized' );

		if ( $taxonomy = get_taxonomy( $value['taxonomy'] ) ) {
			$labels      = get_taxonomy_labels( $taxonomy );
			$placeholder = isset( $labels->search_items ) ? $labels->search_items . '&hellip;' : $placeholder;
		}

		if ( ! is_array( $option_value ) ) {
			$option_value = array_filter( array( $option_value ) );
		}

		$options = array();

		foreach ( $option_value as $term_id ) {
			$term = get_term_by( 'id', $term_id, $value['taxonomy'] );

			if ( $term && ! is_wp_error( $term ) ) {
				$options[ $term_id ] = $term->name;
			}
		}
		?>
		<tr valign="top" class="gzd_<?php echo ( $value['multiple'] ? 'multi_' : 'single_' ); ?>select_term gzd_select_term">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?> <?php echo wp_kses_post( $field_description_data['tooltip_html'] ); ?></label>
			</th>
			<td class="forminp forminp-<?php echo esc_attr( sanitize_title( $value['type'] ) ); ?>">
				<select
						name="<?php echo esc_attr( $value['field_name'] ); ?><?php echo ( $value['multiple'] ? '[]' : '' ); ?>"
						<?php echo ( $value['multiple'] ? 'multiple="multiple"' : '' ); ?>
						id="<?php echo esc_attr( $value['id'] ); ?>"
						style="<?php echo esc_attr( $value['css'] ); ?>"
						class="gzd-<?php echo ( $value['multiple'] ? 'multi-' : 'single-' ); ?>select-term gzd-select-term <?php echo esc_attr( $value['class'] ); ?>"
						<?php
						if ( ! empty( $value['custom_attributes'] ) && is_array( $value['custom_attributes'] ) ) {
							foreach ( $value['custom_attributes'] as $attribute => $attribute_value ) {
								echo esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '" ';
							}
						}
						?>
						data-placeholder="<?php echo esc_attr( $placeholder ); ?>"
						data-allow_clear="true"
						data-taxonomy="<?php echo esc_attr( $value['taxonomy'] ); ?>"
				>
					<option value=""></option>
					<?php foreach ( $options as $term_id => $display_name ) : ?>
						<option value="<?php echo esc_attr( $term_id ); ?>" selected="selected">
							<?php echo wp_strip_all_tags( $display_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</option>
					<?php endforeach; ?>
				</select> <?php echo wp_kses_post( $field_description_data['description'] ); ?>
			</td>
		</tr>
		<?php
	}

	public function pre_update_gzd_privacy_option_page( $new_value, $old_value ) {
		/**
		 * Filter to disable syncing WP privacy page option with Germanized
		 * privacy page option.
		 *
		 * @param bool $enabled Set to false to disable syncing.
		 *
		 * @since 2.0.0
		 *
		 */
		if ( apply_filters( 'woocommerce_gzd_sync_wp_privacy_page', true ) ) {
			remove_filter(
				'pre_update_option_wp_page_for_privacy_policy',
				array(
					$this,
					'pre_update_wp_privacy_option_page',
				),
				10
			);
			update_option( 'wp_page_for_privacy_policy', $new_value );
		}

		return $new_value;
	}

	/**
	 * Updates Germanized privacy page option as soon as WP option changes to keep the pages in sync.
	 *
	 * @param $new_value
	 * @param $old_value
	 */
	public function pre_update_wp_privacy_option_page( $new_value, $old_value ) {

		/** This filter is documented in includes/admin/class-wc-gzd-admin.php */
		if ( apply_filters( 'woocommerce_gzd_sync_wp_privacy_page', true ) ) {
			remove_filter(
				'pre_update_option_woocommerce_data_security_page_id',
				array(
					$this,
					'pre_update_gzd_privacy_option_page',
				),
				10
			);
			update_option( 'woocommerce_data_security_page_id', $new_value );
		}

		return $new_value;
	}

	public function send_paid_for_order_notification( $order ) {
		do_action( 'woocommerce_before_resend_order_emails', $order, 'customer_paid_for_order' );

		$mail = WC_germanized()->emails->get_email_instance_by_id( 'customer_paid_for_order' );

		if ( $mail ) {
			$mail->trigger( $order );

			// Note the event.
			$order->add_order_note( __( 'Paid for order notification manually sent to customer.', 'woocommerce-germanized' ), false, true );
		}

		do_action( 'woocommerce_after_resend_order_email', $order, 'customer_paid_for_order' );
	}

	public function resend_order_confirmation( $order ) {
		do_action( 'woocommerce_before_resend_order_emails', $order, 'customer_processing_order' );

		// Send the customer invoice email.
		WC()->payment_gateways();
		WC()->shipping();

		$mail_id = 'customer_processing_order';
		$mail    = WC_germanized()->emails->get_email_instance_by_id( $mail_id );

		if ( $mail ) {
			$mail->trigger( $order );

			// Note the event.
			$order->add_order_note( __( 'Order confirmation manually sent to customer.', 'woocommerce-germanized' ), false, true );

			/**
			 * Admin manual resend order confirmation email.
			 *
			 * This hook fires after a manual resend of the order confirmation email has been triggered.
			 *
			 * @param WC_Order $order The order for which the confirmation email is sent.
			 * @param string $mail_id The email id (customer_processing_order).
			 *
			 * @since 1.0.0
			 *
			 */
			do_action( 'woocommerce_gzd_after_resend_order_confirmation_email', $order, $mail_id );
		}

		do_action( 'woocommerce_after_resend_order_email', $order, 'customer_processing_order' );
	}

	public function order_actions( $actions ) {
		$actions['order_confirmation']          = __( 'Resend order confirmation', 'woocommerce-germanized' );
		$actions['paid_for_order_notification'] = __( 'Send paid for order notification', 'woocommerce-germanized' );

		return $actions;
	}

	public function status_tab() {
		WC_GZD_Admin_Status::output();
	}

	public function set_gzd_status_tab( $tabs ) {
		$tabs['germanized'] = __( 'Germanized', 'woocommerce-germanized' );

		return $tabs;
	}

	public function status_page() {
		WC_GZD_Admin_Status::output();
	}

	public function add_scripts() {
		$screen = get_current_screen();
		$gzd    = WC_germanized();

		wp_register_style( 'woocommerce-gzd-admin', $gzd->get_assets_build_url( 'static/admin.css' ), false, WC_GERMANIZED_VERSION );
		wp_enqueue_style( 'woocommerce-gzd-admin' );

		wp_register_style(
			'woocommerce-gzd-admin-settings',
			$gzd->get_assets_build_url( 'static/admin-settings.css' ),
			array(
				'woocommerce_admin_styles',
				'woocommerce-gzd-admin',
			),
			WC_GERMANIZED_VERSION
		);

		wp_register_script( 'wc-gzd-admin', $gzd->get_assets_build_url( 'static/admin.js' ), array( 'jquery', 'woocommerce_admin' ), WC_GERMANIZED_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
		wp_register_script( 'wc-gzd-admin-product', $gzd->get_assets_build_url( 'static/admin-product.js' ), array( 'wc-admin-product-meta-boxes', 'media-models' ), WC_GERMANIZED_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
		wp_register_script( 'wc-gzd-admin-product-variations', $gzd->get_assets_build_url( 'static/admin-product-variations.js' ), array( 'wc-gzd-admin-product', 'wc-admin-variation-meta-boxes' ), WC_GERMANIZED_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
		wp_register_script( // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
			'wc-gzd-admin-legal-checkboxes',
			$gzd->get_assets_build_url( 'static/admin-legal-checkboxes.js' ),
			array(
				'jquery',
				'wp-util',
				'underscore',
				'backbone',
				'jquery-ui-sortable',
				'wc-enhanced-select',
			),
			WC_GERMANIZED_VERSION
		);
		wp_register_script( // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NotInFooter
			'wc-gzd-admin-settings',
			$gzd->get_assets_build_url( 'static/admin-settings.js' ),
			array( 'wc-gzd-admin' ),
			WC_GERMANIZED_VERSION
		);

		wp_localize_script(
			'wc-gzd-admin-product',
			'wc_gzd_admin_product_params',
			array(
				'i18n_remove_attachment' => __( 'Remove', 'woocommerce-germanized' ),
			)
		);

		wp_localize_script(
			'wc-gzd-admin-product-variations',
			'wc_gzd_admin_product_variations_params',
			array(
				'i18n_set_delivery_time' => __( 'Insert delivery time name, slug or id.', 'woocommerce-germanized' ),
				'i18n_set_product_unit'  => __( 'Insert product units amount.', 'woocommerce-germanized' ),
			)
		);

		wp_register_script( 'wc-gzd-admin-direct-debit', $gzd->get_assets_build_url( 'static/admin-direct-debit.js' ), array( 'jquery', 'jquery-blockui' ), WC_GERMANIZED_VERSION, true );

		wp_localize_script(
			'wc-gzd-admin-direct-debit',
			'wc_gzd_admin_direct_debit_params',
			array(
				'ajax_url'                  => admin_url( 'admin-ajax.php' ),
				'i18n_no_customer'          => __( 'Please choose a customer first.', 'woocommerce-germanized' ),
				'i18n_confirm_override'     => __( 'Override the current SEPA data with the data of the customer?', 'woocommerce-germanized' ),
				/* translators: %s: order id */
				'i18n_loaded_from_order'    => __( 'SEPA data loaded from #%s. Please make sure the mandate covers this order.', 'woocommerce-germanized' ),
				'i18n_loaded_from_customer' => __( 'Account data loaded from the customer. Please add the mandate details.', 'woocommerce-germanized' ),
				'i18n_error'                => __( 'The SEPA data could not be loaded.', 'woocommerce-germanized' ),
			)
		);

		wp_localize_script(
			'wc-gzd-admin',
			'wc_gzd_admin_params',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
			)
		);

		wp_localize_script(
			'wc-gzd-admin-settings',
			'wc_gzd_admin_settings_params',
			array(
				'tab_toggle_nonce'        => wp_create_nonce( 'wc_gzd_tab_toggle_nonce' ),
				'install_extension_nonce' => wp_create_nonce( 'wc_gzd_install_extension_nonce' ),
				'ajax_url'                => admin_url( 'admin-ajax.php' ),
				'search_term_nonce'       => wp_create_nonce( 'search-taxonomy-terms' ),
			)
		);

		if ( in_array( $screen->id, array( 'product', 'edit-product' ), true ) ) {
			wp_enqueue_script( 'wc-gzd-admin-product' );
			wp_enqueue_script( 'wc-gzd-admin-product-variations' );
		}

		/**
		 * Enqueue enhanced select within product brands screen
		 */
		if ( 'edit-product_brand' === $screen->id ) {
			wp_enqueue_script( 'woocommerce_admin' );
			wp_enqueue_script( 'wc-enhanced-select' );
		}

		if ( function_exists( 'wc_get_screen_ids' ) && in_array( $screen->id, wc_get_screen_ids(), true ) ) {
			wp_enqueue_script( 'wc-gzd-admin' );
		}

		$order_screen_ids = array( 'shop_order', 'shop_subscription' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$order_screen_ids[] = wc_get_page_screen_id( 'shop-order' );
			$order_screen_ids[] = wc_get_page_screen_id( 'shop_subscription' );
		}

		if ( in_array( $screen->id, $order_screen_ids, true ) ) {
			wp_enqueue_script( 'wc-gzd-admin-direct-debit' );
		}

		/**
		 * After admin assets.
		 *
		 * This hook fires after Germanized has loaded and enqueued it's admin assets.
		 *
		 * @param WC_GZD_Admin $this The admin class.
		 *
		 * @since 1.0.0
		 */
		do_action( 'woocommerce_gzd_admin_assets', $this );
	}

	/**
	 * @param string $post_type
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function add_legal_page_metabox( $post_type, $post ) {
		$legal_pages = array();

		if ( 'page' === $post_type ) {
			foreach ( array_keys( wc_gzd_get_legal_pages( true ) ) as $page ) {
				$legal_pages[] = wc_get_page_id( $page );
			}

			if ( $post && in_array( $post->ID, $legal_pages, true ) ) {
				add_meta_box( 'wc-gzd-legal-page-email-content', __( 'Optional Email Content', 'woocommerce-germanized' ), array( $this, 'init_legal_page_metabox' ), 'page' );
			}
		}
	}

	public function init_legal_page_metabox( $post ) {
		echo '<p class="small">' . esc_html__( 'Add content which will be replacing default page content within emails.', 'woocommerce-germanized' ) . '</p>';
		wp_editor(
			wc_gzd_prepare_html_for_editor( get_post_meta( $post->ID, '_legal_text', true ) ),
			'legal_page_email_content',
			array(
				'textarea_name' => '_legal_text',
				'textarea_rows' => 5,
			)
		);
	}

	/**
	 * @param string $post_type
	 * @param WP_Post $post
	 *
	 * @return void
	 */
	public function register_product_meta_boxes( $post_type, $post ) {
		if ( 'product' === $post_type && $post ) {
			$product = wc_get_product( $post );

			if ( $product ) {
				add_meta_box(
					'wc-gzd-product-mini-desc',
					__( 'Cart description', 'woocommerce-germanized' ),
					array(
						$this,
						'init_product_mini_desc',
					),
					'product',
					'advanced',
					'high'
				);

				if ( ! $product->is_type( 'variable' ) ) {
					add_meta_box(
						'wc-gzd-product-defect-description',
						__( 'Defect description', 'woocommerce-germanized' ),
						array(
							$this,
							'init_product_defect_description',
						),
						'product',
						'advanced',
						'high'
					);
				}
			}
		}
	}

	public function save_legal_page_content( $post_id, $post, $update ) {
		if ( 'page' !== $post->post_type ) {
			return;
		}

		if ( isset( $_POST['_legal_text'] ) && ! empty( $_POST['_legal_text'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// Addslashes before updating meta data as update_post_meta unslashes the data again
			update_post_meta( $post_id, '_legal_text', addslashes( wc_gzd_sanitize_html_text_field( wp_unslash( $_POST['_legal_text'] ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
		} else {
			delete_post_meta( $post_id, '_legal_text' );
		}
	}

	public function init_product_mini_desc( $post ) {
		echo '<p class="small">' . esc_html__( 'This content will be shown as short product description within checkout and emails.', 'woocommerce-germanized' ) . '</p>';

		wp_editor(
			wc_gzd_prepare_html_for_editor( get_post_meta( $post->ID, '_mini_desc', true ) ),
			'wc_gzd_product_mini_desc',
			array(
				'textarea_name' => '_mini_desc',
				'textarea_rows' => 5,
				'media_buttons' => false,
			)
		);
	}

	public function init_product_defect_description( $post ) {
		echo '<p class="small">' . esc_html__( 'Inform your customers about product defects. This description will be shown on top of your product description and during cart/checkout.', 'woocommerce-germanized' ) . '</p>';

		wp_editor(
			wc_gzd_prepare_html_for_editor( get_post_meta( $post->ID, '_defect_description', true ) ),
			'wc_gzd_product_defect_description',
			array(
				'textarea_name' => '_defect_description',
				'textarea_rows' => 5,
				'media_buttons' => false,
			)
		);
	}

	protected function check_language_install() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		$language = isset( $_GET['wc-gzd-check-language_install'] ) ? sanitize_text_field( wp_unslash( $_GET['wc-gzd-check-language_install'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( empty( $language ) ) {
			return false;
		}

		// Download language pack if possible
		if ( wp_can_install_language_pack() ) {
			$loaded_language = wp_download_language_pack( $language );

			if ( $loaded_language ) {
				update_option( 'WPLANG', $language );
				load_default_textdomain( $loaded_language );

				// Redirect to check for updates
				wp_safe_redirect( esc_url_raw( admin_url( 'update-core.php?force-check=1' ) ) );
				exit();
			}
		}

		return false;
	}

	protected function check_text_options_deletion() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name LIKE %s", 'woocommerce_gzd_%_text' ) );

		$manager = WC_GZD_Legal_Checkbox_Manager::instance();
		$manager->do_register_action();
		$options = $manager->get_options();

		$checkboxes   = $manager->get_checkboxes();
		$text_options = array(
			'label',
			'error_message',
			'confirmation',
			'admin_desc',
			'admin_name',
		);

		foreach ( $checkboxes as $checkbox ) {
			if ( ! $checkbox->is_core() ) {
				continue;
			}
			foreach ( $text_options as $text_option ) {
				if ( isset( $options[ $checkbox->get_id() ][ $text_option ] ) ) {
					unset( $options[ $checkbox->get_id() ][ $text_option ] );
				}
			}
		}

		/**
		 * Clear options cache before calling add_option again
		 */
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		$manager->update_options( $options );

		// Reinstall options
		WC_GZD_Install::create_options();

		/**
		 * After text options deletion.
		 *
		 * This hook fires after Germanized has deleted and re-installed it's text options.
		 *
		 * @since 1.6.0
		 */
		do_action( 'woocommerce_gzd_deleted_text_options' );

		// Redirect to check for updates
		wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=germanized' ) ) );
		exit();
	}

	public function get_complaints_shortcode_pages() {
		$pages = array(
			'imprint' => wc_get_page_id( 'imprint' ),
		);

		if ( wc_get_page_id( 'terms' ) && -1 !== wc_get_page_id( 'terms' ) ) {
			$pages['terms'] = wc_get_page_id( 'terms' );
		}

		return $pages;
	}

	public function check_resend_activation_email() {
		if ( current_user_can( 'manage_woocommerce' ) && isset( $_GET['user_id'] ) && isset( $_GET['gzd-resend-activation'] ) && 'yes' === $_GET['gzd-resend-activation'] && isset( $_GET['_wpnonce'] ) && check_admin_referer( 'resend-activation-link' ) ) {
			$user_id = absint( $_GET['user_id'] );

			if ( ! empty( $user_id ) && ! wc_gzd_is_customer_activated( $user_id ) ) {
				$helper              = WC_GZD_Customer_Helper::instance();
				$user_activation     = $helper->get_customer_activation_meta( $user_id, true );
				$user_activation_url = $helper->get_customer_activation_url( $user_activation );

				if ( $email = WC_germanized()->emails->get_email_instance_by_id( 'customer_new_account_activation' ) ) {
					$email->trigger( $user_id, $user_activation, $user_activation_url );
				}
			}

			// Redirect to check for updates
			wp_safe_redirect( esc_url_raw( admin_url( sprintf( 'user-edit.php?user_id=%d&gzd-sent=yes', $user_id ) ) ) );
		}
	}

	protected function check_complaints_shortcode_append() {
		$pages = $this->get_complaints_shortcode_pages();

		foreach ( $pages as $page_name => $page_id ) {
			if ( -1 !== $page_id ) {
				$this->insert_complaints_shortcode( $page_id );
			}
		}

		wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=germanized-general&section=disputes' ) ) );
		exit();
	}

	public function is_complaints_shortcode_inserted( $page_id ) {
		$post = get_post( $page_id );

		if ( $post ) {
			return wc_gzd_content_has_shortcode( $post->post_content, 'gzd_complaints' );
		}

		return false;
	}

	public function insert_complaints_shortcode( $page_id ) {
		if ( $this->is_complaints_shortcode_inserted( $page_id ) ) {
			return;
		}

		wc_gzd_update_page_content( $page_id, '[gzd_complaints]' );
	}

	protected function check_encryption_key_insert() {
		$result = false;

		if ( class_exists( 'WC_GZD_Secret_Box_Helper' ) ) {
			if ( ! WC_GZD_Secret_Box_Helper::has_valid_encryption_key() ) {
				$result = WC_GZD_Secret_Box_Helper::maybe_insert_missing_key();
			}
		}

		// Redirect to check for updates
		wp_safe_redirect( esc_url_raw( add_query_arg( array( 'added-encryption-key' => wc_bool_to_string( $result ) ), wp_get_referer() ) ) );
		exit();
	}

	protected function check_disable_notices() {
		if ( get_option( 'woocommerce_gzd_disable_notices' ) ) {
			delete_option( 'woocommerce_gzd_disable_notices' );
		} else {
			update_option( 'woocommerce_gzd_disable_notices', 'yes' );
		}
	}

	protected function check_update_database() {
		WC_GZD_Install::update();
	}

	public function disable_small_business_options() {
		// Update woocommerce options to show tax
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'yes' );
	}

	public function get_small_business_setting_desc() {
		$reference = wc_gzd_get_small_business_legal_reference();

		return sprintf( __( 'VAT based on %s', 'woocommerce-germanized' ), esc_html( $reference['title'] ) ) . '<div class="wc-gzd-additional-desc">' . sprintf( __( 'Enable this option in case you do not charge VAT as a small business according to <a href="%1$s" target="_blank">%2$s</a>.', 'woocommerce-germanized' ), esc_url( $reference['url'] ), esc_html( $reference['title'] ) ) . '</div>';
	}

	public function enable_small_business_options() {
		// Update woocommerce options to not show tax
		update_option( 'woocommerce_calc_taxes', 'no' );
		update_option( 'woocommerce_prices_include_tax', 'yes' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		update_option( 'woocommerce_tax_display_cart', 'incl' );
		update_option( 'woocommerce_price_display_suffix', '' );

		update_option( 'woocommerce_gzd_tax_mode_additional_costs', 'none' );
	}

	protected function check_insert_vat_rates() {
		WC_GZD_Install::create_tax_rates();

		// Redirect to check for updates
		wp_safe_redirect( esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=tax&section=standard' ) ) );
		exit();
	}

	public function get_shipping_method_instances() {

		// Make sure we are not firing before init because otherwise some Woo errors might occur
		if ( ! did_action( 'init' ) ) {
			return array();
		}

		// WC_Shipping_Zone will try to call WC()->countries. Make sure that the object already exists.
		if ( ! isset( WC()->countries ) || ! is_a( WC()->countries, 'WC_Countries' ) ) {
			return array();
		}

		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			$instances = WC()->shipping->get_shipping_methods();
		} else {
			$zones     = WC_Shipping_Zones::get_zones();
			$worldwide = new WC_Shipping_Zone( 0 );

			$instances = $worldwide->get_shipping_methods( true );

			foreach ( $zones as $id => $zone ) {
				$zone      = new WC_Shipping_Zone( $id );
				$instances = $instances + $zone->get_shipping_methods( true );
			}
		}

		return $instances;
	}

	public function get_shipping_method_instances_options() {
		$methods                  = $this->get_shipping_method_instances();
		$shipping_methods_options = array();

		foreach ( $methods as $key => $method ) {

			if ( method_exists( $method, 'get_rate_id' ) ) {
				$key = $method->get_rate_id();
			} else {
				$key = $method->id;
			}

			$title = $method->get_title();

			$shipping_methods_options[ $key ] = ( empty( $title ) ? $method->get_method_title() : $title );
		}

		return $shipping_methods_options;
	}

	public function get_payment_gateway_options() {
		$gateways = WC()->payment_gateways->payment_gateways();
		$options  = array();

		if ( ! empty( $gateways ) ) {
			foreach ( $gateways as $gateway ) {
				$options[ $gateway->id ] = is_callable( array( $gateway, 'get_title' ) ) ? $gateway->get_title() : $gateway->title;
			}
		}

		return $options;
	}

	private function get_setting_key_by_id( $settings, $id, $type = '' ) {
		if ( ! empty( $settings ) ) {
			foreach ( $settings as $key => $value ) {
				if ( isset( $value['id'] ) && $value['id'] === $id ) {
					if ( ! empty( $type ) && $type !== $value['type'] ) {
						continue;
					}

					return $key;
				}
			}
		}

		return false;
	}

	public function remove_setting( $settings, $id ) {

		foreach ( $settings as $key => $value ) {
			if ( isset( $value['id'] ) && $id === $value['id'] ) {
				unset( $settings[ $key ] );
			}
		}

		return array_filter( $settings );
	}

	public function insert_setting_after( $settings, $id, $insert = array(), $type = '' ) {
		$key = $this->get_setting_key_by_id( $settings, $id, $type );
		if ( is_numeric( $key ) ) {
			++$key;
			$settings = array_merge( array_merge( array_slice( $settings, 0, $key, true ), $insert ), array_slice( $settings, $key, count( $settings ) - 1, true ) );
		} else {
			$settings += $insert;
		}

		return $settings;
	}
}

WC_GZD_Admin::instance();
