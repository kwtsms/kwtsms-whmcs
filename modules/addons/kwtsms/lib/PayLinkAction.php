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
     * Endpoint logic. Order: admin session, CSRF token, then the helper (which refuses anything but Unpaid).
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
        return '<div id="' . $id . '" dir="' . $rtl . '" style="margin:10px 0;padding:10px 12px;'
            . 'border:1px solid var(--bs-border-color,#ccc);border-radius:4px">'
            . '<strong>' . $e($t('paylink_title')) . '</strong>'
            . '<div style="margin:6px 0"><code id="' . $id . '-url" style="display:block;direction:ltr;text-align:left;'
            . 'word-break:break-all;user-select:all">' . $e($link) . '</code></div>'
            . '<button type="button" class="btn btn-default btn-sm" id="' . $id . '-copy">' . $e($t('paylink_copy')) . '</button> '
            . '<button type="button" class="btn btn-primary btn-sm" id="' . $id . '-send">' . $e($t('paylink_send')) . '</button>'
            . '<div id="' . $id . '-result" style="margin-top:6px" aria-live="polite"></div>'
            . '<script>(function(){var c=' . $json . ',p="' . $id . '",$=function(s){return document.getElementById(p+s)};'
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
