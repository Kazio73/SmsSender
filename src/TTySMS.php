<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender;

use Kazio\SmsSender\Main\Sms;
use Kazio\SmsSender\Interfaces\SmsSerial;
use Kazio\SmsSender\Interfaces\SmsSerialIO;
use Kazio\SmsSender\Traits\Traits\generateSmsPdu;

class TTySMS
{
    use generateSmsPdu;

    protected string $serial;
    protected array $options;
    protected $pin;

    /** Validate the message and record the Direct IO serial configuration. */
    public function __construct(array $sms)
    {
        $this->setParams($sms);
        $this->serial = SmsSerial::validateDevicePath($sms['serial'] ?? '/dev/ttyUSB0');
        $this->pin = $sms['pin'] ?? null;
        $this->options = SmsSerialIO::validateOptions([
            'baud' => $sms['baud'] ?? 115200,
            'bits' => $sms['bits'] ?? 8,
            'stop' => $sms['stop'] ?? 1,
            'parity' => $sms['parity'] ?? 0,
            'flow_control' => $sms['flow_control'] ?? 0,
        ]);
    }

    /** Generate a PDU and send it through the configured serial device. */
    public function sendTTyPduSms()
    {
        $pdu = $this->generateSmsPdu();
        $serial = new SmsSerialIO($this->serial);
        $serial->set_options($this->options);
        $sms = Sms::factory($serial);
        if ($this->pin !== null) {
            $sms->insertPin($this->pin);
        }

        $sms->sendSmsPdu($pdu);
        return 'SMS Sent';
    }
}
