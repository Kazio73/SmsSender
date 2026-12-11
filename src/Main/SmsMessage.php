<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

class SmsMessage
{
    const TP_COMPRESSED_TEXT = 1;
    const TP_UNCOMPRESSED_TEXT = 2;
    const TP_CLASS_FLASH = 4;
    const TP_CLASS_ME_SPECIFIC = 8;
    const TP_CLASS_SIM_SPECIFIC = 16;
    const TP_CLASS_TE_SPECIFIC = 32;
    const TP_ALPHABET_7BIT = 64;
    const TP_ALPHABET_8BIT = 128;
    const TP_ALPHABET_UCS2 = 256;
    const TP_ALPHABET_RESERVED = 512;
    const TP_DISCARD_MESSAGE = 1024;
    const TP_STORE_MESSAGE_DEFAULT = 2048;
    const TP_STORE_MESSAGE_UCS2 = 4096;

    const VALIDITY_NOT_PRESENT = 1;
    const VALIDITY_RELATIVE = 2;
    const VALIDITY_ENHANCED = 4;
    const VALIDITY_ABSOLUTE = 8;

    const TP_TOA_AUTOMATIC = -1;
    const TP_TOA_INTERNATIONAL = 0x91;
    const TP_TOA_NATIONAL = 0xA1;
    const TP_TOA_UNKNOWN = 0x81;

    // Legacy values are printed as hex by callers.
    const NUMBER_FORMAT_NATIONAL = 81;
    const NUMBER_FORMAT_INTERNATIONAL = 91;
    const NUMBER_FORMAT_UNKNOWN = 81;
    const NUMBER_FORMAT_RNATIONAL = 'A1';

    const MAX_CHAR_7BIT = 160;
    const MAX_CHAR_7BIT_CONCAT = 153;
    const MAX_CHAR_8BIT = 140;
    const MAX_CHAR_8BIT_CONCAT = 134;
    const MAX_CHAR_UCS2 = 70;
    const MAX_CHAR_UCS2_CONCAT = 67;

    protected $bitsize = SmsPduConverter::ENCODING_UCS2;
    protected $class;
    protected $receipt = false;
    protected $validity = 255;
    protected $toa = self::TP_TOA_AUTOMATIC;
    protected $receiver;
    protected $smsc;
    protected $sender;
    protected $text = '';
    protected $smsLength = 0;
    protected $pdu = '';
    protected $timestamp;
    protected $userDataHeader = false;
    protected $messageParts = [];
    protected $modem;
    protected $messageId = -1;
    protected $message;

    /** Initialize message metadata with the selected encoding. */
    public function __construct($bitsize = SmsPduConverter::ENCODING_UCS2)
    {
        $this->setBitsize($bitsize);
    }

    /** Select the encoding before setting message text. */
    public function setBitsize($bitsize)
    {
        if (!empty($this->text)) {
            throw new \RuntimeException('Set the encoding before supplying the message text');
        }
        $this->bitsize = $bitsize;
        return $this;
    }

    /** Return the configured encoding identifier. */
    public function getBitsize()
    {
        return $this->bitsize;
    }

    /** Normalize and store the destination address. */
    public function setReceiver($receiver)
    {
        $this->receiver = self::normalizeNumber($receiver);
        return $this;
    }

    /** Return the configured destination address. */
    public function getReceiver()
    {
        return $this->receiver;
    }

    /** Remove ASCII spaces and validate the supported telephone address format. */
    public static function normalizeNumber($number): string
    {
        if (!is_int($number) && !is_string($number)) {
            throw new SmsException('Expected a phone number', SmsException::INVALID_ARGUMENT);
        }
        $digits = str_replace(' ', '', (string) $number);
        if (!preg_match('/\A(?!\+0)\+?[0-9]{1,15}\z/', $digits)) {
            throw new SmsException('Invalid phone number', SmsException::INVALID_ARGUMENT);
        }
        return $digits;
    }

    /** Store a service-centre address or select the modem default. */
    public function setSMSC($smsc)
    {
        $this->smsc = in_array($smsc, [null, ''], true) ? null : self::normalizeNumber($smsc);
        return $this;
    }

    /** Return the explicit service-centre address, if configured. */
    public function getSMSC()
    {
        return $this->smsc;
    }

    /** Record sender metadata for compatibility with callers. */
    public function setSender($sender)
    {
        $this->sender = $sender;
        if (is_numeric($sender) && strlen((string) $sender) > 6 && ((string) $sender)[0] !== '+') {
            $this->sender = '+' . $sender;
        }
        return $this;
    }

    /** Return sender metadata. */
    public function getSender()
    {
        return $this->sender;
    }

    /** Configure the type of the destination address. */
    public function setTOA($toa)
    {
        $this->toa = $toa;
        return $this;
    }

    /** Return the destination address type selection. */
    public function getTOA()
    {
        return $this->toa;
    }

    /** Validate non-empty UTF-8 text and record its length. */
    public function setText($text)
    {
        if (!is_string($text) || $text === '' || !mb_check_encoding($text, 'UTF-8')) {
            throw new SmsException('Expected non-empty UTF-8 message text', SmsException::INVALID_ARGUMENT);
        }
        $this->smsLength = mb_strlen($text, 'UTF-8');
        $this->text = $text;
        return $this;
    }

    /** Return the UTF-8 message body. */
    public function getText()
    {
        return $this->text;
    }

    /** Expose the message body in string contexts. */
    public function __toString()
    {
        return $this->getText();
    }

    /** Record the optional TP message class. */
    public function setClass($class)
    {
        $this->class = $class;
        return $this;
    }

    /** Return the configured TP message class. */
    public function getClass()
    {
        return $this->class;
    }

    /** Set the relative TP validity octet or omit the validity field. */
    public function setValidity($value)
    {
        if ($value !== null && ($value < 0 || $value > 255)) {
            throw new \InvalidArgumentException('Relative validity must fit in one octet');
        }
        $this->validity = $value;
        return $this;
    }

    /** Return the configured relative validity. */
    public function getValidity()
    {
        return $this->validity;
    }

    /** Set the TP status-report request flag. */
    public function setReceiptRequest($receipt)
    {
        $this->receipt = (bool) $receipt;
        return $this;
    }

    /** Return whether a TP status report is requested. */
    public function getReceiptRequest()
    {
        return $this->receipt;
    }

    /** Record the timestamp associated with this message. */
    public function setTimestamp($timestamp)
    {
        $this->timestamp = $timestamp;
        return $this;
    }

    /** Return the recorded timestamp, optionally formatted. */
    public function getTimestamp($format = null)
    {
        return $format === null
            ? $this->timestamp
            : (new \DateTimeImmutable((string) $this->timestamp))->format($format);
    }

    /** Store a raw PDU as message metadata. */
    public function setPDU($pdu)
    {
        $this->pdu = $pdu;
        return $this;
    }

    /** Store the user-data header for received message assembly. */
    public function setUserDataHeader($header)
    {
        $this->userDataHeader = $header;
        return $this;
    }

    /** Return the stored user-data header. */
    public function getUserDataHeader()
    {
        return $this->userDataHeader;
    }

    /** Append another received part and index it by its user-data header. */
    public function addText(Message $m)
    {
        $this->text = $this->text . $m->getText();
        $this->messageParts[$m->getUserDataHeader()] = $m;
        return $this;
    }

    /** Report whether this message has a stored user-data header. */
    public function isConcatenated()
    {
        return is_string($this->userDataHeader);
    }

    /** Check whether all expected concatenated parts have been supplied. */
    public function isValid()
    {
        if (!$this->isConcatenated()) {
            return true;
        }

        // A TP-UDH is a list of information elements, each prefixed by IEI and IEDL.
        $expected = $this->expectedPartCount();
        return $expected !== null && count($this->messageParts) + 1 === $expected;
    }

    /** Read the expected part count from an 8-bit or 16-bit concatenation element. */
    private function expectedPartCount(): ?int
    {
        $hex = $this->userDataHeader;
        if (!preg_match('/\A(?:[\da-f]{2})+\z/i', $hex)) {
            return null;
        }
        $bytes = hex2bin($hex);
        $end = 1 + ord($bytes[0]);
        if ($end > strlen($bytes)) {
            return null;
        }

        for ($offset = 1; $offset + 2 <= $end;) {
            $kind = ord($bytes[$offset]);
            $size = ord($bytes[$offset + 1]);
            $data = $offset + 2;
            $offset = $data + $size;
            if ($offset > $end) {
                return null;
            }
            if (($kind === 0x00 && $size === 3) || ($kind === 0x08 && $size === 4)) {
                $total = ord($bytes[$offset - 2]);
                $part = ord($bytes[$offset - 1]);
                return $part >= 1 && $part <= $total ? $total : null;
            }
        }
        return null;
    }

    /** Attach a modem supplied by a legacy application. */
    public function setModem(Modem $m)
    {
        $this->modem = $m;
        return $this;
    }

    /** Return the legacy modem association. */
    public function getModem()
    {
        return $this->modem;
    }

    /** Record the modem storage index. */
    public function setMessageId($id)
    {
        $this->messageId = $id;
        return $this;
    }

    /** Return the modem storage index. */
    public function getMessageId()
    {
        return $this->messageId;
    }

    /** Delete this stored message and its parts through a supplied legacy modem. */
    public function delete()
    {
        // Compatibility with applications that supply the legacy modem classes.
        $requestClass = __NAMESPACE__ . '\\Request\\Cmgd';
        if ($this->modem === null || $this->messageId < 0 || !class_exists($requestClass)) {
            throw new \RuntimeException('Deleting stored messages requires a modem and message ID; use Sms::deleteSms()');
        }

        $request = new $requestClass($this->modem);
        $request->setMessageId($this->messageId);
        $request->execute();

        if ($this->isConcatenated()) {
            foreach ($this->messageParts as $part) {
                $part->delete();
            }
        }
    }
}
