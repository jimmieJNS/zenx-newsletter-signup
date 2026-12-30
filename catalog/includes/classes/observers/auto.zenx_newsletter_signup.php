<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Newsletter Signup popup (vanilla CSS/JS, no template dependency).
 * The coupon code is never rendered here — email only.
 */
class zcObserverZenxNewsletterSignup extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_FOOTER_END']);
    }

    private function isSubscriber(): bool
    {
        $cookie = (string)($_COOKIE['zenx_newsletter_popup'] ?? ($_COOKIE['jns_newsletter_popup'] ?? ''));
        if ($cookie === 'subscribed' || $cookie === 'closed') return true;
        $customerId = (int)($_SESSION['customer_id'] ?? 0);
        if ($customerId <= 0) return false;
        global $db;
        $cust = $db->Execute("SELECT customers_email_address, customers_newsletter FROM " . TABLE_CUSTOMERS
            . " WHERE customers_id = " . $customerId . " LIMIT 1");
        if ($cust->EOF) return false;
        if ((string)$cust->fields['customers_newsletter'] === '1') return true;
        require_once dirname(__DIR__) . '/ZenxNewsletterSignupManager.php';
        return ZenxNewsletterSignupManager::isSubscriberEmail((string)$cust->fields['customers_email_address']);
    }

    public function update(&$class, $eventID, $paramsArray = []): void
    {
        if ($eventID !== 'NOTIFY_FOOTER_END') return;
        require_once dirname(__DIR__) . '/ZenxNewsletterSignupManager.php';
        if (ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_ENABLED') !== '1') return;
        if (ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_ENABLED') !== '1') return;
        $page = is_string($paramsArray) ? $paramsArray : (string)($_GET['main_page'] ?? 'index');
        if (ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_HOMEPAGE_ONLY') === '1'
            && $page !== 'index') return;
        if ($this->isSubscriber()) return;
        $e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $delay = max(0, min(120, (int)ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_DELAY')));
        $closeDays = max(1, min(365, (int)ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_CLOSE_DAYS')));
        $exitIntent = ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_EXIT_INTENT') === '1' ? '1' : '0';
        $headline = ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_HEADLINE');
        $text = ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_TEXT');
        $button = ZenxNewsletterSignupManager::setting('ZENX_NEWSLETTER_POPUP_BUTTON');
        $token = $e($_SESSION['securityToken'] ?? '');
        echo <<<HTML
<style>
#zenxNewsletterOverlay{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center;z-index:99999;padding:16px}
#zenxNewsletterOverlay.open{display:flex}
.zenx-newsletter-box{background:#fff;color:#222;max-width:440px;width:100%;border-radius:16px;padding:28px;position:relative;font-family:inherit;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.zenx-newsletter-box h2{margin:0 32px 10px 0;font-size:1.5rem}
.zenx-newsletter-close{position:absolute;top:10px;right:14px;background:none;border:0;font-size:1.6rem;cursor:pointer;color:#666}
.zenx-newsletter-box input[type=email]{width:100%;padding:12px;border:1px solid #ccc;border-radius:8px;margin:8px 0;box-sizing:border-box}
.zenx-newsletter-box button[type=submit]{width:100%;padding:12px;border:0;border-radius:8px;background:#0d6efd;color:#fff;font-weight:700;cursor:pointer}
.zenx-newsletter-msg{margin-top:10px;font-size:.9rem}
.zenx-newsletter-no{display:block;margin:12px auto 0;background:none;border:0;color:#666;cursor:pointer;text-decoration:underline}
</style>
<div id="zenxNewsletterOverlay" role="dialog" aria-modal="true" aria-labelledby="zenxNewsletterTitle"
 data-delay="{$delay}" data-exit="{$exitIntent}" data-close-days="{$closeDays}">
 <div class="zenx-newsletter-box">
  <button type="button" class="zenx-newsletter-close" aria-label="Close">&times;</button>
  <h2 id="zenxNewsletterTitle">{$e($headline)}</h2>
  <p>{$e($text)}</p>
  <form id="zenxNewsletterForm" method="post" action="ajax.php?act=zenxNewsletterSignup&amp;method=signup">
   <input type="hidden" name="securityToken" value="{$token}">
   <input type="hidden" name="source" value="homepage-popup">
   <div style="position:absolute;left:-5000px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
   <label>Email address<input type="email" name="email" placeholder="Email address" autocomplete="email" required></label>
   <button type="submit">{$e($button)}</button>
   <p class="zenx-newsletter-msg" aria-live="polite"></p>
  </form>
  <button type="button" class="zenx-newsletter-no">No thanks</button>
  <p style="text-align:center;color:#777;font-size:.85rem">Specials and new products. Unsubscribe anytime.</p>
 </div>
</div>
<script>
(function(){
 var o=document.getElementById('zenxNewsletterOverlay'); if(!o) return;
 var shown=false;
 function cookie(v,days){document.cookie='zenx_newsletter_popup='+v+'; Max-Age='+(days*86400)+'; Path=/; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');}
 function show(){if(shown)return;shown=true;o.classList.add('open');}
 function hide(remember){o.classList.remove('open');if(remember)cookie('closed',parseInt(o.dataset.closeDays,10)||30);}
 setTimeout(show,(parseInt(o.dataset.delay,10)||8)*1000);
 if(o.dataset.exit==='1'){document.addEventListener('mouseout',function(ev){if(!ev.relatedTarget&&ev.clientY<10)show();});}
 o.querySelector('.zenx-newsletter-close').addEventListener('click',function(){hide(true);});
 o.querySelector('.zenx-newsletter-no').addEventListener('click',function(){hide(true);});
 o.addEventListener('click',function(ev){if(ev.target===o)hide(true);});
 function submitForm(form,msg){
   var btn=form.querySelector('button[type=submit]'); if(btn)btn.disabled=true;
   var data=new FormData(form);
   if(!data.get('securityToken'))data.set('securityToken','{$token}');
   if(!data.get('source'))data.set('source','footer');
   fetch('ajax.php?act=zenxNewsletterSignup&method=signup',{method:'POST',body:data,headers:{'Accept':'application/json'}})
    .then(function(r){return r.json();})
    .then(function(d){if(msg)msg.textContent=d.message;if(d.ok){cookie('subscribed',365);form.reset();setTimeout(function(){hide(false);},1800);}if(btn)btn.disabled=false;})
    .catch(function(){if(msg)msg.textContent='Something went wrong. Please try again.';if(btn)btn.disabled=false;});
 }
 document.getElementById('zenxNewsletterForm').addEventListener('submit',function(ev){
   ev.preventDefault(); submitForm(ev.target,ev.target.querySelector('.zenx-newsletter-msg'));
 });
 // Route any legacy footer newsletter form through this plugin too.
 document.querySelectorAll('form[action*="zenx-newsletter-signup.php"]').forEach(function(form){
   form.addEventListener('submit',function(ev){
     ev.preventDefault();
     var msg=form.parentElement.querySelector('.jns-newsletter-msg,.zenx-newsletter-msg');
     submitForm(form,msg);
   });
 });
})();
</script>
HTML;
    }
}
