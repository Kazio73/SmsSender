<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Traits\Traits;

use Kazio\SmsSender\Main\SmsException;

trait ReadsAtResponses
{
    private array $validOutputs = ['OK', 'ERROR', '>'];
    private float $timeout = 60.0;
    private string $pendingResponse = '';
    private bool $pendingLf = false;

    /** Clear input retained from an earlier connection. */
    private function resetAtResponse(): void
    {
        $this->pendingResponse = '';
        $this->pendingLf = false;
    }

    /** Set a positive read and write deadline for each exchange. */
    public function setTimeout(float $seconds): void
    {
        if (!is_finite($seconds) || $seconds <= 0) {
            throw new SmsException('Timeout must be finite and positive', SmsException::INVALID_ARGUMENT);
        }
        $this->timeout = $seconds;
    }

    /** Normalize terminal tokens for case-insensitive comparison. */
    public function setValidOutputs($validOutputs)
    {
        $this->validOutputs = array_map(fn ($value) => strtoupper(trim($value)), $validOutputs);
    }

    /** Read fragmented AT input until a final result, prompt, or timeout. */
    private function readAtResponse(callable $read): array
    {
        $deadline = hrtime(true) + $this->timeout * 1e9;
        $lines = [];
        $received = strlen($this->pendingResponse);
        $inboxBody = false;

        do {
            while ($this->pendingResponse !== '') {
                if (!$inboxBody && preg_match('/\A[ \t]*>[ \t]*/', $this->pendingResponse, $prompt)) {
                    $this->pendingResponse = substr($this->pendingResponse, strlen($prompt[0]));
                    return ['>', $lines];
                }
                if (!preg_match('/\A([^\r\n]*)(\r\n|\r|\n)/', $this->pendingResponse, $match)) {
                    break;
                }

                $this->pendingResponse = substr($this->pendingResponse, strlen($match[0]));
                $this->pendingLf = $match[2] === "\r" && $this->pendingResponse === '';
                $line = trim($match[1]);
                if ($inboxBody) {
                    $lines[] = $match[1];
                    $inboxBody = false;
                    continue;
                }
                if ($line === '') {
                    continue;
                }

                $lines[] = $match[1];
                $inboxBody = str_starts_with($line, '+CMGL:');
                $status = strtoupper($line);
                if (preg_match('/\A\+(?:CMS|CME) ERROR(?:\s*:|\z)/', $status)
                    || in_array($status, ['ERROR', 'OK', 'NO CARRIER'], true)
                    || in_array($status, $this->validOutputs, true)) {
                    return [$status, $lines];
                }
            }

            $chunk = $read();
            if ($chunk === false) {
                throw new SmsException('Unable to read modem response', SmsException::TRANSPORT);
            }
            if ($chunk === null || $chunk === '') {
                usleep(10000);
            } else {
                $received += strlen($chunk);
                if ($received > 262144) {
                    throw new SmsException('Modem response exceeds 256 KiB', SmsException::PROTOCOL);
                }
                if ($this->pendingLf && str_starts_with($chunk, "\n")) {
                    $chunk = substr($chunk, 1);
                }
                $this->pendingLf = false;
                $this->pendingResponse .= $chunk;
            }
        } while (hrtime(true) < $deadline);

        $this->resetAtResponse();
        return ['TIMEOUT', $lines];
    }

    /** Retry partial writes until every byte is sent or the deadline expires. */
    private function writeAll(string $data, callable $write): void
    {
        $deadline = hrtime(true) + $this->timeout * 1e9;
        while ($data !== '') {
            if (hrtime(true) >= $deadline) {
                throw new SmsException('Timeout writing to modem', SmsException::TIMEOUT);
            }
            $written = $write($data);
            if ($written === false || $written < 0) {
                throw new SmsException('Unable to write to modem', SmsException::TRANSPORT);
            }
            if ($written === 0) {
                usleep(10000);
            } else {
                $data = substr($data, $written);
            }
        }
    }
}
