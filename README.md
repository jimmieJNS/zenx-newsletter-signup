# zenX Newsletter Signup v1.0.7

Your own newsletter signup list — no Mailchimp or other third-party service.

- Homepage popup (delay + exit intent, close/subscribe cookies, suppressed for
  known subscribers) with vanilla CSS/JS, no template dependency.
- Signup endpoint with honeypot, per-IP rate limit, duplicate handling,
  re-subscribe after unsubscribe, and Zen Cart `customers_newsletter` sync.
- Optional welcome coupon: the code is **sent by email only**. It is never
  shown on screen, in the popup, or in any AJAX response. With
  "new subscribers only" on, existing customers (any order history, or an
  account created before they subscribed) get a plain thank-you email with
  no code.
- Unsubscribe link in the welcome email (token, POST-confirm page).
- Store-owner notification email per signup.
- Admin: Tools > zenX Newsletter Signup — subscriber list, search, CSV export,
  unsubscribe/reactivate/delete, and all settings.
- Legacy footer signup forms from earlier zenX versions are intercepted
  and routed through the plugin automatically.

## Install

1. Copy `ZenxNewsletterSignup` into `zc_plugins/` so the plugin lives at
   `zc_plugins/ZenxNewsletterSignup/v1.0.6/`.
2. Admin > Modules > Plugin Manager > install **zenX Newsletter Signup**.
3. Tools > zenX Newsletter Signup: set the welcome coupon code (create the coupon
   first under Discounts > Coupon Admin), popup wording, and notify email.
   Never put the coupon code in the popup headline or text.
4. Test a signup on the storefront and confirm the welcome email arrives.

Requires Zen Cart 2.0.0 through 2.2.3 (PHP 8.0+; Zen Cart 2.2.x itself requires PHP 8.2+). Encapsulated, no core edits.
GPL-2.0. Subscriber table: `<prefix>zenx_newsletter_signups` (an existing
table of that name is adopted, data preserved).

## Upgrading from v1.0.1 or earlier (plugin renamed in v1.0.2)

v1.0.2 ships under the new plugin folder `ZenxNewsletterSignup` (earlier releases used a different folder name). Upload `zc_plugins/ZenxNewsletterSignup/v1.0.6/`, then install it in Admin > Modules > Plugin Manager. The installer migrates the old registration automatically: the old plugin entry and admin page are removed, admin-profile access moves to the new zenX Newsletter Signup page, and stored setting helpers are rewritten to the new names. Configuration keys, tables, settings and data are unchanged, so no setup is lost. After the new version shows as installed and enabled, delete the old plugin folder from `zc_plugins/`.

## Uninstall

Plugin Manager > uninstall. The Tools menu entry is removed; subscriber
data and settings are kept. Complete purge:

```sql
DROP TABLE IF EXISTS <prefix>zenx_newsletter_signups;
DELETE FROM configuration WHERE configuration_key LIKE 'ZENX_NEWSLETTER_%';
DELETE FROM configuration_group WHERE configuration_group_title = 'zenX Newsletter Signup';
```

Then delete `zc_plugins/ZenxNewsletterSignup`.

## v1.0.4 (2026-12-23)

Zen Cart 2.0.0-2.2.3 compatibility: manifest widened; installer already used direct SQL only. Installer executeUpgrade() signature made compatible with the 2.0.0 parent (optional $oldVersion).


## v1.0.5 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall keeps this plugin's setting values on purpose so a reinstall restores them; the Configuration section is hidden (visible = 0) while uninstalled. To purge completely, delete the plugin's configuration keys and its configuration group row (see the purge notes in this file).

## v1.0.6 (2026-12-30)

Branded welcome email (coupon code panel wording unchanged, shop button, unsubscribe link) and branded store notification; plain-text part unchanged. No settings or data changes.

## v1.0.7 (2026-12-30)

Hardcoded-settings audit: package popup/discount defaults are now general (no offer promised until the shop sets its own wording); welcome subject/body (with and without code) and max signups per connection per hour are settings with defaults shown. Existing shop settings/behavior unchanged.
