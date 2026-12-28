![RAN Shop Teaser for Ecwid. Your Ecwid products on any page or post.](https://raw.githubusercontent.com/RocketsAreNostalgic/ran-shop-teaser-for-ecwid/main/wordpress-org/assets/banner-1544x500.png)

# RAN Shop Teaser for Ecwid

**Overview** · Rockets Are Nostalgic

---

RAN Shop Teaser for Ecwid puts a few products from your Ecwid shop on any page or post. You choose a category, and the block shows each product's photo, name and price, with a link to buy it.

It suits a site that's mostly about something else, such as a museum, band or charity, where many visitors never open the shop page. When a price changes in Ecwid, or a product sells out, the page catches up by itself.

For example, a museum with a new exhibition might make an Ecwid category for the gifts that go with it, then add the block to the exhibition page:

![An exhibition page with four products below the text. Each has a photo, a name and a price.](https://raw.githubusercontent.com/RocketsAreNostalgic/ran-shop-teaser-for-ecwid/main/wordpress-org/assets/screenshot-1.jpg)

## What you need

- WordPress 6.5 or newer.
- PHP 8.0 or newer.
- An Ecwid shop on a plan that includes API access, which is how the block reads your products.
- The official Ecwid plugin, connected to your shop. A developer can [supply the details in code](#for-developers) instead.

## Install

1. Download `ran-shop-teaser-for-ecwid-<version>.zip` from [Releases](https://github.com/RocketsAreNostalgic/ran-shop-teaser-for-ecwid/releases). Don't use GitHub's **Source code** archives.
2. In WordPress, open **Plugins → Add Plugin → Upload Plugin**, upload the ZIP, and activate **RAN Shop Teaser for Ecwid**.

The plugin doesn't update itself. To update, upload the ZIP from a newer release the same way, and let WordPress replace the installed version. Your blocks keep their settings.

### Update from 1.3.2 or older

In version 1.4.0, the plugin's folder and its block have new names. WordPress installs it next to the old version instead of replacing it, and pages that still use the old block name show no products once the old version is gone. You need [WP-CLI](https://wp-cli.org/) for these steps:

1. Back up your database.
2. See how many places use the block. This doesn't change anything:

    ```sh
    wp search-replace 'wp:ran/ecwid-shop-teaser' 'wp:ran/shop-teaser-for-ecwid' --dry-run
    ```

3. If your site has code or CSS for the block, add the new names next to the old ones, so both versions work:

    - **Filters:** `ran_ecwid_shop_teaser_` is now `ran_shop_teaser_for_ecwid_`. The one that ended in `static_fallback_products` now ends in `backup_products`.
    - **CSS classes and variables:** `ran-ecwid-shop-teaser` is now `ran-shop-teaser-for-ecwid`.
    - **Block name:** `ran/ecwid-shop-teaser` is now `ran/shop-teaser-for-ecwid`. This matters if your code lists the blocks people can use.

4. Install and activate the new version. Leave the old one active for now, so your products stay on the page.
5. Change the name in your posts, pages, patterns, templates and widgets. If your theme's own files use the block, change it there too:

    ```sh
    wp search-replace 'wp:ran/ecwid-shop-teaser' 'wp:ran/shop-teaser-for-ecwid'
    ```

6. Deactivate and delete the old version, **RAN Ecwid Shop Teaser**.
7. Remove the old names from your code and CSS.
8. Run `wp cache flush`, then clear your page cache if you have one.

On multisite, add `--network` to both `search-replace` commands.

## Use

1. Edit a page or post, and add the **RAN Shop Teaser for Ecwid** block from the Widgets section.
2. In the block's settings, choose a category from **Ecwid category**. Your products should appear in the editor.
3. Choose how many products to show, from 1 to 24.

The list of categories includes any that you've hidden in your shop, so you can make a category only for this block. If the list can't be loaded, or your shop has 1,000 categories or more, you can enter the category's ID instead. Contributors always enter the ID, because the list is only for people who can publish posts.

The block starts with your theme's fonts and colors, and shows product names in capitals. In its settings you can change the heading level and capitals of the names, the shape of the photos, the width of the cards, the space between them, and the size, weight and color of the names and prices. You can also make the names and prices italic.

Your site keeps a copy of your products, so it can take about an hour to notice a change in Ecwid. To see it sooner, open the page in the editor, select the block and choose **Refresh Ecwid data**. The button is there for anyone who can publish posts.

## For developers

You can use the block without the Ecwid plugin by supplying the store ID and API token in code. Keep the token out of your theme, for example in a constant in `wp-config.php`:

```php
add_filter( 'ran_shop_teaser_for_ecwid_store_id', fn() => 1234567 );
add_filter( 'ran_shop_teaser_for_ecwid_token', fn() => MY_ECWID_TOKEN );
```

These filters change what the block shows:

- `ran_shop_teaser_for_ecwid_query_args`: the category, the number of products, and whether to include unavailable ones.
- `ran_shop_teaser_for_ecwid_product_url`: the address that a product links to.
- `ran_shop_teaser_for_ecwid_product_card`: a product's details. Return an empty value to leave the product out.
- `ran_shop_teaser_for_ecwid_backup_products`: backup products to show when the block would otherwise be empty. See [Backup products](#backup-products).

Changes from the URL and card filters are saved with the products, so choose **Refresh Ecwid data** after you edit them.

### Backup products

The filter runs for one of two reasons:

- `unavailable`: Ecwid can't be reached, and there are no saved products for the block.
- `empty`: Ecwid answered, but the category has nothing to show. It may be empty or sold out, for example.

This example leaves category 123 empty, and shows one item everywhere else:

```php
function example_backup_products( $products, $query, $attributes, $reason ) {
	if ( 123 === $query['category'] ) {
		return $products;
	}

	if ( 'unavailable' === $reason ) {
		return array(
			array(
				'name'      => 'Order by phone',
				'image_url' => 'https://example.com/images/phone.jpg',
				'url'       => 'https://example.com/contact/',
			),
		);
	}

	return array(
		array(
			'name'      => 'Gift card',
			'price'     => '$25.00',
			'image_url' => 'https://example.com/images/gift-card.jpg',
			'url'       => 'https://example.com/shop/gift-card/',
		),
	);
}
add_filter( 'ran_shop_teaser_for_ecwid_backup_products', 'example_backup_products', 10, 4 );
```

Each product needs a `name`, an `image_url` and a `url`, and is left out without them. You can also set its `id`, `price`, `image_alt`, `enabled` and `in_stock`. A product with `enabled` set to `false` is left out too. The block shows no more than its **Maximum products** setting. Backup products aren't saved, so real ones return as soon as the block gets some from Ecwid. The filter runs on every page view while the block would be empty, so keep its code quick. In the editor, a message above the preview says when they're showing.

To style the block in your theme, use the classes that start with `ran-shop-teaser-for-ecwid`.

## Limits worth knowing first

- **Products that don't appear:** the block leaves out products without a photo, and products that are turned off in Ecwid. It also leaves out products that are sold out, unless you turn on **Show unavailable products**. If your Ecwid settings hide sold-out products across the whole shop, they stay hidden here too.
- **Choosing products:** you choose a category, not single products. Each block has one category, and a page can have more than one block.
- **No shop pages:** the block doesn't add a shop page, a cart or a checkout. Ecwid still does all of that.
- **If Ecwid can't be reached:** visitors see the last products the block loaded, for up to a week. After that, or if nothing was saved, they see nothing, unless your code supplies [backup products](#backup-products). They never see an error, but people who can edit posts see a message that says why the block is empty.
- **On multisite:** each site shows products from the shop in its own Ecwid settings.
- **Deleting the plugin:** the products disappear from your pages, and your shop doesn't change. The plugin has no settings to remove, and its saved copies expire by themselves.
- **Privacy:** your site sends Ecwid your store ID, your API token, the category, how many products to show and the address of your shop page. When you edit the block, it also asks for the names of your categories. It doesn't send anything about your visitors, and it never shows them the token. Product photos load straight from the address Ecwid gives for each one, so each visitor's browser contacts that server, which can see their IP address. You're responsible for your own Ecwid account and for telling your visitors about this. See Ecwid's [terms of service](https://www.ecwid.com/terms-of-service) and [privacy policy](https://www.ecwid.com/privacy-policy).

## Where next

- [Quality checks](https://github.com/RocketsAreNostalgic/ran-shop-teaser-for-ecwid/blob/main/QUALITY.md): how to run the checks on your own computer.
- [Releases](https://github.com/RocketsAreNostalgic/ran-shop-teaser-for-ecwid/blob/main/RELEASE.md): how a version is built and published.
- [Support](https://github.com/RocketsAreNostalgic/.github/blob/main/SUPPORT.md): what to include in a question or bug report, and what to leave out.
- [Contributing](https://github.com/RocketsAreNostalgic/.github/blob/main/CONTRIBUTING.md): how to report issues and suggest changes.
- [Security](https://github.com/RocketsAreNostalgic/.github/blob/main/SECURITY.md): how to report a security problem privately.

## License

Licensed under [GPL-2.0-or-later](LICENSE), including the images. Rockets Are Nostalgic™ and our logos are our trademarks, and the license doesn't give permission to use them as your own brand. This project is independent, and isn't affiliated with or endorsed by WordPress, Ecwid or Lightspeed.
