# Geo Block

Plugin WordPressa ograniczający dostęp do serwisu na podstawie kraju geolokalizacji IP.
Kraj ustalany z lokalnej bazy MaxMind GeoLite2 — bez zewnętrznych API i bez limitów zapytań.

> **Status:** wersja 0.1.0. Plan realizacji i zadania: [`tasks/00-plan.md`](tasks/00-plan.md),
> pełna specyfikacja i decyzje: [`HERMES.md`](HERMES.md), historia zmian:
> [`CHANGELOG.md`](CHANGELOG.md).

## Funkcje

- Dwa tryby: **allowlist** (domyślnie, wpuszczamy wybrane kraje) i **blocklist**.
- Reakcja na blokadę: przekierowanie **302** na wybrany URL (własny lub zewnętrzny);
  gdy URL nie jest ustawiony — **403** (lub 404) z konfigurowalnym komunikatem.
- Osobne przełączniki obszarów: frontend, WooCommerce, AJAX, REST API, logowanie,
  wp-admin, feedy, sitemap, cron. Wszystkie włączone po aktywacji.
- Wyjątki: zalogowani użytkownicy z wybranym uprawnieniem, lista zaufanych IP/CIDR
  (IPv4 i IPv6), boty wyszukiwarek (przełącznik, domyślnie włączone — chroni SEO).
- Opcjonalny log zablokowanych wejść z retencją (domyślnie wyłączony).
- Panel ustawień, ostrzeżenia o brakującej/starej bazie, komendy WP-CLI.
- i18n: polski i angielski.

## Wymagania

- WordPress ≥ 6.4 (testowane na 6.7.2), PHP ≥ 8.1 (produkcja: 8.3).
- Composer do instalacji zależności (albo gotowy katalog `vendor/` w paczce).
  Repozytorium nie zawiera `vendor/` — przy wdrożeniu uruchom `composer install --no-dev --optimize-autoloader`
  lub zbuduj paczkę release z katalogiem `vendor/`.
- Baza **GeoLite2-Country** w formacie `.mmdb` — darmowa, wymaga konta MaxMind
  (licencja GeoLite2 EULA).

## Instalacja

1. Skopiuj plugin do `wp-content/plugins/geo-block`.
2. Zainstaluj zależności (jeśli `vendor/` nie ma w paczce):

   ```bash
   cd wp-content/plugins/geo-block && composer install --no-dev --optimize-autoloader
   ```

3. Pobierz bazę z MaxMind (konto → *Download Databases* → GeoLite2 Country → `.mmdb`),
   rozpakuj i wgraj plik jako:

   ```
   wp-content/uploads/geo-block/GeoLite2-Country.mmdb
   ```

   Katalog tworzy plugin i zabezpiecza go przed publicznym dostępem (`.htaccess` + `index.php`).
   Ścieżkę można zmienić w ustawieniach.

4. Aktywuj plugin w panelu (**Wtyczki → Wtyczki**) lub `wp plugin activate geo-block`.
   Aktywacja tworzy tabelę logu `{prefix}geob_log` oraz codzienny cron `geob_daily_cleanup`.
5. Przejdź do **Ustawienia → Geo Block**.

## Pierwsza konfiguracja — kolejność ma znaczenie

> **Najpierw dodaj zaufane IP personelu.** Po aktywacji blokowane są wszystkie obszary,
> łącznie z logowaniem. Jeśli personel pracuje z zagranicy, bez zaufanego IP
> **nie zaloguje się** (bypass „zalogowani” nie zadziała przed zalogowaniem).

1. **Wyjątki → Zaufane IP/CIDR**: dodaj IP biura, VPN i monitoringu (np. `203.0.113.10`,
   `198.51.100.0/24`, `2001:db8::/32`).
2. **Ogólne**: wybierz tryb (allowlist/blocklist) i kraje. Domyślnie allowlist z `PL`.
3. **Reakcja**: ustaw URL przekierowania. Strona docelowa powinna być poza blokowanym
   serwisem — jeśli jest w tej samej domenie, jej ścieżka jest automatycznie wyłączona
   z blokady (ochrona przed pętlą).
4. **Obszary**: zostaw włączone potrzebne. Wyłącz REST, jeśli korzysta z niego aplikacja
   mobilna lub integracja zewnętrzna.
5. **Zaawansowane**: ustaw tryb awaryjny (`fail-open` domyślnie) i opcjonalnie log.

Po zapisaniu sprawdź panel: pokazuje status bazy i ostrzeżenia.

## Jak to działa

1. `REMOTE_ADDR` → IP klienta (bez nagłówków proxy — serwer stoi bezpośrednio).
2. IP → kraj z lokalnej bazy GeoLite2 (odczyt raz na żądanie).
3. Bypass: filtr `geob_bypass`, boty wyszukiwarek (przełącznik, domyślnie włączone),
   zalogowany z uprawnieniem, zaufane IP.
4. Reguła: allowlist/blocklist + tryb awaryjny.
5. Akcja: 302 na URL lub 403/404 z szablonem; opcjonalny wpis w logu.

| Obszar | Kiedy działa |
|--------|--------------|
| frontend | strony, wpisy, archiwa, strona główna |
| woocommerce | sklep, produkt, koszyk, checkout, konto |
| ajax | `admin-ajax.php` |
| rest | `/wp-json/…` — zwraca 403 JSON |
| login | `wp-login.php` (także reset hasła) |
| admin | `wp-admin` (anonimowi trafiają na login) |
| feeds | RSS/Atom |
| sitemap | `wp-sitemap.xml` |
| cron | `wp-cron.php` (żądania lokalne przy `fail-open` i tak przechodzą) |

## Ustawienia

| Ustawienie | Domyślnie | Opis |
|------------|-----------|------|
| Włączony | tak | Główny wyłącznik |
| Tryb | allowlist | allowlist / blocklist |
| Kraje | PL | Lista krajów w regule (ISO 3166-1) |
| URL przekierowania | — | Cel 302; puste → 403/404 |
| Status fallback | 403 | 403 lub 404 |
| Obszary | wszystkie | Przełączniki z tabeli powyżej |
| Bypass zalogowanych | tak | Zależnie od uprawnienia (domyślnie `manage_options`) |
| Zaufane IP/CIDR | puste | IPv4/IPv6, jeden wpis na linię |
| Boty wyszukiwarek | tak | Bypass po User-Agent (tylko SEO, nie bezpieczeństwo) |
| Tryb awaryjny | fail-open | Co przy braku kraju (brak bazy, IP prywatne) |
| Logowanie | nie | Zapis zablokowanych wejść |
| Retencja logu | 30 dni | 1–365 |
| Ścieżka bazy | uploads/geo-block/… | Plik `.mmdb` |

## Filtry

```php
add_filter( 'geob_settings', fn( array $s ): array => $s );                    // nadpisanie ustawień
add_filter( 'geob_client_ip', fn( ?string $ip, string $raw ): ?string => $ip, 10, 2 ); // źródło IP
add_filter( 'geob_resolved_country', fn( ?string $c, string $ip ) => $c, 10, 2 );
add_filter( 'geob_decision', fn( $decision, string $area ) => $decision, 10, 2 );
add_filter( 'geob_redirect_url', fn( string $url ): string => $url );
add_filter( 'geob_bypass', fn( bool $bypass, string $ip, string $area ) => $bypass, 10, 3 );
add_filter( 'geob_log_entry', fn( array $entry ): array => $entry );
add_filter( 'geob_blocked_template', fn( string $path ): string => $path );
add_filter( 'geob_blocked_message', fn( string $message ): string => $message );
```

`geob_resolved_country` dostaje wynik lookupu (także `null`) i znormalizowany IP — działa
również przy braku bazy i dla IP prywatnych, więc nadaje się do testów integracyjnych.
`geob_decision` przyjmuje i zwraca `GeoBlock\Rules\Decision` (`Allow`/`Block`).

Szablon strony blokady można nadpisać w motywie: `your-theme/geo-block/blocked.php`
(fallback: `templates/blocked.php` w pluginie).

## WP-CLI

```bash
wp geob status                        # stan pluginu, baza, vendor, liczba wpisów w logu
wp geob lookup 8.8.8.8                # kraj dla IP (albo powód błędu)
wp geob db-check                      # walidacja pliku bazy; kod wyjścia 1 przy problemie
wp geob bypass 203.0.113.10           # czy IP jest przepuszczane
wp geob clear-log                     # czyszczenie całego logu (z potwierdzeniem)
wp geob clear-log --older-than=30 --yes
```

`status` działa również przy wyłączonym pluginie (pokazuje `Enabled: no`), a `db-check`
nie tworzy katalogu ani pliku — tylko czyta. `clear-log` bez `--yes` pyta o potwierdzenie.

## Aktualizacja bazy GeoIP

Ręczna: podmień plik `.mmdb` w `wp-content/uploads/geo-block/`. Plugin wykrywa brak pliku
lub wiek powyżej 30 dni i pokazuje ostrzeżenie w panelu; `wp geob db-check` raportuje to
w monitoringu. Automatyczne pobieranie z MaxMind nie jest obsługiwane w v1 (wymaga klucza
licencyjnego).

## Logi i RODO

Log jest **domyślnie wyłączony**. Po włączeniu zapisuje pełny adres IP, kraj, obszar,
ścieżkę (bez parametrów) i User-Agent. Retencja domyślnie 30 dni, czyszczenie codziennym
cronem. Deinstalacja usuwa tabelę i opcje. Włączenie logu oznacza przetwarzanie danych
osobowych — uwzględnij to w polityce prywatności.

## Deinstalacja

Deinstalacja wtyczki (**Wtyczki → Usuń**) usuwa opcję `geob_settings`, wersje schematu,
tabelę `{prefix}geob_log` oraz zaplanowane zadanie `geob_daily_cleanup`. Wgrany plik
`.mmdb` w `wp-content/uploads/geo-block/` zostaje — to dane właściciela serwisu, usuń go
ręcznie, jeśli nie jest już potrzebny. Dezaktywacja zostawia tabelę i logi na miejscu.

## Testy

```bash
# w kontenerze (host nie ma composera ani PHPUnit)
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && composer install'
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && vendor/bin/phpunit'
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && vendor/bin/phpcs'
```

Bez Composera na hoście testy i PHPCS uruchomisz w obrazach Dockera — pełne komendy są
w [`tests/README.md`](tests/README.md). Testy jednostkowe nie wymagają WordPressa i nie
piszą do `wp-content/uploads`; realny lookup testuje opcjonalny plik
`db/GeoLite2-Country.mmdb` (ignorowany przez git).

Testy e2e (przeglądarka + WooCommerce) i wyniki macierzy 24 scenariuszy:
`tasks/12-e2e-weryfikacja.md`. Uwagi o lokalnym obrazie `wordpress:latest`: Apache ma
`AllowOverride None`, więc ładne permalinki i `/wp-json/...` wymagają konfiguracji Apache
albo użycia `?rest_route=/wp/v2/posts`; stara baza MySQL 9.2 nie startuje pod
`mysql:latest` (26.10) — do testów użyto świeżego katalogu danych i importu
`db-data/empiria.sql`.

## Struktura

```
geo-block.php        nagłówek i bootstrap
src/Plugin.php       rejestracja hooków
src/Settings/        opcje, defaults, sanitacja
src/Geo/             IP, baza GeoLite2, lista krajów
src/Rules/           obszary i decyzja allow/block
src/Http/            gatekeeper, bypass, redirect
src/Log/             tabela logów, retencja
src/Admin/           panel ustawień, notices, podgląd logów
src/Cli/             WP-CLI
src/Support/         sprawdzenie wymagań PHP/WP
templates/blocked.php
tests/               PHPUnit (czysta logika) + stuby WP
languages/           POT + tłumaczenie pl_PL
tasks/               plan realizacji i raporty zadań
```

## Ograniczenia

- **Blokada działa w PHP.** Cache pełnostronicowy (WP Super Cache, Varnish, hostingowy)
  może serwować stronę z pominięciem pluginu — dla ruchu objętego cache skonfiguruj
  blokadę na CDN/edge albo wyklucz strony z cache.
- Rozpoznawanie kraju jest tak dokładne, jak baza GeoLite2; VPN i proxy zmieniają wynik.
- Bypass botów oparty na User-Agencie jest łatwy do podszycia (nagłówek można ustawić
  dowolnie) — to ochrona SEO, nie mechanizm bezpieczeństwa. Jest **domyślnie włączony**;
  jeśli blokada ma charakter prawny lub licencyjny, wyłącz go w ustawieniach.
- Adresy prywatne i lokalne (np. `127.0.0.1`, ruch z sieci Docker) nie mają kraju —
  decyduje tryb awaryjny.
- Wersja 1 nie obsługuje multisite.

## Licencja

GPL-2.0-or-later.
