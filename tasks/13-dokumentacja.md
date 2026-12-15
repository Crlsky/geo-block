# Task 13 — Dokumentacja, i18n i wydanie

Status: done · Budżet: ~14k tokenów · Zależności: 12

## Cel
Plugin jest gotowy do wgrania na produkcję: README zgodne z rzeczywistością, tłumaczenia,
changelog, sprawdzona deinstalacja, brak pozostałości deweloperskich.

## Kontekst
`README.md` powstaje wcześniej (plan), ale musi zostać zweryfikowany względem kodu:
żadnych obietnic funkcji, których nie ma. Text domain `geo-block`, teksty źródłowe EN,
tłumaczenie PL.

## Zakres plików
- `README.md` — finalna weryfikacja: instalacja, konfiguracja krok po kroku, obszary,
  filtry, WP-CLI, RODO, ograniczenia (page cache, boty, prywatne IP), testy.
- `CHANGELOG.md` — `0.1.0` z listą funkcji i znanych ograniczeń.
- `languages/geo-block.pot` — wygenerowany `wp i18n make-pot` (kontener); jeśli brak
  WP-CLI, dopuszczalny ręczny POT z komendą do regeneracji w README.
- `languages/geo-block-pl_PL.po/.mo` — tłumaczenie PL (jeśli w repo jest gotowe).
- `readme.txt` — **nie tworzymy** (plugin prywatny, nie idzie do WP.org).
- `LICENSE` — GPL-2.0 (zgodnie z nagłówkiem).

## Kroki
1. Sprawdź każdą sekcję README z realnym zachowaniem: ścieżka bazy, domyślne ustawienia,
   lista obszarów, filtry (`geob_settings`, `geob_client_ip`, `geob_resolved_country`,
   `geob_decision`, `geob_redirect_url`, `geob_bypass`, `geob_log_entry`,
   `geob_blocked_template`).
2. Wygeneruj POT: `docker compose exec php wp i18n make-pot /var/www/html/wp-content/plugins/geo-block`.
3. Sprawdź nagłówek pluginu: wersja, `Requires at least 6.4`, `Requires PHP 8.1`,
   `Text Domain: geo-block`, `Domain Path: /languages`.
4. Deinstalacja na czystej kopii: aktywuj → ustaw opcje → deaktywuj → usuń plugin →
   sprawdź brak `geob_*` w `wp_options`, brak tabeli, brak cronów.
5. Finalny przebieg: `phpcs`, `phpunit`, e2e smoke (3 scenariusze), przegląd `TODO`/`FIXME`.
6. Tag `v0.1.0` i wpis w changelogu.

## Weryfikacja
- README: wszystkie komendy da się wykonać bez edycji (poza własnym IP/URL).
- POT zawiera wszystkie napisy z `src/` i `templates/`; brak tekstów bez domeny.
- Deinstalacja nie zostawia śmieci (wynik `wp db query "SHOW TABLES LIKE '%geob%'"` pusty,
  `wp option list --search='geob_*'` pusty, `wp cron event list` bez `geob_daily_cleanup`).
- `git status` czysty, brak plików `.mmdb`, logów, `tests/.phpunit.cache`.

## Uwagi
- Nie dokumentuj funkcji „planowanych” jako istniejących — README opisuje stan kodu.
- Znane ograniczenia muszą być w README jawnie: brak wsparcia page cache/CDN, brak
  multisite, brak auto-aktualizacji bazy, bypass botów oparty na UA (domyślnie włączony,
  łatwy do podszycia).

## Realizacja (notatki)

- `README.md`: status wydania 0.1.0, usunięte odniesienia „(plan)”, dodane tworzenie
  tabeli/crona przy aktywacji, sekcja deinstalacji, `geob_blocked_message` i poprawione
  sygnatury `geob_client_ip` (2 arg.) / `geob_decision` (`Decision`, 2 arg.),
  przykłady WP-CLI (`--older-than`, `--yes`), odsyłacz do `tests/README.md`, notka o
  ograniczeniach lokalnego obrazu (Apache `AllowOverride None`, MySQL 9.2 vs latest)
  i struktura z `src/Support/`, `languages/`, stubami testów. Dopisano jawnie, że
  repozytorium nie zawiera `vendor/` i podano komendę release.
- Podczas weryfikacji README wykryto brak podpięcia filtra `geob_decision` w kodzie:
  dodano `Gatekeeper::applyDecisionFilter()` (po `RuleEvaluator`, z fallbackiem typu
  `Decision`) i 2 testy w `GatekeeperTest` (blokada dozwolonego kraju i allow
  zablokowanego). Liczba testów wzrosła z 166 do 168.
- `languages/geo-block.pot`: wygenerowany `wp i18n make-pot` (WP-CLI 3.0.1) — 151
  napisów z `src/`, `templates/` i nagłówka; brak tekstów bez domeny (PHPCS i18n czysty).
- `languages/geo-block-pl_PL.po` + `.mo`: pełne tłumaczenie PL (151/151, sprawdzone
  `wp geob status` w pl_PL pokazuje polskie etykiety); `.mo` wygenerowany
  `wp i18n make-mo`.
- `CHANGELOG.md` 0.1.0 z funkcjami i ograniczeniami; `LICENSE` — pełny tekst
  GNU GPL v2 (`/usr/share/common-licenses/GPL-2`, zgodnie z nagłówkiem
  `GPL-2.0-or-later`); `readme.txt` nie tworzono (plugin prywatny).
- Nagłówek `geo-block.php`: Version 0.1.0, Requires at least 6.4, Requires PHP 8.1,
  Text Domain `geo-block`, Domain Path `/languages` — zgodny z wymaganiami.
- Deinstalacja sprawdzona na realnym WP: `plugin deactivate geo-block` → include
  `uninstall.php` z `WP_UNINSTALL_PLUGIN` → brak opcji `geob_*`, brak tabeli
  `wp_geob_log` (`SHOW TABLES FROM empiria LIKE '%geob%'` puste), brak crona
  `geob_daily_cleanup`; ponowna aktywacja odtwarza opcje, tabelę i cron.
- Decyzja `vendor/`: pozostawiono ignorowany `/vendor/` (świadome odstępstwo
  z taska 02 od zapisu w HERMES.md „vendor commitowane”); wdrożenie z repo wymaga
  `composer install --no-dev --optimize-autoloader` albo paczki release z `vendor/`.
  README opisuje to wprost; do potwierdzenia przez właściciela przed produkcją.
- Finalny przebieg: `phpcs` 0 błędów / 0 ostrzeżeń; PHPUnit 168 testów / 1161 asercji
  zielone na PHP 8.5 i 8.1; brak `TODO`/`FIXME`/`XXX` w `src/`, `templates/`,
  `README.md`, `uninstall.php`, `geo-block.php`; `php -l` czysty; git status czysty
  (ignorowane: `.phpunit.result.cache`, `tests/.phpunit.cache/`, `vendor/`, `db/`).
  Tag `v0.1.0` utworzony na `main` po merge taska 13.
