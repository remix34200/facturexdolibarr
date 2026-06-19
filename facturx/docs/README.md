# Factur-X for Dolibarr

Factur-X adds a customer invoice document model that generates PDF/A-3 invoices with an embedded Factur-X XML file.

<p>
  <a href="https://paypal.me/facturex2026">
    <img src="https://www.paypalobjects.com/en_US/i/btn/btn_donate_LG.gif" alt="Support this module with PayPal">
  </a>
</p>

## Features

- Adds a `facturx` customer invoice document model.
- Embeds `factur-x.xml` into the generated PDF.
- Supports Factur-X profiles `EN16931`, `BASIC`, and `EXTENDED`.
- Adds a readiness checklist on customer invoices.
- Blocks invoice validation when required Factur-X data is missing.

## Requirements

- Dolibarr 14.0 or higher.
- PHP 7.4 or higher.
- Customer invoice module enabled.
- Seller company and buyer third party data completed.
- Seller bank account IBAN configured for invoice payment by bank transfer.

## Installation

1. Extract the module into `htdocs/custom/facturx`.
2. Enable the module from `Home > Setup > Modules/Applications`.
3. Open the Factur-X setup page and choose the wanted profile.
4. Select the `facturx` document model in customer invoice setup.

## License

This module is distributed under the GNU General Public License v3.0 or later.
