<?php

/**
 * kwtSMS WHMCS Module: AJAX: gateway_action
 *
 * Handles gateway management actions from the admin Settings tab.
 * All actions require a valid WHMCS session token (POST 'token').
 *
 * Actions: login, logout, reload, save_settings, save_senderid
 */

declare(strict_types=1);

// direct-access guard like kwtsms.php
if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use KwtSMS\WHMCS\Access;
use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\Logger;
use KwtSMS\WHMCS\TemplateEditor;

header('Content-Type: application/json');

// CSRF validation
$token = (string) ($_POST['token'] ?? '');
// token from kwtsms_csrf_token(); WHMCS 9.1 no longer stores $_SESSION['token']
$expected = kwtsms_csrf_token();
if ($expected === '' || !hash_equals($expected, $token)) {
    echo json_encode(['success' => false, 'error' => 'Invalid token.']);
    exit;
}

$action = preg_replace('/[^a-z_]/', '', (string) ($_POST['action'] ?? ''));

// Role check: reload only refreshes balance and sender IDs, so the send roles may run it too; everything else changes settings.
$roleOk = $action === 'reload' ? (Access::can(Access::SEND) || Access::can(Access::CHANGE)) : Access::can(Access::CHANGE);
if (!$roleOk) {
    echo json_encode(Access::refused());
    exit;
}

switch ($action) {
    case 'login':
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = trim((string) ($_POST['password'] ?? ''));
        if ($username === '' || $password === '') {
            echo json_encode(['success' => false, 'error' => 'Username and password are required.']);
            break;
        }
        $result = GatewayManager::login($username, $password);
        echo json_encode($result);
        break;

    case 'logout':
        GatewayManager::logout();
        echo json_encode(['success' => true]);
        break;

    case 'reload':
        $result = GatewayManager::reload();
        echo json_encode($result);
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
                GatewayManager::set($key, trim((string) $_POST[$key]));
            }
        }
        echo json_encode(['success' => true]);
        break;

    case 'save_senderid':
        $senderid = trim((string) ($_POST['senderid'] ?? ''));
        // Validate against cached sender IDs
        $cached = GatewayManager::get('senderids_cache');
        $valid  = array_filter(array_map('trim', explode(',', $cached)));
        if (!empty($valid) && !in_array($senderid, $valid, true)) {
            echo json_encode(['success' => false, 'error' => 'Invalid sender ID.']);
            break;
        }
        GatewayManager::set('selected_senderid', $senderid);
        echo json_encode(['success' => true]);
        break;

    case 'save_templates':
        // Save event toggles + template content for Phase 1 events
        // all events in the catalog, not only the three Phase 1 ones.
        $events = Events::templateKeys();
        foreach ($events as $evt) {
            $toggleKey  = 'evt_' . $evt;
            $contentKey = 'tpl_' . $evt;
            // Toggle: explicit '1' or '0' from JS
            if (array_key_exists($toggleKey, $_POST)) {
                GatewayManager::set($toggleKey, $_POST[$toggleKey] === '1' ? '1' : '0');
            }
            if (array_key_exists($contentKey, $_POST)) {
                GatewayManager::set($contentKey, (string) $_POST[$contentKey]);
            }
        }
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
        echo json_encode(['success' => false, 'error' => 'Unknown action.']);
}
exit;
