=== Dragon Product Visibility for WooCommerce - Hide Products by User & Role ===

# Post-approval listing plan: Dragon Product Visibility for WooCommerce

For the first release after WordPress.org approves the plugin. Written 2026-12-05, before submission. The line above is the readme title for that release (72 characters); only the readme title line changes, the main file's Plugin Name stays as it is.

## Name and slug first

The Plugin Name today is "Dragon Product Visibility for WooCommerce", so WordPress.org would derive the slug dragon-product-visibility-for-woocommerce, while the folder, text domain, store product and this repo are dragon-product-visibility. The submission queue holds the plugin until the two agree. If the Plugin Name is changed to the bare "Dragon Product Visibility" before submission, the readme title line above has to be rewritten to start with that new name, followed by " - " and the same descriptor (a trailing "for WooCommerce" may then be added). If WordPress.org instead approves it under the longer slug, everything below that names the slug (reviews URL, wporg_slug, SVN) uses the slug WordPress.org assigned.

## Title descriptor

"Hide Products by User & Role", checked on 2026-12-05 against `api.wordpress.org/plugins/info/1.2/` (query_plugins):

- "hide products": 5,422 results, the largest phrase in this niche; Hide Categories and Products for WooCommerce (10,000) leads it.
- "hide products by user role": 1,471 results; Product Visibility by User Role for WooCommerce (6,000) is 2nd. "User & Role" also covers the per-customer rules this plugin adds: "hide products by customer" (3,162 results) has no visibility tool on page 1.
- No "WooCommerce" or "Woo" in the descriptor: Plugin Check's trademark check reads the whole readme title, and "WooCommerce" may appear only once, in "for WooCommerce", which the name already has. No "plugin".
- Not "Hide Products by User Role": that is the existing name Hide Products by User Role for WooCommerce (riaco-hide-products-by-user-role, 50).

## Review prompt

The plugin fires no value action yet, so the release adds two, each fired only on success:

- `do_action( 'dragonproductvisibility_rules_saved', $product_id )` in `Customer_Visibility::save_rules()` (includes/class-customer-visibility.php): keep the result of `self::apply()`, fire the action when `$result['saved']` is true and the mode is `whitelist` or `blacklist`, then return the result. That one place covers both the product screen's AJAX save and the classic product save.
- `do_action( 'dragonproductvisibility_bulk_rule_added' )` in `Bulk_Rules_Admin` (includes/admin/class-bulk-rules-admin.php), after `Bulk_Rules::save()` succeeds and before the redirect with `dpv_msg=added`.

Then stamp from the template, never by hand, from the workspace root:

```
bash tools/review-prompt/generate.sh dragon-product-visibility DragonProductVisibility dragonproductvisibility_ "Dragon Product Visibility for WooCommerce" "'dragonproductvisibility_rules_saved', 'dragonproductvisibility_bulk_rule_added'" "'manage_woocommerce'" product_page_dragonproductvisibility-rules "edit.php?post_type=product"
```

- Screen: the plugin's own screen is Products > Visibility Rules (menu slug `dragonproductvisibility-rules`, capability `manage_woocommerce`), screen id `product_page_dragonproductvisibility-rules`. The prompt shows there only, as the fleet rule says (own screen only), not on product edit screens.
- Known limit, accepted: the template's no-referer fallback is `admin_url( '<parent>?page=<slug>' )`, which here becomes edit.php?post_type=product?page=dragon-product-visibility and does not open the rules page. It is only used when the browser sends no referer; clicks from the rules page carry one. Fixing it means a template change that re-stamps the fleet, which is outside this release.
- The template builds the reviews URL from the code slug (dragon-product-visibility). If WordPress.org assigned another slug, stop and report instead of shipping a prompt that links to the wrong reviews page.
- Wire it like the fleet: require the class in Plugin::includes(), start it in Plugin::init() with the admin classes, and keep the stamped tests/ReviewPromptTest.php passing.

## Credits

None until a Lucide icon ships. The icon PNGs in `wporg-assets/dragon-product-visibility/` are the generic Dragon roundel, byte-identical across Product Visibility, Redirect Manager, Cron Manager and Email Log: a placeholder, not approved per-plugin art, and not drawn with Lucide. If a family icon is drawn later with `tools/animated-icon/fleet.py` (Lucide glyphs) and Rich approves it, the release that ships it adds the fleet's `== Credits ==` section (copy it from dragon-speed-doctor/readme.txt).

## Listing art

`wporg-assets/dragon-product-visibility/` holds banner-1544x500.png and banner-772x250.png (August 2026) and the placeholder icon PNGs. None is confirmed as approved: nothing goes to SVN assets until Rich says yes. Not part of the automated release.

## Store row

Set `products.wporg_slug` on the dragon-product-visibility store row to the slug WordPress.org assigns, so `dragoncore release` chains each release to SVN. Not plugin code: for the approval finisher or Rich.
