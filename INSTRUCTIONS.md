# zenX Newsletter Signup — Instructions

Install: copy `JnsNewsletterSignup` to `zc_plugins/`, then Admin > Modules >
Plugin Manager > install. Settings and subscribers: **Tools > Newsletter
Signup**.

- Create your welcome coupon first (Discounts > Coupon Admin), then enter its
  code in Tools > Newsletter Signup. The code goes out **by email only** —
  never in the popup or on screen.
- "Code for new subscribers only" (default on): shoppers with order history,
  or an account older than their signup, receive a thank-you email with no
  code.
- Popup: homepage only by default, delay/exit-intent/close-cookie settings in
  the same screen. Known subscribers never see it.
- Export the list any time with the CSV link.
- Uninstall keeps subscriber data; purge SQL is in README.md.
