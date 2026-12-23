# SchemaStudio 0.2.7-pl

Structured data and JSON-LD management for MODX Revolution.

[Русская документация](README.ru.md)

## Status

Version 0.2.7-pl. Test on a staging installation before production use.

## Features

- Template-based configuration and resource overrides.
- Context-level structured data.
- JSON-LD preview and diagnostics.
- Automatic and manual output modes.

## Compatibility

| MODX branch | Minimum configuration | Additional PHP configurations tested |
|---|---|---|
| 2.8.x | MODX 2.8.6 / PHP 7.4 | MODX 2.8.10: PHP 7.4, 8.0, 8.1, 8.2, 8.3 |
| 3.x | MODX 3.0.4 / PHP 8.1 | MODX 3.2.5: PHP 8.1, 8.2, 8.3, 8.4, 8.5 |

JSON and PDO MySQL are required. The minimum pairs and listed combinations passed Linux (Debian) clean installation, native package installation and CLI JSON-LD smoke tests on the preceding signed 0.2.7-pl candidate. This is not a full upgrade, HTTP or ACL matrix, a guarantee for every intermediate release, or confirmation of native Windows installation. These are technical minima, not security recommendations. Use a current patched MODX release and a supported PHP branch compatible with your CMS.

[MODX requirements](https://docs.modx.com/current/en/getting-started/server-requirements) · [Supported PHP versions](https://www.php.net/supported-versions.php)

## Installation

Back up your MODX files and database.
Install the transport package using the MODX package manager.
Use the normal upgrade procedure when updating.

## Documentation

- [Usage](schemastudio/docs/usage.md)
- [Global settings](schemastudio/docs/global-settings.md)
- [Changelog](schemastudio/docs/changelog.md)
- [Installation and recovery (English)](schemastudio/docs/install-recovery.en.md)
- [Installation and recovery (Russian)](schemastudio/docs/install-recovery.md)
- [Distribution verification](VERIFY.md)

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).
