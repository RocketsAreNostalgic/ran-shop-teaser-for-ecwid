<?php
/**
 * Product-grid integration tests.
 *
 * @package RAN_Shop_Teaser_For_Ecwid
 */

/**
 * Checks the block's registration and the HTML it produces.
 */
class RAN_Shop_Teaser_For_Ecwid_Product_Grid_Test extends WP_UnitTestCase {
	/**
	 * Provide a stable backup card without requiring external Ecwid access.
	 *
	 * @param array<int,array<string,mixed>> $products Backup cards.
	 * @return array<int,array<string,mixed>>
	 */
	public function backup_products( $products ) {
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
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'ran/shop-teaser-for-ecwid' ) );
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
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );

		$html = do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7' . $attribute . '} /-->' );

		$this->assertStringContainsString( $heading . 'class="ran-shop-teaser-for-ecwid-card__title"', $html );
		$this->assertStringContainsString( '</' . trim( $heading, '< ' ) . '>', $html );
	}

	/**
	 * Use the chosen title and price colors, and give each product one accessible link.
	 *
	 * @return void
	 */
	public function test_renders_chosen_colors_and_a_single_product_link() {
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );

		$markup = do_blocks(
			'<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":1,"showUnavailable":true,"titleColor":"#123456","priceColor":"#654321"} /-->'
		);

		remove_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );

		$this->assertSame( 1, substr_count( $markup, '<a ' ) );
		$this->assertStringContainsString( '--ran-shop-teaser-for-ecwid--title-color: #123456', $markup );
		$this->assertStringContainsString( '--ran-shop-teaser-for-ecwid--price-color: #654321', $markup );
		$this->assertStringContainsString( 'ran-shop-teaser-for-ecwid-card--unavailable', $markup );
		$this->assertStringContainsString( 'Unavailable', $markup );
	}

	/**
	 * Saved text settings, and the styles they should give the names and prices.
	 *
	 * @return array<string,array{0:array<string,string>,1:string,2:string}>
	 */
	public function text_settings() {
		return array(
			'nothing chosen'       => array( array(), 'font-style: normal', 'font-weight: default' ),
			'weight only'          => array( array( 'FontWeight' => '700' ), 'font-style: normal', 'font-weight: 700' ),
			'italic only'          => array( array( 'FontStyle' => 'italic' ), 'font-style: italic', 'font-weight: default' ),
			'weight and italic'    => array(
				array(
					'FontStyle'  => 'italic',
					'FontWeight' => '300',
				),
				'font-style: italic',
				'font-weight: 300',
			),
			'style not allowed'    => array( array( 'FontStyle' => 'oblique' ), 'font-style: normal', 'font-weight: default' ),
			'lowest line height'   => array( array( 'LineHeight' => '0.8' ), 'line-height: 0.8', 'font-style: normal' ),
			'exact line height'    => array( array( 'LineHeight' => '1.17777778' ), 'line-height: 1.17777778', 'font-style: normal' ),
			'highest line height'  => array( array( 'LineHeight' => '3' ), 'line-height: 3', 'font-style: normal' ),
			'line height too high' => array( array( 'LineHeight' => '9' ), 'line-height: 3', 'font-style: normal' ),
		);
	}

	/**
	 * Give the names and prices the saved weight, italics and line height.
	 *
	 * @dataProvider text_settings
	 *
	 * @param array<string,string> $settings Saved settings, without `title` or `price` in front.
	 * @param string               ...$expected Styles, without the start of the variable. The default weight differs between names and prices.
	 * @return void
	 */
	public function test_names_and_prices_use_the_saved_text_settings( $settings, ...$expected ) {
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );

		$default_weights = array(
			'title' => '800',
			'price' => '400',
		);

		foreach ( $default_weights as $text => $default_weight ) {
			$attributes = array( 'categoryId' => 7 );

			foreach ( $settings as $name => $value ) {
				$attributes[ $text . $name ] = $value;
			}

			$html = do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid ' . wp_json_encode( $attributes ) . ' /-->' );

			foreach ( $expected as $style ) {
				$style = str_replace( 'default', $default_weight, $style );
				$this->assertMatchesRegularExpression( '/--ran-shop-teaser-for-ecwid--' . $text . '-' . preg_quote( $style, '/' ) . '[;"]/', $html );
			}
		}
	}

	/**
	 * Show a block the same way when it still has saved settings that no longer exist.
	 *
	 * @return void
	 */
	public function test_removed_settings_in_a_saved_block_change_nothing() {
		add_filter( 'ran_shop_teaser_for_ecwid_backup_products', array( $this, 'backup_products' ) );

		$this->assertSame(
			do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"categoryId":7} /-->' ),
			do_blocks( '<!-- wp:ran/shop-teaser-for-ecwid {"sourceMode":"category","categoryId":7,"gridGap":1.5,"imageWidth":18} /-->' )
		);
	}
}
