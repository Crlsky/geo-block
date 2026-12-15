# Task 05 — Geolokalizacja MaxMind GeoLite2

Status: done · Budżet: ~22k tokenów · Zależności: 04

## Cel
Z IP powstaje kod kraju (ISO2) albo `null` z konkretnym powodem. Baza jest walidowana,
a jej brak/starość nie może wywalić serwisu (D3, D4, D7).

## Kontekst
`geoip2/geoip2` wymaga `maxmind-db/reader`. Plik `.mmdb` wgrywa człowiek do
`wp-content/uploads/geo-block/` (decyzja Q7): brak klucza licencyjnego, brak auto-pobierania.
`GeoLite2-Country.mmdb` to ~6 MB i nie może być commitowany.

## Zakres plików
- `src/Geo/DatabaseLocator.php`:
  - `public static function resolve(): ?string` — kolejność: `Settings::dbPath()` →
    domyślne `{uploads}/geo-block/GeoLite2-Country.mmdb`.
  - `public static function isAllowedPath( string $path ): bool` — rozszerzenie `.mmdb`,
    `realpath()` istnieje, prefiks `realpath( wp_get_upload_dir()['basedir'] )`,
    odrzucenie `..` i symlinków poza uploads.
  - `public static function ensureDirectory(): void` — tworzy katalog + `.htaccess`
    (`Require all denied` / `Deny from all`) + `index.php` z ciszą (bezpieczeństwo 4).
- `src/Geo/DatabaseStatus.php` (value object):
  - `exists`, `readable`, `path`, `size`, `modifiedAt`, `ageDays`, `isFresh( int $days = 30 )`.
  - `public static function inspect( ?string $path = null ): self` — bez otwierania czytnika.
- `src/Geo/CountryResolverInterface.php`:
  - `public function resolve( string $ip ): ?string` — ISO2 uppercase lub `null`.
  - `public function lastError(): ?string` — `vendor_missing`, `db_missing`, `db_corrupt`,
    `not_found`, `private_ip`.
- `src/Geo/MaxMindResolver.php`:
  - Lazy `GeoIp2\Database\Reader` w statycznej właściwości, tworzony raz.
  - `resolve()`: walidacja IP → prywatne/zarezerwowane → `null` + `private_ip`;
    brak klasy `Reader` (brak vendora) → `null` + `vendor_missing`; brak pliku →
    `db_missing`; wyjątek czytnika → `db_corrupt`; brak kraju w bazie → `not_found`.
  - Filtr `geob_resolved_country` (wartość, IP) — umożliwia testy e2e bez podmiany bazy
    i podpięcie innego źródła w przyszłości.
- `src/Geo/CountryList.php`:
  - `public static function all(): array` — `['PL' => 'Polska', …]`, pełne ISO 3166-1 alpha-2.
  - `public static function exists( string $code ): bool`, `name( string $code ): string`.
  - Nazwy PL na potrzeby panelu; klucz zawsze uppercase.

## Kroki
1. `DatabaseStatus::inspect()` — licz `ageDays` z `filemtime`, bez `mime_content_type`.
2. `MaxMindResolver` — memoizacja wyniku per IP w tablicy (rozmiar ograniczony do ~32 wpisów
   na żądanie; w praktyce 1 wpis).
3. Podłącz filtr `geob_resolved_country` także w miejscu, gdzie kraj jest brany do decyzji
   (task 06/07) — filtr działa przed regułami.
4. Wygeneruj `CountryList` (jednorazowo skryptem lub ręcznie) — bez zewnętrznego API
   w runtime; kod kraju walidowany w `Sanitizer`.

## Weryfikacja
- Brak vendora → `resolve()` zwraca `null`, `lastError() = vendor_missing`, brak fatala.
- Brak pliku → `db_missing`; uszkodzony plik (np. `echo x > test.mmdb`) → `db_corrupt`.
- IP prywatne `192.168.1.1` → `null` + `private_ip`, bez wyjątku czytnika.
- Publiczne IP (np. `8.8.8.8`) z prawidłową bazą → `US`.
- `DatabaseLocator::isAllowedPath( '/etc/passwd' )` → false; `uploads/../wp-config.php` → false.
- Katalog uploads/geo-block ma `.htaccess` i `index.php` po `ensureDirectory()`.
- `phpcs` czysty; testy jednostkowe `CountryList` i `DatabaseStatus` (z `vfsStream` lub
  plikami tymczasowymi w `tests/tmp`).

## Uwagi
- Nie pobieraj bazy automatycznie (D7/Q14). Panel i CLI tylko raportują.
- Czytnik trzymaj w `try/catch` na `\Throwable` — uszkodzona baza nie może wywalić strony.
- Nie zapisuj w opcjach wyniku lookupu — brak trwałego cache (wydajność w HERMES.md).

## Realizacja (notatki)

- `Geo\DatabaseLocator`: `resolve()` bierze ścieżkę z `Settings::dbPath()` tylko gdy
  przechodzi sprawdzenie tekstowe (`.mmdb`, brak `..`, prefiks uploads); inaczej wraca
  do domyślnej `{uploads}/geo-block/GeoLite2-Country.mmdb`. `isAllowedPath()` dodatkowo
  wymaga istniejącego pliku i porównuje `realpath()` z `realpath()` uploads — symlink
  wyprowadzający poza uploads jest odrzucany. `ensureDirectory()` tworzy katalog,
  `.htaccess` (osobne reguły Apache 2.4 `Require all denied` i 2.2 `Deny from all`
  w `<IfModule>`) oraz `index.php`; jest wywoływane w `Plugin::activate()`.
- `Geo\CountryResolverInterface`: `resolve(string $ip): ?string` oraz
  `lastError(): ?string`. Poza pięcioma kodami z zadania resolver zwraca też
  `invalid_ip` dla danych spoza `IpMatcher::normalize()`.
- `Geo\MaxMindResolver`: walidacja IP → `ClientIp::isPrivate()` → `vendor_missing`
  (gdy brak klasy `GeoIp2\Database\Reader`) → `db_missing` (brak ścieżki, pliku,
  uprawnień lub ścieżka odrzucona przez locator) → `db_corrupt` (wyjątek konstruktora
  lub lookupu) → `not_found` (brak kraju / `isoCode` null / adres spoza bazy).
  Statyczny `Reader` jest otwierany raz na kanoniczną ścieżkę i zamykany przy zmianie
  pliku; nieudane otwarcie jest pamiętane per ścieżka, żeby nie powtarzać go w żądaniu.
  Wynik per IP jest memoizowany w instancji (limit 32 wpisy).
- Filtr `geob_resolved_country( ?string $country, string $ip )` jest wołany na końcu
  `resolve()`, także dla nieudanych lookupów i IP prywatnych — dzięki temu e2e działa
  bez bazy (np. `geob_test_country`). Wynik filtra jest normalizowany do uppercase
  ISO2; niepoprawny typ/śmieć jest ignorowany. Task 06/07 korzysta z resolvera, więc
  filtr działa przed regułami.
- `CountryList` i `DatabaseStatus` pochodzą z taska 03 i nie były zmieniane.
- Testy: `DatabaseLocatorTest` (8 metod: domyślna ścieżka, konfigurowana, odrzucenie
  poza uploads, brak uploads, `isAllowedPath` dla pliku/../ścieżek zewnętrznych,
  symlink poza uploads, `ensureDirectory` z guardami) i `MaxMindResolverTest`
  (9 metod: private/invalid/missing/corrupt, filtr i jego nadpisanie, memoizacja,
  subprocess bez vendora, realna baza z `db/GeoLite2-Country.mmdb` — test pomijany,
  gdy lokalny fixture jest nieobecny).
- Weryfikacja: `php -l` czysty, `phpcs` 0 błędów / 0 ostrzeżeń, 83 testy zielone na
  PHP 8.1 i 8.5. Realna baza: `8.8.8.8` → `US`; uszkodzony plik → `db_corrupt`;
  brak pliku → `db_missing`; `192.168.1.1` → `private_ip`; brak vendora w osobnym
  procesie → `vendor_missing` bez fatala; `/etc/passwd` i `uploads/../…` → `false`.
