<?php

declare(strict_types=1);

namespace KwtSMS\WHMCS\Tests\Unit;

use KwtSMS\WHMCS\HookSupport;
use KwtSMS\WHMCS\NameCleaner;
use KwtSMS\WHMCS\TemplateParser;
use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

require_once dirname(__DIR__) . '/Stubs/Capsule.php';

/**
 * Names typed by clients must not carry links into an SMS.
 */
class NameCleanerTest extends TestCase
{
    protected function setUp(): void
    {
        Capsule::$rows = [
            'tbladdonmodules' => [
                'evt_x' => '1',
                'tpl_x' => '{firstname}|{fullname}|{ticketsubject}|{domain}|{invoiceid}|{paylink}',
            ],
            'tblconfiguration' => ['CompanyName' => 'Host.com'],
        ];
    }

    public function testPersonNames(): void
    {
        $this->assertSame('Win a prize evil com x', NameCleaner::person('Win a prize evil.com/x'));
        $this->assertSame('http evil com', NameCleaner::person("http://evil.com"));
        $this->assertSame('Ali Call now', NameCleaner::person("Ali\r\nCall\tnow"));
        $this->assertSame(str_repeat('م', 30), NameCleaner::person(str_repeat('م', 45)));
        foreach (["O'Brien", 'Al-Sabah', 'عبدالرحمن المطيري', 'Abdul Rahman Al Mutairi'] as $name) {
            $this->assertSame($name, NameCleaner::person($name));
        }
        $this->assertSame('Dr Ali', NameCleaner::person('Dr. Ali'));
    }

    public function testHiddenLinks(): void
    {
        foreach (['evil&#46;com', 'evil&amp;#46;com', 'evil&amp;amp;amp;amp;amp;amp;#8203;.com', 'evil&period;com', "evil\u{200B}.com", "evil&#4\u{200B}6;com", "evil\u{1F600}.com", "evil\u{3002}com"] as $value) {
            $this->assertSame('evil com', NameCleaner::person($value));
            $this->assertSame('evil com', NameCleaner::title($value));
        }
        $this->assertSame('evil. x com', NameCleaner::title('evil.{x}com'));
        $this->assertSame('evil x com', NameCleaner::person('evil.{x}com'));
        foreach (['Water 1.5 L', 'H&M', 'Item #5'] as $value) {
            $this->assertSame($value, NameCleaner::title($value));
        }
    }

    public function testTitles(): void
    {
        $this->assertSame('Water 1.5 L', NameCleaner::title('Water 1.5 L'));
        $this->assertSame('see evil com x', NameCleaner::title('see evil.com/x'));
        $this->assertSame('https evil com b', NameCleaner::title("https://evil.com\n<b>"));
        $this->assertSame(str_repeat('م', 60), NameCleaner::title(str_repeat('م', 80)));
    }

    public function testParseCleansClientTextOnly(): void
    {
        $message = TemplateParser::parse('x', [
            '{firstname}'     => 'evil.com',
            '{fullname}'      => 'O&#039;Neil ' . str_repeat('a', 40),
            '{ticketsubject}' => 'Visit evil.com/x',
            '{domain}'        => 'my-site.com.kw',
            '{invoiceid}'     => 'INV/2.A',
            '{paylink}'       => 'https://host.com/viewinvoice.php?id=5',
        ]);
        $this->assertSame(
            "evil com|O'Neil " . str_repeat('a', 23)
            . '|Visit evil com x|my-site.com.kw|INV/2.A|https://host.com/viewinvoice.php?id=5',
            $message
        );
    }

    public function testServiceNameKeepsTheDomain(): void
    {
        Capsule::$records = [
            'tblhosting' => [['id' => 7, 'userid' => 1, 'domain' => 'my-site.com', 'packageid' => 2]],
            'tblproducts' => [['id' => 2, 'name' => 'Plan evil.com']],
        ];
        $service = HookSupport::serviceContext(7);
        $this->assertSame('Plan evil com', $service['productname']);
        $this->assertSame('Plan evil com (my-site.com)', $service['servicename']);
        $this->assertSame('my-site.com', $service['domain']);
    }
}
