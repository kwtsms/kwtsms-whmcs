<?php

/**
 * kwtSMS WHMCS Module: Main Entry Point
 *
 * Description: WHMCS Addon Module entry point. Defines the required functions:
 *   kwtsms_config()      -- module metadata (name, version, author)
 *   kwtsms_activate()    -- creates DB tables, seeds default config
 *   kwtsms_deactivate()  -- drops tables, removes config
 *   kwtsms_output()      -- renders the 7-tab admin UI
 *
 * WHMCS auto-loads this file when the addon is accessed. All function names
 * must be prefixed with the module folder name (kwtsms_).
 *
 * Related files: hooks.php, lib/SmsHelper.php, lib/GatewayManager.php,
 *   lib/Logger.php, lib/TemplateParser.php, templates/admin/*.tpl
 *
 * @package kwtsms
 */

declare(strict_types=1);

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use WHMCS\Database\Capsule;
use KwtSMS\WHMCS\Access;
use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\Lang;
use KwtSMS\WHMCS\Logger;
use KwtSMS\WHMCS\PayLinkAction;
use KwtSMS\WHMCS\TemplateParser;

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Module config metadata. Config fields are managed via the custom output() UI,
 * not through WHMCS standard fields -- gateway settings require dynamic dropdowns.
 *
 * @return array<string, string|array<string, mixed>>
 */
function kwtsms_config(): array
{
    return [
        'name'        => 'kwtSMS',
        'description' => 'Send automated SMS to clients and admins via kwtSMS (kwtsms.com). Kuwait market A2P SMS gateway.',
        'version'     => GatewayManager::VERSION, // single version source
        'author'      => 'kwtSMS',
        'language'    => 'english',
        'fields'      => [],
    ];
}

/**
 * Called when admin activates the module from Setup > Addon Modules.
 * Creates the three custom log tables and seeds default configuration.
 *
 * @return array{status: string, description: string}
 */
function kwtsms_activate(): array
{
    try {
        // mod_kwtsms_log -- all SMS sends (success and failure), full phone unmasked
        if (!Capsule::schema()->hasTable('mod_kwtsms_log')) {
            Capsule::schema()->create('mod_kwtsms_log', function ($table) {
                $table->increments('id');
                $table->integer('clientid')->nullable();
                $table->enum('recipient_type', ['customer', 'admin']);
                $table->string('event', 50);
                $table->string('phone', 30);
                $table->text('message');
                $table->text('api_reply');
                $table->string('result', 10);
                $table->string('msgid', 64)->nullable();
                $table->decimal('balance_after', 10, 2)->nullable();
                $table->string('error_code', 20)->nullable();
                $table->dateTime('created_at');
            });
        }

        // mod_kwtsms_attempts -- security and blocking events (no SMS content)
        if (!Capsule::schema()->hasTable('mod_kwtsms_attempts')) {
            Capsule::schema()->create('mod_kwtsms_attempts', function ($table) {
                $table->increments('id');
                $table->integer('clientid')->nullable();
                $table->string('ip', 45);
                $table->string('phone', 30);
                $table->string('event', 50);
                $table->string('action', 30);
                $table->text('detail');
                $table->dateTime('created_at');
            });
        }

        // mod_kwtsms_debug_log -- internal debug, only written when debug_log_enabled = 1
        if (!Capsule::schema()->hasTable('mod_kwtsms_debug_log')) {
            Capsule::schema()->create('mod_kwtsms_debug_log', function ($table) {
                $table->increments('id');
                $table->enum('level', ['info', 'warning', 'error']);
                $table->string('function', 100);
                $table->text('message');
                $table->text('context')->nullable();
                $table->dateTime('created_at');
            });
        }

        // Seed default configuration values
        $defaults = array_merge([
            'gateway_enabled'           => '0',
            'test_mode'                 => '1',
            'debug_log_enabled'         => '0',
            'default_country_code'      => '965',
            'evt_client_registration'   => '1',
            'evt_invoice_paid'          => '1',
            'evt_admin_new_order'       => '1',
            'admin_evt_admin_new_order' => '1',
        // new 1.1.0 events: client ON except service_terminated, admin OFF.
        ], Events::defaultToggles(true), TemplateParser::defaultTemplates());

        foreach ($defaults as $key => $value) {
            Capsule::table('tbladdonmodules')->updateOrInsert(
                ['module' => 'kwtsms', 'setting' => $key],
                ['value' => $value]
            );
        }

        return ['status' => 'success', 'description' => PayLinkAction::lang(PayLinkAction::adminLanguage(Access::currentAdminId()))['activated']];
    } catch (\Exception $e) {
        return ['status' => 'error', 'description' => 'Activation failed: ' . $e->getMessage()];
    }
}

/**
 * WHMCS calls this when the module version changes (no re-activation on a live site).
 * Inserts the 1.1.0 event settings that are missing, toggles OFF, and never overwrites a saved template, so the
 * site sends nothing new until an admin switches each event on.
 *
 * @param array<string, mixed> $vars ['version' => previously installed version]
 */
function kwtsms_upgrade(array $vars): void
{
    try {
        $n = Events::upgrade();
        Logger::logDebug('info', 'kwtsms_upgrade', 'Upgrade seeded missing event settings', [
            'from' => (string) ($vars['version'] ?? ''),
            'inserted' => $n,
        ]);
    } catch (\Throwable $e) {
        Logger::logDebug('error', 'kwtsms_upgrade', 'Upgrade failed: ' . $e->getMessage());
    }
}

/**
 * Called when admin deactivates the module.
 * Drops the three custom tables and removes all tbladdonmodules config entries.
 *
 * @return array{status: string, description: string}
 */
function kwtsms_deactivate(): array
{
    try {
        Capsule::schema()->dropIfExists('mod_kwtsms_log');
        Capsule::schema()->dropIfExists('mod_kwtsms_attempts');
        Capsule::schema()->dropIfExists('mod_kwtsms_debug_log');
        Capsule::table('tbladdonmodules')->where('module', 'kwtsms')->delete();

        return ['status' => 'success', 'description' => PayLinkAction::lang(PayLinkAction::adminLanguage(Access::currentAdminId()))['deactivated']];
    } catch (\Exception $e) {
        return ['status' => 'error', 'description' => 'Deactivation failed: ' . $e->getMessage()];
    }
}

/**
 * Admin area output -- renders the 7-tab admin UI.
 * $vars['modulelink'] is the base URL for this module's admin page.
 * AJAX requests append &ajax=<endpoint> to this URL.
 *
 * @param array<string, mixed> $vars WHMCS-provided variables
 */
/**
 * WHMCS admin CSRF token for the module's AJAX calls.
 * WHMCS 9.1 derives the token (generate_token) instead of keeping
 * $_SESSION['token']; older versions keep the session key.
 */
function kwtsms_csrf_token(): string
{
    return \KwtSMS\WHMCS\HookSupport::csrfToken();
}

/**
 * Admin roles of this WHMCS (id => name) for the Access card; empty when the table cannot be read.
 *
 * @return array<int, string>
 */
function kwtsms_admin_roles(): array
{
    try {
        $roles = [];
        foreach (Capsule::table('tbladminroles')->orderBy('id')->get(['id', 'name'])->toArray() as $row) {
            $roles[(int) $row->id] = (string) $row->name;
        }
        return $roles;
    } catch (\Throwable $e) {
        return [];
    }
}

function kwtsms_output(array $vars): void
{
    $moduleLink = $vars['modulelink'];

    // Screen strings in the logged-in admin's language (screens and AJAX answers)
    $lang = Lang::forAdmin((array) ($vars['_lang'] ?? []), PayLinkAction::adminLanguage(Access::currentAdminId()));

    // Handle AJAX requests
    $ajaxAction = isset($_GET['ajax']) ? preg_replace('/[^a-z_]/', '', (string) $_GET['ajax']) : '';
    if ($ajaxAction !== '') {
        $ajaxFile = __DIR__ . '/templates/ajax/' . $ajaxAction . '.php';
        if (file_exists($ajaxFile)) {
            include $ajaxFile;
        } else {
            header('Content-Type: application/json');
            echo json_encode(Lang::reply($lang, ['success' => false, 'error' => 'Unknown endpoint.']));
        }
        return;
    }

    // Determine active tab (sanitize: letters only)
    $tab = isset($_GET['tab']) ? preg_replace('/[^a-z]/', '', (string) $_GET['tab']) : 'dashboard';
    $allowedTabs = ['dashboard', 'settings', 'templates', 'integrations', 'logs', 'help'];
    if (!in_array($tab, $allowedTabs, true)) {
        $tab = 'dashboard';
    }

    // Collect all template variables (no credentials exposed to HTML)
    $tplVars = [
        'modulelink'           => $moduleLink,
        'tab'                  => $tab,
        'allowedTabs'          => $allowedTabs,
        'isConfigured'         => GatewayManager::isConfigured(),
        'lang'                 => $lang,
        'h'                    => Lang::html($lang),
        'gateway_enabled'      => GatewayManager::get('gateway_enabled'),
        'test_mode'            => GatewayManager::get('test_mode'),
        'last_balance'         => GatewayManager::get('last_balance'),
        'last_sync'            => GatewayManager::get('last_sync'),
        'selected_senderid'    => GatewayManager::get('selected_senderid'),
        'senderids_cache'      => GatewayManager::get('senderids_cache'),
        'api_username'         => GatewayManager::get('api_username'), // display only, not password
        'loginRefused'         => GatewayManager::isConfigured() && GatewayManager::get('login_refused') === '1',
        'default_country_code' => GatewayManager::get('default_country_code'),
        'debug_log_enabled'    => GatewayManager::get('debug_log_enabled'),
        'admin_phones'         => GatewayManager::get('admin_phones'),
        'admin_evt_new_order'  => GatewayManager::get('admin_evt_admin_new_order'),
        // admin gates of the new admin events, for the Integrations tab.
        'admin_evt_gates'      => array_combine(
            Events::adminGateKeys(),
            array_map(static fn(string $k): string => GatewayManager::get($k), Events::adminGateKeys())
        ),
        // token from kwtsms_csrf_token(); WHMCS 9.1 no longer stores $_SESSION['token']
        'whmcs_token'          => kwtsms_csrf_token(),
        // Settings > Access: what this admin's role may do; the pages go read-only to match the server checks.
        'can_send'             => Access::can(Access::SEND),
        'can_change'           => Access::can(Access::CHANGE),
        'access_send_roles'    => Access::roles(Access::SEND),
        'access_change_roles'  => Access::roles(Access::CHANGE),
        'admin_roles'          => kwtsms_admin_roles(),
    ];

    $tplPath = __DIR__ . '/templates/admin/' . $tab . '.tpl';
    if (!file_exists($tplPath)) {
        $tplPath = __DIR__ . '/templates/admin/dashboard.tpl';
    }

    ob_start();
    extract($tplVars, EXTR_SKIP);
    include $tplPath;
    $output = ob_get_clean();
    echo $output;
}
