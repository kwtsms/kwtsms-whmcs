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
}
