# SchemaStudio 0.2.7-pl

Structured data and JSON-LD management for MODX Revolution.

[Русская документация](README.ru.md)

## Status

Release candidate documentation. Test on a staging installation before production use.

## Features

- Template-based configuration and resource overrides.
- Context-level structured data.
- JSON-LD preview and diagnostics.
- Automatic and manual output modes.

## Compatibility

The component checks MODX 2.8.x/3.x, PHP 7.4+, JSON and PDO MySQL at runtime/installation as applicable. These are program requirements, not a fully tested compatibility matrix. Follow the CMS PHP requirements and validate the exact transport on your staging site.

## Installation

Back up your MODX files and database.
Install the transport package using the MODX package manager.
Use the normal upgrade procedure when updating.

## Documentation

- [Usage](schemastudio/docs/usage.md)
- [Global settings](schemastudio/docs/global-settings.md)
- [Changelog](schemastudio/docs/changelog.md)
- [Installation and recovery (Russian)](schemastudio/docs/install-recovery.md)
- [Distribution verification](VERIFY.md)

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
