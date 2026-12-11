# Task 13 — Dokumentacja, i18n i wydanie

Status: todo · Budżet: ~14k tokenów · Zależności: 12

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
