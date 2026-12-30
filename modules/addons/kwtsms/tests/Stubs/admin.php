<?php

/**
 * FILE:      tests/Stubs/admin.php
 * AUTHOR:    kwtSMS
 * WHAT:      A stand-in WHMCS admin: seeds the in-memory database so kwtsms_output() can draw every tab, and,
 *            run from the command line, performs one AJAX action and prints the answer and the stored settings.
 * WHY:       The AJAX endpoints end with exit, so a test runs them in their own PHP process.
 * USAGE:     php tests/Stubs/admin.php <ajax endpoint> <admin language> <role id> <POST as JSON> [<token>]
 * DEPENDS:   tests/bootstrap.php, tests/Stubs/Capsule.php.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/Capsule.php';
require_once dirname(__DIR__, 2) . '/kwtsms.php';

use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\TemplateParser;
use WHMCS\Database\Capsule;

/** A connected module with one row in every log, seen by an admin of the given language and role. */
function kwtsms_test_seed(string $adminLanguage, int $roleId = 1): void
{
    $now = date('Y-m-d H:i:s');
    Capsule::$rows = [
        'tbladdonmodules' => array_merge(Events::defaultToggles(true), TemplateParser::defaultTemplates(), [
            'api_username' => 'demo', 'api_password' => 'demo', 'last_balance' => '150', 'last_sync' => $now,
            'senderids_cache' => 'KWT-SMS,SHOP', 'selected_senderid' => 'SHOP', 'gateway_enabled' => '1', 'test_mode' => '1',
            'default_country_code' => '965', 'admin_phones' => '965XXXXXXXX',
        ]),
    ];
    $sms = [
        'id' => 1, 'clientid' => 7, 'recipient_type' => 'customer', 'event' => 'invoice_paid', 'phone' => '965XXXXXXXX',
        'message' => 'x', 'result' => 'OK', 'msgid' => 'f4c841adee210f31', 'balance_after' => 149, 'error_code' => null,
        'created_at' => $now,
    ];
    Capsule::$records = [
        'tbladmins' => [['id' => 1, 'roleid' => $roleId, 'language' => $adminLanguage]],
        'tbladminroles' => [['id' => 1, 'name' => 'Full Administrator']],
        'mod_kwtsms_log' => [$sms, ['id' => 2, 'recipient_type' => 'admin', 'result' => 'ERROR', 'error_code' => 'ERR010'] + $sms],
        'mod_kwtsms_attempts' => [[
            'id' => 1, 'clientid' => 7, 'ip' => '192.0.2.1', 'phone' => '965XXXXXXXX', 'event' => 'invoice_paid',
            'action' => 'coverage_skip', 'detail' => 'x', 'created_at' => $now,
        ]],
        'mod_kwtsms_debug_log' => [[
            'id' => 1, 'level' => 'info', 'function' => 'x', 'message' => 'x', 'context' => null, 'created_at' => $now,
        ]],
    ];
    $_SESSION['adminid'] = 1;
    $_SESSION['token'] = 'token';
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    [, $endpoint, $language, $role, $post] = $argv;
    kwtsms_test_seed($language, (int) $role);
    // an admin's own texts and one switch, so the test sees what an action leaves alone
    Capsule::$rows['tbladdonmodules']['tpl_invoice_paid'] = 'edited';
    Capsule::$rows['tbladdonmodules']['tpl_invoice_paid_ar'] = 'edited';
    Capsule::$rows['tbladdonmodules']['evt_invoice_paid'] = '0';
    $_GET['ajax'] = $endpoint;
    $_POST = (array) json_decode($post, true) + ['token' => $argv[5] ?? 'token'];
    ob_start();
    register_shutdown_function(static function (): void {
        $answer = json_decode((string) ob_get_clean(), true);
        echo json_encode(['answer' => $answer, 'settings' => Capsule::$rows['tbladdonmodules']]);
    });
    kwtsms_output(['modulelink' => 'addonmodules.php?module=kwtsms']);
}
