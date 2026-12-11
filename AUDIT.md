# Pre-release audit

## Baseline

The audit started from `1.1-prod` at `c0445f77be5823abcda8c56806160eaded8902fc`, which was also the tip of `master`, `origin/master`, and `origin/1.1-prod`. Both remotes pointed to `Kazio73/SmsSender`. The untracked user files included `.idea/`, `vendor/`, and three local test scripts. At the time, names such as `0.0.1`–`0.0.4`, `1.0-prod`, and `1.1-prod` were branches, and GitHub had no release tags.

Composer users could explicitly install development branches such as `dev-master`, `dev-1.1-prod`, `dev-1.0-prod`, and `0.0.1.x-dev`–`0.0.4.x-dev`, or configure their applications to accept development versions. The repository contained no consuming application manifests, so their version constraints could not be verified. Release 1.0.0 was the first stable version. [Packagist package metadata](https://packagist.org/packages/kazio/smssender.json)

## Findings in the baseline

- Applications used `Sms::factory()` or the `TTySMS` and `HttpSMS` facades. Local scripts showed PSR-4 autoloading and use of both serial adapters. There was no automated test suite. `SmsMessage` still referred to the legacy `Modem` and `Request\Cmgd` classes, which the package did not provide.
- `setParams()` inserted a `+48` prefix and a fixed SMSC, and truncated UTF-8 by bytes. The generator ignored sender metadata, mishandled an absent SMSC, and counted GSM-7 extension characters as one septet. Under TS 23.040, SMS-SUBMIT carries the destination address (TP-DA) and SMS-DELIVER carries the originating address (TP-OA). Under TS 27.005, an SMSC length of zero selects the address configured in the modem.
- `SmsSerial` interpolated arguments into shell commands and could wait indefinitely. `SmsSerialIO` opened a descriptor in its constructor, failed to reopen it after closing, and could disable nonblocking reads. `SmsHttp` carried raw AT commands over TCP. The adapters handled fragmented replies, errors, and prompts differently, and some high-level operations left the port open.
- Public operations mixed `false`, text messages, exceptions, and standard output. PIN handling was inconsistent, and some arguments could enter AT commands without validation.
- Composer declared PHP 8.1 and the `ext-dio` platform requirement. `SmsSerialIO` called Direct IO functions from the PECL extension. PDU handling also required `mbstring`, which was missing from the manifest.
- The package declared `AGPL-3.0`, while `Sms.php`, `SmsSerial.php`, and `SmsHttp.php` had GPL 2 notices. There was no package-level license file. The historical PHP Serial copy at `36d6ce9` included GPL v2 text, and the converter identified code from SMS Server Tools 3 and other sources. Distribution terms for those portions needed to be established before release.

## Replacement implementations for 1.0.0

The release replaced the implementations of `SmsMessage`, `SmsPduMaker`, and `SmsPduConverter` associated with MBSmsd, and `Sms`, `SmsDummy`, `SmsInterface`, `SmsSerial`, and `SmsHttp` associated with gam-sms. The new implementations preserved the existing signatures and constants and used the cited 3GPP specifications for PDU encoding and AT command behavior. [MBSmsd source](https://github.com/boesing/mbsmsd/tree/93f17f7c21c2fb68a295693bce11a41f2271d4c2) · [gam-sms source](https://github.com/gonzalo123/gam-sms/tree/79d6cadbec37b21d3b62fb74ac9b32ca62a13145) · [TS 23.038](https://www.etsi.org/deliver/etsi_ts/123000_123099/123038/16.00.00_60/ts_123038v160000p.pdf) · [TS 23.040](https://www.etsi.org/deliver/etsi_ts/123000_123099/123040/16.00.00_60/ts_123040v160000p.pdf) · [TS 27.005](https://www.etsi.org/deliver/etsi_ts/127000_127099/127005/19.00.00_60/ts_127005v190000p.pdf) · [TS 27.007](https://www.etsi.org/deliver/etsi_ts/127000_127099/127007/15.09.00_60/ts_127007v150900p.pdf)

## Release licensing

The release review found no remaining code from MBSmsd or gam-sms that required an additional license grant for the 1.0.0 source files. Earlier revisions remain subject to the terms that apply to the code they contain.

Version 1.0.0 uses `GPL-2.0-only`. AGPL v3 was considered during local development. The release license assumes that the publisher can license its original and rewritten contributions. The original MIT notice is retained for Matt Layher's code. [Release notices](NOTICE.md) · [SPDX identifier](https://spdx.org/licenses/GPL-2.0-only.html)
