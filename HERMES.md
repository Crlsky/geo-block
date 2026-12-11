# GEO BLOCK — kontekst projektu (dla agenta)

## Cel
Plugin WordPress ograniczający dostęp do serwisu na podstawie geolokalizacji adresu IP.
Kraj ustalany z lokalnej bazy MaxMind GeoLite2. Dwa tryby: allowlist (domyślnie) i blocklist.
Zablokowany użytkownik dostaje redirect 302 na wskazany URL (fallback: 403 z komunikatem).

Dokument jest źródłem prawdy dla implementacji. Plan zadań: `tasks/00-plan.md`.
Ostatnia aktualizacja: 2026-12-11 (grill-me, runda 1–3, decyzje D1–D14).

## Środowisko (fakty zweryfikowane, nie założenia)
- WordPress 6.7.2 (pl_PL), PHP 8.3.6, MySQL w Dockerze (`docker-compose.yml` w roocie WP).
- Aktywne pluginy: WooCommerce, WooCommerce Bon Generator, wp-newsletter, Akismet.
- Brak Composera w PATH, brak PHPUnit, brak rozszerzeń `mbstring`/`mysqli` w PHP CLI hosta
  → composer i testy uruchamiamy w kontenerze `empiria-php`.
- Brak bazy GeoIP, brak CDN/proxy przed serwerem (potwierdzone przez właściciela).
- `wp-content/uploads` istnieje i jest zapisywalny.
- Stack WP (`docker-compose.yml`): `wordpress:latest` na `:8080`, MySQL na `:3306`
  (`DB_HOST=db`, baza `empiria`). Kontenery aktualnie nie działają.
- Konflikt portów: projekt PrestaShop (`urok`, `urok-db`) zajmuje 8080 i 3306 —
  przed e2e trzeba go zatrzymać albo użyć override portów.
- Repo pluginu: `wp-content/plugins/geo-block`, gałąź `main`, poza dokumentacją puste.
- Styl istniejącego kodu (bon-generator): prefiksy funkcji, `includes/class-*.php`,
  brak `strict_types`, komentarze PL/EN mieszane. **Nie kopiujemy tego stylu** — obowiązują
  konwencje z sekcji „Konwencje”.

## Zakres
IN: blokada front-endu i WooCommerce, panel ustawień, allowlist/blocklist krajów,
osobne przełączniki obszarów (frontend, WooCommerce, AJAX, REST, login, wp-admin, feedy,
sitemap, cron), wyjątki (uprawnienie zalogowanego, zaufane IP/CIDR, boty wyszukiwarek
z przełącznikiem),
log blokad, walidacja bazy GeoLite2 + admin notice, i18n PL/EN, WP-CLI, testy.

OUT: multisite/network activation, płatne API geolokalizacji, automatyczne pobieranie bazy
z MaxMind (wymaga klucza licencyjnego — v2), wykrywanie VPN/proxy, scoring botów,
geolokalizacja po stronie JS, panel statystyk poza listą ostatnich blokad, integracja
z cache pełnostronicowym (tylko dokumentacja ograniczeń), reguły per URL/region/treść,
wpływ na ceny/waluty/podatki WooCommerce.

## Decyzje projektowe

Kolumna „Źródło”: **Qn** = odpowiedź właściciela w grill-me (2026-12-11), **D** = decyzja
przyjęta wcześniej bez odpowiedzi (formularz wygasł), **A** = decyzja architektoniczna agenta.
Wcześniejsze D1–D3 i D7 zostały nadpisane przez Q1–Q14 — tam, gdzie było to możliwe,
zachowano resztę dorobku.

| ID | Decyzja | Uzasadnienie / źródło |
|----|---------|-----------------------|
| D1 | Każdy obszar ma osobny przełącznik: frontend, WooCommerce, AJAX, REST, login, wp-admin, feedy, sitemap, cron. Wszystkie włączone po aktywacji. | Q4, Q6, Q11. Zastępuje pierwotne „admin/REST/login zawsze dostępne”. |
| D2 | Reakcja na blokadę: redirect 302 na URL z ustawień dla całego serwisu; pusty URL → 403 z konfigurowalnym komunikatem. REST zwraca `WP_Error` 403 (redirect nie ma sensu dla API). | Q3 (nadpisuje D2: 403 jako domyślna reakcja). |
| D3 | Źródło kraju: wyłącznie lokalna baza MaxMind GeoLite2 (`.mmdb`) przez `geoip2/geoip2`. Brak nagłówka Cloudflare, brak zewnętrznego API. Warstwa `CountryResolverInterface` + filtr `geob_resolved_country` pozwala podpiąć inne źródło w przyszłości. | Q1, Q12 (nadpisuje hybrydę CF+mmdb). |
| D4 | Brak kraju (brak IP, plik bazy, prywatny adres, wyjątek czytnika) = numer `fail_mode`, domyślnie fail-open + wpis w logu. | Q5 (konfigurowalny, domyślnie przepuszczamy). |
| D5 | Bypass: zalogowany użytkownik z konfigurowalnym uprawnieniem (domyślnie `manage_options`) oraz lista zaufanych IP/CIDR; oba włączone domyślnie. Bypass dla UA wyszukiwarek jako osobny przełącznik w panelu, **domyślnie włączony** — świadomie słaby, chroni SEO przed zniknięciem z indeksu. | Q9, Q3-odp, A (boty: mitygacja SEO, nie mechanizm bezpieczeństwa). |
| D6 | Model allowlist (domyślnie) i blocklist, przełącznik trybu. | Q2, zachowane z D6. |
| D7 | Baza: `GeoLite2-Country.mmdb` ręcznie wgrany do `wp-content/uploads/geo-block/`, ścieżka konfigurowalna (`geob_settings.db_path`). Brak auto-pobierania i klucza licencyjnego. | Q7, Q14 (nadpisuje D7: cron + klucz licencyjny). |
| D8 | Log blokad w tabeli `{prefix}geob_log`: pełny IP, kraj, obszar, URI, UA, powód; retencja 30 dni (konfigurowalna 1–365); **domyślnie wyłączony** (opt-in, RODO); podgląd wyłącznie dla administratora (`manage_options`). | Q8, Q4-odp, zachowane z D8 (nazwa tabeli zgodna z prefiksem `geob_`). |
| D9 | i18n: textdomain `geo-block`, źródłowe teksty EN, tłumaczenie PL; wszystkie napisy przez `__()`/`esc_html__()`. | Zachowane z D9. |
| D10 | Wymagania: PHP >= 8.1 (produkcja 8.3), WP >= 6.4; brak wsparcia multisite w v1. | A — podniesione z 7.4, bo używamy `enum`, `readonly` i typów unii; środowisko ma 8.3. |
| D11 | Architektura: namespace `GeoBlock`, PSR-4 composer autoload (`src/`), brak globalnych funkcji poza punktem wejścia, brak side-effectów w plikach klas, `declare(strict_types=1)`. | Zachowane z D11; struktura katalogów zsynchronizowana z PSR-4 (zamiast `includes/`). |
| D12 | Brak cookie „przepuszczony”; odpowiedź blokady z `Cache-Control: no-store`. | Zachowane z D12. |
| D13 | IP klienta: wyłącznie `REMOTE_ADDR` (serwer bez proxy/CDN), z filtrem `geob_client_ip` na przyszłość. Brak obsługi `X-Forwarded-For` w v1. | Q12. |
| D14 | Cel redirectu: dowolny URL; gdy cel jest w tej samej domenie — ścieżka celu automatycznie wyłączona z blokady + parametr `geob=1` jako twarda blokada pętli. | Q13. |

### Konsekwencje wymagające uwagi
- **D1 + D11 (wszystko włączone, w tym login):** osoba z zablokowanego kraju nie zaloguje
  się, a bypass „zalogowani” nie pomoże. Mitygacje: zaufane IP/CIDR włączone domyślnie,
  ostrzeżenie w panelu przy włączonym loginie i pustej liście IP, instrukcja w README jako
  krok pierwszy.
- **D3 + D4:** brak pliku `.mmdb` przy `fail_mode=closed` blokuje cały serwis poza bypassem —
  admin notice musi być widoczny i nieusuwalny, a CLI `geob db-check` ma to raportować.
- **D14:** redirect na tę samą domenę wymaga wykluczenia ścieżki celu **przed** decyzją,
  inaczej pętla 302.
- **Page cache / CDN:** żądanie może nie dojść do PHP — udokumentowane ograniczenie,
  poza zakresem kodu.
- **D5 (boty domyślnie przepuszczane):** każdy może wysłać `User-Agent: Googlebot` i ominąć
  blokadę. Jeśli reguła ma charakter prawny lub licencyjny, przełącznik botów trzeba wyłączyć
  — README musi to mówić wprost, a panel pokazuje ostrzeżenie przy włączonym bypassie botów
  i trybie allowlist.

## Architektura

```
geo-block/
├── geo-block.php                # nagłówek, guard, stałe, bootstrap
├── uninstall.php                # opcje, tabela, crony (tylko WP_UNINSTALL_PLUGIN)
├── composer.json                # PSR-4 GeoBlock\ → src/, geoip2/geoip2
├── phpcs.xml.dist               # WordPress Coding Standards
├── vendor/                      # commitowane (deploy bez composera)
├── src/
│   ├── Plugin.php               # rejestracja hooków, boot
│   ├── Settings/
│   │   ├── Settings.php         # typowany dostęp, defaults(), migracje
│   │   └── Sanitizer.php        # walidacja i sanitacja całego array
│   ├── Admin/
│   │   ├── SettingsPage.php     # Settings API, sekcje, pola, capability
│   │   ├── AdminNotice.php      # brak/stara baza, ryzyko loginu, brak vendor
│   │   └── LogPage.php          # podgląd logów (read-only, paginacja)
│   ├── Geo/
│   │   ├── ClientIp.php         # REMOTE_ADDR + filtr
│   │   ├── DatabaseLocator.php  # ścieżka: ustawienie → uploads/geo-block/
│   │   ├── DatabaseStatus.php   # exists/readable/mtime/freshness
│   │   ├── CountryResolverInterface.php
│   │   ├── MaxMindResolver.php  # lazy Reader, memoizacja per request
│   │   └── CountryList.php      # ISO 3166-1 alpha-2 + nazwy PL
│   ├── Rules/
│   │   ├── Decision.php         # enum: Allow / Block / Unknown
│   │   ├── RuleEvaluator.php    # czysta logika: kraj + tryb + lista
│   │   └── AreaResolver.php     # żądanie → obszar
│   ├── Http/
│   │   ├── Gatekeeper.php       # bypass → IP → kraj → reguła → akcja
│   │   ├── BypassChecker.php    # capability, IP/CIDR, UA botów
│   │   ├── IpMatcher.php        # CIDR IPv4/IPv6 (binary compare)
│   │   └── Redirector.php       # 302, walidacja URL, loop protection
│   ├── Log/
│   │   ├── LogInstaller.php     # dbDelta + schema version
│   │   ├── Logger.php           # zapis zdarzenia (opt-in)
│   │   ├── LogRepository.php    # zapytania, czyszczenie
│   │   └── Cleanup.php          # cron dzienny, retencja
│   └── Cli/Command.php          # wp geob status|lookup|db-check|clear-log|bypass
├── templates/blocked.php        # nadpisywalny: theme/geo-block/blocked.php
├── assets/admin.css, admin.js   # wyszukiwarka krajów, licznik wybranych
├── languages/geo-block.pot
└── tests/
    ├── bootstrap.php
    └── unit/…                   # czysta logika, bez bootstrapu WP
```

Przepływ żądania: `plugins_loaded` → `Plugin::boot()` (hooki, i18n, admin) →
`init` (priorytet 1) `Gatekeeper::resolve()`: IP → kraj (memoizacja) → decyzja →
egzekwowanie zależnie od obszaru (`template_redirect` p0 dla frontendu/WooCommerce/feedów/
sitemap, `login_init` dla logowania, `rest_pre_dispatch` dla REST, `admin_init` dla wp-admin,
`init` dla AJAX/cron) → bypass → `RuleEvaluator` → Allow: kontynuacja; Block: 302 lub 403
+ opcjonalny log.

Filtry rozszerzeń: `geob_settings`, `geob_client_ip`, `geob_resolved_country`,
`geob_decision`, `geob_redirect_url`, `geob_bypass`, `geob_log_entry`,
`geob_blocked_template`, `geob_blocked_message`.

### Model danych

Opcja `geob_settings` (jedno źródło prawdy, array):

| Klucz | Typ | Domyślnie |
|-------|-----|-----------|
| `enabled` | bool | `true` |
| `mode` | `allow`\|`block` | `allow` |
| `countries` | string[] ISO2 | `['PL']` |
| `redirect_url` | string | `''` |
| `fallback_status` | `403`\|`404` | `403` |
| `areas` | array<string,bool> | wszystkie `true` |
| `bypass.logged_in` | bool | `true` |
| `bypass.capability` | string | `manage_options` |
| `bypass.trusted_ips` | string[] | `[]` |
| `bypass.search_bots` | bool | `true` |
| `fail_mode` | `open`\|`closed` | `open` |
| `log_enabled` | bool | `false` |
| `log_retention_days` | int | `30` |
| `db_path` | string | `{uploads}/geo-block/GeoLite2-Country.mmdb` |

Wersje: `geob_settings_version` (migracje), `geob_db_version` (schemat tabeli).
Tabela `{prefix}geob_log`: `id` bigint PK AI, `created_at` datetime (UTC, indeks),
`ip` varchar(45), `country` char(2), `area` varchar(20), `request_uri` varchar(255),
`user_agent` varchar(255), `reason` varchar(32) (`blocked`, `unknown_country`, `db_missing`).
Cron retencji: hook `geob_daily_cleanup` (WP-Cron, dziennie), grupa ustawień
`geob_settings_group`.

## Konwencje (obowiązkowe)
- Każdy plik PHP: `declare(strict_types=1);`, `defined('ABSPATH') || exit;` (poza
  `uninstall.php`, który sprawdza `WP_UNINSTALL_PLUGIN`).
- Prefiks: `geob_` dla hooków/opcji/stałych/funkcji globalnych, namespace `GeoBlock`,
  klasy `PascalCase`, pliki = nazwa klasy.
- Opcje w jednym array `geob_settings`; rejestracja przez Settings API, `sanitize_callback`
  na cały array; capability `manage_options`; nonce z API.
- Wejście: `sanitize_text_field`, `absint`, `esc_url_raw`, `wp_kses_post` zależnie od typu.
  Wyjście: `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`. Zero `echo` bez escapowania.
- SQL: zawsze `$wpdb->prepare()`. Tabele przez `dbDelta()` przy aktywacji + wersjonowanie.
- i18n: teksty źródłowe EN, wszystkie przez funkcje tłumaczeń, `load_plugin_textdomain`.
- Brak `extract()`, brak `@`, brak superglobali w klasach logiki (wartości wstrzykiwane).
- Brak logiki w szablonach; brak `var_dump`/`error_log` w kodzie produkcyjnym.
- Testowalność: klasy logiki (IpMatcher, RuleEvaluator, AreaResolver, Sanitizer) bez
  zależności od funkcji WP → testy jednostkowe bez bootstrapu WordPressa.

## Bezpieczeństwo (twarde zasady)
1. `REMOTE_ADDR` jest jedynym źródłem IP (D13). Filtr `geob_client_ip` nie może przyjmować
   wartości z nagłówków bez świadomej decyzji właściciela.
2. Lista IP walidowana jako IP/CIDR; CIDR liczony binarnie, poprawnie dla IPv6.
3. `db_path`: rozszerzenie `.mmdb`, `realpath()` musi wskazywać plik w `wp-content/uploads/`
   → blokada `..` i symlinków; katalog chroniony `.htaccess`/`index.php`.
4. Logi: `$wpdb->prepare`, URI i UA escapowane w HTML.
5. Panel: `manage_options`, nonce, brak akcji zmieniających stan przez GET.
6. `redirect_url`: tylko `http`/`https`, `esc_url_raw()`, redirect przez `wp_redirect()`
   po własnej walidacji (świadomie nie `wp_safe_redirect`, bo D14 dopuszcza domeny zewnętrzne).
7. Brak odpowiedzi ujawniających kraj/IP; brak danych geolokalizacji w nagłówkach.

## Komendy
```bash
cd wp-content/plugins/geo-block
# composer/phpunit/phpcs w kontenerze (host nie ma composera ani mbstring):
cd ../../.. && docker compose up -d          # http://localhost:8080
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && composer install'
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && vendor/bin/phpunit'
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && vendor/bin/phpcs'
```
Jeśli porty 8080/3306 są zajęte przez stack PrestaShop (`urok`), najpierw
`docker stop urok urok-db` albo użyj `docker-compose.override.yml` z innymi portami.

## Indeks tasków
| # | Plik | Zakres | Tokeny |
|---|------|--------|--------|
| 01 | tasks/01-fundament.md | szkielet, composer/autoload, aktywacja, uninstall, i18n | ~18k |
| 02 | tasks/02-ustawienia.md | schema opcji, defaults, Sanitizer, migracje | ~24k |
| 03 | tasks/03-panel-ustawien.md | Settings API, lista krajów, JS, notices | ~26k |
| 04 | tasks/04-ip-i-cidr.md | ClientIp, IpMatcher (v4/v6), filtr | ~14k |
| 05 | tasks/05-geolite2.md | DatabaseLocator/Status, MaxMindResolver, kraj | ~22k |
| 06 | tasks/06-obszary-i-reguly.md | AreaResolver, Decision, RuleEvaluator | ~22k |
| 07 | tasks/07-gatekeeper-i-bypass.md | orkiestracja, capability, IP, boty, filtry | ~24k |
| 08 | tasks/08-odpowiedz-i-redirect.md | 302, fallback 403, szablon, loop protection | ~16k |
| 09 | tasks/09-logowanie.md | tabela, logger, retencja, podgląd logów | ~22k |
| 10 | tasks/10-diagnostyka-cli.md | admin notices, WP-CLI, status bazy | ~16k |
| 11 | tasks/11-testy-jednostkowe.md | PHPUnit, phpcs, pokrycie logiki | ~28k |
| 12 | tasks/12-e2e-weryfikacja.md | e2e w przeglądarce, WooCommerce, macierz testów | ~18k |
| 13 | tasks/13-dokumentacja.md | README final, POT, changelog, uninstall check | ~14k |

Kolejność: 01 → 02 → 03 → 04 → 05 → 06 → 07 → 08 → 09 → 10 → 11 → 12 → 13.
Każdy task kończy się zielonym lintem i testami zakresu; nie zaczynamy taska, którego
zależności nie są ukończone. Szczegóły i graf zależności: `tasks/00-plan.md`.

## Otwarte pytania (nieblokujące)
1. Czy przed produkcją pojawi się CDN/Cloudflare? (zmieni D13 i wymusi obsługę nagłówków
   zaufanych proxy — kod ma na to filtr, ale nie implementujemy tego teraz).
2. Czy w v2 potrzebne automatyczne aktualizacje bazy GeoLite2 z kluczem licencyjnym
   (obecnie: ręczna podmiana pliku + notice)?

Rozstrzygnięte 2026-12-11: boty wyszukiwarek przepuszczane, sterowane przełącznikiem
w panelu, domyślnie włączone (D5); log blokad widoczny tylko dla administratora (D8).
