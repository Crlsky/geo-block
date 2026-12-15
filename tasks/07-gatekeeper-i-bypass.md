# Task 07 — Gatekeeper i wyjątki

Status: done · Budżet: ~24k tokenów · Zależności: 06

## Cel
Plugin faktycznie egzekwuje reguły na froncie: IP → kraj → bypass → decyzja → akcja.
To najważniejsze zadanie — tu powstaje zachowanie widoczne dla użytkownika.

## Kontekst
Decyzje: D1 (wszystkie obszary z przełącznikami), D4 (fail_mode), D5 (bypass: capability,
zaufane IP, boty UA z przełącznikiem), D13 (`REMOTE_ADDR`), D14 (wykluczenie celu redirectu).
Bypass sprawdzamy **przed** lookupem GeoIP, żeby nie płacić za odczyt bazy dla admina.

## Zakres plików
- `src/Http/Gatekeeper.php`:
  - `public static function boot(): void` — rejestruje hooki z macierzy (task 06).
  - `private static function enforce( string $area ): void` — sekwencja:
    1. `Settings::enabled()` false → return.
    2. `Settings::area($area)` false → return (zapisz `Allow` w stanie, bez lookupu).
    3. `$ip = ClientIp::get()`; brak IP → `fail_mode` + ewentualny log `unknown_country`.
    4. `BypassChecker::shouldBypass($ip, $area)` → return.
    5. `$country = CountryResolver->resolve($ip)` (raz na żądanie, memoizacja).
    6. `RuleEvaluator::evaluate(...)` → `Allow`: return; `Block`/`Unknown`: `Responder`.
  - `private static function context(): RequestContext` — buduje flagi z `is_admin()`,
    `wp_doing_ajax()`, `defined('REST_REQUEST')`, `wp_doing_cron()`, `$pagenow`,
    `is_feed()`, `get_query_var('sitemap')`, funkcji WooCommerce, `$_SERVER['REQUEST_URI']`.
  - Stan żądania w statycznych właściwościach (ip, country, area, decision) + gettery
    na potrzeby logowania i CLI.
- `src/Http/BypassChecker.php`:
  - `shouldBypass( string $ip, string $area ): bool` — kolejno:
    obiekt `geob_bypass` (filtr, domyślnie `false`),
    `bypass.search_bots` + UA z listy (`googlebot`, `bingbot`, `duckduckbot`, `yandex`,
    `applebot`, `baidu`) — domyślnie **włączone**, jawnie oznaczone jako ochrona SEO,
    nie bezpieczeństwo;
    `bypass.logged_in` + `current_user_can( Settings::bypassCapability() )`,
    `IpMatcher::matchesAny($ip, Settings::trustedIps())`.
  - Trzeci parametr opcjonalny `array $context = []` do testów (bez `current_user_can`).
- `src/Rules/RequestContext.php` — uzupełnienie builder'a `fromWordPress()` (jeśli nie
  powstał w 06; wtedy rozszerz).
- `src/Plugin.php` — podłączenie `Gatekeeper::boot()` na `plugins_loaded`, priorytet 10.

## Kroki
1. Zaimplementuj `enforce()` dokładnie w kolejności z punktu 2 — kolejność jest częścią kontraktu.
2. Zarejestruj hooki: `template_redirect` (p0), `init` (p1, tylko AJAX/cron), `login_init`,
   `admin_init`, `rest_pre_dispatch` (filtr).
3. REST: `add_filter('rest_pre_dispatch', …)` — przy `Block` zwróć
   `new WP_Error('geob_blocked', __('Access restricted by geographic location.', 'geo-block'), ['status' => 403])`.
4. Ustaw stan (`self::$state`) przed wywołaniem odpowiedzi, żeby logger (task 09) miał
   pełne dane: ip, country, area, reason.
5. Pozostaw `Responder` jako interfejs/placeholder — implementacja w 08.

## Weryfikacja
- Ręcznie z filtrem `geob_resolved_country => 'DE'`, ustawienia: allow + `['PL']` + redirect:
  - `GET /` → 302 na redirect (po tasku 08),
  - `GET /wp-json/wp/v2/posts` → 403 JSON,
  - `GET /wp-login.php` → 302 (obszar login, jeśli włączony).
- `geob_resolved_country => 'PL'` → 200 dla tych samych URL.
- Zalogowany admin + kraj `DE` → 200 (bypass capability).
- IP z `trusted_ips` + kraj `DE` → 200.
- Wyłączony obszar `rest` → REST działa mimo kraju `DE`.
- Wyłączony plugin → brak jakiegokolwiek lookupu (sprawdź przez `error_log` tylko w teście).
- `phpcs` czysty.

## Uwagi
- Nie wolno blokować `wp-cron.php` dla żądań lokalnych — `REMOTE_ADDR` 127.0.0.1 jest
  prywatny, więc `fail_mode=open` przepuści; przy `closed` cron się zatrzyma (udokumentuj).
- `admin_init` nie uruchamia się dla anonimowych — login obsługuje `login_init`.
- Bypass dla botów jest celowo „słaby” (UA), domyślnie **włączony** (decyzja właściciela:
  boty przepuszczane) — opis w README; test e2e: UA Googlebot + kraj DE → 200.
- Jeśli `Settings::enabled()` jest false, nie ładuj nawet klasy resolvera — wymóg wydajności.

## Realizacja (notatki)

- `Http\Gatekeeper`: `boot()` rejestruje `template_redirect` p0, `init` p1 (tylko
 ajax/cron), `login_init`, `admin_init` i filtr `rest_pre_dispatch` (1 arg).
  `evaluate()` trzyma kolejność: enabled → obszar → IP → bypass → kraj → reguła;
  wyłączony plugin/obszar i bypass nie wołają resolvera ani filtra kraju. Stan
  (`ip`, `country`, `area`, `decision`, `reason`, `requestUri`) jest dostępny przez
  gettery `ip()`, `country()`, `area()`, `decision()`, `reason()`, `requestUri()`;
  `reset()` czyści stan dla testów i długich procesów. Resolver (`MaxMindResolver`)
  jest tworzony leniwie raz na żądanie.
- Powody w stanie pod logowanie: `blocked` (znany kraj w regule), `unknown_country`
  (brak kraju/IP prywatne/not_found/invalid_ip), `db_missing` (brak pliku, uszkodzona
  baza, brak vendora). Brak IP i kraj nieznany rozstrzyga `fail_mode` przez
  `RuleEvaluator`; przy `Allow` `reason` jest `null`.
- REST: `handleRest()` przy blokadzie zwraca `WP_Error('geob_blocked', …,
  ['status' => 403])` i nie woła Respondera; przy `Allow` oddaje oryginalny `$result`.
  To realizuje D2 niezależnie od warstwy odpowiedzi z taska 08.
- `Http\BypassChecker`: kolejność filtr `geob_bypass( false, $ip, $area )` → boty
  (substring UA bez względu na wielkość liter: googlebot, bingbot, duckduckbot,
  yandex, applebot, baidu) → zalogowany z capability → zaufane IP/CIDR. Kontekst
  testowy (`$context`): `user_agent`, `logged_in`, `can_bypass`.
- `Rules\RequestContext::fromWordPress()`: flagi z `is_admin()`, `wp_doing_ajax()`,
  `defined('REST_REQUEST')`, `wp_doing_cron()`, `$pagenow === 'wp-login.php'`,
  `is_feed()`, `get_query_var('sitemap')`/`is_sitemap()`, funkcji WooCommerce
  (z `function_exists`) i `$_SERVER['REQUEST_URI']` (przez `wp_unslash`).
- `Http\Responder` to tymczasowy placeholder na task 07: `blocked()` emituje akcję
  `geob_blocked( $area, $country, $reason )`; redirect 302 / fallback 403/404
  i szablon powstają w tasku 08 (podmiana metody, nie interfejsu).
- `Plugin::boot()` dodaje `add_action( 'plugins_loaded', [ Gatekeeper::class, 'boot' ], 10 )`.
- Stuby testowe rozszerzone o priorytety hooków, `do_action`, `WP_Error`,
  `is_admin`/`wp_doing_ajax`/`wp_doing_cron`/`is_feed`/`get_query_var`/`is_sitemap`,
  funkcje WooCommerce, `is_user_logged_in` i sterowanie `current_user_can`.
- Testy: `BypassCheckerTest` (7 metod), `RequestContextTest` (4 metody),
  `GatekeeperTest` (17 metod: rejestracja hooków i priorytetów, stan blokady/allow,
  REST `WP_Error` i przepuszczenie, wyłączony obszar/plugin bez lookupu, brak IP
  z fail open/closed, mapowanie powodów, bypass filtrem/botem/logowaniem/trusted IP,
  init tylko dla AJAX/cron, login/admin).
- Weryfikacja: `php -l` czysty, `phpcs` 0 błędów / 0 ostrzeżeń, 123 testy zielone
  na PHP 8.1 i 8.5. Pełne scenariusze HTTP (302/403/200 w przeglądarce) czekają na
  `Responder` z taska 08 i e2e z taska 12; ścieżka REST ma już zweryfikowany
  `WP_Error` 403 w testach.
