<?php

/**
 * FILE:      modules/addons/kwtsms/lib/HookSupport.php
 * AUTHOR:    kwtSMS
 * WHAT:      Shared helpers for the 1.1.0 hooks: crash-proof wrapper, client lookup + send, admin send,
 *            invoice and service context, money formatting.
 * WHY:       13 new hooks share the same steps (client lookup, language, parse, skip logging, send);
 *            one tested copy instead of 13. The three original hooks in hooks.php are untouched.
 * USAGE:     HookSupport::guard('hook:X', fn() => ...); HookSupport::sendToClient(...); HookSupport::sendToAdmins(...).
 * DEPENDS:   Capsule, SmsHelper, TemplateParser, GatewayManager, Logger.
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use WHMCS\Database\Capsule;

class HookSupport
{
    /** 3-decimal currencies: KD 12.500, never KD 12.50 (same list as the InvoicePaid hook). */
    private const THREE_DECIMALS = ['KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'LYD', 'TND'];

    /** Seconds before the same pay link SMS can go to the same client again (stops double clicks and repeat sends). */
    public const PAYLINK_COOLDOWN = 300;

    /**
     * run a hook body so an exception never breaks WHMCS; log it instead.
     */
    public static function guard(string $hook, callable $body): void
    {
        try {
            $body();
        } catch (\Throwable $e) {
            Logger::logDebug('error', $hook, 'Hook failed: ' . $e->getMessage());
        }
    }

    /**
     * Placeholder value for SMS text.
     * no HTML escaping any more: an SMS is plain text, so O'Brien arrived as O&#039;Brien and
     * the SMS got longer. HTML is stripped by the library before sending and every admin view escapes on display.
     */
    public static function esc(string $value): string
    {
        return $value;
    }

    /** Cut a free-text value (ticket subject) to $max characters. */
    public static function cut(string $value, int $max): string
    {
        // decode first, so an HTML entity is never cut in half
        $value = htmlspecialchars_decode($value, ENT_QUOTES);
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }

    /**
     * money string with the client's currency prefix/suffix and 3 decimals for 3-decimal currencies.
     */
    public static function money(float $amount, int $currencyId): string
    {
        $currency = Capsule::table('tblcurrencies')->where('id', $currencyId)->first(['code', 'prefix', 'suffix']);
        $decimals = in_array(strtoupper((string) ($currency->code ?? '')), self::THREE_DECIMALS, true) ? 3 : 2;
        return trim(($currency->prefix ?? '') . number_format($amount, $decimals) . ($currency->suffix ?? ''));
    }

    /**
     * invoice row, its client, formatted amount and the number the client sees (invoicenum or id).
     *
     * @return array{invoice: object, client: object|null, amount: string, number: string}|null null when the invoice is missing
     */
    public static function invoiceContext(int $invoiceId): ?array
    {
        $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)
            ->first(['userid', 'total', 'duedate', 'invoicenum', 'status']);
        if ($invoice === null) {
            return null;
        }
        $client = Capsule::table('tblclients')->where('id', (int) $invoice->userid)
            ->first(['firstname', 'lastname', 'phonenumber', 'currency', 'language']);
        $num = trim((string) ($invoice->invoicenum ?? ''));
        return [
            'invoice' => $invoice,
            'client'  => $client,
            'amount'  => self::money((float) $invoice->total, (int) ($client->currency ?? 0)),
            'number'  => $num !== '' ? $num : (string) $invoiceId,
        ];
    }

    /**
     * service row with product name, for module hooks and cancellations.
     *
     * @return array{userid: int, productname: string, domain: string, servicename: string}|null
     */
    public static function serviceContext(int $serviceId): ?array
    {
        $service = Capsule::table('tblhosting')->where('id', $serviceId)->first(['userid', 'domain', 'packageid']);
        if ($service === null) {
            return null;
        }
        $product = (string) (Capsule::table('tblproducts')->where('id', (int) $service->packageid)->value('name') ?? '');
        // Cleaned here, not in {servicename} as a whole: the domain in it must stay as it is.
        $product = NameCleaner::title(htmlspecialchars_decode($product, ENT_QUOTES));
        $domain = trim((string) ($service->domain ?? ''));
        return [
            'userid'      => (int) $service->userid,
            'productname' => $product,
            'domain'      => $domain,
            'servicename' => $domain !== '' ? trim($product . ' (' . $domain . ')') : $product,
        ];
    }

    /**
     * full client-SMS path: client + phone, Arabic or English template, escaped
     * firstname/fullname added, every skip logged, then SmsHelper::send. $placeholders must already be escaped.
     *
     * @param array<string, string> $placeholders
     * @param object|null $client row with firstname, lastname, phonenumber, language (null = look up by $clientId)
     * @return bool true when SmsHelper::send was called
     */
    public static function sendToClient(
        string $event,
        string $hook,
        int $clientId,
        array $placeholders,
        ?object $client = null
    ): bool {
        if ($client === null && $clientId > 0) {
            $client = Capsule::table('tblclients')->where('id', $clientId)
                ->first(['firstname', 'lastname', 'phonenumber', 'currency', 'language']);
        }
        if ($client === null) {
            Logger::logDebug('warning', $hook, 'Client not found, skipping', ['clientid' => $clientId]);
            return false;
        }
        if (trim((string) ($client->phonenumber ?? '')) === '') {
            Logger::logDebug('info', $hook, 'No phone on client, skipping', ['clientid' => $clientId]);
            return false;
        }
        $placeholders += [
            '{firstname}' => self::esc((string) ($client->firstname ?? '')),
            '{fullname}'  => self::esc(trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? ''))),
        ];
        $message = TemplateParser::parse($event, $placeholders, TemplateParser::languageFor($client->language ?? ''));
        if ($message === null) {
            Logger::logDebug('info', $hook, 'Event disabled or template empty, skipping', ['clientid' => $clientId, 'event' => $event]);
            return false;
        }
        SmsHelper::send((string) $client->phonenumber, $message, $event, 'customer', $clientId);
        return true;
    }

    /**
     * Value of the {paylink} placeholder for an invoice.
     * A site may ship includes/kwt_paylink.php (in the WHMCS root) defining kwt_paylink_url(int $invoiceId): string;
     * its result is used when it returns a non-empty string. Anything else (no file, no function, an exception,
     * an empty answer) falls back to the client-area invoice page: <SystemURL>/viewinvoice.php?id=<id>.
     */
    public static function payLink(int $invoiceId): string
    {
        try {
            if (!function_exists('kwt_paylink_url') && defined('ROOTDIR')) {
                $file = rtrim((string) ROOTDIR, '/\\') . '/includes/kwt_paylink.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
            if (function_exists('kwt_paylink_url')) {
                $url = trim((string) kwt_paylink_url($invoiceId));
                if ($url !== '') {
                    return $url;
                }
            }
        } catch (\Throwable $e) {
            Logger::logDebug('warning', __METHOD__, 'kwt_paylink_url failed, using the invoice page: ' . $e->getMessage());
        }
        $base = rtrim(trim((string) (Capsule::table('tblconfiguration')->where('setting', 'SystemURL')->value('value') ?? '')), '/');
        return $base . '/viewinvoice.php?id=' . $invoiceId;
    }

    /**
     * Send the invoice_paylink SMS for one Unpaid invoice (for an admin "Send pay link by SMS" button).
     * Same path as every client SMS: client language picks the EN or AR template, SmsHelper::send does the
     * gateway login, Sender ID, module test mode and logging.
     *
     * Call: $r = \KwtSMS\WHMCS\HookSupport::sendInvoicePayLink($invoiceId);
     * Return: ['ok' => bool, 'msgid' => string|null, 'error' => string|null, 'phone' => masked (e.g. 965******78),
     *          'text' => the SMS text sent ('' when nothing was built), 'test_mode' => bool].
     * $send is a test seam (default SmsHelper::send).
     *
     * @param callable|null $send replacement for SmsHelper::send (tests only)
     * @return array{ok: bool, msgid: string|null, error: string|null, phone: string, text: string, test_mode: bool}
     */
    public static function sendInvoicePayLink(int $invoiceId, ?callable $send = null): array
    {
        $fail = static fn(string $error, string $phone = '', string $text = ''): array => [
            'ok' => false, 'msgid' => null, 'error' => $error, 'phone' => $phone, 'text' => $text,
            'test_mode' => GatewayManager::get('test_mode') === '1',
        ];
        try {
            $ctx = $invoiceId > 0 ? self::invoiceContext($invoiceId) : null;
            if ($ctx === null) {
                return $fail('Invoice not found');
            }
            if ((string) ($ctx['invoice']->status ?? '') !== 'Unpaid') {
                return $fail('Invoice is not Unpaid');
            }
            $client = $ctx['client'];
            $phone = trim((string) ($client->phonenumber ?? ''));
            if ($client === null || $phone === '') {
                return $fail('No phone on client');
            }
            $masked = self::maskPhone($phone);
            $message = TemplateParser::parse('invoice_paylink', [
                '{invoiceid}'      => $ctx['number'],
                '{invoiceamount}'  => self::esc($ctx['amount']),
                '{invoiceduedate}' => (string) ($ctx['invoice']->duedate ?? ''),
                '{paylink}'        => self::payLink($invoiceId),
                '{firstname}'      => self::esc((string) ($client->firstname ?? '')),
                '{fullname}'       => self::esc(trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? ''))),
            ], TemplateParser::languageFor($client->language ?? ''));
            if ($message === null) {
                return $fail('Pay link template is switched off or empty', $masked);
            }
            $recent = Capsule::table('mod_kwtsms_log')
                ->where('event', 'invoice_paylink')
                ->where('clientid', (int) $ctx['invoice']->userid)
                ->where('message', $message)
                ->where('result', 'OK')
                ->where('created_at', '>=', date('Y-m-d H:i:s', time() - self::PAYLINK_COOLDOWN))
                ->exists();
            if ($recent) {
                return $fail('This pay link was sent less than 5 minutes ago', $masked, $message);
            }
            $send ??= [SmsHelper::class, 'send'];
            $res = $send($phone, $message, 'invoice_paylink', 'customer', (int) $ctx['invoice']->userid);
            $ok = (bool) ($res['success'] ?? false);
            $error = $ok ? null : (string) ($res['error'] ?? 'Send failed');
            return [
                'ok'        => $ok,
                'msgid'     => $ok && isset($res['msgid']) ? (string) $res['msgid'] : null,
                'error'     => $error,
                'phone'     => $masked,
                'text'      => $message,
                'test_mode' => (bool) ($res['test_mode'] ?? (GatewayManager::get('test_mode') === '1')),
            ];
        } catch (\Throwable $e) {
            Logger::logDebug('error', __METHOD__, 'Pay link send failed: ' . $e->getMessage());
            return $fail('Send failed');
        }
    }

    /** WHMCS CSRF token: generate_token() on 9.1, $_SESSION['token'] on older versions. */
    public static function csrfToken(): string
    {
        if (function_exists('generate_token')) {
            $t = (string) generate_token('plain');
            if ($t !== '') {
                return $t;
            }
        }
        return isset($_SESSION['token']) ? (string) $_SESSION['token'] : '';
    }

    /** Keep the first 3 and last 2 digits of a phone number: 96512345678 becomes 965******78. */
    public static function maskPhone(string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', $phone);
        if (strlen($digits) <= 5) {
            return str_repeat('*', strlen($digits));
        }
        return substr($digits, 0, 3) . str_repeat('*', strlen($digits) - 5) . substr($digits, -2);
    }

    /**
     * AfterModule* hooks: service id from $vars['params']['serviceid'], then the client SMS.
     *
     * @param array<string, mixed> $vars hook vars
     */
    public static function serviceEvent(string $event, string $hook, array $vars): void
    {
        $serviceId = (int) ($vars['params']['serviceid'] ?? 0);
        if ($serviceId === 0) {
            Logger::logDebug('warning', $hook, 'No serviceid in hook vars, skipping');
            return;
        }
        $svc = self::serviceContext($serviceId);
        if ($svc === null) {
            Logger::logDebug('warning', $hook, 'Service not found, skipping', ['serviceid' => $serviceId]);
            return;
        }
        self::sendToClient($event, $hook, $svc['userid'], [
            '{servicename}'   => self::esc($svc['servicename']),
            '{productname}'   => self::esc($svc['productname']),
            '{servicedomain}' => self::esc($svc['domain']),
        ]);
    }

    /**
     * AfterRegistrar* hooks: domain row by $vars['params']['domainid'], then the client SMS.
     *
     * @param array<string, mixed> $vars hook vars
     */
    public static function domainEvent(string $event, string $hook, array $vars): void
    {
        $domainId = (int) ($vars['params']['domainid'] ?? 0);
        if ($domainId === 0) {
            Logger::logDebug('warning', $hook, 'No domainid in hook vars, skipping');
            return;
        }
        $row = Capsule::table('tbldomains')->where('id', $domainId)->first(['userid', 'domain']);
        if ($row === null) {
            Logger::logDebug('warning', $hook, 'Domain not found, skipping', ['domainid' => $domainId]);
            return;
        }
        self::sendToClient($event, $hook, (int) $row->userid, ['{domain}' => self::esc((string) $row->domain)]);
    }

    /**
     * admin SMS path: gate admin_evt_<event> must be '1', admin phones set, template on.
     * Every skip is logged. $placeholders must already be escaped.
     *
     * @param array<string, string> $placeholders
     * @return bool true when SmsHelper::send was called
     */
    public static function sendToAdmins(string $event, string $hook, array $placeholders): bool
    {
        if (GatewayManager::get('admin_evt_' . $event) !== '1') {
            Logger::logDebug('info', $hook, 'Admin event switched off, skipping', ['event' => $event]);
            return false;
        }
        $phones = array_values(array_filter(array_map('trim', explode("\n", GatewayManager::get('admin_phones')))));
        if ($phones === []) {
            Logger::logDebug('info', $hook, 'No admin phones configured, skipping', ['event' => $event]);
            return false;
        }
        $message = TemplateParser::parse($event, $placeholders);
        if ($message === null) {
            Logger::logDebug('info', $hook, 'Template disabled or empty, skipping', ['event' => $event]);
            return false;
        }
        SmsHelper::send($phones, $message, $event, 'admin', null);
        return true;
    }
}
