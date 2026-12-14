<?php
/** Tools > Newsletter Signup: subscribers + settings. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/JnsNewsletterSignupManager.php';
JnsNewsletterSignupManager::ensureSchema();
$t = JnsNewsletterSignupManager::table();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_JNS_NEWSLETTER_SIGNUP));
    }
    $action = (string)($_POST['jns_nl_action'] ?? '');
    if ($action === 'settings') {
        foreach (array_keys(JnsNewsletterSignupManager::defaults()) as $key) {
            if (isset($_POST[$key])) {
                JnsNewsletterSignupManager::saveSetting($key, trim((string)$_POST[$key]));
            }
        }
        $messageStack->add_session('Newsletter settings saved. The coupon code is sent by email only and is never shown in the popup.', 'success');
    } elseif (in_array($action, ['unsubscribe', 'reactivate', 'delete'], true)) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            if ($action === 'delete') {
                $db->Execute("DELETE FROM $t WHERE id = $id");
            } else {
                $status = $action === 'unsubscribe' ? 'unsubscribed' : 'subscribed';
                $db->Execute("UPDATE $t SET status = '$status', updated_at = NOW() WHERE id = $id");
            }
            $messageStack->add_session('Subscriber updated.', 'success');
        }
    }
    zen_redirect(zen_href_link(FILENAME_JNS_NEWSLETTER_SIGNUP));
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="newsletter-subscribers.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'source', 'status', 'welcome_sent_at', 'created_at'], ',', '"', '\\');
    $rs = $db->Execute("SELECT email, source, status, welcome_sent_at, created_at FROM $t ORDER BY created_at DESC");
    while (!$rs->EOF) {
        fputcsv($out, [$rs->fields['email'], $rs->fields['source'], $rs->fields['status'],
            $rs->fields['welcome_sent_at'], $rs->fields['created_at']], ',', '"', '\\');
        $rs->MoveNext();
    }
    fclose($out);
    exit;
}

$search = trim((string)($_GET['search'] ?? ''));
$where = $search !== '' ? "WHERE email LIKE '%" . zen_db_input(str_replace(['%', '_'], ['\\%', '\\_'], $search)) . "%'" : '';
$counts = $db->Execute("SELECT status, COUNT(*) AS c FROM $t GROUP BY status");
$countText = [];
while (!$counts->EOF) { $countText[] = $counts->fields['status'] . ': ' . $counts->fields['c']; $counts->MoveNext(); }
$rows = $db->Execute("SELECT * FROM $t $where ORDER BY created_at DESC LIMIT 500");
$labels = [
    'ZENX_NEWSLETTER_ENABLED' => 'Signup enabled (1/0)',
    'ZENX_NEWSLETTER_POPUP_ENABLED' => 'Popup enabled (1/0)',
    'ZENX_NEWSLETTER_POPUP_HOMEPAGE_ONLY' => 'Popup homepage only (1/0)',
    'ZENX_NEWSLETTER_POPUP_DELAY' => 'Popup delay seconds',
    'ZENX_NEWSLETTER_POPUP_EXIT_INTENT' => 'Exit intent (1/0)',
    'ZENX_NEWSLETTER_POPUP_CLOSE_DAYS' => 'Close cookie days',
    'ZENX_NEWSLETTER_POPUP_HEADLINE' => 'Popup headline (never put the code here)',
    'ZENX_NEWSLETTER_POPUP_TEXT' => 'Popup text (never put the code here)',
    'ZENX_NEWSLETTER_POPUP_BUTTON' => 'Popup button',
    'ZENX_NEWSLETTER_COUPON_CODE' => 'Welcome coupon code (email only, blank = none)',
    'ZENX_NEWSLETTER_DISCOUNT_TEXT' => 'Discount text (e.g. 5% off)',
    'ZENX_NEWSLETTER_NEW_ONLY' => 'Code for new subscribers only (1/0)',
    'ZENX_NEWSLETTER_NOTIFY_EMAIL' => 'Notify email (blank = store owner)',
];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>Newsletter Signup</title>
<link rel="stylesheet" href="includes/stylesheet.css">
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid">
<h1>Newsletter Signup</h1>
<p>Subscribers — <?php echo $e(implode(' · ', $countText) ?: 'none yet'); ?>.
<a href="<?php echo zen_href_link(FILENAME_JNS_NEWSLETTER_SIGNUP, 'export=csv'); ?>">Export CSV</a></p>
<form method="get">
<input type="hidden" name="cmd" value="<?php echo $e(FILENAME_JNS_NEWSLETTER_SIGNUP); ?>">
<input type="search" name="search" value="<?php echo $e($search); ?>" placeholder="Search email">
<button type="submit">Search</button>
</form>
<table class="table table-striped">
<thead><tr><th>Email</th><th>Source</th><th>Status</th><th>Welcome sent</th><th>Signed up</th><th>Actions</th></tr></thead>
<tbody>
<?php while (!$rows->EOF) { $r = $rows->fields; ?>
<tr>
<td><?php echo $e($r['email']); ?></td><td><?php echo $e($r['source']); ?></td>
<td><?php echo $e($r['status']); ?></td><td><?php echo $e($r['welcome_sent_at'] ?? ''); ?></td>
<td><?php echo $e($r['created_at']); ?></td>
<td>
<?php foreach (['unsubscribe', 'reactivate', 'delete'] as $act) { ?>
<form method="post" style="display:inline" onsubmit="return <?php echo $act === 'delete' ? "confirm('Delete this subscriber?')" : 'true'; ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="jns_nl_action" value="<?php echo $act; ?>">
<input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
<button type="submit"><?php echo ucfirst($act); ?></button>
</form>
<?php } ?>
</td></tr>
<?php $rows->MoveNext(); } ?>
</tbody></table>
<h2>Settings</h2>
<form method="post">
<?php echo $tokenField; ?>
<input type="hidden" name="jns_nl_action" value="settings">
<table class="table">
<?php foreach ($labels as $key => $label) { ?>
<tr><td style="width:40%"><?php echo $e($label); ?></td>
<td><input type="text" name="<?php echo $key; ?>" style="width:100%"
 value="<?php echo $e(JnsNewsletterSignupManager::setting($key)); ?>"></td></tr>
<?php } ?>
</table>
<button type="submit">Save settings</button>
</form>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body></html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
