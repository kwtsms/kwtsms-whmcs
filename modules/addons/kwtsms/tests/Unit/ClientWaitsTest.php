<?php

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KwtSMS\WHMCS\SmsHelper;

class ClientWaitsTest extends TestCase
{
    public function testOnlyAPersonOnAWebPageWaits(): void
    {
        $this->assertTrue(SmsHelper::clientWaits('order_confirmation', 'apache2handler', '/cart.php'));
        $this->assertFalse(SmsHelper::clientWaits('invoice_paid', 'cli', 'cron.php'));
        $this->assertFalse(SmsHelper::clientWaits('payment_reminder', 'fpm-fcgi', '/crons/cron.php'));
        $this->assertFalse(SmsHelper::clientWaits('gateway_test', 'fpm-fcgi', '/admin/addonmodules.php'));
    }
}
