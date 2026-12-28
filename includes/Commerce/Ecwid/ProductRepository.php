<?php
/**
 * Products for the block, and what to show when Ecwid can't be reached.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

namespace RAN\ShopTeaserForEcwid\Commerce\Ecwid;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads products from Ecwid, saves them for a while, and falls back to older ones if Ecwid fails.
 *
 * @phpstan-type ProductCard array{id:int,name:string,price:string,image_url:string,image_alt:string,url:string,enabled:bool,in_stock:bool}
 */
final class ProductRepository {
	/**
	 * Fields to ask for in direct requests, which keeps the response small.
	 *
	 * @var string
	 */
	const RESPONSE_FIELDS = 'items(id,name,enabled,inStock,defaultDisplayedPriceFormatted,imageUrl,thumbnailUrl,media,url),total,count,offset,limit';

	/**
	 * How long to use the saved products before asking Ecwid again, in seconds. It's the same for every block.
	 *
	 * @var int
	 */
	private const FRESH_FOR = 5 * MINUTE_IN_SECONDS;

	/**
	 * Access to the installed Ecwid plugin, which is asked first.
	 *
	 * @var EcwidPluginAdapter
	 */
	private EcwidPluginAdapter $adapter;

	/**
	 * Ecwid API client, for when the Ecwid plugin has no products to give.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Why the last fetch failed, or an empty string.
	 *
	 * @var string
	 */
	private string $last_error_message = '';

	/**
	 * Set up the repository, using the installed Ecwid plugin and a new API client unless they're given.
	 *
	 * @param EcwidPluginAdapter|null $adapter Access to the Ecwid plugin.
	 * @param Client|null             $client Ecwid API client.
	 */
	public function __construct( $adapter = null, $client = null ) {
		$this->adapter = $adapter instanceof EcwidPluginAdapter ? $adapter : new EcwidPluginAdapter();
		$this->client  = $client instanceof Client ? $client : new Client( new Credentials( $this->adapter ) );
	}

	/**
	 * Get the products for a block, from the saved copy when it's still fresh.
	 *
	 * After a failure, Ecwid isn't asked again for two minutes, so an outage
	 * doesn't slow down every page view.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	public function get_product_cards( $attributes ): array {
		$query = $this->query_from_attributes( $attributes );

		if ( 0 >= $query['category'] ) {
			return array(
				'products' => array(),
				'source'   => 'missing-category',
				'message'  => __( 'Choose an Ecwid category before publishing this product grid.', 'ran-shop-teaser-for-ecwid' ),
			);
		}

		$fresh = get_transient( $this->fresh_cache_key( $query ) );

		if ( is_array( $fresh ) ) {
			return $this->answer_response( $fresh, 'fresh-cache', $query, $attributes );
		}

		$cached_failure = get_transient( $this->negative_cache_key( $query ) );

		if ( false !== $cached_failure ) {
			$message = is_string( $cached_failure ) && '' !== $cached_failure
				? $cached_failure
				: __( 'Ecwid is temporarily unavailable.', 'ran-shop-teaser-for-ecwid' );

			return $this->fallback_response( $query, $message, $attributes );
		}

		return $this->load_product_cards( $query, $attributes );
	}

	/**
	 * Discard the fresh copy, the Ecwid plugin's copy and any recent failure, and load the products again.
	 *
	 * The last good products are kept, in case Ecwid can't be reached.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	public function refresh_product_cards( $attributes ): array {
		$query = $this->query_from_attributes( $attributes );

		if ( 0 >= $query['category'] ) {
			return array(
				'products' => array(),
				'source'   => 'missing-category',
				'message'  => __( 'Choose an Ecwid category before refreshing this product grid.', 'ran-shop-teaser-for-ecwid' ),
			);
		}

		delete_transient( $this->fresh_cache_key( $query ) );
		delete_transient( $this->negative_cache_key( $query ) );
		$this->adapter->expire_products();

		return $this->load_product_cards( $query, $attributes );
	}

	/**
	 * Load products, save the outcome, and fall back only when Ecwid fails.
	 *
	 * An empty category is a valid answer. It replaces the last good products, so
	 * sold-out or removed products don't stay on the page.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param array<string,mixed>                                              $attributes Block attributes.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	private function load_product_cards( array $query, $attributes ): array {
		$products = $this->fetch_product_cards( $query );

		if ( is_array( $products ) ) {
			set_transient( $this->fresh_cache_key( $query ), $products, self::FRESH_FOR );

			if ( empty( $products ) ) {
				delete_transient( $this->last_good_cache_key( $query ) );
			} else {
				set_transient( $this->last_good_cache_key( $query ), $products, WEEK_IN_SECONDS );
			}

			return $this->answer_response( $products, 'ecwid', $query, $attributes );
		}

		$message = '' !== $this->last_error_message
			? $this->last_error_message
			: __( 'Ecwid product data could not be loaded.', 'ran-shop-teaser-for-ecwid' );

		set_transient( $this->negative_cache_key( $query ), $message, 2 * MINUTE_IN_SECONDS );
		$this->maybe_log_fallback_message( $query, $message );

		return $this->fallback_response( $query, $message, $attributes );
	}

	/**
	 * Return the products from Ecwid's answer, or any from the backup filter when there are none to show.
	 *
	 * @param array<int,ProductCard>                                           $products Product cards.
	 * @param string                                                           $source Where the answer came from.
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param array<string,mixed>                                              $attributes Block attributes.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	private function answer_response( array $products, string $source, array $query, $attributes ): array {
		if ( empty( $products ) ) {
			$message = __( 'This category has no products to show. Products need a photo, must be turned on in Ecwid, and must be in stock unless you show unavailable products.', 'ran-shop-teaser-for-ecwid' );

			return $this->backup_response( $query, $attributes, 'empty', $message, $source );
		}

		return array(
			'products' => $products,
			'source'   => $source,
			'message'  => '',
		);
	}

	/**
	 * Turn block attributes into a query that's safe to use in requests and cache keys.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return array{store_id:int,category:int,limit:int,show_unavailable:bool}
	 */
	private function query_from_attributes( $attributes ): array {
		$show_unavailable = ! empty( $attributes['showUnavailable'] );
		$credentials      = new Credentials( $this->adapter );

		$query = array(
			'store_id'         => $credentials->get_store_id(),
			'category'         => absint( $attributes['categoryId'] ?? 0 ),
			'limit'            => min( 24, max( 1, absint( $attributes['limit'] ?? 12 ) ) ),
			'show_unavailable' => $show_unavailable,
		);

		/**
		 * Filters the normalized Ecwid product query for a product grid.
		 *
		 * The category ID is scoped to the resolved Ecwid store ID. The returned
		 * array is normalized again before cache keys or API requests are built.
		 *
		 * @param array<string,mixed> $query Normalized query.
		 * @param array<string,mixed> $attributes Block attributes.
		 */
		$filtered_query = apply_filters( 'ran_shop_teaser_for_ecwid_query_args', $query, $attributes );

		if ( ! is_array( $filtered_query ) ) {
			return $query;
		}

		return array(
			'store_id'         => absint( $filtered_query['store_id'] ?? $query['store_id'] ),
			'category'         => absint( $filtered_query['category'] ?? $query['category'] ),
			'limit'            => min( 24, max( 1, absint( $filtered_query['limit'] ?? $query['limit'] ) ) ),
			'show_unavailable' => array_key_exists( 'show_unavailable', $filtered_query ) ? ! empty( $filtered_query['show_unavailable'] ) : $query['show_unavailable'],
		);
	}

	/**
	 * Fetch cards through the Ecwid plugin first, then directly from Ecwid.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return list<ProductCard>|false Cards, which are empty when nothing matches, or false when Ecwid gave no usable answer.
	 */
	private function fetch_product_cards( array $query ): array|false {
		$this->last_error_message = '';

		$plugin_result = $this->adapter->search_products( $this->request_params( $query, false ) );
		$cards         = $this->normalize_result( $plugin_result, $query );

		if ( ! empty( $cards ) ) {
			return $cards;
		}

		// The Ecwid plugin can't filter by stock, so ask again in case its results were all sold out.
		$result = $this->client->search_products( $this->request_params( $query, true ) );

		if ( ! is_wp_error( $result ) ) {
			return $this->normalize_result( $result, $query );
		}

		// Without credentials for direct requests, the Ecwid plugin is the only source.
		if ( 'ran_shop_teaser_for_ecwid_missing_credentials' === $result->get_error_code() && $this->has_every_product( $plugin_result ) ) {
			return array();
		}

		$this->last_error_message = $this->format_wp_error_message( $result );

		return false;
	}

	/**
	 * Tell whether a result lists the whole category, so nothing was left out by the limit.
	 *
	 * @param mixed $result Search result, which should be an object.
	 * @return bool
	 */
	private function has_every_product( $result ): bool {
		return is_object( $result )
			&& isset( $result->items, $result->total )
			&& is_array( $result->items )
			&& absint( $result->total ) <= count( $result->items );
	}

	/**
	 * Describe a failed request to editors, with the HTTP status when there is one, or say what's left to set up.
	 *
	 * @param \WP_Error $error Reason the request failed.
	 * @return string
	 */
	private function format_wp_error_message( \WP_Error $error ): string {
		$data        = $error->get_error_data();
		$status_code = is_array( $data ) && isset( $data['status'] ) ? absint( $data['status'] ) : 0;
		$message     = $error->get_error_message();

		if ( 'ran_shop_teaser_for_ecwid_missing_credentials' === $error->get_error_code() ) {
			return $message;
		}

		if ( 0 < $status_code ) {
			return sprintf(
				/* translators: 1: HTTP status code. 2: Error message. */
				__( 'Direct Ecwid REST request failed with HTTP %1$d: %2$s', 'ran-shop-teaser-for-ecwid' ),
				$status_code,
				$message
			);
		}

		return sprintf(
			/* translators: %s: Error message. */
			__( 'Direct Ecwid REST request failed: %s', 'ran-shop-teaser-for-ecwid' ),
			$message
		);
	}

	/**
	 * Write a failure to the debug log when WordPress has one, and never to the page.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param string                                                           $message Failure message.
	 * @return void
	 */
	private function maybe_log_fallback_message( array $query, $message ): void {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG || '' === $message ) {
			return;
		}

		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf(
				'[ran-shop-teaser-for-ecwid] Ecwid product grid fallback for store %d, category %d, limit %d: %s',
				absint( $query['store_id'] ),
				absint( $query['category'] ),
				absint( $query['limit'] ),
				$message
			)
		);
	}

	/**
	 * Build the search parameters for one of the two ways to reach Ecwid.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param bool                                                             $include_response_fields Whether to name the fields to return, which only direct requests support.
	 * @return array<string,mixed>
	 */
	private function request_params( array $query, bool $include_response_fields ): array {
		$params = array(
			'category' => $query['category'],
			'limit'    => $query['limit'],
			'enabled'  => 'true',
		);

		if ( empty( $query['show_unavailable'] ) ) {
			$params['inStock'] = 'true';
		}

		if ( $include_response_fields ) {
			$params['responseFields'] = self::RESPONSE_FIELDS;
		}

		return $params;
	}

	/**
	 * Turn an Ecwid answer into cards, leaving out products that can't be shown.
	 *
	 * @param mixed                                                            $result Search result, which should be an object with an `items` array.
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return list<ProductCard>
	 */
	private function normalize_result( $result, array $query ): array {
		if ( ! is_object( $result ) || empty( $result->items ) || ! is_array( $result->items ) ) {
			return array();
		}

		$cards = array();

		foreach ( $result->items as $item ) {
			$card = $this->normalize_product( $item, $query );

			if ( ! empty( $card ) ) {
				$cards[] = $card;
			}
		}

		return $cards;
	}

	/**
	 * Turn one Ecwid product into a card.
	 *
	 * A product needs an ID, a name, a photo and an address. Disabled products are
	 * always left out, and so are sold-out ones unless the block shows unavailable products.
	 *
	 * @param mixed                                                            $product Product from Ecwid, which should be an object.
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return ProductCard|array{} Card, or an empty array to leave the product out.
	 */
	private function normalize_product( $product, array $query ): array {
		$id      = absint( $product->id ?? 0 );
		$name    = isset( $product->name ) ? trim( (string) $product->name ) : '';
		$enabled = ! isset( $product->enabled ) || (bool) $product->enabled;
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid API response field.
		$in_stock = ! isset( $product->inStock ) || (bool) $product->inStock;

		if ( 0 >= $id || '' === $name || ! $enabled ) {
			return array();
		}

		if ( empty( $query['show_unavailable'] ) && ! $in_stock ) {
			return array();
		}

		$image_url = $this->get_product_image_url( $product );
		$url       = isset( $product->url ) ? (string) $product->url : '';

		if ( '' === $url ) {
			$url = $this->adapter->get_product_url( $id );
		}

		/**
		 * Filters a product URL before it is used in product-card data.
		 *
		 * @param string              $url Product URL.
		 * @param int                 $id Ecwid product ID.
		 * @param object              $product Raw Ecwid product object.
		 * @param array<string,mixed> $query Normalized query.
		 */
		$url = apply_filters( 'ran_shop_teaser_for_ecwid_product_url', $url, $id, $product, $query );
		$url = is_string( $url ) ? esc_url_raw( $url ) : '';

		if ( '' === $url || '' === $image_url ) {
			return array();
		}

		$card = array(
			'id'        => $id,
			'name'      => $name,
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Ecwid API response field.
			'price'     => isset( $product->defaultDisplayedPriceFormatted ) ? (string) $product->defaultDisplayedPriceFormatted : '',
			'image_url' => $image_url,
			'image_alt' => $this->get_product_image_alt( $product ),
			'url'       => $url,
			'enabled'   => $enabled,
			'in_stock'  => $in_stock,
		);

		/**
		 * Filters normalized product-card data before it is cached or rendered.
		 *
		 * Return an empty value to remove the product from the grid.
		 *
		 * @param array<string,mixed> $card Normalized card data.
		 * @param object              $product Raw Ecwid product object.
		 * @param array<string,mixed> $query Normalized query.
		 */
		$card = apply_filters( 'ran_shop_teaser_for_ecwid_product_card', $card, $product, $query );

		return $this->normalize_product_card( $card );
	}

	/**
	 * Find the address of a product's photo, trying the main one before the gallery.
	 *
	 * @param object $product Product from Ecwid.
	 * @return string Address, or an empty string when the product has no photo.
	 */
	private function get_product_image_url( $product ): string {
		foreach ( array( 'imageUrl', 'thumbnailUrl', 'originalImageUrl' ) as $field ) {
			if ( ! empty( $product->{$field} ) && is_string( $product->{$field} ) ) {
				return $product->{$field};
			}
		}

		if ( ! empty( $product->media->images ) && is_array( $product->media->images ) ) {
			foreach ( $product->media->images as $image ) {
				foreach ( array( 'imageOriginalUrl', 'imageUrl', 'thumbnailUrl' ) as $field ) {
					if ( ! empty( $image->{$field} ) && is_string( $image->{$field} ) ) {
						return $image->{$field};
					}
				}
			}
		}

		return '';
	}

	/**
	 * Find a description of a product's photo for people who can't see it.
	 *
	 * @param object $product Product from Ecwid.
	 * @return string Description, or an empty string when Ecwid has none.
	 */
	private function get_product_image_alt( $product ): string {
		if ( ! empty( $product->media->images ) && is_array( $product->media->images ) ) {
			foreach ( $product->media->images as $image ) {
				if ( ! empty( $image->alt ) && is_string( $image->alt ) ) {
					return $image->alt;
				}
			}
		}

		return '';
	}

	/**
	 * Choose what to show when Ecwid fails: the last good products, then any from the backup filter.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param string                                                           $message Reason for the failure, for editors.
	 * @param array<string,mixed>                                              $attributes Block attributes.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	private function fallback_response( array $query, $message, $attributes ): array {
		$last_good = get_transient( $this->last_good_cache_key( $query ) );

		if ( is_array( $last_good ) && ! empty( $last_good ) ) {
			return array(
				'products' => $last_good,
				'source'   => 'last-good-cache',
				'message'  => $message,
			);
		}

		return $this->backup_response( $query, $attributes, 'unavailable', $message, 'fallback-empty' );
	}

	/**
	 * Return backup products when there are any, and tell editors that's what they are.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param array<string,mixed>                                              $attributes Block attributes.
	 * @param string                                                           $reason Why they're needed: `unavailable` or `empty`.
	 * @param string                                                           $message Why the grid would be empty, for editors.
	 * @param string                                                           $source Source to report when there are no backup products.
	 * @return array{products:array<int,ProductCard>,source:string,message:string} Products, where they came from, and a message for editors.
	 */
	private function backup_response( array $query, $attributes, string $reason, $message, string $source ): array {
		$products = $this->backup_products( $query, $attributes, $reason );

		if ( ! empty( $products ) ) {
			$source  = 'backup-products';
			$message = __( 'These products are backups, supplied by code on your site.', 'ran-shop-teaser-for-ecwid' ) . ' ' . $message;
		}

		return array(
			'products' => $products,
			'source'   => $source,
			'message'  => $message,
		);
	}

	/**
	 * Get replacement products from other code on the site. The plugin has none of its own.
	 *
	 * They're never saved, so products from Ecwid replace them as soon as there are some.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @param array<string,mixed>                                              $attributes Block attributes.
	 * @param string                                                           $reason Why they're needed: `unavailable` or `empty`.
	 * @return list<ProductCard>
	 */
	private function backup_products( array $query, $attributes, string $reason ): array {
		/**
		 * Filters backup products used when the grid would otherwise be empty.
		 *
		 * Generic plugin runtime provides no site-specific products. Themes or
		 * companion plugins can return product-card arrays with id, name, price,
		 * image_url, image_alt, url, enabled, and in_stock keys.
		 *
		 * @param array<int,array<string,mixed>> $products Backup products.
		 * @param array<string,mixed>            $query Normalized query.
		 * @param array<string,mixed>            $attributes Block attributes.
		 * @param string                         $reason `unavailable` when Ecwid can't be reached and nothing is saved,
		 *                                               or `empty` when the category has no products to show.
		 */
		$products = apply_filters( 'ran_shop_teaser_for_ecwid_backup_products', array(), $query, $attributes, $reason );

		return array_slice( $this->normalize_product_cards( $products ), 0, $query['limit'] );
	}

	/**
	 * Clean a list of cards supplied by a filter, leaving out any that can't be shown.
	 *
	 * @param mixed $products List of cards, which should be an array.
	 * @return list<ProductCard>
	 */
	private function normalize_product_cards( $products ): array {
		if ( ! is_array( $products ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $products as $product ) {
			$card = $this->normalize_product_card( $product );

			if ( ! empty( $card ) ) {
				$normalized[] = $card;
			}
		}

		return $normalized;
	}

	/**
	 * Clean one card after filters have run, because a filter can return anything.
	 *
	 * @param mixed $product Card, which should be an array.
	 * @return ProductCard|array{} Card, or an empty array when it's disabled or its name, photo or address is missing.
	 */
	private function normalize_product_card( $product ): array {
		if ( ! is_array( $product ) ) {
			return array();
		}

		// Treat a field of the wrong type, such as a list, as missing.
		$product   = array_filter( $product, 'is_scalar' );
		$name      = sanitize_text_field( (string) ( $product['name'] ?? '' ) );
		$image_url = esc_url_raw( (string) ( $product['image_url'] ?? '' ) );
		$url       = esc_url_raw( (string) ( $product['url'] ?? '' ) );
		$enabled   = ! isset( $product['enabled'] ) || (bool) $product['enabled'];

		if ( ! $enabled || '' === $name || '' === $image_url || '' === $url ) {
			return array();
		}

		$image_alt = sanitize_text_field( (string) ( $product['image_alt'] ?? '' ) );

		// The name is next to the photo in the same link, so screen readers would say it twice.
		if ( $image_alt === $name ) {
			$image_alt = '';
		}

		return array(
			'id'        => absint( $product['id'] ?? 0 ),
			'name'      => $name,
			'price'     => sanitize_text_field( (string) ( $product['price'] ?? '' ) ),
			'image_url' => $image_url,
			'image_alt' => $image_alt,
			'url'       => $url,
			'enabled'   => $enabled,
			'in_stock'  => ! isset( $product['in_stock'] ) || (bool) $product['in_stock'],
		);
	}

	/**
	 * Name the saved copy that's used until it's due to be checked again.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return string
	 */
	private function fresh_cache_key( array $query ): string {
		return 'ran_shop_teaser_for_ecwid_fresh_' . md5( wp_json_encode( $query ) );
	}

	/**
	 * Name the copy that's kept for a week, in case Ecwid can't be reached.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return string
	 */
	private function last_good_cache_key( array $query ): string {
		return 'ran_shop_teaser_for_ecwid_last_' . md5( wp_json_encode( array( $query['store_id'], $query['category'], $query['limit'], $query['show_unavailable'] ) ) );
	}

	/**
	 * Name the record of a recent failure, which stops repeated requests.
	 *
	 * @param array{store_id:int,category:int,limit:int,show_unavailable:bool} $query Normalized query.
	 * @return string
	 */
	private function negative_cache_key( array $query ): string {
		return 'ran_shop_teaser_for_ecwid_fail_' . md5( wp_json_encode( $query ) );
	}
}
