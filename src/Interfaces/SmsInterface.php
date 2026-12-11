<?php

/*
 * SPDX-FileCopyrightText: 2024-2026 Kazik Karczewski and SmsSender contributors
 * SPDX-License-Identifier: GPL-2.0-only
 */

namespace Kazio\SmsSender\Interfaces;

/** The operations required to carry one AT command session. */
interface SmsInterface
{
    /** Configure accepted terminal response tokens. */
    public function setValidOutputs($validOutputs);

    /** Open or reuse the connection for an AT session. */
    public function deviceOpen();

    /** Write the request before returning to the session. */
    public function sendMessage($msg);

    /** Return the terminal result and optionally the preceding data lines. */
    public function readPort();

    /** Release the connection, including after a failed open. */
    public function deviceClose();
}
