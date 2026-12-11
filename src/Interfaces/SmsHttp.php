<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Interfaces;

use Kazio\SmsSender\Main\SmsException;
use Kazio\SmsSender\Traits\Traits\ReadsAtResponses;

/** AT bytes over a raw TCP connection to a serial bridge. */
class SmsHttp implements SmsInterface
{
    use ReadsAtResponses;

    private ?string $host = null;
    private ?int $port = null;
    private $connection = null;

    /** Record an optional TCP endpoint for the serial bridge. */
    public function __construct($host = null, $port = null)
    {
        if ($host !== null) {
            $this->confHost($host);
        }
        if ($port !== null) {
            $this->confPort($port);
        }
    }

    /** Validate and set the raw TCP hostname or IPv4 address. */
    public function confHost($host)
    {
        if (!(is_string($host) && preg_match('/\A[a-z0-9][a-z0-9.-]{0,252}\z/i', $host))) {
            throw new SmsException('Expected a TCP hostname or IPv4 address', SmsException::INVALID_ARGUMENT);
        }
        $this->host = $host;
    }

    /** Validate and set the TCP port number. */
    public function confPort($port)
    {
        $numeric = is_int($port) || (is_string($port) && preg_match('/^\d{1,5}$/D', $port));
        if (!$numeric || $port < 1 || $port > 65535) {
            throw new SmsException('Invalid TCP port', SmsException::INVALID_ARGUMENT);
        }
        $this->port = (int) $port;
    }

    /** Connect to the configured endpoint and set nonblocking I/O. */
    public function deviceOpen()
    {
        if (is_resource($this->connection)) {
            return true;
        }
        if ($this->host === null || $this->port === null) {
            throw new SmsException('Configure the TCP host and port first', SmsException::INVALID_ARGUMENT);
        }

        $endpoint = sprintf('tcp://%s:%d', $this->host, $this->port);
        $connection = @stream_socket_client($endpoint, $errorCode, $errorMessage, 10.0, STREAM_CLIENT_CONNECT);
        if ($connection === false) {
            throw new SmsException('Unable to connect to the TCP bridge', SmsException::TRANSPORT);
        }
        if (stream_set_blocking($connection, false)) {
            $this->connection = $connection;
            return true;
        }
        fclose($connection);
        throw new SmsException('Unable to set nonblocking TCP I/O', SmsException::TRANSPORT);
    }

    /** Close the connection and discard buffered response data. */
    public function deviceClose()
    {
        $connection = $this->connection;
        $this->connection = null;
        $this->resetAtResponse();
        if (!is_resource($connection) || fclose($connection)) {
            return true;
        }
        throw new SmsException('Unable to close the TCP connection', SmsException::TRANSPORT);
    }

    /** Read a complete AT response and report a disconnected peer. */
    public function readPort()
    {
        $connection = $this->socket();
        return $this->readAtResponse(static function () use ($connection) {
            $chunk = @fread($connection, 1024);
            if ($chunk === '' && feof($connection)) {
                return false;
            }
            return $chunk;
        });
    }

    /** Write all request bytes to the serial bridge. */
    public function sendMessage($msg)
    {
        $connection = $this->socket();
        $this->writeAll($msg, static fn ($remaining) => @fwrite($connection, $remaining));
    }

    /** Return an active socket or report that the transport is closed. */
    private function socket()
    {
        if (is_resource($this->connection)) {
            return $this->connection;
        }
        throw new SmsException('TCP socket is closed', SmsException::TRANSPORT);
    }
}
