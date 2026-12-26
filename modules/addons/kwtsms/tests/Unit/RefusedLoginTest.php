<?php

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\KwtSMS;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * When kwtSMS refuses the saved login, the sync says so and the admin pages do not show Connected.
 */
class RefusedLoginTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../Stubs/admin.php';
    }

    protected function setUp(): void
    {
        kwtsms_test_seed('english', 1);
        GatewayManager::set('api_username', 'demo');
        GatewayManager::set('api_password', 'x');
        GatewayManager::set('last_balance', '1436');
        GatewayManager::set('last_sync', '2026-01-01 00:00:00');
        GatewayManager::set('login_refused', '');
    }

    protected function tearDown(): void
    {
        Capsule::$records = [];
        $_GET = [];
        $_SESSION = [];
    }

    /** @param array<string, mixed> $answer */
    private function client(array $answer): KwtSMS
    {
        return new class ($answer) extends KwtSMS {
            /** @param array<string, mixed> $answer */
            public function __construct(private array $answer)
            {
                parent::__construct('demo', 'x', 'KWT-SMS', true, '');
            }

            protected function post(string $endpoint, array $payload): array
            {
                return $this->answer;
            }
        };
    }

    private const OK = ['result' => 'OK', 'available' => 20, 'purchased' => 50, 'senderid' => ['SHOP'], 'prefixes' => ['965']];

    public function testRefusedLoginIsKept(): void
    {
        $r = GatewayManager::reload($this->client(['result' => 'ERROR', 'code' => 'ERR003']));
        $this->assertFalse($r['success']);
        $this->assertSame('ERR003', $r['error']);
        $this->assertSame('1', GatewayManager::get('login_refused'));
        $this->assertSame('1436', GatewayManager::get('last_balance'));
        $this->assertSame('2026-01-01 00:00:00', GatewayManager::get('last_sync'), 'a failed sync is not a sync');
        $this->assertStringContainsString('Wrong API username', Lang::reply(Lang::load('english'), $r)['error']);
    }

    public function testNetworkProblemIsNotARefusedLogin(): void
    {
        $r = GatewayManager::reload($this->client(['result' => 'ERROR', 'code' => 'NETWORK']));
        $this->assertFalse($r['success']);
        $this->assertSame('Reload failed.', $r['error']);
        $this->assertSame('', GatewayManager::get('login_refused'));

        GatewayManager::noteLoginAnswer('ERR003');
        GatewayManager::reload($this->client(['result' => 'ERROR', 'code' => 'NETWORK']));
        $this->assertSame('1', GatewayManager::get('login_refused'), 'no answer does not clear it');
    }

    public function testGoodSyncClearsIt(): void
    {
        GatewayManager::noteLoginAnswer('ERR003');
        $r = GatewayManager::reload($this->client(self::OK));
        $this->assertTrue($r['success']);
        $this->assertSame('', GatewayManager::get('login_refused'));
        $this->assertSame('20', GatewayManager::get('last_balance'));
        $this->assertNotSame('2026-01-01 00:00:00', GatewayManager::get('last_sync'));
    }

    /** @return array<string, array{string, string}> */
    public static function pages(): array
    {
        return ['dashboard en' => ['dashboard', 'english'], 'settings en' => ['settings', 'english'],
            'dashboard ar' => ['dashboard', 'arabic'], 'settings ar' => ['settings', 'arabic']];
    }

    #[DataProvider('pages')]
    public function testPagesSayIt(string $tab, string $language): void
    {
        foreach (['', 'ERR003'] as $code) {
            kwtsms_test_seed($language, 1);
            GatewayManager::set('api_username', 'demo');
            GatewayManager::set('api_password', 'x');
            GatewayManager::noteLoginAnswer($code);
            $_GET = ['tab' => $tab];
            ob_start();
            kwtsms_output(['modulelink' => 'addonmodules.php?module=kwtsms']);
            $html = (string) ob_get_clean();
            $refused = $code !== '';
            $this->assertSame($refused, str_contains($html, 'id="kwt-login-refused"'));
            if ($tab === 'settings') {
                $this->assertSame($refused, str_contains($html, 'id="kwt-login-form"'));
                $this->assertSame(!$refused, str_contains($html, 'kwt-badge-on">' . Lang::load($language)['connected']));
                $this->assertStringContainsString('id="kwt-connected-state"', $html);
            }
        }
    }
}
