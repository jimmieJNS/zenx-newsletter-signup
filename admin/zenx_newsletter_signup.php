<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/** Tools > Newsletter Signup: subscribers + settings. */
require 'includes/application_top.php';
global $db, $messageStack;
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxNewsletterSignupManager.php';
ZenxNewsletterSignupManager::ensureSchema();
$t = ZenxNewsletterSignupManager::table();
$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$tokenField = '<input type="hidden" name="securityToken" value="' . $e($_SESSION['securityToken'] ?? '') . '">';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['securityToken'] ?? ''), (string)($_POST['securityToken'] ?? ''))) {
        $messageStack->add_session('Security token mismatch.', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP));
    }
    $action = (string)($_POST['zenx_nl_action'] ?? '');
    if ($action === 'settings') {
        foreach (array_keys(ZenxNewsletterSignupManager::defaults()) as $key) {
            if (isset($_POST[$key])) {
                ZenxNewsletterSignupManager::saveSetting($key, trim((string)$_POST[$key]));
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
    zen_redirect(zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP));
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
$countMap = [];
while (!$counts->EOF) { $countText[] = $counts->fields['status'] . ': ' . $counts->fields['c']; $countMap[(string)$counts->fields['status']] = (int)$counts->fields['c']; $counts->MoveNext(); }
$rows = $db->Execute("SELECT * FROM $t $where ORDER BY created_at DESC LIMIT 500");
$sections = [
    'popup' => ['title' => 'Signup & popup', 'rows' => [
        'ZENX_NEWSLETTER_ENABLED' => ['Signup enabled (1/0)', '1 turns newsletter signup on, 0 turns it off.'],
        'ZENX_NEWSLETTER_POPUP_ENABLED' => ['Popup enabled (1/0)', '1 shows the signup popup, 0 hides it.'],
        'ZENX_NEWSLETTER_POPUP_HOMEPAGE_ONLY' => ['Popup homepage only (1/0)', '1 limits the popup to the homepage.'],
        'ZENX_NEWSLETTER_POPUP_DELAY' => ['Popup delay seconds', 'Seconds to wait before the popup appears.'],
        'ZENX_NEWSLETTER_POPUP_EXIT_INTENT' => ['Exit intent (1/0)', '1 also shows the popup on exit intent.'],
        'ZENX_NEWSLETTER_POPUP_CLOSE_DAYS' => ['Close cookie days', 'Days to wait before showing the popup again after it is closed.'],
    ]],
    'wording' => ['title' => 'Popup wording', 'rows' => [
        'ZENX_NEWSLETTER_POPUP_HEADLINE' => ['Popup headline (never put the code here)', 'The welcome code is sent by email only — never put it in the headline.'],
        'ZENX_NEWSLETTER_POPUP_TEXT' => ['Popup text (never put the code here)', 'The welcome code is sent by email only — never put it in this text.'],
        'ZENX_NEWSLETTER_POPUP_BUTTON' => ['Popup button', 'Text on the popup signup button.'],
    ]],
    'welcome' => ['title' => 'Welcome coupon (email only)', 'rows' => [
        'ZENX_NEWSLETTER_COUPON_CODE' => ['Welcome coupon code (email only, blank = none)', 'Create the coupon first under Discounts > Coupon Admin. The code goes out by email only — never in the popup or on screen. Blank sends no code.'],
        'ZENX_NEWSLETTER_DISCOUNT_TEXT' => ['Discount text (e.g. 5% off)', 'How the offer is described to the shopper. Default: blank (no offer promised).'],
        'ZENX_NEWSLETTER_WELCOME_SUBJECT' => ['Welcome email subject', 'Default: Thanks for signing up. Blank uses the default.'],
        'ZENX_NEWSLETTER_WELCOME_SUBJECT_CODE' => ['Welcome subject with code', 'Default: Thanks for signing up - your {discount} code. Blank uses the default.'],
        'ZENX_NEWSLETTER_WELCOME_BODY' => ['Welcome email body', 'Default general welcome text. Placeholders: {discount} {code} {store_name} {store_url} {unsubscribe_url}. Blank uses the default.'],
        'ZENX_NEWSLETTER_WELCOME_BODY_CODE' => ['Welcome body with code', 'Default welcome text including the code. Same placeholders. Blank uses the default.'],
        'ZENX_NEWSLETTER_MAX_PER_HOUR' => ['Max signups per connection per hour', 'Default: 10. Spam guard per IP address.'],
        'ZENX_NEWSLETTER_NEW_ONLY' => ['Code for new subscribers only (1/0)', 'With 1, shoppers with order history, or an account older than their signup, receive a thank-you email with no code.'],
    ]],
    'notify' => ['title' => 'Owner notification', 'rows' => [
        'ZENX_NEWSLETTER_NOTIFY_EMAIL' => ['Notify email (blank = store owner)', 'Where the per-signup notification goes. Blank uses the store owner email.'],
    ]],
];
$tab = (string)($_GET['tab'] ?? 'subscribers');
if (!in_array($tab, ['subscribers', 'popup', 'welcome'], true)) $tab = 'subscribers';
$totalSubs = array_sum($countMap);
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zenx-nl{max-width:1400px;padding-bottom:90px}
.zenx-nl .znl-sub{opacity:.75;margin:0 0 10px}
.zenx-nl .znl-tabs{position:sticky;top:0;z-index:30;display:flex;gap:10px;flex-wrap:wrap;padding:10px 0;background:#f4f6f9}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-tabs{background:#161b22}
.zenx-nl .znl-tab{padding:11px 26px;font-size:16px;font-weight:700;border-radius:999px;border:2px solid #2b6cb0;color:#2b6cb0;background:#fff;cursor:pointer;text-decoration:none}
.zenx-nl .znl-tab:hover{background:#e8f1fa;color:#1d4e79;text-decoration:none}
.zenx-nl .znl-tab.active{background:#2b6cb0;color:#fff}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-tab{background:#1e242e;color:#8fc1f0;border-color:#8fc1f0}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-tab:hover{background:#27313f;color:#bcd9f7}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-tab.active{background:#2b6cb0;color:#fff;border-color:#2b6cb0}
.zenx-nl .znl-panel{display:none}
.zenx-nl .znl-panel.active{display:block}
.zenx-nl.no-js .znl-panel{display:block}
.zenx-nl .znl-chips{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}
.zenx-nl .znl-chip{background:#eef3f8;border:1px solid #cfdce9;border-radius:999px;padding:7px 16px;font-weight:700;color:#1b3a5c}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-chip{background:#27313f;border-color:#3d4a5a;color:#cfe2f5}
.zenx-nl .znl-chip.znl-good{background:#e6f7df;border-color:#a9d69b;color:#14532d}
.zenx-nl .znl-chip.znl-bad{background:#fde8ea;border-color:#f0b6bc;color:#7f1d2d}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-chip.znl-good{background:#24402a;color:#b7e4c7;border-color:#3d6a46}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-chip.znl-bad{background:#4a2430;color:#f3c2c2;border-color:#7a3a46}
.zenx-nl .badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
body.zenx-admin-skin.zenx-dark .zenx-nl .badge{background:#31435a;color:#d6e7f8}
.zenx-nl .badge.znl-good{background:#dff2e2;color:#14532d}
.zenx-nl .badge.znl-bad{background:#fbe0e0;color:#7f1d1d}
body.zenx-admin-skin.zenx-dark .zenx-nl .badge.znl-good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zenx-nl .badge.znl-bad{background:#4a2222;color:#f3c2c2}
.zenx-nl .znl-card{border:1px solid #dbe3ec;border-radius:12px;background:#fff;padding:16px 18px;margin:14px 0;color:#1c2733}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-card{background:#1e242e;border-color:#39434f;color:#e2e8f0}
.zenx-nl .znl-card h2{margin-top:0;font-size:19px}
.zenx-nl .znl-toolbar{position:sticky;top:64px;z-index:20;display:flex;gap:12px;flex-wrap:wrap;align-items:end;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:14px 16px;margin:14px 0;color:#1c2733}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-toolbar{background:#1e242e;border-color:#39434f;color:#e2e8f0}
.zenx-nl .znl-toolbar label{display:block;font-weight:700;margin:0 0 4px}
.zenx-nl .znl-toolbar .znl-grow{flex:1 1 260px}
.zenx-nl .znl-section{border:1px solid #dbe3ec;border-radius:12px;margin:14px 0;background:#fff;overflow:hidden;color:#1c2733}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-section{background:#1e242e;border-color:#39434f;color:#e2e8f0}
.zenx-nl .znl-section>summary{cursor:pointer;font-size:17px;font-weight:700;padding:15px 18px;list-style:none}
.zenx-nl .znl-section>summary::-webkit-details-marker{display:none}
.zenx-nl .znl-section>summary:before{content:"\25B8 ";color:#2b6cb0}
.zenx-nl .znl-section[open]>summary:before{content:"\25BE "}
.zenx-nl .znl-rows{padding:2px 18px 14px}
.zenx-nl .znl-row{display:grid;grid-template-columns:minmax(220px,1fr) minmax(240px,1.2fr);gap:18px;padding:13px 0;border-top:1px solid #e6edf4;align-items:start}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-row{border-top-color:#333c48}
.zenx-nl .znl-row label{font-weight:700;display:block;margin:0}
.zenx-nl .znl-help{opacity:.72;font-size:13px;margin-top:3px}
.zenx-nl .znl-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
.zenx-nl .znl-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
body.zenx-admin-skin.zenx-dark .zenx-nl .znl-unsaved{color:#fde68a;background:#4a3a17}
.zenx-nl .znl-unsaved.on{display:inline-block}
.zenx-nl .znl-actions form{display:inline-block;margin:0 4px 4px 0}
@media(max-width:760px){.zenx-nl{padding:14px 12px 90px}.zenx-nl .znl-row{grid-template-columns:1fr;gap:6px}.zenx-nl .znl-toolbar{top:0}.zenx-nl .znl-tab{padding:9px 17px;font-size:15px}}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zenx-nl no-js" id="zenxNewsletterAdmin">
<h1>zenX Newsletter Signup</h1>
<p class="znl-sub">Your own newsletter signup list — homepage popup, welcome email with an
optional coupon code sent by email only, and a notification per signup. Known
subscribers never see the popup.</p>
<div class="znl-chips">
<span class="znl-chip">Subscribers: <?php echo (int)$totalSubs; ?></span>
<?php foreach ($countMap as $status => $c) { ?>
<span class="znl-chip <?php echo $status === 'subscribed' ? 'znl-good' : 'znl-bad'; ?>"><?php echo $e(ucfirst($status)); ?>: <?php echo (int)$c; ?></span>
<?php } ?>
<?php if ($countMap === []) { ?><span class="znl-chip">none yet</span><?php } ?>
</div>
<nav class="znl-tabs">
<a class="znl-tab<?php echo $tab === 'subscribers' ? ' active' : ''; ?>" data-panel="znl-subscribers" href="<?php echo zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP, 'tab=subscribers'); ?>">Subscribers</a>
<a class="znl-tab<?php echo $tab === 'popup' ? ' active' : ''; ?>" data-panel="znl-popup" href="<?php echo zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP, 'tab=popup'); ?>">Popup &amp; Signup</a>
<a class="znl-tab<?php echo $tab === 'welcome' ? ' active' : ''; ?>" data-panel="znl-welcome" href="<?php echo zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP, 'tab=welcome'); ?>">Welcome &amp; Notify</a>
</nav>

<div class="znl-panel<?php echo $tab === 'subscribers' ? ' active' : ''; ?>" id="znl-subscribers">
<div class="znl-toolbar">
<form method="get" class="znl-grow" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
<input type="hidden" name="cmd" value="<?php echo $e(FILENAME_ZENX_NEWSLETTER_SIGNUP); ?>">
<div class="znl-grow"><label for="znlSearch">Search subscribers</label>
<input type="search" id="znlSearch" class="form-control" name="search" value="<?php echo $e($search); ?>" placeholder="Search email"></div>
<button type="submit" class="btn btn-primary">Search</button>
<?php if ($search !== '') { ?><a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP, 'tab=subscribers'); ?>">Clear</a><?php } ?>
</form>
<div><a class="btn btn-default" href="<?php echo zen_href_link(FILENAME_ZENX_NEWSLETTER_SIGNUP, 'export=csv'); ?>">Export CSV</a></div>
</div>
<div class="znl-card"><h2>Subscribers<?php echo $search !== '' ? ' matching &ldquo;' . $e($search) . '&rdquo;' : ''; ?></h2>
<table class="table table-striped">
<thead><tr><th>Email</th><th>Source</th><th>Status</th><th>Welcome sent</th><th>Signed up</th><th>Actions</th></tr></thead>
<tbody>
<?php $anyRow = false; while (!$rows->EOF) { $anyRow = true; $r = $rows->fields; ?>
<tr>
<td><?php echo $e($r['email']); ?></td><td><span class="badge"><?php echo $e($r['source']); ?></span></td>
<td><span class="badge <?php echo $r['status'] === 'subscribed' ? 'znl-good' : 'znl-bad'; ?>"><?php echo $e($r['status']); ?></span></td><td><?php echo $e($r['welcome_sent_at'] ?? ''); ?></td>
<td><?php echo $e($r['created_at']); ?></td>
<td class="znl-actions">
<?php foreach (['unsubscribe', 'reactivate', 'delete'] as $act) { ?>
<form method="post" onsubmit="return <?php echo $act === 'delete' ? "confirm('Delete this subscriber?')" : 'true'; ?>">
<?php echo $tokenField; ?>
<input type="hidden" name="zenx_nl_action" value="<?php echo $act; ?>">
<input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
<button type="submit" class="btn btn-xs <?php echo $act === 'delete' ? 'btn-danger' : 'btn-default'; ?>"><?php echo ucfirst($act); ?></button>
</form>
<?php } ?>
</td></tr>
<?php $rows->MoveNext(); } ?>
<?php if (!$anyRow) { ?><tr><td colspan="6"><?php echo $search !== '' ? 'No subscribers match that search.' : 'No subscribers yet.'; ?></td></tr><?php } ?>
</tbody></table>
</div>
</div>

<form method="post" id="znlSettingsForm">
<?php echo $tokenField; ?>
<input type="hidden" name="zenx_nl_action" value="settings">
<div class="znl-toolbar" id="znlSettingsToolbar">
<div class="znl-grow"><label for="znlSettingsSearch">Search settings</label>
<input type="search" id="znlSettingsSearch" class="form-control" placeholder="Try: popup, delay, coupon, notify, headline"></div>
<div><button type="button" class="btn btn-default" id="znlExpandAll">Expand all</button>
<button type="button" class="btn btn-default" id="znlCollapseAll">Collapse all</button></div>
</div>
<?php $panelSections = ['popup' => ['popup', 'wording'], 'welcome' => ['welcome', 'notify']];
foreach ($panelSections as $panel => $sectionKeys) { ?>
<div class="znl-panel<?php echo $tab === $panel ? ' active' : ''; ?>" id="znl-<?php echo $panel; ?>">
<?php foreach ($sectionKeys as $sectionKey) { $section = $sections[$sectionKey]; ?>
<details class="znl-section" open><summary><?php echo $e($section['title']); ?></summary><div class="znl-rows">
<?php foreach ($section['rows'] as $key => [$label, $help]) { ?>
<div class="znl-row" data-search=""><div><label for="znl-<?php echo $key; ?>"><?php echo $e($label); ?></label>
<div class="znl-help"><?php echo $e($help); ?></div></div>
<div><input type="text" class="form-control" id="znl-<?php echo $key; ?>" name="<?php echo $key; ?>"
 value="<?php echo $e(ZenxNewsletterSignupManager::setting($key)); ?>"></div></div>
<?php } ?>
</div></details>
<?php } ?>
</div>
<?php } ?>
<div class="znl-savebar" id="znlSavebar"><button type="submit" class="btn btn-primary">Save settings</button>
<span class="znl-unsaved" id="znlUnsaved">Unsaved changes</span>
<span class="znl-help">One save covers both settings tabs. The coupon code is sent by email only and is never shown in the popup.</span></div>
</form>
</div>
<script>
(function(){
 var root=document.getElementById('zenxNewsletterAdmin'); if(root){root.classList.remove('no-js');}
 var tabs=document.querySelectorAll('.znl-tab');
 var toolbar=document.getElementById('znlSettingsToolbar'), savebar=document.getElementById('znlSavebar');
 function show(id){
   var found=false;
   tabs.forEach(function(t){var on=t.getAttribute('data-panel')===id; t.classList.toggle('active',on); if(on)found=true;});
   document.querySelectorAll('.znl-panel').forEach(function(p){p.classList.toggle('active',p.id===id);});
   var settings=id!=='znl-subscribers';
   if(toolbar){toolbar.style.display=settings?'':'none';}
   if(savebar){savebar.style.display=settings?'':'none';}
   return found;
 }
 tabs.forEach(function(t){t.addEventListener('click',function(ev){
   ev.preventDefault();
   var id=t.getAttribute('data-panel'); show(id);
   if(history.replaceState){history.replaceState(null,'','#'+id);}
 });});
 var initial=document.querySelector('.znl-panel.active');
 if(location.hash && show(location.hash.substring(1))){} else if(initial){show(initial.id);}
 document.querySelectorAll('.znl-row').forEach(function(row){
   row.setAttribute('data-search', row.textContent.toLowerCase());
 });
 var search=document.getElementById('znlSettingsSearch');
 if(search){search.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();}});search.addEventListener('input',function(){
   var q=search.value.trim().toLowerCase();
   if(q){document.querySelectorAll('.znl-panel').forEach(function(p){
     if(p.id!=='znl-subscribers'){p.classList.add('active');}
   });}
   document.querySelectorAll('.znl-section').forEach(function(sec){
     var any=false;
     sec.querySelectorAll('.znl-row').forEach(function(row){
       var hit=!q || row.getAttribute('data-search').indexOf(q)>-1;
       row.style.display=hit?'':'none'; if(hit)any=true;
     });
     sec.style.display=any?'':'none'; if(q&&any){sec.open=true;}
   });
   if(!q){var cur=document.querySelector('.znl-tab.active'); if(cur){show(cur.getAttribute('data-panel'));}}
 });}
 var ex=document.getElementById('znlExpandAll'), co=document.getElementById('znlCollapseAll');
 if(ex){ex.addEventListener('click',function(){document.querySelectorAll('.znl-section').forEach(function(s){s.open=true;});});}
 if(co){co.addEventListener('click',function(){document.querySelectorAll('.znl-section').forEach(function(s){s.open=false;});});}
 var form=document.getElementById('znlSettingsForm'), badge=document.getElementById('znlUnsaved');
 if(form&&badge){
   var dirty=false;
   form.addEventListener('input',function(e){if(e.target.id==='znlSettingsSearch')return;dirty=true;badge.classList.add('on');});
   form.addEventListener('change',function(){dirty=true;badge.classList.add('on');});
   form.addEventListener('submit',function(){dirty=false;});
   window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
 }
})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body></html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
