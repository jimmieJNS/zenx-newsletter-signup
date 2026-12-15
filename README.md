# zenX Newsletter Signup v1.0.0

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
- Admin: Tools > Newsletter Signup — subscriber list, search, CSV export,
  unsubscribe/reactivate/delete, and all settings.
- Legacy footer forms posting to `jns-newsletter-signup.php` are intercepted
  and routed through the plugin automatically.

## Install

1. Copy `JnsNewsletterSignup` into `zc_plugins/` so the plugin lives at
   `zc_plugins/JnsNewsletterSignup/v1.0.0/`.
2. Admin > Modules > Plugin Manager > install **zenX Newsletter Signup**.
3. Tools > Newsletter Signup: set the welcome coupon code (create the coupon
   first under Discounts > Coupon Admin), popup wording, and notify email.
   Never put the coupon code in the popup headline or text.
4. Test a signup on the storefront and confirm the welcome email arrives.

Requires Zen Cart 2.2.0–2.2.2, PHP 8.2+. Encapsulated, no core edits.
GPL-2.0. Subscriber table: `<prefix>jns_newsletter_signups` (an existing
table of that name is adopted, data preserved).

## Upgrade

Copy the new `JnsNewsletterSignup` folder over
`zc_plugins/JnsNewsletterSignup/`, then Plugin Manager > Upgrade when
prompted. Schema/settings creation is idempotent: the subscriber table
and the `ZENX_NEWSLETTER_*` configuration keys (under the
"zenX Newsletter Signup" configuration group) are created only if
missing, so subscribers, settings and the welcome coupon code are
preserved. Email is sent through your store's own mail settings; no
third-party mailing service is contacted.

## Uninstall

Plugin Manager > uninstall. The Tools menu entry is removed; subscriber
data and settings are kept. Complete purge:

```sql
DROP TABLE IF EXISTS <prefix>jns_newsletter_signups;
DELETE FROM <prefix>configuration WHERE configuration_key LIKE 'ZENX_NEWSLETTER_%';
DELETE FROM <prefix>configuration_group WHERE configuration_group_title = 'zenX Newsletter Signup';
```

Then delete `zc_plugins/JnsNewsletterSignup`.
