# Task 09 — Logowanie blokad i retencja

Status: done · Budżet: ~22k tokenów · Zależności: 07

## Cel
Opcjonalny log zablokowanych żądań w dedykowanej tabeli: pełny IP, kraj, obszar, URI, UA,
powód. Retencja 30 dni (konfigurowalna), podgląd w panelu, czyszczenie cronem.
Domyślnie wyłączony (D8/Q8, RODO).

## Kontekst
Tabela `{prefix}geob_log` (prefiks `geob_`). Zapis tylko dla `Decision::Block` i tylko gdy
`log_enabled`. Log nie może blokować odpowiedzi — błąd zapisu jest połykany (ale widoczny
w `db-check`).

## Zakres plików
- `src/Log/LogInstaller.php`:
  - `public static function install(): void` — `dbDelta()` z `$wpdb->get_charset_collate()`,
    `KEY created_at (created_at)`, `KEY country (country)`, silnik InnoDB;
    zapis `geob_db_version` (const `SCHEMA_VERSION = 1`).
  - `public static function maybeUpgrade(): void` — uruchamiane na `plugins_loaded`,
    porównuje `geob_db_version`.
  - `public static function tableName(): string` — `$wpdb->prefix . 'geob_log'`.
- `src/Log/Logger.php`:
  - `public static function log( array $entry ): void` — guard `Settings::logEnabled()`,
    buduje wiersz z `Gatekeeper` (ip, country, area, uri, ua, reason), filtr `geob_log_entry`,
    `$wpdb->insert` z formatami; UA przycięty do 255, URI bez query dłuższego niż 255.
  - IP zapisywane w pełni (decyzja Q8) — bez hashowania.
  - `public static function logUnknownCountry()` i `logMissingDb()` — skróty dla powodów.
- `src/Log/LogRepository.php`:
  - `latest( int $limit = 50, int $offset = 0 ): array`,
  - `count(): int`, `countByCountry(): array` (na potrzeby podglądu),
  - `deleteOlderThan( int $days ): int` — `$wpdb->query( $wpdb->prepare(...) )`,
  - `truncate(): void`.
- `src/Log/Cleanup.php`:
  - `schedule(): void` — `wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'geob_daily_cleanup' )`,
  - `unschedule(): void` — `wp_clear_scheduled_hook('geob_daily_cleanup')`,
  - `run(): void` — usuwa wpisy starsze niż `Settings::retentionDays()`, przy `log_enabled=false`
    i tak czyści (retencja obowiązuje niezależnie od przełącznika).
- `src/Admin/LogPage.php` — podstrona `tools.php?page=geo-block-log`:
  tabela 50 ostatnich wpisów, paginacja `paginate_links`, kolumny IP/kraj/obszar/URI/UA/data,
  przycisk „Wyczyść log” (POST + nonce + `manage_options`), licznik łącznie i per kraj.
  Link z panelu ustawień. URI i UA przez `esc_html`, IP przez `esc_html`.
- `src/Plugin.php` — rejestracja: aktywacja → `LogInstaller::install()` + `Cleanup::schedule()`,
  deaktywacja → `Cleanup::unschedule()` (tabela zostaje), `plugins_loaded` → `maybeUpgrade()`.
- `uninstall.php` — `DROP TABLE IF EXISTS {prefix}geob_log`, `wp_clear_scheduled_hook`.

## Kroki
1. `dbDelta` z dokładnym SQL (jedna instrukcja `CREATE TABLE`, zgodna z tabelą w HERMES.md).
2. Podłącz `Logger::log()` w `Responder::blocked()` — po decyzji, przed `exit`.
3. Cron: dodaj `add_action('geob_daily_cleanup', [Cleanup::class, 'run'])`.
4. Panel logów: `add_management_page`, brak edycji wpisów (tylko odczyt i czyszczenie).
5. Sprawdź, że przy `log_enabled=false` nie ma ani jednego `INSERT`.

## Weryfikacja
- Aktywacja tworzy tabelę: `wp db query "DESCRIBE wp_geob_log"` — kolumny zgodne ze spec.
- `log_enabled=true`, kraj `DE` zablokowany → 1 wpis z poprawnym IP/krajem/obszarem.
- `log_enabled=false` → tabela pusta po żądaniu.
- `log_retention_days=1` + wpis z datą sprzed 2 dni → `wp geob clear-log --older-than=1`
  lub cron usuwa wpis.
- Deinstalacja: tabela i cron znikają.
- `phpcs` czysty; SQL wyłącznie przez `prepare()`/`insert()`.

## Uwagi
- RODO: nie loguj nagłówków poza UA; nie loguj query stringa (może zawierać e-maile).
- `truncate()` tylko z panelu/CLI i tylko po nonce/capability.
- Retencja liczy się od `created_at` w UTC (`current_time('mysql', true)`).

## Realizacja (notatki)

- `Log\LogInstaller`: `install()` tworzy tabelę `{prefix}geob_log` przez `dbDelta()`
  (id, created_at, ip, country, area, request_uri, user_agent, reason; klucze
  created_at i country; InnoDB; `get_charset_collate()`), zapisuje `geob_db_version=1`;
  `maybeUpgrade()` instaluje tylko gdy wersja w opcji jest niższa; `tableName()`.
- `Log\Logger`: guard `Settings::logEnabled()` i `Decision::Block` z `Gatekeeper`;
  buduje wiersz z getterów Gatekeepera (`ip`, `country`, `area`, `requestUri`,
  `reason`), `created_at` z `current_time('mysql', true)`; URI bez query, URI i UA
  przycinane do 255; UA przez `sanitize_text_field(wp_unslash(...))`; filtr
  `geob_log_entry` może zmieniać tylko znane kolumny; `$wpdb->insert` z 7×`%s`,
  wyjątki połykane. Skróty `logUnknownCountry()` i `logMissingDb()`.
- `Log\LogRepository`: `latest()` (ORDER BY created_at DESC, id DESC, LIMIT/OFFSET),
  `count()`, `countByCountry()` (mapa kod => liczba), `deleteOlderThan()` z cut-offem
  UTC liczonym od `current_time` i `prepare()`, `truncate()`. Bezpośrednie zapytania
  do własnej tabeli mają uzasadnione `phpcs:ignore` (DirectQuery/NoCaching/PreparedSQL).
- `Log\Cleanup`: `schedule()` (`wp_schedule_event(time()+HOUR_IN_SECONDS, 'daily',
  'geob_daily_cleanup')`), `unschedule()` (`wp_clear_scheduled_hook`), `run()` woła
  `deleteOlderThan(Settings::retentionDays())` niezależnie od `log_enabled`.
- `Admin\LogPage`: strona `tools.php?page=geo-block-log` (`manage_options`), 50 wpisów
  na stronę, kolumny IP/kraj/obszar/URI/UA/data, licznik łączny i per kraj, paginacja
  `paginate_links`, przycisk „Clear log” (POST na `admin-post.php`, action
  `geob_clear_log`, nonce + capability w `handleClear()`); wszystko escapowane.
  Link „View block log” dodany w panelu ustawień.
- `Plugin.php`: aktywacja → `LogInstaller::install()` + `Cleanup::schedule()`;
  deaktywacja → `Cleanup::unschedule()` (tabela zostaje); `plugins_loaded` →
  `LogInstaller::maybeUpgrade()`; hook `geob_daily_cleanup` → `Cleanup::run()`;
  `LogPage::register()`. `Responder::blocked()` woła `Logger::log()` po `do_action`
  i przed odpowiedzią. `uninstall.php` usuwa opcje, tabelę (`DROP TABLE IF EXISTS`)
  i cron.
- Testy (20 nowych): `LoggerTest` (6), `LogRepositoryTest` (5), `LogLifecycleTest` (5),
  `LogPageTest` (4); stub `GeobTestWpdb` w `tests/stubs/wp-db.php` i stuby
  `current_time`, `wp_schedule_event`, `wp_clear_scheduled_hook`, `dbDelta`,
  `add_management_page`, `wp_nonce_field`, `check_admin_referer`, `wp_die`,
  `wp_safe_redirect`, `paginate_links`, `wp_kses_post`.
- Weryfikacja: `php -l` czysty, `phpcs` 0 błędów / 0 ostrzeżeń, 154 testy zielone na
  PHP 8.1 i 8.5. Testy integracyjne tabeli/logów w realnym WP i panelu: task 12.
