<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Traits\Traits;

use Kazio\SmsSender\Main\SmsMessage;
use Kazio\SmsSender\Main\SmsPduMaker;
use Kazio\SmsSender\Main\SmsException;

trait generateSmsPdu
{
    private SmsMessage $message;

    /** Build message metadata from facade parameters. */
    protected function setParams(array $params)
    {
        if (isset($params['sender']) && $params['sender'] !== '') {
            throw new SmsException('Sender ID is unavailable in SMS-SUBMIT', SmsException::INVALID_ARGUMENT);
        }

        $this->message = (new SmsMessage())
            ->setReceiver($params['number'] ?? '')
            ->setSMSC($params['smsc'] ?? null)
            ->setText($params['text'] ?? null);
    }

    /** Generate a PDU without opening a transport. */
    public function generateSmsPdu()
    {
        return (new SmsPduMaker())->generatePDU($this->message);
    }
}
