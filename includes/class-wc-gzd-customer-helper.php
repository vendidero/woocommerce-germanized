<?php

defined( 'ABSPATH' ) || exit;

class WC_GZD_Customer_Helper {

	protected static $_instance = null;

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
		// Send customer account notification
		add_action( 'woocommerce_email', array( $this, 'email_hooks' ), 50, 1 );

		// Add Title to user profile
		add_filter( 'woocommerce_customer_meta_fields', array( $this, 'profile_field_title' ), 10, 1 );
		add_filter( 'woocommerce_ajax_get_customer_details', array( $this, 'load_customer_fields' ), 10, 3 );

		// Add Title to formatted my account address
		add_filter( 'woocommerce_my_account_my_address_formatted_address', array( $this, 'set_user_address' ), 10, 3 );

		// Remove site-specific activation codes in case a user is removed from a site
		if ( is_multisite() ) {
			add_action( 'remove_user_from_blog', array( $this, 'delete_site_activation_code' ), 10, 2 );
		}

		if ( $this->is_double_opt_in_enabled() ) {
			// Check for customer activation
			add_action( 'template_redirect', array( $this, 'customer_account_activation_check' ) );

			// Maybe allow resending the activation notification
			add_action( 'template_redirect', array( $this, 'resend_activation_check' ) );

			// Cronjob to delete unactivated users
			add_action( 'woocommerce_gzd_customer_cleanup', array( $this, 'account_cleanup' ) );

			// Add user notice in case the account has not yet been activated
			add_action( 'template_redirect', array( $this, 'maybe_add_activation_notice' ), 30 );

			// Set doi meta while creating Woo customer
			add_action( 'woocommerce_created_customer', array( $this, 'set_doi' ), 1 );

			// Replace the Woo registration success notice with a DOI-specific notice
			add_filter( 'woocommerce_add_success', array( $this, 'maybe_replace_registration_notice' ), 10, 1 );

			// Remove session data
			add_action( 'wp_login', array( $this, 'delete_doi_session' ) );
			add_action( 'wp_logout', array( $this, 'delete_doi_session' ) );

			add_filter( 'woocommerce_customer_email_is_verified', array( $this, 'wc_filter_email_is_verified' ), 10, 2 ); // May exist sometime: https://github.com/woocommerce/woocommerce/issues/67049
			add_filter( 'get_user_metadata', array( $this, 'wc_filter_email_verified_meta' ), 99, 4 ); // Filter _wc_email_verified meta as a fallback
			add_action( 'woocommerce_before_account_orders', array( $this, 'wc_remove_doi_notice' ), 5 );
			add_filter( 'woocommerce_customer_email_verification_should_show_prompt', '__return_false' ); // WC 11.1

			// Listen to user email changes and mark user account as non-verified
			add_filter( 'send_email_change_email', array( $this, 'on_user_email_changed' ), 10, 3 );

			/**
			 * Prevent users from logging in before the account has been activated.
			 * Uses some tweaks to prevent auto-logins during (classic, block) checkout.
			 */
			if ( $this->is_double_opt_in_login_enabled() ) {
				add_filter( 'wp_authenticate_user', array( $this, 'login_restriction' ), 10, 2 );
				add_filter( 'send_auth_cookies', array( $this, 'maybe_disable_auth_cookies' ), 10, 4 );
				add_action( 'set_current_user', array( $this, 'maybe_block_login_after_account_creation' ), 10 );
				add_filter( 'render_block', array( $this, 'replace_order_confirmation_blocks' ), 1000, 2 );

				// Disable auto login after registration
				add_filter( 'woocommerce_registration_auth_new_customer', array( $this, 'disable_registration_auto_login' ), 9999, 2 );

				// WC Social Login comp
				add_filter( 'wc_social_login_set_auth_cookie', array( $this, 'social_login_activation_check' ), 10, 2 );
			}
		}
	}

	public function wc_remove_doi_notice() {
		if ( class_exists( 'Automattic\WooCommerce\Internal\CustomerEmailVerification\VerificationController' ) ) {
			try {
				$controller = wc_get_container()->get( Automattic\WooCommerce\Internal\CustomerEmailVerification\VerificationController::class );
				remove_action( 'woocommerce_before_account_orders', array( $controller, 'render_prompt' ) );
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}
	}

	public function wc_filter_email_verified_meta( $check, $object_id, $meta_key, $single ) {
		global $wpdb;

		$site_specific_key = '_wc_email_verified_' . rtrim( $wpdb->get_blog_prefix( get_current_blog_id() ), '_' );

		if ( $single && $site_specific_key === $meta_key ) {
			if ( $this->enable_double_opt_in_for_user( $object_id ) && wc_gzd_is_customer_activated( $object_id ) ) {
				$check = $this->get_user_email( $object_id );
			}
		}

		return $check;
	}

	public function wc_filter_email_is_verified( $is_verified, $user_id ) {
		if ( ! $is_verified ) {
			if ( $this->enable_double_opt_in_for_user( $user_id ) && wc_gzd_is_customer_activated( $user_id ) ) {
				$is_verified = true;
			}
		}

		return $is_verified;
	}

	public function on_user_email_changed( $send_email, $old_user, $new_user ) {
		$user_id = absint( $old_user['ID'] );

		if ( $this->enable_double_opt_in_for_user( $user_id ) ) {
			$original_user_id  = $user_id;
			$new_email_address = $new_user['user_email'];

			add_action(
				'wp_update_user',
				function ( $user_id ) use ( $original_user_id, $new_email_address ) {
					if ( $user_id === $original_user_id ) {
						$this->trigger_user_email_change( $user_id, $new_email_address );
						remove_all_actions( 'wp_update_user', 9991 );
					}
				},
				9991
			);
		}

		return $send_email;
	}

	public function trigger_user_email_change( $user_id, $new_user_email ) {
		global $wpdb;

		$activation_code = $this->get_customer_activation_meta( $user_id, true );

		if ( ! empty( $activation_code ) ) {
			$user_activation_url = $this->get_customer_activation_url( $activation_code );
			$this->set_doi_session( $user_id );

			update_user_meta( $user_id, '_woocommerce_gzd_pending_email_change', WC_GZD_Secret_Box_Helper::maybe_encrypt( $new_user_email ) );

			/**
			 * Reset the user_registered entry to prevent the cleanup logic for unactivated accounts from
			 * deleting the user right away.
			 */
			$wpdb->update( $wpdb->users, array( 'user_registered' => gmdate( 'Y-m-d H:i:s' ) ), array( 'ID' => $user_id ) );
			wp_cache_delete( $user_id, 'users' );

			if ( $email = WC_germanized()->emails->get_email_instance_by_id( 'customer_new_account_activation' ) ) {
				$email->trigger( $user_id, $activation_code, $user_activation_url, '', false, true );
			}
		}
	}

	public function maybe_block_login_after_account_creation() {
		if ( get_current_user_id() > 0 && WC()->session && true === WC()->session->get( 'doi_disable_login_after_account_creation' ) ) {
			$user_id = get_current_user_id();

			if ( $this->block_user_login( $user_id ) ) {
				wp_set_current_user( 0 );
			}
		}
	}

	public function get_current_doi_session_user_id() {
		$customer_id = ( function_exists( 'WC' ) && WC()->session && WC()->session->get( 'doi_user_id' ) ) ? absint( WC()->session->get( 'doi_user_id' ) ) : 0;

		return $customer_id;
	}

	public function has_doi_session() {
		$customer_id = $this->get_current_doi_session_user_id();

		return $customer_id > 0 && ! wc_gzd_is_customer_activated( $customer_id );
	}

	/**
	 * Use a tweak to prevent the session cookie from actually being set when Woo logs in the user
	 * after account creation automatically, e.g. via wc_set_customer_auth_cookie.
	 *
	 * @see \Automattic\WooCommerce\Blocks\BlockTypes\OrderConfirmation\CreateAccount::process_form_post()
	 */
	/**
	 * WordPress passes the expiration and the user id to the send_auth_cookies filter. Third-party plugins
	 * (e.g. 2FA plugins) may apply the filter with fewer arguments - make sure not to cause errors in that case.
	 *
	 * @param bool $send_auth
	 * @param int $expire
	 * @param int $expiration
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function maybe_disable_auth_cookies( $send_auth, $expire = 0, $expiration = 0, $user_id = 0 ) {
		$user_id = absint( $user_id );

		if ( ! $user_id ) {
			return $send_auth;
		}

		if ( $this->block_user_login( $user_id ) ) {
			if ( WC()->session && true === WC()->session->get( 'doi_disable_login_after_account_creation' ) ) {
				$send_auth = false;

				WC()->session->set( 'doi_disable_login_after_account_creation', null );
				WC()->session->set( 'doi_user_id', $user_id );

				/**
				 * Use a tweak to prevent WC()->session->init_session_cookie() from resetting the doi_user_id
				 * to an older, persisted value.
				 */
				add_filter(
					'woocommerce_restored_session_data',
					function ( $session_data ) use ( $user_id ) {
						$session_data['doi_user_id'] = $user_id;
						remove_all_filters( 'woocommerce_restored_session_data', 88881 );

						return $session_data;
					},
					88881
				);
			}
		}

		return $send_auth;
	}

	/**
	 *
	 *
	 * @param string $content
	 * @param $block
	 *
	 * @return string
	 */
	public function replace_order_confirmation_blocks( $content, $block ) {
		if ( $this->has_doi_session() && 'woocommerce/order-confirmation-status' === $block['blockName'] ) {
			if ( $dom = wc_gzd_get_dom_document( $content ) ) {
				$finder       = new DomXPath( $dom );
				$new_selector = 'wc-block-order-confirmation-status-description';
				$nodes        = $finder->query( "//*[contains(concat(' ', normalize-space(@class), ' '), ' $new_selector ')]" );
				$nodes        = is_array( $nodes ) || is_a( $nodes, 'DOMNodeList' ) ? $nodes : array( $nodes );

				if ( count( $nodes ) > 0 ) {
					$success_node = $nodes[0];
					$fragment     = $dom->createDocumentFragment();
					$fragment->appendXML( '<h3>' . esc_html__( 'Your account has been created and is waiting for your activation', 'woocommerce-germanized' ) . '</h3><p>' . wp_kses_post( sprintf( __( 'Please check your e-mails and activate your account. Did not receive an email? <a href="%s">Try again</a>.', 'woocommerce-germanized' ), esc_url( $this->get_resend_activation_url() ) ) ) . '</p>' );

					while ( $success_node->hasChildNodes() ) {
						$success_node->removeChild( $success_node->firstChild ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					}

					$success_node->appendChild( $fragment );
					$new_content = wc_gzd_get_dom_document_html( $dom );

					if ( false !== $new_content ) {
						$content = $new_content;
					}
				}
			}
		}

		if ( 'woocommerce/order-confirmation-create-account' === $block['blockName'] ) {
			if ( $dom = wc_gzd_get_dom_document( $content ) ) {
				$finder       = new DomXPath( $dom );
				$new_selector = 'wc-block-order-confirmation-create-account-success';
				$nodes        = $finder->query( "//*[contains(concat(' ', normalize-space(@class), ' '), ' $new_selector ')]" );
				$nodes        = is_array( $nodes ) || is_a( $nodes, 'DOMNodeList' ) ? $nodes : array( $nodes );

				if ( count( $nodes ) > 0 ) {
					$success_node = $nodes[0];
					$fragment     = $dom->createDocumentFragment();
					$fragment->appendXML( '<h3>' . esc_html__( 'Your account has been created and is waiting for your activation', 'woocommerce-germanized' ) . '</h3><p>' . wp_kses_post( sprintf( __( 'Please check your e-mails and activate your account. Did not receive an email? <a href="%s">Try again</a>.', 'woocommerce-germanized' ), esc_url( $this->get_resend_activation_url() ) ) ) . '</p>' );

					while ( $success_node->hasChildNodes() ) {
						$success_node->removeChild( $success_node->firstChild ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					}

					$success_node->appendChild( $fragment );
					$new_content = wc_gzd_get_dom_document_html( $dom );

					if ( false !== $new_content ) {
						$content = $new_content;
					}
				}
			}
		}

		return $content;
	}

	public function set_doi( $user_id ) {
		if ( $this->enable_double_opt_in_for_user( $user_id ) ) {
			$this->set_doi_session( $user_id );
			$this->get_customer_activation_meta( $user_id, true );
		}
	}

	/**
	 * Replace the default Woo notice shown after registering a new account via the
	 * my account page in case the double opt-in has been triggered for the new customer.
	 *
	 * @see WC_Form_Handler::process_registration()
	 *
	 * @param string $message
	 *
	 * @return string
	 */
	public function maybe_replace_registration_notice( $message ) {
		if ( ! $this->has_doi_session() ) {
			return $message;
		}

		$woo_notices = array(
			__( 'Your account was created successfully and a password has been sent to your email address.', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			__( 'Your account was created successfully. Your login details have been sent to your email address.', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		);

		if ( in_array( $message, $woo_notices, true ) ) {
			if ( 'yes' === get_option( 'woocommerce_registration_generate_password' ) ) {
				$new_message = __( 'Your account has been created and is waiting for your activation. Please check your e-mails and activate your account by clicking on the activation link. The email also contains a link to set your password.', 'woocommerce-germanized' );
			} else {
				$new_message = __( 'Your account has been created and is waiting for your activation. Please check your e-mails and activate your account by clicking on the activation link.', 'woocommerce-germanized' );
			}

			/**
			 * Filters the notice shown after registering a new customer account in case DOI was triggered.
			 *
			 * @param string $new_message The new notice.
			 * @param string $message The original Woo notice.
			 * @param integer $user_id The newly created user id.
			 *
			 * @since 4.1.8
			 */
			$message = apply_filters( 'woocommerce_gzd_double_opt_in_registration_notice', $new_message, $message, $this->get_current_doi_session_user_id() );
		}

		return $message;
	}

	public function set_doi_session( $user_id ) {
		if ( ! is_null( WC()->session ) && $this->enable_double_opt_in_for_user( $user_id ) ) {
			/**
			 * Force initializing Woo session
			 */
			do_action( 'woocommerce_set_cart_cookies', true );

			if ( $this->is_double_opt_in_login_enabled() ) {
				WC()->session->set( 'doi_disable_login_after_account_creation', true );
			}

			WC()->session->set( 'doi_user_id', $user_id );
		}
	}

	public function delete_doi_session() {
		if ( $this->get_current_doi_session_user_id() > 0 ) {
			WC()->session->set( 'doi_user_id', null );
		}
	}

	public function resend_activation_check() {
		if ( is_account_page() ) {
			if (
				isset( $_GET['action'], $_GET['_wpnonce'] ) &&
				'wc-gzd-resend-activation' === $_GET['action'] &&
				wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'wc-gzd-resend-activation' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			) {
				$user_id = $this->get_current_doi_session_user_id();

				if ( is_user_logged_in() ) {
					$user_id = get_current_user_id();
				}

				if ( ! $user_id || ( ! $user = get_user_by( 'ID', $user_id ) ) || wc_gzd_is_customer_activated( $user_id ) || ! $this->enable_double_opt_in_for_user( $user_id ) ) {
					return;
				}

				$time_sent = get_user_meta( $user_id, '_gzd_activation_email_sent', true );
				$time_sent = empty( $time_sent ) ? 0 : absint( $time_sent );

				if ( $this->user_can_resend_activation_email( $user_id ) ) {
					/**
					 * Do only allow the user to (re)send the activation mail for 5 times.
					 */
					update_user_meta( $user_id, '_gzd_activation_email_sent', ( $time_sent + 1 ) );

					$this->resend_customer_activation_email( $user_id, is_user_logged_in() ? false : true );

					$url = add_query_arg( array( 'wc-gzd-resent' => 'yes' ) );
					$url = remove_query_arg( array( 'action', '_wpnonce' ), $url );

					/**
					 * Filters the URL after resending the DOI activation email.
					 *
					 * @param string $url The URL to redirect to.
					 * @param integer $user_id The user id.
					 *
					 * @since 3.3.2
					 */
					wp_safe_redirect( esc_url_raw( apply_filters( 'woocommerce_gzd_double_opt_resent_activation_redirect', $url, $user_id ) ) );
					exit();
				}
			} elseif ( isset( $_GET['wc-gzd-resent'] ) ) {
				wc_add_notice( __( 'Please activate your account through clicking on the activation link received via email.', 'woocommerce-germanized' ), 'notice' );
			}
		}
	}

	public function user_can_resend_activation_email( $user_id ) {
		$time_sent    = get_user_meta( $user_id, '_gzd_activation_email_sent', true );
		$time_sent    = empty( $time_sent ) ? 0 : absint( $time_sent );
		$max_attempts = apply_filters( 'woocommerce_gzd_max_activation_email_resend_attempts', 5 );

		if ( ( ! $time_sent || $time_sent <= $max_attempts ) && $this->seconds_since_last_key( $user_id ) >= $this->get_resend_activation_email_time_limit() ) {
			return true;
		}

		return false;
	}

	public function maybe_add_activation_notice() {
		$session_user_id = $this->get_current_doi_session_user_id();

		if ( is_user_logged_in() ) {
			$session_user_id = get_current_user_id();
		}

		if ( $session_user_id > 0 && ! is_cart() && ! is_checkout() && $this->enable_double_opt_in_for_user( $session_user_id ) && ! wc_gzd_is_customer_activated( $session_user_id ) && $this->user_can_resend_activation_email( $session_user_id ) && ( ! isset( $_GET['wc-gzd-resent'] ) && ! isset( $_GET['activated'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice_text = sprintf( __( 'Did not receive the activation email? <a href="%s">Try again</a>.', 'woocommerce-germanized' ), esc_url( $this->get_resend_activation_url() ) );

			if ( ! wc_has_notice( $notice_text, 'notice' ) ) {
				wc_add_notice( $notice_text, 'notice' );
			}
		}
	}

	protected function get_resend_activation_url() {
		$url = add_query_arg( array( 'action' => 'wc-gzd-resend-activation' ), wc_gzd_get_page_permalink( 'myaccount' ) );
		$url = wp_nonce_url( $url, 'wc-gzd-resend-activation' );

		return esc_url_raw( $url );
	}

	public function is_customer_title_enabled() {
		return 'yes' === get_option( 'woocommerce_gzd_checkout_address_field' );
	}

	public function set_user_address( $address, $customer_id, $type ) {
		if ( ! $this->is_customer_title_enabled() ) {
			return $address;
		}

		$address['title'] = wc_gzd_get_customer_title( get_user_meta( $customer_id, $type . '_title', true ) );

		return $address;
	}

	public function load_customer_fields( $data, $customer, $user_id ) {
		$fields = WC_GZD_Checkout::instance()->custom_fields_admin;

		if ( is_array( $fields ) ) {
			foreach ( $fields as $key => $field ) {

				$types = array( 'shipping', 'billing' );

				if ( isset( $field['address_type'] ) ) {
					$types = array( $field['address_type'] );
				}

				foreach ( $types as $type ) {
					if ( ! isset( $data[ $type ] ) ) {
						continue;
					}

					$data[ $type ][ $key ] = get_user_meta( $user_id, $type . '_' . $key, true );
				}
			}
		}

		return $data;
	}

	public function social_login_activation_check( $message, $user ) {
		$user_id = $user->ID;

		if ( $this->enable_double_opt_in_for_user( $user ) && ! wc_gzd_is_customer_activated( $user_id ) ) {
			return __( 'Please activate your account through clicking on the activation link received via email.', 'woocommerce-germanized' );
		}

		return $message;
	}

	public function profile_field_title( $fields ) {
		if ( ! $this->is_customer_title_enabled() ) {
			return $fields;
		}

		$fields['billing']['fields']['billing_title'] = array(
			'label'       => __( 'Title', 'woocommerce-germanized' ),
			'type'        => 'select',
			'options'     => wc_gzd_get_customer_title_options(),
			'description' => '',
			'class'       => '',
		);

		$fields['shipping']['fields']['shipping_title'] = array(
			'label'       => __( 'Title', 'woocommerce-germanized' ),
			'type'        => 'select',
			'options'     => wc_gzd_get_customer_title_options(),
			'description' => '',
			'class'       => '',
		);

		return $fields;
	}

	public function is_double_opt_in_enabled() {
		return get_option( 'woocommerce_gzd_customer_activation' ) === 'yes';
	}

	public function is_double_opt_in_login_enabled() {
		return get_option( 'woocommerce_gzd_customer_activation_login_disabled' ) === 'yes';
	}

	public function delete_checkout_signup_cookie() {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::delete_checkout_signup_cookie', '4.1.0' );
	}

	public function maybe_disable_signups( $enable_signups ) {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::maybe_disable_signups', '4.1.0' );

		return $enable_signups;
	}

	public function disable_signup_template() {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::disable_signup_template', '4.1.0' );
	}

	public function login_redirect( $redirect, $user ) {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::login_redirect', '4.1.0' );

		return $redirect;
	}

	public function reset_disable_checkout_session() {
		/**
		 * Prevent errors in case this is not a frontend request
		 */
		if ( ! WC()->session ) {
			return;
		}

		// On accessing cart - reset disable checkout signup so that the customer is rechecked before redirecting him to the checkout.
		unset( WC()->session->disable_checkout_signup );
	}

	public function disable_checkout() {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::disable_checkout', '4.1.0' );
	}

	public function show_disabled_checkout_notice() {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::show_disabled_checkout_notice', '4.1.0' );
	}

	protected function registration_redirect( $query_args = array() ) {
		wc_deprecated_function( 'WC_GZD_Customer_Helper::registration_redirect', '4.1.0' );

		$query_args = wp_parse_args(
			$query_args,
			array(
				'show_checkout_notice' => 'yes',
			)
		);

		/**
		 * Filter URL which serves as redirection if a customer has not yet activated its account and
		 * wants to access checkout.
		 *
		 * @param string $url The redirection URL.
		 * @param array[string] $query_args Arguments passed to the URL.
		 *
		 * @since 1.0.0
		 */
		return apply_filters( 'woocommerce_gzd_customer_registration_redirect', esc_url_raw( add_query_arg( $query_args, wc_gzd_get_page_permalink( 'myaccount' ) ) ), $query_args );
	}

	public function disable_registration_auto_login( $result, $user_id ) {
		if ( is_a( $user_id, 'WP_User' ) ) {
			$user_id = $user_id->ID;
		}

		// Has not been activated yet
		if ( $this->enable_double_opt_in_for_user( $user_id ) && ! wc_gzd_is_customer_activated( $user_id ) ) {
			$result = false;
		}

		return $result;
	}

	public function get_double_opt_in_user_roles() {
		/**
		 * Filters supported DOI user roles. By default only the WooCommerce customer role is supported.
		 *
		 * ```php
		 * function ex_add_doi_roles( $roles ) {
		 *      $roles[] = 'my_custom_role';
		 *
		 *      return $roles;
		 * }
		 * add_filter( 'woocommerce_gzd_customer_double_opt_in_supported_user_roles', 'ex_add_doi_roles', 10, 1 );
		 * ```
		 *
		 * @param array $roles Array of roles to be supported.
		 *
		 * @since 1.0.0
		 *
		 */
		$roles = apply_filters( 'woocommerce_gzd_customer_double_opt_in_supported_user_roles', array( 'customer' ) );

		return array_unique( $roles );
	}

	public function enable_double_opt_in_for_user( $user = false ) {
		if ( ! $user ) {
			$user = get_current_user_id();
		}

		if ( is_numeric( $user ) ) {
			$user = get_user_by( 'id', absint( $user ) );
		}

		if ( ! $user ) {
			return false;
		}

		$supported_roles        = $this->get_double_opt_in_user_roles();
		$supports_double_opt_in = false;
		$user_roles             = ( isset( $user->roles ) ? (array) $user->roles : array() );

		foreach ( $user_roles as $role ) {
			if ( in_array( $role, $supported_roles, true ) ) {
				$supports_double_opt_in = true;
				break;
			}
		}

		/**
		 * Filter whether the DOI is supported for a certain user.
		 *
		 * @param bool $supports_double_opt_in Whether the user is supported or not.
		 * @param WP_User $user The user instance.
		 *
		 * @since 1.0.0
		 *
		 */
		return apply_filters( 'woocommerce_gzd_customer_supports_double_opt_in', $supports_double_opt_in, $user );
	}

	public function login_restriction( $user, $password ) {
		// Has not been activated yet
		if ( $this->block_user_login( $user ) ) {
			$this->set_doi_session( $user->ID );

			return new WP_Error( 'woocommerce_gzd_login', sprintf( __( 'Please activate your account through clicking on the activation link received via email. Did not receive the email? <a href="%s">Try again</a>.', 'woocommerce-germanized' ), esc_url( $this->get_resend_activation_url() ) ) );
		}

		return $user;
	}

	public function block_user_login( $user ) {
		$block_login = false;

		if ( $this->enable_double_opt_in_for_user( $user ) && ! wc_gzd_is_customer_activated( $user ) ) {
			$block_login = true;

			if ( wc_gzd_customer_has_pending_email_change( $user ) ) {
				$block_login = false;
			}
		}

		return apply_filters( 'woocommerce_gzd_block_login_for_user', $block_login, $user );
	}

	protected function parse_activation_code( $activation_code ) {
		if ( ! str_contains( $activation_code, ':' ) ) {
			return null;
		}

		$parts       = explode( ':', $activation_code, 4 );
		$timestamp   = (int) $parts[0];
		$hash        = $parts[1];
		$customer_id = (int) ( count( $parts ) >= 3 ? absint( base64_decode( $parts[2] ) ) : -1 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$email_hash  = count( $parts ) >= 4 ? $parts[3] : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( '' === $hash || 0 === $timestamp ) {
			return null;
		}

		return array( $timestamp, $hash, $customer_id, $email_hash );
	}

	protected function seconds_since_last_key( $user_id ) {
		$customer_activation = wc_gzd_get_customer_activation_code( $user_id );

		if ( empty( $customer_activation ) ) {
			return null;
		}

		$parsed_activation = $this->parse_activation_code( $customer_activation );

		// Clamp to zero so a future timestamp (clock skew, migrations) can't report negative
		// elapsed time and wedge the resend rate-limit / "recently sent" notice logic.
		return max( 0, time() - $parsed_activation[0] );
	}

	protected function get_resend_activation_email_time_limit() {
		return apply_filters( 'woocommerce_gzd_resend_activation_email_time_limit', 60 );
	}

	/**
	 * Check for activation codes on my account page
	 */
	public function customer_account_activation_check() {
		if ( is_account_page() ) {
			if ( isset( $_GET['activate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				nocache_headers();
				if ( ! headers_sent() ) {
					header( 'Referrer-Policy: no-referrer' );
				}

				$activation_code = wc_clean( urldecode( wp_unslash( $_GET['activate'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

				if ( ! empty( $activation_code ) ) {
					/**
					 * Tweak/workaround to prevent pre-fetching email bots, e.g. outlook from opening the activation link.
					 */
					if ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) || empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
						return;
					}

					$parsed_activation_code = $this->parse_activation_code( $activation_code );

					if ( is_null( $parsed_activation_code ) ) {
						return;
					}

					$customer_id           = $parsed_activation_code[2];
					$maybe_is_email_change = ! empty( $customer_id ) && wc_gzd_customer_has_pending_email_change( $customer_id );
					$result                = $this->customer_account_activate( $activation_code, true );

					if ( ! is_wp_error( $result ) || ( ! empty( $customer_id ) && wc_gzd_is_customer_activated( $customer_id ) ) ) {
						$url = remove_query_arg( 'activate' );
						$url = remove_query_arg( 'suffix', $url );

						if ( ! is_wp_error( $result ) ) {
							if ( $maybe_is_email_change && $customer_id === $result ) {
								$url = add_query_arg(
									array(
										'activated'     => 'yes',
										'email_changed' => 'yes',
									),
									$url
								);

								/**
								 * Filters the URL after a successful email change.
								 *
								 * @param string $url The URL to redirect to.
								 *
								 * @since 1.0.0
								 */
								$url = apply_filters( 'woocommerce_gzd_email_change_successful_redirect', $url );
							} else {
								$url = add_query_arg( array( 'activated' => 'yes' ), $url );

								/**
								 * Filters the URL after a successful DOI.
								 *
								 * @param string $url The URL to redirect to.
								 *
								 * @since 1.0.0
								 */
								$url = apply_filters( 'woocommerce_gzd_double_opt_in_successful_redirect', $url );
							}
						}

						wp_safe_redirect( esc_url_raw( $url ) );
						exit();
					} elseif ( is_wp_error( $result ) && 'expired_key' === $result->get_error_code() ) {
						wc_add_notice( __( 'This activation code has expired. We have sent you a new activation code via e-mail.', 'woocommerce-germanized' ), 'error' );
					} else {
						wc_add_notice( __( 'Sorry, but this activation code cannot be found.', 'woocommerce-germanized' ), 'error' );
					}
				}
			} elseif ( isset( $_GET['activated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wc_clear_notices();

				if ( isset( $_GET['email_changed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					wc_add_notice( __( 'Thank you. Your new email address has been confirmed.', 'woocommerce-germanized' ), 'notice' );
				} else {
					wc_add_notice( __( 'Thank you. You have successfully activated your account.', 'woocommerce-germanized' ), 'notice' );
				}
			}
		}
	}

	/**
	 * Check for customer that didn't activate their accounts within a couple of time and delete them.
	 * Users are processed in batches. In case more users need to be processed than allowed within one run,
	 * a follow-up event is scheduled.
	 *
	 * @param int $offset Number of (skipped) users to exclude from the query, passed by follow-up events.
	 */
	public function account_cleanup( $offset = 0 ) {
		$cleanup_interval = get_option( 'woocommerce_gzd_customer_cleanup_interval' );

		if ( ! $this->is_double_opt_in_enabled() || ! $cleanup_interval || empty( $cleanup_interval ) ) {
			return;
		}

		$roles             = array_map( 'ucfirst', $this->get_double_opt_in_user_roles() );
		$cleanup_days      = (int) $cleanup_interval;
		$registered_before = gmdate( 'Y-m-d H:i:s', strtotime( "-{$cleanup_days} days" ) );
		$offset            = absint( $offset );

		/**
		 * Filter to adjust the number of unactivated customers processed per batch during account cleanup.
		 *
		 * @param int $batch_size The batch size.
		 *
		 * @since 4.2.0
		 */
		$batch_size = max( 1, absint( apply_filters( 'woocommerce_gzd_customer_account_cleanup_batch_size', 50 ) ) );

		/**
		 * Filter to adjust the max number of batches processed within one cleanup run.
		 *
		 * @param int $max_batches The max number of batches.
		 *
		 * @since 4.2.0
		 */
		$max_batches = max( 1, absint( apply_filters( 'woocommerce_gzd_customer_account_cleanup_max_batches', 10 ) ) );
		$batch       = 0;
		$has_more    = false;

		require_once ABSPATH . 'wp-admin/includes/user.php';

		while ( $batch < $max_batches ) {
			++$batch;

			$user_query = new WP_User_Query(
				array(
					'role'         => $roles,
					'role__not_in' => $this->get_account_cleanup_user_role_exclusions(),
					'fields'       => 'ID',
					'number'       => $batch_size,
					'offset'       => $offset,
					'orderby'      => 'ID',
					'order'        => 'ASC',
					'count_total'  => false,
					'date_query'   => array(
						array(
							'before'    => $registered_before,
							'inclusive' => true,
						),
					),
					'meta_query'   => $this->get_activation_meta_query( '', '!=' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);

			$user_ids = array_map( 'absint', (array) $user_query->get_results() );

			foreach ( $user_ids as $user_id ) {
				$activation_meta = wc_gzd_get_customer_activation_code( $user_id );
				$user            = get_userdata( $user_id );
				$deleted         = false;

				if ( $user && ! empty( $activation_meta ) ) {
					/**
					 * Filters whether a certain user which has not yet been activated
					 * should be deleted.
					 *
					 * @param bool $delete Whether to delete the unactivated customer or not.
					 * @param WP_User $user The user instance.
					 *
					 * @since 1.0.0
					 */
					if ( apply_filters( 'woocommerce_gzd_delete_unactivated_customer', true, $user ) ) {
						$deleted = $this->delete_unactivated_user( $user_id );
					}
				}

				/**
				 * Users which have not been deleted will still be part of the result set - skip them.
				 */
				if ( ! $deleted ) {
					++$offset;
				}
			}

			if ( count( $user_ids ) < $batch_size ) {
				$has_more = false;
				break;
			}

			$has_more = true;
		}

		if ( $has_more && ! wp_next_scheduled( 'woocommerce_gzd_customer_cleanup', array( $offset ) ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'woocommerce_gzd_customer_cleanup', array( $offset ) );
		}
	}

	/**
	 * Builds a meta query matching the (site-specific and legacy) activation meta keys.
	 *
	 * @param string $value
	 * @param string $compare
	 *
	 * @return array
	 */
	protected function get_activation_meta_query( $value, $compare = '=' ) {
		$meta_query = array( 'relation' => 'OR' );

		foreach ( wc_gzd_get_customer_activation_meta_keys() as $meta_key ) {
			$meta_query[] = array(
				'key'     => $meta_key,
				'value'   => $value,
				'compare' => $compare,
			);
		}

		return $meta_query;
	}

	/**
	 * Delete the site-specific activation code in case a user is removed from a site.
	 *
	 * @param int $user_id
	 * @param int $blog_id
	 */
	public function delete_site_activation_code( $user_id, $blog_id ) {
		delete_user_meta( $user_id, wc_gzd_get_customer_activation_meta_key( $blog_id ) );
	}

	/**
	 * Delete an unactivated user. Within a multisite, wp_delete_user() only removes the user
	 * from the current site (capabilities), leaving a role-less user (incl. activation meta) behind
	 * which would never be found by the cleanup again. Delete the user from the network
	 * in case the user does not belong to any other site.
	 *
	 * @param int $user_id
	 *
	 * @return bool
	 */
	protected function delete_unactivated_user( $user_id ) {
		$deleted = wp_delete_user( $user_id );

		if ( $deleted && is_multisite() ) {
			$blogs = get_blogs_of_user( $user_id, true );

			/**
			 * Filters whether an unactivated user, removed from the current site,
			 * should be deleted from the network in case the user does not belong to any other site.
			 *
			 * @param bool $delete Whether to delete the user from the network.
			 * @param int $user_id The user id.
			 *
			 * @since 4.2.2
			 */
			if ( empty( $blogs ) && apply_filters( 'woocommerce_gzd_delete_unactivated_customer_from_network', true, $user_id ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';

				wpmu_delete_user( $user_id );
			}
		}

		return $deleted;
	}

	public function send_password_reset_link_instead_of_passwords() {
		return ( version_compare( WC()->version, '6.0.0', '>=' ) );
	}

	protected function get_user_email( $user ) {
		if ( is_numeric( $user ) ) {
			$user = get_user_by( 'id', $user );
		}

		return $user instanceof \WP_User ? strtolower( $user->user_email ) : null;
	}

	protected function link_customer_past_orders( $customer_id ) {
		if ( function_exists( 'wc_update_new_customer_past_orders' ) ) {
			return wc_update_new_customer_past_orders( $customer_id );
		} else {
			$customer = get_user_by( 'id', absint( $customer_id ) );

			if ( ! $customer ) {
				return 0;
			}

			$linked          = 0;
			$complete        = 0;
			$customer_orders = wc_get_orders(
				array(
					'limit'    => -1,
					'customer' => array( array( 0, $customer->user_email ) ),
					'return'   => 'ids',
				)
			);

			if ( ! empty( $customer_orders ) ) {
				foreach ( $customer_orders as $order_id ) {
					$order = wc_get_order( $order_id );
					if ( ! $order ) {
						continue;
					}

					$order->set_customer_id( $customer->ID );
					$order->save();

					if ( $order->has_downloadable_item() ) {
						$data_store = WC_Data_Store::load( 'customer-download' );
						$data_store->delete_by_order_id( $order->get_id() );
						wc_downloadable_product_permissions( $order->get_id(), true );
					}

					do_action( 'woocommerce_update_new_customer_past_order', $order_id, $customer );

					if ( $order->get_status() === 'wc-completed' ) {
						++$complete;
					}

					++$linked;
				}
			}

			if ( $complete ) {
				update_user_meta( $customer_id, 'paying_customer', 1 );

				if ( class_exists( 'Automattic\WooCommerce\Internal\Utilities\Users' ) && is_callable( array( 'Automattic\WooCommerce\Internal\Utilities\Users', 'update_site_user_meta' ) ) ) {
					Automattic\WooCommerce\Internal\Utilities\Users::update_site_user_meta( $customer_id, 'wc_order_count', '' );
					Automattic\WooCommerce\Internal\Utilities\Users::update_site_user_meta( $customer_id, 'wc_money_spent', '' );
					Automattic\WooCommerce\Internal\Utilities\Users::delete_site_user_meta( $customer_id, 'wc_last_order' );
				} else {
					update_user_meta( $customer_id, 'wc_order_count', '' );
					update_user_meta( $customer_id, 'wc_money_spent', '' );
					delete_user_meta( $customer_id, 'wc_last_order' );
				}
			}

			return $linked;
		}
	}

	/**
	 * Activate customer account based on activation code
	 *
	 * @param string $activation_code hashed activation code
	 *
	 * @return int|WP_Error
	 */
	public function customer_account_activate( $activation_code, $login = false ) {
		$activation_code = urldecode( $activation_code );
		$roles           = array_map( 'ucfirst', $this->get_double_opt_in_user_roles() );

		/**
		 * Filter to adjust arguments for the customer activation user query.
		 *
		 * @param array $args Arguments being passed to `WP_User_Query`.
		 * @param string $activation_code The activation code.
		 * @param bool $login Whether the customer should be authenticated after activation or not.
		 *
		 * @since 1.0.0
		 *
		 */
		$user_query = new WP_User_Query(
			apply_filters(
				'woocommerce_gzd_customer_account_activation_query',
				array(
					'role__in'   => $roles,
					'number'     => 1,
					'meta_query' => $this->get_activation_meta_query( $activation_code ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				),
				$activation_code,
				$login
			)
		);

		/**
		 * Filters the expiration time of customer activation keys.
		 *
		 * @param int $expiration The expiration time in seconds.
		 *
		 * @since 1.0.0
		 */
		$expiration_duration = apply_filters( 'woocommerce_germanized_account_activation_expiration', DAY_IN_SECONDS );

		if ( ! empty( $user_query->results ) ) {
			foreach ( $user_query->results as $user ) {
				$current_user_key = wc_gzd_get_customer_activation_code( $user->ID );

				/**
				 * Additional security check in case the WP_User_Query returned a wrong result set.
				 */
				if ( $current_user_key !== $activation_code ) {
					continue;
				}

				$parsed_activation_code = $this->parse_activation_code( $activation_code );
				$expiration_time        = $parsed_activation_code[0] + $expiration_duration;

				if ( ! empty( $parsed_activation_code[3] ) ) {
					if ( ! $this->verify_hash( $this->get_user_email( $user ), $parsed_activation_code[3] ) ) {
						return new WP_Error( 'invalid_key', __( 'Invalid activation key', 'woocommerce-germanized' ) );
					}
				}

				if ( $expiration_time && time() < $expiration_time ) {
					$new_email_address = get_user_meta( $user->ID, '_woocommerce_gzd_pending_email_change', true );
					$is_email_change   = ! empty( $new_email_address );

					if ( ! $is_email_change ) {
						/**
						 * Customer has opted-in.
						 *
						 * Fires whenever a customer has opted-in (DOI).
						 * Triggers before the confirmation e-mail has been sent and the user meta has been deleted.
						 *
						 * @param WP_User $user The user instance.
						 *
						 * @since 2.0.3
						 */
						do_action( 'woocommerce_gzd_customer_opted_in', $user );
					} else {
						$new_email = WC_GZD_Secret_Box_Helper::maybe_decrypt( $new_email_address );

						if ( $new_email !== $user->user_email ) {
							return new WP_Error( 'invalid_key', __( 'Invalid activation key', 'woocommerce-germanized' ) );
						}

						do_action( 'woocommerce_gzd_customer_email_changed', $user );
					}

					/**
					 * Needs to be triggered before deleting the _woocommerce_activation meta as
					 * the get_user_meta filter would otherwise mark the user as being activated already.
					 *
					 * @see Automattic\WooCommerce\Internal\CustomerEmailVerification\EmailVerificationService
					 */
					if ( class_exists( 'Automattic\WooCommerce\Internal\CustomerEmailVerification\EmailVerificationService' ) ) {
						try {
							$verification_service = wc_get_container()->get( Automattic\WooCommerce\Internal\CustomerEmailVerification\EmailVerificationService::class );
							/**
							 * Woo >= 11.3 expects the (verified) email address as second argument.
							 * Check the actual method signature as this is an internal API.
							 */
							$method = new ReflectionMethod( $verification_service, 'mark_verified' );

							if ( $method->getNumberOfParameters() >= 2 ) {
								$verification_service->mark_verified( $user->ID, $this->get_user_email( $user ) );
							} else {
								$verification_service->mark_verified( $user->ID );
							}
						} catch ( \Throwable $e ) {
							// Internal API might change - do never break the activation.
							$this->link_customer_past_orders( $user->ID );
						}
					} else {
						$this->link_customer_past_orders( $user->ID );
					}

					wc_gzd_delete_customer_activation_code( $user->ID );
					delete_user_meta( $user->ID, '_woocommerce_gzd_pending_email_change' );
					delete_user_meta( $user->ID, '_gzd_activation_email_sent' );

					if ( ! $is_email_change ) {
						/**
						 * Make sure email hooks are loaded before removing the disabled mail filter.
						 */
						$mailer = WC()->mailer();

						remove_filter( 'woocommerce_email_enabled_customer_new_account', array( $this, 'disable_new_account_mail_callback' ), 50 );

						if ( $this->send_password_reset_link_instead_of_passwords() ) {
							$mailer->customer_new_account( $user->ID, array(), true );
						} else {
							$mailer->customer_new_account( $user->ID );
						}

						add_filter( 'woocommerce_email_enabled_customer_new_account', array( $this, 'disable_new_account_mail_callback' ), 50 );

						/**
						 * Filter to optionally disable automatically authenticate activated customers.
						 *
						 * @param bool $login Whether to authenticate the customer or not.
						 * @param WP_User $user The user instance.
						 *
						 * @since 1.0.0
						 *
						 */
						if ( apply_filters( 'woocommerce_gzd_user_activation_auto_login', $login, $user ) && ! is_user_logged_in() ) {
							wc_set_customer_auth_cookie( $user->ID );
						}

						$this->delete_doi_session();

						/**
						 * Customer opt-in finished.
						 *
						 * Fires after a customer has been marked as opted-in and received the e-mail confirmation.
						 * Customer may already be authenticated at this point.
						 *
						 * @param WP_User $user The user instance.
						 *
						 * @since 2.0.3
						 */
						do_action( 'woocommerce_gzd_customer_opt_in_finished', $user );
					} else {
						/**
						 * Customer email change has been confirmed.
						 *
						 * Fires after a customer email change has been confirmed.
						 *
						 * @param WP_User $user The user instance.
						 *
						 * @since 4.1.0
						 */
						do_action( 'woocommerce_gzd_customer_email_change_confirmed', $user );
					}

					return absint( $user->ID );
				} else {
					/**
					 * Customer activation code expired.
					 *
					 * Hook fires whenever a customer tries to activate his account but the activation key
					 * has already expired.
					 *
					 * @param WP_User $user The user instance.
					 *
					 * @since 2.0.3
					 */
					do_action( 'woocommerce_gzd_customer_activation_expired', $user );

					$this->resend_customer_activation_email( $user->ID );

					return new WP_Error( 'expired_key', __( 'Expired activation key', 'woocommerce-germanized' ) );
				}
			}
		}

		return new WP_Error( 'invalid_key', __( 'Invalid activation key', 'woocommerce-germanized' ) );
	}

	protected function resend_customer_activation_email( $user_id, $maybe_generate_new_password = false ) {
		if ( wc_gzd_is_customer_activated( $user_id ) || ! $this->enable_double_opt_in_for_user( $user_id ) ) {
			return false;
		}

		$password           = '';
		$password_generated = false;

		if ( ! wc_gzd_customer_has_pending_email_change( $user_id ) ) {
			/**
			 * Maybe generate a new password for the user (which has not logged in yet).
			 */
			if ( $maybe_generate_new_password && $this->is_double_opt_in_login_enabled() && 'yes' === get_option( 'woocommerce_registration_generate_password' ) ) {
				$password           = wp_generate_password();
				$password_generated = true;
			}
		}

		wc_gzd_delete_customer_activation_code( $user_id );

		$activation_code     = $this->get_customer_activation_meta( $user_id, true );
		$user_activation_url = $this->get_customer_activation_url( $activation_code );

		if ( $email = WC_germanized()->emails->get_email_instance_by_id( 'customer_new_account_activation' ) ) {
			$email->trigger( $user_id, $activation_code, $user_activation_url, $password, $password_generated );

			return true;
		}

		return false;
	}

	public function email_hooks( $mailer ) {
		// Add new customer activation
		if ( $this->is_double_opt_in_enabled() ) {
			add_action( 'woocommerce_created_customer_notification', array( $this, 'customer_new_account_activation' ), 9, 3 );

			/**
			 * The Woo Blocks New Account implementation uses a custom logic
			 * to send a custom activation email which prevents our remove_action logic to work.
			 * Add a filter to woocommerce_created_customer_notification and disable the whole email via filter instead.
			 *
			 * @see Automattic\WooCommerce\Blocks\Domain\Services\CreateAccount
			 */
			add_action(
				'woocommerce_created_customer_notification',
				function () {
					add_filter( 'woocommerce_email_enabled_customer_new_account', array( $this, 'disable_new_account_mail_callback' ), 50 );
				},
				1
			);

			remove_action( 'woocommerce_created_customer_notification', array( $mailer, 'customer_new_account' ), 10 );
		}
	}

	public function disable_new_account_mail_callback() {
		return false;
	}

	/**
	 * Customer new account activation email.
	 *
	 * @param int $customer_id
	 * @param array $new_customer_data
	 */
	public function customer_new_account_activation( $customer_id, $new_customer_data = array(), $password_generated = false ) {
		if ( ! $customer_id ) {
			return;
		}

		if ( ! $this->enable_double_opt_in_for_user( $customer_id ) ) {
			return;
		}

		if ( $email = WC_germanized()->emails->get_email_instance_by_id( 'customer_new_account_activation' ) ) {
			if ( $email->is_enabled() ) {
				$user_pass           = ! empty( $new_customer_data['user_pass'] ) ? $new_customer_data['user_pass'] : '';
				$user_activation     = $this->get_customer_activation_meta( $customer_id );
				$user_activation_url = $this->get_customer_activation_url( $user_activation );

				$email->trigger( $customer_id, $user_activation, $user_activation_url, $user_pass, $password_generated );
			}
		}
	}

	public function get_customer_activation_url( $key ) {
		/**
		 * Filter the customer activation URL.
		 * Added a custom suffix to prevent email clients from stripping points as last chars.
		 *
		 * @param string $url The activation URL.
		 *
		 * @since 1.0.0
		 */
		return apply_filters(
			'woocommerce_gzd_customer_activation_url',
			esc_url_raw(
				add_query_arg(
					array(
						'activate' => rawurlencode( $key ),
						'suffix'   => 'yes',
					),
					wc_gzd_get_page_permalink( 'myaccount' )
				)
			)
		);
	}

	public function get_customer_activation_meta( $customer_id, $force_new = false ) {
		if ( ! $customer_id ) {
			return '';
		}

		if ( ! $this->enable_double_opt_in_for_user( $customer_id ) ) {
			return '';
		}

		// If meta does already exist - return activation code
		if ( ! $force_new && ( $activation = wc_gzd_get_customer_activation_code( $customer_id ) ) ) {
			return $activation;
		}

		// Generate something random for a password reset key.
		$key = wp_generate_password( 20, false );

		$account_email = $this->get_user_email( $customer_id );
		$email_hash    = null !== $account_email ? $this->get_hash( $account_email ) : '';

		$user_activation = time() . ':' . $this->get_hash( $key ) . ':' . base64_encode( $customer_id ) . ':' . $email_hash; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		wc_gzd_update_customer_activation_code( $customer_id, $user_activation );

		return $user_activation;
	}

	protected function get_hash( $str ) {
		if ( function_exists( 'wp_fast_hash' ) ) {
			return wp_fast_hash( $str );
		} else {
			global $wp_hasher;

			// Now insert the key, hashed, into the DB.
			if ( empty( $wp_hasher ) ) {
				require_once ABSPATH . WPINC . '/class-phpass.php';
				$wp_hasher = new PasswordHash( 8, true ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}

			return $wp_hasher->HashPassword( $str );
		}
	}

	protected function verify_hash( $message, $hash ) {
		if ( function_exists( 'wp_verify_fast_hash' ) ) {
			return wp_verify_fast_hash( $message, $hash );
		} else {
			global $wp_hasher;

			// Now insert the key, hashed, into the DB.
			if ( empty( $wp_hasher ) ) {
				require_once ABSPATH . WPINC . '/class-phpass.php';
				$wp_hasher = new PasswordHash( 8, true ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}

			return $wp_hasher->checkPassword( $message, $hash );
		}
	}

	public function get_account_cleanup_user_role_exclusions() {
		/**
		 * Filter user roles excluded during account cleanup.
		 * By default user roles `administrator`, `editor`, `author` and `shop_manager` are excluded.
		 *
		 * @param array $roles Array of roles to be excluded from account cleanup.
		 *
		 * @since 3.3.0
		 */
		return apply_filters( 'woocommerce_gzd_customer_account_cleanup_excluded_user_roles', array( 'administrator', 'editor', 'author', 'shop_manager' ) );
	}
}

WC_GZD_Customer_Helper::instance();
