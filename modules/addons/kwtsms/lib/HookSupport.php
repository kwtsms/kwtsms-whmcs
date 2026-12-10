<?php

/**
 * FILE:      modules/addons/kwtsms/lib/HookSupport.php
 * CREATED:   2026-12-10 13:07 +03
 * TASK:      Boss 3166, #1153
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

    /**
     * 2026-12-10 13:07 +03: run a hook body so an exception never breaks WHMCS; log it instead.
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
     * 2026-12-10 14:47 +03: no HTML escaping any more: an SMS is plain text, so O'Brien arrived as O&#039;Brien and
     * the SMS got longer. HTML is stripped by the library before sending and every admin view escapes on display.
     * Onyx #2313 LOW, Boss 3166, #1153.
     */
    public static function esc(string $value): string
    {
        return $value;
    }

    /** Cut a free-text value (ticket subject) to $max characters. */
    public static function cut(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }

    /**
     * 2026-12-10 13:07 +03: money string with the client's currency prefix/suffix and 3 decimals for 3-decimal currencies.
     */
    public static function money(float $amount, int $currencyId): string
    {
        $currency = Capsule::table('tblcurrencies')->where('id', $currencyId)->first(['code', 'prefix', 'suffix']);
        $decimals = in_array(strtoupper((string) ($currency->code ?? '')), self::THREE_DECIMALS, true) ? 3 : 2;
        return trim(($currency->prefix ?? '') . number_format($amount, $decimals) . ($currency->suffix ?? ''));
    }

    /**
     * 2026-12-10 13:07 +03: invoice row, its client, formatted amount and the number the client sees (invoicenum or id).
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
     * 2026-12-10 13:07 +03: service row with product name, for module hooks and cancellations.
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
        $domain = trim((string) ($service->domain ?? ''));
        return [
            'userid'      => (int) $service->userid,
            'productname' => $product,
            'domain'      => $domain,
            'servicename' => $domain !== '' ? trim($product . ' (' . $domain . ')') : $product,
        ];
    }

    /**
     * 2026-12-10 13:07 +03: full client-SMS path: client + phone, Arabic or English template, escaped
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
     * 2026-12-10 13:07 +03: AfterModule* hooks: service id from $vars['params']['serviceid'], then the client SMS.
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
     * 2026-12-10 13:07 +03: AfterRegistrar* hooks: domain row by $vars['params']['domainid'], then the client SMS.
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
     * 2026-12-10 13:07 +03: admin SMS path: gate admin_evt_<event> must be '1', admin phones set, template on.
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
