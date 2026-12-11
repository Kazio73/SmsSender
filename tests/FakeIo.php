<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Interfaces;

// Namespace-local replacements isolate device and TCP calls from the host.
final class FakeIo
{
    public static array $commands = [];
    public static array $configurations = [];
    public static array $chunks = [];
    public static string $writes = '';
    public static int $opened = 0;
    public static int $closed = 0;
    public static bool $failConfiguration = false;
    public static bool $failWrite = false;
    public static int $deviceType = 0020000;

    public static function open()
    {
        self::$opened++;
        return \fopen('php://temp', 'r+');
    }

    public static function close($handle): bool
    {
        self::$closed++;
        return \fclose($handle);
    }
}

function function_exists($name)
{
    return $name === 'dio_tcsetattr' || \function_exists($name);
}

function proc_open($command, $descriptors, &$pipes)
{
    FakeIo::$commands[] = $command;
    return \fopen('php://temp', 'r+');
}

function proc_close($handle)
{
    \fclose($handle);
    return 0;
}

function filetype($path)
{
    return 'char';
}

function fopen($path, $mode)
{
    return FakeIo::open();
}

function stream_socket_client($endpoint, &$errno, &$error, $timeout, $flags)
{
    FakeIo::$commands[] = [$endpoint, $timeout, $flags];
    return FakeIo::open();
}

function fclose($handle)
{
    return FakeIo::close($handle);
}

function fstat($handle)
{
    return ['mode' => FakeIo::$deviceType];
}

function fread($handle, $length)
{
    return array_shift(FakeIo::$chunks) ?? '';
}

function fwrite($handle, $data)
{
    if (FakeIo::$failWrite) {
        return false;
    }
    $part = substr($data, 0, 3);
    FakeIo::$writes .= $part;
    return strlen($part);
}

function dio_open($path, $flags)
{
    FakeIo::$commands[] = [$path, $flags];
    return FakeIo::open();
}

function dio_stat($handle)
{
    return fstat($handle);
}

function dio_tcsetattr($handle, $options)
{
    FakeIo::$configurations[] = $options;
    return !FakeIo::$failConfiguration;
}

function dio_read($handle, $length)
{
    return fread($handle, $length);
}

function dio_write($handle, $data)
{
    return FakeIo::$failWrite ? -1 : fwrite($handle, $data);
}

function dio_close($handle)
{
    FakeIo::close($handle);
}
