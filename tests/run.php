<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

use Kazio\SmsSender\HttpSMS;
use Kazio\SmsSender\Interfaces\FakeIo;
use Kazio\SmsSender\Interfaces\SmsHttp;
use Kazio\SmsSender\Interfaces\SmsSerial;
use Kazio\SmsSender\Interfaces\SmsSerialIO;
use Kazio\SmsSender\Main\Sms;
use Kazio\SmsSender\Main\SmsException;
use Kazio\SmsSender\Main\SmsDummy;
use Kazio\SmsSender\Main\SmsMessage;
use Kazio\SmsSender\Main\SmsPduConverter;
use Kazio\SmsSender\Main\SmsPduMaker;
use Kazio\SmsSender\TTySMS;

foreach (['O_RDWR' => 2, 'O_NOCTTY' => 256, 'O_NONBLOCK' => 2048] as $constant => $value) {
    if (!defined($constant)) {
        define($constant, $value);
    }
}

require __DIR__ . '/FakeIo.php';
spl_autoload_register(function (string $class) {
    $prefix = 'Kazio\\SmsSender\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
});

set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

function same($expected, $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function fails(int $code, callable $call): void
{
    try {
        $call();
    } catch (SmsException $error) {
        same($code, $error->getCode());
        return;
    }
    throw new RuntimeException('Expected SmsException ' . $code);
}

$cases = [];
$cases['PDU with default and explicit SMSC, odd-length numbers and UCS-2'] = function () {
    $params = ['number' => '+1 23', 'text' => 'Ą'];
    $expected = ['length' => 12, 'content' => '001100039121F30008FF020104'];
    same($expected, (new TTySMS($params))->generateSmsPdu());
    same($expected, (new HttpSMS($params))->generateSmsPdu());
    same(['length' => 12, 'content' => '039154F61100039121F30008FF020104'],
        (new TTySMS($params + ['smsc' => '+456']))->generateSmsPdu());
    same('001100038121F30008FF020104', (new TTySMS(['number' => '123', 'text' => 'Ą']))->generateSmsPdu()['content']);
};

$cases['GSM-7 packs septets and counts extension escapes'] = function () {
    $converter = new SmsPduConverter();
    same('E8329BFD06', $converter->encodeGSM7Bit('hello'));
    same('1B0A', $converter->encodeGSM7Bit('^'));
    same('00', $converter->encodeGSM7Bit('@'));
    same('10', $converter->encodeGSM7Bit('Δ'));
    $maker = new SmsPduMaker();
    $message = (new SmsMessage(7))->setReceiver('+123')->setText(str_repeat('^', 80));
    $pdu = $maker->generatePDU($message)['content'];
    same('A0', substr($pdu, 20, 2));
    same(140, strlen(substr($pdu, 22)) / 2);
    $message->setText(str_repeat('^', 81));
    fails(SmsException::INVALID_ARGUMENT, fn () => $maker->generatePDU($message));
};

$cases['TS 23.038 packing, decoding, and legacy converter entry points'] = function () {
    $converter = new SmsPduConverter();
    same([7, 8, 16], SmsPduConverter::getValidEncodings());
    same('41E19058341E1B', $converter->encodeGSM7Bit('ABCDEFG'));
    same('ABCDEFG', $converter->decodeGSM7Bit('41E19058341E1B'));
    same('BCDEFGH', $converter->decodeGSM7Bit('41E19058341E91', 1));
    same('^', $converter->decodeGSM7Bit('1B0A'));
    same('àΔ€', $converter->decodeGSM7Bit($converter->encodeGSM7Bit('àΔ€')));
    same('010400A3', $converter->encodeUCS2('Ą£'));
    same('Ą£', $converter->decodeUCS2('010400A3'));
    same("\x00\xFF", $converter->decode8Bit('00FF'));
    same('21F3', $converter->semiOctetToString('123F'));
    same('21F3', $converter->semiOctetToString('123'));

    $message = (new SmsMessage(bitsize: 7))->setReceiver('+123')->setText('ABCDEFG')
        ->setValidity(null)->setReceiptRequest(true)->setClass(1)->setTOA(SmsMessage::TP_TOA_NATIONAL);
    $pdu = (new SmsPduMaker())->setMessage($message)->generatePDU($message);
    same(['length' => 16, 'content' => '00210003A121F300110741E19058341E01'], $pdu);
};

$cases['Message metadata and both concatenation header formats'] = function () {
    $message = new SmsMessage();
    same(255, $message->getValidity());
    same(null, $message->getReceiver());
    same($message, $message->setText('A')->setSMSC(null)->setSender('TEST')->setTimestamp('2024-01-02T03:04:05Z'));
    same('TEST', $message->getSender());
    same('2024-01-02', $message->getTimestamp(format: 'Y-m-d'));
    same('A', (string) $message);
    same(true, $message->isValid());
    same(false, $message->setUserDataHeader('050003AA0201')->isValid());

    // The historical type name can still be supplied by an integrating application.
    class_alias(SmsMessage::class, 'Kazio\SmsSender\Main\Message');
    $message->addText((new SmsMessage())->setUserDataHeader('050003AA0202')->setText('B'));
    same(true, $message->isValid());
    same('AB', (string) $message);

    $wide = (new SmsMessage())->setUserDataHeader('06080412340201')->setText('A');
    same(false, $wide->isValid());
    $wide->addText((new SmsMessage())->setUserDataHeader('06080412340202')->setText('B'));
    same(true, $wide->isValid());
    same(false, (new SmsMessage())->setUserDataHeader('0608041234')->isValid());
};

$cases['Rejects invalid fields and oversized PDU instead of truncating'] = function () {
    $valid = ['number' => '+123', 'text' => 'test'];
    foreach ([
        ['number' => ''],
        ['number' => '+01'],
        ['number' => "12\r\n34"],
        ['number' => '1e5'],
        ['smsc' => '+123ABC'],
        ['text' => ''],
        ['text' => "\xff"],
        ['sender' => 'TEST'],
    ] as $invalid) {
        fails(SmsException::INVALID_ARGUMENT, fn () => new TTySMS($invalid + $valid));
    }
    foreach ([str_repeat('Ą', 71), "test\u{1F642}"] as $text) {
        fails(SmsException::INVALID_ARGUMENT, fn () => (new TTySMS(['text' => $text] + $valid))->generateSmsPdu());
    }
    $pdu = (new TTySMS(['text' => str_repeat('Ą', 70)] + $valid))->generateSmsPdu()['content'];
    same('8C', substr($pdu, 20, 2));
    $message = (new SmsMessage())->setReceiver('+123')->setText('test')->setSender('TEST');
    fails(SmsException::INVALID_ARGUMENT, fn () => (new SmsPduMaker())->generatePDU($message));
};

$cases['Serial configuration validates arguments and uses a command array'] = function () {
    $serial = new SmsSerial();
    $before = count(FakeIo::$commands);
    fails(SmsException::INVALID_ARGUMENT, fn () => $serial->deviceSet('/dev/ttyFake;invalid'));
    fails(SmsException::INVALID_ARGUMENT, fn () => $serial->deviceSet('/dev/../tmp/tty'));
    fails(SmsException::INVALID_ARGUMENT, fn () => $serial->confBaudRate('115200;invalid'));
    fails(SmsException::INVALID_ARGUMENT, fn () => $serial->setSetserialFlag('uart;invalid'));
    same($before, count(FakeIo::$commands));

    same(true, $serial->deviceSet('/dev/serial/by-id/fake'));
    same(true, $serial->confBaudRate('19200'));
    same(['stty', '-F', '/dev/serial/by-id/fake', '19200'], end(FakeIo::$commands));
    same(true, $serial->confStopBits(2));
    same(true, $serial->confParity('none'));

    $dio = new SmsSerialIO('/dev/ttyFake');
    $opened = FakeIo::$opened;
    same(true, $dio->set_options(['baud' => '38400', 'parity' => 2]));
    same(38400, $dio->get_options()['baud']);
    same(8, $dio->get_options()['bits']);
    fails(SmsException::INVALID_ARGUMENT, fn () => $dio->set_options(['baud' => 12345]));
    same($opened, FakeIo::$opened);
    same(true, $dio->deviceOpen());
    same(['/dev/ttyFake', O_RDWR | O_NOCTTY | O_NONBLOCK], end(FakeIo::$commands));
    same(38400, end(FakeIo::$configurations)['baud']);
    same(0, end(FakeIo::$configurations)['is_canonical']);
    same(true, $dio->deviceClose());
    same(true, $dio->deviceClose());
    try {
        FakeIo::$failConfiguration = true;
        fails(SmsException::TRANSPORT, fn () => $dio->deviceOpen());
        same(FakeIo::$opened, FakeIo::$closed);
    } finally {
        FakeIo::$failConfiguration = false;
    }
    FakeIo::$deviceType = 0100000;
    try {
        fails(SmsException::TRANSPORT, fn () => $serial->deviceOpen());
        fails(SmsException::TRANSPORT, fn () => $dio->deviceOpen());
        same(FakeIo::$opened, FakeIo::$closed);
    } finally {
        FakeIo::$deviceType = 0020000;
    }
    same(true, $dio->deviceOpen());
    $dio->deviceClose();
};

$cases['TTY facade applies serial options to an actual send call through fake I/O'] = function () {
    FakeIo::$chunks = ["OK\r\n", "OK\r\n", '> ', "+CMGS: 7\r\nOK\r\n"];
    $tty = new TTySMS([
        'serial' => '/dev/ttyOther', 'baud' => '57600', 'bits' => 7, 'stop' => 2,
        'flow_control' => 1, 'number' => '+123', 'text' => 'test',
    ]);
    same('SMS Sent', $tty->sendTTyPduSms());
    same(['/dev/ttyOther', O_RDWR | O_NOCTTY | O_NONBLOCK], end(FakeIo::$commands));
    same(['baud' => 57600, 'bits' => 7, 'stop' => 2, 'parity' => 0, 'flow_control' => 1, 'is_canonical' => 0],
        end(FakeIo::$configurations));
    same(FakeIo::$opened, FakeIo::$closed);
};

$cases['TCP transport validates endpoints and preserves adapter contract'] = function () {
    $tcp = new SmsHttp();
    fails(SmsException::INVALID_ARGUMENT, fn () => $tcp->deviceOpen());
    fails(SmsException::INVALID_ARGUMENT, fn () => $tcp->confHost('udp://localhost'));
    fails(SmsException::INVALID_ARGUMENT, fn () => $tcp->confPort('65536'));
    $tcp->confHost('localhost');
    $tcp->confPort('1234');

    same(true, $tcp->deviceOpen());
    same(['tcp://localhost:1234', 10.0, STREAM_CLIENT_CONNECT], end(FakeIo::$commands));
    same(true, $tcp->deviceClose());
    same(true, $tcp->deviceClose());
    fails(SmsException::TRANSPORT, fn () => $tcp->readPort());
};

$cases['All adapters send text and PDU, handle fragmented responses and reopen'] = function () {
    $stream = new SmsSerial();
    $stream->deviceSet('/dev/ttyFake');
    $pdu = (new TTySMS(['number' => '+123', 'text' => 'OK']))->generateSmsPdu();

    foreach ([$stream, new SmsSerialIO('/dev/ttyFake'), new SmsHttp('localhost', '1234')] as $transport) {
        $transport->setTimeout(0.06);
        $sms = Sms::factory($transport);
        FakeIo::$writes = '';
        FakeIo::$chunks = ["ATE0\r\nO", "K\r", "\nOK\r\n", "RING\r\n>", " ", "+CM", "GS: 1\r\n", "OK\r\n"];
        same(true, $sms->sendSMS('+123', 'OK'));
        same("ATE0\rAT+CMGF=1\rAT+CMGS=\"+123\"\rOK\x1A", FakeIo::$writes);
        same(FakeIo::$opened, FakeIo::$closed);

        FakeIo::$writes = '';
        FakeIo::$chunks = ['> ', "OK\r\n", "OK\r\n", "OK\r\n", '> ', "+CMGS: 2\r\n", "OK\r\n"];
        same(true, $sms->sendSmsPdu($pdu));
        same("ATE0\r\x1BATE0\rAT+CMGF=0\rAT+CMGS={$pdu['length']}\r{$pdu['content']}\x1A", FakeIo::$writes);
        same(FakeIo::$opened, FakeIo::$closed);

        FakeIo::$chunks = ["OK\r\n", "OK\r\n", "> ", "+CMS ER", "ROR: 500\r\n"];
        fails(SmsException::MODEM_ERROR, fn () => $sms->sendSmsPdu($pdu));
        same(FakeIo::$opened, FakeIo::$closed);
        FakeIo::$chunks = ["OK\r\n", "OK\r\n", "> ", "+CMGS: 2\r\n"];
        fails(SmsException::TIMEOUT, fn () => $sms->sendSmsPdu($pdu));
        same(FakeIo::$opened, FakeIo::$closed);
        FakeIo::$chunks = ["OK\r\n", "OK\r\n", "> ", "OK\r\n"];
        fails(SmsException::PROTOCOL, fn () => $sms->sendSmsPdu($pdu));
        same(FakeIo::$opened, FakeIo::$closed);

        try {
            FakeIo::$failWrite = true;
            fails(SmsException::TRANSPORT, fn () => $sms->deleteSms(1));
            same(FakeIo::$opened, FakeIo::$closed);
        } finally {
            FakeIo::$failWrite = false;
        }
    }
};

$cases['Validates AT arguments before opening, handles PIN and inbox'] = function () {
    $sms = Sms::factory(new SmsSerialIO('/dev/ttyFake'));
    $opened = FakeIo::$opened;
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->sendSMS('123"', 'test'));
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->sendSMS('+123', "TEST\x1A"));
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->sendSmsPdu(['length' => 1, 'content' => '0001']));
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->sendSmsPdu(['length' => 1, 'content' => "00\r\n"]));
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->deleteSms("0\rAT"));
    fails(SmsException::INVALID_ARGUMENT, fn () => $sms->readInbox('"'));
    fails(Sms::EXCEPTION_PIN_ERROR, fn () => $sms->insertPin("0012\r"));
    same($opened, FakeIo::$opened);

    FakeIo::$chunks = ["+CPIN: SIM PIN\r\n", "OK\r\n"];
    fails(Sms::EXCEPTION_NO_PIN, fn () => $sms->insertPin(null));
    same(false, $sms->isPinOk());
    fails(Sms::EXCEPTION_NO_PIN, fn () => $sms->sendSMS('+123', 'test'));
    same(FakeIo::$opened, FakeIo::$closed);

    FakeIo::$chunks = ["+CPIN: SIM PIN\r\nOK\r\n", "+CME ERROR: 16\r\n"];
    fails(Sms::EXCEPTION_PIN_ERROR, fn () => $sms->insertPin('0012'));
    same(false, $sms->isPinOk());
    same(FakeIo::$opened, FakeIo::$closed);

    FakeIo::$writes = '';
    FakeIo::$chunks = ["+CPIN: SIM PIN\r\nOK\r\n", "OK\r\n"];
    same($sms, $sms->insertPin('0012'));
    same(true, $sms->isPinOk());
    same("AT+CPIN?\rAT+CPIN=0012\r", FakeIo::$writes);
    FakeIo::$chunks = ["OK\r\n", "+CMGL: 1,\"REC READ\",\"+123\",,\"24/01/01,00:00:00+00\"\r", "\nOK\r\n", "OK\r\n"];
    same([['id' => ' 1', 'tlfn' => '+123', 'msg' => 'OK', 'date' => '"24/01/01', 'hour' => '00:00:00+00"']], $sms->readInbox());
    same(FakeIo::$opened, FakeIo::$closed);
};

$cases['Custom transport is closed after failures without masking the original error'] = function () {
    $transport = new class extends SmsDummy {
        public int $closeCalls = 0;
        public bool $failOpen = false;

        public function deviceOpen()
        {
            return !$this->failOpen;
        }

        public function readPort()
        {
            throw new SmsException('Read timed out', SmsException::TIMEOUT);
        }

        public function deviceClose()
        {
            $this->closeCalls++;
            return false;
        }
    };
    $sms = Sms::factory($transport);
    fails(SmsException::TIMEOUT, fn () => $sms->deleteSms(1));
    same(1, $transport->closeCalls);
    $transport->failOpen = true;
    fails(SmsException::TRANSPORT, fn () => $sms->deleteSms(1));
    same(2, $transport->closeCalls);
};

$failed = 0;
foreach ($cases as $name => $case) {
    try {
        $case();
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "FAIL {$name}: {$error->getMessage()} in {$error->getFile()}:{$error->getLine()}\n");
    }
}
printf("%d/%d cases passed\n", count($cases) - $failed, count($cases));
exit($failed === 0 ? 0 : 1);
