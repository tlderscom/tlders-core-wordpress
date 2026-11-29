# TLDers Core

Shared framework for all TLDers plugins: admin menu, settings, HTTP caching, domain helpers, rate limiting, the deals engine and the TLDers Pro feature gate.

## Free and Pro
Every TLDers plugin is complete and free. **TLDers Pro** is one optional add-on that adds Pro features to all of them, under one license. Core holds the shared rules, so every plugin behaves the same way:

- **One gate.** Plugins declare their Pro features in `Module::pro_features()` (id => label and description) and check them with `TLDers\Core\Features::can_use( 'feature-id' )`. That same check is used in screens, REST and AJAX handlers, form handlers and cron jobs, so hiding a button is never the only protection. Without TLDers Pro, every check returns `false`.
- **No Pro code in free plugins.** They only declare features; the code lives in TLDers Pro. TLDers Pro registers itself with `Features::set_provider()`, and only the first provider counts.
- **Upgrade UI:**
  - `Features::badge()` shows a "Pro" label.
  - `Features::locked( $id, $preview )` shows a box explaining a feature, with "Upgrade to Pro", or "Activate license" when Pro is installed but not licensed.
  - **TLDers → Free vs Pro** lists each active plugin's features.
  - One upgrade notice appears on TLDers screens only. "Not now" hides it for 90 days.
- **Helpers:**
  - `Features::denied( $id )` returns a 403 `WP_Error` for REST and AJAX.
  - `Features::require( $id )` stops a form handler.
  - `tlders_is_pro_active()` checks whether Pro is active at all.
- **Upgrade link:** set `TLDERS_PRO_URL` in `wp-config.php`, or use the `tlders_pro_upgrade_url` filter. The default is https://tlders.com/.
- **The filter can only remove.** The `tlders_can_use_feature` filter can switch a feature off, for example for some roles. It can never switch one on.

## Your data
Deleting a plugin keeps its data unless **Delete a TLDers plugin's data when the plugin is deleted** is ticked on the TLDers dashboard. Each plugin's `uninstall.php` reads the `tlders_delete_data` option.

**Requirements:** WordPress 6.5+, PHP 8.0+.

## Install
Copy this folder to `wp-content/plugins/tlders-core/` (the folder must be named `tlders-core`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.

Settings: **wp-admin → TLDers**.
