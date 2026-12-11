# SmsSender — autorzy, źródła i licencje

## Kod i składniki wydania 1.0.0

Kazik Karczewski opracował przepisane implementacje AT i PDU oraz nowe funkcje, testy i dokumentację wydania 1.0.0 przy wsparciu [OpenAI Codex](https://openai.com/codex/). Pochodzenie zachowanego kodu zewnętrznego opisano poniżej.

| Składnik | Autorstwo, źródło i warunki |
| --- | --- |
| SmsSender | Kazik Karczewski i współtwórcy SmsSender, © 2024–2026. Kod i dokumentacja wydania są udostępniane na warunkach GNU General Public License w wersji 2 (`GPL-2.0-only`). [Repozytorium SmsSender](https://github.com/Kazio73/SmsSender) · [Pełny tekst GPL v2](LICENSE) |
| `src/Interfaces/SmsSerialIO.php` | Zawiera zmodyfikowany kod Matt Layhera z `mdlayher/serial` (2013). Kod źródłowy Layhera zachowuje licencję MIT. Modyfikacje SmsSender i biblioteka jako całość są udostępniane na GPL v2. [Oryginalny commit](https://github.com/mdlayher/serial/tree/557c90d80cb4971ca2d59ba9d531b91fb1abbcd4) · [Pełna informacja MIT](LICENSES/MIT-mdlayher-serial.txt) |
| `composer.phar` | Narzędzie zachowane w repozytorium i pomijane w archiwum wydania. Composer autorstwa Nilsa Adermanna, Jordiego Boggiano i współtwórców. Informacje licencyjne Composera (MIT) i jego dołączonych bibliotek pozostają w archiwum PHAR. [Projekt Composer](https://getcomposer.org/) |
| `ext-dio` | Osobno instalowana zależność PHP Direct IO na licencji PHP-3.01. Kod rozszerzenia jest dostarczany oddzielnie przez jego projekt. [Repozytorium Direct IO](https://github.com/php/pecl-system-dio) · [PECL dio](https://pecl.php.net/package/dio) |

## Źródła historyczne

Poniższe projekty są wymienione dla zachowania informacji o pochodzeniu wcześniejszego kodu. Ich implementacje zastąpiono przed wydaniem 1.0.0. Uprawnienia do korzystania z wcześniejszych rewizji wynikają z warunków obowiązujących dla zawartego w nich kodu.

| Źródło | Autorstwo i ustalenia |
| --- | --- |
| `gam-sms` | Gonzalo Ayuso. Oryginalne pliki korzystają z oznaczenia GPL 2. Projekt był podstawą obsługi AT i adapterów w starszej paczce. [Oryginalne repozytorium](https://github.com/gonzalo123/gam-sms/tree/79d6cadbec37b21d3b62fb74ac9b32ca62a13145) |
| PHP Serial 1.0.1 | Rémy Sanchez, Rizwan Kassim i współtwórcy. Historyczna wersja użyta w łańcuchu pochodzenia adaptera deklaruje GPL v2 lub późniejszą. [Licencja i źródła wersji 1.0.1](https://github.com/Xowap/PHP-Serial/blob/69f31b281654f845134c9424d5656af28170d2e6/Readme.md#licence) |
| MBSmsd | Maximilian Bösing. Starsze klasy wiadomości, konwertera i generatora PDU zawierały kod z MBSmsd. W sprawdzonym repozytorium nie znaleziono deklaracji licencji. [Oryginalne repozytorium](https://github.com/boesing/mbsmsd/tree/93f17f7c21c2fb68a295693bce11a41f2271d4c2) |
| Konwerter PDU z forum SMS Server Tools 3 | Archiwalny nagłówek wymienia Swen-Petera Ekkebusa, Milana Chudika, Andrew Alexandra i Keijo Kasviego. Konwerter był źródłem części historycznego kodu MBSmsd. [Archiwalny konwerter](https://web.archive.org/web/20130629005609id_/http://smstools3.kekekasvi.com:80/topic.php?id=288) · [Licencja projektu SMS Server Tools 3](https://smstools3.kekekasvi.com/index.php?p=license) |
| PHP.net i Stack Overflow | Historyczny nagłówek konwertera MBSmsd wspomina fragmenty z tych serwisów. Konkretne wpisy i ich autorzy nie zostali wskazani. [Zasady dla notatek PHP.net](https://www.php.net/manual/en/about.notes.php) · [Licencje wpisów Stack Overflow](https://stackoverflow.com/help/licensing) |

Szczegóły zastąpienia kodu i zastosowane normy 3GPP opisano w [audycie](AUDIT.md).
