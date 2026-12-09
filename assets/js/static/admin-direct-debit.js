jQuery( function( $ ) {
    var wc_gzd_admin_direct_debit = {
        params: {},

        init: function() {
            var self = wc_gzd_admin_direct_debit;

            self.params = wc_gzd_admin_direct_debit_params;

            $( document )
                .on( 'change', '#order_data #_payment_method', self.onChangePaymentMethod )
                .on( 'click', 'a.wc-gzd-direct-debit-load-customer-data', self.onLoadCustomerData );

            self.onChangePaymentMethod();
        },

        onChangePaymentMethod: function() {
            var $select = $( '#order_data #_payment_method' );

            if ( $select.length > 0 ) {
                $( '.wc-gzd-direct-debit-admin-fields' ).toggle( 'direct-debit' === $select.val() );
            }
        },

        showNotice: function( message, type ) {
            var $wrapper = $( '.wc-gzd-direct-debit-admin-fields' );

            $wrapper.find( '.wc-gzd-direct-debit-notice' ).remove();

            if ( message ) {
                $wrapper.find( 'h3' ).after( '<div class="wc-gzd-direct-debit-notice notice inline notice-' + type + '"><p>' + $( '<div/>' ).text( message ).html() + '</p></div>' );
            }
        },

        onLoadCustomerData: function( e ) {
            var self       = wc_gzd_admin_direct_debit,
                $link      = $( this ),
                customerId = $( '#customer_user' ).val();

            e.preventDefault();

            if ( ! customerId ) {
                self.showNotice( self.params.i18n_no_customer, 'error' );
                return false;
            }

            if ( $( '#_direct_debit_iban' ).val() && ! window.confirm( self.params.i18n_confirm_override ) ) {
                return false;
            }

            $link.closest( '.wc-gzd-direct-debit-admin-fields' ).block( {
                message: null,
                overlayCSS: {
                    background: '#fff',
                    opacity: 0.6
                }
            } );

            $.ajax( {
                type: 'POST',
                url: self.params.ajax_url,
                data: {
                    action: 'woocommerce_gzd_direct_debit_load_customer_data',
                    security: $link.data( 'nonce' ),
                    customer_id: customerId,
                    order_id: $link.data( 'order-id' )
                },
                success: function( response ) {
                    if ( response.success ) {
                        var data = response.data;

                        $( '#_direct_debit_holder' ).val( data.holder );
                        $( '#_direct_debit_iban' ).val( data.iban );
                        $( '#_direct_debit_bic' ).val( data.bic );

                        if ( data.mandate_id ) {
                            $( '#_direct_debit_mandate_id' ).val( data.mandate_id );
                        }

                        if ( data.mandate_type ) {
                            $( '#_direct_debit_mandate_type' ).val( data.mandate_type ).trigger( 'change' );
                        }

                        if ( data.mandate_date ) {
                            $( '#_direct_debit_mandate_date' ).val( data.mandate_date );
                        }

                        self.showNotice( data.source ? self.params.i18n_loaded_from_order.replace( '%s', data.source ) : self.params.i18n_loaded_from_customer, 'success' );
                    } else {
                        self.showNotice( response.data && response.data.message ? response.data.message : self.params.i18n_error, 'error' );
                    }
                },
                error: function() {
                    self.showNotice( self.params.i18n_error, 'error' );
                },
                complete: function() {
                    $link.closest( '.wc-gzd-direct-debit-admin-fields' ).unblock();
                }
            } );

            return false;
        }
    };

    wc_gzd_admin_direct_debit.init();
} );
