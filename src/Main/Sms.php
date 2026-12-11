<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

use Kazio\SmsSender\Interfaces\SmsInterface;

/** AT operations from 3GPP TS 27.005 and TS 27.007 over an SmsInterface. */
class Sms
{
    const EXCEPTION_PIN_ERROR = 1;
    const EXCEPTION_NO_PIN = 2;
    const EXCEPTION_SERVICE_NOT_IMPLEMENTED = 3;

    const ALL = 'ALL';
    const UNREAD = 'REC UNREAD';

    protected $_pinOK = true;
    protected $openAT = false;

    private SmsInterface $transport;
    private bool $debug;

    /** Bind the modem operations to a transport and select status logging. */
    protected function __construct($serial, $debug = false)
    {
        $this->transport = $serial;
        $this->debug = $debug === true;
    }

    /** Validate the adapter and configure its terminal results. */
    public static function factory($serial, $debug = false)
    {
        if (!$serial instanceof SmsInterface) {
            throw new SmsException('Expected an SmsInterface transport', self::EXCEPTION_SERVICE_NOT_IMPLEMENTED);
        }
        $serial->setValidOutputs(['OK', 'ERROR', '>']);
        return new self($serial, $debug);
    }

    /** Set the session indicator exposed to subclasses. */
    public function setOpenAT($openAT)
    {
        $this->openAT = $openAT;
    }

    /** Return the cached SIM readiness state. */
    public function isPinOk()
    {
        return $this->_pinOK;
    }

    /** Validate a recipient and text, then submit one text-mode SMS. */
    public function sendSMS($tlfn, $text, $type = 'text')
    {
        if ($type !== 'text') {
            throw new SmsException('Use sendSmsPdu() to submit PDU data', SmsException::INVALID_ARGUMENT);
        }
        $recipient = SmsMessage::normalizeNumber($tlfn);
        if (!is_string($text) || preg_match('/\A[\x20-\x7e\r\n\f]{1,160}\z/', $text) !== 1) {
            throw new SmsException('Expected one ASCII text-mode SMS', SmsException::INVALID_ARGUMENT);
        }
        $alphabet = new SmsPduConverter();
        if ($alphabet->countGsmSeptets($text) > SmsMessage::MAX_CHAR_7BIT) {
            throw new SmsException('Text-mode SMS exceeds 160 GSM-7 septets', SmsException::INVALID_ARGUMENT);
        }
        return $this->send(1, sprintf('"%s"', $recipient), $text);
    }

    /** Validate and transmit one complete SMS-SUBMIT PDU. */
    public function sendSmsPdu(array $params)
    {
        [$pdu, $tpduOctets] = $this->parseSubmit($params);
        return $this->send(0, (string) $tpduOctets, $pdu);
    }

    /** Check the SMSC prefix, TPDU size, and SMS-SUBMIT message type. */
    private function parseSubmit(array $params): array
    {
        $pdu = $params['content'] ?? null;
        $declared = $params['length'] ?? null;
        if (!is_string($pdu) || !preg_match('/\A(?:[\da-f]{2}){2,176}\z/i', $pdu)
            || !(is_int($declared) || (is_string($declared) && preg_match('/\A\d{1,3}\z/', $declared)))) {
            throw new SmsException('Expected hex PDU and TPDU length', SmsException::INVALID_ARGUMENT);
        }

        $bytes = hex2bin($pdu);
        $startOfTpdu = 1 + ord($bytes[0]);
        $tpduOctets = strlen($bytes) - $startOfTpdu;
        if ($tpduOctets !== (int) $declared || $tpduOctets < 8 || $tpduOctets > 164
            || $startOfTpdu > 13 || (ord($bytes[$startOfTpdu]) & 0x03) !== 0x01) {
            throw new SmsException('Invalid SMS-SUBMIT PDU or TPDU length', SmsException::INVALID_ARGUMENT);
        }
        return [strtoupper($pdu), $tpduOctets];
    }

    /** Select the modem mode and require both a CMGS reference and final OK. */
    private function send(int $mode, string $cmgsArgument, string $payload): bool
    {
        $this->checkPinState();

        return $this->session(function () use ($mode, $cmgsArgument, $payload) {
            [$result] = $this->exchange("ATE0\r");
            if ($result === '>') {
                $this->exchange("\x1B", 'OK', 'cancel pending SMS');
                $this->exchange("ATE0\r", 'OK', 'disable echo');
            } else {
                $this->requireResult($result, 'OK', 'disable echo');
            }
            $this->exchange(sprintf("AT+CMGF=%d\r", $mode), 'OK', 'CMGF');

            $this->beginMessage($cmgsArgument);
            [, $lines] = $this->exchange($payload . "\x1A", 'OK', 'CMGS submission');
            foreach ($lines as $responseLine) {
                if (preg_match('/^\+CMGS:\s*\d+(?:\s*,.*)?$/', trim($responseLine))) {
                    return true;
                }
            }
            throw new SmsException('Missing CMGS reference after submission', SmsException::PROTOCOL);
        });
    }

    /** Wait for the CMGS editor prompt and cancel a potentially late prompt after failure. */
    private function beginMessage(string $argument): void
    {
        try {
            $this->exchange(sprintf("AT+CMGS=%s\r", $argument), '>', 'CMGS prompt');
        } catch (SmsException $failure) {
            if ($failure->getCode() === SmsException::TIMEOUT || $failure->getCode() === SmsException::PROTOCOL) {
                // A prompt arriving after the timeout may still have opened the modem's editor.
                try {
                    $this->transport->sendMessage("\x1B");
                } catch (\Throwable) {
                    // Report the prompt failure.
                }
            }
            throw $failure;
        }
    }

    /** Query SIM state and submit the PIN only when requested. */
    public function insertPin($pin)
    {
        $pinProvided = $pin !== null && $pin !== '';
        if ($pinProvided && (!(is_int($pin) || is_string($pin)) || !preg_match('/\A\d{4,8}\z/', (string) $pin))) {
            throw new SmsException('PIN must contain 4 to 8 digits', self::EXCEPTION_PIN_ERROR);
        }

        $this->_pinOK = false;
        return $this->session(function () use ($pin, $pinProvided) {
            [, $lines] = $this->exchange("AT+CPIN?\r", 'OK', 'CPIN query');
            $states = [];
            foreach ($lines as $line) {
                if (preg_match('/^\+CPIN:\s*(.+)$/i', trim($line), $match)) {
                    $states[] = strtoupper($match[1]);
                }
            }

            if (!in_array('READY', $states, true)) {
                if (!in_array('SIM PIN', $states, true)) {
                    throw new SmsException('Unexpected SIM state from CPIN', self::EXCEPTION_PIN_ERROR);
                }
                if (!$pinProvided) {
                    throw new SmsException('SIM PIN is required', self::EXCEPTION_NO_PIN);
                }
                $this->unlock((string) $pin);
            }
            $this->_pinOK = true;
            return $this;
        });
    }

    /** Send the PIN and translate a modem rejection into a PIN error. */
    private function unlock(string $pin): void
    {
        try {
            $this->exchange(sprintf("AT+CPIN=%s\r", $pin), 'OK', 'PIN submission');
        } catch (SmsException $failure) {
            if (in_array($failure->getCode(), [self::EXCEPTION_NO_PIN, SmsException::MODEM_ERROR], true)) {
                throw new SmsException('Modem rejected the SIM PIN', self::EXCEPTION_PIN_ERROR, $failure);
            }
            throw $failure;
        }
    }

    /** Reject operations while the cached SIM state requires a PIN. */
    private function checkPinState(): void
    {
        if (!$this->isPinOk()) {
            throw new SmsException('SIM PIN is required', self::EXCEPTION_NO_PIN);
        }
    }

    /** Delete the message at the supplied modem storage index. */
    public function deleteSms($id)
    {
        if (!(is_int($id) || (is_string($id) && preg_match('/\A\d{1,10}\z/', $id)))
            || $id < 0 || $id > 2147483647) {
            throw new SmsException('Invalid SMS index', SmsException::INVALID_ARGUMENT);
        }

        return $this->session(function () use ($id) {
            $this->exchange(sprintf("AT+CMGD=%s\r", $id), 'OK', 'CMGD');
            return true;
        });
    }

    /** List stored messages in the requested text-mode status. */
    public function readInbox($mode = self::ALL)
    {
        if (!in_array($mode, [self::ALL, self::UNREAD, 'REC READ', 'STO UNSENT', 'STO SENT'], true)) {
            throw new SmsException('Invalid inbox mode', SmsException::INVALID_ARGUMENT);
        }
        $this->checkPinState();

        return $this->session(function () use ($mode) {
            $this->exchange("AT+CMGF=1\r", 'OK', 'CMGF');
            [, $lines] = $this->exchange(sprintf("AT+CMGL=\"%s\"\r", $mode), 'OK', 'CMGL');
            return $this->parseMessageList($lines);
        });
    }

    /** Convert CMGL headers and bodies into records with the legacy timestamp shape. */
    private function parseMessageList(array $lines): array
    {
        $result = [];
        $cursor = 0;
        $count = count($lines);
        while ($cursor < $count) {
            $header = trim($lines[$cursor++]);
            if (!str_starts_with($header, '+CMGL:')) {
                continue;
            }

            $fields = str_getcsv(trim(substr($header, strlen('+CMGL:'))), ',', '"', '');
            if (count($fields) < 3 || !preg_match('/^\d+$/D', $fields[0])) {
                throw new SmsException('Invalid CMGL header', SmsException::PROTOCOL);
            }
            if ($cursor === $count) {
                throw new SmsException('Missing CMGL message body', SmsException::PROTOCOL);
            }

            // TS 27.005 puts the body immediately after the header.
            $body = [rtrim($lines[$cursor++], "\r\n")];
            while ($cursor < $count && !str_starts_with(ltrim($lines[$cursor]), '+CMGL:')) {
                $line = rtrim($lines[$cursor++], "\r\n");
                if ($cursor !== $count || strtoupper(trim($line)) !== 'OK') {
                    $body[] = $line;
                }
            }

            $timestamp = explode(',', $fields[4] ?? '', 2);
            $result[] = [
                'id' => ' ' . $fields[0],
                'tlfn' => $fields[2],
                'msg' => implode("\n", $body),
                'date' => $timestamp[0] === '' ? '' : '"' . $timestamp[0],
                'hour' => isset($timestamp[1]) ? $timestamp[1] . '"' : '',
            ];
        }
        return $result;
    }

    /** Run one operation with the transport open and preserve the primary failure during cleanup. */
    private function session(callable $transaction)
    {
        $operationFailed = false;
        try {
            if ($this->transport->deviceOpen() === false) {
                throw new SmsException('Unable to open the transport', SmsException::TRANSPORT);
            }
            $this->setOpenAT(true);
            return $transaction();
        } catch (\Throwable $failure) {
            $operationFailed = true;
            if ($failure instanceof SmsException) {
                throw $failure;
            }
            throw new SmsException('Transport operation failed', SmsException::TRANSPORT, $failure);
        } finally {
            $this->setOpenAT(false);
            try {
                if ($this->transport->deviceClose() === false) {
                    throw new SmsException('Transport rejected close', SmsException::TRANSPORT);
                }
            } catch (\Throwable $closeFailure) {
                if (!$operationFailed) {
                    throw new SmsException('Unable to close the transport', SmsException::TRANSPORT, $closeFailure);
                }
            }
        }
    }

    /** Write an AT request, normalize its response, and optionally require a terminal result. */
    private function exchange(string $request, ?string $expected = null, string $stage = ''): array
    {
        $count = $this->transport->sendMessage($request);
        if ($count === false || (is_int($count) && $count !== strlen($request))) {
            throw new SmsException('Transport did not write the entire command', SmsException::TRANSPORT);
        }

        $reply = $this->transport->readPort();
        [$result, $lines] = is_array($reply) ? array_pad(array_values($reply), 2, null) : [$reply, []];
        $lines ??= [];
        if (!is_string($result) || !is_array($lines)) {
            throw new SmsException('Invalid transport response', SmsException::PROTOCOL);
        }
        $result = strtoupper(trim($result));
        if (str_starts_with($result, '> ')) {
            $result = '>';
        }

        if ($this->debug) {
            $summary = in_array($result, ['OK', 'ERROR', 'NO CARRIER', '>', 'TIMEOUT'], true) ? $result : 'other';
            echo "AT response: {$summary}\n";
        }

        if ($expected !== null) {
            $this->requireResult($result, $expected, $stage);
        }
        return [$result, $lines];
    }

    /** Classify timeouts, modem errors, and unexpected protocol results. */
    private function requireResult(string $result, string $expected, string $stage): void
    {
        if ($result === $expected) {
            return;
        }

        $failure = SmsException::PROTOCOL;
        $reason = 'Unexpected modem response';
        if ($result === 'TIMEOUT') {
            $failure = SmsException::TIMEOUT;
            $reason = 'Modem timeout';
        } elseif (preg_match('/^\+(CME|CMS) ERROR\s*(?::\s*(.*))?$/', $result, $match)) {
            $detail = $match[2] ?? '';
            $pinRequired = $match[1] === 'CME' ? '11' : '311';
            if ($detail === $pinRequired || $detail === 'SIM PIN REQUIRED') {
                $this->_pinOK = false;
                throw new SmsException('SIM PIN is required', self::EXCEPTION_NO_PIN);
            }
            $failure = SmsException::MODEM_ERROR;
            $reason = preg_match('/^\d+$/D', $detail) ? "Modem returned +{$match[1]} ERROR: {$detail}" : 'Modem rejected operation';
        } elseif ($result === 'ERROR' || $result === 'NO CARRIER') {
            $failure = SmsException::MODEM_ERROR;
            $reason = 'Modem rejected operation';
        }
        throw new SmsException("{$reason} during {$stage}", $failure);
    }
}
