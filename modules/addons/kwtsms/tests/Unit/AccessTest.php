<?php

/**
 * FILE:      tests/Unit/AccessTest.php
 * WHAT:      Settings > Access: role lists, checks, no lockout, and that every mutating endpoint checks a role.
 * WHY:       Before 1.2.1 every admin who could open the add-on could log the gateway out, change templates,
 *            clear logs and send SMS; WHMCS has no finer permission for add-ons.
 * DEPENDS:   tests/Stubs/Capsule.php, lib/Access.php, lib/GatewayManager.php.
 */

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\Access;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

class AccessTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/Capsule.php';
    }

    protected function setUp(): void
    {
        Capsule::$rows = ['tbladdonmodules' => []];
        // admin 1 Full Administrator (role 1), admin 7 desk role (5), admin 9 support role (3)
        Capsule::$records = [
            'tbladmins' => [['id' => 1, 'roleid' => 1], ['id' => 7, 'roleid' => 5], ['id' => 9, 'roleid' => 3]],
            'tbladminroles' => [['id' => 1], ['id' => 3], ['id' => 5]],
        ];
    }

    public function testParse(): void
    {
        $this->assertSame([1, 5], Access::parse('5, 1,5'));
        $this->assertSame([1], Access::parse(''));
        $this->assertSame([1], Access::parse('0,-2,abc,1.5'));
        $this->assertSame([3], Access::parse(' 3 '));
    }

    public function testDefaultIsFullAdministratorOnly(): void
    {
        $this->assertTrue(Access::can(Access::SEND, 1));
        $this->assertTrue(Access::can(Access::CHANGE, 1));
        $this->assertFalse(Access::can(Access::SEND, 7));
        $this->assertFalse(Access::can(Access::CHANGE, 7));
        $this->assertFalse(Access::can(Access::SEND, 0), 'no admin session');
        $this->assertFalse(Access::can(Access::SEND, 404), 'unknown admin');
    }

    public function testSendAndChangeAreSeparate(): void
    {
        Capsule::$rows['tbladdonmodules']['access_send_roles'] = '1,5';
        $this->assertTrue(Access::can(Access::SEND, 7));
        $this->assertFalse(Access::can(Access::CHANGE, 7));
        $this->assertFalse(Access::can(Access::SEND, 9));
    }

    public function testSaveKeepsOwnRoleInChangeList(): void
    {
        $this->assertSame([5], Access::save(Access::SEND, ['5'], 1));
        $this->assertSame('5', Capsule::$rows['tbladdonmodules']['access_send_roles']);
        // admin 1 unticks its own role: it stays, so nobody locks themselves out
        $this->assertSame([1, 3], Access::save(Access::CHANGE, ['3'], 1));
        $this->assertSame('1,3', Capsule::$rows['tbladdonmodules']['access_change_roles']);
        // an empty post falls back to the default, never to an empty list
        $this->assertSame([1], Access::save(Access::SEND, [], 1));
        $this->assertSame([1], Access::save(Access::CHANGE, ['x' => ['nested']], 1));
    }

    public function testOpenWhenRoleOneIsGoneAndNothingSaved(): void
    {
        Capsule::$records['tbladminroles'] = [['id' => 3], ['id' => 5]];
        $this->assertTrue(Access::can(Access::CHANGE, 9), 'no role 1 and no saved list: old open behaviour');
        Capsule::$rows['tbladdonmodules']['access_change_roles'] = '5';
        $this->assertFalse(Access::can(Access::CHANGE, 9), 'a saved list always wins');
        $this->assertTrue(Access::can(Access::CHANGE, 7));
    }

    public function testRefusedAnswer(): void
    {
        $r = Access::refused();
        $this->assertFalse($r['success']);
        $this->assertStringContainsString('not allowed', $r['error']);
    }

    public function testEveryMutatingEndpointChecksARole(): void
    {
        $dir = __DIR__ . '/../../templates/ajax/';
        $files = array_map('basename', glob($dir . '*.php') ?: []);
        sort($files);
        $this->assertSame(['clear_log.php', 'gateway_action.php', 'paylink_send.php', 'test_sms.php'], $files, 'a new endpoint needs a role check and a line here');
        $this->assertMatchesRegularExpression('/Access::can\(.*Access::CHANGE\)/', (string) file_get_contents($dir . 'clear_log.php'));
        $this->assertMatchesRegularExpression('/Access::can\(.*Access::SEND\)/', (string) file_get_contents($dir . 'test_sms.php'));
        $ga = (string) file_get_contents($dir . 'gateway_action.php');
        $this->assertStringContainsString("\$roleOk = \$action === 'reload' ? (Access::can(Access::SEND) || Access::can(Access::CHANGE)) : Access::can(Access::CHANGE);", $ga);
        $this->assertLessThan(strpos($ga, 'switch ($action)'), strpos($ga, 'if (!$roleOk)'), 'role check runs before any action');
        $pl = (string) file_get_contents(__DIR__ . '/../../lib/PayLinkAction.php');
        $this->assertStringContainsString('Access::can(Access::SEND, $adminId)', $pl);
        $hooks = (string) file_get_contents(__DIR__ . '/../../hooks.php');
        $this->assertStringContainsString('Access::can(\KwtSMS\WHMCS\Access::SEND, $adminId)', $hooks);
    }
}
