# Task 11 — Testy jednostkowe i statyczna analiza

Status: done · Budżet: ~28k tokenów · Zależności: 04, 06, 08

## Cel
Powtarzalny zestaw testów dla całej logiki, która nie potrzebuje WordPressa, plus PHPCS
z WordPress Coding Standards. Testy uruchamiane jedną komendą w kontenerze.

## Kontekst
Q10: testy jednostkowe + e2e (e2e to task 12). Host nie ma PHPUnit — wszystko w
`docker compose exec php`. Klasy logiki (`IpMatcher`, `RuleEvaluator`, `AreaResolver`,
`Sanitizer`, `CountryList`, `DatabaseStatus`) są zaprojektowane bez zależności od WP,
żeby dało się je testować bez `WP_UnitTestCase`.

## Zakres plików
- `phpunit.xml.dist` — bootstrap `tests/bootstrap.php`, suite `unit` z `tests/unit`,
  kolory, `failOnWarning`, cache w `tests/.phpunit.cache`.
- `tests/bootstrap.php`:
  - require `vendor/autoload.php`,
  - definicje brakujących funkcji WP używanych przez testowane klasy (np. `__`,
    `esc_html__`, `wp_parse_args`, `get_option`, `apply_filters`) — tylko minimalne stuby,
    każda z komentarzem, że to stub testowy; brak stubów dla funkcji, które testy mają
    wykrywać jako zależność (jeśli klasa ich wymaga, to błąd projektu).
  - stała `ABSPATH` = katalog tymczasowy.
- `tests/unit/`:
  - `IpMatcherTest` — komplet przypadków z taska 04 (v4, v6, granice prefiksów, złe reguły).
  - `RuleEvaluatorTest` — 12 przypadków z taska 06 + pusta lista + dziwny tryb.
  - `AreaResolverTest` — priorytety obszarów, kombinacje flag.
  - `SanitizerTest` — pełna walidacja z taska 02 (XSS, złe CIDR, retencja poza zakresem,
    nieznane klucze, częściowy input).
  - `CountryListTest` — liczba kodów ≥ 240, brak duplikatów, wszystkie 2-literowe uppercase,
    `PL` obecne, `exists('pl')` true.
  - `DatabaseStatusTest` — plik tymczasowy: wiek, brak pliku, brak uprawnień (chmod 000
    pomijany na Windows/CI root).
- `composer.json` — skrypty: `"test": "phpunit"`, `"lint": "phpcs"`, `"lint:fix": "phpcbf"`,
  `require-dev`: `phpunit/phpunit ^10`, `wp-coding-standards/wpcs ^3`,
  `dealerdirect/phpcodesniffer-composer-installer`.
- `phpcs.xml.dist` — `WordPress`, `WordPress-Extra`, text domain `geo-block`,
  prefiksy `geob_`, exclude `vendor/`, `tests/` z łagodniejszym standardem.

## Kroki
1. W kontenerze: `composer install` (vendor commitowany, ale dev-zależności lokalnie).
2. Napisz bootstrap ze stubami; sprawdź, że `phpunit` startuje bez WP.
3. Uzupełnij testy do stanu: każda metoda publiczna klasy czystej ma co najmniej jeden
   przypadek pozytywny i jeden negatywny.
4. Uruchom `phpcs` na `src/` i napraw wszystkie błędy (nie wyłączaj reguł bez uzasadnienia
   w komentarzu `phpcs:ignore` z powodem).
5. Dodaj `tests/README.md` z komendami uruchomienia (host vs kontener).

## Weryfikacja
- `docker compose exec php sh -lc 'cd …/geo-block && composer install && vendor/bin/phpunit'`
  → wszystkie testy zielone, liczba testów wypisana w raporcie.
- `vendor/bin/phpcs` → `0 errors, 0 warnings` (lub lista wyjątków z uzasadnieniem).
- Test celowo zepsuty (np. zmiana prefiksu w matcherze) → test pada (sprawdzenie, że testy
  faktycznie coś sprawdzają) — wykonaj raz i przywróć.
- Brak testów zależnych od kolejności uruchamiania.

## Uwagi
- Nie dodawaj WP test suite w tym zadaniu — e2e (task 12) pokrywa integrację z WP.
- Stuby funkcji WP trzymaj w jednym pliku, żeby nie mnożyć definicji.
- Testy nie mogą pisać do `wp-content/uploads` — używaj `tests/tmp` i sprzątaj w `tearDown`.

## Realizacja (notatki)

- `phpunit.xml.dist`: `cacheDirectory="tests/.phpunit.cache"`, bootstrap
  `tests/bootstrap.php`, suite `unit` z `tests/unit`, `colors`, `failOnWarning`,
  `failOnRisky`, `beStrictAboutOutputDuringTests`. `tests/bootstrap.php` ustawia
  `ABSPATH` na katalog tymczasowy i ładuje stuby z `tests/stubs/` (funkcje WP,
  admin/render, `$wpdb` i WP-CLI) — podział na pliki domenowe zamiast jednego
  monolitu, żeby stuby admina/DB/CLI nie mieszały się z minimalnym zestawem funkcji.
- `composer.json` miał już skrypty `test`/`lint`/`lint:fix` oraz zależności dev
  (PHPUnit ^10.5, WPCS ^3, dealerdirect); `phpcs.xml.dist` obejmuje `src/`,
  `geo-block.php`, `uninstall.php`, `templates/` z textdomain `geo-block`,
  `minimum_supported_wp_version=6.4`, `testVersion=8.1-`, wyłączone tylko sniffy
  nazw plików PSR-4, camelCase metod/wybranych pól i `wp_redirect` z uzasadnieniem.
- Dodano `DatabaseStatusTest::test_unreadable_file` (`chmod 000`, pomijany dla roota)
  oraz `tests/README.md` z komendami host/kontener i opisem zakresu.
- Weryfikacja: `phpcs` 0 błędów / 0 ostrzeżeń; PHPUnit 166 testów / 1155 asercji
  zielone na PHP 8.1 i 8.5. Test celowo zepsuty (zamiana gałęzi allow↔block w
  `RuleEvaluator`): `RuleEvaluatorTest` zgłasza `FAILURES! Tests: 8, Assertions: 14,
  Failures: 6`, exit 1; po przywróceniu 166/166 zielone. Testy używają katalogów
  tymczasowych i sprzątają je w `tearDown`, nie piszą do `wp-content/uploads`.
