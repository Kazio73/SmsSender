# SmsSender 1.0 Usage Manual

## Install and choose a transport

```bash
composer require kazio/smssender:^1.0
composer check-platform-reqs
```

The application runtime needs PHP 8.1 or later with `mbstring` and `dio` enabled. Install Direct IO through your distribution or `pecl install dio`, and enable it for the PHP runtime you use. If the application runs in a worker or web server, check its PHP configuration separately from the CLI.

| Entry point | Use | Success result |
| --- | --- | --- |
| `TTySMS` | Send a single UCS-2 PDU over a Linux serial port through `SmsSerialIO` | `sendTTyPduSms()` returns `'SMS Sent'` |
| `HttpSMS` | Send a single UCS-2 PDU over a raw TCP serial bridge | `sendHttpPduSms()` returns `true` |
| `SmsMessage` and `SmsPduMaker` | Build an SMS-SUBMIT PDU without opening a connection | `generatePDU()` returns a hexadecimal `content` string and a TPDU `length` in octets |
| `Sms::factory($transport)` | Use `SmsSerial`, `SmsSerialIO`, `SmsHttp`, or a custom `SmsInterface` adapter for direct AT operations | `sendSmsPdu()`, `sendSMS()`, and `deleteSms()` return `true` after modem acceptance |

For a local modem, select the AT control port and ensure the runtime user can read and write it. Set the line parameters to values supported by the modem and the driver. If several jobs share a modem or TCP bridge, serialize their operations in the application.

## Send PDU over a serial port

The examples in the sending sections transmit a real SMS when run against a configured modem. Supply the intended recipient and message in `$number` and `$text`. Load the Composer autoloader before using any example. Use [the offline example](../README.md#generate-a-pdu-without-a-modem) to test PDU generation on its own.

```php
use Kazio\SmsSender\TTySMS;

$request = new TTySMS([
    'serial' => $portAt,
    'baud' => 115200,
    'bits' => 8,
    'stop' => 1,
    'parity' => 0,
    'flow_control' => 0,
    'number' => $number,
    'text' => $text,
    'smsc' => $operatorSmsc ?? null,
    'pin' => $simPin ?? null,
]);

$result = $request->sendTTyPduSms();
```

`TTySMS` defaults to `/dev/ttyUSB0`, 115200 baud, eight data bits, one stop bit, no parity, and no hardware flow control. For `parity`, use `0` for none, `1` for odd, or `2` for even. For `flow_control`, use `0` for none or `1` for RTS/CTS. Numeric options also accept strings containing digits. Configure the adapter before opening the device.

To inspect the encoded message first, call `$request->generateSmsPdu()`. This operation does not open or write to the serial port.

## Send PDU over TCP

`HttpSMS` talks to a serial-to-Ethernet bridge that carries raw AT commands over TCP. Set `$bridgeHost` to the bridge hostname or IPv4 address and `$bridgePort` to the configured port. Use a trusted network.

```php
use Kazio\SmsSender\HttpSMS;

$request = new HttpSMS([
    'host' => $bridgeHost,
    'port' => $bridgePort,
    'number' => $number,
    'text' => $text,
    'smsc' => $operatorSmsc ?? null,
    'pin' => $simPin ?? null,
]);

$accepted = $request->sendHttpPduSms();
```

## Addresses, SMSC, and encoding

A telephone address can contain up to 15 digits, an optional leading `+`, and ASCII spaces. SmsSender removes the spaces. For international recipients, include `+` and the country code. An address without `+` uses the unknown type-of-address value unless explicitly overridden.

Use your operator's SMSC address if you need to override the modem setting. Omitting `smsc` or using `null` or an empty string produces the `00` SMSC prefix, which selects the SMSC configured on the modem. Query it with `AT+CSCA?`. The `length` returned by the generator excludes the SMSC prefix and counts the octets passed as the length to `AT+CMGS`. [ETSI TS 127 005, sections 3.5.1 and 4.3](https://www.etsi.org/deliver/etsi_ts/127000_127099/127005/19.00.00_60/ts_127005v190000p.pdf)

The `TTySMS` and `HttpSMS` facades accept UTF-8 input and encode it as UCS-2. A single message can contain up to 70 characters from the Basic Multilingual Plane (BMP). Invalid UTF-8, characters outside the BMP, and messages beyond the limit raise an exception.

To use GSM-7, construct a `SmsMessage` with the GSM-7 encoding identifier. The limit is 160 septets, with extension characters such as `^` and `€` consuming two septets each.

```php
use Kazio\SmsSender\Main\SmsMessage;
use Kazio\SmsSender\Main\SmsPduConverter;
use Kazio\SmsSender\Main\SmsPduMaker;

$message = (new SmsMessage(SmsPduConverter::ENCODING_GSM_7BIT))
    ->setReceiver($number)
    ->setSMSC($operatorSmsc ?? null)
    ->setText($text);

$pdu = (new SmsPduMaker())->generatePDU($message);
```

Use `setClass()`, `setValidity()`, `setTOA()`, and `setReceiptRequest()` to set the corresponding TPDU fields. The generator produces one SMS-SUBMIT at a time. This release provides no multipart submission or delivery-report reader.

### Sender ID

SMS-SUBMIT contains a destination address (TP-DA). The originating address (TP-OA) is part of the SMS-DELIVER that the network sends to the recipient. Changing the SMSC does not set a sender ID. `SmsMessage::setSender()` stores metadata, and the outgoing PDU generator rejects a configured sender. Older revisions ignored that field during PDU generation. [ETSI TS 123 040, sections 9.2.2.1–2](https://www.etsi.org/deliver/etsi_ts/123000_123099/123040/16.00.00_60/ts_123040v160000p.pdf)

Sending under an organization name requires a service that explicitly supports alphanumeric sender IDs. The carrier, route, and provider registration rules determine whether the recipient sees that name. [Twilio's SMS guidelines for Poland](https://www.twilio.com/en-us/guidelines/pl/sms)

## Direct modem operations

Use `SmsSerial` for PHP stream I/O on Linux. It requires GNU `stty` and `proc_open`. The legacy `setSetserialFlag()` method also requires the `setserial` utility.

```php
use Kazio\SmsSender\Interfaces\SmsSerial;
use Kazio\SmsSender\Main\Sms;

$transport = new SmsSerial();
$transport->deviceSet($portAt);
$transport->confBaudRate(115200);
$transport->confCharacterLength(8);
$transport->confStopBits(1);
$transport->confParity('none');
$transport->confFlowControl('none');
$transport->setTimeout(60.0);

$sms = Sms::factory($transport);
if (isset($simPin)) {
    $sms->insertPin($simPin);
}

$accepted = $sms->sendSmsPdu($pdu);
```

You can use `new SmsSerialIO($portAt)` in place of `SmsSerial`. Configure it with `set_options(['baud' => 115200, 'flow_control' => 0])` before passing it to the factory. For a TCP bridge, use `new SmsHttp($bridgeHost, $bridgePort)`. The adapters default to 60 seconds for writing or reading an AT response. `setTimeout()` accepts a positive number of seconds. The TCP connection has a separate 10-second connect timeout.

### Text mode

Once `$sms` is configured, use `$sms->sendSMS($number, $text)` to send in text mode. Supply ASCII characters from GSM-7 and stay within 160 septets. The modem's terminal character set (`AT+CSCS`) must match the supplied input. In PDU mode, the PDU specifies the encoding.

For both sending modes, the library turns off command echo with `ATE0` and selects the mode with `AT+CMGF`. A successful send requires a `+CMGS` message reference followed by `OK`. This confirms modem acceptance. Verify receipt on the destination phone separately.

### SIM PIN and modem storage

`insertPin()` queries `AT+CPIN?` and returns the `Sms` instance after the modem reports readiness or accepts the supplied PIN. Pass a PIN as a string of 4–8 digits to preserve leading zeroes. Call `insertPin(null)` to check the SIM without providing a PIN. It raises an exception if the modem requires one. `isPinOk()` reports the cached state and assumes readiness until the library learns otherwise. After unlocking a SIM, allow the modem to register on the network before sending.

`deleteSms($id)` returns `true` when the modem accepts the storage index. `readInbox()` returns text-mode `CMGL` records with fields `id`, `tlfn`, `msg`, `date`, and `hour`. It accepts `ALL`, `REC UNREAD`, `REC READ`, `STO UNSENT`, or `STO SENT`. A multiline body can be ambiguous if an additional line matches an AT terminal status or a `+CMGL` header.

### Custom adapters

Implement the five methods in `SmsInterface`. Return `[$status, $lines]` from `readPort()`, with the terminal result, `>`, or `TIMEOUT` in `$status` and intermediate data such as `+CPIN:` or `+CMGS:` in `$lines`. `sendMessage()` must write the entire request and can return a byte count. Make `deviceClose()` safe for an unopened connection because the session can call it after an unsuccessful open. `SmsDummy` always returns `OK`. To test submission, use a fake that also emits the prompt and the message reference.

## Handle failures

Library operations and transport configuration report failures through `Kazio\SmsSender\Main\SmsException`. Use `getCode()` for application decisions and `getMessage()` for diagnostics.

| Code | Meaning |
| --- | --- |
| `Sms::EXCEPTION_PIN_ERROR` | The PIN was invalid or rejected, or the SIM requires a different unlock procedure |
| `Sms::EXCEPTION_NO_PIN` | The modem requires a PIN |
| `Sms::EXCEPTION_SERVICE_NOT_IMPLEMENTED` | The adapter does not implement `SmsInterface` |
| `SmsException::INVALID_ARGUMENT` | Invalid input or unsupported encoding |
| `SmsException::TRANSPORT` | Open, configuration, or I/O failure |
| `SmsException::TIMEOUT` | The write or response deadline expired |
| `SmsException::MODEM_ERROR` | The modem reported `ERROR`, `NO CARRIER`, `+CME ERROR`, or `+CMS ERROR` |
| `SmsException::PROTOCOL` | The modem reply did not match the current protocol step |

```php
use Kazio\SmsSender\Main\SmsException;

try {
    $accepted = $sms->sendSmsPdu($pdu);
} catch (SmsException $error) {
    $logger->error($error->getMessage(), ['code' => $error->getCode()]);
    throw $error;
}
```

Correct invalid data before retrying. For PIN failures, check the SIM status and configured PIN before another attempt. The SIM can block after repeated wrong PINs. If a timeout or I/O failure occurs after the library submits the payload with Ctrl-Z, the modem may already have accepted the message. A connection close failure can occur after acceptance too. Verify the send status before retrying to avoid duplicate SMS messages.

## Migrate from a development branch

- Catch `SmsException` where code previously checked for `false`, `'Sent Error'`, a generator error string, or output printed by a facade. Review conditions around transport configuration as well. Method names, success values, and the PDU array format are preserved.
- Supply full international recipients with `+` and a country code. Configure an explicit SMSC if the application needs a value different from the modem's setting. If the workflow sends several independent SMS messages, split oversized content before calling the library.
- Set the actual serial path and line settings for `TTySMS`, or the actual host and port for `HttpSMS`. Remove outgoing sender metadata and use application configuration for the PIN.
- When using `SmsSerialIO` directly, call `deviceOpen()` before writing or reading and `deviceClose()` when finished. `readPort()` returns the status and response lines. Update custom fakes to handle `ATE0`, `+CMGS`, and the final `OK`. `SmsSerial` accepts open modes based on `r`. The legacy `$type` argument to `sendSMS()` accepts `'text'`. Use `sendSmsPdu()` for PDU submission.
- Use `Sms::readInbox()` and `Sms::deleteSms()` for modem storage. The legacy `SmsMessage` methods that depend on the `Modem` model are outside the supported interface of this package.

## Test a modem in WSL

First run the [automated tests](../README.md#tests).

1. Run `usbipd list` in Windows. If the modem is not shared, run `usbipd bind --busid <BUSID>` from an elevated PowerShell. Attach it with `usbipd attach --wsl --busid <BUSID>`. In WSL, check `lsusb` and `ls -l /dev/serial/by-id/ /dev/ttyUSB* /dev/ttyACM*`. If the modem exposes multiple interfaces, identify the AT control port from its documentation. [Microsoft's WSL USB guide](https://learn.microsoft.com/en-us/windows/wsl/connect-usb)
2. As the application user, run `id`, `test -c "$PORT" && test -r "$PORT" && test -w "$PORT"`, and `stty -F "$PORT" -a`. If the device node is missing, check that the driver is attached and the runtime can see the device. If access fails, check the device's owning group and permission rules.
3. With exclusive access to the port, use a serial terminal to send `AT`, `AT+CPIN?`, `AT+CREG?` or `AT+CEREG?`, and `AT+CSCA?`. Check the status, SIM readiness, network registration, and SMSC. Close the terminal before using the library.
4. Choose a recipient and run one of the sending examples with local configuration. Compare modem acceptance with actual delivery, text encoding, and the sender shown on the phone. Check that the next operation can reopen the port.
