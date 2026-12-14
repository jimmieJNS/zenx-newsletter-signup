<?php
/** Endpoint: ajax.php?act=jnsNewsletterSignup&method=signup (POST, securityToken) */
class zcJnsNewsletterSignup extends base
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
        require_once dirname(__DIR__) . '/JnsNewsletterSignupManager.php';
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
        return JnsNewsletterSignupManager::signup(
            (string)($_POST['email'] ?? ''),
            (string)($_POST['source'] ?? 'popup'),
            $ip,
            (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            !empty($_POST['website'])
        );
    }
}
