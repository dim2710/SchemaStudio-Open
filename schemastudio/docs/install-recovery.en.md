# SchemaStudio 0.2.8-pl — installation and recovery

This guide describes the 0.2.8-pl candidate; the new transport is not yet accepted or published. The compatibility history below refers to 0.2.7-pl.

## Requirements

| MODX branch | Minimum configuration | Additional PHP configurations tested |
|---|---|---|
| 2.8.x | MODX 2.8.6 / PHP 7.4 | MODX 2.8.10: PHP 7.4, 8.0, 8.1, 8.2, 8.3 |
| 3.x | MODX 3.0.4 / PHP 8.1 | MODX 3.2.5: PHP 8.1, 8.2, 8.3, 8.4, 8.5 |

JSON and PDO MySQL are required. The minimum pairs and listed combinations passed Linux (Debian) clean installation, native package installation and CLI JSON-LD smoke tests on the preceding signed 0.2.7-pl candidate. This is not a full upgrade, HTTP or ACL matrix, a guarantee for every intermediate release, or confirmation of native Windows installation. These are technical minima, not security recommendations. Use a current patched MODX release and a supported PHP branch compatible with your CMS.

[MODX requirements](https://docs.modx.com/current/en/getting-started/server-requirements) · [Supported PHP versions](https://www.php.net/supported-versions.php)

## Install or update

1. Test the transport on a separate copy of the site running the same MODX and PHP versions. Save a consistent backup of both files and database, including package registry, ownership and permissions. Verify that the backup can be restored.
2. Obtain `schemastudio-0.2.8-pl.transport.zip` from the official release. Check its checksum and signature using [VERIFY.md](https://github.com/dim2710/SchemaStudio-Open/blob/main/VERIFY.md) and a trusted publisher fingerprint. The source archive is for development; do not install it as a transport.
3. In the MODX manager, open the package manager, upload the transport ZIP and install it. For upgrades use the normal package upgrade procedure; do not uninstall the previous version first. Do not change filesystem permissions to bypass an installer safety check.
4. Check the installed version, installation log and preserved settings/configurations. On fresh installation, public output is disabled and placement is automatic. Do not switch off existing output without planning the change.
5. With a sudo manager account, open Components → SchemaStudio. Configure context entities, template blocks and resource overrides, and review the preview. Only enable public output after validating the result and checking public access. A public graph must not expose restricted TV data.
6. Verify real page JSON-LD, no duplicate automatic output, access to the manager and expected behavior of existing settings. The component does not guarantee rich search results.

## Recover from failure

A failed or interrupted installation is not an automatic rollback. Stop further attempts, take the affected site out of service, retain the installation log, and restore the consistent verified file/database backup, including the package registry and permissions. Verify the restored version, settings, configuration records and public pages before returning the site to service. Diagnose the cause before retrying. Do not use uninstall as a substitute for restoring a backup.

See the [Russian installation and recovery guide](install-recovery.md) for additional details, including legacy duplicate public files, and [usage](usage.md) for configuration.
