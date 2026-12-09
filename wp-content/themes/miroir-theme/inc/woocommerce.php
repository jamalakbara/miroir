<?php
/**
 * WooCommerce integration: drop WC's own CSS, keep the header bag count live.
 */

defined( 'ABSPATH' ) || exit;

// The lofi is the only visual layer; WC's general/layout/smallscreen sheets would override it.
add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_dequeue_style( 'wc-blocks-style' );
		wp_dequeue_style( 'woocommerce-inline' );
	},
	20
);

// In a block theme WooCommerce also adds its block-theme sheet (enqueue_block_assets) and
// re-adds wc-blocks-style late; drop both right before styles print, in the head and footer.
foreach ( array( 'wp_print_styles', 'wp_print_footer_scripts' ) as $miroir_hook ) {
	add_action(
		$miroir_hook,
		function () {
			wp_dequeue_style( 'woocommerce-blocktheme' );
			wp_dequeue_style( 'wc-blocks-style' );
		},
		1
	);
}

/**
 * Price row of a product card: "Was" (ink-3) before the current price, or
 * "Out of stock" in the price slot, as drawn in the lofi cards.
 *
 * @param WC_Product $product Product.
 */
function miroir_card_price( $product ) {
	if ( ! $product->is_in_stock() ) {
		return '<span class="card__now">' . esc_html( miroir_text( 'out_of_stock' ) ) . '</span>';
	}

	$now = $product->is_type( 'variable' ) ? $product->get_variation_price( 'min', true ) : wc_get_price_to_display( $product );
	$out = '';
	if ( $product->is_on_sale() ) {
		$was  = $product->is_type( 'variable' ) ? $product->get_variation_regular_price( 'min', true ) : wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) );
		$out .= '<del class="card__was"><span class="screen-reader-text">' . esc_html__( 'Original price:', 'miroir' ) . ' </span>' . wc_price( $was ) . '</del>';
	}
	return $out . '<span class="card__now">' . wc_price( $now ) . '</span>';
}

/**
 * Image of a product, variation or cart item product: its own image, else the parent product's.
 * 0 while Customize > Products > "Show product photos" is off (grey placeholders).
 *
 * @param WC_Product|null $product Product.
 * @return int Attachment id, 0 when none.
 */
function miroir_product_image_id( $product ) {
	if ( ! $product instanceof WC_Product || ! miroir_mod( 'product_photos' ) ) {
		return 0;
	}
	$id = (int) $product->get_image_id();
	if ( ! $id && $product->get_parent_id() ) {
		$parent = wc_get_product( $product->get_parent_id() );
		$id     = $parent ? (int) $parent->get_image_id() : 0;
	}
	return $id;
}

/**
 * Products of a home strip, newest first.
 *
 * @param array $args {
 *     @type string $source   'category', 'sale', 'featured', 'newest' or 'ids'.
 *     @type string $category Category slug (source 'category').
 *     @type int[]  $ids      Product ids in display order (source 'ids').
 *     @type int    $limit    Maximum, -1 for all.
 * }
 * @return WC_Product[]
 */
function miroir_strip_products( $args ) {
	$query = array(
		'status'  => 'publish',
		'limit'   => (int) ( $args['limit'] ?? -1 ),
		'orderby' => 'date',
		'order'   => 'DESC',
	);
	switch ( $args['source'] ?? 'category' ) {
		case 'sale':
			$query['include'] = wc_get_product_ids_on_sale() ? wc_get_product_ids_on_sale() : array( 0 );
			break;
		case 'featured':
			$query['featured'] = true;
			break;
		case 'ids':
			$query['include'] = array_filter( array_map( 'absint', (array) ( $args['ids'] ?? array() ) ) );
			if ( ! $query['include'] ) {
				return array();
			}
			$query['orderby'] = 'include';
			break;
		case 'newest':
			break;
		default:
			if ( empty( $args['category'] ) ) {
				return array();
			}
			$query['category'] = array( $args['category'] );
	}
	return wc_get_products( $query );
}

/**
 * Keep the "sale" product category in step with sale prices: a product is in it
 * exactly while it is on sale (a variable product while any variation is).
 *
 * Runs after every product or variation save: the edit screen, quick/bulk edit,
 * REST, imports and WooCommerce's daily scheduled-sales cron, which saves each
 * product when a dated sale starts or ends. Manual "sale" ticks are overridden.
 *
 * @param WC_Product $product Product or variation.
 * @return bool Whether the category was added or removed.
 */
function miroir_sync_sale_category( $product ) {
	if ( $product instanceof WC_Product && $product->is_type( 'variation' ) ) {
		$product = wc_get_product( $product->get_parent_id() );
	}
	$term = get_term_by( 'slug', 'sale', 'product_cat' );
	if ( ! $product instanceof WC_Product || ! $term ) {
		return false;
	}

	$id      = $product->get_id();
	$has     = has_term( $term->term_id, 'product_cat', $id );
	$on_sale = $product->is_on_sale();
	if ( $on_sale && ! $has ) {
		wp_add_object_terms( $id, $term->term_id, 'product_cat' );
		return true;
	}
	if ( ! $on_sale && $has ) {
		wp_remove_object_terms( $id, $term->term_id, 'product_cat' );
		return true;
	}
	return false;
}
add_action( 'woocommerce_after_product_object_save', 'miroir_sync_sale_category' );

/**
 * Render product cards for a list of products.
 *
 * @param WC_Product[] $products Products.
 */
function miroir_cards( $products ) {
	foreach ( $products as $product ) {
		get_template_part( 'template-parts/product-card', null, array( 'product' => $product ) );
	}
}

add_filter(
	'woocommerce_get_image_size_thumbnail',
	function ( $size ) {
		$size['height'] = 0;
		$size['crop']   = 0;
		return $size;
	}
);

// Listing grids are 3 x 4 on desktop; "Load more" fetches the next page (Customize > Layout).
add_filter(
	'loop_shop_per_page',
	function () {
		return max( 1, (int) miroir_mod( 'products_per_page' ) );
	}
);

/**
 * A shop sidebar link group. Uses the menu at $location (its name is the group
 * title) or, until one is assigned, the product categories in $fallback.
 *
 * @param string $location Menu location.
 * @param string $title    Fallback title.
 * @param array  $fallback Category slugs, or slug => label.
 * @return array { title, items: [ {label, url, current} ] }
 */
function miroir_filter_group( $location, $title, $fallback ) {
	$current = is_tax( 'product_cat' ) ? get_queried_object() : null;
	$items   = array();

	$locations = get_nav_menu_locations();
	if ( ! empty( $locations[ $location ] ) && ( $menu = wp_get_nav_menu_object( $locations[ $location ] ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$title = $menu->name;
		foreach ( wp_get_nav_menu_items( $menu ) ?: array() as $item ) {
			$items[] = array(
				'label'   => $item->title,
				'url'     => $item->url,
				'current' => $current && 'product_cat' === $item->object && (int) $item->object_id === $current->term_id,
			);
		}
		return compact( 'title', 'items' );
	}

	foreach ( $fallback as $slug => $label ) {
		if ( is_int( $slug ) ) {
			$slug  = $label;
			$label = null;
		}
		$term = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $term ) {
			continue;
		}
		$items[] = array(
			'label'   => $label ?? strtolower( $term->name ),
			'url'     => get_term_link( $term ),
			'current' => $current && $current->term_id === $term->term_id,
		);
	}
	return compact( 'title', 'items' );
}

/** Category and featured links shared by the listing and mobile Shop menu. */
function miroir_shop_filter_groups() {
	return array(
		miroir_filter_group( 'plp-categories', miroir_text( 'shop_title' ), array( 'bottoms', 'dress', 'outerwear', 'tops' ) ),
		miroir_filter_group(
			'plp-featured',
			miroir_text( 'filter_featured' ),
			array(
				'new-collection' => __( 'new arrivals', 'miroir' ),
				'best-seller'    => __( 'best sellers', 'miroir' ),
				'at-the-studio'  => __( 'by miroir collection', 'miroir' ),
			)
		),
	);
}

/**
 * Coupons on the bag, for the bag and review totals.
 *
 * @return array[] { code, label, amount_html }
 */
function miroir_cart_discounts() {
	$cart = WC()->cart;
	$rows = array();
	foreach ( $cart->get_applied_coupons() as $code ) {
		$amount = $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax );
		$rows[] = array(
			'code'        => $code,
			'label'       => miroir_text( 'discount' ) . ' (' . strtoupper( $code ) . ')',
			'amount_html' => $amount > 0 ? '-' . wc_price( $amount ) : esc_html( miroir_text( 'discount_free_shipping' ) ),
		);
	}
	return $rows;
}

/** Bag total after coupons, before shipping (confirmed in WhatsApp). */
function miroir_cart_total_html() {
	$cart     = WC()->cart;
	$discount = $cart->get_discount_total() + ( $cart->display_prices_including_tax() ? $cart->get_discount_tax() : 0 );
	return wc_price( max( 0, $cart->get_displayed_subtotal() - $discount ) );
}

/**
 * Listing heading for the mobile bar: the category name, or "shop women" on the shop page.
 */
function miroir_listing_title() {
	if ( is_tax() ) {
		return strtolower( single_term_title( '', false ) );
	}
	return miroir_text( 'shop_title' );
}

/**
 * Sort options of the listing (value => label), the standard WooCommerce
 * orderby values plus name A to Z. The empty value is the shop's default,
 * newest first, and leaves orderby out of the URL.
 */
function miroir_listing_sorts() {
	return array(
		''           => miroir_text( 'sort_date' ),
		'popularity' => miroir_text( 'sort_popularity' ),
		'price'      => miroir_text( 'sort_price' ),
		'price-desc' => miroir_text( 'sort_price_desc' ),
		'title'      => miroir_text( 'sort_title' ),
		'title-desc' => miroir_text( 'sort_title_desc' ),
	);
}

/**
 * The shop lists newest products first unless the visitor picks another order.
 * New products start with menu order 0, so WooCommerce's own default (manual
 * order) would put them in the wrong place, sorted by name.
 */
add_filter(
	'woocommerce_default_catalog_orderby',
	function () {
		return 'date';
	}
);

/**
 * An unknown ?orderby= value (a mistyped or old link) falls back to the default
 * order instead of WordPress's own, so the Sort by label matches what is listed.
 * Search keeps its "relevance" order.
 */
add_filter(
	'woocommerce_get_catalog_ordering_args',
	function ( $args, $orderby ) {
		$known = array_merge( array_keys( miroir_listing_sorts() ), array( 'date', 'relevance', 'menu_order', 'rating', 'rand', 'id' ) );
		if ( '' !== (string) $orderby && ! in_array( (string) $orderby, $known, true ) && WC()->query ) {
			return WC()->query->get_catalog_ordering_args( 'date' );
		}
		return $args;
	},
	10,
	2
);

/** Active sort value, '' when the listing uses the default order (newest first). */
function miroir_listing_sort() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only listing state.
	$sort = sanitize_key( wp_unslash( $_GET['orderby'] ?? '' ) );
	if ( 'date' === $sort ) {
		return '';
	}
	return isset( miroir_listing_sorts()[ $sort ] ) ? $sort : '';
}

/**
 * Size filter of the listing: the size terms that have products and the slugs
 * chosen in ?filter_size=a,b.
 *
 * @return array { terms: WP_Term[], chosen: string[] }
 */
function miroir_listing_sizes() {
	static $sizes = null;
	if ( null !== $sizes ) {
		return $sizes;
	}
	$sizes = array( 'terms' => array(), 'chosen' => array() );
	if ( ! taxonomy_exists( 'pa_size' ) ) {
		return $sizes;
	}
	$terms = get_terms( array( 'taxonomy' => 'pa_size', 'hide_empty' => true, 'orderby' => 'menu_order' ) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return $sizes;
	}
	$slugs = wp_list_pluck( $terms, 'slug' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only listing state.
	$asked = array_filter( explode( ',', wc_clean( wp_unslash( $_GET['filter_size'] ?? '' ) ) ) );
	$sizes = array(
		'terms'  => $terms,
		'chosen' => array_values( array_intersect( $slugs, array_map( 'sanitize_title', $asked ) ) ),
	);
	return $sizes;
}

/** Whether a size filter is active (it can empty the listing, a sort cannot). */
function miroir_listing_filtered() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only listing state.
	return ! empty( $_GET['filter_size'] );
}

/**
 * URL of the listing with some query values changed and the page reset.
 * A null or empty change drops the parameter; arrays are comma lists.
 *
 * @param array $changes Parameter => value.
 */
function miroir_listing_url( $changes = array() ) {
	$path = preg_replace( '#/page/\d+/?#', '/', strtok( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- path only, escaped on output.
	$args = array();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only listing state.
	foreach ( $_GET as $key => $value ) {
		if ( in_array( $key, array( 'panel', 'paged', 'product-page', 'query_type_size' ), true ) || ! is_scalar( $value ) ) {
			continue;
		}
		$args[ sanitize_key( $key ) ] = wc_clean( wp_unslash( $value ) );
	}
	foreach ( $changes as $key => $value ) {
		if ( null === $value || '' === $value || array() === $value ) {
			unset( $args[ $key ] );
		} else {
			$args[ $key ] = is_array( $value ) ? implode( ',', $value ) : $value;
		}
	}
	$query = str_replace( '%2C', ',', http_build_query( $args ) );
	return home_url( $path ) . ( $query ? '?' . $query : '' );
}

// Header search and the search panel look in products only, so results use the listing layout.
add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! is_admin() && $query->is_main_query() && $query->is_search() && ! $query->get( 'post_type' ) ) {
			$query->set( 'post_type', 'product' );
		}
	}
);

/**
 * Variant line under a bag item: "Size M" for variations, the size attribute
 * (e.g. "All Size") for simple products.
 *
 * @param array $cart_item Cart item.
 */
function miroir_cart_item_variant( $cart_item ) {
	$product = $cart_item['data'];
	if ( $product->is_type( 'variation' ) ) {
		$parts = array();
		foreach ( $cart_item['variation'] as $name => $value ) {
			$taxonomy = wc_attribute_taxonomy_slug( str_replace( 'attribute_', '', $name ) );
			$term     = taxonomy_exists( 'pa_' . $taxonomy ) ? get_term_by( 'slug', $value, 'pa_' . $taxonomy ) : null;
			$parts[]  = wc_attribute_label( str_replace( 'attribute_', '', $name ), $product ) . ' ' . ( $term ? $term->name : $value );
		}
		return implode( ', ', $parts );
	}
	return (string) $product->get_attribute( 'size' );
}

// Account menu as drawn: dashboard, orders, addresses, account details, log out.
add_filter(
	'woocommerce_account_menu_items',
	function ( $items ) {
		unset( $items['downloads'], $items['payment-methods'] );
		return $items;
	}
);

/*
 * Registration (screen 12) asks for first and last name; passwords follow the
 * lofi rule "at least 12 characters" instead of WooCommerce's strength meter,
 * whose inline widget is not part of the design.
 */
const MIROIR_MIN_PASSWORD = 12;

add_action(
	'woocommerce_register_post',
	function ( $username, $email, $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the register nonce.
		foreach ( array( 'first_name' => __( 'First name', 'miroir' ), 'last_name' => __( 'Last name', 'miroir' ) ) as $key => $label ) {
			if ( '' === trim( wc_clean( wp_unslash( $_POST[ $key ] ?? '' ) ) ) ) {
				/* translators: %s: field label. */
				$errors->add( $key, sprintf( __( '%s is required.', 'miroir' ), $label ) );
			}
		}
		if ( isset( $_POST['password'] ) && strlen( wp_unslash( $_POST['password'] ) ) < MIROIR_MIN_PASSWORD ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- length check only.
			/* translators: %d: minimum length. */
			$errors->add( 'password', sprintf( __( 'Use at least %d characters for your password.', 'miroir' ), MIROIR_MIN_PASSWORD ) );
		}
		// phpcs:enable
	},
	10,
	3
);

add_action(
	'woocommerce_created_customer',
	function ( $customer_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the register nonce.
		$customer = new WC_Customer( $customer_id );
		$first    = wc_clean( wp_unslash( $_POST['first_name'] ?? '' ) );
		$last     = wc_clean( wp_unslash( $_POST['last_name'] ?? '' ) );
		// phpcs:enable
		$customer->set_first_name( $first );
		$customer->set_last_name( $last );
		$customer->set_billing_first_name( $first );
		$customer->set_billing_last_name( $last );
		$customer->set_display_name( trim( $first . ' ' . $last ) );
		$customer->save();
	}
);

add_action(
	'validate_password_reset',
	function ( $errors, $user ) {
		$pass = wp_unslash( $_POST['password_1'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verified the reset nonce; length check only.
		if ( $user instanceof WP_User && '' !== $pass && strlen( $pass ) < MIROIR_MIN_PASSWORD ) {
			/* translators: %d: minimum length. */
			$errors->add( 'password_too_short', sprintf( __( 'Use at least %d characters for your password.', 'miroir' ), MIROIR_MIN_PASSWORD ) );
		}
	},
	10,
	2
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_dequeue_script( 'wc-password-strength-meter' );
	},
	20
);

// Address forms (screen 20): no company; shipping also asks for a phone, as drawn.
add_filter(
	'woocommerce_billing_fields',
	function ( $fields ) {
		unset( $fields['billing_company'] );
		return $fields;
	}
);
add_filter(
	'woocommerce_shipping_fields',
	function ( $fields ) {
		unset( $fields['shipping_company'] );
		$fields['shipping_phone'] = array_merge(
			$fields['shipping_phone'] ?? array(),
			array(
				'label'        => __( 'Phone', 'miroir' ),
				'type'         => 'tel',
				'required'     => true,
				'autocomplete' => 'tel',
				'validate'     => array( 'phone' ),
				'priority'     => 100,
			)
		);
		return $fields;
	}
);

// After registering, land on the dashboard rather than back on ?action=register.
add_filter(
	'woocommerce_registration_redirect',
	function () {
		return wc_get_page_permalink( 'myaccount' );
	}
);

// The register form carries its own privacy line (screen 12 help text).
remove_action( 'woocommerce_register_form', 'wc_registration_privacy_policy_text', 20 );

// The lofi calls the cart a bag everywhere.
add_filter(
	'woocommerce_product_single_add_to_cart_text',
	function () {
		return miroir_text( 'add_to_bag' );
	}
);

// Refresh "bag (n)" after AJAX add-to-cart.
add_filter(
	'woocommerce_add_to_cart_fragments',
	function ( $fragments ) {
		$fragments['a.site-nav__bag'] = miroir_header_bag();
		return $fragments;
	}
);

// Fragments cached in sessionStorage would keep an old "bag (n)" label after it is edited in the Customizer.
add_filter(
	'woocommerce_cart_fragment_name',
	function ( $name ) {
		$label = function_exists( 'miroir_text' ) ? miroir_text( 'nav_bag', 0 ) : __( 'bag (%d)', 'miroir' );
		return $name . '_' . substr( md5( 'compact-header-v2-bag-dialog_' . $label ), 0, 8 );
	}
);

// Bag, checkout and account change with every add to bag or sign-in: never prefetch them,
// a prefetched copy could show the bag as it was before the last add.
add_filter(
	'wp_speculation_rules_href_exclude_paths',
	function ( $paths ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			$path = wp_parse_url( wc_get_page_permalink( $page ), PHP_URL_PATH );
			if ( $path ) {
				$paths[] = trailingslashit( $path ) . '*';
			}
		}
		return $paths;
	}
);
