# Changelog

## [Unreleased]

### Changed
- Arabic: Sender ID wording matches the kwtSMS portal.
- The admin pages use theme colour variables instead of fixed colours, so a custom admin theme can restyle them. The look is unchanged.

### Fixed
- The invoice paid SMS prints 3 decimals for 3-decimal currencies (KWD, BHD, OMR, JOD, IQD, LYD, TND): KD 12.500, not KD 12.50.
- The default Arabic invoice paid SMS is shorter, so it fits in 1 SMS part for long names and amounts. Upgrading does not change a template you already saved.
- Clients whose language is Arabic now get the Arabic SMS templates (welcome and invoice paid). An empty Arabic template falls back to the English one.
- The invoice paid SMS now quotes the invoice number the client sees: the custom invoice number when WHMCS has one (sequential numbering or imported invoices), else the invoice ID.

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
