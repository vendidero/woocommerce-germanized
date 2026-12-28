<?php

defined( 'ABSPATH' ) || exit;

/**
 * Attaches legal relevant Pages to WooCommerce Emails if has been set by WooCommerce Germanized Options
 *
 * @class        WC_GZD_Emails
 * @version        1.0.0
 * @author        Vendidero
 */
class WC_GZD_Emails {

	/**
	 * Contains options and page ids
	 * @var array
	 */
	private $footer_attachments = array();

	/**
	 * Contains WC_Emails instance after init
	 * @var WC_Emails
	 */
	private $mailer = null;

	/**
	 * @var bool|WC_Email
	 */
	private $current_email_instance = false;

	/**
	 * @var bool|WC_Order
	 */
	private $current_order_instance = false;

	/**
	 * Adds legal page ids to different options and adds a hook to the email footer
	 */
	public function __construct() {
		$this->set_footer_attachments();

		/**
		 * Late-removal of email notification hooks based on order data to allow conditionally sending or not sending
		 * the instant order confirmation.
		 */
		add_action( 'woocommerce_before_order_object_save', array( $this, 'maybe_prevent_confirmation_email_sending' ), 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_restore_confirmation_email_sending' ), 1000, 4 );
		add_filter( 'woocommerce_allow_send_queued_transactional_email', array( $this, 'maybe_prevent_queued_confirmation_email_sending' ), 10, 3 );

		/**
		 * The woocommerce_email hook fires only once, while the mailer is being constructed.
		 * Some plugins load the mailer before Germanized is initialized (init, priority 0) - make sure
		 * to register the email hooks (e.g. legal page attachments) in that case too.
		 */
		if ( did_action( 'woocommerce_email' ) && function_exists( 'WC' ) ) {
			$this->email_hooks( WC()->mailer() );
			$this->init_bcc_field( WC()->mailer() );
		} else {
			add_action( 'woocommerce_email', array( $this, 'email_hooks' ), 0, 1 );
			add_action( 'woocommerce_email', array( $this, 'init_bcc_field' ), 10, 1 );
		}

		add_filter( 'wc_get_template', array( $this, 'maybe_set_current_email_instance' ), 1000, 3 );
		add_filter( 'woocommerce_email_actions', array( $this, 'register_custom_email_actions' ), 10 );

		if ( wc_gzd_send_instant_order_confirmation() ) {
			/**
			 * Support WooCommerce Gutenberg checkout block
			 */
			$wc_version = defined( 'WC_VERSION' ) ? WC_VERSION : false;

			if ( $wc_version && version_compare( $wc_version, '7.0.0', '>=' ) ) {
				/**
				 * The issue with the woocommerce_store_api_checkout_order_processed hook is that it is executed
				 * before updating the order status + payment information. That's why we need to tweak
				 * ourselves in hooks/filters applied on a later stage based on whether the order needs payment or not.
				 *
				 * @see \Automattic\WooCommerce\StoreApi\Routes\V1\Checkout
				 */
				add_action(
					'woocommerce_store_api_checkout_order_processed',
					function ( $order ) {
						if ( $order->needs_payment() ) {
							add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( $this, 'checkout_block_payment_context_confirmation_callback' ), 1005, 2 );
						} else {
							add_filter( 'woocommerce_get_checkout_order_received_url', array( $this, 'checkout_block_no_payment_context_confirmation_callback' ), 1005, 2 );
						}
					}
				);
			} elseif ( $wc_version && version_compare( $wc_version, '6.4.0', '>=' ) ) {
				add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'confirm_order' ) );
			} elseif ( $wc_version && version_compare( $wc_version, '6.0.0', '>=' ) ) {
				add_action( 'woocommerce_blocks_checkout_order_processed', array( $this, 'confirm_order' ) );
			} else {
				add_action( '__experimental_woocommerce_blocks_checkout_order_processed', array( $this, 'confirm_order' ) );
			}

			/**
			 * Register a custom shutdown handler to make sure the order is being confirmed even though the
			 * woocommerce_payment_successful_result or woocommerce_checkout_no_payment_needed_redirect hooks
			 * are not executed (e.g. custom gateway logic).
			 */
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'register_confirmation_fallback' ), 30 );

			// Send order notice directly after new order is being added - use these filters because order status has to be updated already
			add_filter(
				'woocommerce_payment_successful_result',
				array(
					$this,
					'send_order_confirmation_mails',
				),
				0,
				2
			);
			add_filter(
				'woocommerce_checkout_no_payment_needed_redirect',
				array(
					$this,
					'send_order_confirmation_mails',
				),
				0,
				2
			);

			/**
			 * Trigger cancellation email
			 */
			add_action( 'woocommerce_order_status_pending_to_cancelled_notification', array( $this, 'trigger_cancellation' ), 10, 2 );
		}

		// Register the woocommerce_gzd_order_confirmation action which will be used as a notification to send the confirmation
		add_filter(
			'woocommerce_email_actions',
			array(
				$this,
				'register_order_confirmation_email_action',
			),
			10,
			1
		);

		// Make sure order confirmation is being sent as soon as the notification fires
		add_action(
			'woocommerce_gzd_order_confirmation_notification',
			array(
				$this,
				'trigger_order_confirmation_emails',
			),
			10,
			2
		);

		// Disable paid order email for certain gateways (e.g. COD or invoice)
		add_filter( 'woocommerce_email_enabled_customer_paid_for_order', array( $this, 'maybe_disable_order_paid_email' ), 10, 2 );

		// Change email template path if is germanized email template
		add_filter( 'woocommerce_template_directory', array( $this, 'set_woocommerce_template_dir' ), 10, 2 );

		// Map partially refunded order mail template to correct email instance
		add_filter(
			'woocommerce_gzd_email_template_id_comparison',
			array(
				$this,
				'check_for_partial_refund_mail',
			),
			10,
			3
		);

		// Filter customer-processing-order Woo 3.5 payment text + email title
		add_filter( 'woocommerce_before_template_part', array( $this, 'maybe_set_gettext_email_filter' ), 10, 4 );
		add_action( 'woocommerce_email_footer', array( $this, 'cleanup_gettext_email_filter' ), 9999 );

		// Make sure confirmation emails are not being resent on order-pay
		add_action( 'woocommerce_before_pay_action', array( $this, 'disable_pay_order_confirmation' ), 10, 1 );

		// Hide username if an email contains a password or password reset link (TS advises to do so)
		if ( 'yes' === get_option( 'woocommerce_gzd_hide_username_with_password' ) ) {
			add_filter(
				'woocommerce_before_template_part',
				array(
					$this,
					'maybe_set_gettext_username_filter',
				),
				10,
				4
			);
		}

		add_filter( 'woocommerce_email_headers', array( $this, 'add_bcc_email_headers' ), 10, 4 );
		add_filter( 'woocommerce_email_footer_text', array( $this, 'reset_email_instance' ), 1000 );

		add_filter( 'woocommerce_email_attachments', array( $this, 'build_attachments' ), 100, 3 );
		add_filter( 'woocommerce_mail_callback_params', array( $this, 'enable_string_attachment_support' ), 100, 2 );

		add_action( 'woocommerce_order_status_pending_to_processing_notification', array( $this, 'send_manual_order_confirmation' ), 10 );
		add_action( 'woocommerce_order_status_pending_to_completed_notification', array( $this, 'send_manual_order_confirmation' ), 10 );
		add_action( 'woocommerce_order_status_pending_to_on-hold_notification', array( $this, 'send_manual_order_confirmation' ), 10 );

		add_filter( 'woocommerce_email_classes', array( $this, 'maybe_register_default_email_preview_fallback' ) );
		add_action( 'woocommerce_prepare_email_for_preview', array( $this, 'preview_email' ), 10 );

		if ( is_admin() ) {
			$this->admin_hooks();
		}
	}

	/**
	 * Trigger customer cancellation email during pending -> cancelled order status transition
	 * as the Woo Core email does not do that.
	 *
	 * @param $order_id
	 * @param $order
	 *
	 * @return void
	 */
	public function trigger_cancellation( $order_id, $order = false ) {
		if ( $email = $this->get_email_instance_by_id( 'customer_cancelled_order' ) ) {
			$is_gzd_email = is_a( $email, 'WC_GZD_Email_Customer_Cancelled_Order' );

			if ( apply_filters( 'woocommerce_gzd_send_customer_cancelled_order_email', ! $is_gzd_email, $order_id ) ) {
				$email->trigger( $order_id, $order );
			}
		}
	}

	public function preview_email( $email_instance ) {
		if ( is_a( $email_instance, 'WC_GZD_Email_Customer_SEPA_Direct_Debit_Mandate' ) ) {
			$email_instance->gateway = new WC_GZD_Gateway_Direct_Debit();
		} elseif ( is_a( $email_instance, 'WC_GZD_Email_Customer_New_Account_Activation' ) ) {
			$email_instance->user_activation     = '12345';
			$email_instance->user_activation_url = WC_GZD_Customer_Helper::instance()->get_customer_activation_url( $email_instance->user_activation );
		}

		return $email_instance;
	}

	/**
	 * By default, Woo tries to preview WC_Email_Customer_Processing_Order which is overridden by Germanized.
	 * As the email preview uses get_class to check the actual class instance (which is WC_GZD_Email_Customer_Processing_Order)
	 * the email type is missing. Register a fallback type to prevent the initial error.
	 *
	 * @param $email_classes
	 *
	 * @return mixed
	 */
	public function maybe_register_default_email_preview_fallback( $email_classes ) {
		$is_wc_admin_preview = isset( $_SERVER['REQUEST_URI'] ) ? false !== strpos( wp_unslash( $_SERVER['REQUEST_URI'] ), trailingslashit( rest_get_url_prefix() ) . 'wc-admin-email/' ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$is_preview_request  = isset( $_GET['preview_woocommerce_mail'] ) || $is_wc_admin_preview; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type                = isset( $_REQUEST['type'] ) ? wc_clean( wp_unslash( $_REQUEST['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $is_preview_request ) {
			if ( $is_wc_admin_preview ) {
				$request_body = file_get_contents( 'php://input' );

				if ( ! empty( $request_body ) ) {
					$request_body = json_decode( $request_body, true );

					if ( ! empty( $request_body['type'] ) ) {
						$type = wc_clean( wp_unslash( $request_body['type'] ) );
					}
				}
			}

			if ( 'WC_Email_Customer_Processing_Order' === $type ) {
				if ( file_exists( WC_ABSPATH . '/includes/emails/class-wc-email-customer-processing-order.php' ) ) {
					$email_classes['Original_Processing_Order'] = include WC_ABSPATH . '/includes/emails/class-wc-email-customer-processing-order.php';
				}
			}
		}

		return $email_classes;
	}

	public function checkout_block_payment_context_confirmation_callback( $context, $payment_result ) {
		wc_gzd_remove_all_hooks( 'woocommerce_rest_checkout_process_payment_with_context', 1005 );

		$order = $context->order;
		$this->confirm_order( $order );
	}

	public function checkout_block_no_payment_context_confirmation_callback( $redirect, $order ) {
		wc_gzd_remove_all_hooks( 'woocommerce_get_checkout_order_received_url', 1005 );

		$this->confirm_order( $order );

		return $redirect;
	}

	public function register_confirmation_fallback( $order_id ) {
		register_shutdown_function( array( $this, 'after_order_shutdown' ), $order_id );
	}

	public function after_order_shutdown( $order_id ) {
		/**
		 * Do not use the fallback in case the confirmation notification has already been fired during the current request,
		 * e.g. as the notification is being deferred (Action Scheduler) and has not been sent yet.
		 */
		if ( ! did_action( 'woocommerce_germanized_order_confirmation_sent' ) && ! did_action( 'woocommerce_gzd_order_confirmation' ) ) {
			$this->confirm_order( $order_id );
		}
	}

	public function get_email_plain_content( $content_post ) {
		$shortcodes_allowed = apply_filters( 'woocommerce_gzd_email_attachment_content_shortcodes_allowed', array( 'revocation_form', 'gzd_complaints', 'payment_methods_info' ) );
		$content            = '';
		$post               = is_numeric( $content_post ) ? get_post( $content_post ) : $content_post;

		if ( is_a( $post, 'WP_Post' ) ) {
			if ( ! get_post_meta( $post->ID, '_legal_text', true ) ) {
				$content = wc_gzd_get_post_plain_content( $post, $shortcodes_allowed );
			} else {
				/**
				 * Hook that executes before retrieving legal page content from the optional
				 * meta field `_legal_text` that may be used to use a differing text as legal attachment.
				 *
				 * @param WP_Post $post
				 *
				 * @since 3.12.0
				 */
				do_action( 'woocommerce_gzd_before_get_email_meta_plain_content', $post );

				/**
				 * Filter that allows disabling the `the_content` filter for optional legal page content.
				 *
				 * @param bool $enable Enable or disable the `the_content` filter.
				 * @param string $content The content.
				 */
				$apply_content_filters = apply_filters( 'woocommerce_gzd_apply_optional_content_filter_email_attachment', true, $content, $post );
				$plain_content         = htmlspecialchars_decode( get_post_meta( $post->ID, '_legal_text', true ) );
				$content               = $apply_content_filters ? apply_filters( 'the_content', $plain_content ) : $plain_content;
				$content               = str_replace( ']]>', ']]&gt;', $content );

				/**
				 * Hook that executes after retrieving legal page content from the optional
				 * meta field `_legal_text` that may be used to use a differing text as legal attachment.
				 *
				 * @param WP_Post $post
				 *
				 * @since 3.12.0
				 */
				do_action( 'woocommerce_gzd_before_get_email_meta_plain_content', $post );
			}
		}

		return apply_filters( 'woocommerce_gzd_email_plain_content', $content );
	}

	public function enable_string_attachment_support( $mail_args, $email ) {
		if ( isset( $mail_args[4] ) && is_array( $mail_args[4] ) ) {
			$string_attachments = array();

			foreach ( $mail_args[4] as $key => $attachment ) {
				if ( is_array( $attachment ) && isset( $attachment['filename'], $attachment['content'] ) ) {
					$string_attachments[] = $attachment;

					unset( $mail_args[4][ $key ] );
				}
			}

			if ( ! empty( $string_attachments ) ) {
				add_filter(
					'phpmailer_init',
					function ( $phpmailer ) use ( $string_attachments, $email ) {
						foreach ( $string_attachments as $attachment ) {
							$attachment = wp_parse_args(
								$attachment,
								array(
									'filename' => '',
									'content'  => '',
									'type'     => '',
								)
							);

							try {
								$phpmailer->addStringAttachment( $attachment['content'], $attachment['filename'], 'base64', $attachment['type'] );
							} catch ( \Exception $ex ) {
								if ( ! apply_filters( 'woocommerce_email_log_enabled', true, $email->id, $email ) ) {
									return;
								}

								$recipient = '' === $email->get_recipient() ? 'guest' : $email->get_recipient();

								if ( ! empty( $recipient ) ) {
									$labels = array_map(
										function ( string $email ): string {
											$user = get_user_by( 'email', trim( $email ) );
											return $user instanceof WP_User ? $user->user_login : 'guest';
										},
										explode( ',', $recipient )
									);

									$recipient = implode( ', ', $labels );
								}

								$context = array(
									'source'     => 'transactional-emails',
									'email_type' => $email->id,
									'status'     => 'failed',
									'recipient'  => $recipient,
								);

								wc_get_logger()->log( WC_Log_Levels::NOTICE, sprintf( 'Error while adding string attachment %s to %s: %s', esc_html( $attachment['filename'] ), esc_html( $email->id ), wp_kses_post( $ex->getMessage() ) ), $context );
							}
						}

						remove_all_filters( 'phpmailer_init', 9191 );
					},
					9191
				);

				add_action(
					'woocommerce_email_sent',
					function () {
						remove_all_filters( 'phpmailer_init', 9191 );
					}
				);
			}
		}

		return $mail_args;
	}

	/**
	 * @param WC_Order|\Vendidero\Shiptastic\Shipment $object_in_email
	 *
	 * @return array
	 */
	protected function get_email_product_ids( $object_in_email ) {
		$product_ids = array();

		if ( is_a( $object_in_email, 'WC_Order' ) ) {
			foreach ( $object_in_email->get_items( 'line_item' ) as $item ) {
				$product_ids[] = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			}
		} elseif ( is_a( $object_in_email, '\Vendidero\Shiptastic\Shipment' ) ) {
			foreach ( $object_in_email->get_items() as $item ) {
				$product_ids[] = $item->get_product_id();
			}
		}

		return $product_ids;
	}

	public function build_attachments( $attachments, $mail_id, $object_in_email = false ) {
		$warranty_email_ids  = array_filter( (array) get_option( 'woocommerce_gzd_mail_attach_warranties', array( 'customer_processing_order' ) ) );
		$guarantee_email_ids = array_filter( (array) get_option( 'woocommerce_gzd_mail_attach_eu_guarantees', array( 'customer_processing_order' ) ) );

		if ( $object_in_email ) {
			$product_ids = array();

			if ( in_array( $mail_id, $warranty_email_ids, true ) || in_array( $mail_id, $guarantee_email_ids, true ) ) {
				$product_ids = $this->get_email_product_ids( $object_in_email );
			}

			if ( in_array( $mail_id, $warranty_email_ids, true ) && ! empty( $product_ids ) ) {
				$product_ids = apply_filters( 'woocommerce_gzd_product_warranties_email_product_ids', $product_ids, $object_in_email, $mail_id );
				$product_ids = array_filter( array_unique( $product_ids ) );

				if ( ! empty( $product_ids ) ) {
					foreach ( $product_ids as $product_id ) {
						if ( $gzd_product = wc_gzd_get_gzd_product( $product_id ) ) {
							if ( $gzd_product->has_warranty() ) {
								if ( ! in_array( $gzd_product->get_warranty_file(), $attachments, true ) ) {
									$attachments[] = $gzd_product->get_warranty_file();
								}
							}
						}
					}
				}
			}

			if ( in_array( $mail_id, $guarantee_email_ids, true ) && ! empty( $product_ids ) ) {
				$product_ids             = apply_filters( 'woocommerce_gzd_product_eu_guarantees_email_product_ids', $product_ids, $object_in_email, $mail_id );
				$product_ids             = array_filter( array_unique( $product_ids ) );
				$include_legal_guarantee = false;

				if ( ! empty( $product_ids ) ) {
					foreach ( $product_ids as $product_id ) {
						if ( $gzd_product = wc_gzd_get_gzd_product( $product_id ) ) {
							if ( $gzd_product->has_garan_label() ) {
								$attachment = $gzd_product->get_garan_label_attachment( 'full' );

								if ( $attachment ) {
									$attachments[] = $attachment;
								}
							}

							if ( $gzd_product->needs_legal_guarantee() ) {
								$include_legal_guarantee = true;
							}
						}
					}
				}

				if ( is_a( $object_in_email, '\Automattic\WooCommerce\Internal\Admin\EmailPreview\PreviewOrder' ) && wc_gzd_is_legal_guarantee_enabled() ) {
					$include_legal_guarantee = true;
				}

				if ( apply_filters( 'woocommerce_gzd_attach_legal_guarantee_to_email', $include_legal_guarantee, $mail_id, $object_in_email ) ) {
					if ( $path = wc_gzd_get_legal_guarantee_pdf_path( apply_filters( 'woocommerce_gzd_legal_guarantee_email_attachment_lang', '', $mail_id, $object_in_email ) ) ) {
						$attachments[] = $path;
					}
				}
			}
		}

		return $attachments;
	}

	public function register_custom_email_actions( $actions ) {
		$actions = array_merge(
			$actions,
			array(
				'woocommerce_order_status_pending_to_cancelled',
			)
		);

		return $actions;
	}

	public function prevent_html_url_auto_link( $url ) {
		$url = str_replace( array( '.', ':', 'http' ), array( '<span>.</span>', '<span>:</span>', 'ht<span>tp</span>' ), $url );

		return $url;
	}

	public function reset_email_instance( $text ) {
		$this->current_email_instance = false;

		do_action( 'woocommerce_gzd_reset_email_instance', $this );

		return $text;
	}

	/**
	 * On including a template (e.g. emails/customer-processing-order.php)
	 * Woo adds arguments to the template. In this method we do check whether the arguments
	 * contain an email (which indicates that an email template is included and send). We will then
	 * set the global email instance to the included email instance and use that to determine whether to add certain
	 * legal texts to it or not.
	 *
	 * @param $template
	 * @param $template_name
	 * @param $args
	 *
	 * @return mixed
	 */
	public function maybe_set_current_email_instance( $template, $template_name, $args ) {
		if ( is_array( $args ) && isset( $args['email'] ) && is_a( $args['email'], 'WC_Email' ) ) {
			$this->current_email_instance = $args['email'];
		}

		return $template;
	}

	/**
	 * Returns the current email instance (if available).
	 *
	 * @return bool|WC_Email
	 */
	public function get_current_email_instance() {
		/**
		 * Filters the current email instance (e.g. while sending an email) determined by Germanized.
		 * This instance is being used to check whether to attach legal texts to this email or not.
		 *
		 * @param bool|WC_Email $email The current email instance.
		 * @param WC_GZD_Emails $email_helper The email helper instance.
		 *
		 * @since 3.2.2
		 */
		return apply_filters( 'woocommerce_gzd_current_email_instance', $this->current_email_instance, $this );
	}

	/**
	 * Add BCC headers depending on the current email template.
	 * Make the last parameter option to potentially support Woo < 3.9.
	 *
	 * @param $headers
	 * @param $id
	 * @param $object_in_email
	 * @param null $email
	 *
	 * @return string
	 */
	public function add_bcc_email_headers( $headers, $id, $object_in_email, $email = null ) {
		if ( $email && is_a( $email, 'WC_Email' ) ) {
			$recipients = $email->get_option( 'bcc' );

			if ( $recipients && ! empty( $recipients ) ) {
				$recipients = array_map( 'trim', explode( ',', $recipients ) );
				$recipients = array_filter( $recipients, 'is_email' );

				if ( ! empty( $recipients ) ) {
					$headers .= 'Bcc: ' . trim( implode( ',', $recipients ) ) . "\r\n";
				}
			}
		}

		return $headers;
	}

	public function init_bcc_field( $mailer ) {
		$mails = $mailer->get_emails();

		foreach ( $mails as $mail ) {
			if ( $mail && isset( $mail->form_fields ) ) {
				$mail->form_fields['bcc'] = array(
					'title'       => __( 'BCC recipients', 'woocommerce-germanized' ),
					'type'        => 'text',
					'description' => __( 'Enter blind-copy recipients (comma separated) for this email.', 'woocommerce-germanized' ),
					'placeholder' => '',
					'default'     => '',
				);
			}
		}
	}

	public function pay_for_order_request_needs_confirmation( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return false;
		}

		$needs_confirmation = true;

		/**
		 * If the order has been created by the customer (e.g. via checkout) or new order notification has been sent disable another order confirmation.
		 */
		if ( 'checkout' === $order->get_created_via() || $order->get_meta( '_new_order_email_sent' ) ) {
			$needs_confirmation = false;
		}

		/**
		 * Filter to decide whether a pay for order request needs email confirmation or not.
		 *
		 * @param boolean  $needs_confirmation Needs confirmation or not.
		 * @param WC_Order $order The order instance
		 *
		 * @since 3.5.3
		 */
		return apply_filters( 'woocommerce_gzd_pay_for_order_request_needs_confirmation', $needs_confirmation, $order );
	}

	/**
	 * @param WC_Order $order
	 */
	public function disable_pay_order_confirmation( $order ) {
		/**
		 * If the order has been created by the customer (e.g. via checkout) disable another order confirmation.
		 */
		if ( ! $this->pay_for_order_request_needs_confirmation( $order ) ) {
			remove_filter( 'woocommerce_payment_successful_result', array( $this, 'send_order_confirmation_mails' ), 0 );
			remove_filter( 'woocommerce_checkout_no_payment_needed_redirect', array( $this, 'send_order_confirmation_mails' ), 0 );
		}
	}

	public function save_confirmation_text_option() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( isset( $_POST['woocommerce_gzd_email_order_confirmation_text'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_option( 'woocommerce_gzd_email_order_confirmation_text', wp_kses_post( trim( wp_unslash( $_POST['woocommerce_gzd_email_order_confirmation_text'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
	}

	public function confirmation_text_option( $email ) {
		if ( 'customer_processing_order' === $email->id ) {

			/**
			 * Filter order confirmation text option field.
			 *
			 * @param array $args Text option arguments.
			 *
			 * @since 1.0.0
			 *
			 */
			$args = apply_filters(
				'woocommerce_gzd_admin_email_order_confirmation_text_option',
				array(
					'id'                => 'woocommerce_gzd_email_order_confirmation_text',
					'label'             => __( 'Confirmation text', 'woocommerce-germanized' ),
					'placeholder'       => __( 'Your order has been received and is now being processed. Your order details are shown below for your reference:', 'woocommerce-germanized' ),
					'desc'              => __( 'This text will be inserted within the order confirmation email. Use {order_number}, {site_title} or {order_date} as placeholder.', 'woocommerce-germanized' ),
					'custom_attributes' => array(),
					'value'             => get_option( 'woocommerce_gzd_email_order_confirmation_text' ),
				)
			);

			include_once WC_GERMANIZED_ABSPATH . 'includes/admin/views/html-admin-email-text-option.php';
		}
	}

	public function register_order_confirmation_email_action( $actions ) {
		$actions[] = 'woocommerce_gzd_order_confirmation';

		return $actions;
	}

	public function cleanup_gettext_email_filter() {
		remove_filter( 'gettext', array( $this, 'replace_processing_email_text' ), 9999 );
		remove_action( 'woocommerce_email_order_details', array( $this, 'print_processing_email_text' ), -1000 );

		remove_filter( 'gettext', array( $this, 'replace_title_email_text' ), 9999 );
	}

	public function maybe_set_gettext_email_filter( $template_name, $template_path, $located, $args ) {
		if ( 'emails/customer-processing-order.php' === $template_name || 'emails/plain/customer-processing-order.php' === $template_name ) {
			if ( isset( $args['order'] ) && is_a( $args['order'], 'WC_Order' ) ) {
				$this->current_order_instance = $args['order'];

				// Prevent the original text from showing with a gettext filter
				add_filter( 'gettext', array( $this, 'replace_processing_email_text' ), 9999, 3 );

				// Prepend the custom processing text (to allow formatting) to the woocommerce_email_order_details hook before all other output
				add_action( 'woocommerce_email_order_details', array( $this, 'print_processing_email_text' ), -1000, 1 );
			}
		}

		/**
		 * By hooking into this filter you might prevent Germanized from replacing titles (e.g. Dear Dennis)
		 * in WooCommerce email templates.
		 *
		 * ```php
		 * add_filter( 'woocommerce_gzd_replace_email_titles', '__return_false', 10 );
		 * ```
		 *
		 * @param bool $disable Whether to disable email title replacement or not.
		 *
		 * @since 3.0.0
		 */
		if ( strpos( $template_name, 'emails/' ) !== false && isset( $args['order'] ) && is_a( $args['order'], 'WC_Order' ) && get_option( 'woocommerce_gzd_email_title_text' ) && apply_filters( 'woocommerce_gzd_replace_email_titles', true, $args, $template_name ) ) {
			$this->current_order_instance = $args['order'];

			add_filter( 'gettext', array( $this, 'replace_title_email_text' ), 9999, 3 );
			add_filter( 'gettext_with_context', array( $this, 'replace_title_email_text_with_context' ), 9999, 4 );
		}
	}

	public function get_email_button_template() {
		return version_compare( \Vendidero\Germanized\PluginsHelper::get_plugin_version( 'woocommerce' ), '11.0', '>=' ) ? 'emails/email-button.php' : 'emails/email-button-legacy.php';
	}

	public function print_processing_email_text( $order ) {
		$email_improvements_enabled = \Vendidero\Germanized\Package::has_email_improvements_enabled();
		$processing_text            = $this->get_processing_email_text( $order );

		if ( ! $processing_text ) {
			return;
		}

		/**
		 * In case email improvements are enabled, Woo adds a separate div to the summary of the email.
		 * In this case, empty p-tags (leftovers of the gettext strings that Germanized removes) cause additional spacing.
		 */
		if ( $email_improvements_enabled ) {
			echo '<div style="margin-top: -32px;">';
		}

		echo wp_kses_post( wpautop( wptexturize( $processing_text ) ) );

		if ( $email_improvements_enabled ) {
			echo '</div>';
		}
	}

	public function replace_processing_email_text( $translated, $original, $domain ) {
		if ( 'woocommerce' === $domain ) {
			$search = array(
				'Just to let you know &mdash; we\'ve received your order #%s, and it is now being processed:',
				'Just to let you know &mdash; we’ve received your order, and it is now being processed.',
				'Here’s a reminder of what you’ve ordered:',
				'Just to let you know &mdash; your payment has been confirmed, and order #%s is now being processed:',
				'Your order has been received and is now being processed. Your order details are shown below for your reference:',
			);

			if ( in_array( $original, $search, true ) ) {
				return '';
			}
		}

		return $translated;
	}

	public function replace_title_email_text_with_context( $translated, $original, $context, $domain ) {
		return $this->replace_title_email_text( $translated, $original, $domain );
	}

	protected function esc_gettext_str( $str ) {
		return str_replace( '%', '%%', $str );
	}

	public function replace_title_email_text( $translated, $original, $domain ) {
		/**
		 * Filters whether to replace the email title for a given textdomain.
		 * By default, only email titles from the Woo core are replaced.
		 *
		 * @param bool $enable Whether to enable searching or not.
		 * @param string $domain The textdomain.
		 *
		 * @since 3.12.3
		 */
		if ( apply_filters( 'woocommerce_gzd_replace_email_title_for_textdomain', ( 'woocommerce' === $domain || 'woocommerce-germanized' === $domain ), $domain ) ) {
			/**
			 * Filters which string to replace with the actual email title.
			 *
			 * @param string $search The search phrase to be replaced.
			 * @param string $domain The textdomain.
			 *
			 * @since 3.12.3
			 */
			if ( apply_filters( 'woocommerce_gzd_email_title_search_for', 'Hi %s,', $domain ) === $original ) {
				if ( is_a( $this->current_order_instance, 'WC_Order' ) ) {
					$order         = $this->current_order_instance;
					$title_text    = get_option( 'woocommerce_gzd_email_title_text' );
					$title_options = array(
						'{first_name}' => $this->esc_gettext_str( $order->get_billing_first_name() ),
						'{last_name}'  => $this->esc_gettext_str( $order->get_billing_last_name() ),
						'{title}'      => $this->esc_gettext_str( wc_gzd_get_order_customer_title( $order, 'billing' ) ),
					);

					$title_text = str_replace( array_keys( $title_options ), array_values( $title_options ), $title_text );

					/**
					 * Filter the email title option used to address the customer in emails.
					 *
					 * @param string $title The title.
					 * @param WC_Order $order The order object.
					 *
					 * @since 2.0.0
					 */
					return apply_filters( 'woocommerce_gzd_email_title', esc_html( $title_text ), $order );
				}
			}
		}

		return $translated;
	}

	protected function get_processing_email_text( $order_id ) {
		$order = is_numeric( $order_id ) ? wc_get_order( $order_id ) : $order_id;

		/**
		 * Filters the plain order confirmation email text.
		 *
		 * @param string $text The plain text.
		 *
		 * @since 1.0.0
		 *
		 */
		$plain = apply_filters( 'woocommerce_gzd_order_confirmation_email_plain_text', get_option( 'woocommerce_gzd_email_order_confirmation_text' ) );

		if ( ! $plain || '' === $plain ) {
			/**
			 * Filter the fallback order confirmation email text.
			 *
			 * @param string $text The default text.
			 *
			 * @since 1.0.0
			 *
			 */
			$plain = apply_filters( 'woocommerce_gzd_order_confirmation_email_default_text', __( 'Your order has been received and is now being processed. Your order details are shown below for your reference.', 'woocommerce-germanized' ) );
		}

		$placeholders = array(
			'{site_title}'   => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
			'{order_number}' => $order->get_order_number(),
			'{order_date}'   => wc_gzd_get_order_date( $order ),
		);

		$plain = str_replace( array_keys( $placeholders ), array_values( $placeholders ), $plain );

		/**
		 * Filter the order confirmation introduction text.
		 *
		 * @param string $plain The text.
		 * @param WC_Order $order The order object.
		 *
		 * @since 1.0.0
		 *
		 */
		return apply_filters( 'woocommerce_gzd_order_confirmation_email_text', $plain, $order );
	}

	public function maybe_set_gettext_username_filter( $template_name, $template_path, $located, $args ) {

		$templates = array(
			'emails/customer-reset-password.php'       => 'maybe_hide_username_password_reset',
			'emails/plain/customer-reset-password.php' => 'maybe_hide_username_password_reset',
		);

		// If the password is generated automatically and sent by email, hide the username
		if ( 'yes' === get_option( 'woocommerce_registration_generate_password' ) ) {
			$templates = array_merge(
				$templates,
				array(
					'emails/customer-new-account.php' => 'maybe_hide_username_new_account',
					'emails/plain/customer-new-account.php' => 'maybe_hide_username_new_account',
				)
			);
		}

		if ( isset( $templates[ $template_name ] ) ) {
			add_filter( 'gettext', array( $this, $templates[ $template_name ] ), 10, 3 );
		}
	}

	public function maybe_hide_username_password_reset( $translated, $original, $domain ) {
		if ( 'woocommerce' === $domain ) {
			if ( 'Someone requested that the password be reset for the following account:' === $original ) {
				return __( 'Someone requested a password reset for your account.', 'woocommerce-germanized' );
			} elseif ( 'Username: %s' === $original ) {
				remove_filter( 'gettext', array( $this, 'maybe_hide_username_password_reset' ), 10 );

				return '';
			}
		}

		return $translated;
	}

	public function maybe_hide_username_new_account( $translated, $original, $domain ) {
		if ( 'woocommerce' === $domain && 'Thanks for creating an account on %s. Your username is <strong>%s</strong>' === $original ) {
			remove_filter( 'gettext', array( $this, 'maybe_hide_username_new_account' ), 10 );

			return __( 'Thanks for creating an account on %s.', 'woocommerce-germanized' );
		}

		return $translated;
	}

	public function check_for_partial_refund_mail( $result, $mail_id, $tpl ) {
		if ( 'customer_partially_refunded_order' === $mail_id && 'customer_refunded_order' === $tpl ) {
			return true;
		}

		return $result;
	}

	private function set_mailer( $mailer = null ) {
		if ( $mailer ) {
			$this->mailer = $mailer;
		} else {
			$this->mailer = WC()->mailer();
		}
	}

	private function set_footer_attachments() {
		// Order attachments
		$attachment_order         = wc_gzd_get_email_attachment_order( true );
		$this->footer_attachments = array();

		foreach ( $attachment_order as $key => $order ) {
			$this->footer_attachments[ 'woocommerce_gzd_mail_attach_' . $key ] = $key;
		}
	}

	public function admin_hooks() {
		add_action( 'woocommerce_email_settings_after', array( $this, 'confirmation_text_option' ), 10, 1 );
		add_action(
			'woocommerce_update_options_email_customer_processing_order',
			array(
				$this,
				'save_confirmation_text_option',
			)
		);
	}

	public function send_manual_order_confirmation( $order_id ) {
		if ( ! wc_gzd_send_instant_order_confirmation( $order_id ) ) {
			return;
		}

		if ( $order = wc_get_order( $order_id ) ) {
			if ( 'admin' === $order->get_created_via() && apply_filters( 'woocommerce_gzd_send_order_confirmation_for_manual_order', true, $order_id ) ) {
				$this->confirm_order( $order );
			} elseif ( 'rest-api' === $order->get_created_via() && apply_filters( 'woocommerce_gzd_send_order_confirmation_for_rest_api_orders', true, $order_id ) ) {
				$this->confirm_order( $order );
			} elseif ( apply_filters( 'woocommerce_gzd_send_order_confirmation_as_fallback', false, $order ) ) {
				$this->confirm_order( $order );
			}
		}
	}

	public function email_hooks( $mailer ) {
		$this->set_mailer( $mailer );

		/**
		 * Use 5 as a priority to hook before global WooCommerce email footer (10)
		 */
		add_action( 'woocommerce_email_footer', array( $this, 'add_template_footers' ), 5 );

		/**
		 * The plain email templates do only include a filter to display a footer text
		 */
		add_filter( 'woocommerce_email_footer_text', array( $this, 'email_footer_plain' ), 0 );
		add_filter( 'woocommerce_email_styles', array( $this, 'styles' ) );

		add_action( 'woocommerce_email_order_meta', array( $this, 'small_business_notice' ), 1 );

		$mails = $this->mailer->get_emails();

		if ( ! empty( $mails ) ) {
			foreach ( $mails as $mail ) {
				add_action(
					'woocommerce_germanized_email_footer_' . $mail->id,
					array(
						$this,
						'hook_mail_footer',
					),
					10,
					1
				);
			}
		}

		// Set email filters
		add_action( 'woocommerce_email_order_details', array( $this, 'set_order_email_filters' ), 5, 4 );

		// Remove them after total has been displayed
		add_action( 'woocommerce_email_after_order_table', array( $this, 'remove_order_email_filters' ), 10 );

		// Pay now button
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_pay_now_button' ), 0, 1 );

		// Email notices right beneath order table
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email_notices' ), 5, 3 );
	}

	/**
	 * @param WC_Order $order
	 *
	 * @return void
	 */
	public function maybe_prevent_confirmation_email_sending( $order ) {
		if ( wc_gzd_send_instant_order_confirmation( $order ) ) {
			$this->prevent_confirmation_email_sending();
		}
	}

	/**
	 * @param integer $order_id
	 *
	 * @return void
	 */
	public function maybe_restore_confirmation_email_sending( $order_id, $from, $to, $order ) {
		if ( wc_gzd_send_instant_order_confirmation( $order ) ) {
			$this->restore_confirmation_email_sending();
		}
	}

	/**
	 * Add small business global Email Footer
	 */
	public function small_business_notice() {
		if ( wc_gzd_is_small_business() ) {
			wc_get_template( 'global/small-business-info.php' );
		}
	}

	public function get_gateways_disabling_paid_for_order_mail() {
		/**
		 * Filters disabled gateway for the paid for order notification.
		 * By adjusting the filter you may deactivate the paid for order notification for certain gateways.
		 *
		 * @param array $gateways Array of gateway ids.
		 *
		 * @since 1.0.0
		 *
		 */
		return apply_filters( 'woocommerce_gzd_disable_gateways_paid_order_email', array( 'cod', 'invoice' ) );
	}

	/**
	 * Tweak to prevent Woo from sending confirmation emails for queued email tasks.
	 * We are using this filter to allow late-checking whether the instant order confirmation is enabled
	 * for this order.
	 *
	 * @param boolean $send
	 * @param $filter
	 * @param $args
	 *
	 * @return boolean
	 */
	public function maybe_prevent_queued_confirmation_email_sending( $send, $filter, $args ) {
		if ( isset( $args[0] ) && is_numeric( $args[0] ) ) {
			if ( $order = wc_get_order( absint( $args[0] ) ) ) {
				if ( is_a( $order, 'WC_Order' ) && wc_gzd_send_instant_order_confirmation( $order ) ) {
					$this->prevent_confirmation_email_sending();
				}
			}
		}

		return $send;
	}

	/**
	 * @param boolean $enable_mail
	 * @param WC_Order $order
	 *
	 * @return boolean
	 */
	public function maybe_disable_order_paid_email( $enable_mail, $order ) {
		if ( is_callable( array( $order, 'get_payment_method' ) ) ) {
			$method               = $order->get_payment_method();
			$disable_for_gateways = $this->get_gateways_disabling_paid_for_order_mail();
			$disable_notification = ( in_array( $method, $disable_for_gateways, true ) || $order->get_total() <= 0 ) ? true : false;
			$is_manual_request    = doing_action( 'woocommerce_order_action_paid_for_order_notification' );

			/**
			 * Filter to adjust whether to disable the paid for order notification based on order data.
			 *
			 * @param bool    $disable Whether to disable notification or not.
			 * @param integer $order_id The order id.
			 *
			 * @since 3.2.3
			 */
			if ( apply_filters( 'woocommerce_gzd_disable_paid_for_order_notification', $disable_notification && ! $is_manual_request, $order->get_id() ) ) {
				$enable_mail = false;
			}
		}

		return $enable_mail;
	}

	public function maybe_disable_order_paid_email_notification_queued( $send, $filter, $args ) {
		wc_deprecated_function( __METHOD__, '3.15.2' );

		return $send;
	}

	public function maybe_disable_order_paid_email_notification( $order_id, $order = false ) {
		wc_deprecated_function( __METHOD__, '3.15.2' );

		return $order_id;
	}

	public function set_woocommerce_template_dir( $dir, $template ) {
		if ( file_exists( WC_germanized()->plugin_path() . '/templates/' . $template ) ) {
			return 'woocommerce-germanized';
		}

		return $dir;
	}

	private function get_confirmation_email_transaction_statuses() {
		return array(
			'woocommerce_order_status_pending_to_processing',
			'woocommerce_order_status_pending_to_completed',
			'woocommerce_order_status_pending_to_on-hold',
			'woocommerce_order_status_on-hold_to_processing',
			'woocommerce_order_status_failed_to_processing',
			'woocommerce_order_status_cancelled_to_processing',
			'woocommerce_order_status_cancelled_to_on-hold',
			'woocommerce_order_status_failed_to_on-hold',
		);
	}

	public function prevent_confirmation_email_sending() {
		foreach ( $this->get_confirmation_email_transaction_statuses() as $status ) {
			remove_action(
				$status . '_notification',
				array(
					$this->get_email_instance_by_id( 'customer_processing_order' ),
					'trigger',
				)
			);

			remove_action(
				$status . '_notification',
				array(
					$this->get_email_instance_by_id( 'new_order' ),
					'trigger',
				)
			);

			if ( $this->get_email_instance_by_id( 'customer_on_hold_order' ) ) {
				remove_action(
					$status . '_notification',
					array(
						$this->get_email_instance_by_id( 'customer_on_hold_order' ),
						'trigger',
					)
				);
			}
		}
	}

	public function restore_confirmation_email_sending() {
		foreach ( array(
			'woocommerce_order_status_cancelled_to_processing',
			'woocommerce_order_status_failed_to_processing',
			'woocommerce_order_status_on-hold_to_processing',
			'woocommerce_order_status_pending_to_processing',
		) as $status ) {
			if ( ! has_action( $status . '_notification', array( $this->get_email_instance_by_id( 'customer_processing_order' ), 'trigger' ) ) ) {
				add_action(
					$status . '_notification',
					array(
						$this->get_email_instance_by_id( 'customer_processing_order' ),
						'trigger',
					)
				);
			}
		}

		foreach ( array(
			'woocommerce_order_status_pending_to_on-hold',
			'woocommerce_order_status_failed_to_on-hold',
			'woocommerce_order_status_cancelled_to_on-hold',
		) as $status ) {
			if ( $this->get_email_instance_by_id( 'customer_on_hold_order' ) ) {
				if ( ! has_action( $status . '_notification', array( $this->get_email_instance_by_id( 'customer_on_hold_order' ), 'trigger' ) ) ) {
					add_action(
						$status . '_notification',
						array(
							$this->get_email_instance_by_id( 'customer_on_hold_order' ),
							'trigger',
						)
					);
				}
			}
		}

		foreach ( array(
			'woocommerce_order_status_pending_to_processing',
			'woocommerce_order_status_pending_to_completed',
			'woocommerce_order_status_pending_to_on-hold',
			'woocommerce_order_status_failed_to_processing',
			'woocommerce_order_status_failed_to_completed',
			'woocommerce_order_status_failed_to_on-hold',
			'woocommerce_order_status_cancelled_to_processing',
			'woocommerce_order_status_cancelled_to_completed',
			'woocommerce_order_status_cancelled_to_on-hold',
		) as $status ) {
			if ( ! has_action( $status . '_notification', array( $this->get_email_instance_by_id( 'new_order' ), 'trigger' ) ) ) {
				add_action(
					$status . '_notification',
					array(
						$this->get_email_instance_by_id( 'new_order' ),
						'trigger',
					)
				);
			}
		}
	}

	/**
	 * @param WC_Order $order
	 */
	public function confirm_order( $order ) {
		if ( ! is_object( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return;
		}

		/**
		 * Triggers after WooCommerce has processed the order via checkout and payment gateway has been processed.
		 *
		 * This hook may be used to find a uniform way to process orders after the payment method has been triggered.
		 *
		 * @param WC_Order $order The order object.
		 *
		 * @since 3.1.6
		 */
		do_action( 'woocommerce_gzd_checkout_order_before_confirmation', $order );

		/**
		 * Last chance to force disabling the order confirmation for a certain order object.
		 *
		 * @param bool $disable Whether to disable notification or not.
		 * @param WC_Order $order The order object.
		 *
		 * @since 1.0.0
		 */
		if ( ! apply_filters( 'woocommerce_germanized_send_instant_order_confirmation', wc_gzd_send_instant_order_confirmation( $order ), $order ) ) {
			return;
		}

		/**
		 * Trigger the order confirmation email.
		 *
		 * This action triggers the order confirmation email notification.
		 *
		 * @param WC_Order $order The order object.
		 *
		 * @since 1.9.10
		 */
		do_action( 'woocommerce_gzd_order_confirmation', $order, $order->get_id() );

		if ( get_option( 'woocommerce_gzd_checkout_stop_order_cancellation' ) === 'yes' && WC()->cart ) {

			/**
			 * Decide whether to clear the cart after sending the order confirmation email or not.
			 * By default the cart is not cleared to prevent compatibility issues with payment providers
			 * like Stripe or Klarna which depend on cart data.
			 *
			 * @param boolean  $clear Whether to clear cart or not.
			 * @param WC_Order $order_id The order.
			 *
			 * @since 3.1.2
			 */
			if ( apply_filters( 'woocommerce_gzd_clear_cart_after_order_confirmation', false, $order ) ) {
				WC()->cart->empty_cart();
			}
		}
	}

	/**
	 * Send order confirmation mail directly after order is being sent
	 *
	 * @param mixed $return
	 * @param mixed $order
	 */
	public function send_order_confirmation_mails( $result, $order ) {
		$this->confirm_order( $order );

		return $result;
	}

	/**
	 * Whether the (instant) order confirmation has already been sent to the customer for the current state of a certain order,
	 * e.g. during a previous (failed) payment attempt of the same order. In case the order has changed in the meantime
	 * (e.g. items or totals as the customer adjusted the cart between two payment attempts) a new confirmation is needed.
	 *
	 * @param WC_Order|int $order
	 *
	 * @return bool
	 */
	public function order_confirmation_has_been_sent( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order ) {
			return false;
		}

		$sent_hash = $order->get_meta( '_gzd_order_confirmation_sent' );

		return ! empty( $sent_hash ) && hash_equals( (string) $sent_hash, $this->get_order_confirmation_hash( $order ) );
	}

	/**
	 * Builds a hash of the order data which is relevant for the order confirmation, e.g. items, quantities and totals.
	 * Item ids are not included as WooCommerce recreates the items in case the cart changes between two payment attempts.
	 *
	 * @param WC_Order $order
	 *
	 * @return string
	 */
	public function get_order_confirmation_hash( $order ) {
		$data = array(
			'currency'       => $order->get_currency(),
			'total'          => wc_format_decimal( $order->get_total() ),
			'total_tax'      => wc_format_decimal( $order->get_total_tax() ),
			'discount_total' => wc_format_decimal( $order->get_discount_total() ),
			'shipping_total' => wc_format_decimal( $order->get_shipping_total() ),
			'billing'        => $order->get_address( 'billing' ),
			'shipping'       => $order->get_address( 'shipping' ),
			'items'          => array(),
		);

		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee', 'coupon' ) ) as $item ) {
			$item_data = array(
				'type'      => $item->get_type(),
				'name'      => $item->get_name(),
				'quantity'  => $item->get_quantity(),
				'total'     => is_callable( array( $item, 'get_total' ) ) ? wc_format_decimal( $item->get_total() ) : '',
				'total_tax' => is_callable( array( $item, 'get_total_tax' ) ) ? wc_format_decimal( $item->get_total_tax() ) : '',
			);

			if ( is_a( $item, 'WC_Order_Item_Product' ) ) {
				$item_data['product_id']   = $item->get_product_id();
				$item_data['variation_id'] = $item->get_variation_id();
			} elseif ( is_a( $item, 'WC_Order_Item_Shipping' ) ) {
				$item_data['method_id'] = $item->get_method_id();
			} elseif ( is_a( $item, 'WC_Order_Item_Coupon' ) ) {
				$item_data['code'] = $item->get_code();
			}

			$data['items'][] = $item_data;
		}

		/**
		 * Filter the order data used to detect whether the order has changed since the order confirmation has been sent.
		 *
		 * @param array    $data The order data.
		 * @param WC_Order $order The order instance.
		 *
		 * @since 4.2.3
		 */
		$data = apply_filters( 'woocommerce_gzd_order_confirmation_hash_data', $data, $order );

		return md5( wp_json_encode( $data ) );
	}

	/**
	 * @param WC_Order|int $order
	 */
	protected function mark_order_confirmation_as_sent( $order ) {
		/**
		 * Reload the order to make sure changes made while sending the email are not being overridden.
		 */
		$order = wc_get_order( is_a( $order, 'WC_Order' ) ? $order->get_id() : $order );

		if ( $order ) {
			$order->update_meta_data( '_gzd_order_confirmation_sent', $this->get_order_confirmation_hash( $order ) );
			$order->save();
		}
	}

	public function trigger_order_confirmation_emails( $order, $order_id ) {
		/**
		 * Woo >= 10.8.1 uses the Woo Action Scheduler to schedule transactional emails (if feature is enabled).
		 * The action scheduler does not support passing Objects, e.g. WC_Order to the notification.
		 */
		if ( is_a( $order, 'WC_Order' ) ) {
			$order_id = $order->get_id();
		}

		/**
		 * Before order confirmation emails.
		 *
		 * Fires before the order confirmation emails are being triggered (admin and user).
		 *
		 * @param integer $order_id The order id.
		 *
		 * @since 1.0.0
		 */
		do_action( 'woocommerce_germanized_before_order_confirmation', $order_id );

		/**
		 * Filters whether the order confirmation email has already been sent or not.
		 *
		 * @param bool $sent Whether the email has been sent or not.
		 * @param int $order_id The order id.
		 *
		 * @since 1.0.0
		 */
		if ( apply_filters( 'woocommerce_germanized_order_email_customer_confirmation_sent', $this->order_confirmation_has_been_sent( $order_id ), $order_id ) === false && $processing = $this->get_email_instance_by_id( 'customer_processing_order' ) ) {
			$processing->trigger( $order_id );

			if ( $processing->is_enabled() ) {
				$this->mark_order_confirmation_as_sent( $order_id );
			}
		}

		/**
		 * Filters whether the order confirmation admin email has already been sent or not.
		 *
		 * @param bool $sent Whether the email has been sent or not.
		 * @param int $order_id The order id.
		 *
		 * @since 1.0.0
		 */
		if ( apply_filters( 'woocommerce_germanized_order_email_admin_confirmation_sent', false, $order_id ) === false && $new_order = $this->get_email_instance_by_id( 'new_order' ) ) {
			$new_order->trigger( $order_id );
		}

		/**
		 * After order confirmation emails.
		 *
		 * Fires after the order confirmation emails are being triggered (admin and user).
		 *
		 * @param integer $order_id The order id.
		 *
		 * @since 1.0.0
		 *
		 */
		do_action( 'woocommerce_germanized_order_confirmation_sent', $order_id );
	}

	/**
	 * @param WC_Order $order
	 * @param $sent_to_admin
	 * @param $plain_text
	 */
	public function email_notices( $order, $sent_to_admin, $plain_text ) {
		$type = $this->get_current_email_object();

		if ( $type ) {
			$checkbox_manager = WC_GZD_Legal_Checkbox_Manager::instance();
			$checkbox_manager->show_conditionally_order( $order, 'checkout' );

			// Check if order contains digital products
			$items = $order->get_items();

			$is_downloadable       = false;
			$is_service            = false;
			$is_differential_taxed = false;

			if ( ! empty( $items ) ) {
				foreach ( $items as $item ) {
					$_product = $item->get_product();

					if ( ! $_product ) {
						continue;
					}

					if ( wc_gzd_is_revocation_exempt( $_product, 'digital', $item ) || apply_filters( 'woocommerce_gzd_product_is_revocation_exception', false, $_product, 'digital', $item ) ) {
						$is_downloadable = true;
					}

					if ( wc_gzd_is_revocation_exempt( $_product, 'service', $item ) || apply_filters( 'woocommerce_gzd_product_is_revocation_exception', false, $_product, 'service', $item ) ) {
						$is_service = true;
					}

					if ( wc_gzd_get_gzd_product( $_product )->is_differential_taxed() ) {
						$is_differential_taxed = true;
					}
				}
			}

			if ( get_option( 'woocommerce_gzd_differential_taxation_checkout_notices' ) === 'yes' && $is_differential_taxed && apply_filters( 'woocommerce_gzd_show_differential_taxation_in_emails', true, $type ) ) {
				$mark = wc_gzd_get_differential_taxation_mark();
				/**
				 * Filters the differential taxation notice text for emails.
				 *
				 * @param string $html The notice output.
				 *
				 * @since 1.5.0
				 */
				$notice = apply_filters( 'woocommerce_gzd_differential_taxation_notice_text_email', $mark . wc_gzd_get_differential_taxation_notice_text() );

				echo '<div class="gzd-differential-taxation-notice-email">' . wp_kses_post( wpautop( $notice ) ) . '</div>';
			}

			if ( $this->is_order_confirmation_email( $type->id ) ) {
				if ( $is_downloadable && wc_gzd_order_has_revocation_exempt_consent( $order, 'download' ) && $text = wc_gzd_get_legal_text_digital_email_notice() ) {
					/**
					 * Filters the order confirmation digital notice text.
					 *
					 * @param string $html The notice HTML.
					 * @param WC_Order $order The order object.
					 *
					 * @since 1.0.0
					 */
					echo wp_kses_post( apply_filters( 'woocommerce_gzd_order_confirmation_digital_notice', '<div class="gzd-digital-notice-text">' . wpautop( $text ) . '</div>', $order ) );
				}

				if ( $is_service && wc_gzd_order_has_revocation_exempt_consent( $order, 'service' ) && $text = wc_gzd_get_legal_text_service_email_notice() ) {
					/**
					 * Filters the order confirmation service notice text.
					 *
					 * @param string $html The notice HTML.
					 * @param WC_Order $order The order object.
					 *
					 * @since 1.0.0
					 */
					echo wp_kses_post( apply_filters( 'woocommerce_gzd_order_confirmation_service_notice', '<div class="gzd-service-notice-text">' . wpautop( $text ) . '</div>', $order ) );
				}
			}

			foreach ( $checkbox_manager->get_checkboxes( array( 'has_confirmation' => true ) ) as $checkbox ) {
				/**
				 * Digital + service checkbox have separate treatments, see above.
				 */
				if ( in_array( $checkbox->get_id(), array( 'download', 'service' ), true ) ) {
					continue;
				}

				if ( $checkbox->is_enabled() && $checkbox_manager->is_checked( $checkbox->get_id(), $order ) ) {
					$confirmation_text = $checkbox->get_confirmation();
					$attach_to_email   = apply_filters( "woocommerce_gzd_checkbox_{$checkbox->get_id()}_email_confirmation_enable", $this->is_order_confirmation_email( $type->id ), $type, $checkbox );

					if ( ! empty( $confirmation_text ) && $attach_to_email ) {
						/**
						 * Filters the checkbox email confirmation text.
						 *
						 * @param string $html The notice HTML.
						 * @param WC_Order $order The order object.
						 * @param WC_GZD_Legal_Checkbox $checkbox The legal checkbox object.
						 *
						 * @since 4.1.0
						 */
						echo wp_kses_post( apply_filters( "woocommerce_gzd_checkbox_{$checkbox->get_id()}_email_confirmation_notice", '<div class="gzd-checkbox-email-confirmation gzd-' . esc_attr( $checkbox->get_id() ) . '-notice-text">' . wpautop( $confirmation_text ) . '</div>', $order, $checkbox ) );
					}
				}
			}
		}
	}

	public function is_order_confirmation_email( $id ) {

		/**
		 * Filters whether a certain email id equals the order confirmation email.
		 *
		 * @param bool $is_confirmation Whether the `$id` matches the order confirmation or not.
		 * @param string $id The email id.
		 *
		 * @since 1.0.0
		 *
		 */
		return apply_filters( 'woocommerce_gzd_is_order_confirmation_email', ( 'customer_processing_order' === $id ), $id );
	}

	public function email_pay_now_button( $order ) {
		$type = $this->get_current_email_object();

		if ( $type && $this->is_order_confirmation_email( $type->id ) ) {
			WC_GZD_Checkout::instance()->add_payment_link( $order->get_id() );
		}
	}

	public function email_footer_plain( $text ) {
		$type = $this->get_current_email_object();

		if ( $type && 'plain' === $type->get_email_type() ) {
			$this->add_template_footers();
		}

		return $text;
	}

	public function get_email_instance_by_id( $id ) {

		if ( ! $this->mailer ) {
			$this->set_mailer();
		}

		$mails = $this->mailer->get_emails();

		foreach ( $mails as $mail ) {
			if ( $id === $mail->id ) {
				return $mail;
			}
		}

		return false;
	}

	public function set_order_email_filters( $order, $sent_to_admin, $plain_text, $current = null ) {

		if ( ! $current ) {
			$current = $this->get_current_email_object();
		}

		if ( ! $current || empty( $current ) ) {
			return;
		}

		$this->remove_order_email_filters();

		/**
		 * Before place email cart item filters.
		 *
		 * This hook fires before Germanized places certain cart item filters to make sure
		 * that product-related info (e.g. delivery time, unit price etc.) is shown within email tables.
		 *
		 * @param WC_GZD_Emails $this The email helper class.
		 * @param WC_Email $current The current email object.
		 * @param boolean $sent_to_admin Whether this mail is being sent to admin or not.
		 *
		 * @since 1.9.1
		 *
		 */
		do_action( 'woocommerce_gzd_before_set_email_cart_item_filters', $this, $current, $sent_to_admin );

		// Add order item name actions
		add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_differential_taxation_mark', wc_gzd_get_hook_priority( 'email_product_differential_taxation' ), 2 );

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_product_units' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_units', wc_gzd_get_hook_priority( 'email_product_units' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_delivery_time' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_delivery_time', wc_gzd_get_hook_priority( 'email_product_delivery_time' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_product_item_desc' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_item_desc', wc_gzd_get_hook_priority( 'email_product_item_desc' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_product_defect_description' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_defect_description', wc_gzd_get_hook_priority( 'email_product_defect_description' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_product_attributes' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_attributes', wc_gzd_get_hook_priority( 'email_product_attributes' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_unit_price' ) ) {
			add_filter( 'woocommerce_order_formatted_line_subtotal', 'wc_gzd_cart_product_unit_price', wc_gzd_get_hook_priority( 'email_product_unit_price' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_deposit_packaging_type' ) ) {
			add_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_deposit_packaging_type', wc_gzd_get_hook_priority( 'email_deposit_packaging_type' ), 2 );
		}

		if ( 'yes' === get_option( 'woocommerce_gzd_display_emails_deposit' ) ) {
			add_filter( 'woocommerce_order_formatted_line_subtotal', 'wc_gzd_cart_product_deposit_amount', wc_gzd_get_hook_priority( 'email_product_deposit_amount' ), 2 );
		}

		/**
		 * After place email cart item filters.
		 *
		 * This hook fires after Germanized placed certain cart item filters.
		 *
		 * @param WC_GZD_Emails $this The email helper class.
		 * @param WC_Email $current The current email object.
		 * @param boolean $sent_to_admin Whether this mail is being sent to admin or not.
		 *
		 * @since 1.9.1
		 *
		 */
		do_action( 'woocommerce_gzd_after_set_email_cart_item_filters', $this, $current, $sent_to_admin );
	}

	public function remove_order_email_filters() {
		/**
		 * Remove order shopmarks
		 */
		foreach ( wc_gzd_get_order_shopmarks() as $shopmark ) {
			$shopmark->remove();
		}

		remove_action( 'woocommerce_order_details_before_order_table', 'woocommerce_gzd_template_order_item_hooks', 0 );
		remove_action( 'before_woocommerce_pay', 'woocommerce_gzd_template_order_item_hooks', 10 );

		// Remove order email filters
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_differential_taxation_mark', wc_gzd_get_hook_priority( 'email_product_differential_taxation' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_units', wc_gzd_get_hook_priority( 'email_product_units' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_delivery_time', wc_gzd_get_hook_priority( 'email_product_delivery_time' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_item_desc', wc_gzd_get_hook_priority( 'email_product_item_desc' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_defect_description', wc_gzd_get_hook_priority( 'email_product_defect_description' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_attributes', wc_gzd_get_hook_priority( 'email_product_attributes' ) );
		remove_filter( 'woocommerce_order_item_name', 'wc_gzd_cart_product_deposit_packaging_type', wc_gzd_get_hook_priority( 'email_deposit_packaging_type' ) );

		remove_filter( 'woocommerce_order_formatted_line_subtotal', 'wc_gzd_cart_product_deposit_amount', wc_gzd_get_hook_priority( 'email_product_deposit_amount' ) );
		remove_filter( 'woocommerce_order_formatted_line_subtotal', 'wc_gzd_cart_product_unit_price', wc_gzd_get_hook_priority( 'email_product_unit_price' ) );
	}

	/**
	 * Add email styles
	 *
	 * @param string $css
	 *
	 * @return string
	 */
	public function styles( $css ) {
		return $css . '
			.unit-price-cart {
				display: block;
				font-size: 0.9em;
			}
			.gzd-digital-notice-text, .gzd-differential-taxation-notice-email, .gzd-service-notice-text {
				margin-top: 16px;
			}
			.deposit-packaging-type {
				text-transform: uppercase;
			}
		';
	}

	/**
	 * Hook into Email Footer and attach legal page content if necessary
	 *
	 * @param object $mail
	 */
	public function hook_mail_footer( $mail ) {
		if ( ! empty( $this->footer_attachments ) ) {

			foreach ( $this->footer_attachments as $option_key => $page_option ) {
				$option = wc_get_page_id( $page_option );

				if ( -1 === $option || ! get_option( $option_key ) ) {
					continue;
				}

				/**
				 * Filters whether to attach a certain page to the email footer or not.
				 *
				 * @param bool $attach Whether to attach or not.
				 * @param WC_Email $mail The mail instance.
				 * @param string $page_option The legal page option identifier e.g. terms.
				 *
				 * @since 1.0.0
				 *
				 */
				if ( in_array( $mail->id, get_option( $option_key ), true ) && apply_filters( 'woocommerce_gzd_attach_email_footer', true, $mail, $page_option ) ) {
					$this->attach_page_content( $option, $mail, $mail->get_email_type() );
				}
			}
		}
	}

	/**
	 * Add global footer Hooks to Email templates
	 */
	public function add_template_footers( $email = false ) {
		if ( ! $email ) {
			$email = $this->get_current_email_instance();
		}

		if ( is_a( $email, 'WC_Email' ) ) {
			$email_id = $email->id;

			/**
			 * Global email footer (after content) hook.
			 *
			 * This hook serves as entry point for legal attachment texts within emails.
			 * `$email_id` contains the actual Woo email template id e.g. "wc_email_new_order".
			 *
			 * @param WC_Email $type The email instance.
			 *
			 * @since 1.0.0
			 *
			 */
			do_action( 'woocommerce_germanized_email_footer_' . $email_id, $email );
		} else {
			/**
			 * Global email footer (after content) hook.
			 *
			 * This hook serves as entry point for legal attachment texts within emails in case
			 * not email instance (e.g. sent without an instance) could be detected.
			 *
			 * @since 3.7.3
			 *
			 */
			do_action( 'woocommerce_germanized_email_footer_fallback' );
		}
	}

	public function get_current_email_object() {
		return $this->get_current_email_instance();
	}

	/**
	 * Attach page content by ID. Removes revocation_form shortcut to not show the form within the Email footer.
	 *
	 * @param integer $page_id
	 */
	public function attach_page_content( $page_id, $mail, $email_type = 'html' ) {
		global $post;
		$reset_post = $post;

		/**
		 * Attach email footer.
		 *
		 * Fires before attaching legal page content to certain email templates.
		 *
		 * @param int $page_id The page id related to the legal content.
		 * @param string $email_type Equals `html` if HTML output is allowed.
		 *
		 * @since 1.0.0
		 *
		 */
		do_action( 'woocommerce_germanized_attach_email_footer', $page_id, $email_type );

		/**
		 * Filters the page id to be attached to the email footer.
		 *
		 * @param int $page_id The page id to be attached.
		 * @param WC_Email $mail The email instance.
		 *
		 * @since 1.0.0
		 *
		 */
		$page_id = apply_filters( 'woocommerce_germanized_attach_email_footer_page_id', $page_id, $mail );

		$template = 'emails/email-footer-attachment.php';

		if ( 'plain' === $email_type ) {
			$template = 'emails/plain/email-footer-attachment.php';
		}

		$content = $this->get_email_plain_content( $page_id );

		if ( ! empty( $content ) ) {
			$post = get_post( $page_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			if ( is_a( $post, 'WP_Post' ) ) {
				setup_postdata( $post );

				if ( ! empty( $content ) ) {
					wc_get_template(
						$template,
						array(
							'print_title'  => ( substr( trim( $content ), 0, 2 ) === '<h' ) ? false : true,
							'post_content' => $content,
							'post_id'      => $page_id,
							'post_attach'  => $post,
						)
					);
				}
			}

			/**
			 * Reset post data to keep global loop valid.
			 */
			if ( $reset_post ) {
				$post = $reset_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

				setup_postdata( $reset_post );
			}
		}
	}
}
