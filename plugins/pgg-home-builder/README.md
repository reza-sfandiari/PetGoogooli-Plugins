# PetGoogooli Home Builder 2.7.144

Public-source variant of the WordPress/WooCommerce storefront plugin. Requires WordPress 6.1+ and PHP 7.4+; WooCommerce is needed for shop and cart functionality. Some integrations are specific to WoodMart or Elementor.

Install a ZIP containing the single top-level `pgg-home-builder/` folder. Configure slides, imagery and location links in the plugin settings; merchant-specific media and campaign links are not bundled. The blog uses the configured link or WordPress Posts page, then falls back to the local Persian blog slug. The logo uses the plugin setting or the WordPress theme logo.

For staging, set WordPress' `WP_ENVIRONMENT_TYPE` to `staging` in your own site's configuration. Existing links pointing at another installation are rewritten only when you explicitly add the old hostnames through the `pgg_home_internal_hosts` WordPress filter. Pass hostnames only, not URLs. Leave unspecified hosts unchanged.

The public variant does not include internal deployment notes, merchant-specific coupon codes/terms and their dedicated landing or presets, or the bundled third-party logo; define campaigns in the admin panel. optional payment badges use the logo provided by the installed gateway or a text/icon fallback. The original store build is not modified.
