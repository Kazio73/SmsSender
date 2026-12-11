<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

class SmsException extends \RuntimeException
{
    const INVALID_ARGUMENT = 4;
    const TRANSPORT = 5;
    const TIMEOUT = 6;
    const MODEM_ERROR = 7;
    const PROTOCOL = 8;
}
