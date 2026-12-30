<?php
return [
    'pluginVersion' => 'v1.0.6',
    'pluginName' => 'zenX Newsletter Signup',
    'pluginDescription' => 'Own newsletter signup list with homepage popup: email capture with honeypot and rate limit, welcome email with optional coupon code (sent by email only, never shown on screen or in the popup), new-subscriber-only coupon gating, unsubscribe link, admin subscriber list with CSV export, and store-owner notification. No third-party mailing service required.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.6 2026-12-30: Branded welcome email (coupon code panel wording unchanged, shop button, unsubscribe link) and branded store notification; plain-text part unchanged. No settings or data changes. v1.0.5 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.4 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility: manifest widened; installer already used direct SQL only. Installer executeUpgrade() signature made compatible with the 2.0.0 parent (optional $oldVersion). No settings or data changes. v1.0.3 2026-12-21: admin layout only, same style as the other zenX modules - sticky big tabs (Subscribers / Popup & Signup / Welcome & Notify) each its own page, settings in collapsible sections with labels/help left and fields right, settings search, expand/collapse, sticky save bar with unsaved-changes warning, subscriber count chips and status badges, dark/light readable. No settings, data, handlers or signup behavior changes. v1.0.2 2026-12-17: plugin folder and internal names renamed to zenX (ZenxNewsletterSignup folder, zenx_* classes/functions/admin page/CSS/JS/session/language names), with installer migration from the pre-rename registration, admin page and stored setting helpers - configuration keys, tables, settings and data unchanged, delete the old plugin folder after installing; v1.0.1 2026-12-17: database tables renamed to zenx_ prefix (installer migrates legacy table names preserving data; uninstall/purge lists zenx_ tables only). v1.0.0 initial release 2026-12-14',
    'github_repo' => 'https://github.com/jimmieJNS/zenx-newsletter-signup',
    'pluginGroups' => [],
];
