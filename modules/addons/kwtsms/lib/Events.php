<?php

/**
 * FILE:      modules/addons/kwtsms/lib/Events.php
 * AUTHOR:    kwtSMS
 * WHAT:      Catalog of the SMS events added in 1.1.0 (client and admin): label, description, placeholders,
 *            default on/off, default EN/AR templates. Also the seed list for a fresh activate() and upgrade().
 * WHY:       One place for event metadata, so hooks, activate(), upgrade(), the Templates tab and the tests agree.
 * USAGE:     Events::defaultTemplates(), Events::defaultToggles(), Events::catalog(), Events::upgrade().
 * DEPENDS:   WHMCS\Database\Capsule (tbladdonmodules).
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use WHMCS\Database\Capsule;

class Events
{
    private const MODULE = 'kwtsms';

    /**
     * new client events (1.1.0). default_on = value of evt_<key> on a FRESH activate;
     * upgrade() always inserts them OFF.
     *
     * always_on = the template switch is on even after an upgrade (nothing sends it automatically).
     *
     * @return array<string, array{label: string, description: string, placeholders: list<string>,
     *     default_on: bool, en: string, ar: string, always_on?: bool}>
     */
    public static function clientEvents(): array
    {
        $inv = ['{firstname}', '{fullname}', '{invoiceid}', '{invoiceamount}', '{invoiceduedate}', '{paylink}'];
        $svc = ['{firstname}', '{fullname}', '{servicename}', '{productname}', '{servicedomain}'];
        return [
            'invoice_created' => [
                'label' => 'Invoice Created',
                'description' => 'Sent to a client when a new invoice is created. Skipped for zero-total invoices.',
                'placeholders' => $inv,
                'default_on' => true,
                'en' => '{companyname}: new invoice #{invoiceid} for {invoiceamount}, due {invoiceduedate}.',
                'ar' => 'فاتورة جديدة #{invoiceid} بمبلغ {invoiceamount}، تستحق {invoiceduedate}. {companyname}',
            ],
            'invoice_reminder' => [
                'label' => 'Invoice Payment Reminder / Overdue',
                'description' => 'Sent when WHMCS sends a payment reminder or an overdue notice for an invoice.',
                'placeholders' => $inv,
                'default_on' => true,
                'en' => '{companyname}: payment reminder. Invoice #{invoiceid} for {invoiceamount} is due {invoiceduedate}.',
                'ar' => 'تذكير: الفاتورة #{invoiceid} بمبلغ {invoiceamount} تستحق {invoiceduedate}. {companyname}',
            ],
            // 1.2.0: sent only on request (HookSupport::sendInvoicePayLink), never by a WHMCS hook.
            'invoice_paylink' => [
                'label' => 'Invoice Pay Link',
                'description' => 'Sent when an invoice pay link is sent by SMS from a button or script. No WHMCS event sends it by itself.',
                'placeholders' => $inv,
                'default_on' => true,
                'always_on' => true,
                'en' => 'Invoice {invoiceid}: {invoiceamount}, due {invoiceduedate}. Pay here: {paylink}',
                'ar' => 'فاتورة {invoiceid}: {invoiceamount}، تستحق {invoiceduedate}. ادفعوا هنا: {paylink}',
            ],
            'order_confirmation' => [
                'label' => 'Order Confirmation',
                'description' => 'Sent to a client when their order is placed. The admin alert is separate.',
                'placeholders' => ['{firstname}', '{fullname}', '{orderid}', '{ordertotal}'],
                'default_on' => true,
                'en' => '{companyname}: we received your order #{orderid}, total {ordertotal}. Thank you.',
                'ar' => 'استلمنا طلبك #{orderid} بمبلغ {ordertotal}. شكراً، {companyname}.',
            ],
            'service_active' => [
                'label' => 'Service Active',
                'description' => 'Sent to a client when a service is created and active.',
                'placeholders' => $svc,
                'default_on' => true,
                'en' => '{companyname}: your service {servicename} is now active.',
                'ar' => 'تم تفعيل خدمتك {servicename}. {companyname}',
            ],
            'service_suspended' => [
                'label' => 'Service Suspended',
                'description' => 'Sent to a client when a service is suspended.',
                'placeholders' => $svc,
                'default_on' => true,
                'en' => '{companyname}: your service {servicename} has been suspended. Please contact us.',
                'ar' => 'تم تعليق خدمتك {servicename}. تواصل معنا. {companyname}',
            ],
            'service_unsuspended' => [
                'label' => 'Service Unsuspended',
                'description' => 'Sent to a client when a suspended service is reactivated.',
                'placeholders' => $svc,
                'default_on' => true,
                'en' => '{companyname}: your service {servicename} has been reactivated.',
                'ar' => 'تمت إعادة تفعيل خدمتك {servicename}. {companyname}',
            ],
            'service_terminated' => [
                'label' => 'Service Terminated',
                'description' => 'Sent to a client when a service is terminated. Off by default on a new install.',
                'placeholders' => $svc,
                'default_on' => false,
                'en' => '{companyname}: your service {servicename} has been terminated.',
                'ar' => 'تم إنهاء خدمتك {servicename}. {companyname}',
            ],
            'ticket_reply' => [
                'label' => 'Ticket Reply',
                'description' => 'Sent to a client when staff reply to their ticket. The reply text is never sent.',
                'placeholders' => ['{firstname}', '{fullname}', '{ticketid}', '{ticketsubject}'],
                'default_on' => true,
                'en' => '{companyname}: new reply on ticket #{ticketid}. Log in to read it.',
                'ar' => 'رد جديد على تذكرتك #{ticketid}. سجل الدخول للاطلاع. {companyname}',
            ],
            'domain_registered' => [
                'label' => 'Domain Registered',
                'description' => 'Sent to a client when their domain is registered.',
                'placeholders' => ['{firstname}', '{fullname}', '{domain}'],
                'default_on' => true,
                'en' => '{companyname}: your domain {domain} has been registered.',
                'ar' => 'تم تسجيل نطاقك {domain}. {companyname}',
            ],
            'domain_renewed' => [
                'label' => 'Domain Renewed',
                'description' => 'Sent to a client when their domain is renewed.',
                'placeholders' => ['{firstname}', '{fullname}', '{domain}'],
                'default_on' => true,
                'en' => '{companyname}: your domain {domain} has been renewed.',
                'ar' => 'تم تجديد نطاقك {domain}. {companyname}',
            ],
        ];
    }

    /**
     * new admin events (1.1.0). English only: admin phones carry no language.
     * Gate = admin_evt_<key> (Integrations tab, OFF by default); evt_<key> is the template switch parse() reads.
     *
     * @return array<string, array{label: string, description: string, placeholders: list<string>, en: string}>
     */
    public static function adminEvents(): array
    {
        return [
            'admin_ticket_open' => [
                'label' => 'New Ticket (Admin Alert)',
                'description' => 'Sent to admin phones when a client opens a ticket. The message body is never sent.',
                'placeholders' => ['{ticketid}', '{department}', '{fullname}'],
                'en' => '{companyname}: new ticket #{ticketid} in {department} from {fullname}.',
            ],
            'admin_cancellation' => [
                'label' => 'Cancellation Request (Admin Alert)',
                'description' => 'Sent to admin phones when a client requests a cancellation.',
                'placeholders' => ['{fullname}', '{servicename}', '{canceltype}'],
                'en' => '{companyname}: cancellation request from {fullname} for {servicename} ({canceltype}).',
            ],
            'admin_invoice_paid' => [
                'label' => 'Invoice Paid (Admin Alert)',
                'description' => 'Sent to admin phones when an invoice is paid.',
                'placeholders' => ['{fullname}', '{invoiceid}', '{invoiceamount}'],
                'en' => '{companyname}: invoice #{invoiceid} ({invoiceamount}) paid by {fullname}.',
            ],
        ];
    }

    /**
     * UI catalog for the Templates tab: the three original events plus the new ones.
     *
     * @return array<string, array{label: string, description: string, placeholders: list<string>}>
     */
    public static function catalog(): array
    {
        $out = [
            'client_registration' => [
                'label' => 'Client Registration',
                'description' => 'Sent to a new client when their account is created in WHMCS.',
                'placeholders' => ['{firstname}', '{fullname}'],
            ],
            'invoice_paid' => [
                'label' => 'Invoice Paid',
                'description' => 'Sent to a client when an invoice is marked as paid.',
                'placeholders' => ['{firstname}', '{fullname}', '{invoiceid}', '{invoiceamount}', '{invoiceduedate}'],
            ],
        ];
        foreach (self::clientEvents() as $key => $meta) {
            $out[$key] = [
                'label' => $meta['label'],
                'description' => $meta['description'],
                'placeholders' => $meta['placeholders'],
            ];
        }
        $out['admin_new_order'] = [
            'label' => 'New Order (Admin Alert)',
            'description' => 'Sent to admin phones when a new order is placed via shopping cart.',
            'placeholders' => ['{orderid}', '{fullname}', '{firstname}'],
        ];
        foreach (self::adminEvents() as $key => $meta) {
            $out[$key] = [
                'label' => $meta['label'],
                'description' => $meta['description'],
                'placeholders' => $meta['placeholders'],
            ];
        }
        return $out;
    }

    /**
     * Keys the Templates tab may save (toggle evt_<key> and content tpl_<key>).
     *
     * @return list<string>
     */
    public static function templateKeys(): array
    {
        return array_keys(self::catalog());
    }

    /**
     * Admin gate keys (admin_evt_<key>) the Integrations tab may save.
     *
     * @return list<string>
     */
    public static function adminGateKeys(): array
    {
        $keys = ['admin_evt_admin_new_order'];
        foreach (array_keys(self::adminEvents()) as $key) {
            $keys[] = 'admin_evt_' . $key;
        }
        return $keys;
    }

    /**
     * tpl_ settings of the new events (EN, client AR).
     *
     * @return array<string, string>
     */
    public static function defaultTemplates(): array
    {
        $out = [];
        foreach (self::clientEvents() as $key => $meta) {
            $out['tpl_' . $key] = $meta['en'];
            $out['tpl_' . $key . '_ar'] = $meta['ar'];
        }
        foreach (self::adminEvents() as $key => $meta) {
            $out['tpl_' . $key] = $meta['en'];
        }
        return $out;
    }

    /**
     * evt_ / admin_evt_ settings of the new events.
     *
     * @param bool $fresh true = fresh activate (client events per default_on); false = upgrade (all OFF)
     * @return array<string, string>
     */
    public static function defaultToggles(bool $fresh): array
    {
        $out = [];
        foreach (self::clientEvents() as $key => $meta) {
            $on = ($fresh && $meta['default_on']) || !empty($meta['always_on']);
            $out['evt_' . $key] = $on ? '1' : '0';
        }
        foreach (array_keys(self::adminEvents()) as $key) {
            // The template switch stays on; the admin gate (admin_evt_) is what keeps it silent until enabled.
            $out['evt_' . $key] = '1';
            $out['admin_evt_' . $key] = '0';
        }
        return $out;
    }

    /**
     * upgrade from a version without these events. Inserts only settings that do not exist:
     * toggles OFF, templates never overwritten (an admin's edit survives).
     *
     * @return int number of settings inserted
     */
    public static function upgrade(): int
    {
        $inserted = 0;
        $settings = array_merge(self::defaultToggles(false), self::defaultTemplates());
        foreach ($settings as $key => $value) {
            $exists = Capsule::table('tbladdonmodules')
                ->where('module', self::MODULE)
                ->where('setting', $key)
                ->exists();
            if (!$exists) {
                Capsule::table('tbladdonmodules')->insert(['module' => self::MODULE, 'setting' => $key, 'value' => $value]);
                $inserted++;
            }
        }
        return $inserted;
    }
}
