# Task 10 — Diagnostyka: admin notices i WP-CLI

Status: todo · Budżet: ~16k tokenów · Zależności: 09

## Cel
Administrator zawsze wie, czy plugin działa i czego mu brakuje: brak vendora, brak/stara
baza `.mmdb`, ryzyko blokady loginu, `fail_mode=closed` bez bazy. Plus komendy WP-CLI do
sprawdzenia stanu bez wchodzenia w panel.

## Kontekst
D4/Q5: `fail_mode=closed` + brak bazy = cały serwis zablokowany. Q14: brak auto-aktualizacji,
więc wiek pliku musi być widoczny. D1: login domyślnie włączony, co grozi odcięciem personelu.

## Zakres plików
- `src/Admin/AdminNotice.php`:
  - `register()` — `admin_notices` + `network_admin_notices` (bez wsparcia multisite,
    ale bez fatala).
  - Notice (tylko `manage_options`, dismissible poza krytycznymi):
    1. **Krytyczny** (niedismissible): brak `vendor/autoload.php` → „uruchom composer install”.
    2. **Krytyczny**: brak pliku bazy → „wgraj GeoLite2-Country.mmdb do …” + link do ustawień.
    3. **Krytyczny**: `fail_mode=closed` i brak bazy → „cały ruch poza bypassem jest blokowany”.
    4. **Ostrzeżenie**: baza starsza niż 30 dni → data `filemtime`, instrukcja podmiany pliku.
    5. **Ostrzeżenie**: `areas.login` włączone i `trusted_ips` puste → ryzyko odcięcia personelu.
  - Każdy notice escapowany, teksty przez `esc_html__()`, klasy `notice notice-error|warning`.
- `src/Cli/Command.php`:
  - `WP_CLI::add_command('geob', Command::class)` pod `defined('WP_CLI')`.
  - `status` — tabela: enabled, mode, liczba krajów, obszary włączone, fail_mode,
    bypass botów, ścieżka bazy + wiek + `isFresh`, `vendor` obecny, liczba wpisów w logu.
  - `lookup <ip>` — kraj z `MaxMindResolver` lub powód błędu; ostrzeżenie gdy IP prywatne.
  - `db-check` — walidacja ścieżki (poza uploads?), istnienie, czytelność, wiek, testowy
    odczyt dla `8.8.8.8`; kod wyjścia 1 przy problemie (do monitoringu).
  - `clear-log [--older-than=<dni>]` — domyślnie wszystko; potwierdzenie `WP_CLI::confirm`.
  - `bypass <ip>` — czy dany IP jest przepuszczany (trusted IP / capability nie dotyczy CLI).
- `src/Plugin.php` — rejestracja `AdminNotice::register()` i CLI.

## Kroki
1. Notice licz stan z `DatabaseStatus::inspect()` — bez otwierania czytnika.
2. Nie pokazuj notice poza ekranami WP, w których mają sens (wszystkie ekrany admina —
   krytyczne muszą być widoczne wszędzie).
3. CLI: wyjście przez `WP_CLI\Utils\format_items`, kody wyjścia zgodne z konwencją
   (0 sukces, 1 błąd).
4. `db-check` nie może tworzyć katalogu ani pliku — tylko czytać.

## Weryfikacja
- Usuń `vendor/` → panel pokazuje krytyczny notice, aktywacja nie wywala się.
- Usuń `.mmdb` → notice o braku bazy; `wp geob db-check; echo $?` → `1`.
- Podmień plik na stary (`touch -d '40 days ago'`) → ostrzeżenie o wieku.
- `fail_mode=closed` + brak bazy → notice krytyczny o blokadzie.
- `wp geob status` wypisuje poprawne wartości zgodne z `wp option get geob_settings`.
- `wp geob lookup 192.168.1.1` → komunikat o prywatnym IP, nie wyjątek.
- `wp geob clear-log` bez `--yes` pyta o potwierdzenie.
- `phpcs` czysty.

## Uwagi
- Notice krytyczne nie mogą być dismissible — inaczej znikną i nikt nie zauważy blokady.
- Nie dodawaj przycisku „pobierz bazę” — Q14 wyklucza automatyczne pobieranie.
- Komendy CLI muszą działać przy wyłączonym pluginie (status ma pokazywać `enabled=false`).
