<?php

/**
 * FILE:      tests/Unit/TemplateEditorTest.php
 * AUTHOR:    kwtSMS
 * WHAT:      Reset to Defaults and saving the template texts.
 * WHY:       The stored texts are what clients receive.
 * USAGE:     vendor/bin/phpunit --testsuite Unit
 * DEPENDS:   tests/Stubs/Capsule.php.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\TemplateEditor;
use KwtSMS\WHMCS\TemplateParser;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class TemplateEditorTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/Capsule.php';
    }

    protected function setUp(): void
    {
        Capsule::$rows = ['tbladdonmodules' => []];
    }

    public function testResetRestoresBothLanguagesAndLeavesTheSwitches(): void
    {
        Capsule::$rows['tbladdonmodules'] = [
            'tpl_invoice_paid' => 'edited', 'tpl_invoice_paid_ar' => 'edited', 'evt_invoice_paid' => '0',
        ];
        $returned = TemplateEditor::reset();
        $this->assertSame(TemplateParser::defaultTemplates(), $returned);
        foreach ($returned as $key => $text) {
            $this->assertSame($text, Capsule::$rows['tbladdonmodules'][$key], $key);
        }
        $this->assertSame('0', Capsule::$rows['tbladdonmodules']['evt_invoice_paid']);
    }

    public function testSaveStoresArabicTextForClientEventsOnly(): void
    {
        TemplateEditor::save([
            'tpl_invoice_paid_ar' => 'نص', 'tpl_admin_new_order_ar' => 'نص', 'tpl_unknown_ar' => 'x', 'evt_invoice_paid' => '0',
        ]);
        $stored = Capsule::$rows['tbladdonmodules'];
        $this->assertSame('نص', $stored['tpl_invoice_paid_ar']);
        $this->assertArrayNotHasKey('tpl_admin_new_order_ar', $stored);
        $this->assertArrayNotHasKey('tpl_unknown_ar', $stored);
        $this->assertSame('0', $stored['evt_invoice_paid']);
    }

    public function testTextIsStoredAndSentAsTyped(): void
    {
        TemplateEditor::save(['tpl_invoice_paid' => 'It&#039;s &quot;paid&quot;, {firstname} &lt;3', 'evt_invoice_paid' => '1']);
        $this->assertSame('It\'s "paid", {firstname} <3', Capsule::$rows['tbladdonmodules']['tpl_invoice_paid']);
        $this->assertSame('It\'s "paid", O\'Neil & Co <3', TemplateParser::parse('invoice_paid', ['{firstname}' => 'O&#039;Neil &amp; Co']));
    }

    public function testATextStoredEncodedByAnOlderVersionIsSentAsTyped(): void
    {
        Capsule::$rows['tbladdonmodules'] = ['evt_invoice_paid' => '1', 'tpl_invoice_paid' => 'It&#039;s paid'];
        $this->assertSame("It's paid", TemplateParser::parse('invoice_paid', []));
    }

    public function testCutNeverSplitsAnHtmlEntity(): void
    {
        $this->assertSame(2, mb_strlen(\KwtSMS\WHMCS\HookSupport::cut('O&#039;Neil', 2)));
        $this->assertStringNotContainsString('&', \KwtSMS\WHMCS\HookSupport::cut('O&#039;Neil', 5));
    }
}
