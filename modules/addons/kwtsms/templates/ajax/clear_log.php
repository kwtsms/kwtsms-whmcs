<?php

/**
 * kwtSMS WHMCS Module: AJAX: clear_log
 *
 * Truncates a specified kwtSMS log table.
 * Allowed tables: mod_kwtsms_log, mod_kwtsms_attempts, mod_kwtsms_debug_log
 */

declare(strict_types=1);

// direct-access guard like kwtsms.php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use KwtSMS\WHMCS\Lang;
use WHMCS\Database\Capsule;

header('Content-Type: application/json');

/** @var array<string, string> $lang screen strings, set by kwtsms_output() */

// CSRF validation
$token = (string) ($_POST['token'] ?? '');
// token from kwtsms_csrf_token(); WHMCS 9.1 no longer stores $_SESSION['token']
$expected = kwtsms_csrf_token();
if ($expected === '' || !hash_equals($expected, $token)) {
    echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Invalid token.']));
    exit;
}

// Role check (Settings > Access).
if (!\KwtSMS\WHMCS\Access::can(\KwtSMS\WHMCS\Access::CHANGE)) {
    echo json_encode(Lang::reply($lang, \KwtSMS\WHMCS\Access::refused()));
    exit;
}

$logTable = (string) ($_POST['log'] ?? '');
$allowed  = ['mod_kwtsms_log', 'mod_kwtsms_attempts', 'mod_kwtsms_debug_log'];

if (!in_array($logTable, $allowed, true)) {
    echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Invalid log table.']));
    exit;
}

try {
    Capsule::table($logTable)->truncate();
    echo json_encode(['success' => true]);
} catch (\Exception $e) {
    echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Failed to clear log.']));
}
exit;
