<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/readme-header-dark.png">
  <img alt="kwtSMS: SMS gateway for Kuwait" src=".github/assets/readme-header-light.png">
</picture>

# kwtSMS for WHMCS

[![WHMCS](https://img.shields.io/badge/WHMCS-8.13%20%7C%209.1-4a9ed6)](https://marketplace.whmcs.com)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://php.net)
[![Release](https://img.shields.io/github/v/release/kwtsms/kwtsms-whmcs)](https://github.com/kwtsms/kwtsms-whmcs/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](https://opensource.org/license/mit)

Send SMS to your WHMCS clients when an invoice is paid or they register, and to your admins on new orders, through
kwtSMS, the Kuwaiti SMS gateway. Free and open source.

All kwtSMS integrations: [kwtsms.com/integrations](https://www.kwtsms.com/integrations/)

kwtSMS delivers to Zain, Ooredoo, STC and Virgin in Kuwait and to more than 200 countries, with your own Sender ID,
free API testing and credits that do not expire.

## Features

**Notifications**
- SMS to clients on: new registration, invoice created, payment reminder, invoice paid, order confirmation, service active,
  suspended, unsuspended and terminated, ticket reply, domain registered and domain renewed.
- SMS alerts to admins on: new order, new support ticket, cancellation request, invoice paid.
- Each event has its own switch and an English and an Arabic template with placeholders; Arabic clients get the Arabic text.
- `{paylink}` placeholder for the invoice created and payment reminder texts: the client-area invoice link, or the
  function `kwt_paylink_url($invoiceId)` when your site has a file `includes/kwt_paylink.php` (WHMCS root) that defines it.
- Pay link template (`invoice_paylink`), sent from the "Pay link" box on an Unpaid invoice's admin page (Copy, Send by SMS).

**Admin**
- Gateway management: login, balance, Sender ID choice, coverage sync.
- Test SMS through the full send pipeline, with the result shown on the page.
- Send log, attempt log (security events) and debug log.
- Test mode: messages are queued on kwtSMS and not delivered.

**Send a pay link from your own code**

```php
$r = \KwtSMS\WHMCS\HookSupport::sendInvoicePayLink($invoiceId);
// ['ok' => bool, 'msgid' => ?string, 'error' => ?string, 'phone' => '965******78' (masked), 'text' => sent text, 'test_mode' => bool]
```

Only Unpaid invoices are sent. The client's language picks the English or Arabic `invoice_paylink` template, and the
gateway settings, Sender ID, test mode and SMS log apply as for every other message.

## Requirements

- WHMCS 9.1.x (tested on 9.1.0). It also works on 9.0.x (tested on 9.0.2), but WHMCS stopped its support for 9.0 on 31 December 2026: update to 9.1.
- WHMCS 8.13 (tested on 8.13.9 with PHP 8.3), the version with long-term support.
- PHP 8.2, 8.3 or 8.4 with `allow_url_fopen` on.
- International phone number input enabled in WHMCS settings.
- A kwtSMS account (free test account, no papers): https://www.kwtsms.com/cportal/signup/?utm_source=whmcs&utm_medium=readme&utm_campaign=integrations

## Installation

1. Download `kwtsms-whmcs-<version>.zip` from [Releases](https://github.com/kwtsms/kwtsms-whmcs/releases) (or the WHMCS
   Marketplace) and upload its `modules/addons/kwtsms/` to the `modules/addons/` folder of your WHMCS. Use the release zip,
   not a copy of this repository: the zip includes the `vendor/` folder the module needs.
2. In the WHMCS admin go to **Setup > Addon Modules**, find **kwtSMS** and click **Activate**.
3. Click **Configure** and give the admin roles that should use it access.

## Setup

1. Open the kwtSMS addon and go to **Settings**.
2. Enter the API username and password of your kwtSMS account (not your mobile number) and click **Login**.
3. Choose your Sender ID and the default country code (for example `965` for Kuwait).
4. Keep test mode on for a first try, send a test SMS, then turn the gateway on and test mode off.

Test mode messages are not delivered, but their credits are held until you delete them from the Sending Queue in your
kwtSMS account.

**Access** (in Settings): choose which admin roles can send (test SMS, pay link SMS) and which can change settings,
templates and notifications or clear logs. Both start with Full Administrator only. Other roles that can open the
addon see read-only pages.

## Arabic

The addon screens and the SMS templates come in English and Arabic. The screens follow the language of the
logged-in admin, and both texts of a client SMS are edited on the Templates tab. Arabic SMS are sent as
Unicode: one SMS page holds 70 Arabic characters, against 160 English ones.

## FAQ

**Which username do I use?** The API username and password of your kwtSMS account, not your mobile number.

**Why do test messages not arrive?** Test mode queues messages without delivering them. Turn it off in Settings.

**What is a Sender ID?** The name shown as the sender on the phone. See the
[Sender ID help](https://www.kwtsms.com/sender-id-help.html).

**Can I send SMS to numbers outside Kuwait?** Yes, to about 200 countries. On new kwtSMS accounts international sending is off: ask kwtSMS support to open the countries you need. International sending has a daily limit; over it, the API returns ERR035. The countries and prices are on https://www.kwtsms.com/coverage/. Enable rate limits before turning on international coverage to prevent balance drain from automated abuse.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Support

Help: https://www.kwtsms.com/support.html | FAQ: https://www.kwtsms.com/faq/ |
API: [developers](https://www.kwtsms.com/developers.html), [API reference](https://www.kwtsms.com/api-documentation.html) |
[Issues](https://github.com/kwtsms/kwtsms-whmcs/issues)

## Security

See [SECURITY.md](SECURITY.md).

## License

MIT, (c) kwtSMS (BoxLink Center).
