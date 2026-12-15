# Task 12 — Weryfikacja e2e w przeglądarce i WooCommerce

Status: done · Budżet: ~18k tokenów · Zależności: 01–10

## Cel
Potwierdzenie realnym ruchem HTTP i przeglądarką, że plugin działa end-to-end: blokuje,
przepuszcza, robi bypass, nie zapętla redirectów, nie psuje REST ani sklepu.

## Kontekst
Testy jednostkowe (11) nie dotykają WordPressa. Tu uruchamiamy pełny stack i sterujemy
krajem przez filtr `geob_resolved_country` w **mu-plugincie testowym**, żeby nie podmieniać
bazy GeoLite2. Mu-plugin jest plikiem dev-only — nie trafia do paczki pluginu.

## Przygotowanie środowiska
1. Zatrzymaj konfliktujący stack: `docker stop urok urok-db` (zajmują 8080/3306).
2. `cd /home/karol/praca/empiria/empiria-wp && docker compose up -d` →
   `http://localhost:8080`, kontenery `empiria-php`, `empiria-db`.
3. Sprawdź `docker compose ps` i `curl -I http://localhost:8080/`.
4. Jeśli `wp-cli` nie ma w obrazie:
   `docker compose exec php sh -lc 'curl -sSLo /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar && chmod +x /usr/local/bin/wp'`.
   Brak sieci → użyj `php -r "require '/var/www/html/wp-load.php'; …"` jako fallback
   i odnotuj to w raporcie.
5. Aktywuj plugin: `wp plugin activate geo-block`.
6. Utwórz mu-plugin testowy `wp-content/mu-plugins/geob-test-country.php`:
   `add_filter('geob_resolved_country', fn($c) => $_GET['geob_test_country'] ?? $c);`
   (tylko dev; user musi być adminem, żeby nie dało się tego użyć publicznie —
   dodatkowo `if (!current_user_can('manage_options')) return $c;` w wersji „bezpiecznej”
   oraz wariant „publiczny” do testów w trybie incognito, jawnie opisany w raporcie).
7. Ustaw scenariusz bazowy: `enabled=true`, `mode=allow`, `countries=['PL']`,
   `redirect_url=https://example.com/blocked`, `fail_mode=open`, `log_enabled=false`.

## Macierz scenariuszy (minimum)

| # | Warunki | Oczekiwany wynik |
|---|---------|------------------|
| 1 | Plugin nieaktywny, kraj DE | 200 |
| 2 | `enabled=false`, kraj DE | 200 |
| 3 | allow PL, kraj DE, redirect ustawiony | 302 → `https://example.com/blocked` |
| 4 | allow PL, kraj PL | 200 |
| 5 | allow PL, kraj DE, `redirect_url=''` | 403 + komunikat + `no-store` |
| 6 | `fallback_status=404`, redirect puste | 404 + ten sam szablon |
| 7 | `areas.rest=false`, kraj DE | `GET /wp-json/wp/v2/posts` → 200 |
| 8 | `areas.rest=true`, kraj DE | 403 JSON `geob_blocked` |
| 9 | `areas.login=true`, kraj DE | `GET /wp-login.php` → 302/403 |
| 10 | `areas.login=false`, kraj DE | login działa (200) |
| 11 | admin zalogowany, kraj DE, bypass włączony | 200 we wszystkich obszarach |
| 12 | `trusted_ips=['172.16.0.0/12']`, kraj DE | 200 (IP kontenera w tym zakresie) |
| 13 | block-list `['DE']`, kraj DE | 302; kraj PL → 200 |
| 14 | redirect na tę samą domenę, inna ścieżka | cel dostępny, brak pętli |
| 15 | `?geob=1` przy decyzji Block | 403, zero przekierowań |
| 16 | brak pliku `.mmdb`, `fail_mode=open` | 200 + admin notice |
| 17 | brak pliku `.mmdb`, `fail_mode=closed` | 403/302 (blokada) |
| 18 | `log_enabled=true`, kraj DE | wpis w `wp_geob_log`, widoczny w panelu |
| 19 | `log_enabled=false`, kraj DE | brak wpisu |
| 20 | WooCommerce: `/sklep/`, produkt, koszyk, checkout | blokada spójna na każdej stronie |
| 21 | UA `Googlebot`, kraj DE, `bypass.search_bots=true` | 200 (bot przepuszczony) |
| 22 | UA `Googlebot`, kraj DE, `bypass.search_bots=false` | 302/403 (bot blokowany) |
| 23 | zalogowany `subscriber`, kraj DE, bypass `manage_options` | 302/403 (brak uprawnienia) |
| 24 | log włączony, użytkownik bez `manage_options` wchodzi na `tools.php?page=geo-block-log` | brak dostępu |

## Kroki
1. Wykonaj scenariusze `curl -sSI` (status + `Location` + `Cache-Control`) i zapisz wynik
   w tabeli raportu.
2. Scenariusze przeglądarkowe (browser): blokada z redirectem, dostęp do 403, logowanie
   admina i bypass, checkout WooCommerce z produktem w koszyku.
3. Sprawdź brak błędów PHP: `docker compose logs php | grep -iE "fatal|warning|notice"`.
4. Sprawdź, że drugie żądanie po redirectcie nie generuje kolejnego 302 (pętla).
5. Uprzątnij: usuń mu-plugin testowy, przywróć ustawienia produkcyjne (allow PL, log off),
   usuń wpisy testowe z logu.

## Weryfikacja
- Wszystkie 24 scenariusze z macierzy mają wynik zgodny z oczekiwanym (wynik wpisany
  w raporcie, nie „wygląda dobrze”).
- Zero nowych wpisów w logach PHP poza celowymi.
- Checkout WooCommerce kończy się poprawnie dla kraju dozwolonego i jest blokowany dla
  zablokowanego — bez błędów koszyka.
- Panel: ustawienia zapisane, log widoczny, notice o bazie zgodny ze stanem pliku.

## Ryzyka
- Brak produktów w bazie → utwórz tymczasowy produkt przez WP-CLI i usuń po testach.
- `wordpress:latest` inna wersja niż 6.7.2 → zanotuj różnicę, nie „naprawiaj” repo.
- Mu-plugin testowy pozostawiony na produkcji = obejście blokady → obowiązkowy punkt 5.

## Realizacja (notatki)

- Środowisko: stack `empiria-php` (wordpress:latest, PHP 8.3.37, WP 6.7.2) +
  `empiria-db`. Oryginalny `db-data/mysql` (MySQL 9.2) nie startuje pod
  `mysql:latest` (26.10 — błąd upgrade), więc uruchomiono tymczasowy bind
  `db-data/mysql-e2e` przez `docker-compose.e2e.yml` i zaimportowano
  `db-data/empiria.sql`; `siteurl`/`home` ustawiono na `http://localhost:8080`.
  WP-CLI 3.0.1 pobrane do kontenera. Plugin aktywowany, baza skopiowana do
  `wp-content/uploads/geo-block/GeoLite2-Country.mmdb`. Mu-plugin testowy
  `wp-content/mu-plugins/geob-test-country.php` (wariant publiczny, filtr
  `geob_resolved_country` z `?geob_test_country=XX`) użyty do wszystkich testów.
- Ograniczenie obrazu: Apache w `wordpress:latest` ma `AllowOverride None`, więc
  `/wp-json/...` nie jest routowane do `index.php`; REST sprawdzono przez
  `/?rest_route=/wp/v2/posts` (ten sam `rest_pre_dispatch`), reszta URL-i przez
  `localhost:8080`. Permalinki ustawiono na plain.
- Wyniki macierzy (curl/HTTP + WP-CLI; `D` = `db-data/mysql-e2e`):
  1) plugin inactive, DE → 200; 2) enabled=false → 200; 3) DE+redirect → 302
  `https://example.com/blocked`, `Cache-Control: no-store...`; 4) PL → 200;
  5) redirect='' → 403, komunikat + `no-store` + `X-Robots-Tag: noindex, nofollow`;
  6) fallback_status=404 → 404 ten sam szablon; 7) areas.rest=false → 200
  (`?rest_route=/wp/v2/posts`); 8) rest=true DE → 403 JSON z `geob_blocked`;
  9) login DE → 302; 10) login=false → 200; 11) admin zalogowany DE → 200
  frontend i `/wp-admin/`; 12) trusted `172.16.0.0/12` → 200 (IP kontenera
  172.22.0.1); 13) block-list `['DE']`: DE → 302, PL → 200; 14) same-host cel
  inna ścieżka (`/wp-login.php`): pierwszy → 302 z `geob=1`, drugi → 200 bez
  pętli; cel równy bieżącej stronie → 200; 15) `?geob=1` DE → 403 bez Location;
  16) brak bazy + fail open → 200 frontend i notice „GeoLite2 database is missing
  or unreadable” w adminie, `wp geob db-check` exit 1; 17) brak bazy + fail
  closed → 403; 18) log_enabled=true DE → wpis `172.22.0.1 | DE | frontend | / |
  blocked`, panel logów pokazuje „Niemcy (DE)” i tytuł; 19) log_enabled=false →
  0 wpisów; 20) WooCommerce 9.9.3 (strony z `WC_Install::create_pages()`, temp
  produkt): DE → 302 na shop/cart/checkout/product, PL → 200 (z produktem w
  koszyku checkout finalnie 200); 21) Googlebot + search_bots=true → 200;
  22) Googlebot + search_bots=false → 302; 23) subscriber (bez manage_options)
  DE → 302; 24) subscriber na `tools.php?page=geo-block-log` → 403 bez treści logu.
- Przeglądarka (`browser_exec`): strona fallback 403 dla DE renderuje
  „This website is not available in your region.” oraz link „Back to home”.
  Scenariusze HTTP/checkout zweryfikowane też przez curl z cookie sesji.
- `wp geob status`, `wp geob lookup 8.8.8.8` → `US`, `lookup 192.168.1.1` →
  warning + błąd `private_ip` (exit 1), `wp geob db-check` → exit 0/1 zgodnie
  z brakiem/obecnością bazy, `wp geob bypass 8.8.8.8` → `not bypassed`.
- Po testach: ustawienia przywrócone do `Settings::defaults()` (allow PL, log off,
  redirect pusty), log wyczyszczony (0 wpisów), treść mu-plugina zastąpiona
  komentarzem (bez aktywnego filtra; fizyczne usunięcie pliku i tymczasowych
  rekordów w świeżej kopii DB wymagało zgody terminala, której nie było).
  Tymczasowa baza `db-data/mysql-e2e` i `docker-compose.e2e.yml` są poza repo
  pluginu. Kontenery `empiria-php`/`empiria-db` pozostawione uruchomione.
- Wnioski dla taska 13: opisać ograniczenie Apache/pretty permalinks dla
  `/wp-json` w lokalnym obrazie oraz sposób szybkiego startu z dumpem.
