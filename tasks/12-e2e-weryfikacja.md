# Task 12 — Weryfikacja e2e w przeglądarce i WooCommerce

Status: todo · Budżet: ~18k tokenów · Zależności: 01–10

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
