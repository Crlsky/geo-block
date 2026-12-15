# Task 06 — Obszary żądania i silnik reguł

Status: done · Budżet: ~22k tokenów · Zależności: 05

## Cel
Żądanie HTTP jest klasyfikowane do obszaru (frontend, WooCommerce, AJAX, REST, login,
wp-admin, feedy, sitemap, cron), a kraj + tryb + lista krajów dają decyzję
Allow/Block/Unknown. Wszystko bez efektów ubocznych — klasy czyste i testowalne.

## Kontekst
D1 i Q6 wymagają osobnego przełącznika dla każdego obszaru (łącznie z loginem i REST).
D4/Q5: brak kraju → `fail_mode` (open/closed). D6: allow i block. Decyzja zapada raz,
ale obszar bywa znany dopiero na `template_redirect` (tagi warunkowe) — dlatego
`AreaResolver` dostaje gotowy `RequestContext`, a nie sam czyta superglobale.

## Zakres plików
- `src/Rules/Decision.php` — `enum Decision: string { case Allow; case Block; case Unknown; }`.
- `src/Rules/RequestContext.php` — readonly value object:
  `bool $isAdmin, bool $isAjax, bool $isRest, bool $isCron, bool $isLogin, bool $isFeed,
  bool $isSitemap, bool $isWooCommerce, string $requestUri`. Budowany w `Gatekeeper`
  z funkcji WP, wstrzykiwany do resolvera.
- `src/Rules/AreaResolver.php` — `public static function resolve( RequestContext $ctx ): string`
  zwraca jedną z nazw: `rest`, `ajax`, `login`, `admin`, `cron`, `sitemap`, `feeds`,
  `woocommerce`, `frontend`. Kolejność priorytetów: rest → ajax → cron → login → admin →
  sitemap → feeds → woocommerce → frontend. Nieznany obszar → `frontend` (bezpieczna
  domyślna reguła).
- `src/Rules/RuleEvaluator.php` — czysta klasa:
  - `public static function evaluate( ?string $country, string $mode, array $allowedOrBlocked, string $failMode ): Decision`
  - `null`/pusty kraj → `failMode === 'closed' ? Block : Allow` (z rozróżnieniem w logu).
  - `allow`: kraj w liście → `Allow`, poza → `Block`.
  - `block`: kraj w liście → `Block`, poza → `Allow`.
  - Kraj normalizowany do uppercase; tryb nieznany → traktuj jak `allow` (fail-safe dla listy).
- `tests/unit/RuleEvaluatorTest.php` i `tests/unit/AreaResolverTest.php`.

## Macierz egzekwowania (do wykorzystania w 07)

| Obszar | Hook | Uwagi |
|--------|------|-------|
| frontend | `template_redirect` p0 | strony, wpisy, archiwa |
| woocommerce | `template_redirect` p0 | `is_woocommerce()`, `is_cart()`, `is_checkout()`, `is_account_page()` |
| feeds | `template_redirect` p0 | `is_feed()` |
| sitemap | `template_redirect` p0 | `get_query_var('sitemap')` / `is_sitemap()` |
| ajax | `init` p1 | `wp_doing_ajax()` — brak wyjścia przed hookiem |
| login | `login_init` | także `wp-login.php?action=…` |
| rest | `rest_pre_dispatch` | zwraca `WP_Error` 403 (D2) |
| admin | `admin_init` | anonimowi trafiają na login (obsłużony osobno) |
| cron | `init` p1 | `wp_doing_cron()` |

## Kroki
1. `Decision` i `RequestContext` — bez zależności od WP.
2. `AreaResolver` — czysta funkcja na flagach; testy na kombinacjach (ajax+rest, admin+ajax).
3. `RuleEvaluator` — testy na 12 przypadkach: allow/block × kraj w liście/poza/null,
   fail open/closed, wielkość liter, pusta lista (allow + pusta lista = wszyscy blokowani).
4. Podłącz w `Gatekeeper` (task 07): obszar → `Settings::area($area)` → jeśli wyłączony,
   `Allow` bez lookupu kraju (oszczędność).

## Weryfikacja
- Testy jednostkowe zielone (bez bootstrapu WP).
- Ręcznie: `RuleEvaluator::evaluate('DE','allow',['PL'],'open')` → `Block`;
  `evaluate(null,'allow',['PL'],'open')` → `Allow`;
  `evaluate(null,'allow',['PL'],'closed')` → `Block`.
- `AreaResolver` dla `isRest=true, isAjax=true` → `rest`.
- `phpcs` czysty.

## Uwagi
- Nie dodawaj tu zapytań do bazy ani `get_option` — konfiguracja wchodzi parametrem.
- WooCommerce: jeśli funkcje WC nie istnieją, obszar `woocommerce` nigdy nie wystąpi.
- REST: decyzja o 403 zamiast redirectu należy do warstwy odpowiedzi (task 08), nie tutaj.

## Realizacja (notatki)

- `Rules\Decision`: enum string `allow` / `block` / `unknown`; `RuleEvaluator` zwraca
  na razie tylko `Allow` lub `Block` — `Unknown` zostaje w kontrakcie dla warstwy
  wyżej (decyzje odroczone), zgodnie z przypadkami z zadania.
- `Rules\RequestContext`: readonly value object z polami z zadania; flagi mają
  domyślnie `false`, a `requestUri` `''`, więc testy mogą ustawiać tylko potrzebne
  nazwane argumenty. Budowa z funkcji WordPress (`fromWordPress()`) zostaje w tasku 07.
- `Rules\AreaResolver`: czysta funkcja po flagach; priorytet
  rest → ajax → cron → login → admin → sitemap → feeds → woocommerce → frontend.
- `Rules\RuleEvaluator`: kraj i lista normalizowane (`trim` + uppercase), pusta lista
  w trybie allow blokuje wszystkich, w trybie block przepuszcza wszystkich; nieznany
  tryb traktowany jak allow; `fail_mode=closed` (bez względu na wielkość liter) blokuje
  nieznany kraj, każda inna wartość przepuszcza; wpisy listy inne niż string są ignorowane.
- `phpcs.xml.dist`: wyłączone dwa snify `ValidVariableName` (VariableNotSnakeCase
  i UsedPropertyNotSnakeCase) z komentarzem — nazwy pól w `RequestContext`
  i parametry `RuleEvaluator` są częścią API z zadania (isRest, requestUri,
  allowedOrBlocked, failMode) i idą za camelCase z D11, jak wcześniej metody.
- Testy: `AreaResolverTest` (4 metody: default frontend, każda flaga osobno, pełna
  kolejność priorytetów, rest ponad ajax+admin) i `RuleEvaluatorTest` (8 metod,
  w tym przykłady ręczne z zadania, pusta lista, wielkość liter, nieznany tryb,
  nie-stringowe wpisy listy).
- Weryfikacja: `php -l` czysty, `phpcs` 0 błędów / 0 ostrzeżeń, 95 testów zielonych
  na PHP 8.1 i 8.5.
