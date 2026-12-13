# Changelog

## [Unreleased]

## [1.2.3]

### Changed
- Help tab: the FAQ link opens the public kwtSMS FAQ page.

## [1.2.2]

### Added
- Settings > Access: choose which admin roles can send SMS and which can change settings. Other roles see read-only
  pages. After the update only Full Administrator can do both until you add other roles.

## [1.2.1]

### Changed
- Pay link box on the invoice page: new look.
- Pay link SMS: shorter default text.

## [1.2.0]

### Added
- `{paylink}` placeholder for the invoice created and payment reminder SMS: a payment link for the invoice, the client-area invoice page by default.
- Pay link SMS template (English and Arabic), editable in the Templates tab.
- "Pay link" box on the admin page of an Unpaid invoice: copy the link or send it to the client by SMS.
- Helper for developers: `HookSupport::sendInvoicePayLink($invoiceId)`.
- Upgrades add the new template and keep the texts you saved.

## [1.1.0] - 2026-12-12

### Added
- 10 new client SMS events with English and Arabic templates: invoice created, payment reminder, order confirmation, service active, suspended, unsuspended, terminated, ticket reply, domain registered, domain renewed.
- 3 new admin SMS alerts: new support ticket, cancellation request, invoice paid.
- Upgrades keep every new event off and keep the templates you saved; switch on the ones you want in the Templates and Integrations tabs.

### Changed
- Arabic wording matches the kwtSMS portal; the admin pages follow the admin theme colours.
- Send Test SMS says when the message was queued as a test and not delivered.

### Fixed
- Bug fixes.

## [1.0.1] - 2026-11-08

### Added
- Support for WHMCS 9.1.
- Integration name and version sent with requests.
- MIT licence file.

### Changed
- Bug fixes.

## [1.0.0] - 2026-03-26

### Added
- Initial release.
- Gateway login with balance and sender ID sync, and test SMS.
- SMS to new clients and on invoice payment, admin alert on new orders.
- Admin UI with dashboard, settings, templates, integrations, logs and help.
- English and Arabic templates.
- Message and attempt logs.
- Daily sync.
