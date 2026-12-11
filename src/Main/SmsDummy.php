<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Main;

use Kazio\SmsSender\Interfaces\SmsInterface;

/** Legacy no-op transport that answers with a successful AT final result. */
class SmsDummy implements SmsInterface
{
    /** Return a fixed successful AT result without contacting a modem. */
    public function readPort()
    {
        return ['OK', []];
    }

    /** Discard the request. */
    public function sendMessage($msg)
    {
        // This transport discards requests.
    }

    /** Accept transport configuration while keeping the fixed response. */
    public function setValidOutputs($validOutputs): void
    {
        // Its response is fixed regardless of the configured terminal results.
    }

    /** Keep the no-op transport available without opening a device. */
    public function deviceOpen()
    {
        // There is no external connection to open.
    }

    /** Complete a no-op close. */
    public function deviceClose()
    {
        // There is no external connection to release.
    }
}
