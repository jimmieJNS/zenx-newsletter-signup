<?php
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        global $db;
        if (!defined('IS_ADMIN_FLAG')) define('IS_ADMIN_FLAG', true);
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsNewsletterSignupManager.php';
        JnsNewsletterSignupManager::ensureSchema();
        zen_deregister_admin_pages(['toolsJnsNewsletterSignup']);
        zen_register_admin_page('toolsJnsNewsletterSignup', 'BOX_TOOLS_JNS_NEWSLETTER_SIGNUP',
            'FILENAME_JNS_NEWSLETTER_SIGNUP', '', 'tools', 'Y', 29);
        $db->Execute("INSERT IGNORE INTO " . TABLE_ADMIN_PAGES_TO_PROFILES
            . " (profile_id, page_key) VALUES (1, 'toolsJnsNewsletterSignup')");
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion)
    {
        require_once dirname(__DIR__) . '/catalog/includes/classes/JnsNewsletterSignupManager.php';
        JnsNewsletterSignupManager::ensureSchema();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        // Subscriber data and settings are kept on uninstall (see README purge SQL).
        zen_deregister_admin_pages(['toolsJnsNewsletterSignup']);
        parent::executeUninstall();
    }
}
