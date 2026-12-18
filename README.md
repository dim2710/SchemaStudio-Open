# SchemaStudio

Structured data and JSON-LD management for MODX Revolution.

[Русская документация](README.ru.md)

**Experimental — not recommended for production.** This repository is being prepared for public testing. The current development baseline is 0.2.6-pl8. MODX 2/3 support is a project goal, not a claim of full compatibility across versions.

## Features

- Template-based configuration and individual resource overrides.
- Context-level Organization, WebSite and LocalBusiness entities.
- WebPage, BreadcrumbList, Service, related-service ItemList, OfferCatalog and FAQPage blocks.
- JSON-LD preview and diagnostics before publication.
- Automatic or manual placement. Publication is disabled on new installations.

Product, Article and general-purpose ItemList are not implemented in this baseline. The manager UI is currently Russian-language.

## Testing

Use an isolated MODX installation and back up files and database before installation or upgrade. Do not remove the previous version before upgrading. An installation copy failure on one external hosting environment is still under investigation. PL8 adds diagnostics; it is not a confirmed fix. The PL8 upgrade and navigation smoke test passed on MODX 3.2.4-pl / PHP 8.2.37 (Apache module). Full regression and MODX 2 acceptance for PL8 are pending.

## License

GPL-3.0 is planned, subject to completion of the provenance and dependency review. No public release has been made yet.
