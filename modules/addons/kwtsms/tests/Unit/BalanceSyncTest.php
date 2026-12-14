<?php

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KwtSMS\WHMCS\SmsHelper;

/**
 * Tests for SmsHelper::balanceSyncDue(): 24-hour saved balance, 15-minute wait after a sync try.
 * No WHMCS runtime required.
 */
class BalanceSyncTest extends TestCase
{
    private int $now;

    protected function setUp(): void
    {
        $this->now = 1_800_000_000;
    }

    private function ago(int $seconds): string
    {
        return date('Y-m-d H:i:s', $this->now - $seconds);
    }

    public function testFreshBalanceNeedsNoSync(): void
    {
        $this->assertFalse(SmsHelper::balanceSyncDue($this->ago(3600), '', $this->now));
    }

    public function testStaleBalanceWithNoTrySyncs(): void
    {
        $this->assertTrue(SmsHelper::balanceSyncDue($this->ago(86401), '', $this->now));
    }

    public function testNeverSyncedSyncs(): void
    {
        $this->assertTrue(SmsHelper::balanceSyncDue('', '', $this->now));
    }

    public function testStaleBalanceWaitsWithin15MinutesOfATry(): void
    {
        $lastTry = (string) ($this->now - 14 * 60);
        $this->assertFalse(SmsHelper::balanceSyncDue($this->ago(86401), $lastTry, $this->now));
        $this->assertFalse(SmsHelper::balanceSyncDue('', $lastTry, $this->now));
    }

    public function testStaleBalanceSyncsAgainAfter15Minutes(): void
    {
        $lastTry = (string) ($this->now - 15 * 60);
        $this->assertTrue(SmsHelper::balanceSyncDue($this->ago(86401), $lastTry, $this->now));
    }
}
