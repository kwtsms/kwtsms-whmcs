<?php

/**
 * kwtSMS WHMCS Module: AJAX: gateway_action
 *
 * Handles gateway management actions from the admin Settings tab.
 * All actions require a valid WHMCS session token (POST 'token').
 *
 * Actions: login, logout, reload, save_settings, save_senderid, save_templates, reset_templates, save_access
 */

declare(strict_types=1);

// direct-access guard like kwtsms.php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use KwtSMS\WHMCS\Access;
use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\Lang;
use KwtSMS\WHMCS\Logger;
use KwtSMS\WHMCS\TemplateEditor;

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

$action = preg_replace('/[^a-z_]/', '', (string) ($_POST['action'] ?? ''));

// Role check: reload only refreshes balance and sender IDs, so the send roles may run it too; everything else changes settings.
$roleOk = $action === 'reload' ? (Access::can(Access::SEND) || Access::can(Access::CHANGE)) : Access::can(Access::CHANGE);
if (!$roleOk) {
    echo json_encode(Lang::reply($lang, Access::refused()));
    exit;
}

switch ($action) {
    case 'login':
        // WHMCS HTML-encodes $_POST; the gateway needs the text as typed
        $username = trim(htmlspecialchars_decode((string) ($_POST['username'] ?? ''), ENT_QUOTES));
        $password = trim(htmlspecialchars_decode((string) ($_POST['password'] ?? ''), ENT_QUOTES));
        if ($username === '' || $password === '') {
            echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Username and password are required.']));
            break;
        }
        $result = GatewayManager::login($username, $password);
        echo json_encode(Lang::reply($lang, $result));
        break;

    case 'logout':
        GatewayManager::logout();
        echo json_encode(['success' => true]);
        break;

    case 'reload':
        $result = GatewayManager::reload();
        echo json_encode(Lang::reply($lang, $result));
        break;

    case 'save_settings':
        // Whitelist of allowed settings keys
        $allowed = [
            'gateway_enabled', 'test_mode', 'debug_log_enabled',
            'default_country_code', 'admin_phones', 'admin_evt_admin_new_order',
        ];
        // admin gates of the 1.1.0 admin events (Integrations tab).
        $allowed = array_values(array_unique(array_merge($allowed, Events::adminGateKeys())));
        foreach ($allowed as $key) {
            if (array_key_exists($key, $_POST)) {
                $value = trim(htmlspecialchars_decode((string) $_POST[$key], ENT_QUOTES));
                if ($key === 'default_country_code') {
                    $value = \KwtSMS\WHMCS\SmsHelper::countryCodeDigits($value);
                }
                GatewayManager::set($key, $value);
            }
        }
        echo json_encode(['success' => true]);
        break;

    case 'save_senderid':
        $senderid = trim(htmlspecialchars_decode((string) ($_POST['senderid'] ?? ''), ENT_QUOTES));
        // Validate against cached sender IDs
        $cached = GatewayManager::get('senderids_cache');
        $valid  = array_filter(array_map('trim', explode(',', $cached)));
        if (!empty($valid) && !in_array($senderid, $valid, true)) {
            echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Invalid sender ID.']));
            break;
        }
        GatewayManager::set('selected_senderid', $senderid);
        echo json_encode(['success' => true]);
        break;

    case 'save_templates':
        TemplateEditor::save($_POST);
        echo json_encode(['success' => true]);
        break;

    case 'reset_templates':
        // Default texts back (English and Arabic); the event switches are not touched.
        $templates = TemplateEditor::reset();
        logActivity('kwtSMS: SMS templates reset to the default texts');
        echo json_encode(['success' => true, 'templates' => $templates]);
        break;

    case 'save_access':
        // Settings > Access: role ids per list; the saving admin's own role always stays in the change list.
        $send   = Access::save(Access::SEND, (array) ($_POST['send_roles'] ?? []), Access::currentAdminId());
        $change = Access::save(Access::CHANGE, (array) ($_POST['change_roles'] ?? []), Access::currentAdminId());
        logActivity('kwtSMS: access roles saved (send ' . implode(',', $send) . ', change ' . implode(',', $change) . ')');
        echo json_encode(['success' => true, 'send_roles' => $send, 'change_roles' => $change]);
        break;

    default:
        echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Unknown action.']));
}
exit;
