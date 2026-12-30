<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** zenX Newsletter Signup unsubscribe page (link in welcome email). */
require_once dirname(__DIR__, 3) . '/classes/ZenxNewsletterSignupManager.php';
$token = preg_replace('/[^a-f0-9]/', '', (string)($_REQUEST['token'] ?? ''));
$storeName = defined('STORE_NAME') ? STORE_NAME : 'Our Store';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $done = ZenxNewsletterSignupManager::unsubscribeByToken($token);
    $message = $done ? 'You have been unsubscribed. Sorry to see you go.' : 'You are already unsubscribed.';
}
header('Content-Type: text/html; charset=utf-8');
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>Unsubscribe - ' . $e($storeName) . '</title></head>'
    . '<body style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:0 20px;">'
    . '<h1>Unsubscribe</h1>';
if ($message !== '') {
    echo '<p>' . $e($message) . '</p><p><a href="' . $e(DIR_WS_CATALOG) . '">Back to ' . $e($storeName) . '</a></p>';
} else {
    echo '<p>Click below to stop receiving newsletter emails from ' . $e($storeName) . '.</p>'
        . '<form method="post"><input type="hidden" name="token" value="' . $e($token) . '">'
        . '<button type="submit" style="padding:10px 22px;">Unsubscribe me</button></form>';
}
echo '</body></html>';
exit;
