# Verify the SchemaStudio distribution

Verification is optional and is performed before upload to MODX. It uses PHP CLI and OpenSSL 3 with Ed25519 support. The installer performs no external requests. The release files are the transport ZIP, `SHA256SUMS`, `SHA256SUMS.sig`, and `publisher.pem`.

Use the SHA256 fingerprint of the publisher's DER-encoded public key obtained through a separate trusted channel. Confirm the publisher identity and fingerprint before trusting this release. A fingerprint supplied together with the ZIP alone does not establish identity.

```bash
php _build/distribution.php verify /path/to/schemastudio-0.2.7-pl.transport.zip /path/to/publisher.pem TRUSTED_PUBLIC_KEY_SHA256
```

`PASS Ed25519 signature and package SHA256` means the independently pinned key signed the manifest and the ZIP matches it. Any `FAIL` or nonzero exit means verification failed. On success, the PHP CLI also prints the verified package SHA256. The OpenSSL executable can be selected with `SCHEMASTUDIO_OPENSSL`.

## Publisher procedure

After the owner approves the permanent signing key and release, sign from an isolated packaging workspace. Keep the private key in its approved off-repository storage, outside the source and artifact directories. The utility refuses to replace existing signature artifacts.

```bash
php _build/distribution.php sign /path/to/schemastudio-0.2.7-pl.transport.zip /private/external/path/publisher-key.pem
```

Distribute the printed public-key fingerprint through the agreed independent channel. The transport does not contain a private key or an embedded signature. Use only the approved publisher key and independently trusted fingerprint. Do not generate a replacement key as part of routine release preparation.

## Историческая проверка 0.2.6-pl14

- Регрессионный тест резолвера: 24/24 PASS, PHP 8.2, Windows.
- Проверка состояния плагина: PASS.
- Проверка результата установки: 7/7 PASS.
- Проверка обязательных assets: PASS.
- Build safety и installer policy: полная проверка ожидается на Debian.
- Нативные install, upgrade, uninstall и reinstall: обязательны на MODX 2 и MODX 3.
- Проверить совпадение версии пакета, CMP и ключей CSS/JS.
- Проверить сохранение конфигурационных таблиц и их содержимого при reinstall.
