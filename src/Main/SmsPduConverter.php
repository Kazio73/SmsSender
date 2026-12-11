<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

class SmsPduConverter
{
    const ENCODING_GSM_7BIT = 7;
    const ENCODING_8BIT = 8;
    const ENCODING_UCS2 = 16;

    private const ESCAPE = 0x1B;
    private const CARRIAGE_RETURN = 0x0D;

    // TS 23.038 §6.2.1, in ascending septet order.
    private const ALPHABET =
        "@£\$¥èéùìòÇ\nØø\rÅå"
        . "Δ_ΦΓΛΩΠΨΣΘΞ\x1BÆæßÉ"
        . " !\"#¤%&'()*+,-./"
        . '0123456789:;<=>?'
        . '¡ABCDEFGHIJKLMNO'
        . 'PQRSTUVWXYZÄÖÑÜ§'
        . '¿abcdefghijklmno'
        . 'pqrstuvwxyzäöñüà';

    protected static $sevenbitdefault;
    protected static $sevenbitextended = [
        "\f" => 0x0A,
        '^' => 0x14,
        '{' => 0x28,
        '}' => 0x29,
        "\\" => 0x2F,
        '[' => 0x3C,
        '~' => 0x3D,
        ']' => 0x3E,
        '|' => 0x40,
        '€' => 0x65,
    ];

    /** List the encoding identifiers exposed by the legacy converter. */
    public static function getValidEncodings()
    {
        return [self::ENCODING_GSM_7BIT, self::ENCODING_8BIT, self::ENCODING_UCS2];
    }

    /** Load the default GSM-7 alphabet as an indexed character table. */
    private static function alphabet(): array
    {
        return static::$sevenbitdefault ??= mb_str_split(self::ALPHABET, 1, 'UTF-8');
    }

    /** Return the default GSM-7 code or zero for an unknown character. */
    public function getSevenBitCode($char)
    {
        return (int) array_search($char, self::alphabet(), true);
    }

    /** Return the extension table code or zero when absent. */
    public function getSevenBitExtendedCode($char)
    {
        return static::$sevenbitextended[$char] ?? 0;
    }

    /** Decode an extension code, falling back to a replacement character. */
    public function getSevenBitExtendedChar($code)
    {
        $symbol = array_search($code, static::$sevenbitextended);
        return $symbol === false ? '☹' : $symbol;
    }

    /** Check whether the entire UTF-8 string fits the GSM-7 alphabets. */
    public static function isGSM7Bit($message)
    {
        if (!mb_check_encoding($message, 'UTF-8')) {
            return false;
        }
        $alphabet = self::alphabet();
        foreach (mb_str_split($message, 1, 'UTF-8') as $symbol) {
            if ($symbol === "\x1B" || (!isset(static::$sevenbitextended[$symbol]) && !in_array($symbol, $alphabet, true))) {
                return false;
            }
        }
        return true;
    }

    /** Count GSM-7 symbols including each extension escape. */
    public function countGsmSeptets(string $message): int
    {
        return iterator_count($this->septets($message));
    }

    /** Yield default codes and escape pairs for a GSM-7 string. */
    private function septets(string $text): iterable
    {
        if (!static::isGSM7Bit($text)) {
            throw new SmsException('Message is not GSM-7 compatible', SmsException::INVALID_ARGUMENT);
        }
        foreach (mb_str_split($text, 1, 'UTF-8') as $symbol) {
            $extension = $this->getSevenBitExtendedCode($symbol);
            if ($extension) {
                yield self::ESCAPE;
                yield $extension;
                continue;
            }
            yield $this->getSevenBitCode($symbol);
        }
    }

    /** Pack septets as hexadecimal octets, preserving legacy CR filler. */
    public function encodeGSM7Bit($message)
    {
        $octets = [];
        $position = 0;
        foreach ($this->septets($message) as $septet) {
            $index = intdiv($position, 8);
            $shift = $position % 8;
            $octets[$index] = ($octets[$index] ?? 0) | (($septet << $shift) & 0xFF);
            if ($shift > 1) {
                $octets[$index + 1] = $septet >> (8 - $shift);
            }
            $position += 7;
        }

        // Preserve the established CR filler for a last octet with seven unused bits.
        if ($position % 8 === 1) {
            $octets[count($octets) - 1] |= self::CARRIAGE_RETURN << 1;
        }
        return strtoupper(bin2hex(pack('C*', ...$octets)));
    }

    /** Unpack bare GSM-7 hexadecimal data and infer the terminal filler. */
    public function decodeGSM7Bit($message, $skip = 0)
    {
        $bytes = self::hexToBytes($message);
        $length = intdiv(strlen($bytes) * 8, 7);
        // Without TP-UDL, a final CR in this position is indistinguishable from filler.
        if ($length > 0 && $length % 8 === 0 && (ord($bytes[strlen($bytes) - 1]) >> 1) === self::CARRIAGE_RETURN) {
            $length--;
        }
        return $this->decodeMessage7Bit($skip, $message, $length);
    }

    /** Unpack a known septet range and interpret extension escapes. */
    protected function decodeMessage7Bit($skip, $encoded, $length)
    {
        $bytes = self::hexToBytes($encoded);
        $alphabet = self::alphabet();
        $decoded = '';
        $escaped = false;
        $limit = min($length, intdiv(strlen($bytes) * 8, 7));

        for ($position = max(0, (int) $skip); $position < $limit; $position++) {
            $bit = $position * 7;
            $index = intdiv($bit, 8);
            $shift = $bit % 8;
            $value = ord($bytes[$index]) >> $shift;
            if ($shift > 1) {
                $value |= ord($bytes[$index + 1]) << (8 - $shift);
            }
            $value &= 0x7F;
            if ($escaped) {
                $decoded .= $this->getSevenBitExtendedChar($value);
                $escaped = false;
            } elseif ($value === self::ESCAPE) {
                $escaped = true;
            } else {
                $decoded .= $alphabet[$value];
            }
        }
        return $decoded;
    }

    /** Convert UTF-8 text to hexadecimal big-endian UCS-2 data. */
    public function encodeUCS2($message)
    {
        return strtoupper(bin2hex(mb_convert_encoding($message, 'UCS-2BE', 'UTF-8')));
    }

    /** Validate complete UCS-2 code units and decode them to UTF-8. */
    public function decodeUCS2($encoded)
    {
        if (strlen($encoded) % 4 !== 0) {
            throw new \InvalidArgumentException('UCS-2 requires complete 16-bit code units');
        }
        return $this->decodeMessage16Bit($encoded);
    }

    /** Decode UCS-2 data after the requested hexadecimal offset. */
    protected function decodeMessage16Bit($encoded, $skip = 0)
    {
        return mb_convert_encoding(self::hexToBytes(substr($encoded, (int) $skip)), 'UTF-8', 'UCS-2BE');
    }

    /** Return the bytes represented by an 8-bit hexadecimal string. */
    public function decode8Bit($encoded)
    {
        return $this->decodeMessage8Bit($encoded, strlen($encoded));
    }

    /** Decode a bounded hexadecimal prefix into bytes. */
    protected function decodeMessage8Bit($encoded, $length)
    {
        return self::hexToBytes(substr($encoded, 0, (int) $length));
    }

    /** Report that outgoing 8-bit encoding is unavailable. */
    public function encodeGSM8Bit($message)
    {
        throw new \RuntimeException('Encoding 8-bit SMS is unsupported');
    }

    /** Swap digit pairs and fill an incomplete pair. */
    public function semiOctetToString($input)
    {
        $packed = '';
        foreach (str_split($input, 2) as $pair) {
            $packed .= $this->phoneNumberMap($pair[1] ?? 'F') . $this->phoneNumberMap($pair[0]);
        }
        return $packed;
    }

    /** Translate a telephone address digit to its PDU nibble representation. */
    protected function phoneNumberMap($char)
    {
        return match (strtoupper($char)) {
            '*' => 'A', '#' => 'B', 'A' => 'C', 'B' => 'D', 'C' => 'E', '+' => '+',
            default => strlen($char) === 1 && $char >= '0' && $char <= '9' ? $char : 'F',
        };
    }

    /** Validate and convert hexadecimal data into raw bytes. */
    private static function hexToBytes(string $hex): string
    {
        if (!preg_match('/\A(?:[\da-f]{2})*\z/i', $hex)) {
            throw new \InvalidArgumentException('Expected an even number of hexadecimal digits');
        }
        return hex2bin($hex);
    }
}
