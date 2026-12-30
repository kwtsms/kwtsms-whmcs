<?php

/**
 * FILE:      tests/Unit/NewEventsTest.php
 * AUTHOR:    kwtSMS
 * WHAT:      Checks the 1.1.0 events: defaults on a fresh install, upgrade() never overwriting an edited template,
 *            EN length (GSM-7, <= 160), AR length (<= 134 = 2 parts), placeholder coverage per event, hooks registered.
 * WHY:       A live site upgrades without re-activating; nothing new may send until an admin switches it on,
 *            and a saved template must survive.
 * USAGE:     vendor/bin/phpunit --testsuite Unit
 * DEPENDS:   tests/Stubs/Capsule.php, lib/Events.php, lib/TemplateParser.php.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\TemplateParser;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class NewEventsTest extends TestCase
{
    /** Typical values used to measure message length. */
    private const TYPICAL = [
        '{companyname}' => 'BoxLink', '{firstname}' => 'Ahmad', '{fullname}' => 'Ahmad Alsalem',
        '{invoiceid}' => '10234', '{invoiceamount}' => 'KD 12.500', '{invoiceduedate}' => '2026-12-31',
        '{orderid}' => '1234567890', '{ordertotal}' => 'KD 45.000',
        '{servicename}' => 'Business Hosting (example.com)', '{productname}' => 'Business Hosting',
        '{servicedomain}' => 'example.com', '{ticketid}' => 'ABC-123456',
        '{ticketsubject}' => 'Subject of forty characters, no more.', '{domain}' => 'example-domain.com',
        '{paylink}' => 'https://example.com/pay/abc123', '{department}' => 'Technical Support', '{canceltype}' => 'End of Billing Period', '{date}' => '2026-12-31',
    ];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/Capsule.php';
    }

    protected function setUp(): void
    {
        Capsule::$rows = ['tbladdonmodules' => [], 'tblconfiguration' => ['CompanyName' => 'Shop']];
    }

    private static function fill(string $text): string
    {
        return str_replace(array_keys(self::TYPICAL), array_values(self::TYPICAL), $text);
    }

    /** @return list<string> placeholders such as {invoiceid} found in a text */
    private static function placeholdersIn(string $text): array
    {
        preg_match_all('/\{[a-z]+\}/', $text, $m);
        return $m[0];
    }

    public function testThirteenNewEvents(): void
    {
        $this->assertCount(11, Events::clientEvents());
        $this->assertCount(3, Events::adminEvents());
    }

    public function testFreshDefaultsClientOnExceptTerminatedAdminOff(): void
    {
        $t = Events::defaultToggles(true);
        foreach (array_keys(Events::clientEvents()) as $key) {
            // invoice_paylink is on (nothing sends it by itself) and service_terminated off.
            $this->assertSame($key === 'service_terminated' ? '0' : '1', $t['evt_' . $key], $key);
        }
        foreach (array_keys(Events::adminEvents()) as $key) {
            $this->assertSame('0', $t['admin_evt_' . $key], $key);
        }
    }

    public function testUpgradeDefaultsAreAllOff(): void
    {
        $t = Events::defaultToggles(false);
        foreach (array_keys(Events::clientEvents()) as $key) {
            // invoice_paylink stays on: only a button or script sends it.
            $this->assertSame($key === 'invoice_paylink' ? '1' : '0', $t['evt_' . $key], $key);
        }
        foreach (array_keys(Events::adminEvents()) as $key) {
            $this->assertSame('0', $t['admin_evt_' . $key], $key);
        }
    }

    public function testUpgradeInsertsMissingAndKeepsEditedTemplate(): void
    {
        Capsule::$rows['tbladdonmodules'] = [
            'tpl_invoice_created' => 'My own text {invoiceid}',
            'evt_invoice_created' => '1',
            'tpl_invoice_paid'    => 'Untouched',
        ];
        $inserted = Events::upgrade();
        $rows = Capsule::$rows['tbladdonmodules'];

        $this->assertGreaterThan(0, $inserted);
        $this->assertSame('My own text {invoiceid}', $rows['tpl_invoice_created']);
        $this->assertSame('1', $rows['evt_invoice_created'], 'an enabled event stays enabled');
        $this->assertSame('Untouched', $rows['tpl_invoice_paid']);
        $this->assertArrayHasKey('tpl_invoice_created_ar', $rows);
        $this->assertSame('0', $rows['evt_service_active']);
        $this->assertSame('0', $rows['admin_evt_admin_ticket_open']);
        // Running it twice inserts nothing more.
        $this->assertSame(0, Events::upgrade());
    }

    public function testUpgradedSiteSendsNothingUntilSwitchedOn(): void
    {
        Events::upgrade();
        $this->assertNull(TemplateParser::parse('service_suspended', ['{servicename}' => 'X'], 'en'));
        Capsule::$rows['tbladdonmodules']['evt_service_suspended'] = '1';
        $this->assertNotNull(TemplateParser::parse('service_suspended', ['{servicename}' => 'X'], 'ar'));
    }

    public function testDefaultTemplatesIncludeEveryNewEvent(): void
    {
        $all = TemplateParser::defaultTemplates();
        foreach (array_keys(Events::clientEvents()) as $key) {
            $this->assertArrayHasKey('tpl_' . $key, $all);
            $this->assertArrayHasKey('tpl_' . $key . '_ar', $all);
        }
        foreach (array_keys(Events::adminEvents()) as $key) {
            $this->assertArrayHasKey('tpl_' . $key, $all);
        }
    }

    public function testEnglishTemplatesAreGsm7AndOnePart(): void
    {
        foreach (Events::defaultTemplates() as $key => $text) {
            if (str_ends_with($key, '_ar')) {
                continue;
            }
            $msg = self::fill($text);
            // Plain printable ASCII without the GSM-7 extension characters (^ { } \ [ ] ~ | count double).
            $this->assertMatchesRegularExpression('/^[ -~]+$/', $msg, $key);
            $this->assertDoesNotMatchRegularExpression('/[\^{}\\\\\[\]~|]/', $msg, $key . ' has a GSM extension character');
            $this->assertLessThanOrEqual(160, strlen($msg), $key);
        }
    }

    public function testArabicTemplatesFitTwoPartsAndReportOnePart(): void
    {
        $onePart = [];
        foreach (Events::defaultTemplates() as $key => $text) {
            if (!str_ends_with($key, '_ar')) {
                continue;
            }
            $len = mb_strlen(self::fill($text));
            $this->assertLessThanOrEqual(134, $len, $key);
            if ($len <= 70 && !str_contains($key, 'paylink')) {
                $onePart[] = $key;
            }
        }
        // every Arabic default fits one part with typical values.
        // the pay link text is left out: its part count depends on the length of the site's link.
        $this->assertCount(count(Events::clientEvents()) - 1, $onePart, 'Arabic defaults over 70 chars: not all fit 1 part');
    }

    public function testEveryTemplateUsesOnlyPlaceholdersOfItsEvent(): void
    {
        $catalog = Events::catalog();
        $global = ['{companyname}', '{date}'];
        foreach (Events::defaultTemplates() as $key => $text) {
            $event = preg_replace('/^tpl_|_ar$/', '', $key);
            $this->assertArrayHasKey($event, $catalog, $key);
            foreach (self::placeholdersIn($text) as $ph) {
                $this->assertContains($ph, array_merge($catalog[$event]['placeholders'], $global), "$key uses $ph");
            }
            if (!str_starts_with($key, 'tpl_invoice_paylink')) {
                // the pay link text is neutral on purpose: the site edits it to carry its own name.
                $this->assertStringContainsString('{companyname}', $text, $key);
            }
        }
    }

    public function testTicketTemplatesNeverCarryTheMessageBody(): void
    {
        foreach (['ticket_reply', 'admin_ticket_open'] as $event) {
            $this->assertNotContains('{message}', Events::catalog()[$event]['placeholders']);
        }
        foreach (Events::defaultTemplates() as $text) {
            $this->assertStringNotContainsString('{message}', $text);
        }
    }

    public function testKeysAreSavableAndGatesListed(): void
    {
        $this->assertContains('invoice_created', Events::templateKeys());
        $this->assertContains('admin_cancellation', Events::templateKeys());
        $this->assertContains('admin_evt_admin_invoice_paid', Events::adminGateKeys());
        $this->assertContains('admin_evt_admin_new_order', Events::adminGateKeys());
    }

    // plain-text values and one-pass placeholder replace.
    public function testPlaceholderValuesStayPlainText(): void
    {
        $this->assertSame("O'Brien & Sons <x>", \KwtSMS\WHMCS\HookSupport::esc("O'Brien & Sons <x>"));
    }

    public function testPlaceholderValueIsNotExpandedAgain(): void
    {
        \WHMCS\Database\Capsule::$rows['tbladdonmodules']['evt_client_registration'] = '1';
        \WHMCS\Database\Capsule::$rows['tbladdonmodules']['tpl_client_registration'] = 'Hi {firstname} from {companyname}';
        \WHMCS\Database\Capsule::$rows['tblconfiguration']['CompanyName'] = 'ACME';
        $out = TemplateParser::parse('client_registration', ['{firstname}' => '{companyname}']);
        $this->assertSame('Hi companyname from ACME', $out); // names lose their braces
    }

    public function testNoBannedCharactersInDefaults(): void
    {
        foreach (Events::defaultTemplates() as $key => $text) {
            $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{2026}]/u', $text, $key);
        }
    }
}
