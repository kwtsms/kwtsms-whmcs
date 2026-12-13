<?php

/**
 * kwtSMS WHMCS Module: AJAX: paylink_send
 *
 * Sends the pay link SMS of one Unpaid invoice (the Send button of the admin invoice page).
 * Admin session and the WHMCS CSRF token (POST 'token') are both checked before anything is sent.
 */

declare(strict_types=1);

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use KwtSMS\WHMCS\HookSupport;
use KwtSMS\WHMCS\PayLinkAction;

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'POST only.']);
    exit;
}

echo json_encode(PayLinkAction::handle($_POST, HookSupport::csrfToken(), (int) ($_SESSION['adminid'] ?? 0)));
exit;
