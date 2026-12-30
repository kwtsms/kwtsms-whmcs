<?php

/**
 * FILE:      tests/Unit/AdminScreensTest.php
 * AUTHOR:    kwtSMS
 * WHAT:      The admin screens and AJAX answers in English and Arabic, the Arabic fields, and the Reset to
 *            Defaults action.
 * WHY:       The screens follow the admin's language, and Reset to Defaults has to really reset.
 * USAGE:     vendor/bin/phpunit --testsuite Unit
 * DEPENDS:   tests/Stubs/admin.php, tests/Stubs/Capsule.php.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\Lang;
use KwtSMS\WHMCS\TemplateParser;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class AdminScreensTest extends TestCase
{
    private const DIR = __DIR__ . '/../../';

    /** Names, codes and data that stay in Latin script on an Arabic screen. */
    private const LATIN = [
        'kwtSMS', 'kwtsms.com', 'KWT-SMS', 'SMS', 'API', 'OTP', 'WHMCS', 'Virgin', 'Full', 'Administrator', 'Account', 'Settings',
        'MYCOMPANY', 'OK', 'Phase', 'com', 'AfterShoppingCartCheckout', 'TicketOpen', 'InvoicePaid', 'CancellationRequest', 'POST',
        // seeded data
        'demo', 'SHOP', 'XXXXXXXX', 'x', 'invoice_paid', 'coverage_skip', 'ERR010', 'f4c841adee210f31', 'placeholders',
    ];

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/admin.php';
    }

    protected function tearDown(): void
    {
        Capsule::$records = [];
        $_GET = [];
        $_SESSION = [];
    }

    private function screen(string $tab, string $language, int $role = 1, string $logtab = 'sms'): string
    {
        kwtsms_test_seed($language, $role);
        $_GET = ['tab' => $tab, 'logtab' => $logtab];
        ob_start();
        kwtsms_output(['modulelink' => 'addonmodules.php?module=kwtsms']);
        return (string) ob_get_clean();
    }

    /** @return array<string, array{string, string}> */
    public static function screens(): array
    {
        $out = [];
        foreach (['dashboard', 'settings', 'templates', 'integrations', 'help'] as $tab) {
            $out[$tab] = [$tab, 'sms'];
        }
        foreach (['sms', 'security', 'debug'] as $logtab) {
            $out['logs ' . $logtab] = ['logs', $logtab];
        }
        return $out;
    }

    /** @dataProvider screens */
    public function testArabicScreenHasNoEnglishText(string $tab, string $logtab): void
    {
        foreach ([1, 2] as $role) {
            $html = $this->screen($tab, 'arabic', $role, $logtab);
            $this->assertStringContainsString('class="kwt-wrap" dir="rtl" lang="ar"', $html);

            preg_match_all('/\s(?:title|placeholder|alt)="([^"]*)"/', $html, $attributes);
            $text = preg_replace('#<(script|style|code)\b.*?</\1>#s', ' ', $html);
            // English template texts are data, typed in the English fields
            $text = preg_replace('#<textarea[^>]*dir="ltr"[^>]*>.*?</textarea>#s', ' ', (string) $text);
            $text = html_entity_decode(strip_tags((string) $text) . ' ' . implode(' ', $attributes[1]), ENT_QUOTES);
            $text = (string) preg_replace('/\{[a-z]+\}/', ' ', $text); // {placeholders}
            preg_match_all('/[A-Za-z][A-Za-z0-9_.\-]*/', $text, $words);
            $left = array_diff(array_map(static fn(string $w): string => rtrim($w, '.'), $words[0]), self::LATIN);
            $this->assertSame([], array_values(array_unique($left)), "$tab, role $role: English left on the screen");

            // strings the page script shows
            preg_match_all('#<script\b.*?</script>#s', $html, $scripts);
            $code = (string) preg_replace('#^\s*//.*$#m', '', implode("\n", $scripts[0]));
            preg_match_all("/'((?:\\\\.|[^'\\\\\n])*)'/", $code, $literals);
            $english = array_filter($literals[1], static fn(string $s): bool => !str_starts_with($s, 'kwt-')
                && preg_match('/[A-Za-z]{3,} [a-z]{2,}/', $s) === 1);
            $this->assertSame([], $english, "$tab: English left in the page script");
        }
    }

    /** @dataProvider screens */
    public function testEnglishScreenIsLeftToRightAndShowsNoStringKeys(string $tab, string $logtab): void
    {
        $html = $this->screen($tab, 'english', 1, $logtab);
        $this->assertStringContainsString('class="kwt-wrap" dir="ltr" lang="en"', $html);
        $this->assertDoesNotMatchRegularExpression('/\b(tab|err|phd|phe|evtd|tpl_ph|log_col)_[a-z_]+\b(?![^<]*<\/code>)[<]/', $html);
    }

    public function testBothLanguagesHaveTheSameKeysAndPlaces(): void
    {
        $en = Lang::load('english');
        $_ADDONLANG = [];
        include self::DIR . 'lang/arabic.php';
        $ar = $_ADDONLANG;
        $this->assertSame(array_keys($en), array_keys($ar));
        foreach ($en as $key => $text) {
            $this->assertNotSame('', $ar[$key], $key);
            $this->assertSame(substr_count($text, '%s'), substr_count($ar[$key], '%s'), "$key: %s places differ");
        }
    }

    public function testEveryStringKeyInTheScreensExists(): void
    {
        $en = Lang::load('english');
        $used = [];
        foreach (glob(self::DIR . 'templates/admin/*') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all("/(?:\\\$h\\(|\\\$lang\\[)'([a-z0-9_]+[a-z0-9])'/", $source, $calls);
            preg_match_all('/Lang::js\(\$lang, \[(.*?)\]\)/s', $source, $lists);
            preg_match_all("/'([a-z0-9_]+)'/", implode(',', $lists[1]), $inLists);
            array_push($used, ...$calls[1], ...$inLists[1]);
        }
        foreach (Events::templateKeys() as $event) {
            array_push($used, 'evt_' . $event, 'evtd_' . $event);
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($en))));
    }

    public function testEveryErrorTextHasATranslation(): void
    {
        $arabic = Lang::load('arabic');
        $files = array_merge(glob(self::DIR . 'templates/ajax/*.php') ?: [], glob(self::DIR . 'lib/*.php') ?: []);
        $errors = [];
        foreach ($files as $file) {
            preg_match_all("/(?:'error' => |\\\$fail\\(|\\?\\? )'([A-Z][^']* [^']*)'/", (string) file_get_contents($file), $m);
            array_push($errors, ...$m[1]);
        }
        $this->assertGreaterThan(20, count(array_unique($errors)));
        foreach (array_unique($errors) as $error) {
            $this->assertNotSame($error, Lang::reply($arabic, ['error' => $error])['error'], "not translated: $error");
        }
        // a login error keeps the reason after the translated start
        $reply = fn (string $error): string => Lang::reply($arabic, ['error' => $error])['error'];
        $this->assertSame($arabic['err_start_connect'] . ' (Network error: timeout)', $reply(
            'Could not connect to kwtSMS. Your login was not checked. Try again in a minute. (Network error: timeout)'
        ));
        $this->assertSame($arabic['err_start_login'] . ' Account blocked', $reply('Login failed. Account blocked'));
        $this->assertSame($arabic['err_login'], $reply('Login failed. Check your credentials.'));
        // a code we have no text for stays as it is
        $this->assertSame('ERR099', Lang::reply($arabic, ['error' => 'ERR099'])['error']);
    }

    public function testMissingStringFallsBackToEnglishAndWhmcsStringsWin(): void
    {
        $lang = Lang::forAdmin(['save' => 'x'], '');
        $this->assertSame('x', $lang['save']);
        $this->assertSame('Dashboard', $lang['tab_dashboard']);
        $this->assertSame('الإعدادات', Lang::forAdmin([], 'arabic')['tab_settings']);
        $this->assertSame('Settings', Lang::forAdmin([], 'french')['tab_settings']);
    }

    public function testTemplatesTabHasAnArabicFieldForClientEventsOnly(): void
    {
        $html = $this->screen('templates', 'english');
        foreach (Events::templateKeys() as $event) {
            $this->assertSame(
                !str_starts_with($event, 'admin_'),
                str_contains($html, 'id="kwt-tpl-content-' . $event . '_ar"'),
                $event
            );
        }
        $this->assertMatchesRegularExpression('/id="kwt-tpl-content-invoice_paid_ar" rows="3" dir="rtl"/', $html);
        $this->assertStringContainsString('id="kwt-tpl-chars-invoice_paid_ar"', $html);
        $this->assertStringContainsString("fd.append('action', 'reset_templates')", $html);
    }

    /**
     * @param array<string, string> $post
     * @return array{answer: array<string, mixed>, settings: array<string, string>}
     */
    private function ajax(string $language, int $role, array $post, string $token = 'token'): array
    {
        $command = array_map('escapeshellarg', [
            PHP_BINARY, self::DIR . 'tests/Stubs/admin.php', 'gateway_action', $language, (string) $role,
            (string) json_encode($post), $token,
        ]);
        return json_decode((string) shell_exec(implode(' ', $command)), true);
    }

    public function testResetActionRestoresBothLanguagesAndLeavesTheSwitches(): void
    {
        $r = $this->ajax('english', 1, ['action' => 'reset_templates']);
        $this->assertTrue($r['answer']['success']);
        $defaults = TemplateParser::defaultTemplates();
        $this->assertEquals($defaults, $r['answer']['templates']);
        foreach ($defaults as $key => $text) {
            $this->assertSame($text, $r['settings'][$key], $key);
        }
        $this->assertSame('0', $r['settings']['evt_invoice_paid']);
    }

    public function testResetActionNeedsTheTokenAndTheChangeRole(): void
    {
        $wrongToken = $this->ajax('english', 1, ['action' => 'reset_templates'], 'wrong');
        $this->assertSame('Invalid token.', $wrongToken['answer']['error']);
        $this->assertSame('edited', $wrongToken['settings']['tpl_invoice_paid']);

        $otherRole = $this->ajax('arabic', 2, ['action' => 'reset_templates']);
        $this->assertFalse($otherRole['answer']['success']);
        $this->assertSame(Lang::load('arabic')['err_role'], $otherRole['answer']['error']);
        $this->assertSame('edited', $otherRole['settings']['tpl_invoice_paid']);
    }

    public function testErrorCodeIsShownWithItsText(): void
    {
        foreach (['english', 'arabic'] as $language) {
            $lang = \KwtSMS\WHMCS\Lang::load($language);
            $answer = \KwtSMS\WHMCS\Lang::reply($lang, ['success' => false, 'error' => 'ERR006']);
            $this->assertSame('ERR006: ' . $lang['code_err006'], $answer['error']);
        }
        $this->assertSame('ERR999', \KwtSMS\WHMCS\Lang::reply($lang, ['error' => 'ERR999'])['error']);
    }
}
