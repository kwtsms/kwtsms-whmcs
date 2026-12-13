<?php

/**
 * FILE:      modules/addons/kwtsms/lib/PayLinkAction.php
 * AUTHOR:    kwtSMS
 * WHAT:      The "Pay link" box on the admin invoice page (copy the link, send it by SMS) and the admin-only
 *            endpoint behind its Send button.
 * WHY:       Staff can text an unpaid invoice's pay link to the client without leaving the invoice page.
 * USAGE:     PayLinkAction::box($invoiceId, $status, $token, $url, $lang) returns the HTML ('' unless Unpaid);
 *            PayLinkAction::handle($_POST, $expectedToken, $adminId) returns the JSON answer array.
 * DEPENDS:   HookSupport (payLink, sendInvoicePayLink, maskPhone), Capsule.
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use WHMCS\Database\Capsule;

class PayLinkAction
{
    /**
     * Endpoint logic. Order: admin session, CSRF token, role (Settings > Access), then the helper (which refuses anything but Unpaid).
     * A logActivity line is written for each sent SMS.
     *
     * @param array<string, mixed> $post $_POST
     * @param callable|null $send replacement for SmsHelper::send (tests only)
     * @return array{success: bool, error?: string, msgid?: string|null, phone?: string, text?: string, test_mode?: bool}
     */
    public static function handle(array $post, string $expectedToken, int $adminId, ?callable $send = null): array
    {
        if ($adminId <= 0) {
            return ['success' => false, 'error' => 'Not allowed.'];
        }
        $token = (string) ($post['token'] ?? '');
        if ($expectedToken === '' || !hash_equals($expectedToken, $token)) {
            return ['success' => false, 'error' => 'Invalid token.'];
        }
        // Role check (Settings > Access): only the send roles may text a client.
        if (!Access::can(Access::SEND, $adminId)) {
            return Access::refused();
        }
        $invoiceId = (int) ($post['invoiceid'] ?? 0);
        $r = HookSupport::sendInvoicePayLink($invoiceId, $send);
        if ($r['ok']) {
            logActivity('Pay link SMS sent for invoice ' . $invoiceId . ' to ' . $r['phone']
                . ' (msg id ' . ($r['msgid'] ?? '-') . ($r['test_mode'] ? ', test mode' : '') . ')');
        }
        return [
            'success'   => $r['ok'],
            'error'     => $r['error'] ?? '',
            'msgid'     => $r['msgid'],
            'phone'     => $r['phone'],
            'text'      => $r['text'],
            'test_mode' => $r['test_mode'],
        ];
    }

    /**
     * Strings of the box in the admin's language (lang/english.php or lang/arabic.php).
     *
     * @return array<string, string>
     */
    public static function lang(string $adminLanguage): array
    {
        $file = dirname(__DIR__) . '/lang/' . (strtolower($adminLanguage) === 'arabic' ? 'arabic' : 'english') . '.php';
        $_ADDONLANG = [];
        include $file;
        return $_ADDONLANG;
    }

    /** Language name of the logged-in admin (tbladmins.language), '' when unknown. */
    public static function adminLanguage(int $adminId): string
    {
        if ($adminId <= 0) {
            return '';
        }
        return (string) (Capsule::table('tbladmins')->where('id', $adminId)->value('language') ?? '');
    }

    /**
     * Box HTML for the invoice controls area. Empty unless the invoice is Unpaid. No <form>: the area can sit
     * inside another form, so the Send button posts with fetch. Every dynamic value is escaped.
     *
     * @param array<string, string> $lang strings from self::lang()
     */
    public static function box(int $invoiceId, string $status, string $token, string $endpoint, array $lang): string
    {
        if ($status !== 'Unpaid' || $invoiceId <= 0) {
            return '';
        }
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $t = static fn(string $k): string => $lang[$k] ?? $k;
        $link = HookSupport::payLink($invoiceId);
        $id = 'kwt-paylink-' . $invoiceId;
        $rtl = ($lang['dir'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';
        $js = [
            'endpoint' => $endpoint, 'token' => $token, 'invoiceid' => $invoiceId,
            'copied' => $t('paylink_copied'), 'sent' => $t('paylink_sent'), 'msgid' => $t('paylink_msgid'),
            'test' => $t('paylink_test'), 'failed' => $t('paylink_failed'), 'sending' => $t('paylink_sending'),
        ];
        $json = json_encode($js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $icon = static fn(string $c): string => '<i class="' . $c . '" aria-hidden="true"></i> ';
        // Soft kwtSMS-blue panel (rgba tints so it also reads on a dark theme), as wide as the WHMCS button row above it.
        return '<div id="' . $id . '" dir="' . $rtl . '" style="box-sizing:border-box;width:100%;max-width:370px;margin:10px auto;'
            . 'padding:10px 12px;text-align:center;background:rgba(121,204,242,.15);'
            . 'border:1px solid rgba(121,204,242,.6);border-radius:8px">'
            . '<strong>' . $icon('fas fa-link') . $e($t('paylink_title')) . '</strong>'
            // The link reads as plain text: centred, body text colour, no red code styling (follows the admin theme).
            . '<div style="margin:6px 0"><code id="' . $id . '-url" style="display:block;direction:ltr;text-align:center;'
            . 'color:var(--bs-body-color,#000);background:rgba(255,255,255,.35);'
            . 'word-break:break-all;user-select:all">' . $e($link) . '</code></div>'
            . '<button type="button" class="btn btn-default btn-sm" id="' . $id . '-copy">'
            . $icon('far fa-copy') . $e($t('paylink_copy')) . '</button> '
            . '<button type="button" class="btn btn-primary btn-sm" id="' . $id . '-send">'
            . $icon('fas fa-sms') . $e($t('paylink_send')) . '</button>'
            . '<div id="' . $id . '-result" style="margin-top:6px" aria-live="polite"></div>'
            . '<script>(function(){var c=' . $json . ',p="' . $id . '",$=function(s){return document.getElementById(p+s)};'
            // From 768px up match the width of the WHMCS buttons in the same container (the CSS max-width is the
            // fallback); phones get the full column.
            . 'var w=function(){var x=document.getElementById(p),o=x.parentNode,l=1e9,h=-1e9,k=0;'
            . 'if(window.innerWidth<768){x.style.maxWidth="none";x.style.marginLeft=x.style.marginRight="auto";return;}'
            . 'o.querySelectorAll("a.btn,button.btn,input.btn").forEach(function(e){if(x.contains(e)||!e.offsetWidth)return;'
            . 'var q=e.getBoundingClientRect();l=Math.min(l,q.left);h=Math.max(h,q.right);k++;});'
            . 'if(k&&h-l>150){var m=o.getBoundingClientRect(),z=getComputedStyle(o);x.style.maxWidth=Math.round(h-l)+"px";'
            . 'x.style.marginLeft=Math.max(0,Math.round(l-m.left-parseFloat(z.paddingLeft)))+"px";x.style.marginRight="0";}};'
            . 'w();window.addEventListener("resize",w);'
            . 'var r=$("-result");function say(m,ok){r.textContent=m;r.className=ok?"text-success":"text-danger";}'
            . '$("-copy").addEventListener("click",function(){var u=$("-url");'
            . 'var d=function(){say(c.copied,true)};'
            . 'var f=function(){var g=document.createRange();g.selectNodeContents(u);var n=window.getSelection();n.removeAllRanges();'
            . 'n.addRange(g);document.execCommand("copy");d();};'
            . 'if(navigator.clipboard){navigator.clipboard.writeText(u.textContent).then(d,f);}else{f();}});'
            . '$("-send").addEventListener("click",function(){var b=this;b.disabled=true;say(c.sending,true);'
            . 'var f=new URLSearchParams();f.append("token",c.token);f.append("invoiceid",c.invoiceid);'
            . 'fetch(c.endpoint,{method:"POST",credentials:"same-origin",'
            . 'headers:{"Content-Type":"application/x-www-form-urlencoded"},body:f.toString()})'
            . '.then(function(x){return x.json();}).then(function(j){b.disabled=false;'
            . 'if(j.success){say((j.test_mode?c.test:c.sent)+" "+j.phone+" ("+c.msgid+" "+(j.msgid||"-")+")",true);}'
            . 'else{say(c.failed+" "+(j.error||""),false);}})'
            . '.catch(function(){b.disabled=false;say(c.failed,false);});});'
            . '})();</script></div>';
    }
}
