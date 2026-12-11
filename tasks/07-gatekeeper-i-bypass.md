# Task 07 — Gatekeeper i wyjątki

Status: todo · Budżet: ~24k tokenów · Zależności: 06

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
