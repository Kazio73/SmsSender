<?php

/*
 * SPDX-FileCopyrightText: 2013 Matt Layher
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only AND MIT
 *
 * Adapted from mdlayher/serial; last changed in this release on 2026-12-11.
 * The upstream code retains its MIT notice in LICENSES/MIT-mdlayher-serial.txt.
 * See LICENSE and NOTICE.md for the terms of distribution of this package.
 */

namespace Kazio\SmsSender\Interfaces;

// Original serial.php by Matt Layher, 2013-03-13.
// Direct IO transport for RS232. The 2013-03-14 revision included
// bug fixes and optimizations.

use Kazio\SmsSender\Main\SmsException;
use Kazio\SmsSender\Traits\Traits\ReadsAtResponses;

class SmsSerialIO implements SmsInterface
{
    use ReadsAtResponses;

    const DEFAULT_LENGTH = 1024;
    const DEFAULT_WAIT = 200000;

    const DEFAULT_BAUD = 9600;
    const DEFAULT_BITS = 8;
    const DEFAULT_STOP = 1;
    const DEFAULT_PARITY = 0;

    const O_RDWR = 2;
    const O_NOCTTY = 256;
    const O_NONBLOCK = 2048;

    private const OPTIONS = [
        'baud' => [50, 75, 110, 134, 150, 200, 300, 600, 1200, 1800, 2400, 4800, 9600, 19200, 38400, 57600, 115200],
        'bits' => [5, 6, 7, 8],
        'stop' => [1, 2],
        'parity' => [0, 1, 2],
        'flow_control' => [0, 1],
    ];

    private $device;
    private $serial;
    private array $options = [
        'baud' => self::DEFAULT_BAUD,
        'bits' => self::DEFAULT_BITS,
        'stop' => self::DEFAULT_STOP,
        'parity' => self::DEFAULT_PARITY,
        'flow_control' => 0,
    ];

    /** Validate the device and legacy flags without opening a descriptor. */
    public function __construct($device, $flags = 02)
    {
        if (!is_int($flags) || ($flags & ~(self::O_RDWR | self::O_NOCTTY | self::O_NONBLOCK)) !== 0
            || ($flags & self::O_RDWR) !== self::O_RDWR) {
            throw new SmsException('Invalid Direct IO open flags', SmsException::INVALID_ARGUMENT);
        }
        $this->set_device($device);
    }

    /** Release the Direct IO descriptor if it is still open. */
    public function __destruct()
    {
        $this->deviceClose();
    }

    /** Return the selected device path. */
    public function get_device()
    {
        return $this->device;
    }

    /** Change the device path while the descriptor is closed. */
    public function set_device($device)
    {
        if ($this->serial !== null) {
            throw new SmsException('Close the serial port before changing it', SmsException::TRANSPORT);
        }
        $this->device = SmsSerial::validateDevicePath($device);
        return true;
    }

    /** Return the effective terminal attributes. */
    public function get_options()
    {
        return $this->options;
    }

    /** Validate option names and normalize supported numeric values. */
    public static function validateOptions($options): array
    {
        if (!is_array($options)) {
            throw new SmsException('Expected serial options array', SmsException::INVALID_ARGUMENT);
        }
        foreach ($options as $key => $value) {
            if (is_string($value) && preg_match('/\A[0-9]{1,6}\z/', $value)) {
                $value = (int) $value;
            }
            if (!isset(self::OPTIONS[$key]) || !in_array($value, self::OPTIONS[$key], true)) {
                throw new SmsException('Invalid serial option: ' . $key, SmsException::INVALID_ARGUMENT);
            }
            $options[$key] = $value;
        }
        return $options;
    }

    /** Merge options and apply them if the descriptor is open. */
    public function set_options($options)
    {
        $options = array_replace($this->options, self::validateOptions($options));
        if ($this->serial !== null) {
            try {
                $this->configure($options);
            } catch (SmsException $error) {
                $this->deviceClose();
                throw $error;
            }
        }
        $this->options = $options;
        return true;
    }

    /** Open a nonblocking character descriptor and configure the terminal. */
    public function deviceOpen()
    {
        if ($this->serial !== null) {
            return true;
        }
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('dio_tcsetattr')) {
            throw new SmsException('SmsSerialIO requires Linux and PHP ext-dio', SmsException::TRANSPORT);
        }
        clearstatcache(true, $this->device);
        if (@filetype(realpath($this->device) ?: $this->device) !== 'char') {
            throw new SmsException('Serial path must refer to a character device', SmsException::TRANSPORT);
        }

        $serial = @dio_open($this->device, O_RDWR | O_NOCTTY | O_NONBLOCK);
        if (!is_resource($serial)) {
            throw new SmsException('Unable to open the serial device through Direct IO', SmsException::TRANSPORT);
        }

        $this->serial = $serial;
        try {
            $stat = @dio_stat($serial);
            if ((($stat['mode'] ?? 0) & 0170000) !== 0020000) {
                throw new SmsException('Opened path is not a character device', SmsException::TRANSPORT);
            }
            $this->configure($this->options);
        } catch (SmsException $error) {
            $this->deviceClose();
            throw $error;
        }
        return true;
    }

    /** Close the Direct IO descriptor and reset pending input. */
    public function deviceClose()
    {
        if ($this->serial !== null) {
            $serial = $this->serial;
            $this->serial = null;
            $this->resetAtResponse();
            dio_close($serial);
        }
        return true;
    }

    /** Read an AT response in chunks up to the requested size. */
    public function readPort($length = self::DEFAULT_LENGTH)
    {
        $this->requireOpen();
        if (!is_int($length) || $length < 1 || $length > 65536) {
            throw new SmsException('Invalid Direct IO read length', SmsException::INVALID_ARGUMENT);
        }
        return $this->readAtResponse(fn () => @dio_read($this->serial, $length));
    }

    /** Write all bytes and wait for the requested interval. The legacy length argument is retained. */
    public function sendMessage($data, $length = self::DEFAULT_LENGTH, $wait = self::DEFAULT_WAIT)
    {
        $this->requireOpen();
        $this->writeAll($data, fn ($chunk) => @dio_write($this->serial, $chunk));
        if ($wait > 0) {
            usleep($wait);
        }
        return strlen($data);
    }

    /** Apply Direct IO terminal attributes in noncanonical mode. */
    private function configure(array $options): void
    {
        try {
            $configured = @dio_tcsetattr($this->serial, $options + ['is_canonical' => 0]);
        } catch (\ValueError $error) {
            throw new SmsException('Direct IO rejected the serial configuration', SmsException::TRANSPORT, $error);
        }
        if (!$configured) {
            throw new SmsException('Direct IO could not apply the serial configuration', SmsException::TRANSPORT);
        }
    }

    /** Guard I/O against an unopened descriptor. */
    private function requireOpen(): void
    {
        if ($this->serial === null) {
            throw new SmsException('Serial device is closed', SmsException::TRANSPORT);
        }
    }
}
