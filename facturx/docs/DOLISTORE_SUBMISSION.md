# DoliStore Submission Notes

## Package

- Package filename: `module_facturx-1.0.0.zip`
- Root directory inside ZIP: `facturx/`
- Module version: `1.0.0`
- Dolibarr compatibility: minimum `14.0.0`
- PHP compatibility: minimum `7.4`
- License: GPL-3.0-or-later

## Before Submission

- Reserve a module ID in the Dolibarr wiki range `95000-99999`.
- Replace `95000` in `core/modules/modFacturx.class.php` if your reserved ID is different.
- Test the package with Dolibarr `Home > Setup > Modules > Deploy an external module`.
- Regenerate and validate at least one real invoice with your target Factur-X validator.

## Suggested English Description

Factur-X for Dolibarr adds a customer invoice document model that generates PDF/A-3 invoices with an embedded Factur-X XML file. It supports EN16931, BASIC, and EXTENDED profiles, adds invoice readiness checks, and helps block incomplete invoices before generation.

## Suggested French Description

Factur-X pour Dolibarr ajoute un modèle de document de facture client générant des PDF/A-3 avec le fichier XML Factur-X embarqué. Le module prend en charge les profils EN16931, BASIC et EXTENDED, ajoute une liste de contrôle des données obligatoires et aide à bloquer les factures incomplètes avant génération.

## Support Field

Indicate whether support is provided. If this module is sold, DoliStore requires a valid support email or support website.

