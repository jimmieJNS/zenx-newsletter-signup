# zenX Newsletter Signup — Instructions

Install: copy `ZenxNewsletterSignup` to `zc_plugins/`, then Admin > Modules >
Plugin Manager > install. Settings and subscribers: **Tools > Newsletter
Signup**.

- Create your welcome coupon first (Discounts > Coupon Admin), then enter its
  code in Tools > zenX Newsletter Signup. The code goes out **by email only** —
  never in the popup or on screen.
- "Code for new subscribers only" (default on): shoppers with order history,
  or an account older than their signup, receive a thank-you email with no
  code.
- Popup: homepage only by default, delay/exit-intent/close-cookie settings in
  the same screen. Known subscribers never see it.
- Export the list any time with the CSV link.
- Uninstall keeps subscriber data; purge SQL is in README.md.

## Upgrading from v1.0.1 or earlier (plugin renamed in v1.0.2)

v1.0.2 ships under the new plugin folder `ZenxNewsletterSignup` (earlier releases used a different folder name). Upload `zc_plugins/ZenxNewsletterSignup/v1.0.6/`, then install it in Admin > Modules > Plugin Manager. The installer migrates the old registration automatically: the old plugin entry and admin page are removed, admin-profile access moves to the new zenX Newsletter Signup page, and stored setting helpers are rewritten to the new names. Configuration keys, tables, settings and data are unchanged, so no setup is lost. After the new version shows as installed and enabled, delete the old plugin folder from `zc_plugins/`.

## v1.0.4 (2026-12-23)

Zen Cart 2.0.0-2.2.3 compatibility: manifest widened; installer already used direct SQL only. Installer executeUpgrade() signature made compatible with the 2.0.0 parent (optional $oldVersion).


## v1.0.5 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall keeps this plugin's setting values on purpose so a reinstall restores them; the Configuration section is hidden (visible = 0) while uninstalled. To purge completely, delete the plugin's configuration keys and its configuration group row (see the purge notes in this file).

## v1.0.6 (2026-12-30)

Branded welcome email (coupon code panel wording unchanged, shop button, unsubscribe link) and branded store notification; plain-text part unchanged. No settings or data changes.

## v1.0.7 (2026-12-30)

Hardcoded-settings audit: package popup/discount defaults are now general (no offer promised until the shop sets its own wording); welcome subject/body (with and without code) and max signups per connection per hour are settings with defaults shown. Existing shop settings/behavior unchanged.
