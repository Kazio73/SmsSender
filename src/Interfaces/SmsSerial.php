<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Interfaces;

use Kazio\SmsSender\Main\SmsException;
use Kazio\SmsSender\Traits\Traits\ReadsAtResponses;

/** Linux tty stream with line discipline configured by GNU stty. */
class SmsSerial implements SmsInterface
{
    use ReadsAtResponses;

    const SERIAL_DEVICE_NOTSET = 0;
    const SERIAL_DEVICE_SET = 1;
    const SERIAL_DEVICE_OPENED = 2;

    private ?string $path = null;
    private $stream = null;

    /** Check the Linux stream transport prerequisites. */
    public function __construct()
    {
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('proc_open') || self::run(['stty', '--version']) !== 0) {
            throw new SmsException('SmsSerial requires Linux, GNU stty and proc_open', SmsException::TRANSPORT);
        }
    }

    /** Accept absolute device paths under /dev without traversal components. */
    public static function validateDevicePath($device): string
    {
        if (!is_string($device) || !preg_match('~\A/dev/[0-9A-Za-z._+:/-]+\z~', $device)
            || array_intersect(['.', '..'], explode('/', $device))) {
            throw new SmsException('Expected an absolute device path under /dev', SmsException::INVALID_ARGUMENT);
        }
        return $device;
    }

    /** Select a character device and establish its raw line discipline. */
    public function deviceSet($device)
    {
        if (is_string($device) && preg_match('/^COM([1-9][0-9]{0,3}):?$/iD', $device, $parts)) {
            $device = sprintf('/dev/ttyS%d', (int) $parts[1] - 1);
        }

        $path = self::validateDevicePath($device);
        if (is_resource($this->stream)) {
            throw new SmsException('Close the serial device before selecting another port', SmsException::TRANSPORT);
        }
        clearstatcache(true, $path);
        if (@filetype(realpath($path) ?: $path) !== 'char') {
            throw new SmsException('Serial path must refer to a character device', SmsException::TRANSPORT);
        }

        self::applySettings($path, ['raw', '-echo', 'clocal']);
        $this->path = $path;
        return true;
    }

    /** Open the selected character device as a nonblocking PHP stream. */
    public function deviceOpen($mode = 'r+b')
    {
        if (is_resource($this->stream)) {
            return true;
        }
        if ($this->path === null) {
            throw new SmsException('Select a serial device first', SmsException::TRANSPORT);
        }
        if (!in_array($mode, ['r', 'rb', 'r+', 'r+b', 'rb+'], true)) {
            throw new SmsException('Invalid serial stream mode', SmsException::INVALID_ARGUMENT);
        }

        $candidate = @fopen($this->path, $mode);
        if (!is_resource($candidate)) {
            throw new SmsException('Unable to open the serial device', SmsException::TRANSPORT);
        }

        $attributes = fstat($candidate);
        $type = ($attributes['mode'] ?? 0) & 0170000;
        if ($type === 0020000 && stream_set_blocking($candidate, false)) {
            $this->stream = $candidate;
            return true;
        }
        fclose($candidate);
        throw new SmsException('Expected a nonblocking character device', SmsException::TRANSPORT);
    }

    /** Close the serial stream and reset the response buffer. */
    public function deviceClose()
    {
        $current = $this->stream;
        $this->stream = null;
        $this->resetAtResponse();
        if (is_resource($current) && !fclose($current)) {
            throw new SmsException('Unable to close the serial device', SmsException::TRANSPORT);
        }
        return true;
    }

    /** Apply the selected line speed using stty. */
    public function confBaudRate($rate)
    {
        return $this->changeSettings((string) SmsSerialIO::validateOptions(['baud' => $rate])['baud']);
    }

    /** Apply the selected number of data bits. */
    public function confCharacterLength($int)
    {
        return $this->changeSettings('cs' . SmsSerialIO::validateOptions(['bits' => $int])['bits']);
    }

    /** Apply one or two stop bits. */
    public function confStopBits($length)
    {
        $stop = SmsSerialIO::validateOptions(['stop' => $length])['stop'];
        return $this->changeSettings($stop === 2 ? 'cstopb' : '-cstopb');
    }

    /** Apply the requested parity mode. */
    public function confParity($parity)
    {
        $flags = match ($parity) {
            'none' => ['-parenb'],
            'odd' => ['parenb', 'parodd'],
            'even' => ['parenb', '-parodd'],
            default => throw new SmsException('Invalid parity mode', SmsException::INVALID_ARGUMENT),
        };
        return $this->changeSettings(...$flags);
    }

    /** Configure hardware or software flow control. */
    public function confFlowControl($mode)
    {
        $flags = match ($mode) {
            'none' => ['-crtscts', '-ixon', '-ixoff'],
            'rts/cts' => ['crtscts', '-ixon', '-ixoff'],
            'xon/xoff' => ['-crtscts', 'ixon', 'ixoff'],
            default => throw new SmsException('Invalid flow control mode', SmsException::INVALID_ARGUMENT),
        };
        return $this->changeSettings('clocal', ...$flags);
    }

    /** Apply a validated legacy setserial argument to an open device. */
    public function setSetserialFlag($param, $arg = '')
    {
        if (!(is_string($param) && preg_match('/^\^?[a-z][a-z0-9_]*$/iD', $param))
            || !((is_string($arg) || is_int($arg)) && preg_match('/^[a-z0-9_]*$/iD', (string) $arg))) {
            throw new SmsException('Invalid setserial argument', SmsException::INVALID_ARGUMENT);
        }
        $this->stream();
        $arguments = $arg === '' ? [$param] : [$param, (string) $arg];
        if (self::run(['setserial', $this->path, ...$arguments]) !== 0) {
            throw new SmsException('setserial failed', SmsException::TRANSPORT);
        }
        return true;
    }

    /** Parse a response from the serial stream. */
    public function readPort()
    {
        $stream = $this->stream();
        return $this->readAtResponse(static fn () => @fread($stream, 1024));
    }

    /** Write the full command and honour the caller-supplied reply delay. */
    public function sendMessage($str, $waitForReply = 0.1)
    {
        $stream = $this->stream();
        $this->writeAll($str, static fn ($remaining) => @fwrite($stream, $remaining));
        $delay = (int) ($waitForReply * 1000000);
        if ($delay > 0) {
            usleep($delay);
        }
    }

    /** Return the open serial stream. */
    private function stream()
    {
        if (!is_resource($this->stream)) {
            throw new SmsException('Serial device is closed', SmsException::TRANSPORT);
        }
        return $this->stream;
    }

    /** Apply serial settings to the selected device while it is closed. */
    private function changeSettings(string ...$settings): bool
    {
        if ($this->path === null || is_resource($this->stream)) {
            throw new SmsException('Configuration requires a selected and closed device', SmsException::TRANSPORT);
        }
        self::applySettings($this->path, $settings);
        return true;
    }

    /** Apply an explicit argument list using stty. */
    private static function applySettings(string $path, array $settings): void
    {
        if (self::run(['stty', '-F', $path, ...$settings]) !== 0) {
            throw new SmsException('stty could not apply the serial configuration', SmsException::TRANSPORT);
        }
    }

    /** Run a system tool without a shell and return its exit status. */
    private static function run(array $argv): int
    {
        $redirect = [
            ['file', '/dev/null', 'r'],
            ['file', '/dev/null', 'w'],
            ['file', '/dev/null', 'w'],
        ];
        $child = @proc_open($argv, $redirect, $pipes);
        return $child === false ? -1 : proc_close($child);
    }
}
