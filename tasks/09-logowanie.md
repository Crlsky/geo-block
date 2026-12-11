# Task 09 — Logowanie blokad i retencja

Status: todo · Budżet: ~22k tokenów · Zależności: 07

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
