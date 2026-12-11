<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender;

use Kazio\SmsSender\Interfaces\SmsHttp;
use Kazio\SmsSender\Main\Sms;
use Kazio\SmsSender\Traits\Traits\generateSmsPdu;

class HttpSMS
{
    use generateSmsPdu;

    private SmsHttp $transport;
    protected $pin;

    /** Validate message data and record the TCP bridge configuration. */
    public function __construct(array $sms)
    {
        $this->setParams($sms);
        $this->transport = new SmsHttp($sms['host'] ?? null, $sms['port'] ?? null);
        $this->pin = $sms['pin'] ?? null;
    }

    /** Generate a PDU and send it through the TCP serial bridge. */
    public function sendHttpPduSms()
    {
        $pdu = $this->generateSmsPdu();
        $sms = Sms::factory($this->transport);
        if ($this->pin !== null) {
            $sms->insertPin($this->pin);
        }

        return $sms->sendSmsPdu($pdu);
    }
}
