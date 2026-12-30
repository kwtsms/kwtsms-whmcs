<?php

/**
 * kwtSMS WHMCS Module: GatewayManager
 *
 * Description: Manages gateway state in tbladdonmodules.
 *   login()        -- authenticates with kwtSMS API, fetches and caches senderids + coverage
 *   logout()       -- clears all credentials and cached data
 *   reload()       -- re-fetches balance, senderids, coverage without re-entering credentials
 *   get(key)       -- reads a setting from tbladdonmodules (returns empty string if missing)
 *   set(key, val)  -- writes a setting to tbladdonmodules (upsert)
 *   isConfigured() -- true if API credentials are present
 *   isEnabled()    -- true if gateway_enabled = 1
 *
 * Note on library API (kwtsms/kwtsms-php v1.7):
 *   $client->balance()   -> returns ?float (the balance value directly, null on failure)
 *   $client->senderids() -> returns array; on OK: $result['senderids'] is array of sender ID strings
 *   $client->coverage()  -> returns array; on OK: $result['prefixes'] is array of prefix strings
 *
 * Related files: lib/SmsHelper.php, lib/CronHelper.php, templates/ajax/gateway_action.php
 *
 * @package kwtsms
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS;

use KwtSMS\KwtSMS;
use WHMCS\Database\Capsule;

class GatewayManager
{
    private const MODULE = 'kwtsms';

    /**
     * Module version: the one source for kwtsms_config() and the User-Agent token.
     * moved here from kwtsms_config() so hooks can read it without the module file.
     */
    // 1.0.1 (WHMCS 9.1 token fix)
    // 1.2.0: {paylink} placeholder, invoice_paylink template, pay link box on the admin invoice page.
    // 1.2.2: Settings > Access role lists (1.2.1 was the pay link box look).
    // 1.2.3: Help tab FAQ link goes to the public FAQ page.
    // 1.2.4: first public 1.2 release (1.2.3 code, lines wrapped for the style check).
    // 1.3.0: Arabic admin screens.
    public const VERSION = '1.3.0';

    /**
     * Product token passed as the kwtsms-php app_name (User-Agent): "kwtsms-whmcs/<VERSION>".
     * added so kwtSMS can count accounts per integration (name and version only,
     * no personal data).
     */
    public static function appName(): string
    {
        return 'kwtsms-whmcs/' . self::VERSION;
    }

    /**
     * Text for a failed login. A connection problem must not read as a wrong password.
     *
     * @param string $reason Error text from the client library's verify().
     */
    public static function loginError(string $reason): string
    {
        // The library's text for a wrong login names environment variables, which WHMCS does not use.
        if ($reason === '' || strpos($reason, 'KWTSMS_USERNAME') !== false) {
            return 'Login failed. Check your credentials.';
        }
        if (preg_match('/^(Network error|Empty response|Invalid JSON|Failed to initialize)/', $reason)) {
            return 'Could not connect to kwtSMS. Your login was not checked. Try again in a minute. (' . $reason . ')';
        }
        return 'Login failed. ' . $reason;
    }

    /**
     * Authenticate with kwtSMS API. On success, fetch and cache senderids + coverage.
     * Returns success flag, balance, CSV caches, and error message if any.
     *
     * @return array{success: bool, balance?: float, senderids?: string, coverage?: string, error?: string}
     */
    public static function login(string $username, string $password): array
    {
        try {
            // app token for the User-Agent
            $client = new KwtSMS($username, $password, 'KWT-SMS', false, '', self::appName());

            // verify() also says why it failed; balance() gives only null
            [$ok, $balance, $reason] = $client->verify();

            if (!$ok) {
                return ['success' => false, 'error' => self::loginError((string) $reason)];
            }

            // Save credentials and balance
            self::set('api_username', $username);
            self::set('api_password', $password);
            self::set('last_balance', (string) $balance);
            self::set('last_sync', date('Y-m-d H:i:s'));
            self::noteLoginAnswer('');

            // Fetch and cache sender IDs
            $senderidResult = $client->senderids();
            $senderidsCSV = '';
            $senderOk = isset($senderidResult['result']) && $senderidResult['result'] === 'OK'
                && isset($senderidResult['senderids']) && is_array($senderidResult['senderids']);
            if ($senderOk) {
                $senderidsCSV = implode(',', $senderidResult['senderids']);
            }
            self::set('senderids_cache', $senderidsCSV);

            // Auto-select first sender ID if none selected yet
            if (empty(self::get('selected_senderid')) && !empty($senderidsCSV)) {
                $firstId = explode(',', $senderidsCSV)[0] ?? '';
                self::set('selected_senderid', $firstId);
            }

            // Fetch and cache coverage prefixes
            $coverageResult = $client->coverage();
            $coverageCSV = '';
            $coverageOk = isset($coverageResult['result']) && $coverageResult['result'] === 'OK'
                && isset($coverageResult['prefixes']) && is_array($coverageResult['prefixes']);
            if ($coverageOk) {
                $coverageCSV = implode(',', $coverageResult['prefixes']);
            }
            self::set('coverage_cache', $coverageCSV);

            return [
                'success'   => true,
                'balance'   => $balance,
                'senderids' => $senderidsCSV,
                'coverage'  => $coverageCSV,
            ];
        } catch (\Exception $e) {
            Logger::logDebug('error', __METHOD__, 'Login exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Login failed because of an error on this server. See the debug log.'];
        }
    }

    /**
     * Clear all gateway credentials and cached data from tbladdonmodules.
     */
    public static function logout(): void
    {
        $keys = [
            'api_username', 'api_password', 'last_balance', 'last_sync',
            'senderids_cache', 'coverage_cache', 'selected_senderid', 'login_refused',
        ];
        foreach ($keys as $key) {
            self::set($key, '');
        }
    }

    /**
     * Re-fetch balance, senderids, and coverage using saved credentials.
     * Updates last_sync timestamp.
     *
     * @return array{success: bool, balance?: float, senderids?: string, coverage?: string, error?: string}
     */
    public static function reload(?KwtSMS $client = null): array
    {
        $username = self::get('api_username');
        $password = self::get('api_password');

        if (empty($username) || empty($password)) {
            return ['success' => false, 'error' => 'Gateway not configured.'];
        }

        try {
            // app token for the User-Agent
            $client ??= new KwtSMS($username, $password, 'KWT-SMS', false, '', self::appName());

            $balance = $client->balance();
            $senderidResult = $client->senderids();
            if ($balance === null) {
                // balance() gives only null; the Sender ID answer has the reason.
                // last_sync stays: it is the time of the last good sync.
                $code = (string) ($senderidResult['code'] ?? '');
                self::noteLoginAnswer($code);
                return ['success' => false, 'error' => preg_match('/^ERR\d{3}$/', $code) ? $code : 'Reload failed.'];
            }
            self::set('last_balance', (string) $balance);
            self::noteLoginAnswer('');

            if (isset($senderidResult['result']) && $senderidResult['result'] === 'OK' && isset($senderidResult['senderids'])) {
                self::set('senderids_cache', implode(',', (array) $senderidResult['senderids']));
            }

            $coverageResult = $client->coverage();
            if (isset($coverageResult['result']) && $coverageResult['result'] === 'OK' && isset($coverageResult['prefixes'])) {
                self::set('coverage_cache', implode(',', (array) $coverageResult['prefixes']));
            }

            self::set('last_sync', date('Y-m-d H:i:s'));

            return [
                'success'   => true,
                'balance'   => $balance,
                'senderids' => self::get('senderids_cache'),
                'coverage'  => self::get('coverage_cache'),
            ];
        } catch (\Exception $e) {
            Logger::logDebug('error', __METHOD__, 'Reload exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Reload failed.'];
        }
    }

    /**
     * Read a single setting from tbladdonmodules.
     * Returns empty string if the setting does not exist.
     */
    public static function get(string $key): string
    {
        return (string) Capsule::table('tbladdonmodules')
            ->where('module', self::MODULE)
            ->where('setting', $key)
            ->value('value');
    }

    /**
     * Write a single setting to tbladdonmodules (insert or update).
     */
    public static function set(string $key, string $value): void
    {
        Capsule::table('tbladdonmodules')->updateOrInsert(
            ['module' => self::MODULE, 'setting' => $key],
            ['value' => $value]
        );
    }

    /**
     * Remember if kwtSMS refuses the saved login, so the admin pages can say it.
     *
     * @param string $code '' after a good answer, else the kwtSMS error code. Other codes change nothing.
     */
    public static function noteLoginAnswer(string $code): void
    {
        if ($code === '' || $code === 'ERR003') {
            $value = $code === '' ? '' : '1';
            if (self::get('login_refused') !== $value) {
                self::set('login_refused', $value);
            }
        }
    }

    /**
     * True if both api_username and api_password are present.
     */
    public static function isConfigured(): bool
    {
        return !empty(self::get('api_username')) && !empty(self::get('api_password'));
    }

    /**
     * True if gateway_enabled = 1.
     */
    public static function isEnabled(): bool
    {
        return self::get('gateway_enabled') === '1';
    }
}
