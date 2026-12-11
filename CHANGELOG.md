# Changelog

## 1.0.1 (2026-12-11)

- Replaced the Polish documentation with English versions of the README, usage manual, audit, changelog, and third-party notices.
- Expanded the usage manual with serial and TCP examples, an offline PDU example in the README, error handling, migration, and a WSL modem test procedure. [Usage manual](docs/MANUAL.md)

## 1.0.0 (2026-12-11)

First stable release. The changes below are relative to `dev-1.1-prod`. [Packagist](https://packagist.org/packages/kazio/smssender) · [Semantic Versioning](https://semver.org/spec/v2.0.0.html)

- Added public configuration for serial ports, line settings, TCP bridges, and SMSC addresses. Omit the SMSC to use the modem setting.
- Corrected single-part UCS-2 and GSM-7 PDU encoding and validated message length, address types, and sender metadata.
- Unified error reporting with exceptions and improved AT argument validation, fragmented response handling, I/O timeouts, and transport cleanup.
- Added automated tests with fake adapters, migration instructions, and method documentation. [Usage manual](docs/MANUAL.md)

The release uses GPL v2 (`GPL-2.0-only`) and retains the MIT notice for Matt Layher's code in `SmsSerialIO`. [Credits and third-party notices](NOTICE.md)
