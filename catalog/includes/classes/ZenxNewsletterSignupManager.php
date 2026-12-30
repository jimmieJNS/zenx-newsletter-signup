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
            'ZENX_NEWSLETTER_POPUP_HEADLINE' => 'Join our list and get 5% off',
            'ZENX_NEWSLETTER_POPUP_TEXT' => 'Get specials and new products by email. New subscribers get a 5% off code sent to their inbox.',
            'ZENX_NEWSLETTER_POPUP_BUTTON' => 'Get My 5% Off',
            'ZENX_NEWSLETTER_COUPON_CODE' => '',
            'ZENX_NEWSLETTER_DISCOUNT_TEXT' => '5% off',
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
        if ((int)$recent->fields['c'] >= 10) {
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
        $body = "Thanks for signing up!\n\n";
        if ($eligible) {
            $body .= 'Your ' . $discount . ' code is: ' . $code . "\n\nUse it at checkout at " . $base . "\n\n";
        } else {
            $body .= "You're on the list for specials and new products.\n\n";
        }
        $body .= $storeName . "\n" . $base . "\n\nDon't want these emails? Unsubscribe: " . $unsubscribeUrl . "\n";
        $welcomeSent = false;
        if (defined('SEND_EMAILS') && SEND_EMAILS === 'true' && function_exists('zen_mail')) {
            $welcomeSent = (bool)zen_mail('', $email, 'Thanks for signing up' . ($eligible ? ' - your ' . $discount . ' code' : ''),
                $body, $storeName, $fromEmail, [], 'newsletter_welcome');
        }
        $notify = trim(self::setting('ZENX_NEWSLETTER_NOTIFY_EMAIL'));
        if ($notify === '' && defined('STORE_OWNER_EMAIL_ADDRESS')) $notify = STORE_OWNER_EMAIL_ADDRESS;
        $notified = false;
        if ($notify !== '' && defined('SEND_EMAILS') && SEND_EMAILS === 'true' && function_exists('zen_mail')) {
            $notified = (bool)zen_mail('', $notify, 'New newsletter signup: ' . $email,
                "New newsletter signup on the website.\n\nEmail: $email\nSource: $source\nWelcome code sent: "
                . ($eligible ? ($welcomeSent ? 'yes' : 'NO - mail failed') : 'no (existing customer / no code configured)') . "\n",
                $storeName, $fromEmail, [], 'newsletter_notify');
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
}
