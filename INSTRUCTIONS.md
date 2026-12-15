# zenX Newsletter Signup — Instructions

## Install
Copy `JnsNewsletterSignup` to `zc_plugins/` (path
`zc_plugins/JnsNewsletterSignup/v1.0.0/`), then Admin > Modules >
Plugin Manager > install. This creates the
`<prefix>jns_newsletter_signups` table and the `ZENX_NEWSLETTER_*`
settings. Settings and subscribers: **Tools > Newsletter Signup**.

- Create your welcome coupon first (Discounts > Coupon Admin), then enter its
  code in Tools > Newsletter Signup. The code goes out **by email only** —
  never in the popup or on screen.
- "Code for new subscribers only" (default on): shoppers with order history,
  or an account older than their signup, receive a thank-you email with no
  code.
- Popup: homepage only by default, delay/exit-intent/close-cookie settings in
  the same screen. Known subscribers never see it.
- Export the list any time with the CSV link.

## Upgrade
Copy the new folder over `zc_plugins/JnsNewsletterSignup/`, then Plugin
Manager > Upgrade when prompted. Subscribers and settings are preserved.
Email uses your store's own mail settings; no third-party service.

## Uninstall / purge
Plugin Manager > uninstall removes the Tools menu entry; subscriber data
and settings are **kept** and reinstalling reuses them. Complete purge
SQL (subscriber table + `ZENX_NEWSLETTER_*` configuration, with your
`DB_PREFIX`) is in README.md; then delete
`zc_plugins/JnsNewsletterSignup/`.
