<?php

/**
 * kwtSMS WHMCS Module: AJAX: test_sms
 *
 * Sends a test SMS to a given phone number through the full SmsHelper pipeline.
 * Uses the currently configured test_mode and sender ID.
 */

declare(strict_types=1);

// direct-access guard like kwtsms.php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use KwtSMS\WHMCS\Lang;
use KwtSMS\WHMCS\SmsHelper;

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
if (!\KwtSMS\WHMCS\Access::can(\KwtSMS\WHMCS\Access::SEND)) {
    echo json_encode(Lang::reply($lang, \KwtSMS\WHMCS\Access::refused()));
    exit;
}

$phone = trim((string) ($_POST['phone'] ?? ''));
if ($phone === '') {
    echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Phone number is required.']));
    exit;
}

$message = 'kwtSMS: This is a test message from your WHMCS integration. Gateway is working correctly.';

$result = SmsHelper::send($phone, $message, 'gateway_test', 'admin', null);
echo json_encode(Lang::reply($lang, $result));
exit;
