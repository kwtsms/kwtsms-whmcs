<?php

/**
 * kwtSMS WHMCS Module: Hooks
 *
 * Description: All WHMCS hook registrations for the kwtSMS addon.
 *   This file is auto-loaded by WHMCS from /modules/addons/kwtsms/.
 *   No manual registration is needed.
 *
 * Phase 1 hooks:
 *   ClientAdd               -- SMS to new client on registration
 *   InvoicePaid             -- SMS to client when invoice is paid
 *   AfterShoppingCartCheckout -- SMS to admin(s) on new order
 *   DailyCronJob            -- daily balance/senderid/coverage sync
 *
 * 1.1.0 hooks: InvoiceCreated, InvoicePaymentReminder, InvoicePaid (admin,
 *   priority 2), AfterShoppingCartCheckout (client, priority 2), AfterModuleCreate/Suspend/Unsuspend/Terminate,
 *   TicketAdminReply, AfterRegistrarRegistration/Renewal, TicketOpen (admin), CancellationRequest (admin).
 *
 * All SMS sends delegate to SmsHelper::send(). No hook reimplements send logic.
 *
 * Related files: lib/SmsHelper.php, lib/TemplateParser.php, lib/CronHelper.php,
 *   lib/GatewayManager.php
 *
 * @package kwtsms
 */

declare(strict_types=1);

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/vendor/autoload.php';

use WHMCS\Database\Capsule;
use KwtSMS\WHMCS\SmsHelper;
use KwtSMS\WHMCS\TemplateParser;
use KwtSMS\WHMCS\CronHelper;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\HookSupport; // helpers of the 1.1.0 hooks
use KwtSMS\WHMCS\Logger;
use KwtSMS\WHMCS\PayLinkAction;

/**
 * ClientAdd hook -- fires when a new client account is created.
 * Sends a welcome SMS to the client's registered phone number.
 *
 * Available $vars keys: userid, firstname, lastname, email, phonenumber,
 *   companyname, address1, city, state, postcode, country, currency, language
 */
// body inside HookSupport::guard like the 1.1.0 hooks:
// a DB error never reaches the WHMCS flow
add_hook('ClientAdd', 1, fn (array $vars) => HookSupport::guard('hook:ClientAdd', function () use ($vars): void {
    $clientId = (int) ($vars['userid'] ?? 0);
    $phone = trim($vars['phonenumber'] ?? '');

    if (empty($phone)) {
        Logger::logDebug('info', 'hook:ClientAdd', 'No phone number on client, skipping', ['clientid' => $clientId]);
        return;
    }

    $placeholders = [
        // SMS is plain text, no HTML escape
        '{firstname}' => (string) ($vars['firstname'] ?? ''),
        '{fullname}'  => (string) (trim(($vars['firstname'] ?? '') . ' ' . ($vars['lastname'] ?? ''))),
    ];

    // send the Arabic template to a client whose language is Arabic.
    // ClientAdd from the client-area sign-up carries no language in $vars (e2e: client saved
    // 'arabic', SMS went out in English); read the saved client row when $vars has none.
    $clientLang = (string) ($vars['language'] ?? '');
    if ($clientLang === '' && $clientId > 0) {
        $clientLang = (string) (Capsule::table('tblclients')->where('id', $clientId)->value('language') ?? '');
    }
    $lang = TemplateParser::languageFor($clientLang);
    $message = TemplateParser::parse('client_registration', $placeholders, $lang);
    if ($message === null) {
        Logger::logDebug('info', 'hook:ClientAdd', 'Template disabled or empty, skipping', ['clientid' => $clientId]);
        return;
    }

    SmsHelper::send($phone, $message, 'client_registration', 'customer', $clientId);
}));

/**
 * InvoicePaid hook -- fires when an invoice is marked as paid.
 * Sends payment confirmation SMS to the invoice owner's phone.
 *
 * Available $vars keys: invoiceid, userid
 * Must query tblclients and tblinvoices for phone/amount details.
 */
// body inside HookSupport::guard like the 1.1.0 hooks:
// a DB error never reaches the WHMCS flow
add_hook('InvoicePaid', 1, fn (array $vars) => HookSupport::guard('hook:InvoicePaid', function () use ($vars): void {
    $invoiceId = (int) ($vars['invoiceid'] ?? 0);

    if ($invoiceId === 0) {
        return;
    }

    $invoice = Capsule::table('tblinvoices')
        ->where('id', $invoiceId)
        // tblinvoices has no currency column; the old 'currencysymbol' select threw and no SMS was sent
        // invoicenum added: WHMCS shows invoicenum as the invoice number when it is set
        // (sequential numbering, imported invoices); the SMS must quote the number the client sees.
        ->first(['userid', 'total', 'duedate', 'invoicenum']);

    if ($invoice === null) {
        Logger::logDebug('warning', 'hook:InvoicePaid', 'Invoice not found', ['invoiceid' => $invoiceId]);
        return;
    }

    $clientId = (int) $invoice->userid;

    $client = Capsule::table('tblclients')
        ->where('id', $clientId)
        // language added for the Arabic template.
        ->first(['firstname', 'lastname', 'phonenumber', 'currency', 'language']);

    if ($client === null || empty($client->phonenumber)) {
        Logger::logDebug('info', 'hook:InvoicePaid', 'No phone on client, skipping', ['clientid' => $clientId]);
        return;
    }

    // currency prefix/suffix from the client's currency
    // code added; 3-decimal currencies (KWD, BHD, OMR, JOD, IQD, LYD, TND) print 3 decimals,
    // so KD 12.500 never reads 12.50.
    $currency = Capsule::table('tblcurrencies')->where('id', (int) ($client->currency ?? 0))
        ->first(['code', 'prefix', 'suffix']);
    $threeDecimals = ['KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'LYD', 'TND'];
    $decimals = in_array(strtoupper((string) ($currency->code ?? '')), $threeDecimals, true) ? 3 : 2;
    $amount = trim(($currency->prefix ?? '') . number_format((float) $invoice->total, $decimals)
        . ($currency->suffix ?? ''));
    // the number the client sees (invoicenum when set).
    $invoiceNum = trim((string) ($invoice->invoicenum ?? ''));
    $placeholders = [
        // SMS is plain text, no HTML escape
        '{firstname}'      => (string) ($client->firstname ?? ''),
        '{fullname}'       => (string) (trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? ''))),
        // invoicenum when set, else the id (same rule as the WHMCS client area).
        '{invoiceid}'      => $invoiceNum !== '' ? $invoiceNum : (string) $invoiceId,
        '{invoiceamount}'  => $amount,
        '{invoiceduedate}' => $invoice->duedate ?? '',
    ];

    // Arabic template for an Arabic client.
    $lang = TemplateParser::languageFor($client->language ?? '');
    $message = TemplateParser::parse('invoice_paid', $placeholders, $lang);
    if ($message === null) {
        Logger::logDebug('info', 'hook:InvoicePaid', 'Template disabled or empty, skipping', ['invoiceid' => $invoiceId]);
        return;
    }

    SmsHelper::send($client->phonenumber, $message, 'invoice_paid', 'customer', $clientId);
}));

/**
 * AfterShoppingCartCheckout hook -- fires after a new order is placed.
 * Sends new order alert SMS to the configured admin phone numbers.
 *
 * Available $vars keys: OrderID, UserID, OrderDetails (array), PaymentMethod
 * Admin phones are newline-separated in tbladdonmodules: admin_phones
 * Admin event must be enabled: admin_evt_admin_new_order = 1
 */
// body inside HookSupport::guard like the 1.1.0 hooks:
// a DB error never reaches the WHMCS flow
// label shortened to keep the line under 140 (CI phpcs)
add_hook('AfterShoppingCartCheckout', 1, fn (array $vars) => HookSupport::guard('hook:CartCheckout', function () use ($vars): void {
    $orderId = (int) ($vars['OrderID'] ?? 0);
    $userId  = (int) ($vars['UserID'] ?? 0);
    // AfterShoppingCartCheckout passes no UserID; read the order's client so the alert names them
    if ($userId === 0 && $orderId > 0) {
        $userId = (int) Capsule::table('tblorders')->where('id', $orderId)->value('userid');
    }

    // Check admin event enabled
    $adminEvtEnabled = GatewayManager::get('admin_evt_admin_new_order');
    if ($adminEvtEnabled !== '1') {
        return;
    }

    $adminPhones = trim(GatewayManager::get('admin_phones'));
    if (empty($adminPhones)) {
        Logger::logDebug('info', 'hook:AfterShoppingCartCheckout', 'No admin phones configured, skipping');
        return;
    }

    // Fetch client name for the template
    $client = null;
    if ($userId > 0) {
        $client = Capsule::table('tblclients')
            ->where('id', $userId)
            ->first(['firstname', 'lastname']);
    }

    $fullName  = $client ? trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? '')) : 'Guest';
    $placeholders = [
        '{orderid}'   => (string) $orderId,
        // SMS is plain text, no HTML escape
        '{fullname}'  => (string) ($fullName),
        '{firstname}' => (string) ($client->firstname ?? ''),
    ];

    $message = TemplateParser::parse('admin_new_order', $placeholders);
    if ($message === null) {
        // Fallback message if template is disabled or empty
        $message = 'New order #' . $orderId . ' by ' . $fullName . '.';
    }

    // Parse newline-separated admin phone list
    $phones = array_filter(array_map('trim', explode("\n", $adminPhones)));
    if (empty($phones)) {
        return;
    }

    SmsHelper::send(array_values($phones), $message, 'admin_new_order', 'admin', null);
}));

/*
 * 1.1.0 events. Every body runs inside HookSupport::guard(), every early
 * return is logged by HookSupport (Logger::logDebug), SMS goes through SmsHelper::send. New events stay OFF on an
 * upgraded site until an admin enables them (kwtsms_upgrade).
 */

/**
 * InvoiceCreated -- client SMS: new invoice number, amount, due date.
 * $vars: invoiceid, status, source, user. Skips zero-total and non-Unpaid (Draft, Paid, Cancelled) invoices.
 */
add_hook('InvoiceCreated', 1, function (array $vars): void {
    HookSupport::guard('hook:InvoiceCreated', function () use ($vars): void {
        $invoiceId = (int) ($vars['invoiceid'] ?? 0);
        $ctx = $invoiceId > 0 ? HookSupport::invoiceContext($invoiceId) : null;
        if ($ctx === null) {
            Logger::logDebug('warning', 'hook:InvoiceCreated', 'Invoice not found, skipping', ['invoiceid' => $invoiceId]);
            return;
        }
        if ((float) $ctx['invoice']->total <= 0) {
            Logger::logDebug('info', 'hook:InvoiceCreated', 'Invoice total is 0, skipping', ['invoiceid' => $invoiceId]);
            return;
        }
        if ((string) $ctx['invoice']->status !== 'Unpaid') {
            Logger::logDebug('info', 'hook:InvoiceCreated', 'Invoice is not Unpaid, skipping', [
                'invoiceid' => $invoiceId, 'status' => (string) $ctx['invoice']->status,
            ]);
            return;
        }
        HookSupport::sendToClient('invoice_created', 'hook:InvoiceCreated', (int) $ctx['invoice']->userid, [
            '{invoiceid}'      => $ctx['number'],
            '{invoiceamount}'  => HookSupport::esc($ctx['amount']),
            '{invoiceduedate}' => (string) ($ctx['invoice']->duedate ?? ''),
            '{paylink}'        => HookSupport::payLink($invoiceId),
        ], $ctx['client']);
    });
});

/**
 * InvoicePaymentReminder -- client SMS: one neutral text for the reminder and the first/second/third overdue notices.
 * $vars: invoiceid, type (reminder, firstoverdue, secondoverdue, thirdoverdue).
 */
add_hook('InvoicePaymentReminder', 1, function (array $vars): void {
    HookSupport::guard('hook:InvoicePaymentReminder', function () use ($vars): void {
        $invoiceId = (int) ($vars['invoiceid'] ?? 0);
        $ctx = $invoiceId > 0 ? HookSupport::invoiceContext($invoiceId) : null;
        if ($ctx === null) {
            Logger::logDebug('warning', 'hook:InvoicePaymentReminder', 'Invoice not found, skipping', ['invoiceid' => $invoiceId]);
            return;
        }
        HookSupport::sendToClient('invoice_reminder', 'hook:InvoicePaymentReminder', (int) $ctx['invoice']->userid, [
            '{invoiceid}'      => $ctx['number'],
            '{invoiceamount}'  => HookSupport::esc($ctx['amount']),
            '{invoiceduedate}' => (string) ($ctx['invoice']->duedate ?? ''),
            '{paylink}'        => HookSupport::payLink($invoiceId),
        ], $ctx['client']);
    });
});

/**
 * InvoicePaid (admin side) -- second hook, priority 2, so the client hook above stays untouched.
 * $vars: invoiceid. Sends to admin_phones when admin_evt_admin_invoice_paid = 1.
 */
add_hook('InvoicePaid', 2, function (array $vars): void {
    HookSupport::guard('hook:InvoicePaid:admin', function () use ($vars): void {
        $invoiceId = (int) ($vars['invoiceid'] ?? 0);
        // Gate first: a switched-off alert costs no queries beyond this one.
        if (GatewayManager::get('admin_evt_admin_invoice_paid') !== '1') {
            Logger::logDebug('info', 'hook:InvoicePaid:admin', 'Admin event switched off, skipping', ['invoiceid' => $invoiceId]);
            return;
        }
        $ctx = $invoiceId > 0 ? HookSupport::invoiceContext($invoiceId) : null;
        if ($ctx === null) {
            Logger::logDebug('warning', 'hook:InvoicePaid:admin', 'Invoice not found, skipping', ['invoiceid' => $invoiceId]);
            return;
        }
        $client = $ctx['client'];
        HookSupport::sendToAdmins('admin_invoice_paid', 'hook:InvoicePaid:admin', [
            '{invoiceid}'     => $ctx['number'],
            '{invoiceamount}' => HookSupport::esc($ctx['amount']),
            '{fullname}'      => HookSupport::esc($client ? trim(($client->firstname ?? '') . ' ' . ($client->lastname ?? '')) : 'Unknown'),
        ]);
    });
});

/**
 * AfterShoppingCartCheckout (client side) -- second hook, priority 2; the admin alert hook above is untouched.
 * $vars: OrderID, OrderNumber, InvoiceID, ServiceIDs, TotalDue (UserID is not passed: read from tblorders).
 */
add_hook('AfterShoppingCartCheckout', 2, function (array $vars): void {
    HookSupport::guard('hook:AfterShoppingCartCheckout:client', function () use ($vars): void {
        $orderId = (int) ($vars['OrderID'] ?? 0);
        $order = $orderId > 0
            ? Capsule::table('tblorders')->where('id', $orderId)->first(['userid', 'amount', 'ordernum'])
            : null;
        if ($order === null) {
            Logger::logDebug('warning', 'hook:AfterShoppingCartCheckout:client', 'Order not found, skipping', ['orderid' => $orderId]);
            return;
        }
        $client = Capsule::table('tblclients')->where('id', (int) $order->userid)
            ->first(['firstname', 'lastname', 'phonenumber', 'currency', 'language']);
        // The number the client sees: ordernum when set, else the id.
        $number = trim((string) ($order->ordernum ?? ''));
        HookSupport::sendToClient('order_confirmation', 'hook:AfterShoppingCartCheckout:client', (int) $order->userid, [
            '{orderid}'    => $number !== '' ? $number : (string) $orderId,
            '{ordertotal}' => HookSupport::esc(HookSupport::money((float) $order->amount, (int) ($client->currency ?? 0))),
        ], $client);
    });
});

/** AfterModuleCreate -- client SMS: service is active. $vars: params (serviceid, userid, domain, ...). */
add_hook('AfterModuleCreate', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterModuleCreate', function () use ($vars): void {
        HookSupport::serviceEvent('service_active', 'hook:AfterModuleCreate', $vars);
    });
});

/** AfterModuleSuspend -- client SMS: service suspended. $vars: params (serviceid, ...). */
add_hook('AfterModuleSuspend', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterModuleSuspend', function () use ($vars): void {
        HookSupport::serviceEvent('service_suspended', 'hook:AfterModuleSuspend', $vars);
    });
});

/** AfterModuleUnsuspend -- client SMS: service reactivated. $vars: params (serviceid, ...). */
add_hook('AfterModuleUnsuspend', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterModuleUnsuspend', function () use ($vars): void {
        HookSupport::serviceEvent('service_unsuspended', 'hook:AfterModuleUnsuspend', $vars);
    });
});

/** AfterModuleTerminate -- client SMS: service terminated. $vars: params (serviceid, ...). */
add_hook('AfterModuleTerminate', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterModuleTerminate', function () use ($vars): void {
        HookSupport::serviceEvent('service_terminated', 'hook:AfterModuleTerminate', $vars);
    });
});

/**
 * TicketAdminReply -- client SMS: ticket number and subject only. The reply text ($vars['message']) is never read.
 * $vars: ticketid, replyid, deptid, deptname, subject, message, priority, admin, status.
 */
add_hook('TicketAdminReply', 1, function (array $vars): void {
    HookSupport::guard('hook:TicketAdminReply', function () use ($vars): void {
        $ticketId = (int) ($vars['ticketid'] ?? 0);
        $ticket = $ticketId > 0 ? Capsule::table('tbltickets')->where('id', $ticketId)->first(['tid', 'userid', 'title']) : null;
        if ($ticket === null) {
            Logger::logDebug('warning', 'hook:TicketAdminReply', 'Ticket not found, skipping', ['ticketid' => $ticketId]);
            return;
        }
        if ((int) $ticket->userid === 0) {
            Logger::logDebug('info', 'hook:TicketAdminReply', 'Ticket has no client account (guest), skipping', ['ticketid' => $ticketId]);
            return;
        }
        $subject = (string) ($vars['subject'] ?? '') !== '' ? (string) $vars['subject'] : (string) ($ticket->title ?? '');
        HookSupport::sendToClient('ticket_reply', 'hook:TicketAdminReply', (int) $ticket->userid, [
            '{ticketid}'      => HookSupport::esc((string) $ticket->tid),
            '{ticketsubject}' => HookSupport::esc(HookSupport::cut($subject, 40)),
        ]);
    });
});

/** AfterRegistrarRegistration -- client SMS: domain registered. $vars: params (domainid, ...). */
add_hook('AfterRegistrarRegistration', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterRegistrarRegistration', function () use ($vars): void {
        HookSupport::domainEvent('domain_registered', 'hook:AfterRegistrarRegistration', $vars);
    });
});

/** AfterRegistrarRenewal -- client SMS: domain renewed. $vars: params (domainid, ...). */
add_hook('AfterRegistrarRenewal', 1, function (array $vars): void {
    HookSupport::guard('hook:AfterRegistrarRenewal', function () use ($vars): void {
        HookSupport::domainEvent('domain_renewed', 'hook:AfterRegistrarRenewal', $vars);
    });
});

/**
 * TicketOpen -- admin SMS: ticket number, department, client name. The message body is never read.
 * $vars: ticketid, userid, deptid, deptname, subject, message, priority.
 */
add_hook('TicketOpen', 1, function (array $vars): void {
    HookSupport::guard('hook:TicketOpen', function () use ($vars): void {
        $ticketId = (int) ($vars['ticketid'] ?? 0);
        if (GatewayManager::get('admin_evt_admin_ticket_open') !== '1') {
            Logger::logDebug('info', 'hook:TicketOpen', 'Admin event switched off, skipping', ['ticketid' => $ticketId]);
            return;
        }
        $ticket = $ticketId > 0 ? Capsule::table('tbltickets')->where('id', $ticketId)->first(['tid', 'userid', 'did', 'name']) : null;
        if ($ticket === null) {
            Logger::logDebug('warning', 'hook:TicketOpen', 'Ticket not found, skipping', ['ticketid' => $ticketId]);
            return;
        }
        $department = (string) ($vars['deptname'] ?? '');
        if ($department === '') {
            $department = (string) (Capsule::table('tblticketdepartments')->where('id', (int) $ticket->did)->value('name') ?? '');
        }
        $name = trim((string) ($ticket->name ?? ''));
        if ((int) $ticket->userid > 0) {
            $c = Capsule::table('tblclients')->where('id', (int) $ticket->userid)->first(['firstname', 'lastname']);
            $name = $c ? trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? '')) : $name;
        }
        HookSupport::sendToAdmins('admin_ticket_open', 'hook:TicketOpen', [
            '{ticketid}'   => HookSupport::esc((string) $ticket->tid),
            '{department}' => HookSupport::esc($department),
            // a guest sets this name; cut to 40 characters like the subject
            '{fullname}'   => HookSupport::esc(HookSupport::cut($name !== '' ? $name : 'Guest', 40)),
        ]);
    });
});

/**
 * CancellationRequest -- admin SMS: client, product, type.
 * $vars: userid, relid (service id), reason, type (Immediate or End of Billing Period). The reason is never sent.
 */
add_hook('CancellationRequest', 1, function (array $vars): void {
    HookSupport::guard('hook:CancellationRequest', function () use ($vars): void {
        $serviceId = (int) ($vars['relid'] ?? 0);
        if (GatewayManager::get('admin_evt_admin_cancellation') !== '1') {
            Logger::logDebug('info', 'hook:CancellationRequest', 'Admin event switched off, skipping', ['serviceid' => $serviceId]);
            return;
        }
        $svc = $serviceId > 0 ? HookSupport::serviceContext($serviceId) : null;
        if ($svc === null) {
            Logger::logDebug('warning', 'hook:CancellationRequest', 'Service not found, skipping', ['serviceid' => $serviceId]);
            return;
        }
        $userId = (int) ($vars['userid'] ?? 0) ?: $svc['userid'];
        $c = Capsule::table('tblclients')->where('id', $userId)->first(['firstname', 'lastname']);
        $name = $c ? trim(($c->firstname ?? '') . ' ' . ($c->lastname ?? '')) : '';
        HookSupport::sendToAdmins('admin_cancellation', 'hook:CancellationRequest', [
            '{fullname}'    => HookSupport::esc($name !== '' ? $name : 'Unknown'),
            '{servicename}' => HookSupport::esc($svc['servicename']),
            '{canceltype}'  => HookSupport::esc((string) ($vars['type'] ?? '')),
        ]);
    });
});

/**
 * DailyCronJob hook -- fires once per day when WHMCS cron runs.
 * Refreshes balance, sender IDs, and coverage cache.
 * $vars contains 'time' (Unix timestamp of cron run).
 */
add_hook('DailyCronJob', 1, function (array $vars): void {
    CronHelper::syncGateway();
});

/**
 * AdminInvoicesControlsOutput -- "Pay link" box (copy the link, send it by SMS) on the admin invoice page.
 * Shown for Unpaid invoices only and only when the gateway is enabled. $vars: invoiceid, userid, status.
 * The returned HTML has no <form> (the controls area can sit inside one); the Send button posts with fetch.
 */
add_hook('AdminInvoicesControlsOutput', 1, function (array $vars): string {
    $html = '';
    HookSupport::guard('hook:AdminInvoicesControlsOutput', function () use ($vars, &$html): void {
        $invoiceId = (int) ($vars['invoiceid'] ?? 0);
        if ($invoiceId <= 0 || GatewayManager::get('gateway_enabled') !== '1') {
            return;
        }
        $status = (string) (\WHMCS\Database\Capsule::table('tblinvoices')->where('id', $invoiceId)->value('status') ?? '');
        $adminId = (int) ($_SESSION['adminid'] ?? 0);
        // Only the send roles (Settings > Access) get the box; the endpoint checks again.
        if (!\KwtSMS\WHMCS\Access::can(\KwtSMS\WHMCS\Access::SEND, $adminId)) {
            return;
        }
        $html = PayLinkAction::box(
            $invoiceId,
            $status,
            HookSupport::csrfToken(),
            'addonmodules.php?module=kwtsms&ajax=paylink_send',
            PayLinkAction::lang(PayLinkAction::adminLanguage($adminId))
        );
    });
    return $html;
});
