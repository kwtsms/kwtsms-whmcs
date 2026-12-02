<?php

/**
 * FILE:      tests/Unit/TemplateLanguageTest.php
 * CREATED:   2026-12-02 07:51 +03
 * TASK:      #1954
 * AUTHOR:    kwtSMS
 * WHAT:      Checks that an Arabic client gets the Arabic template, an English or unset client the English one,
 *            and that an empty Arabic template falls back to English.
 * WHY:       Up to 1.0.1 parse() was always called without a language, so the Arabic templates were never sent.
 * USAGE:     vendor/bin/phpunit --testsuite Unit
 * DEPENDS:   tests/Stubs/Capsule.php (in-memory stand-in for WHMCS\Database\Capsule).
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\TemplateParser;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class TemplateLanguageTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // 2026-12-02 07:54 +03: WHMCS is not loaded in unit tests; use the in-memory Capsule. Task #1954.
        require_once __DIR__ . '/../Stubs/Capsule.php';
    }

    protected function setUp(): void
    {
        Capsule::$rows = [
            'tbladdonmodules' => [
                'evt_invoice_paid'    => '1',
                'tpl_invoice_paid'    => 'Hi {firstname}, paid.',
                'tpl_invoice_paid_ar' => 'مرحباً {firstname}، تم الدفع.',
            ],
            'tblconfiguration' => ['CompanyName' => 'Shop', 'Language' => 'english'],
        ];
    }

    public function testClientLanguageMapsToTemplateLanguage(): void
    {
        $this->assertSame('ar', TemplateParser::languageFor('arabic'));
        $this->assertSame('ar', TemplateParser::languageFor(' Arabic '));
        $this->assertSame('en', TemplateParser::languageFor('english'));
        $this->assertSame('en', TemplateParser::languageFor('turkish'));
        // Empty = the system default language.
        $this->assertSame('en', TemplateParser::languageFor(''));
        Capsule::$rows['tblconfiguration']['Language'] = 'arabic';
        $this->assertSame('ar', TemplateParser::languageFor(null));
    }

    public function testArabicClientGetsArabicTemplate(): void
    {
        $vars = ['{firstname}' => 'Ali'];
        $ar = TemplateParser::languageFor('arabic');
        $this->assertSame('مرحباً Ali، تم الدفع.', TemplateParser::parse('invoice_paid', $vars, $ar));
        $en = TemplateParser::languageFor('english');
        $this->assertSame('Hi Ali, paid.', TemplateParser::parse('invoice_paid', $vars, $en));
    }

    public function testEmptyArabicTemplateFallsBackToEnglish(): void
    {
        Capsule::$rows['tbladdonmodules']['tpl_invoice_paid_ar'] = '';
        $this->assertSame('Hi Ali, paid.', TemplateParser::parse('invoice_paid', ['{firstname}' => 'Ali'], 'ar'));
    }

    public function testSwitchedOffEventSendsNothing(): void
    {
        Capsule::$rows['tbladdonmodules']['evt_invoice_paid'] = '0';
        $this->assertNull(TemplateParser::parse('invoice_paid', ['{firstname}' => 'Ali'], 'ar'));
    }
}
