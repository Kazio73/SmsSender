# SmsSender

Biblioteka PHP do wysyłania pojedynczych SMS-ów przez modem AT w trybie PDU lub tekstowym. Obsługuje port szeregowy i konwerter szeregowy dostępny przez TCP.

## Instalacja i środowisko

[Manual integratora](docs/MANUAL.md) prowadzi od instalacji do wysyłki i obsługi wyniku.

Instalacja stabilnego wydania:

```bash
composer require kazio/smssender:^1.0
```

- PHP 8.1 lub nowsze z `mbstring` oraz `dio` włączonymi w tym SAPI, które uruchamia aplikację. `ext-dio` to wymaganie platformowe Composer. Rozszerzenie Direct IO można zainstalować za pomocą `pecl install dio` i włączyć zgodnie z konfiguracją dystrybucji. `composer check-platform-reqs` sprawdza rozszerzenia widziane przez CLI. [PHP Direct IO](https://www.php.net/manual/en/book.dio.php), [PECL dio](https://pecl.php.net/package/dio).
- `SmsSerialIO` korzysta z Direct IO pod Linuksem, w tym WSL 2 z widocznym urządzeniem. `SmsSerial` korzysta ze strumieni PHP i wymaga linuksowego GNU `stty` na `PATH` oraz włączonego `proc_open`. Tylko starsza metoda `setSetserialFlag()` wymaga narzędzia `setserial`. `SmsHttp` korzysta ze strumienia TCP. Oba rozszerzenia widnieją w manifeście całej paczki.
- Użytkownik procesu musi mieć dostęp do właściwego portu AT. Używaj jednego właściciela portu lub serializuj operacje w aplikacji, także przy współdzielonym konwerterze TCP. Sterownik i modem muszą obsługiwać wybrane ustawienia łącza.

## PDU przez port szeregowy

```php
use Kazio\SmsSender\TTySMS;

$request = new TTySMS([
    'serial' => $portAt,
    'baud' => 115200,
    'bits' => 8,
    'stop' => 1,
    'parity' => 0,
    'flow_control' => 0,
    'number' => $recipient,
    'text' => 'Zażółć gęślą jaźń',
    'smsc' => $operatorSmsc ?? null,
    'pin' => $simPin ?? null,
]);

$pdu = $request->generateSmsPdu(); // ['length' => int, 'content' => string]
$result = $request->sendTTyPduSms(); // 'SMS Sent'
```

`TTySMS` używa `SmsSerialIO`. Pominięcie parametrów łącza wybiera `/dev/ttyUSB0`, 115200, 8 bitów danych, 1 bit stopu, brak parzystości i brak sprzętowej kontroli przepływu. `parity` przyjmuje `0` (brak), `1` (nieparzysta) i `2` (parzysta). `flow_control` przyjmuje `0` (brak) i `1` (RTS/CTS). Wartości liczbowe można też podać jako ciągi cyfr. Opcje adaptera można konfigurować przed otwarciem portu.

Numer może zawierać do 15 cyfr, opcjonalny początkowy `+` dla formatu międzynarodowego oraz spacje ASCII, które biblioteka usuwa. Przy numerze międzynarodowym podaj kierunkowy kraju z `+`. Numer bez `+` jest przekazywany jako lokalny z nieokreślonym typem adresu. Konfigurację SMSC weź od operatora. Pominięcie klucza `smsc`, `null` lub pusty ciąg tworzy prefiks `00`, więc modem używa skonfigurowanego SMSC. Sprawdź bieżący SMSC poleceniem `AT+CSCA?`. `length` liczy oktety TPDU po wyłączeniu prefiksu SMSC. [ETSI TS 127 005, §3.5.1 i §4.3](https://www.etsi.org/deliver/etsi_ts/127000_127099/127005/19.00.00_60/ts_127005v190000p.pdf).

Fasady kodują UTF-8 jako UCS-2. Limit to 70 znaków z BMP. Dłuższy tekst, znak spoza BMP lub niepoprawne UTF-8 powoduje wyjątek. Dla GSM-7 utwórz `SmsMessage(SmsPduConverter::ENCODING_GSM_7BIT)`, ustaw odbiorcę, SMSC i treść, a następnie wywołaj `(new SmsPduMaker())->generatePDU($message)`. Limit to 160 septetów, przy czym np. `^` i `€` zużywają dwa septety. Generator obsługuje pojedynczy SMS-SUBMIT. Pola `setClass()`, `setValidity()`, `setTOA()` i `setReceiptRequest()` sterują odpowiednimi polami TPDU. Odbiór raportów dostarczenia i wysyłka wieloczęściowa są poza zakresem udokumentowanego interfejsu.

## Bezpośrednie API modemu

```php
use Kazio\SmsSender\Interfaces\SmsSerial;
use Kazio\SmsSender\Interfaces\SmsSerialIO;
use Kazio\SmsSender\Main\Sms;

$transport = new SmsSerial();
$transport->deviceSet($portAt);
$transport->confBaudRate(115200);
$transport->confCharacterLength(8);
$transport->confStopBits(1);
$transport->confParity('none');
$transport->confFlowControl('none');

// Alternatywna konfiguracja przed Sms::factory():
// $transport = new SmsSerialIO($portAt);
// $transport->set_options(['baud' => 115200, 'flow_control' => 0]);

$transport->setTimeout(60.0);
$sms = Sms::factory($transport);
if (isset($simPin)) {
    $sms->insertPin($simPin);
}
$sms->sendSmsPdu($pdu);             // true po akceptacji przez modem
// $sms->sendSMS($recipient, 'Test'); // wariant tekstowy
```

W aplikacji wybierz jedno wywołanie wysyłki. `sendSMS()` oczekuje znaków ASCII należących do GSM-7, łącznie do 160 septetów. Tryb tekstowy zależy od bieżącego zestawu znaków terminala modemu (`AT+CSCS`), zgodnego z podawanym tekstem. PDU określa kodowanie w wiadomości. Wysyłka wyłącza echo poleceniem `ATE0` i wybiera tryb `AT+CMGF`. Sukces wymaga odpowiedzi `+CMGS` z numerem referencyjnym i końcowego `OK`. Potwierdza to akceptację wysyłki. Odbiór przez telefon należy potwierdzić osobno.

Transporty mają domyślny limit 60 s na odczyt odpowiedzi i zapis. `setTimeout()` przyjmuje dodatnią liczbę sekund. Dla `SmsHttp` nawiązanie połączenia ma osobny limit 10 s. `HttpSMS` przyjmuje te same pola wiadomości i opcjonalny PIN oraz wymaga skonfigurowania `host` i `port` przed wysyłką. `sendHttpPduSms()` zwraca `true`. `SmsHttp` wymienia surowe polecenia AT po TCP. Używaj go w zaufanej sieci z konwerterem, który udostępnia port AT.

`insertPin()` najpierw sprawdza `AT+CPIN?`. Po otrzymaniu `READY` zwraca obiekt `Sms`. PIN podaj jako ciąg 4–8 cyfr, zwłaszcza gdy zaczyna się zerem. `insertPin(null)` odpytuje stan SIM i zgłasza wyjątek, gdy wymagany jest PIN. `isPinOk()` pokazuje zapamiętany stan, początkowo zakłada gotowość. Po odblokowaniu SIM modem może potrzebować czasu na rejestrację w sieci. Uzyskaj ją przed wysyłką, zgodnie z instrukcją modemu.

`deleteSms($id)` zwraca `true` po zaakceptowaniu indeksu przez modem. `readInbox()` zwraca rekordy z polami `id`, `tlfn`, `msg`, `date` i `hour` dla tekstowej odpowiedzi `CMGL`. Tryby to `ALL`, `REC UNREAD`, `REC READ`, `STO UNSENT`, `STO SENT`. W trybie tekstowym dodatkowy wiersz treści identyczny z końcowym statusem AT lub nagłówkiem `+CMGL` może być niejednoznaczny.

`SmsInterface` zachowuje pięć metod. Własny adapter może zwracać z `readPort()` parę `[$status, $lines]`. W `$lines` przekaż dane takie jak `+CPIN:` i `+CMGS:`, a w `$status` końcową odpowiedź AT, prompt `>` lub `TIMEOUT`. `sendMessage()` ma wysłać całość i może zwrócić liczbę zapisanych bajtów. `deviceClose()` może zostać wywołane również po nieudanym otwarciu, więc powinno bezpiecznie obsługiwać zamknięty port. `SmsDummy` jest prostą atrapą zwracającą `OK`. Do testu wysyłki podstaw atrapę, która obsługuje też prompt i referencję.

## Błędy

Operacje aplikacyjne i konfiguracja transportów zgłaszają `Kazio\SmsSender\Main\SmsException`. Aplikacja może obsługiwać błąd przez `getCode()`. `getMessage()` służy do diagnostyki.

| Kod | Znaczenie |
| --- | --- |
| `Sms::EXCEPTION_PIN_ERROR` | Nieprawidłowy lub odrzucony PIN albo inny wymagany tryb odblokowania SIM |
| `Sms::EXCEPTION_NO_PIN` | Modem wymaga PIN-u |
| `Sms::EXCEPTION_SERVICE_NOT_IMPLEMENTED` | Adapter nie implementuje `SmsInterface` |
| `SmsException::INVALID_ARGUMENT` | Niepoprawny argument lub nieobsługiwane kodowanie |
| `SmsException::TRANSPORT` | Błąd otwarcia, konfiguracji lub I/O |
| `SmsException::TIMEOUT` | Upłynął limit zapisu lub oczekiwania na odpowiedź |
| `SmsException::MODEM_ERROR` | Modem zwrócił `ERROR`, `NO CARRIER`, `+CME ERROR` lub `+CMS ERROR` |
| `SmsException::PROTOCOL` | Odpowiedź nie pasuje do etapu protokołu |

```php
use Kazio\SmsSender\Main\SmsException;

try {
    $sms->sendSmsPdu($pdu);
} catch (SmsException $error) {
    $logger->error($error->getMessage(), ['code' => $error->getCode()]);
}
```

Timeout lub błąd odczytu po przekazaniu treści z Ctrl-Z oznacza, że wynik może być nieznany. Ponowienie może wysłać duplikat. Przed ponowieniem zweryfikuj stan wysyłki. Jeśli błąd pojawi się po zamknięciu transmisji na etapie zwalniania portu, akceptacja SMS również mogła już nastąpić.

## Nadawca

Modem wysyła SMS-SUBMIT, który zawiera TP-DA, czyli adres odbiorcy. Adres źródłowy TP-OA znajduje się w SMS-DELIVER przekazywanym odbiorcy. Wybór SMSC nie ustawia identyfikatora nadawcy. `SmsMessage::setSender()` pozostaje metodą do przechowywania metadanych. Generator odrzuca tę wartość przy wysyłce. W poprzednim kodzie `setSender('PTTK')` nie było używane podczas budowania PDU. [ETSI TS 123 040, §9.2.2.1–2](https://www.etsi.org/deliver/etsi_ts/123000_123099/123040/16.00.00_60/ts_123040v160000p.pdf).

Do wysyłki z nazwą organizacji potrzebna jest usługa SMS z jawną obsługą alfanumerycznego nadawcy. Dostępność nazwy i to, co wyświetli telefon, zależą od trasy, operatora i zasad rejestracji dostawcy. Przykładowe zasady dotyczą usługi Twilio w Polsce. [Twilio Poland SMS Guidelines](https://www.twilio.com/en-us/guidelines/pl/sms).

## Migracja z gałęzi dev

- Przechwytuj `SmsException` w miejscu obsługi dawnego `false`, `Sent Error`, ciągu zwracanego przez generator lub komunikatów wypisywanych przez fasady. Sprawdź też warunki sprawdzające wyniki metod konfiguracyjnych. Zachowano nazwy metod, `true` przy udanej operacji w `Sms` i `HttpSMS`, `'SMS Sent'` w `TTySMS` oraz tablicę PDU.
- Podaj pełny numer międzynarodowy z `+`, jeśli wcześniej biblioteka dopisywała kraj lub zakładała format międzynarodowy. Podaj własny SMSC, jeśli używany SMSC różni się od konfiguracji modemu. Podziel dłuższe komunikaty przed wywołaniem, jeśli celowo wysyłasz kilka niezależnych SMS-ów.
- Przekaż rzeczywisty port i parametry połączenia do `TTySMS` oraz własny host i port do `HttpSMS`. Usuń ustawienie nadawcy z wiadomości wychodzących. W razie potrzeby przekazuj PIN z konfiguracji procesu.
- Przy bezpośrednim użyciu `SmsSerialIO` wywołuj `deviceOpen()` przed pierwszym zapisem lub odczytem i `deviceClose()` po zakończeniu. `readPort()` zwraca parę statusu z wierszami. Zaktualizuj własne atrapy do obsługi `ATE0`, `+CMGS` i końcowego `OK`. `SmsSerial` przyjmuje tryby otwarcia oparte na `r`. Starszy argument `$type` w `sendSMS()` akceptuje `'text'`. Do PDU służy `sendSmsPdu()`.
- Do operacji na skrzynce używaj `Sms::readInbox()` i `Sms::deleteSms()`. Starsze metody `SmsMessage` zależne od modelu `Modem` pozostają poza interfejsem tej paczki.

## Testy automatyczne i test modemu

`php tests/run.php` lub `composer test` uruchamia lokalne testy na PHP z `mbstring`. Atrapy podmieniają wywołania portu, Direct IO i TCP. Zestaw nie używa fizycznego modemu i nie wymaga załadowanego DIO.

Ręczny test w WSL wykonuj po testach automatycznych.

1. W Windows sprawdź `usbipd list`. Jeśli modem nie jest współdzielony, udostępnij wybrany identyfikator przez `usbipd bind --busid <BUSID>` w PowerShell z uprawnieniami administratora. Następnie dołącz go przez `usbipd attach --wsl --busid <BUSID>`. Sprawdź w WSL `lsusb` oraz `ls -l /dev/serial/by-id/ /dev/ttyUSB* /dev/ttyACM*`. Modem może udostępniać kilka interfejsów. Wybierz port sterujący AT zgodnie z dokumentacją modelu. [Microsoft WSL USB](https://learn.microsoft.com/en-us/windows/wsl/connect-usb).
2. Dla wybranego `$PORT` uruchom `id`, `test -c "$PORT" && test -r "$PORT" && test -w "$PORT"` i `stty -F "$PORT" -a` jako użytkownik procesu. Jeśli brakuje węzła urządzenia, sprawdź przypięcie sterownika dla sprzętu i udostępnienie urządzenia procesowi. Jeśli brakuje dostępu, ustal grupę właściciela portu i sprawdź reguły urządzenia.
3. Na wyłącznym połączeniu wyślij w terminalu szeregowym `AT`, `AT+CPIN?`, `AT+CREG?` lub `AT+CEREG?` i `AT+CSCA?`. Sprawdź `OK`, stan SIM, rejestrację i SMSC. Zamknij terminal przed użyciem biblioteki.
4. Wybierz odbiorcę i świadomie uruchom jedno wywołanie wysyłki z przykładu. Przekaż dane z lokalnej konfiguracji procesu. Porównaj akceptację przez modem z odbiorem, kodowaniem treści i rzeczywistym nadawcą widocznym na telefonie. Sprawdź, czy kolejna operacja otwiera ponownie port.

## Licencja

SmsSender jest udostępniany na warunkach GNU General Public License v2.0 (`GPL-2.0-only`). `SmsSerialIO` zachowuje informację MIT dla kodu Matt Layhera. [Licencja SmsSender](LICENSE) · [Autorzy, źródła i licencje](NOTICE.md)
