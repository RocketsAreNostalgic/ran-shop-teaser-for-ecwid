<?php
/**
 * Product-grid integration tests.
 *
 * @package RAN_Ecwid_Shop_Teaser
 */

/**
 * Checks the block's registration and the HTML it produces.
 */
class RAN_Ecwid_Shop_Teaser_Product_Grid_Test extends WP_UnitTestCase {
	/**
	 * Provide a stable fallback card without requiring external Ecwid access.
	 *
	 * @param array<int,array<string,mixed>> $products Fallback cards.
	 * @return array<int,array<string,mixed>>
	 */
	public function fallback_products( $products ) {
		return array(
			array(
				'id'        => 1,
				'name'      => 'Test product',
				'price'     => '$10.00',
				'image_url' => 'https://example.com/product.jpg',
				'image_alt' => 'A test product image',
				'url'       => 'https://example.com/product/',
				'enabled'   => true,
				'in_stock'  => false,
			),
		);
	}

	/**
	 * Ensure the compiled metadata registers the expected public block name.
	 *
	 * @return void
	 */
	public function test_registers_the_public_block_name() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'ran/ecwid-shop-teaser' ) );
	}

	/**
	 * Saved heading levels, and the headings they should give.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function heading_levels() {
		return array(
			'default'     => array( '', '<h3 ' ),
			'chosen'      => array( ',"headingLevel":2', '<h2 ' ),
			'not allowed' => array( ',"headingLevel":1', '<h3 ' ),
		);
	}

	/**
	 * Show product names at the chosen heading level.
	 *
	 * @dataProvider heading_levels
	 *
	 * @param string $attribute Heading level in the saved block.
	 * @param string $heading Start of the expected heading.
	 * @return void
	 */
	public function test_product_names_use_the_chosen_heading_level( $attribute, $heading ) {
		add_filter( 'ran_ecwid_shop_teaser_static_fallback_products', array( $this, 'fallback_products' ) );

		$html = do_blocks( '<!-- wp:ran/ecwid-shop-teaser {"categoryId":7' . $attribute . '} /-->' );

		$this->assertStringContainsString( $heading . 'class="ran-ecwid-shop-teaser-card__title"', $html );
		$this->assertStringContainsString( '</' . trim( $heading, '< ' ) . '>', $html );
	}

	/**
	 * Use the chosen title and price colors, and give each product one accessible link.
	 *
	 * @return void
	 */
	public function test_renders_chosen_colors_and_a_single_product_link() {
		add_filter( 'ran_ecwid_shop_teaser_static_fallback_products', array( $this, 'fallback_products' ) );

		$markup = do_blocks(
			'<!-- wp:ran/ecwid-shop-teaser {"categoryId":1,"showUnavailable":true,"titleColor":"#123456","priceColor":"#654321"} /-->'
		);

		remove_filter( 'ran_ecwid_shop_teaser_static_fallback_products', array( $this, 'fallback_products' ) );

		$this->assertSame( 1, substr_count( $markup, '<a ' ) );
		$this->assertStringContainsString( '--ran-ecwid-shop-teaser--title-color: #123456', $markup );
		$this->assertStringContainsString( '--ran-ecwid-shop-teaser--price-color: #654321', $markup );
		$this->assertStringContainsString( 'ran-ecwid-shop-teaser-card--unavailable', $markup );
		$this->assertStringContainsString( 'Unavailable', $markup );
	}
}
