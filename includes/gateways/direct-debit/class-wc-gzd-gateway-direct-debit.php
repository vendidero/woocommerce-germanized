<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Direct Debit Payment Gateway
 *
 * Provides a Direct Debit Payment Gateway.
 *
 * @class        WC_GZD_Gateway_Direct_Debit
 * @extends        WC_Payment_Gateway
 * @version        2.1.0
 * @author        Vendidero, holzhannes
 */
class WC_GZD_Gateway_Direct_Debit extends WC_Payment_Gateway {

	public static $has_loaded = false;

	protected $enable_pre_notification;

	protected $instructions;

	protected $debit_days;
	protected $order_status;

	protected $generate_mandate_id;

	protected $mandate_id_format;

	protected $company_info;

	protected $company_identification_number;

	protected $company_account_holder;

	protected $company_account_iban;

	protected $company_account_bic;

	protected $pain_format;

	protected $batch_booking;

	/**
	 * SEPA references (message id, payment information id, end-to-end id and amount) of the orders
	 * contained within the last SEPA XML generated, keyed by order id.
	 *
	 * @var array[]
	 */
	protected $sepa_references = array();

	protected $remember;

	protected $mask;

	protected $mandate_text;

	public $admin_fields = array();

	/**
	 * Constructor for the gateway.
	 */
	public function __construct() {
		$this->id = 'direct-debit';

		/**
		 * Filter to allow adding an icon to direct debit gateway.
		 *
		 * @param string $icon_url The icon URL.
		 *
		 * @since 1.8.5
		 *
		 */
		$this->icon               = apply_filters( 'woocommerce_gzd_direct_debit_icon', '' );
		$this->has_fields         = true;
		$this->method_title       = __( 'Direct Debit', 'woocommerce-germanized' );
		$this->method_description = sprintf( __( 'Allows you to offer direct debit as a payment method to your customers. Adds SEPA fields to checkout. %s', 'woocommerce-germanized' ), '<a class="button button-secondary" href="' . admin_url( 'export.php' ) . '">' . __( 'SEPA XML Bulk Export', 'woocommerce-germanized' ) . '</a>' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables
		$this->enabled                       = $this->get_option( 'enabled' );
		$this->title                         = $this->get_option( 'title' );
		$this->description                   = $this->get_option( 'description' );
		$this->instructions                  = $this->get_option( 'instructions', $this->description );
		$this->enable_pre_notification       = $this->get_option( 'enable_pre_notification', 'yes' );
		$this->debit_days                    = $this->get_option( 'debit_days', 5 );
		$this->order_status                  = $this->get_option( 'order_status', 'confirmed' );
		$this->generate_mandate_id           = $this->get_option( 'generate_mandate_id', 'yes' );
		$this->mandate_id_format             = $this->get_option( 'mandate_id_format', 'MANDAT{id}' );
		$this->company_info                  = $this->get_option( 'company_info' );
		$this->company_identification_number = $this->get_option( 'company_identification_number' );
		$this->company_account_holder        = $this->get_option( 'company_account_holder' );
		$this->company_account_iban          = $this->get_option( 'company_account_iban' );
		$this->company_account_bic           = $this->get_option( 'company_account_bic' );
		$this->pain_format                   = $this->get_option( 'pain_format', 'pain.008.003.02' );
		$this->batch_booking                 = $this->get_option( 'batch_booking', '' );
		$this->remember                      = $this->get_option( 'remember', 'no' );
		$this->mask                          = $this->get_option( 'mask', 'yes' );
		$this->mandate_text                  = $this->get_option(
			'mandate_text',
			__(
				'[company_info]
debtee identification number: [company_identification_number]
mandat reference number: [mandate_id].

<h3>SEPA Direct Debit Mandate</h3>

I hereby authorize the payee to [mandate_type_text] draft from my savings account listed below for the specified amount. I further authorize my bank to accept the direct debit from this account.

Notice: I may request a full refund within eight weeks starting with the initial debiting date. Responsibilities agreed with my credit institute apply for a refund.

<strong>Debtor:</strong>
Account holder: [account_holder]
Street: [street]
Postcode: [postcode]
City: [city]
Country: [country]
IBAN: [account_iban]
BIC: [account_swift]

[city], [date], [account_holder]

This letter is done automatically and is valid without signature.

<hr/>

Please notice: Period for pre-information of the SEPA direct debit is shortened to one day.',
				'woocommerce-germanized'
			)
		);

		/**
		 * Filter to adjust the features supported by the direct debit gateway,
		 * e.g. to add WooCommerce Subscriptions support.
		 *
		 * @param array $supports The supported features.
		 *
		 * @since 4.2.2
		 */
		$this->supports = apply_filters(
			'woocommerce_gzd_direct_debit_supports',
			array(
				'products',
			)
		);

		// Force disabling remember account data if encryption is not supported
		if ( ! $this->supports_encryption() ) {
			$this->remember = 'no';
		}

		if ( ! self::$has_loaded ) {
			$this->init();
		}

		$this->admin_fields = array(
			'direct_debit_holder'          => array(
				'label'   => __( 'Account Holder', 'woocommerce-germanized' ),
				'id'      => '_direct_debit_holder',
				'class'   => '',
				'type'    => 'text',
				'encrypt' => false,
			),
			'direct_debit_iban'            => array(
				'label'   => __( 'IBAN', 'woocommerce-germanized' ),
				'id'      => '_direct_debit_iban',
				'type'    => 'text',
				'encrypt' => true,
				'toupper' => true,
			),
			'direct_debit_bic'             => array(
				'label'   => __( 'BIC/SWIFT', 'woocommerce-germanized' ),
				'id'      => '_direct_debit_bic',
				'type'    => 'text',
				'encrypt' => true,
				'toupper' => true,
			),
			'direct_debit_mandate_id'      => array(
				'label'   => __( 'Mandate Reference ID', 'woocommerce-germanized' ),
				'id'      => '_direct_debit_mandate_id',
				'type'    => 'text',
				'encrypt' => false,
			),
			'direct_debit_mandate_type'    => array(
				'label'   => __( 'Mandate Type', 'woocommerce-germanized' ),
				'id'      => '_direct_debit_mandate_type',
				'type'    => 'select',
				'options' => $this->get_mandate_types(),
				'encrypt' => false,
			),
			'direct_debit_mandate_date'    => array(
				'label'       => __( 'Mandate Date', 'woocommerce-germanized' ),
				'id'          => '_direct_debit_mandate_date',
				'type'        => 'date',
				'placeholder' => 'YYYY-MM-DD',
				'encrypt'     => false,
			),
			'direct_debit_collection_date' => array(
				'label'       => __( 'Collection Date', 'woocommerce-germanized' ),
				'id'          => '_direct_debit_collection_date',
				'type'        => 'date',
				'placeholder' => 'YYYY-MM-DD',
				'description' => __( 'Optionally choose an individual collection date. By default, the order date plus the debit days configured within the gateway settings is used.', 'woocommerce-germanized' ),
				'desc_tip'    => true,
				'encrypt'     => false,
			),
		);

		self::$has_loaded = true;
	}

	public function init() {
		// Actions
		add_action(
			'woocommerce_update_options_payment_gateways_' . $this->id,
			array(
				$this,
				'process_admin_options',
			)
		);
		add_action( 'woocommerce_thankyou_direct-debit', array( $this, 'thankyou_page' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'payment_scripts' ) );

		add_action( 'woocommerce_gzd_legal_checkbox_checkout_sepa_validate', array( $this, 'validate_checkbox' ) );
		add_action(
			'woocommerce_gzd_legal_checkbox_pay_for_order_sepa_validate',
			array(
				$this,
				'validate_pay_order_checkbox',
			)
		);

		// Order Meta - use woocommerce_checkout_update_order_meta to make sure order id exists when updating mandate id
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'set_order_meta' ), 10, 1 );
		add_action( 'woocommerce_before_pay_action', array( $this, 'on_pay_for_order' ), 10, 1 );

		// Customer Emails
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
		add_action( 'woocommerce_germanized_order_confirmation_sent', array( $this, 'send_mail' ) );
		add_action( 'woocommerce_email_customer_details', array( $this, 'email_sepa' ), 15, 3 );

		// Order admin
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'print_debit_fields' ), 10, 1 );
		add_action( 'woocommerce_before_order_object_save', array( $this, 'save_debit_fields' ), 10, 1 );
		add_action( 'woocommerce_before_subscription_object_save', array( $this, 'save_debit_fields' ), 10, 1 );
		add_action( 'wp_ajax_woocommerce_gzd_direct_debit_load_customer_data', array( $this, 'ajax_load_customer_data' ) );

		add_action( 'wp_ajax_show_direct_debit', array( $this, 'generate_mandate' ) );
		add_action( 'wp_ajax_nopriv_show_direct_debit', array( $this, 'generate_mandate' ) );

		// Admin order table download actions
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'order_actions' ), 0, 2 );

		// Export filters
		add_action( 'export_filters', array( $this, 'export_view' ) );
		add_action( 'export_wp', array( $this, 'export' ), 0, 1 );
		add_filter( 'export_args', array( $this, 'export_args' ), 0, 1 );
	}

	public function validate_pay_order_checkbox() {
		return $this->validate_checkbox();
	}

	/**
	 * @param WC_Order $order
	 */
	public function print_debit_fields( $order ) {
		$download_url = add_query_arg(
			array(
				'download'      => 'true',
				'content'       => 'sepa',
				'sepa_order_id' => $order->get_id(),
			),
			admin_url( 'export.php' )
		);
		?>
		<div class="wc-gzd-direct-debit-admin-fields" style="<?php echo esc_attr( $order->get_payment_method() !== $this->id ? 'display: none;' : '' ); ?>">
		<h3 id="gzd-admin-sepa">
			<?php esc_html_e( 'SEPA', 'woocommerce-germanized' ); ?>

			<?php if ( ! wc_gzd_order_is_anonymized( $order ) && 'shop_order' === $order->get_type() && $order->get_payment_method() === $this->id ) : ?>
				<a href="<?php echo esc_url( $download_url ); ?>" target="_blank" class="download_sepa_xml"><?php esc_html_e( 'SEPA XML', 'woocommerce-germanized' ); ?></a>
			<?php endif; ?>

			<a href="#" class="wc-gzd-direct-debit-load-customer-data" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wc-gzd-direct-debit-load-customer-data' ) ); ?>"><?php esc_html_e( 'Load from customer', 'woocommerce-germanized' ); ?></a>
		</h3>

		<?php if ( $export_date = $this->get_export_date( $order ) ) : ?>
			<?php /* translators: %s: export date */ ?>
			<p class="wc-gzd-direct-debit-exported description"><?php printf( esc_html__( 'Exported on %s', 'woocommerce-germanized' ), esc_html( wc_format_datetime( $export_date ) ) ); ?></p>
		<?php endif; ?>

		<?php
		foreach ( $this->admin_fields as $key => $field ) :
			$field['value'] = $this->maybe_decrypt( $order->get_meta( $field['id'] ) );

			if ( 'direct_debit_mandate_type' === $key ) {
				$field['value'] = $this->get_mandate_type( $order );
			} elseif ( 'direct_debit_mandate_date' === $key ) {
				$sign_date      = $this->get_mandate_sign_datetime( $order );
				$field['value'] = $sign_date ? $sign_date->date( 'Y-m-d' ) : '';
			}

			switch ( $field['type'] ) {
				case 'select':
					woocommerce_wp_select( $field );
					break;
				case 'date':
					$field['type']              = 'text';
					$field['class']             = 'date-picker';
					$field['custom_attributes'] = array(
						'pattern'   => apply_filters( 'woocommerce_date_input_html_pattern', '[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])' ),
						'maxlength' => 10,
					);

					woocommerce_wp_text_input( $field );
					break;
				default:
					woocommerce_wp_text_input( $field );
					break;
			}
			?>
		<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Returns the SEPA data (account data and mandate) the customer has used most recently.
	 * Prefers the data stored within the customer's latest direct debit order (or subscription)
	 * and falls back to the account data stored for the customer (if remembering account data is enabled).
	 *
	 * @param int $customer_id
	 * @param int $exclude_order_id
	 *
	 * @return array|false
	 */
	public function get_customer_sepa_data( $customer_id, $exclude_order_id = 0 ) {
		$customer_id = absint( $customer_id );

		if ( empty( $customer_id ) ) {
			return false;
		}

		$order_types = array( 'shop_order' );

		if ( function_exists( 'wcs_is_subscription' ) ) {
			$order_types[] = 'shop_subscription';
		}

		$orders = wc_get_orders(
			array(
				'customer_id'    => $customer_id,
				'payment_method' => $this->id,
				'type'           => $order_types,
				'exclude'        => array_filter( array( absint( $exclude_order_id ) ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
				'limit'          => 10,
			)
		);

		foreach ( $orders as $order ) {
			$iban = $this->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) );

			if ( empty( $iban ) ) {
				continue;
			}

			$mandate_type = $this->get_mandate_type( $order );
			$mandate_date = $this->get_mandate_sign_datetime( $order );

			/**
			 * A first debit of a recurring mandate is followed by recurring debits.
			 */
			if ( Digitick\Sepa\PaymentInformation::S_FIRST === $mandate_type ) {
				$mandate_type = Digitick\Sepa\PaymentInformation::S_RECURRING;
			}

			return array(
				'holder'       => $order->get_meta( '_direct_debit_holder' ),
				'iban'         => $iban,
				'bic'          => $this->maybe_decrypt( $order->get_meta( '_direct_debit_bic' ) ),
				'mandate_id'   => $this->get_mandate_id( $order ),
				'mandate_type' => $mandate_type,
				'mandate_date' => $mandate_date ? $mandate_date->date( 'Y-m-d' ) : '',
				'source'       => $order->get_id(),
			);
		}

		$account_data = $this->get_user_account_data( $customer_id );

		if ( ! empty( $account_data['iban'] ) ) {
			return array_merge(
				$account_data,
				array(
					'mandate_id'   => '',
					'mandate_type' => '',
					'mandate_date' => '',
					'source'       => 0,
				)
			);
		}

		return false;
	}

	public function ajax_load_customer_data() {
		check_ajax_referer( 'wc-gzd-direct-debit-load-customer-data', 'security' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'woocommerce-germanized' ) ) );
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( wp_unslash( $_POST['customer_id'] ) ) : 0;
		$order_id    = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;

		if ( empty( $customer_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a customer first.', 'woocommerce-germanized' ) ) );
		}

		$data = $this->get_customer_sepa_data( $customer_id, $order_id );

		if ( ! $data ) {
			wp_send_json_error( array( 'message' => __( 'No SEPA data found for this customer.', 'woocommerce-germanized' ) ) );
		}

		wp_send_json_success( $data );
	}

	/**
	 * @param WC_Order $order
	 */
	public function save_debit_fields( $order ) {
		// Check the nonce
		if ( empty( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['woocommerce_meta_nonce'] ), 'woocommerce_save_data' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return;
		}

		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( $order->get_payment_method() !== $this->id ) {
			return;
		}

		foreach ( $this->admin_fields as $key => $field ) {
			if ( isset( $_POST[ $field['id'] ] ) ) {
				$data = wc_clean( wp_unslash( $_POST[ $field['id'] ] ) );

				if ( ! empty( $data ) && isset( $field['toupper'] ) && $field['toupper'] ) {
					$data = strtoupper( $data );
				}

				if ( 'direct_debit_iban' === $key ) {
					$data = $this->sanitize_iban( $data );
				} elseif ( 'direct_debit_bic' === $key ) {
					$data = $this->sanitize_bic( $data );
				} elseif ( 'direct_debit_mandate_type' === $key ) {
					if ( ! array_key_exists( $data, $this->get_mandate_types() ) ) {
						continue;
					}
				} elseif ( 'direct_debit_mandate_date' === $key ) {
					if ( empty( $data ) ) {
						$order->delete_meta_data( $field['id'] );
						continue;
					}

					if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data ) ) {
						continue;
					}

					$current = $this->get_mandate_sign_datetime( $order );

					// Do not store the date in case it is unchanged to prevent overriding the exact (checkout) time or the order date fallback.
					if ( $current && $current->date( 'Y-m-d' ) === $data ) {
						continue;
					}

					// Use midday (local time) to prevent the date from shifting while converting between timezones.
					$data = wc_string_to_datetime( $data . ' 12:00:00' )->getTimestamp();
				} elseif ( 'direct_debit_collection_date' === $key ) {
					if ( empty( $data ) ) {
						$order->delete_meta_data( $field['id'] );
						continue;
					}

					if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data ) || ! strtotime( $data ) ) {
						continue;
					}
				}

				if ( ! empty( $data ) && $field['encrypt'] ) {
					$data = $this->maybe_encrypt( $data );
				}

				$order->update_meta_data( $field['id'], $data );
			}
		}
	}

	/**
	 * @param $actions
	 * @param WC_Order $order
	 *
	 * @return mixed
	 */
	public function order_actions( $actions, $order ) {
		if ( ! wc_gzd_order_is_anonymized( $order ) && $order->get_payment_method() === $this->id ) {
			$actions['download-sepa'] = array(
				'url'    => esc_url_raw(
					add_query_arg(
						array(
							'download'      => 'true',
							'content'       => 'sepa',
							'sepa_order_id' => $order->get_id(),
						),
						admin_url( 'export.php' )
					)
				),
				'name'   => __( 'SEPA XML Export', 'woocommerce-germanized' ),
				'action' => 'xml',
			);
		}

		return $actions;
	}

	public function export_view() {
		include_once 'views/html-export.php';
	}

	public function unpaid_order_query( $query, $query_vars ) {
		if ( isset( $query_vars['unpaid_only'] ) && true === $query_vars['unpaid_only'] ) {
			$query['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_date_completed',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_date_completed',
					'compare' => '=',
					'value'   => '',
				),
			);
		}

		return $query;
	}

	/**
	 * HPOS: The completed date is stored within the operational data table (not as meta),
	 * that's why the meta query used for the CPT data store does not work here.
	 *
	 * @param string[] $clauses
	 * @param \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableQuery $query
	 * @param array $query_vars
	 *
	 * @return string[]
	 */
	public function unpaid_order_hpos_query( $clauses, $query, $query_vars ) {
		if ( isset( $query_vars['unpaid_only'] ) && true === $query_vars['unpaid_only'] ) {
			$orders_table      = $query->get_table_name( 'orders' );
			$operational_table = $query->get_table_name( 'operational_data' );

			$clauses['where'] = ( ! empty( $clauses['where'] ) ? '(' . $clauses['where'] . ') AND ' : '' ) . "NOT EXISTS ( SELECT 1 FROM `{$operational_table}` AS gzd_unpaid_op WHERE gzd_unpaid_op.order_id = `{$orders_table}`.id AND gzd_unpaid_op.date_completed_gmt IS NOT NULL )";
		}

		return $clauses;
	}

	public function export_args( $args = array() ) {
		if ( isset( $_GET['content'] ) && 'sepa' === wc_clean( wp_unslash( $_GET['content'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['content'] = 'sepa';

			if ( isset( $_GET['sepa_start_date'] ) || isset( $_GET['sepa_end_date'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args['start_date']        = ( isset( $_GET['sepa_start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['sepa_start_date'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args['end_date']          = ( isset( $_GET['sepa_end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['sepa_end_date'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args['unpaid_only']       = ( isset( $_GET['sepa_unpaid_only'] ) ? 1 : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args['not_exported_only'] = ( isset( $_GET['sepa_not_exported_only'] ) ? 1 : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( isset( $_GET['sepa_order_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$args['order_id'] = absint( $_GET['sepa_order_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}

		return $args;
	}

	protected function get_street_parts( $street ) {
		if ( function_exists( 'wc_stc_split_shipment_street' ) ) {
			return wc_stc_split_shipment_street( $street );
		}

		/**
		 * Simple street number extraction regex based on https://gist.github.com/benvds/350404
		 * that covers EU format, e.g. Street name 123.
		 */
		$match        = array();
		$pattern      = '#^([\w\ß[:punct:] ]+) ([0-9]{1,5})([\w[:punct:]\-/]*)$#';
		$match_result = preg_match( $pattern, $street, $match );

		$street   = ( isset( $match[1] ) ) ? $match[1] : '';
		$number   = ( isset( $match[2] ) ) ? $match[2] : '';
		$addition = ( isset( $match[3] ) ) ? $match[3] : '';

		return array(
			'street'     => $street,
			'number'     => $number,
			'addition'   => $addition,
			'addition_2' => '',
		);
	}

	public function export( $args = array() ) {
		if ( 'sepa' !== $args['content'] ) {
			return;
		}

		$parts  = array( 'SEPA-Export' );
		$orders = array();

		if ( isset( $args['order_id'] ) ) {
			if ( $order = wc_get_order( $args['order_id'] ) ) {
				$orders = array( $order );
			}

			array_push( $parts, 'order-' . absint( $args['order_id'] ) );
		} else {
			$query_args = array(
				'type'           => 'shop_order',
				'orderby'        => 'date',
				'order'          => 'ASC',
				'payment_method' => 'direct-debit',
				'limit'          => -1,
				/**
				 * Filter to adjust direct debit export valid order statuses.
				 *
				 * @param array $order_statuses Valid order statuses to be exported.
				 *
				 * @since 1.8.5
				 */
				'status'         => apply_filters(
					'woocommerce_gzd_direct_debit_export_order_statuses',
					array(
						'wc-pending',
						'wc-processing',
						'wc-on-hold',
					)
				),
				'date_created'   => $args['start_date'] . '...' . $args['end_date'],
			);

			if ( isset( $args['unpaid_only'] ) && 1 === $args['unpaid_only'] ) {
				$query_args['unpaid_only'] = true;
			}

			add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( $this, 'unpaid_order_query' ), 10, 2 );
			add_filter( 'woocommerce_orders_table_query_clauses', array( $this, 'unpaid_order_hpos_query' ), 10, 3 );

			/**
			 * Filter to adjust direct debit export arguments passed to `wc_get_orders`.
			 *
			 * @param array $query_args The query arguments.
			 * @param array $args Export arguments.
			 *
			 * @since 3.9.8
			 */
			$orders = wc_get_orders( apply_filters( 'woocommerce_gzd_direct_debit_export_order_query_args', $query_args, $args ) );

			remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( $this, 'unpaid_order_query' ), 10 );
			remove_filter( 'woocommerce_orders_table_query_clauses', array( $this, 'unpaid_order_hpos_query' ), 10 );

			if ( isset( $args['not_exported_only'] ) && 1 === $args['not_exported_only'] ) {
				$orders = array_values(
					array_filter(
						$orders,
						function ( $order ) {
							return ! $this->is_exported( $order );
						}
					)
				);
			}
		}

		$skipped = array();

		foreach ( $orders as $key => $order ) {
			$reason = $this->get_export_skip_reason( $order );

			if ( '' !== $reason ) {
				$skipped[ $order->get_id() ] = $reason;
				unset( $orders[ $key ] );
			}
		}

		$orders = array_values( $orders );

		/**
		 * Filter that allows adjusting the direct debit export filename.
		 *
		 * @param string $filename The filename.
		 * @param array $args The export arguments.
		 *
		 * @since 1.8.5
		 *
		 */
		$filename = apply_filters( 'woocommerce_germanized_direct_debit_export_filename', implode( '-', $parts ) . '.xml', $args );

		$direct_debit     = false;
		$direct_debit_xml = '';

		if ( empty( $orders ) ) {
			$message = '<p>' . esc_html__( 'No direct debit orders found that match the selected filters.', 'woocommerce-germanized' ) . '</p>';

			if ( ! empty( $skipped ) ) {
				$message .= '<p>' . esc_html__( 'The following orders have been skipped:', 'woocommerce-germanized' ) . '</p><ul>';

				foreach ( $skipped as $order_id => $reason ) {
					$skipped_order = wc_get_order( $order_id );
					/* translators: 1: order number 2: reason */
					$message .= '<li>' . esc_html( sprintf( __( 'Order %1$s: %2$s', 'woocommerce-germanized' ), $skipped_order ? $skipped_order->get_order_number() : $order_id, $reason ) ) . '</li>';
				}

				$message .= '</ul>';
			}

			wp_die( wp_kses_post( $message ), esc_html__( 'SEPA XML Export', 'woocommerce-germanized' ), array( 'back_link' => true ) );
		}

		if ( ! empty( $orders ) ) {
			try {
				$direct_debit_xml = $this->get_sepa_xml( $orders );
			} catch ( Exception $e ) {
				wp_die( esc_html( $e->getMessage() ) );
			}

			$this->mark_orders_exported( $orders );
		}

		header( 'Content-Description: File Transfer' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Content-Type: text/xml; charset=' . get_option( 'blog_charset' ), true );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		echo $direct_debit_xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit();
	}

	/**
	 * Generates a mandate id based on the mandate id format, e.g. MANDAT{id}.
	 *
	 * @param string $reference The reference replacing the {id} placeholder, e.g. the order number.
	 *
	 * @return string Empty string in case mandate id generation is disabled.
	 */
	public function generate_mandate_id_by_reference( $reference ) {
		if ( 'yes' !== $this->generate_mandate_id ) {
			return '';
		}

		return str_replace( '{id}', $reference, $this->mandate_id_format );
	}

	/**
	 * Whether the order has already been included within a SEPA XML export.
	 * The flag contains the order id to ignore flags copied from other orders, e.g. while duplicating orders.
	 *
	 * @param WC_Order $order
	 *
	 * @return bool
	 */
	public function is_exported( $order ) {
		return absint( $order->get_meta( '_direct_debit_exported' ) ) === $order->get_id();
	}

	/**
	 * Returns the date the order has been included within a SEPA XML export the last time.
	 *
	 * @param WC_Order $order
	 *
	 * @return WC_DateTime|null
	 */
	public function get_export_date( $order ) {
		$timestamp = $order->get_meta( '_direct_debit_exported_date' );

		if ( ! $this->is_exported( $order ) || ! is_numeric( $timestamp ) ) {
			return null;
		}

		$datetime = new WC_DateTime( '@' . absint( $timestamp ), new DateTimeZone( 'UTC' ) );

		if ( get_option( 'timezone_string' ) ) {
			$datetime->setTimezone( new DateTimeZone( wc_timezone_string() ) );
		} else {
			$datetime->set_utc_offset( wc_timezone_offset() );
		}

		return $datetime;
	}

	/**
	 * The reason why an order must not be exported via SEPA XML, e.g. because its direct debit has already been
	 * submitted to the bank by an extension. Skipped orders are excluded from every export, regardless of the
	 * export filters. Returns an empty string in case the order may be exported.
	 *
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function get_export_skip_reason( $order ) {
		/**
		 * Filter to exclude an order from SEPA XML exports, e.g. because its direct debit has already been submitted
		 * to the bank by an extension. Return a non-empty reason, shown to the shop owner, to skip the order.
		 *
		 * @param string $reason The reason, empty to export the order.
		 * @param WC_Order $order The order object.
		 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
		 *
		 * @since 4.2.2
		 */
		return trim( (string) apply_filters( 'woocommerce_gzd_direct_debit_export_skip_reason', '', $order, $this ) );
	}

	/**
	 * SEPA references (message_id, payment_id, end_to_end and amount) of the orders contained within the last
	 * SEPA XML generated by get_sepa_xml(), keyed by order id.
	 *
	 * @return array[]
	 */
	public function get_sepa_references() {
		return $this->sepa_references;
	}

	/**
	 * @param WC_Order[]   $orders
	 * @param array[]|null $references SEPA references keyed by order id (see get_sepa_references()), e.g. in case the
	 *                                 orders are marked as exported within a later request. Defaults to the references
	 *                                 of the last SEPA XML generated.
	 * @param string       $note Order note, defaults to a note about the SEPA XML export.
	 */
	public function mark_orders_exported( $orders, $references = null, $note = '' ) {
		/**
		 * Filter to disable marking orders as exported after a SEPA XML export.
		 *
		 * @param bool $mark Whether to mark the orders as exported.
		 * @param WC_Order[] $orders The exported orders.
		 *
		 * @since 4.2.2
		 */
		if ( ! apply_filters( 'woocommerce_gzd_direct_debit_mark_orders_exported', true, $orders ) ) {
			return;
		}

		$exported_date = time();

		foreach ( $orders as $order ) {
			$order->update_meta_data( '_direct_debit_exported', $order->get_id() );
			$order->update_meta_data( '_direct_debit_exported_date', $exported_date );

			/**
			 * Store the SEPA references to allow matching (batch) credits and returned direct debits
			 * of the bank statement with the order, e.g. via the StoreaBill bank sync.
			 */
			$order_references = is_array( $references ) ? $references : $this->sepa_references;

			if ( isset( $order_references[ $order->get_id() ] ) && is_array( $order_references[ $order->get_id() ] ) ) {
				$order_reference = wp_parse_args(
					$order_references[ $order->get_id() ],
					array(
						'message_id' => '',
						'payment_id' => '',
						'end_to_end' => '',
						'amount'     => '',
					)
				);

				$order->update_meta_data( '_direct_debit_message_id', $order_reference['message_id'] );
				$order->update_meta_data( '_direct_debit_payment_id', $order_reference['payment_id'] );
				$order->update_meta_data( '_direct_debit_end_to_end_id', $order_reference['end_to_end'] );
				$order->update_meta_data( '_direct_debit_amount', $order_reference['amount'] );
			}

			$order->add_order_note( '' !== $note ? $note : __( 'Order has been exported via SEPA XML.', 'woocommerce-germanized' ) );
			$order->save();
		}
	}

	/**
	 * Returns the SEPA XML (pain.008) for the given direct debit orders.
	 *
	 * @param WC_Order[] $orders
	 *
	 * @return string
	 * @throws Exception
	 */
	public function get_sepa_xml( $orders ) {
		/**
		 * Filter to adjust direct debit SEPA XML message id.
		 *
		 * @param string $message_id The message id.
		 *
		 * @since 1.8.5
		 *
		 */
		$msg_id       = apply_filters( 'woocommerce_gzd_direct_debit_sepa_xml_msg_id', $this->company_account_bic . '00' . date( 'YmdHis', time() ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
		$direct_debit = Digitick\Sepa\TransferFile\Factory\TransferFileFacadeFactory::createDirectDebit( $msg_id, $this->company_account_holder, $this->pain_format );

		$this->sepa_references = array();

		/**
		 * Filter to adjust the direct debit SEPA XML exporter instance.
		 *
		 * @param Digitick\Sepa\TransferFile\Facade\CustomerDirectDebitFacade $direct_debit Exporter instance.
		 *
		 * @since 1.8.5
		 *
		 */
		$direct_debit = apply_filters( 'woocommerce_gzd_direct_debit_sepa_xml_exporter', $direct_debit );

		/**
		 * Group orders by their mandate type (sequence type) and collection date as each payment
		 * information block contains exactly one sequence type and one requested collection date.
		 */
		$payment_groups = array();

		foreach ( $orders as $order ) {
			$mandate_type    = $this->get_mandate_type( $order );
			$collection_date = $this->get_collection_date( $order );
			$group_key       = $mandate_type . '_' . $collection_date;
			$payment_id      = false;

			if ( ! array_key_exists( $group_key, $payment_groups ) ) {
				$payment_id = 'PMT-ID-' . date( 'YmdHis', time() ) . '-' . strtolower( $mandate_type ) . '-' . ( count( $payment_groups ) + 1 );  // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date

				/**
				 * Filter that allows adjusting direct debit SEPA XML Export payment data.
				 *
				 * @param array $args Payment arguments.
				 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
				 * @param string $mandate_type The mandate type.
				 * @param string $collection_date The requested collection date (Y-m-d).
				 *
				 * @since 1.8.5
				 *
				 */
				$payment_args = apply_filters(
					'woocommerce_gzd_direct_debit_sepa_xml_exporter_payment_args',
					array(
						'id'                  => $payment_id,
						'creditorName'        => $this->company_account_holder,
						'creditorAccountIBAN' => $this->sanitize_iban( $this->company_account_iban ),
						'creditorAgentBIC'    => $this->sanitize_bic( $this->company_account_bic ),
						'seqType'             => $mandate_type,
						'creditorId'          => $this->clean_whitespaces( $this->company_identification_number ),
						'dueDate'             => $collection_date,
					),
					$this,
					$mandate_type,
					$collection_date
				);

				/**
				 * The BIC is optional within SEPA. Omit an empty BIC so that the exporter uses
				 * <Othr><Id>NOTPROVIDED</Id></Othr> instead of an (invalid) empty BIC element.
				 */
				if ( empty( $payment_args['creditorAgentBIC'] ) ) {
					unset( $payment_args['creditorAgentBIC'] );
				}

				$payment_info = $direct_debit->addPaymentInfo( $payment_id, $payment_args );

				/**
				 * Filter whether the bank books the payment information block as one batch (true), each transfer
				 * individually (false) or uses its default (null).
				 *
				 * @param bool|null $batch_booking The batch booking setting.
				 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
				 *
				 * @since 1.8.5
				 */
				$batch_booking = apply_filters( 'woocommerce_gzd_direct_debit_sepa_xml_exporter_batch_booking', $this->get_batch_booking(), $this );

				if ( ! is_null( $batch_booking ) ) {
					$payment_info->setBatchBooking( $batch_booking );
				}

				$payment_groups[ $group_key ] = $payment_id;
			} else {
				$payment_id = $payment_groups[ $group_key ];
			}

			if ( false === $payment_id ) {
				continue;
			}

			$amount_in_cents    = round( ( $order->get_total() - $order->get_total_refunded() ) * 100 );
			$order_street_parts = $this->get_street_parts( $order->get_billing_address_1() );

			/**
			 * Filter that allows adjusting direct debit SEPA XML Export transfer data per order.
			 *
			 * @param array $args Transfer data.
			 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
			 * @param WC_Order $order The order object.
			 *
			 * @since 1.8.5
			 *
			 */
			$transfer_args = apply_filters(
				'woocommerce_gzd_direct_debit_sepa_xml_exporter_transfer_args',
				array(
					'amount'                => $amount_in_cents,
					'debtorIban'            => $this->sanitize_iban( $this->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) ) ),
					'debtorBic'             => $this->sanitize_bic( $this->maybe_decrypt( $order->get_meta( '_direct_debit_bic' ) ) ),
					'debtorName'            => $order->get_meta( '_direct_debit_holder' ),
					'debtorCountry'         => $order->get_billing_country(),
					'debtorAdrLine'         => array_filter( array( trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ), trim( $order->get_billing_postcode() . ' ' . $order->get_billing_city() ) ) ),
					'postCode'              => $order->get_billing_postcode(),
					'townName'              => $order->get_billing_city(),
					'streetName'            => $order_street_parts['street'],
					'buildingNumber'        => $order_street_parts['number'],
					'floorNumber'           => '',
					'debtorMandate'         => $this->get_mandate_id( $order ),
					'debtorMandateSignDate' => date_i18n( 'Y-m-d', $this->get_mandate_sign_date( $order ) ),
					/**
					 * Filter that allows adjusting the purpose of a SEPA direct debit.
					 *
					 * @param string $purpose The SEPA purpose.
					 * @param WC_Order $order The order object.
					 *
					 * @since 1.8.5
					 *
					 */
					'remittanceInformation' => apply_filters( 'woocommerce_germanized_direct_debit_purpose', sprintf( __( 'Order %s', 'woocommerce-germanized' ), $order->get_order_number() ), $order ),
					'endToEndId'            => $this->get_end_to_end_id( $order ),
				),
				$this,
				$order
			);

			$this->sepa_references[ $order->get_id() ] = array(
				'message_id' => $msg_id,
				'payment_id' => $payment_id,
				'end_to_end' => isset( $transfer_args['endToEndId'] ) ? Digitick\Sepa\Util\Sanitizer::sanitize( (string) $transfer_args['endToEndId'] ) : '',
				'amount'     => wc_format_decimal( $transfer_args['amount'] / 100, 2 ),
			);

			// Omit an empty debtor BIC (optional within SEPA) to output NOTPROVIDED instead of an empty BIC element.
			if ( empty( $transfer_args['debtorBic'] ) ) {
				unset( $transfer_args['debtorBic'] );
			}

			$direct_debit->addTransfer( $payment_id, $transfer_args );
		}

		/**
		 * Generate XML
		 */
		$direct_debit_xml = $direct_debit->asXML();

		return $direct_debit_xml;
	}

	/**
	 * Whether the bank books the direct debits of a payment information block as one batch (true),
	 * individually (false) or uses its default (null).
	 *
	 * @return bool|null
	 */
	public function get_batch_booking() {
		if ( 'yes' === $this->batch_booking ) {
			return true;
		} elseif ( 'no' === $this->batch_booking ) {
			return false;
		}

		return null;
	}

	/**
	 * The creditor identifier (Gläubiger-ID) without whitespaces.
	 *
	 * @return string
	 */
	public function get_creditor_id() {
		return $this->clean_whitespaces( (string) $this->company_identification_number );
	}

	/**
	 * The end-to-end id of the direct debit of an order (max. 35 chars). It is passed back by the bank
	 * within the creditor's bank statement and within returned direct debits.
	 *
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function get_end_to_end_id( $order ) {
		$end_to_end_id = sprintf( 'ORDER-%s', $order->get_order_number() );

		/**
		 * Filter to adjust the end-to-end id of the direct debit of an order (max. 35 chars).
		 *
		 * @param string $end_to_end_id The end-to-end id.
		 * @param WC_Order $order The order object.
		 *
		 * @since 4.2.2
		 */
		$end_to_end_id = (string) apply_filters( 'woocommerce_gzd_direct_debit_sepa_xml_end_to_end_id', $end_to_end_id, $order );
		$end_to_end_id = substr( preg_replace( '/[^A-Za-z0-9\/\-?:().,\'+ ]/', '', $end_to_end_id ), 0, 35 );

		return '' === trim( $end_to_end_id ) ? 'NOTPROVIDED' : $end_to_end_id;
	}

	/**
	 * Returns the requested collection date (Y-m-d) of an order: the debit date (order date plus debit days)
	 * but at least the next day as banks do not accept collection dates in the past (e.g. for exports of older orders).
	 *
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function get_collection_date( $order ) {
		$debit_date = date_i18n( 'Y-m-d', $this->get_debit_date( $order ) );
		$tomorrow   = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +1 day' ) );

		/**
		 * Filter to adjust the requested collection date used within the SEPA XML export.
		 *
		 * @param string $collection_date The collection date (Y-m-d).
		 * @param WC_Order $order The order object.
		 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
		 *
		 * @since 4.2.2
		 */
		return apply_filters( 'woocommerce_gzd_direct_debit_collection_date', max( $debit_date, $tomorrow ), $order, $this );
	}

	/**
	 * @param WC_Order|false $order
	 *
	 * @return mixed|void
	 */
	public function get_mandate_id( $order = false ) {
		if ( ! $order ) {
			$id = __( 'Will be notified separately', 'woocommerce-germanized' );
		} else {
			$mandate_id = $order->get_meta( '_direct_debit_mandate_id' );

			if ( $mandate_id && ! empty( $mandate_id ) ) {
				$id = $mandate_id;
			} else {
				$id = $this->generate_mandate_id_by_reference( $order->get_order_number() );
			}
		}

		/**
		 * Filter to adjust the direct debit mandate id.
		 *
		 * @param string $id The mandate id.
		 * @param bool|WC_Order $order The order if available. `false` otherwise.
		 *
		 * @since 1.8.5
		 *
		 */
		return apply_filters( 'woocommerce_germanized_direct_debit_mandate_id', $id, $order );
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return false|int
	 */
	public function get_debit_date( $order ) {
		$collection_date = $order->get_meta( '_direct_debit_collection_date' );

		if ( ! empty( $collection_date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $collection_date ) && ( $timestamp = strtotime( $collection_date ) ) ) {
			return $timestamp;
		}

		$order_date_formatted = $order->get_date_created()->format( 'Y-m-d' );

		return strtotime( '+' . $this->debit_days . ' days', strtotime( $order_date_formatted ) );
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return false|int|null
	 */
	public function get_mandate_sign_date( $order ) {
		$date = $order->get_meta( '_direct_debit_mandate_date' ) ? $order->get_meta( '_direct_debit_mandate_date' ) : ( $order->get_date_created() ? $order->get_date_created()->getTimestamp() : null );

		return $date;
	}

	/**
	 * Returns the mandate sign date in the shop's timezone.
	 *
	 * @param WC_Order $order
	 *
	 * @return WC_DateTime|null
	 */
	public function get_mandate_sign_datetime( $order ) {
		$timestamp = $this->get_mandate_sign_date( $order );

		if ( ! $timestamp || ! is_numeric( $timestamp ) ) {
			return null;
		}

		$datetime = new WC_DateTime( '@' . absint( $timestamp ), new DateTimeZone( 'UTC' ) );

		if ( get_option( 'timezone_string' ) ) {
			$datetime->setTimezone( new DateTimeZone( wc_timezone_string() ) );
		} else {
			$datetime->set_utc_offset( wc_timezone_offset() );
		}

		return $datetime;
	}

	/**
	 * @return array
	 */
	public function get_mandate_types() {
		return array(
			Digitick\Sepa\PaymentInformation::S_ONEOFF    => __( 'One-off (OOFF)', 'woocommerce-germanized' ),
			Digitick\Sepa\PaymentInformation::S_FIRST     => __( 'First of a recurring series (FRST)', 'woocommerce-germanized' ),
			Digitick\Sepa\PaymentInformation::S_RECURRING => __( 'Recurring (RCUR)', 'woocommerce-germanized' ),
			Digitick\Sepa\PaymentInformation::S_FINAL     => __( 'Final of a recurring series (FNAL)', 'woocommerce-germanized' ),
		);
	}

	/**
	 * @param string $mandate_type
	 *
	 * @return string
	 */
	public function get_mandate_type_text( $mandate_type ) {
		return Digitick\Sepa\PaymentInformation::S_ONEOFF === $mandate_type ? __( 'a single payment', 'woocommerce-germanized' ) : __( 'recurring payments', 'woocommerce-germanized' );
	}

	/**
	 * Returns the meta keys holding the SEPA account data and mandate of an order.
	 *
	 * @return string[]
	 */
	public function get_order_meta_keys() {
		return array(
			'_direct_debit_holder',
			'_direct_debit_iban',
			'_direct_debit_bic',
			'_direct_debit_mandate_id',
			'_direct_debit_mandate_type',
			'_direct_debit_mandate_date',
			'_direct_debit_mandate_mail',
		);
	}

	/**
	 * Copies the SEPA account data and mandate from one order (or subscription) to another.
	 *
	 * @param WC_Order $from
	 * @param WC_Order $to
	 */
	public function copy_order_data( $from, $to ) {
		foreach ( $this->get_order_meta_keys() as $meta_key ) {
			$value = $from->get_meta( $meta_key );

			if ( '' === $value || null === $value ) {
				$to->delete_meta_data( $meta_key );
			} else {
				$to->update_meta_data( $meta_key, $value );
			}
		}
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function get_mandate_type( $order ) {
		$type = $order->get_meta( '_direct_debit_mandate_type' );

		return ( empty( $type ) ? Digitick\Sepa\PaymentInformation::S_ONEOFF : $type );
	}

	/**
	 * Returns the status of a direct debit order after the customer has paid for it (or after a renewal order has been created).
	 *
	 * @param WC_Order|null $order
	 *
	 * @return string Either on-hold or processing (paid).
	 */
	public function get_default_order_status( $order = null ) {
		$status = in_array( $this->order_status, array( 'on-hold', 'processing', 'confirmed' ), true ) ? $this->order_status : 'on-hold';

		if ( 'confirmed' === $status ) {
			$status = ( $order && $this->is_mandate_confirmed( $order ) ) ? 'processing' : 'on-hold';
		}

		/**
		 * Filter that allows default direct debit gateway order status.
		 *
		 * @param string $status The default order status, e.g. on-hold or processing.
		 * @param WC_Order|null $order The order object.
		 *
		 * @since 1.8.5
		 *
		 */
		return apply_filters( 'woocommerce_gzd_direct_debit_default_status', $status, $order );
	}

	/**
	 * Whether the mandate (mandate id and account) of the order has already been confirmed, i.e.
	 * another order debited with the same mandate and account has been marked as paid manually
	 * (not automatically by the gateway) and has not been marked as failed, cancelled or refunded since.
	 *
	 * @param WC_Order $order
	 *
	 * @return bool
	 */
	public function is_mandate_confirmed( $order ) {
		$mandate_id = $order->get_meta( '_direct_debit_mandate_id' );
		$iban       = $this->sanitize_iban( $this->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) ) );
		$confirmed  = false;

		if ( ! empty( $mandate_id ) && ! empty( $iban ) ) {
			$orders = wc_get_orders(
				array(
					'type'           => 'shop_order',
					'payment_method' => $this->id,
					'status'         => wc_get_is_paid_statuses(),
					'exclude'        => array_filter( array( $order->get_id() ) ),
					'limit'          => 20,
					'orderby'        => 'date',
					'order'          => 'DESC',
					/**
					 * Use meta_key/meta_value as meta_query is not supported by the CPT order data store.
					 */
					'meta_key'       => '_direct_debit_mandate_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $mandate_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			foreach ( $orders as $paid_order ) {
				if ( $paid_order->get_meta( '_direct_debit_mandate_id' ) !== $mandate_id ) {
					continue;
				}

				/**
				 * The flag contains the order id to ignore flags copied from other orders, e.g. while duplicating orders.
				 */
				if ( absint( $paid_order->get_meta( '_direct_debit_paid_automatically' ) ) === $paid_order->get_id() ) {
					continue;
				}

				if ( $this->sanitize_iban( $this->maybe_decrypt( $paid_order->get_meta( '_direct_debit_iban' ) ) ) === $iban ) {
					$confirmed = true;
					break;
				}
			}
		}

		/**
		 * Filter whether the mandate of a direct debit order has already been confirmed.
		 *
		 * @param bool $confirmed Whether the mandate is confirmed.
		 * @param WC_Order $order The order object.
		 *
		 * @since 4.2.2
		 */
		return apply_filters( 'woocommerce_gzd_direct_debit_mandate_is_confirmed', $confirmed, $order );
	}

	/**
	 * Updates the order status based on the default order status: Either marks the order as paid
	 * or places the order on-hold awaiting the direct debit.
	 *
	 * @param WC_Order $order
	 */
	public function update_order_status( $order ) {
		$status = $this->get_default_order_status( $order );

		if ( 'processing' === $status ) {
			/**
			 * Orders marked as paid automatically do not confirm the mandate.
			 */
			$order->update_meta_data( '_direct_debit_paid_automatically', $order->get_id() );
			$order->add_order_note( __( 'The order will be collected via SEPA direct debit and has been marked as paid.', 'woocommerce-germanized' ) );
			$order->payment_complete();
		} else {
			$order->update_status( $status, __( 'Awaiting Direct Debit Payment', 'woocommerce-germanized' ) );
		}
	}

	/**
	 * @param WC_Order $order
	 * @param $sent_to_admin
	 * @param $plain_text
	 */
	public function email_sepa( $order, $sent_to_admin, $plain_text ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		if ( $this->id !== $order->get_payment_method() ) {
			return;
		}

		$sepa_fields = array(
			__( 'Account Holder', 'woocommerce-germanized' ) => $order->get_meta( '_direct_debit_holder' ),
			__( 'IBAN', 'woocommerce-germanized' )      => $this->mask( $this->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) ) ),
			__( 'BIC/SWIFT', 'woocommerce-germanized' ) => $this->maybe_decrypt( $order->get_meta( '_direct_debit_bic' ) ),
		);

		// The BIC is optional within the EEA.
		if ( '' === (string) $sepa_fields[ __( 'BIC/SWIFT', 'woocommerce-germanized' ) ] ) {
			unset( $sepa_fields[ __( 'BIC/SWIFT', 'woocommerce-germanized' ) ] );
		}

		$send_pre_notification = apply_filters( 'woocommerce_gzd_direct_debit_send_pre_notification', ( 'yes' === $this->enable_pre_notification && ! $sent_to_admin ), $this );

		/**
		 * The pre-notification contains the mandate reference and creditor identifier to allow
		 * the customer to assign the debit.
		 */
		if ( $sent_to_admin || $send_pre_notification ) {
			$sepa_fields[ __( 'Mandate Reference ID', 'woocommerce-germanized' ) ] = $this->get_mandate_id( $order );

			if ( $creditor_id = $this->clean_whitespaces( $this->company_identification_number ) ) {
				$sepa_fields[ __( 'Creditor Identifier', 'woocommerce-germanized' ) ] = $creditor_id;
			}
		}

		$debit_date = $this->get_debit_date( $order );

		/**
		 * Filter to adjust the direct debit pre notification text.
		 *
		 * @param string $text The notification text.
		 * @param WC_Order $order The order object.
		 * @param int $debit_date The debit date as timestamp.
		 *
		 * @since 1.8.5
		 *
		 */
		$pre_notification_text = apply_filters( 'woocommerce_gzd_direct_debit_pre_notification_text', sprintf( __( 'We will debit %1$s from your account by direct debit on or shortly after %2$s.', 'woocommerce-germanized' ), wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ), date_i18n( wc_date_format(), $debit_date ) ), $order, $debit_date );

		wc_get_template(
			'emails/email-sepa-data.php',
			array(
				'fields'                => $sepa_fields,
				'send_pre_notification' => $send_pre_notification,
				'pre_notification_text' => $pre_notification_text,
			)
		);
	}

	public function set_debit_fields( $fields ) {
		global $post;

		if ( ! $post || ! $order = wc_get_order( $post->ID ) ) {
			return $fields;
		}

		if ( $order->get_payment_method() !== $this->id ) {
			return $fields;
		}

		return $fields;
	}

	public function send_mail( $order_id ) {
		if ( $order = wc_get_order( $order_id ) ) {
			if ( $order->get_payment_method() === $this->id ) {

				if ( $mail = WC_germanized()->emails->get_email_instance_by_id( 'customer_sepa_direct_debit_mandate' ) ) {
					$mail->trigger( $order );
				}
			}
		}
	}

	public function clean_whitespaces( $str ) {
		$str = preg_replace( '/\s+/', '', $str );
		// remove non-breaking spaces
		$str = preg_replace( '~\x{00a0}~', '', $str );

		return $str;
	}

	/**
	 * @param WC_Order $order
	 */
	public function on_pay_for_order( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return;
		}

		$payment_method_id = isset( $_POST['payment_method'] ) ? wc_clean( wp_unslash( $_POST['payment_method'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( $payment_method_id !== $this->id ) {
			return;
		}

		$available_gateways = WC()->payment_gateways->get_available_payment_gateways();
		$payment_method     = isset( $available_gateways[ $payment_method_id ] ) ? $available_gateways[ $payment_method_id ] : false;

		if ( ! $payment_method ) {
			return;
		}

		$this->update_order( $order );
	}

	protected function sanitize_iban( $iban ) {
		$iban = strtoupper( $this->clean_whitespaces( wc_clean( $iban ) ) );
		$iban = preg_replace( '/[^A-Z0-9]/', '', $iban );

		return $iban;
	}

	protected function sanitize_bic( $bic ) {
		$bic = strtoupper( $this->clean_whitespaces( wc_clean( $bic ) ) );
		$bic = preg_replace( '/[^A-Z0-9]/', '', $bic );

		return $bic;
	}

	/**
	 * @param WC_Order $order
	 */
	protected function update_order( $order, $save = false ) {
		$holder  = ( isset( $_POST['direct_debit_account_holder'] ) ? wc_clean( wp_unslash( $_POST['direct_debit_account_holder'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$iban    = ( isset( $_POST['direct_debit_account_iban'] ) ? $this->maybe_encrypt( $this->sanitize_iban( wp_unslash( $_POST['direct_debit_account_iban'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$bic     = ( isset( $_POST['direct_debit_account_bic'] ) ? $this->sanitize_bic( wp_unslash( $_POST['direct_debit_account_bic'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$user_id = $order->get_customer_id();

		// The BIC field is hidden for bank accounts not requiring a BIC (e.g. within the EEA) - ignore (outdated) values.
		if ( ! $this->is_bic_required( $this->maybe_decrypt( $iban ) ) ) {
			$bic = '';
		}

		$bic = $this->maybe_encrypt( $bic );

		// Always save account details to order
		$order->update_meta_data( '_direct_debit_holder', $holder );
		$order->update_meta_data( '_direct_debit_iban', $iban );
		$order->update_meta_data( '_direct_debit_bic', $bic );

		/**
		 * Filter to adjust the mandate id stored for an order (or subscription) the customer
		 * has just issued a mandate for, e.g. to issue a new mandate id after changing the account data.
		 *
		 * @param string $mandate_id The mandate id (an existing or a generated mandate id).
		 * @param WC_Order $order The order object.
		 *
		 * @since 4.2.2
		 */
		$mandate_id = apply_filters( 'woocommerce_gzd_direct_debit_order_mandate_id', $this->get_mandate_id( $order ), $order );

		$order->update_meta_data( '_direct_debit_mandate_id', $mandate_id );
		/**
		 * Filter to adjust the mandate type stored for an order (or subscription) the customer
		 * has just issued a mandate for, e.g. a recurring mandate (RCUR) for subscriptions.
		 *
		 * @param string $mandate_type The mandate type, e.g. OOFF.
		 * @param WC_Order $order The order object.
		 *
		 * @since 4.2.2
		 */
		$mandate_type = apply_filters( 'woocommerce_gzd_direct_debit_order_mandate_type', Digitick\Sepa\PaymentInformation::S_ONEOFF, $order );

		$order->update_meta_data( '_direct_debit_mandate_type', array_key_exists( $mandate_type, $this->get_mandate_types() ) ? $mandate_type : Digitick\Sepa\PaymentInformation::S_ONEOFF );
		$order->update_meta_data( '_direct_debit_mandate_date', time() );
		$order->update_meta_data( '_direct_debit_mandate_mail', $order->get_billing_email() );

		if ( $save ) {
			// Save the order data
			$order->save();
		}

		/**
		 * Updated direct debit order data.
		 *
		 * Fires after Germanized has updated direct debit data for a specific order.
		 *
		 * @param WC_Order $order The order object.
		 * @param int $user_id The user id.
		 * @param WC_GZD_Gateway_Direct_Debit $this The gateway instance.
		 *
		 * @since 1.9.2
		 *
		 */
		do_action( 'woocommerce_gzd_direct_debit_order_data_updated', $order, $user_id, $this );

		if ( $this->supports_encryption() && 'yes' === $this->remember && ! empty( $user_id ) && ! empty( $iban ) ) {
			update_user_meta( $user_id, 'direct_debit_holder', $holder );
			update_user_meta( $user_id, 'direct_debit_iban', $iban );
			update_user_meta( $user_id, 'direct_debit_bic', $bic );

			/**
			 * Updated direct debit user data.
			 *
			 * Fires after Germanized has updated direct debit data for a specific user.
			 *
			 * @param WC_Order $order The order object.
			 * @param int $user_id The user id.
			 * @param WC_GZD_Gateway_Direct_Debit $this The gateway instance.
			 *
			 * @since 1.9.2
			 *
			 */
			do_action( 'woocommerce_gzd_direct_debit_user_data_updated', $order, $user_id, $this );
		}
	}

	/**
	 * @param WC_Order|integer $order
	 */
	public function set_order_meta( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return;
		}

		if ( $order->get_payment_method() !== $this->id ) {
			return;
		}

		$this->update_order( $order, true );
	}

	public function generate_mandate() {
		if ( ! $this->is_available() ) {
			exit();
		}

		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_REQUEST['_wpnonce'] ), 'show_direct_debit' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			exit();
		}

		$params = array();

		foreach ( array_keys( $this->get_mandate_text_checkout_fields() ) as $field_name ) {
			$params[ $field_name ] = wc_clean( isset( $_REQUEST[ $field_name ] ) ? wp_unslash( $_REQUEST[ $field_name ] ) : '' );
		}

		$params['account_iban']  = $this->sanitize_iban( isset( $_REQUEST['account_iban'] ) ? wp_unslash( $_REQUEST['account_iban'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$params['account_swift'] = $this->sanitize_bic( isset( $_REQUEST['account_swift'] ) ? wp_unslash( $_REQUEST['account_swift'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$params['country']       = ( isset( $_REQUEST['country'] ) && isset( WC()->countries->countries[ wc_clean( wp_unslash( $_REQUEST['country'] ) ) ] ) ? WC()->countries->countries[ wc_clean( wp_unslash( $_REQUEST['country'] ) ) ] : '' );

		$order_key = isset( $_REQUEST['order_key'] ) ? wc_clean( wp_unslash( $_REQUEST['order_key'] ) ) : '';
		$order     = false;

		if ( ! empty( $order_key ) ) {
			$order_id = wc_get_order_id_by_order_key( $order_key );

			if ( $order_id && ( $order = wc_get_order( $order_id ) ) ) {
				if ( current_user_can( 'pay_for_order', $order_id ) ) {
					$params['street']   = $order->get_billing_address_1();
					$params['postcode'] = $order->get_billing_postcode();
					$params['city']     = $order->get_billing_city();
					$params['country']  = $order->get_billing_country();
				} else {
					$order = false;
				}
			}
		}

		/**
		 * Filter to adjust the mandate type of the mandate the customer is about to issue (e.g. during checkout).
		 *
		 * @param string $mandate_type The mandate type, e.g. OOFF.
		 * @param WC_Order|false $order The order in case the customer pays for an existing order.
		 *
		 * @since 4.2.2
		 */
		$mandate_type = apply_filters( 'woocommerce_gzd_direct_debit_checkout_mandate_type', Digitick\Sepa\PaymentInformation::S_ONEOFF, $order );

		/**
		 * Filter to adjust the default mandate type text.
		 *
		 * @param string $text The mandate type text.
		 *
		 * @since 1.8.5
		 */
		$params['mandate_type_text'] = apply_filters( 'woocommerce_gzd_direct_debit_mandate_type_text', $this->get_mandate_type_text( $mandate_type ) );

		echo wp_kses_post( $this->generate_mandate_text( apply_filters( 'woocommerce_gzd_direct_debit_mandate_checkout_placeholders', $params ) ) );
		exit();
	}

	public function generate_mandate_by_order( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( absint( $order ) );
		}

		if ( ! $order ) {
			return '';
		}

		$params = array(
			'account_holder'    => $order->get_meta( '_direct_debit_holder' ),
			'account_iban'      => $this->mask( $this->maybe_decrypt( $order->get_meta( '_direct_debit_iban' ) ) ),
			'account_swift'     => $this->maybe_decrypt( $order->get_meta( '_direct_debit_bic' ) ),
			'street'            => $order->get_billing_address_1(),
			'postcode'          => $order->get_billing_postcode(),
			'city'              => $order->get_billing_city(),
			'country'           => WC()->countries->countries[ $order->get_billing_country() ],
			'date'              => date_i18n( wc_date_format(), $this->get_mandate_sign_date( $order ) ),
			'mandate_id'        => $this->get_mandate_id( $order ),
			/**
			 * Filter to adjust mandate type text for a certain order.
			 *
			 * @param string $text The mandate type text.
			 * @param WC_Order $order The order object.
			 *
			 * @since 1.8.5
			 *
			 */
			'mandate_type_text' => apply_filters( 'woocommerce_gzd_direct_debit_mandate_type_order_text', $this->get_mandate_type_text( $this->get_mandate_type( $order ) ), $order ),
		);

		return $this->generate_mandate_text( apply_filters( 'woocommerce_gzd_direct_debit_mandate_order_placeholders', $params, $order ) );
	}

	public function mask( $data ) {
		if ( strlen( $data ) <= 4 || $this->get_option( 'mask' ) === 'no' ) {
			return $data;
		}

		/**
		 * Filter to adjust the char replacement for masked direct debit fields.
		 *
		 * @param string $char The char to masked data e.g. `*`.
		 *
		 * @since 1.8.5
		 *
		 */
		return str_repeat( apply_filters( 'woocommerce_gzd_direct_debit_mask_char', '*' ), strlen( $data ) - 4 ) . substr( $data, - 4 );
	}

	public function generate_mandate_text( $args = array() ) {
		$args = apply_filters(
			'woocommerce_gzd_direct_debit_mandate_text_placeholders',
			wp_parse_args(
				$args,
				array(
					'company_info'                  => $this->company_info,
					'company_identification_number' => $this->company_identification_number,
					'date'                          => date_i18n( wc_date_format(), strtotime( 'now' ) ),
					'mandate_id'                    => $this->get_mandate_id(),
					'mandate_type_text'             => __( 'a single payment', 'woocommerce-germanized' ),
				)
			)
		);

		$text = $this->mandate_text;

		// Remove the BIC line from the mandate text in case no BIC has been provided (optional within the EEA).
		if ( array_key_exists( 'account_swift', $args ) && '' === trim( (string) $args['account_swift'] ) ) {
			$text = preg_replace( '/^[^\S\r\n]*[^\[\r\n]*\[account_swift\][^\S\r\n]*(\r?\n)?/m', '', $text );
		}

		/**
		 * Customer-controlled placeholders (e.g. billing data submitted via the Store API)
		 * must be treated as plain text - never as HTML.
		 */
		$plain_text_args = array( 'account_holder', 'account_iban', 'account_swift', 'street', 'postcode', 'city', 'country', 'mandate_id', 'date' );

		foreach ( $args as $key => $val ) {
			$val = strip_shortcodes( (string) $val );

			if ( in_array( $key, $plain_text_args, true ) ) {
				$val = esc_html( $val );
			}

			$text = str_replace( '[' . $key . ']', $val, $text );
		}

		$content = wptexturize( $text );
		$content = wpautop( $content );

		return apply_filters( 'woocommerce_gzd_direct_debit_mandate_text', $content, $args );
	}

	/**
	 * Initialise Gateway Settings Form Fields
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'                       => array(
				'title'   => __( 'Enable/Disable', 'woocommerce-germanized' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Direct Debit Payment', 'woocommerce-germanized' ),
				'default' => 'no',
			),
			'title'                         => array(
				'title'       => _x( 'Title', 'gateway', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'woocommerce-germanized' ),
				'default'     => __( 'Direct Debit', 'woocommerce-germanized' ),
				'desc_tip'    => true,
			),
			'description'                   => array(
				'title'       => __( 'Description', 'woocommerce-germanized' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'woocommerce-germanized' ),
				'default'     => __( 'The order amount will be debited directly from your bank account.', 'woocommerce-germanized' ),
				'desc_tip'    => true,
			),
			'instructions'                  => array(
				'title'       => __( 'Instructions', 'woocommerce-germanized' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'woocommerce-germanized' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'company_info'                  => array(
				'title'       => __( 'Debtee', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'Insert your company information.', 'woocommerce-germanized' ),
				'default'     => '',
				'placeholder' => __( 'Company Inc, John Doe Street, New York', 'woocommerce-germanized' ),
				'desc_tip'    => true,
			),
			'company_account_holder'        => array(
				'title'       => __( 'Account Holder', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'Insert the bank account holder name.', 'woocommerce-germanized' ),
				'default'     => '',
				'placeholder' => __( 'Company Inc', 'woocommerce-germanized' ),
				'desc_tip'    => true,
			),
			'company_account_iban'          => array(
				'title'       => __( 'IBAN', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'Insert the bank account IBAN.', 'woocommerce-germanized' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'company_account_bic'           => array(
				'title'       => __( 'BIC', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'Insert the bank account BIC.', 'woocommerce-germanized' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'company_identification_number' => array(
				'title'       => __( 'Debtee identification number', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => sprintf( __( 'Insert your debtee indentification number. More information can be found <a href="%s">here</a>.', 'woocommerce-germanized' ), 'https://www.bundesbank.de/de/aufgaben/unbarer-zahlungsverkehr/serviceangebot/sepa/glaeubiger-identifikationsnummer' ),
				'default'     => '',
			),
			'generate_mandate_id'           => array(
				'title'       => __( 'Generate Mandate ID', 'woocommerce-germanized' ),
				'type'        => 'checkbox',
				'label'       => __( 'Automatically generate Mandate ID.', 'woocommerce-germanized' ),
				'description' => __( 'Automatically generate Mandate ID after order completion (based on Order ID).', 'woocommerce-germanized' ),
				'default'     => 'yes',
			),
			'pain_format'                   => array(
				'title'       => __( 'XML Pain Format', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'You may adjust the XML Export Pain Schema to your banks needs. Some banks may require pain.001.003.03 or the older pain.008.001.02 format.', 'woocommerce-germanized' ),
				'default'     => 'pain.008.003.02',
			),
			'batch_booking'                 => array(
				'title'       => __( 'Booking', 'woocommerce-germanized' ),
				'type'        => 'select',
				'options'     => array(
					''    => __( 'Bank default', 'woocommerce-germanized' ),
					'no'  => __( 'Book each order individually', 'woocommerce-germanized' ),
					'yes' => __( 'Book as one batch', 'woocommerce-germanized' ),
				),
				'description' => __( 'Choose whether your bank credits each direct debit of an export individually or as one batch booking. Individual bookings contain the order and mandate reference within your bank statement, which allows assigning them to orders automatically, e.g. via the StoreaBill bank sync. Your bank might charge a fee per booking.', 'woocommerce-germanized' ),
				'default'     => '',
				'desc_tip'    => false,
			),
			'mandate_id_format'             => array(
				'title'       => __( 'Mandate ID Format', 'woocommerce-germanized' ),
				'type'        => 'text',
				'description' => __( 'You may extend the Mandate ID format by adding a prefix and/or suffix. Use {id} as placeholder to insert the automatically generated ID.', 'woocommerce-germanized' ),
				'default'     => 'MANDAT{id}',
			),
			'mandate_text'                  => array(
				'title'       => __( 'Mandate Text', 'woocommerce-germanized' ),
				'type'        => 'textarea',
				'description' => __( 'This text will be populated with live order/checkout data. Will be used as preview direct debit mandate and as email template text.', 'woocommerce-germanized' ),
				'default'     => '',
				'css'         => 'min-height: 250px;',
				'desc_tip'    => true,
			),
			'enable_pre_notification'       => array(
				'title'       => __( 'Enable pre-notification', 'woocommerce-germanized' ),
				'label'       => __( 'Insert pre-notification text within the order confirmation email.', 'woocommerce-germanized' ),
				'type'        => 'checkbox',
				'description' => __( 'This option inserts a standard text containing a pre-notification for the customer.', 'woocommerce-germanized' ),
				'default'     => 'yes',
			),
			'order_status'                  => array(
				'title'       => __( 'Order status', 'woocommerce-germanized' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'description' => __( 'Choose whether direct debit orders (incl. subscription renewals) are placed on-hold until you have confirmed the payment manually or marked as paid immediately. A mandate is confirmed as soon as you have manually marked an order debited with that mandate (and account) as paid, e.g. the first order of a subscription. A returned direct debit needs to be marked as failed. On-hold subscription renewals suspend the subscription until the payment has been confirmed.', 'woocommerce-germanized' ),
				'desc_tip'    => true,
				'default'     => 'confirmed',
				'options'     => array(
					'on-hold'    => __( 'On hold until the payment has been confirmed', 'woocommerce-germanized' ),
					'confirmed'  => __( 'On hold for new mandates, processing for confirmed mandates', 'woocommerce-germanized' ),
					'processing' => __( 'Processing (mark as paid immediately)', 'woocommerce-germanized' ),
				),
			),
			'debit_days'                    => array(
				'title'       => __( 'Debit days', 'woocommerce-germanized' ),
				'type'        => 'number',
				'description' => __( 'This option is used to calculate the debit date and is added to the order date.', 'woocommerce-germanized' ),
				'default'     => 5,
			),
			'mask'                          => array(
				'title'       => __( 'Mask IBAN', 'woocommerce-germanized' ),
				'label'       => __( 'Mask the IBAN within emails.', 'woocommerce-germanized' ),
				'type'        => 'checkbox',
				'description' => __( 'This will lead to masked IBANs within emails (replaced by *). All but last 4 digits will be masked.', 'woocommerce-germanized' ),
				'default'     => 'yes',
			),
		);

		if ( $this->supports_encryption() ) {
			$this->form_fields = array_merge(
				$this->form_fields,
				array(
					'remember' => array(
						'title'       => __( 'Remember', 'woocommerce-germanized' ),
						'label'       => __( 'Remember account data for returning customers.', 'woocommerce-germanized' ),
						'type'        => 'checkbox',
						'description' => __( 'Save account data as user meta if user has/creates a customer account.', 'woocommerce-germanized' ),
						'default'     => 'no',
					),
				)
			);
		}
	}

	public function get_user_account_data( $user_id = '' ) {
		if ( empty( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		$data = array(
			'holder' => '',
			'iban'   => '',
			'bic'    => '',
		);

		if ( 'yes' !== $this->remember ) {
			return $data;
		}

		$data = array(
			'holder' => $this->maybe_decrypt( get_user_meta( $user_id, 'direct_debit_holder', true ) ),
			'iban'   => $this->sanitize_iban( $this->maybe_decrypt( get_user_meta( $user_id, 'direct_debit_iban', true ) ) ),
			'bic'    => $this->sanitize_bic( $this->maybe_decrypt( get_user_meta( $user_id, 'direct_debit_bic', true ) ) ),
		);

		return $data;
	}

	/**
	 * Payment form on checkout page
	 */
	public function payment_fields() {
		if ( $description = $this->get_description() ) {
			echo wp_kses_post( wpautop( wptexturize( $description ) ) );
		}

		$account_data = $this->get_user_account_data();
		$id           = $this->id;
		// The BIC field is only shown for bank accounts requiring a BIC, e.g. outside the EEA.
		$bic_is_hidden = ! empty( $account_data['iban'] ) ? ! $this->is_bic_required( $account_data['iban'] ) : ! empty( $this->get_bic_optional_countries() );

		// Mimic the WooCommerce (woocommerce_form_field()) markup to mark fields as required.
		$required_indicator = '&nbsp;<span class="required" aria-hidden="true">*</span>';

		$fields = array(
			'account-holder' => '<p class="form-row form-row-wide validate-required">
				<label for="' . esc_attr( $id ) . '-account-holder" class="required_field">' . esc_html__( 'Account Holder', 'woocommerce-germanized' ) . $required_indicator . '</label>
				<input id="' . esc_attr( $id ) . '-account-holder" class="input-text wc-gzd-' . esc_attr( $id ) . '-account-holder" value="' . esc_attr( $account_data['holder'] ) . '" type="text" autocomplete="off" placeholder="" name="' . esc_attr( str_replace( '-', '_', $id ) ) . '_account_holder" aria-required="true" />
			</p>',
			'account-iban'   => '<p class="form-row form-row-wide validate-required">
				<label for="' . esc_attr( $id ) . '-account-iban" class="required_field">' . esc_html__( 'IBAN', 'woocommerce-germanized' ) . $required_indicator . '</label>
				<input id="' . esc_attr( $id ) . '-account-iban" class="input-text wc-gzd-' . esc_attr( $id ) . '-account-iban" type="text" value="' . esc_attr( $account_data['iban'] ) . '" autocomplete="off" placeholder="" name="' . esc_attr( str_replace( '-', '_', $id ) ) . '_account_iban" aria-required="true" />
			</p>',
			'account-bic'    => '<p class="form-row form-row-wide validate-required" id="' . esc_attr( $id ) . '-account-bic-field"' . ( $bic_is_hidden ? ' style="display: none;"' : '' ) . '>
				<label for="' . esc_attr( $id ) . '-account-bic" class="required_field">' . esc_html__( 'BIC/SWIFT', 'woocommerce-germanized' ) . $required_indicator . '</label>
				<input id="' . esc_attr( $id ) . '-account-bic" class="input-text wc-gzd-' . esc_attr( $id ) . '-account-bic" type="text" value="' . esc_attr( $account_data['bic'] ) . '" autocomplete="off" placeholder="" name="' . esc_attr( str_replace( '-', '_', $id ) ) . '_account_bic" aria-required="true" />
			</p>',
		);

		?>
		<fieldset id="<?php echo esc_attr( $id ); ?>-form">
			<?php
			/**
			 * Before direct debit checkout form.
			 *
			 * Fires before the direct debit checkout form is being rendered.
			 *
			 * @param string $id The gateway id.
			 *
			 * @since 1.4.0
			 *
			 */
			do_action( 'woocommerce_gzd_direct_debit_form_start', $id );

			foreach ( $fields as $field ) :
				?>
				<?php echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php
			endforeach;

			/**
			 * After direct debit checkout form.
			 *
			 * Fires after the direct debit checkout form is being rendered.
			 *
			 * @param string $id The gateway id.
			 *
			 * @since 1.4.0
			 *
			 */
			do_action( 'woocommerce_gzd_direct_debit_form_end', $id );
			?>
			<div class="clear"></div>
		</fieldset>
		<?php
	}

	/**
	 * Returns the IBAN country codes for which the BIC is optional, i.e. the countries of the
	 * European Economic Area (EU incl. territories with an IBAN country code of their own, Iceland,
	 * Liechtenstein and Norway). Returns an empty list for the legacy pain.008.002.02 format which
	 * does not support omitting the BIC.
	 *
	 * @return string[]
	 */
	public function get_bic_optional_countries() {
		$countries = array();

		if ( 'pain.008.002.02' !== $this->pain_format ) {
			// Load the procedural php-iban functions.
			new \PHP_IBAN\IBAN();

			if ( function_exists( 'iban_countries' ) && function_exists( 'iban_country_get_membership' ) ) {
				foreach ( iban_countries() as $country ) {
					$membership = iban_country_get_membership( $country );

					if ( 'eu_member' === $membership || ( 'efta_member' === $membership && 'CH' !== $country ) ) {
						$countries[] = $country;
					}
				}
			}
		}

		/**
		 * Filter to adjust the IBAN country codes for which the BIC is optional.
		 *
		 * @param string[] $countries The IBAN country codes.
		 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
		 *
		 * @since 4.2.2
		 */
		return array_values( array_unique( (array) apply_filters( 'woocommerce_gzd_direct_debit_bic_optional_countries', $countries, $this ) ) );
	}

	/**
	 * Whether the BIC is required for a certain IBAN. Within the European Economic Area (EEA)
	 * the IBAN is sufficient for SEPA direct debits. For SEPA countries outside the EEA (e.g. Switzerland
	 * or the United Kingdom) and for the legacy pain.008.002.02 format, which does not support
	 * omitting the BIC, the BIC is still required.
	 *
	 * @param string $iban
	 *
	 * @return bool
	 */
	public function is_bic_required( $iban ) {
		$iban        = $this->sanitize_iban( $iban );
		$country     = strtoupper( substr( $iban, 0, 2 ) );
		$is_required = ! in_array( $country, $this->get_bic_optional_countries(), true );

		/**
		 * Filter to adjust whether the BIC is required for a certain IBAN.
		 *
		 * @param bool $is_required Whether the BIC is required or not.
		 * @param string $iban The (sanitized) IBAN.
		 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
		 *
		 * @since 4.2.2
		 */
		return apply_filters( 'woocommerce_gzd_direct_debit_bic_required', $is_required, $iban, $this );
	}

	public function validate_fields() {
		if ( ! $this->is_available() || ! isset( $_POST['payment_method'] ) || $_POST['payment_method'] !== $this->id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$iban    = ( isset( $_POST['direct_debit_account_iban'] ) ? $this->sanitize_iban( wp_unslash( $_POST['direct_debit_account_iban'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$holder  = ( isset( $_POST['direct_debit_account_holder'] ) ? wc_clean( wp_unslash( $_POST['direct_debit_account_holder'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$bic     = ( isset( $_POST['direct_debit_account_bic'] ) ? $this->sanitize_bic( wp_unslash( $_POST['direct_debit_account_bic'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$country = ( isset( $_POST['billing_country'] ) ? wc_clean( wp_unslash( $_POST['billing_country'] ) ) : wc_gzd_get_base_country() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( empty( $iban ) || empty( $holder ) ) {
			wc_add_notice( __( 'Please insert your SEPA account data.', 'woocommerce-germanized' ), 'error' );

			return false;
		}

		// Validate IBAN
		$iban_validator = new \PHP_IBAN\IBAN( $iban );

		/**
		 * Filter that allows enabling IBAN country validation.
		 *
		 * By enabling this option the IBAN country must match the billing country.
		 *
		 * @param bool $enable Whether to enable the check or not.
		 *
		 * @since 1.8.5
		 *
		 */
		$verify_iban_country = apply_filters( 'woocommerce_gzd_direct_debit_verify_iban_country', false );

		if ( ! $iban_validator->Verify() ) {
			wc_add_notice( __( 'Your IBAN seems to be invalid.', 'woocommerce-germanized' ), 'error' );
		} elseif ( $verify_iban_country && $iban_validator->Country() !== $country ) {
			wc_add_notice( __( 'Your IBAN\'s country code doesn’t match with your billing country.', 'woocommerce-germanized' ), 'error' );
		}

		// Validate BIC - the BIC field is hidden (and ignored) for bank accounts not requiring a BIC, e.g. within the EEA.
		if ( ! $this->is_bic_required( $iban ) ) {
			$bic = '';
		} elseif ( empty( $bic ) ) {
			if ( empty( $this->get_bic_optional_countries() ) ) {
				wc_add_notice( __( 'Please insert your SEPA account data.', 'woocommerce-germanized' ), 'error' );
			} else {
				wc_add_notice( __( 'Please insert your BIC. The BIC is required for bank accounts outside the European Economic Area.', 'woocommerce-germanized' ), 'error' );
			}
		} elseif ( ! preg_match( '/^([a-zA-Z]){4}([a-zA-Z]){2}([0-9a-zA-Z]){2}([0-9a-zA-Z]{3})?$/', $bic ) ) {
			wc_add_notice( __( 'Your BIC seems to be invalid.', 'woocommerce-germanized' ), 'error' );
		}

		/**
		 * Fires after the direct debit fields have been validated.
		 *
		 * @param WC_GZD_Gateway_Direct_Debit $gateway The gateway instance.
		 *
		 * @since 4.2.2
		 */
		do_action( 'woocommerce_gzd_direct_debit_validate_fields', $this );
	}

	public function validate_checkbox() {
		if ( isset( $_POST['payment_method'] ) && $_POST['payment_method'] === $this->id && ( ! isset( $_POST['direct_debit_legal'] ) && empty( $_POST['direct_debit_legal'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return false;
		}

		return true;
	}

	/**
	 * payment_scripts function.
	 *
	 * Outputs scripts used for simplify payment
	 */
	public function payment_scripts() {
		if ( ! is_checkout() || ! $this->is_available() ) {
			return;
		}

		$suffix      = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		$assets_path = WC()->plugin_url() . '/assets/';
		$assets      = WC_Germanized();

		// Ensure that prettyPhoto is being loaded
		wp_register_script( 'prettyPhoto_debit', $assets_path . 'js/prettyPhoto/jquery.prettyPhoto' . $suffix . '.js', array( 'jquery' ), '3.1.6', true );
		wp_enqueue_script( 'prettyPhoto_debit' );
		wp_register_style( 'woocommerce_prettyPhoto_css_debit', $assets_path . 'css/prettyPhoto.css', array(), WC_GERMANIZED_VERSION );
		wp_enqueue_style( 'woocommerce_prettyPhoto_css_debit' );

		$assets->register_script( 'wc-gzd-iban', 'static/iban.js', array( 'wc-checkout' ) );
		wp_enqueue_script( 'wc-gzd-iban' );

		$assets->register_script( 'wc-gzd-direct-debit', 'static/direct-debit.js', array( 'wc-gzd-iban' ) );
		wp_localize_script(
			'wc-gzd-direct-debit',
			'direct_debit_params',
			array(
				'iban'                   => __( 'IBAN', 'woocommerce-germanized' ),
				'swift'                  => __( 'BIC/SWIFT', 'woocommerce-germanized' ),
				'is_invalid'             => __( 'is invalid', 'woocommerce-germanized' ),
				'mandate_fields'         => $this->get_mandate_text_checkout_fields(),
				'bic_optional_countries' => $this->get_bic_optional_countries(),
			)
		);
		wp_enqueue_script( 'wc-gzd-direct-debit' );
	}

	protected function get_mandate_text_checkout_fields() {
		return apply_filters(
			'woocommerce_gzd_direct_debit_mandate_text_checkout_fields',
			array(
				'country'        => '#billing_country',
				'postcode'       => '#billing_postcode',
				'city'           => '#billing_city',
				'street'         => '#billing_address_1',
				'address_2'      => '#billing_address_2',
				'account_holder' => '#direct-debit-account-holder',
				'account_iban'   => '#direct-debit-account-iban',
				'account_swift'  => '#direct-debit-account-bic',
				'user'           => '#createaccount',
			)
		);
	}

	/**
	 * Output for the order received page.
	 */
	public function thankyou_page() {
		if ( $this->instructions ) {
			echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
		}
	}

	/**
	 * Add content to the WC emails.
	 *
	 * @access public
	 *
	 * @param WC_Order $order
	 * @param bool $sent_to_admin
	 * @param bool $plain_text
	 */
	public function email_instructions( $order, $sent_to_admin, $plain_text = false ) {
		if ( $this->instructions && ! $sent_to_admin && 'direct-debit' === $order->get_payment_method() && $order->has_status( 'processing' ) ) {
			echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) ) . PHP_EOL;
		}
	}

	/**
	 * Process the payment and return the result
	 *
	 * @param int $order_id
	 *
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		/**
		 * Filter to detect whether the current request updates the payment method of
		 * an existing object (e.g. a subscription) instead of paying for an order.
		 *
		 * @param bool $is_change Whether the current request is a payment method change.
		 * @param WC_Order $order The order object.
		 *
		 * @since 4.2.2
		 */
		if ( apply_filters( 'woocommerce_gzd_direct_debit_is_payment_method_change', false, $order ) ) {
			$this->update_order( $order, true );
			$this->send_mail( $order->get_id() );

			return array(
				'result'   => 'success',
				'redirect' => wc_get_page_permalink( 'myaccount' ),
			);
		}

		if ( apply_filters( 'woocommerce_gzd_direct_debit_store_fields_on_processing', false, $order ) ) {
			$this->update_order( $order, true );
		}

		$this->update_order_status( $order );

		/**
		 * Manually trigger the mandate mail for custom order pay actions in case another confirmation is not being sent.
		 */
		if ( did_action( 'woocommerce_before_pay_action' ) && ! WC_germanized()->emails->pay_for_order_request_needs_confirmation( $order ) ) {
			$this->send_mail( $order_id );
		}

		// Reduce stock level
		wc_maybe_reduce_stock_levels( $order_id );

		// Check if cart instance exists (frontend request only)
		if ( WC()->cart ) {
			// Remove cart
			WC()->cart->empty_cart();
		}

		// Return thankyou redirect
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	public function maybe_encrypt( $to_encrypt ) {
		if ( $this->supports_encryption() ) {
			$encrypted = WC_GZD_Gateway_Direct_Debit_Encryption_Helper::instance()->encrypt( $to_encrypt );

			if ( ! is_wp_error( $encrypted ) ) {
				$to_encrypt = $encrypted;
			}
		}

		return $to_encrypt;
	}

	public function maybe_decrypt( $to_decrypt ) {
		if ( $this->supports_encryption() && strlen( $to_decrypt ) >= 40 ) {
			$decrypted = WC_GZD_Gateway_Direct_Debit_Encryption_Helper::instance()->decrypt( $to_decrypt );

			if ( is_wp_error( $decrypted ) ) {
				if ( $logger = wc_get_logger() ) {
					$logger->error( $decrypted->get_error_message(), array( 'source' => 'wc-gzd-direct-debit-encryption' ) );
				}

				return $to_decrypt;
			}

			// Maxlength of IBAN is 30 - seems like we have an encrypted string (cannot be decrypted, maybe key changed)
			if ( strlen( $decrypted ) > 40 ) {
				return '';
			}

			return $decrypted;
		}

		return $to_decrypt;
	}

	public function supports_encryption() {
		require_once WC_GERMANIZED_ABSPATH . 'includes/gateways/direct-debit/class-wc-gzd-gateway-direct-debit-encryption-helper.php';

		if ( ! WC_GZD_Gateway_Direct_Debit_Encryption_Helper::instance()->is_configured() ) {
			return false;
		}

		return true;
	}
}
