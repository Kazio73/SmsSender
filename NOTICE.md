# SmsSender Credits and Third-Party Notices

## Release 1.0.0

Kazik Karczewski developed the rewritten AT and PDU implementations and the new features, tests, and documentation for version 1.0.0 with assistance from OpenAI Codex. [OpenAI Codex](https://openai.com/codex/)

| Component | Attribution, source, and terms |
| --- | --- |
| SmsSender | Copyright © 2024–2026 Kazik Karczewski and SmsSender contributors. The release code and documentation are available under GNU General Public License version 2 (`GPL-2.0-only`). [Repository](https://github.com/Kazio73/SmsSender) · [Full GPL v2 text](LICENSE) |
| `src/Interfaces/SmsSerialIO.php` | Includes modified code from Matt Layher's `mdlayher/serial` (2013). Layher's original portions retain the MIT license. SmsSender's modifications and the library as a whole are distributed under GPL v2. [Upstream commit](https://github.com/mdlayher/serial/tree/557c90d80cb4971ca2d59ba9d531b91fb1abbcd4) · [Full MIT notice](LICENSES/MIT-mdlayher-serial.txt) |
| `composer.phar` | Composer, by Nils Adermann, Jordi Boggiano, and contributors, is retained in the repository and excluded from the release archive. The PHAR includes the Composer MIT notice and notices for its bundled libraries. [Composer project](https://getcomposer.org/) |
| `ext-dio` | PHP Direct IO is installed separately under PHP-3.01 and is distributed by its own project. [Direct IO repository](https://github.com/php/pecl-system-dio) · [PECL dio](https://pecl.php.net/package/dio) |

## Historical sources

The projects below record the provenance of earlier revisions. Their implementations were replaced before 1.0.0. The terms of the code in each earlier revision govern its reuse.

| Source | Attribution and findings |
| --- | --- |
| `gam-sms` | Gonzalo Ayuso. The source files carry GPL 2 notices. The project was the basis for earlier AT handling and adapters. [Upstream repository](https://github.com/gonzalo123/gam-sms/tree/79d6cadbec37b21d3b62fb74ac9b32ca62a13145) |
| PHP Serial 1.0.1 | Rémy Sanchez, Rizwan Kassim, and contributors. The historical version in the serial adapter's lineage declares GPL v2 or later. [Version 1.0.1 source and license](https://github.com/Xowap/PHP-Serial/blob/69f31b281654f845134c9424d5656af28170d2e6/Readme.md#licence) |
| MBSmsd | Maximilian Bösing. Earlier message, converter, and PDU generator classes included MBSmsd code. No license declaration was found in the repository reviewed. [Upstream repository](https://github.com/boesing/mbsmsd/tree/93f17f7c21c2fb68a295693bce11a41f2271d4c2) |
| SMS Server Tools 3 forum PDU converter | The archived source credits Swen-Peter Ekkebus, Milan Chudik, Andrew Alexander, and Keijo Kasvi. It supplied part of the historical converter code in MBSmsd. [Archived converter](https://web.archive.org/web/20130629005609id_/http://smstools3.kekekasvi.com:80/topic.php?id=288) · [SMS Server Tools 3 license](https://smstools3.kekekasvi.com/index.php?p=license) |
| PHP.net and Stack Overflow | The historical MBSmsd converter mentioned snippets from these sites. It did not identify specific posts or authors. [PHP.net user notes](https://www.php.net/manual/en/about.notes.php) · [Stack Overflow contribution licensing](https://stackoverflow.com/help/licensing) |

The [pre-release audit](AUDIT.md) records the replacement work and the 3GPP specifications used.
