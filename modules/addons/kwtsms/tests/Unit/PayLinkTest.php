<?php

/*
 * FILE:      tests/Unit/PayLinkTest.php
 * AUTHOR:    M Alhassoun
 * WHAT:      Tests the {paylink} placeholder, the invoice_paylink template seeding, the send helper and the
 *            admin endpoint and box of the pay link feature.
 * WHY:       The pay link must work with and without a site-specific function, never send for a paid invoice
 *            and never accept a request without an admin session and a valid token.
 * USAGE:     vendor/bin/phpunit --testsuite Unit
 * DEPENDS:   tests/Stubs/Capsule.php, lib/HookSupport.php, lib/PayLinkAction.php, lib/Events.php.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\HookSupport;
use KwtSMS\WHMCS\PayLinkAction;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class PayLinkTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/Capsule.php';
    }

    protected function setUp(): void
    {
        Capsule::$rows = [
            'tbladdonmodules' => ['test_mode' => '1'],
            'tblconfiguration' => ['SystemURL' => 'https://billing.example.com/', 'CompanyName' => 'Shop'],
        ];
        Capsule::$records = [];
        $GLOBALS['kwt_pl_mode'] = 'ok';
    }

    private function seedInvoice(string $status = 'Unpaid', string $language = ''): void
    {
        Capsule::$rows['tbladdonmodules'] += Events::defaultToggles(true) + Events::defaultTemplates();
        Capsule::$records = [
            'tblinvoices' => [['id' => 5, 'userid' => 2, 'total' => 12.5, 'duedate' => '2026-12-31', 'invoicenum' => '', 'status' => $status]],
            'tblclients' => [['id' => 2, 'firstname' => 'Ali', 'lastname' => 'Test', 'phonenumber' => '96511122233',
                'currency' => 1, 'language' => $language]],
            'tblcurrencies' => [['id' => 1, 'code' => 'KWD', 'prefix' => 'KD ', 'suffix' => '']],
            // admin 1 is a Full Administrator (role 1), admin 7 a desk role (5): Settings > Access
            'tbladmins' => [['id' => 1, 'roleid' => 1], ['id' => 7, 'roleid' => 5]],
            'tbladminroles' => [['id' => 1], ['id' => 5]],
        ];
    }

    // The no-file cases run in their own process: once the stub function exists it cannot be removed.

    #[RunInSeparateProcess]
    public function testFallbackWhenNoSiteFile(): void
    {
        $this->assertFalse(function_exists('kwt_paylink_url'));
        $this->assertSame('https://billing.example.com/viewinvoice.php?id=77', HookSupport::payLink(77));
    }

    #[RunInSeparateProcess]
    public function testFallbackHandlesMissingTrailingSlash(): void
    {
        Capsule::$rows['tblconfiguration']['SystemURL'] = 'https://billing.example.com';
        $this->assertSame('https://billing.example.com/viewinvoice.php?id=7', HookSupport::payLink(7));
    }

    #[RunInSeparateProcess]
    public function testFallbackWithEmptySystemUrlIsRelative(): void
    {
        Capsule::$rows['tblconfiguration']['SystemURL'] = '';
        $this->assertSame('/viewinvoice.php?id=7', HookSupport::payLink(7));
        unset(Capsule::$rows['tblconfiguration']['SystemURL']);
        $this->assertSame('/viewinvoice.php?id=7', HookSupport::payLink(7));
    }

    #[RunInSeparateProcess]
    public function testSiteFileInRootIsLoadedOnce(): void
    {
        $root = '/mnt/d/projects/kwtsms_integrations/tmp/paylink/root' . getmypid();
        mkdir($root . '/includes', 0700, true);
        file_put_contents($root . '/includes/kwt_paylink.php', "<?php\nfunction kwt_paylink_url(int \$id): string { return 'https://pay.example.com/p/' . \$id; }\n");
        define('ROOTDIR', $root);
        Capsule::$rows['tblconfiguration']['SystemURL'] = 'https://billing.example.com';
        $this->assertSame('https://pay.example.com/p/9', HookSupport::payLink(9));
        $this->assertSame('https://pay.example.com/p/10', HookSupport::payLink(10));
        unlink($root . '/includes/kwt_paylink.php');
        rmdir($root . '/includes');
        rmdir($root);
    }

    public function testSiteFunctionUsedThenFallbackOnThrowOrEmpty(): void
    {
        if (!function_exists('kwt_paylink_url')) {
            eval('function kwt_paylink_url(int $id): string {'
                . ' if ($GLOBALS["kwt_pl_mode"] === "throw") { throw new \RuntimeException("boom"); }'
                . ' return $GLOBALS["kwt_pl_mode"] === "empty" ? "  " : "https://pay.example.com/p/" . $id; }');
        }
        $this->assertSame('https://pay.example.com/p/3', HookSupport::payLink(3));
        $GLOBALS['kwt_pl_mode'] = 'throw';
        $this->assertSame('https://billing.example.com/viewinvoice.php?id=3', HookSupport::payLink(3));
        $GLOBALS['kwt_pl_mode'] = 'empty';
        $this->assertSame('https://billing.example.com/viewinvoice.php?id=3', HookSupport::payLink(3));
    }

    public function testPlaceholderReachesInvoiceTemplates(): void
    {
        $cat = Events::catalog();
        foreach (['invoice_created', 'invoice_reminder', 'invoice_paylink'] as $key) {
            $this->assertContains('{paylink}', $cat[$key]['placeholders'], $key);
        }
        $this->assertNotContains('{paylink}', $cat['invoice_paid']['placeholders']);
    }

    public function testSeedOnFreshActivate(): void
    {
        $fresh = Events::defaultToggles(true) + Events::defaultTemplates();
        $this->assertSame('1', $fresh['evt_invoice_paylink']);
        $this->assertSame('Invoice {invoiceid}: {invoiceamount}. Pay here: {paylink}', $fresh['tpl_invoice_paylink']);
        $this->assertStringContainsString('{paylink}', $fresh['tpl_invoice_paylink_ar']);
    }

    public function testUpgradeFrom110SeedsPayLinkAndKeepsEditedText(): void
    {
        Capsule::$rows['tbladdonmodules'] = ['tpl_invoice_created' => 'x'];
        Events::upgrade();
        $this->assertSame('1', Capsule::$rows['tbladdonmodules']['evt_invoice_paylink']);
        $this->assertArrayHasKey('tpl_invoice_paylink_ar', Capsule::$rows['tbladdonmodules']);

        Capsule::$rows['tbladdonmodules']['tpl_invoice_paylink'] = 'My text {paylink}';
        Events::upgrade();
        $this->assertSame('My text {paylink}', Capsule::$rows['tbladdonmodules']['tpl_invoice_paylink']);
    }

    public function testHelperSendsEnglishToUnpaidInvoice(): void
    {
        $this->seedInvoice('Unpaid', 'english');
        $calls = [];
        $r = HookSupport::sendInvoicePayLink(5, function (...$a) use (&$calls): array {
            $calls[] = $a;
            return ['success' => true, 'msgid' => 'M1', 'test_mode' => true];
        });
        $this->assertTrue($r['ok']);
        $this->assertSame('M1', $r['msgid']);
        $this->assertSame('965******33', $r['phone']);
        $this->assertTrue($r['test_mode']);
        $this->assertStringContainsString('KD 12.500', $r['text']);
        $this->assertStringNotContainsString('2026-12-31', $r['text']);
        $this->assertStringContainsString('Pay here: ', $r['text']);
        $this->assertMatchesRegularExpression('#Pay here: https://\S+$#', $r['text']);
        $this->assertCount(1, $calls);
        $this->assertSame(['96511122233', $r['text'], 'invoice_paylink', 'customer', 2], $calls[0]);
    }

    public function testHelperRefusesRepeatWithinCooldown(): void
    {
        $this->seedInvoice('Unpaid', 'english');
        $send = fn(): array => ['success' => true, 'msgid' => 'M1'];
        $first = HookSupport::sendInvoicePayLink(5, $send);
        $this->assertTrue($first['ok']);
        $log = static fn(string $result, string $at): array => ['event' => 'invoice_paylink', 'clientid' => 2,
            'message' => $first['text'], 'result' => $result, 'created_at' => $at];

        // A sent copy 1 minute ago blocks the repeat, without calling the gateway.
        Capsule::$records['mod_kwtsms_log'] = [$log('OK', date('Y-m-d H:i:s', time() - 60))];
        $called = false;
        $r = HookSupport::sendInvoicePayLink(5, function () use (&$called): array {
            $called = true;
            return ['success' => true, 'msgid' => 'M2'];
        });
        $this->assertFalse($r['ok']);
        $this->assertSame('This pay link was sent less than 5 minutes ago', $r['error']);
        $this->assertFalse($called);

        // A failed try, or a send older than the cooldown, does not block.
        Capsule::$records['mod_kwtsms_log'] = [
            $log('ERROR', date('Y-m-d H:i:s', time() - 60)),
            $log('OK', date('Y-m-d H:i:s', time() - HookSupport::PAYLINK_COOLDOWN - 60)),
        ];
        $this->assertTrue(HookSupport::sendInvoicePayLink(5, $send)['ok']);
    }

    public function testHelperPicksArabicForArabicClient(): void
    {
        $this->seedInvoice('Unpaid', 'arabic');
        $r = HookSupport::sendInvoicePayLink(5, fn(): array => ['success' => true, 'msgid' => 'M2']);
        $this->assertTrue($r['ok']);
        $this->assertStringContainsString('ادفعوا هنا', $r['text']);
    }

    public function testHelperRefusesPaidAndUnknownInvoice(): void
    {
        $this->seedInvoice('Paid');
        $sent = false;
        $send = function () use (&$sent): array {
            $sent = true;
            return ['success' => true];
        };
        $r = HookSupport::sendInvoicePayLink(5, $send);
        $this->assertFalse($r['ok']);
        $this->assertSame('Invoice is not Unpaid', $r['error']);
        $this->assertSame('Invoice not found', HookSupport::sendInvoicePayLink(99, $send)['error']);
        $this->assertFalse($sent);
    }

    public function testHelperErrorPathsAndTemplateOff(): void
    {
        $this->seedInvoice();
        $r = HookSupport::sendInvoicePayLink(5, fn(): array => ['success' => false, 'error' => 'ERR003']);
        $this->assertFalse($r['ok']);
        $this->assertSame('ERR003', $r['error']);
        $this->assertNull($r['msgid']);

        $r = HookSupport::sendInvoicePayLink(5, function (): array {
            throw new \RuntimeException('network');
        });
        $this->assertFalse($r['ok']);
        $this->assertSame('Send failed', $r['error']);

        Capsule::$rows['tbladdonmodules']['evt_invoice_paylink'] = '0';
        $this->assertStringContainsString('switched off', HookSupport::sendInvoicePayLink(5, fn(): array => [])['error']);

        Capsule::$records['tblclients'][0]['phonenumber'] = '';
        $this->assertSame('No phone on client', HookSupport::sendInvoicePayLink(5, fn(): array => [])['error']);
    }

    public function testHelperThroughRealSendReportsGatewayOff(): void
    {
        // test mode is applied inside SmsHelper::send; with the gateway off nothing is built or sent.
        $this->seedInvoice();
        $r = HookSupport::sendInvoicePayLink(5);
        $this->assertFalse($r['ok']);
        $this->assertSame('SMS is disabled', $r['error']);
        $this->assertTrue($r['test_mode'], 'module test mode is reported');
    }

    public function testEndpointRefusals(): void
    {
        $this->seedInvoice();
        $send = fn(): array => ['success' => true, 'msgid' => 'M3'];
        $this->assertSame('Invalid token.', PayLinkAction::handle(['invoiceid' => 5], 'tok', 1, $send)['error']);
        $this->assertSame('Invalid token.', PayLinkAction::handle(['invoiceid' => 5, 'token' => 'bad'], 'tok', 1, $send)['error']);
        $this->assertSame('Invalid token.', PayLinkAction::handle(['invoiceid' => 5, 'token' => ''], '', 1, $send)['error']);
        $this->assertSame('Not allowed.', PayLinkAction::handle(['invoiceid' => 5, 'token' => 'tok'], 'tok', 0, $send)['error']);
        // role 5 is not in the send list (default: role 1 only); once added it may send
        $this->assertStringContainsString('not allowed', PayLinkAction::handle(['invoiceid' => 5, 'token' => 'tok'], 'tok', 7, $send)['error']);
        Capsule::$rows['tbladdonmodules']['access_send_roles'] = '1,5';
        $this->assertTrue(PayLinkAction::handle(['invoiceid' => 5, 'token' => 'tok'], 'tok', 7, $send)['success']);
        Capsule::$records['tblinvoices'][0]['status'] = 'Paid';
        $r = PayLinkAction::handle(['invoiceid' => 5, 'token' => 'tok'], 'tok', 1, $send);
        $this->assertFalse($r['success']);
        $this->assertSame('Invoice is not Unpaid', $r['error']);
    }

    public function testEndpointOkPath(): void
    {
        $this->seedInvoice();
        $r = PayLinkAction::handle(['invoiceid' => '5', 'token' => 'tok'], 'tok', 1, fn(): array => ['success' => true, 'msgid' => 'M4']);
        $this->assertTrue($r['success']);
        $this->assertSame('M4', $r['msgid']);
        $this->assertSame('965******33', $r['phone']);
    }

    public function testBoxOnlyForUnpaidWithoutNestedForm(): void
    {
        $this->seedInvoice();
        $lang = PayLinkAction::lang('english');
        $this->assertSame('', PayLinkAction::box(5, 'Paid', 'tok', 'x', $lang));
        $this->assertSame('', PayLinkAction::box(5, 'Cancelled', 'tok', 'x', $lang));
        $html = PayLinkAction::box(5, 'Unpaid', 'tok"><b>', 'addonmodules.php?module=kwtsms&ajax=paylink_send', $lang);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertMatchesRegularExpression('#<code id="kwt-paylink-5-url"[^>]*>https://[^<]+</code>#', $html);
        // the link is centred and in the body text colour, not the red code colour
        $this->assertMatchesRegularExpression('#<code id="kwt-paylink-5-url" style="[^"]*text-align:center;color:var\(--bs-body-color,\#000\)#', $html);
        $this->assertStringContainsString('fa-link" aria-hidden="true"', $html);
        $this->assertStringContainsString('max-width:370px', $html);
        $this->assertStringContainsString('window.innerWidth<768', $html);
        $this->assertStringNotContainsString('tok"><b>', $html, 'token is escaped inside the script');
        $this->assertStringContainsString('Send pay link by SMS', $html);
        $ar = PayLinkAction::box(5, 'Unpaid', 'tok', 'x', PayLinkAction::lang('Arabic'));
        $this->assertStringContainsString('dir="rtl"', $ar);
        $this->assertStringContainsString('رابط الدفع', $ar);
    }

    public function testMaskPhone(): void
    {
        $this->assertSame('965******78', HookSupport::maskPhone('+965 123 45 678'));
        $this->assertSame('***', HookSupport::maskPhone('123'));
    }
}
