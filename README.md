# SmsSender

SmsSender is a PHP library for sending single-part SMS messages through an AT modem in PDU or text mode. It supports Linux serial devices and serial bridges that expose a raw TCP connection.

## Installation

```bash
composer require kazio/smssender:^1.0
composer check-platform-reqs
```

The package requires PHP 8.1 or later with `mbstring` and Direct IO (`dio`) enabled in the PHP runtime that runs the application. The stream-based `SmsSerial` adapter also requires Linux, GNU `stty` on `PATH`, and `proc_open`. [PHP Direct IO](https://www.php.net/manual/en/book.dio.php) · [PECL dio](https://pecl.php.net/package/dio)

## Generate a PDU without a modem

Run this script from a Composer project with SmsSender installed. The short address is sample data for offline use.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Kazio\SmsSender\Main\SmsMessage;
use Kazio\SmsSender\Main\SmsPduMaker;

$message = (new SmsMessage())
    ->setReceiver('123')
    ->setText('Hello from SmsSender');

$pdu = (new SmsPduMaker())->generatePDU($message);
printf("TPDU length: %d octets\nPDU: %s\n", $pdu['length'], $pdu['content']);
```

The [usage manual](docs/MANUAL.md) covers serial and TCP setup, PDU and text-mode sending, error handling, migration from development branches, and a manual modem test in WSL.

## Tests

From the repository root, run `php tests/run.php` or `composer test` with `mbstring` enabled. The suite uses fake serial, Direct IO, and TCP calls. It runs without a modem or the Direct IO extension.

## License

SmsSender is licensed under GNU GPL v2.0 (`GPL-2.0-only`). `SmsSerialIO` incorporates code by Matt Layher under MIT. [GPL v2.0](LICENSE) · [MIT notice](LICENSES/MIT-mdlayher-serial.txt) · [Credits and third-party notices](NOTICE.md)
