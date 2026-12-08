/**
 * Mini cart notices (WooCommerce Interactivity API mini cart, Woo >= 10.4).
 *
 * Derives the visibility of the Germanized mini cart notices (tax, shipping costs) from the
 * cart data stored within the (shared) woocommerce store. The cart is (re-)loaded via the Store API
 * by WooCommerce whenever it changes (e.g. items added/removed, quantity changes), so the notices
 * stay in sync with the actual cart contents without additional requests.
 */
import { store, getConfig } from '@wordpress/interactivity';

const NAMESPACE = 'woocommerce-germanized/mini-cart';

/**
 * The woocommerce store (containing the Store API cart) is private and requires the
 * universal lock used by WooCommerce for its own blocks.
 */
const universalLock =
	'I acknowledge that using a private store means my plugin will inevitably break on the next store release.';

let wooState = null;

try {
	wooState = store( 'woocommerce', {}, { lock: universalLock } ).state;
} catch {
	wooState = null;
}

const getCart = () => {
	const cart = wooState?.cart;

	return cart && typeof cart === 'object' && cart.totals ? cart : null;
};

const getGermanizedCartData = ( cart ) => {
	return cart?.extensions?.[ 'woocommerce-germanized' ] || {};
};

const config = () => getConfig( NAMESPACE ) || {};

store( NAMESPACE, {
	state: {
		get showTaxNotice() {
			const { taxNoticeEnabled, forceTaxNotice } = config();

			if ( ! taxNoticeEnabled ) {
				return false;
			}

			if ( forceTaxNotice ) {
				return true;
			}

			const cart = getCart();

			/**
			 * Keep the server-side state in case the cart data is not available (yet).
			 */
			if ( ! cart ) {
				return !! config().initialShowTaxNotice;
			}

			return parseInt( cart.totals.total_tax || '0', 10 ) > 0;
		},
		get showShippingCostsNotice() {
			const { shippingCostsNoticeEnabled } = config();

			if ( ! shippingCostsNoticeEnabled ) {
				return false;
			}

			const cart = getCart();

			if ( ! cart ) {
				return !! config().initialShowShippingCostsNotice;
			}

			const gzdData = getGermanizedCartData( cart );

			if ( typeof gzdData.mini_cart_show_shipping_costs_notice === 'boolean' ) {
				return gzdData.mini_cart_show_shipping_costs_notice;
			}

			return !! cart.needs_shipping;
		},
	},
} );
