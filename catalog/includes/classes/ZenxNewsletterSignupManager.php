<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Newsletter Signup manager.
 * Own signup list + welcome email. The welcome coupon code is sent by
 * EMAIL ONLY: it is never included in any on-screen/AJAX response and
 * never rendered into the popup, so it cannot be scraped from the page.
 */
class ZenxNewsletterSignupManager
{
    public static function table(): string
    {
        return (defined('DB_PREFIX') ? DB_PREFIX : '') . 'zenx_newsletter_signups';
    }

    public static function defaults(): array
    {
        return [
            'ZENX_NEWSLETTER_ENABLED' => '1',
            'ZENX_NEWSLETTER_POPUP_ENABLED' => '1',
            'ZENX_NEWSLETTER_POPUP_HOMEPAGE_ONLY' => '1',
            'ZENX_NEWSLETTER_POPUP_DELAY' => '8',
            'ZENX_NEWSLETTER_POPUP_EXIT_INTENT' => '1',
            'ZENX_NEWSLETTER_POPUP_CLOSE_DAYS' => '30',
            // General defaults: no offer is promised until the shop
            // sets its own headline/text/discount wording in Settings.
            'ZENX_NEWSLETTER_POPUP_HEADLINE' => 'Join our mailing list',
            'ZENX_NEWSLETTER_POPUP_TEXT' => 'Get specials and new products by email.',
            'ZENX_NEWSLETTER_POPUP_BUTTON' => 'Sign Up',
            'ZENX_NEWSLETTER_COUPON_CODE' => '',
            'ZENX_NEWSLETTER_DISCOUNT_TEXT' => '',
            'ZENX_NEWSLETTER_WELCOME_SUBJECT' => '',
            'ZENX_NEWSLETTER_WELCOME_SUBJECT_CODE' => '',
            'ZENX_NEWSLETTER_WELCOME_BODY' => '',
            'ZENX_NEWSLETTER_WELCOME_BODY_CODE' => '',
            'ZENX_NEWSLETTER_MAX_PER_HOUR' => '10',
            'ZENX_NEWSLETTER_NEW_ONLY' => '1',
            'ZENX_NEWSLETTER_NOTIFY_EMAIL' => '',
        ];
    }

    public static function setting(string $key): string
    {
        $defaults = self::defaults();
        if (defined($key)) return (string)constant($key);
        return $defaults[$key] ?? '';
    }

    /** Editable wording; blank setting = general default.
     *  Placeholders: {discount} {code} {store_name} {store_url} {unsubscribe_url}. */
    public static function wording(string $key, string $default, array $vars = []): string
    {
        $v = trim(self::setting($key));
        if ($v === '') $v = $default;
        return $vars ? strtr($v, $vars) : $v;
    }

    public static function ensureSchema(): void
    {
        global $db;
        $t = self::table();
        $db->Execute("CREATE TABLE IF NOT EXISTS $t (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(254) NOT NULL,
            source VARCHAR(50) NOT NULL DEFAULT 'popup',
            status VARCHAR(20) NOT NULL DEFAULT 'subscribed',
            unsubscribe_token CHAR(64) NOT NULL DEFAULT '',
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            welcome_sent_at DATETIME NULL,
            notified_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY email (email),
            KEY status (status),
            KEY ip_created (ip_address, created_at)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        // Settings live in the configuration table under their own group.
        $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Newsletter Signup' LIMIT 1");
        if ($group->EOF) {
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION_GROUP
                . " (configuration_group_title, configuration_group_description, sort_order, visible)"
                . " VALUES ('zenX Newsletter Signup', 'zenX Newsletter Signup settings', 1, 0)");
            $groupId = (int)$db->insert_ID();
        } else {
            $groupId = (int)$group->fields['configuration_group_id'];
        }
        $sort = 0;
        foreach (self::defaults() as $key => $value) {
            $sort++;
            $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
            if ($exists->EOF) {
                $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
                    . " (configuration_title, configuration_key, configuration_value, configuration_description, configuration_group_id, sort_order, date_added)"
                    . " VALUES ('" . zen_db_input($key) . "', '" . zen_db_input($key) . "', '"
                    . zen_db_input($value) . "', '', " . $groupId . ", " . $sort . ", NOW())");
            }
        }
    }

    public static function saveSetting(string $key, string $value): void
    {
        global $db;
        if (!array_key_exists($key, self::defaults())) return;
        self::ensureSchema();
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
            . zen_db_input($value) . "', last_modified = NOW() WHERE configuration_key = '"
            . zen_db_input($key) . "'");
    }

    /** Existing customer with orders, or account created before signup, is not "new". */
    public static function eligibleForWelcomeCode(string $email, ?string $signupCreatedAt): bool
    {
        global $db;
        if (self::setting('ZENX_NEWSLETTER_NEW_ONLY') !== '1') return true;
        $cust = $db->Execute("SELECT customers_id, customers_info_date_account_created FROM "
            . TABLE_CUSTOMERS . " c LEFT JOIN " . TABLE_CUSTOMERS_INFO
            . " ci ON ci.customers_info_id = c.customers_id WHERE c.customers_email_address = '"
            . zen_db_input($email) . "' LIMIT 1");
        if ($cust->EOF) return true; // no account yet = new
        $orders = $db->Execute("SELECT COUNT(*) AS c FROM " . TABLE_ORDERS
            . " WHERE customers_id = " . (int)$cust->fields['customers_id']);
        if ((int)$orders->fields['c'] > 0) return false;
        $accountCreated = (string)($cust->fields['customers_info_date_account_created'] ?? '');
        if ($signupCreatedAt !== null && $accountCreated !== '' && $signupCreatedAt > $accountCreated) return false;
        return true;
    }

    /**
     * @return array{ok:bool,message:string}
     * The message NEVER contains the coupon code (email-only rule).
     */
    public static function signup(string $email, string $source, string $ip, string $ua, bool $honeypot): array
    {
        global $db;
        $discount = self::setting('ZENX_NEWSLETTER_DISCOUNT_TEXT');
        if (self::setting('ZENX_NEWSLETTER_ENABLED') !== '1') {
            return ['ok' => false, 'message' => 'Newsletter signup is currently unavailable.'];
        }
        if ($honeypot) {
            return ['ok' => true, 'message' => 'Thanks for signing up! Check your email for your ' . $discount . ' code.'];
        }
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Please enter a valid email address.'];
        }
        $source = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $source) ?: 'popup', 0, 50);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) $ip = '';
        $ua = substr($ua, 0, 255);
        self::ensureSchema();
        $t = self::table();
        $recent = $db->Execute("SELECT COUNT(*) AS c FROM $t WHERE ip_address = '" . zen_db_input($ip)
            . "' AND ip_address <> '' AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $maxPerHour = max(1, (int)self::setting('ZENX_NEWSLETTER_MAX_PER_HOUR'));
        if ((int)$recent->fields['c'] >= $maxPerHour) {
            return ['ok' => false, 'message' => 'Too many signups from this connection. Please try again later.'];
        }
        $row = $db->Execute("SELECT id, status, unsubscribe_token, welcome_sent_at, created_at FROM $t WHERE email = '"
            . zen_db_input($email) . "' LIMIT 1");
        $exists = !$row->EOF;
        if ($exists && $row->fields['status'] === 'subscribed' && !empty($row->fields['welcome_sent_at'])) {
            return ['ok' => true, 'message' => 'You are already signed up. Check your email for your ' . $discount . ' code.'];
        }
        if (!$exists) {
            $token = bin2hex(random_bytes(32));
            $db->Execute("INSERT INTO $t (email, source, status, unsubscribe_token, ip_address, user_agent, created_at, updated_at)"
                . " VALUES ('" . zen_db_input($email) . "', '" . zen_db_input($source) . "', 'subscribed', '"
                . $token . "', '" . zen_db_input($ip) . "', '" . zen_db_input($ua) . "', NOW(), NOW())");
            $id = (int)$db->insert_ID();
            $signupCreatedAt = date('Y-m-d H:i:s');
        } else {
            $id = (int)$row->fields['id'];
            $token = (string)$row->fields['unsubscribe_token'];
            if ($token === '') $token = bin2hex(random_bytes(32));
            $signupCreatedAt = (string)$row->fields['created_at'];
            $db->Execute("UPDATE $t SET status = 'subscribed', source = '" . zen_db_input($source)
                . "', unsubscribe_token = '" . $token . "', ip_address = '" . zen_db_input($ip)
                . "', updated_at = NOW() WHERE id = " . $id);
        }
        // Sync Zen Cart's own newsletter flag / clear unsubscriber record.
        $db->Execute("UPDATE " . TABLE_CUSTOMERS . " SET customers_newsletter = '1' WHERE customers_email_address = '"
            . zen_db_input($email) . "'");
        $unsub = $db->Execute("SHOW TABLES LIKE '" . DB_PREFIX . "zenx_unsubscribers'");
        if (!$unsub->EOF) {
            $db->Execute("DELETE FROM " . DB_PREFIX . "zenx_unsubscribers WHERE email_address = '" . zen_db_input($email) . "'");
        }
        $code = trim(self::setting('ZENX_NEWSLETTER_COUPON_CODE'));
        $eligible = $code !== '' && self::eligibleForWelcomeCode($email, $signupCreatedAt);
        $storeName = defined('STORE_NAME') ? STORE_NAME : 'Our Store';
        $fromEmail = defined('EMAIL_FROM') ? EMAIL_FROM : (defined('STORE_OWNER_EMAIL_ADDRESS') ? STORE_OWNER_EMAIL_ADDRESS : '');
        $base = (defined('HTTPS_SERVER') ? HTTPS_SERVER : HTTP_SERVER) . DIR_WS_CATALOG;
        $unsubscribeUrl = $base . 'index.php?main_page=newsletter_unsubscribe&token=' . $token;
        $welcomeVars = ['{discount}' => $discount, '{code}' => $code, '{store_name}' => $storeName,
                        '{store_url}' => $base, '{unsubscribe_url}' => $unsubscribeUrl];
        if ($eligible) {
            $body = self::wording('ZENX_NEWSLETTER_WELCOME_BODY_CODE',
                "Thanks for signing up!\n\nYour {discount} code is: {code}\n\nUse it at checkout at {store_url}\n\n{store_name}\n{store_url}\n\nDon't want these emails? Unsubscribe: {unsubscribe_url}\n",
                $welcomeVars);
        } else {
            $body = self::wording('ZENX_NEWSLETTER_WELCOME_BODY',
                "Thanks for signing up!\n\nYou're on the list for specials and new products.\n\n{store_name}\n{store_url}\n\nDon't want these emails? Unsubscribe: {unsubscribe_url}\n",
                $welcomeVars);
        }
        $welcomeSent = false;
        if (defined('SEND_EMAILS') && SEND_EMAILS === 'true' && function_exists('zen_mail')) {
            $paras = ['Thanks for signing up!'];
            if ($eligible) {
                $paras[] = 'Your ' . $discount . ' code is: ' . $code;
                $paras[] = 'Use it at checkout.';
            } else {
                $paras[] = "You're on the list for specials and new products.";
            }
            $paras[] = "Don't want these emails? Unsubscribe: " . $unsubscribeUrl;
            $welcomeHtml = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
                'Welcome' . ($eligible ? ' — your ' . $discount . ' code' : ''),
                $paras, [], ['Shop now' => $base])];
            $welcomeSubject = $eligible
                ? self::wording('ZENX_NEWSLETTER_WELCOME_SUBJECT_CODE', 'Thanks for signing up - your {discount} code', $welcomeVars)
                : self::wording('ZENX_NEWSLETTER_WELCOME_SUBJECT', 'Thanks for signing up', $welcomeVars);
            $welcomeSent = (bool)zen_mail('', $email, $welcomeSubject,
                $body, $storeName, $fromEmail, $welcomeHtml, 'newsletter_welcome');
        }
        $notify = trim(self::setting('ZENX_NEWSLETTER_NOTIFY_EMAIL'));
        if ($notify === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) $notify = STORE_OWNER_EMAIL_ADDRESS;
        $notified = false;
        if ($notify !== '' && defined('SEND_EMAILS') && SEND_EMAILS === 'true' && function_exists('zen_mail')) {
            $notifyBody = "New newsletter signup on the website.\n\nEmail: $email\nSource: $source\nWelcome code sent: "
                . ($eligible ? ($welcomeSent ? 'yes' : 'NO - mail failed') : 'no (existing customer / no code configured)') . "\n";
            $notifyHtml = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
                'New newsletter signup', explode("\n\n", trim($notifyBody)))];
            $notified = (bool)zen_mail('', $notify, 'New newsletter signup: ' . $email,
                $notifyBody, $storeName, $fromEmail, $notifyHtml, 'newsletter_notify');
        }
        $db->Execute("UPDATE $t SET welcome_sent_at = " . ($welcomeSent ? 'NOW()' : 'welcome_sent_at')
            . ", notified_at = " . ($notified ? 'NOW()' : 'notified_at') . ", updated_at = NOW() WHERE id = " . $id);
        return ['ok' => true, 'message' => $eligible
            ? 'Thanks for signing up! Check your email for your ' . $discount . ' code.'
            : 'Thanks for signing up!'];
    }

    public static function unsubscribeByToken(string $token): bool
    {
        global $db;
        $token = preg_replace('/[^a-f0-9]/', '', $token);
        if (strlen($token) !== 64) return false;
        self::ensureSchema();
        $db->Execute("UPDATE " . self::table() . " SET status = 'unsubscribed', updated_at = NOW()"
            . " WHERE unsubscribe_token = '" . $token . "' AND status = 'subscribed'");
        return $db->affectedRows() > 0;
    }

    public static function isSubscriberEmail(string $email): bool
    {
        global $db;
        $rs = $db->Execute("SHOW TABLES LIKE '" . self::table() . "'");
        if ($rs->EOF) return false;
        $row = $db->Execute("SELECT id FROM " . self::table() . " WHERE email = '"
            . zen_db_input(strtolower(trim($email))) . "' AND status = 'subscribed' LIMIT 1");
        return !$row->EOF;
    }

    /* ---- Branded customer email/form header (shared zenX design) ----
     * Light background, store name/address/phone at left, logo or navy
     * title banner at right, navy #173f63 headings and product table.
     * Store-neutral: every value comes from store constants/settings.
     * The store email template shell already carries the identity/logo
     * header above zen_mail() messages, so those fragments start at the
     * navy title (no duplicate header); direct mail and print slips
     * pass $withLogo = true for the full header. */
    public static function brandedStoreInfo(): array
    {
        $name = defined('STORE_NAME') && trim((string)STORE_NAME) !== ''
            ? trim((string)STORE_NAME) : 'Store';
        $phone = '';
        foreach (['STORE_PHONE', 'STORE_TELEPHONE_CUSTSERVICE', 'STORE_TELEPHONE_CUST_SERVICE'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $phone = trim((string)constant($const));
                break;
            }
        }
        $address = [];
        if (defined('STORE_NAME_ADDRESS')) {
            $raw = str_replace(['<br>', '<br/>', '<br />'], "\n", (string)STORE_NAME_ADDRESS);
            foreach (preg_split('/\R/', strip_tags($raw)) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') continue;
                // Drop the store-name line and any phone-only line; both
                // are shown separately in the header.
                if ($address === [] && !preg_match('/\d/', $line)) continue;
                if ($phone !== '' && preg_replace('/\D+/', '', $line) === preg_replace('/\D+/', '', $phone)) continue;
                if (preg_match('/^[\d\s()+\-.]+$/', $line) && strlen(preg_replace('/\D+/', '', $line)) >= 7) {
                    if ($phone === '') $phone = $line;
                    continue;
                }
                $address[] = $line;
            }
        }
        return ['name' => $name, 'address' => $address, 'phone' => $phone];
    }

    public static function brandedLogoUrl(): string
    {
        $base = '';
        foreach (['HTTPS_CATALOG_SERVER', 'HTTP_CATALOG_SERVER', 'HTTPS_SERVER', 'HTTP_SERVER'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $base = rtrim(trim((string)constant($const)), '/');
                break;
            }
        }
        if ($base === '') return '';
        $catalog = defined('DIR_WS_CATALOG') ? (string)DIR_WS_CATALOG : '/';
        $file = defined('EMAIL_LOGO_FILENAME') && trim((string)EMAIL_LOGO_FILENAME) !== ''
            ? trim((string)EMAIL_LOGO_FILENAME) : 'header.jpg';
        $prefix = trim($catalog, '/');
        return $base . '/' . ($prefix !== '' ? $prefix . '/' : '') . 'email/' . $file;
    }

    public static function brandedHeaderHtml(string $title, bool $withLogo = false): string
    {
        $info = self::brandedStoreInfo();
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $left = '<div style="font-size:20px;font-weight:bold;color:#173f63;line-height:1.2">'
            . $e($info['name']) . '</div>';
        foreach ($info['address'] as $line) {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($line) . '</div>';
        }
        if ($info['phone'] !== '') {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($info['phone']) . '</div>';
        }
        $logo = $withLogo ? self::brandedLogoUrl() : '';
        if ($logo !== '') {
            $right = '<img src="' . $e($logo) . '" alt="' . $e($info['name'])
                . '" style="max-width:220px;max-height:64px;border:0">';
        } else {
            $right = '<div style="display:inline-block;background:#173f63;color:#ffffff;'
                . 'font-size:13px;font-weight:bold;letter-spacing:1px;padding:8px 14px;border-radius:4px">'
                . $e(strtoupper($title)) . '</div>';
        }
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border-collapse:collapse;background:#ffffff"><tr>'
            . '<td align="left" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 12px 10px 0">'
            . $left . '</td>'
            . '<td align="right" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 0 10px 0">'
            . $right . '</td></tr></table>'
            . '<div style="border-top:3px solid #173f63;margin:0 0 16px 0"></div>';
    }

    /**
     * Branded HTML body. $paragraphs: plain-text paragraphs (URLs are
     * linkified). $items: rows with name/model/qty/amount keys (model and
     * amount columns appear only when a row carries them). $links:
     * label => URL navy buttons.
     */
    public static function brandedEmailHtml(string $title, array $paragraphs, array $items = [], array $links = [], bool $withLogo = false): string
    {
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222222;'
            . 'background:#ffffff;max-width:680px;margin:0 auto;padding:8px 4px">'
            . ($withLogo ? self::brandedHeaderHtml($title, true) : '')
            . '<h2 style="font-size:18px;color:#173f63;margin:0 0 12px 0">' . $e($title) . '</h2>';
        foreach ($paragraphs as $para) {
            $para = trim((string)$para);
            if ($para === '') continue;
            $safe = nl2br($e($para));
            $safe = preg_replace_callback('#https?://[^\s<]+#', static function ($m) {
                $url = rtrim($m[0], '.,)');
                return '<a href="' . $url . '" style="color:#173f63">' . $url . '</a>'
                    . substr($m[0], strlen($url));
            }, $safe);
            $html .= '<p style="font-size:14px;line-height:1.55;margin:0 0 12px 0">' . $safe . '</p>';
        }
        if ($items !== []) {
            $hasModel = false;
            $hasAmount = false;
            foreach ($items as $it) {
                if (trim((string)($it['model'] ?? '')) !== '') $hasModel = true;
                if (trim((string)($it['amount'] ?? '')) !== '') $hasAmount = true;
            }
            $th = 'background:#173f63;color:#ffffff;font-size:12px;text-align:left;padding:8px 10px';
            $html .= '<table width="100%" cellpadding="0" cellspacing="0" '
                . 'style="border-collapse:collapse;border:1px solid #d7e0ea;margin:4px 0 16px 0"><tr>'
                . '<th style="' . $th . '">Item</th>'
                . ($hasModel ? '<th style="' . $th . '">Model</th>' : '')
                . '<th style="' . $th . ';text-align:right">Qty</th>'
                . ($hasAmount ? '<th style="' . $th . ';text-align:right">Amount</th>' : '')
                . '</tr>';
            $i = 0;
            foreach ($items as $it) {
                $bg = ($i++ % 2 === 1) ? 'background:#f2f6fa;' : '';
                $td = $bg . 'font-size:13px;padding:8px 10px;border-top:1px solid #d7e0ea;vertical-align:top';
                $html .= '<tr><td style="' . $td . '">' . $e($it['name'] ?? '') . '</td>'
                    . ($hasModel ? '<td style="' . $td . '">' . $e($it['model'] ?? '') . '</td>' : '')
                    . '<td style="' . $td . ';text-align:right">' . $e($it['qty'] ?? '') . '</td>'
                    . ($hasAmount ? '<td style="' . $td . ';text-align:right">' . $e($it['amount'] ?? '') . '</td>' : '')
                    . '</tr>';
            }
            $html .= '</table>';
        }
        foreach ($links as $label => $url) {
            if (trim((string)$url) === '') continue;
            $html .= '<p style="margin:0 0 12px 0"><a href="' . $e($url) . '" '
                . 'style="display:inline-block;background:#173f63;color:#ffffff;text-decoration:none;'
                . 'font-size:14px;font-weight:bold;padding:10px 18px;border-radius:4px">'
                . $e($label) . '</a></p>';
        }
        $info = self::brandedStoreInfo();
        $html .= '<div style="border-top:1px solid #d7e0ea;margin-top:18px;padding-top:10px;'
            . 'font-size:12px;color:#666666">Thank you,<br>' . $e($info['name'])
            . ($info['phone'] !== '' ? ' &middot; ' . $e($info['phone']) : '')
            . '</div></div>';
        return $html;
    }

}
