# Testy jednostkowe Geo Block

Testy nie wymagają WordPressa ani bazy danych. Funkcje WordPressa używane przez
testowane klasy są zastąpione stubami w `tests/stubs/` (`wp-functions.php`,
`wp-admin.php`, `wp-db.php`, `wp-cli.php`). Pliki tymczasowe powstają w katalogu
tymczasowym systemu i są usuwane w `tearDown()` — testy nie dotykają
`wp-content/uploads`.

## Uruchomienie

W środowisku z PHP >= 8.1, rozszerzeniami `mbstring`, `xmlwriter`, `dom`
i zainstalowanym Composerem:

```bash
composer install
vendor/bin/phpunit --no-coverage
vendor/bin/phpcs
```

Na hoście bez Composera / `mbstring` / `xmlwriter` (tak jak w tym repo) uruchamiaj
narzędzia w kontenerach z zamontowanym katalogiem pluginu:

```bash
cd wp-content/plugins/geo-block

# PHPCS w obrazie z Composerem (PHP 8.5 + mbstring)
docker run --rm -u "$(id -u):$(id -g)" --entrypoint php \
  -v "$PWD":/app -w /app composer:2 vendor/bin/phpcs

# PHPUnit na PHP z obrazu Composer (8.5) i na deklarowanym minimum (8.1)
docker run --rm -u "$(id -u):$(id -g)" --entrypoint php \
  -v "$PWD":/app -w /app composer:2 vendor/bin/phpunit --no-coverage
docker run --rm -u "$(id -u):$(id -g)" \
  -v "$PWD":/app -w /app php:8.1-cli php vendor/bin/phpunit --no-coverage
```

Pełny stack WordPressa (gdy kontenery `empiria-php` / `empiria-db` działają):

```bash
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && composer install && vendor/bin/phpunit'
docker compose exec php sh -lc 'cd /var/www/html/wp-content/plugins/geo-block && vendor/bin/phpcs'
```

## Zakres

Testowane bez bootstrapu WordPressa: `IpMatcher`, `ClientIp`, `RuleEvaluator`,
`AreaResolver`, `RequestContext`, `Sanitizer`, `Settings`, `CountryList`,
`DatabaseStatus`, `DatabaseLocator`, `MaxMindResolver`, `BypassChecker`,
`Redirector`, `Responder`, `LogRepository`, `Logger`, `Cleanup`, `LogInstaller`,
ekrany `SettingsPage`/`LogPage`, `AdminNotice` i komendy WP-CLI.

Wyjątki:

- Test realnej bazy w `MaxMindResolverTest` jest pomijany, jeśli lokalny plik
  `db/GeoLite2-Country.mmdb` (ignorowany przez git) nie istnieje.
- Test uprawnień `chmod 000` w `DatabaseStatusTest` jest pomijany, gdy runner działa
  jako root i i tak może czytać plik.
- Testy, które wywołują `exit` (gałęzie `Responder`/`Redirector`), uruchamiają
  fragment kodu w osobnym procesie PHP.

## Cache i artefakty

PHPUnit trzyma cache w `tests/.phpunit.cache/` (ignorowane przez git). Pliki
`.mmdb`, logi i `vendor/` nie powinny trafiać do commita.
