# Task 02 — Ustawienia: schema, defaults, sanitacja

Status: done · Budżet: ~24k tokenów · Zależności: 01

## Cel
Jedno źródło prawdy dla konfiguracji: array `geob_settings` z typowanym dostępem,
domyślnymi wartościami, walidacją całości i migracjami wersji. Bez UI — UI to task 03.

## Kontekst
Decyzje D1–D14 w HERMES.md definiują wszystkie klucze. Sanitacja musi być odporna na
brakujące klucze (stare wersje opcji) i na śmieciowe wartości (np. `mode=xyz`,
kraj `pl` pisany małymi literami, CIDR `10.0.0.0/33`).

## Zakres plików
- `src/Settings/Settings.php`:
  - `const OPTION = 'geob_settings'`, `const VERSION_OPTION = 'geob_settings_version'`,
    `const SCHEMA_VERSION = 1`.
  - `public static function defaults(): array` — dokładnie zgodne z tabelą w HERMES.md.
  - `public static function all(): array` — `wp_parse_args( get_option(...), defaults() )`,
    zagnieżdżone `areas`/`bypass` scalane rekurencyjnie.
  - Gettery typowane: `enabled(): bool`, `mode(): string`, `countries(): array`,
    `redirectUrl(): string`, `fallbackStatus(): int`, `area(string $name): bool`,
    `bypassLoggedIn(): bool`, `bypassCapability(): string`, `trustedIps(): array`,
    `searchBots(): bool`, `failMode(): string`, `logEnabled(): bool`,
    `retentionDays(): int`, `dbPath(): string`.
  - `public static function update(array $data): bool` — sanityzacja + zapis + migracja.
  - `public static function installDefaults(): void` — zapisuje domyślne tylko gdy opcji brak
    (idempotentne).
  - `public static function maybeMigrate(): void` — porównanie wersji ze schematem.
- `src/Settings/Sanitizer.php`:
  - `public static function sanitize(array $input): array` — start od `defaults()`,
    nadpisanie tylko poprawnymi wartościami; nieznane klucze odrzucane.
  - Walidacje: `mode ∈ {allow,block}`, `fail_mode ∈ {open,closed}`, `fallback_status ∈ {403,404}`,
    `countries` — tylko kody z `CountryList` (task 05 dostarczy listę; do tego czasu
    prywatna stała z ISO2 — patrz uwaga), `bypass.capability` — `sanitize_key` + regex
    `^[a-z_]+$`, `trusted_ips` — każdy wpis przez `IpMatcher` (task 04; tu zaślepka
    `filter_var` + regex CIDR), `log_retention_days` — `absint` i `min(365, max(1, n))`,
    `db_path` — `sanitize_text_field` + rozszerzenie `.mmdb` + musi być w `wp-content/uploads`
    (sprawdzenie `realpath` dopiero przy użyciu w 05; tu walidacja tekstowa).
  - `redirect_url` — `esc_url_raw`, schemat http/https, puste dozwolone.
  - `areas` — tylko znane nazwy, wartości `bool`.
- `tests/unit/SanitizerTest.php` — przypadki: śmieci, puste, częściowe, XSS w URL,
  zły CIDR, `retention` poza zakresem, kod kraju nieistniejący.

## Kroki
1. Zdefiniuj `defaults()` 1:1 z HERMES.md (uwaga: `areas` wszystkie `true`,
   `bypass.search_bots` również `true` — decyzja właściciela: boty przepuszczane).
2. Napisz `sanitize()` tak, by zawsze zwracał pełną, poprawną strukturę.
3. Gettery czytają raz na żądanie i memoizują w statycznej właściwości.
4. `maybeMigrate()` uruchamiany na `plugins_loaded` (w `Plugin::boot`), dopisuje brakujące
   klucze bez nadpisywania wartości użytkownika.
5. Podłącz `register_setting( 'geob_settings_group', 'geob_settings', [...] )` —
   rejestracja w tasku 03, tu tylko `sanitize_callback` gotowy.

## Weryfikacja
- Testy jednostkowe `SanitizerTest` zielone (bez WP — stub `get_option`/`wp_parse_args`
  w bootstrapie testów lub funkcje wstrzykiwane; patrz task 11).
- Ręcznie w `wp shell`: `Settings::all()` zwraca wszystkie klucze; `update(['mode'=>'x'])`
  pozostawia `allow`.
- `phpcs` czysty.

## Uwagi projektowe
- Lista krajów w sanitacji: do czasu taska 05 użyj prywatnej metody `allowedCountryCodes()`
  z pełną listą ISO2 (przenieś do `CountryList` w 05, żeby nie duplikować).
- Nie zapisuj `db_path` jako ścieżki względnej — normalizuj do absolutnej
  (`wp_normalize_path`).
- `geob_settings_version` aktualizuj tylko po udanym zapisie.

## Realizacja (notatki)

- `Sanitizer::sanitize()` jest totalne: zawsze zwraca pełny array, nieznane klucze odrzuca.
  Przełączniki nadpisują default **tylko gdy klucz jest obecny** — formularz w tasku 03 musi
  renderować ukryte pole `0` obok każdego checkboxa, inaczej odznaczenie nie zadziała.
  Dzięki temu `Settings::update( [ 'mode' => 'x' ] )` nie resetuje pozostałych ustawień
  (update scala dane przez `all()` i dopiero potem sanityzuje).
- `Settings::all()` memoizuje wynik w statycznej właściwości; `update()`, `maybeMigrate()`
  i `installDefaults()` unieważniają cache. Filtr `geob_settings` działa na scalonym array.
- `Sanitizer::COUNTRY_CODES` to pełna lista ISO2 (249 kodów) jako string — w tasku 05
  przenosimy ją do `Geo\CountryList` razem z nazwami PL.
- phpcs: wyłączony `WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid`
  (camelCase API z D11: `defaults()`, `installDefaults()`, `maybeMigrate()`), reszta
  WordPress + WordPress-Extra bez błędów.
- `vendor/` **nie** jest w repo (`.gitignore`); w repo jest `composer.lock`. Do decyzji
  przed taskiem 13: albo commit produkcyjnego `vendor/`, albo release zip z `--no-dev`.
  Architektura w HERMES.md mówi „vendor commitowane” — świadome odstępstwo do potwierdzenia.
- Testy: `tests/unit/SanitizerTest.php` (23 przypadki) + `tests/unit/SettingsTest.php`
  (10 przypadków), stuby WP w `tests/stubs/wp-functions.php`. Zielone na PHP 8.1 i 8.5.

Weryfikacja (host nie ma composera, wszystko przez docker):

```
docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$PWD":/app -w /app composer:2 install
docker run --rm --entrypoint php -v "$PWD":/app -w /app composer:2 vendor/bin/phpcs
docker run --rm --entrypoint php -v "$PWD":/app -w /app composer:2 vendor/bin/phpunit
docker run --rm -v "$PWD":/app -w /app php:8.1-cli php vendor/bin/phpunit
```

