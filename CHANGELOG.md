# Zmiany

## 1.0.0 (2026-12-11)

Pierwsze stabilne wydanie według SemVer. Zmiany względem `dev-1.1-prod` opisano poniżej. [Pakiet w Packagist](https://packagist.org/packages/kazio/smssender), [SemVer](https://semver.org/spec/v2.0.0.html).

- Konfiguracja portu, parametrów łącza, konwertera TCP i SMSC w API. Pominięty SMSC wskazuje konfigurację modemu.
- Poprawne budowanie pojedynczych PDU z tekstem UCS-2 lub GSM-7, z kontrolą długości, typów adresów i niedozwolonego nadawcy w SMS-SUBMIT.
- Wspólny kontrakt wyjątków, walidacja parametrów AT, obsługa fragmentowanych odpowiedzi, nowe limity I/O i zwolnienie transportu po błędzie.
- Automatyczne testy z atrapami i instrukcja migracji w [manualu](README.md).

- [Manual integratora](docs/MANUAL.md) i opis odpowiedzialności metod w źródłach.

Wydanie jest dostępne na warunkach GPL v2 (`GPL-2.0-only`). Kod Matt Layhera w `SmsSerialIO` zachowuje notę MIT. [Autorzy, źródła i licencje](NOTICE.md)
