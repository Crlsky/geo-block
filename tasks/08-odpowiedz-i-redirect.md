# Task 08 — Odpowiedź: redirect 302 i fallback 403

Status: todo · Budżet: ~16k tokenów · Zależności: 07

## Cel
Zablokowane żądanie kończy się przewidywalnie: redirect 302 na URL z ustawień, a gdy URL
jest pusty — 403 (lub 404) z nadpisywalnym szablonem. Pętla przekierowań jest niemożliwa.

## Kontekst
D2: redirect jest podstawową reakcją; fallback to 403. D14: cel może być na tej samej
domenie, więc ścieżka celu jest wykluczona z blokady, a parametr `geob=1` działa jak
bezpiecznik. D12: brak cookie, `Cache-Control: no-store`.

## Zakres plików
- `src/Http/Redirector.php`:
  - `public static function target(): ?string` — `Settings::redirectUrl()` przefiltrowany
    przez `geob_redirect_url`; walidacja `wp_parse_url` (scheme http/https, host obecny).
  - `public static function isSameTarget( string $target, string $requestUri ): bool` —
    porównanie hosta (case-insensitive, z portem), ścieżki po `untrailingslashit`
    i zdekodowaniu; query ignorowane.
  - `public static function redirect( string $target ): void` — `nocache_headers()`,
    `wp_redirect( $target, 302 )`, `exit`. Przed `wp_redirect` dołącz `geob=1` **tylko**
    gdy cel jest w tej samej domenie (znacznik dla bezpiecznika).
- `src/Http/Responder.php`:
  - `public static function blocked( string $area, ?string $country, string $reason ): void`
    — decyduje: same-host target wykluczony → nie blokuj; `geob=1` obecne → nie
    przekierowuj ponownie; `redirect_url` puste → `renderError()`.
  - `private static function renderError(): void` — `status_header( Settings::fallbackStatus() )`,
    `nocache_headers()`, `header('X-Robots-Tag: noindex, nofollow')`,
    `header('Content-Type: text/html; charset=utf-8')`, include szablonu, `exit`.
  - `public static function templatePath(): string` — `locate_template('geo-block/blocked.php')`
    → `templates/blocked.php` z pluginu; filtr `geob_blocked_template`.
  - Komunikat: `geob_blocked_message` (domyślnie `__('This website is not available in your region.', 'geo-block')`),
    escapowany w szablonie.
- `templates/blocked.php` — samodzielny HTML5 (bez zależności od motywu): nagłówek,
  komunikat, `lang` z `get_bloginfo('language')`, style inline minimalne, link do strony głównej.
- `src/Plugin.php` — podpięcie `Responder` do `Gatekeeper` (zamiast placeholdera).

## Kroki
1. Walidacja URL: odrzuć `javascript:`, `data:`, względne bez hosta, `ftp:`; puste → fallback.
2. Normalizacja porównania same-host: `home_url()` host + port, lowercase, IDN bez zmian.
3. Bezpiecznik pętli: jeśli `$_GET['geob'] === '1'` i decyzja to `Block` → renderError
   (nie redirect), żeby nigdy nie zapętlić.
4. Fallback 403/404: status z ustawień, ale zawsze `no-store`.
5. Szablon: `esc_html` na komunikacie, brak `wp_head()` (nie ładujemy motywu — szybciej
   i odporniej na błędy motywu); `bloginfo('name')` escapowane.

## Weryfikacja
- allow + `['PL']`, kraj `DE`, `redirect_url = https://example.com/blocked` → 302,
  `Location: https://example.com/blocked`, nagłówek `Cache-Control` zawiera `no-store`.
- `redirect_url = ''` → 403, treść zawiera komunikat, `X-Robots-Tag: noindex`.
- `fallback_status = 404` → 404 z tym samym szablonem.
- `redirect_url` = bieżąca strona (same host, ta sama ścieżka) → żądanie **nie** jest
  przekierowywane (200), brak pętli.
- `redirect_url = /blocked` (ta sama domena, inna ścieżka) → `/blocked` dostępne dla
  zablokowanego kraju (wykluczenie działa), ale `/?geob=1` → 403 bez redirectu.
- `redirect_url = javascript:alert(1)` → odrzucone, fallback 403.
- `phpcs` czysty.

## Uwagi
- `wp_redirect` zamiast `wp_safe_redirect` jest świadomą decyzją (D14) — walidacja URL
  odbywa się przed wywołaniem.
- Nie dodawaj `exit` w testach jednostkowych — `redirect()` testuj przez `wp_redirect` mock
  lub testy e2e (task 12).
- Szablon nie może wywoływać `get_header()` — awaria motywu nie może psuć komunikatu.
