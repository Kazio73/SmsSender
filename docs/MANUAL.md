# Manual integratora SmsSender 1.0

## Instalacja i konfiguracja

```bash
composer require kazio/smssender:^1.0
composer check-platform-reqs
```

Proces PHP musi mieć załadowane `mbstring` i Direct IO (`dio`). Porównaj konfigurację CLI z konfiguracją procesu wykonującego zadanie. Transport `SmsSerial` potrzebuje też GNU `stty` i dostępnego `proc_open`. Wybierz port sterujący AT i przyznaj procesowi dostęp do urządzenia. Szczegóły ustawień obu adapterów oraz procedura WSL są w [README](../README.md).

| Punkt wejścia | Odpowiedzialność | Wynik operacji |
| --- | --- | --- |
| `TTySMS` | Składa wiadomość PDU i przesyła ją przez lokalny port z Direct IO | `sendTTyPduSms()` zwraca `'SMS Sent'` |
| `HttpSMS` | Składa wiadomość PDU i przesyła ją przez konwerter TCP z podanym hostem i portem | `sendHttpPduSms()` zwraca `true` |
| `SmsMessage` i `SmsPduMaker` | Przechowują dane wiadomości i tworzą TPDU bez połączenia z modemem | `generatePDU()` zwraca `length` w oktetach TPDU i `content` jako ciąg hex |
| `Sms::factory($transport)` | Składa sesję AT z adapterem `SmsSerial`, `SmsSerialIO`, `SmsHttp` lub własnym `SmsInterface` | `sendSmsPdu()`, `sendSMS()` i `deleteSms()` zwracają `true` po zaakceptowaniu operacji |
| `Sms::readInbox()` | Pobiera rekordy tekstowe z pamięci modemu | Lista rekordów z polami `id`, `tlfn`, `msg`, `date` i `hour` |
| `Sms::insertPin()` | Sprawdza stan SIM, w razie potrzeby wysyła przekazany PIN i zapamiętuje stan | Instancja `Sms` |

## Wysyłka przez port szeregowy

Poniższy przykład zakłada, że aplikacja już zweryfikowała i zatwierdziła rekord do wysłania. Konfigurację transportu, PIN i SMSC pobiera z procesu. Wywołanie `generateSmsPdu()` pozwala przygotować PDU bez otwierania modemu.

```php
use Kazio\SmsSender\Main\SmsException;
use Kazio\SmsSender\TTySMS;

try {
    $request = new TTySMS([
        'serial' => $config['serial'],
        'baud' => $config['baud'],
        'smsc' => $config['smsc'] ?? null,
        'pin' => $config['pin'] ?? null,
        'number' => $message['recipient'],
        'text' => $message['body'],
    ]);

    $request->sendTTyPduSms();
} catch (SmsException $error) {
    $logger->error($error->getMessage(), ['code' => $error->getCode()]);
    throw $error;
}
```

Numer międzynarodowy podaj z `+` i kodem kraju. Brak SMSC wybiera bieżące ustawienie modemu. Fasady używają UCS-2 i przyjmują maksymalnie 70 znaków z BMP. Jeżeli treść mieści się w alfabecie GSM-7, możesz utworzyć `SmsMessage` z kodowaniem `SmsPduConverter::ENCODING_GSM_7BIT` i użyć `SmsPduMaker` oraz `Sms::sendSmsPdu()`. W GSM-7 limit to 160 septetów. Znaki z tabeli rozszerzeń zajmują dwa septety.

## Obsługa wyniku

- `+CMGS` i końcowe `OK` potwierdzają przyjęcie wysyłki przez modem. Dostarczenie do telefonu potwierdza się osobno.
- Przy `INVALID_ARGUMENT` popraw dane przed kolejną próbą. Przy błędzie PIN-u sprawdź stan karty SIM i skonfigurowany PIN. Automatyczne ponawianie błędnego PIN-u może doprowadzić do blokady karty.
- Przy `TRANSPORT`, `TIMEOUT` lub `PROTOCOL` podczas wysyłki wynik może być nieznany. Przed ponowieniem sprawdź, czy modem przyjął wiadomość. Duplikat może powstać także wtedy, gdy problem wystąpił podczas zamykania połączenia.
- Gdy kilka zadań współdzieli jeden modem, serializuj operacje poza biblioteką. Własny adapter może otrzymać `deviceClose()` także po nieudanym otwarciu, więc zamykanie powinno być bezpieczne dla nieaktywnego połączenia.

Pełną tabelę kodów błędów, migrację z gałęzi dev oraz procedurę testu sprzętowego znajdziesz w [README](../README.md). Odpowiedzialności poszczególnych metod są opisane przy ich sygnaturach w `src/`.
