<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

class SmsPduMaker
{
    protected $message;

    /** Store a message for subclasses using the legacy setter. */
    public function setMessage(SmsMessage $message)
    {
        $this->message = $message;
        return $this;
    }

    /** Build a complete SMS-SUBMIT PDU and report the TPDU octet count. */
    public function generatePDU(SmsMessage $message)
    {
        if (!in_array($message->getSender(), [null, ''], true)) {
            throw new SmsException('Sender ID is unavailable in SMS-SUBMIT', SmsException::INVALID_ARGUMENT);
        }

        $converter = new SmsPduConverter();
        [$dcs, $dataLength, $data] = $this->encodeUserData($message, $converter);
        $validity = $message->getValidity();
        $validityOctet = '';
        if ($validity !== null) {
            if ((!is_int($validity) && !is_string($validity))
                || !preg_match('/\A[0-9]{1,3}\z/', (string) $validity) || (int) $validity > 255) {
                throw new SmsException('Invalid relative TP validity period', SmsException::INVALID_ARGUMENT);
            }
            $validityOctet = chr((int) $validity);
        }

        // 3GPP TS 23.040 §9.2.2.2: MTI=01, relative VPF=10, SRR in bit 5.
        $flags = 0x01;
        if ($validityOctet !== '') {
            $flags |= 0x10;
        }
        if ($message->getReceiptRequest()) {
            $flags |= 0x20;
        }

        $recipient = SmsMessage::normalizeNumber($message->getReceiver());
        [$digits, $destination] = $this->address($recipient, $message->getTOA(), $converter);
        $tpdu = pack('CCC', $flags, 0, $digits) . $destination . pack('CC', 0, $dcs)
            . $validityOctet . chr($dataLength) . $data;

        // TS 27.005 counts octets following the service-centre prefix for +CMGS.
        $serviceCentre = $message->getSMSC();
        $prefix = '';
        if ($serviceCentre !== null && $serviceCentre !== '') {
            [, $prefix] = $this->address(SmsMessage::normalizeNumber($serviceCentre),
                SmsMessage::TP_TOA_AUTOMATIC, $converter);
        }

        return [
            'length' => strlen($tpdu),
            'content' => strtoupper(bin2hex(chr(strlen($prefix)) . $prefix . $tpdu)),
        ];
    }

    /** Encode a destination or SMSC address into a type octet and swapped digit pairs. */
    private function address(string $number, $toa, SmsPduConverter $converter): array
    {
        $digits = ltrim($number, '+');
        $type = match (true) {
            $toa == SmsMessage::TP_TOA_INTERNATIONAL => SmsMessage::TP_TOA_INTERNATIONAL,
            $toa == SmsMessage::TP_TOA_NATIONAL => SmsMessage::TP_TOA_NATIONAL,
            $toa == SmsMessage::TP_TOA_UNKNOWN => SmsMessage::TP_TOA_UNKNOWN,
            $number[0] === '+' => SmsMessage::TP_TOA_INTERNATIONAL,
            default => SmsMessage::TP_TOA_UNKNOWN,
        };

        $encodedDigits = $converter->semiOctetToString($digits);
        return [strlen($digits), chr($type) . hex2bin($encodedDigits)];
    }

    /** Select TP-DCS, encode a single message, and calculate the TP-UDL. */
    private function encodeUserData(SmsMessage $message, SmsPduConverter $converter): array
    {
        $text = (string) $message;
        if ($text === '' || !mb_check_encoding($text, 'UTF-8')) {
            throw new SmsException('Expected non-empty UTF-8 message text', SmsException::INVALID_ARGUMENT);
        }

        $class = $message->getClass();
        $dcs = 0;
        if ($class !== null) {
            if (!in_array($class, [0, 1, 2, 3, '0', '1', '2', '3'], true)) {
                throw new SmsException('Invalid TP message class', SmsException::INVALID_ARGUMENT);
            }
            $dcs = 0x10 | (int) $class;
        }

        if ($message->getBitsize() == SmsPduConverter::ENCODING_GSM_7BIT) {
            $length = $converter->countGsmSeptets($text);
            if ($length > SmsMessage::MAX_CHAR_7BIT) {
                throw new SmsException('Message exceeds 160 GSM-7 septets', SmsException::INVALID_ARGUMENT);
            }
            $bytes = hex2bin($converter->encodeGSM7Bit($text));
            if ($length % 8 === 7) {
                // SMS uses zero padding (TS 23.038 §6.1.2.1). The public
                // converter retains CR padding for callers decoding bare septets.
                $tail = strlen($bytes) - 1;
                $bytes[$tail] = chr(ord($bytes[$tail]) & 1);
            }
            return [$dcs, $length, $bytes];
        }
        if ($message->getBitsize() != SmsPduConverter::ENCODING_UCS2) {
            throw new SmsException('Unsupported SMS encoding', SmsException::INVALID_ARGUMENT);
        }
        if (mb_strlen($text, 'UTF-8') > SmsMessage::MAX_CHAR_UCS2 || preg_match('/[\x{10000}-\x{10FFFF}]/u', $text)) {
            throw new SmsException('UCS-2 requires up to 70 BMP characters', SmsException::INVALID_ARGUMENT);
        }
        $bytes = hex2bin($converter->encodeUCS2($text));
        return [$dcs | 0x08, strlen($bytes), $bytes];
    }
}
