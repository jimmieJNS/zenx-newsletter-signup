<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** Endpoint: ajax.php?act=zenxNewsletterSignup&method=signup (POST, securityToken) */
class zcZenxNewsletterSignup extends base
{
    public function signup(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return ['ok' => false, 'message' => 'Please use the signup form on our website.'];
        }
        $token = (string)($_POST['securityToken'] ?? '');
        $sessionToken = (string)($_SESSION['securityToken'] ?? '');
        if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
            return ['ok' => false, 'message' => 'Please refresh the page and try again.'];
        }
        require_once dirname(__DIR__) . '/ZenxNewsletterSignupManager.php';
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        return ZenxNewsletterSignupManager::signup(
            (string)($_POST['email'] ?? ''),
            (string)($_POST['source'] ?? 'popup'),
            $ip,
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            !empty($_POST['website'])
        );
    }
}
