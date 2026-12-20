<?php
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX Newsletter Signup',
    'pluginDescription' => 'Own newsletter signup list with homepage popup: email capture with honeypot and rate limit, welcome email with optional coupon code (sent by email only, never shown on screen or in the popup), new-subscriber-only coupon gating, unsubscribe link, admin subscriber list with CSV export, and store-owner notification. No third-party mailing service required.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v220', 'v221', 'v222'],
    'changelog' => 'v1.0.2 2026-12-17: plugin folder and internal names renamed to zenX (ZenxNewsletterSignup folder, zenx_* classes/functions/admin page/CSS/JS/session/language names), with installer migration from the pre-rename registration, admin page and stored setting helpers - configuration keys, tables, settings and data unchanged, delete the old plugin folder after installing; v1.0.1 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-14',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-newsletter-signup',
    'pluginGroups' => [],
];
