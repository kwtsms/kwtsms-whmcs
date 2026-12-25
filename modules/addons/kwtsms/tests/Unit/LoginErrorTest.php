<?php

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\GatewayManager;
use PHPUnit\Framework\TestCase;

/**
 * The text shown after a failed gateway login names the real reason.
 */
class LoginErrorTest extends TestCase
{
    public function testWrongLogin(): void
    {
        $text = GatewayManager::loginError('Check KWTSMS_USERNAME and KWTSMS_PASSWORD. These are your API credentials.');
        $this->assertSame('Login failed. Check your credentials.', $text);
        $this->assertSame($text, GatewayManager::loginError(''));
    }

    public function testConnectionProblemIsNotAWrongLogin(): void
    {
        foreach (['Network error: timed out', 'Empty response from API', 'Invalid JSON from API. HTTP Code: 502'] as $reason) {
            $text = GatewayManager::loginError($reason);
            $this->assertStringContainsString('Could not connect to kwtSMS', $text);
            $this->assertStringContainsString($reason, $text);
            $this->assertStringNotContainsString('credentials', $text);
        }
    }

    public function testOtherReasonIsShown(): void
    {
        $this->assertStringContainsString('IP Lockdown', GatewayManager::loginError('Add it at kwtsms.com, IP Lockdown.'));
    }
}
