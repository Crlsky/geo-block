# Task 01 — Fundament pluginu

Status: zaimplementowane na branchu `task-01-fundament` · Budżet: ~18k tokenów · Zależności: brak

Weryfikacja wykonana: `php -l` na wszystkich plikach (czysto), harness bootstrapu pod stubami
WP (bootstrap, aktywacja, idempotencja, uninstall, notice o wymaganiach — wszystko zielone).
Do potwierdzenia: `phpcs` i aktywacja w prawdziwym WP (wymaga zgody na docker/composer).

## Cel
Powstaje plugin, który da się aktywować w WP 6.7 bez błędów, ma PSR-4 autoload przez
Composera, poprawny nagłówek, guard `ABSPATH`, `uninstall.php` i strukturę katalogów
zgodną z HERMES.md. Żadnej logiki biznesowej — tylko szkielet, na którym budują dalsze zadania.

## Kontekst
Repo `wp-content/plugins/geo-block` zawiera dziś tylko dokumentację. Środowisko: WP 6.7.2,
PHP 8.3.6, stack docker (`empiria-php` na :8080, MySQL :3306). Host nie ma composera
ani `mbstring` — composer uruchamiamy w kontenerze.

## Zakres plików
- `geo-block.php` — nagłówek pluginu, `defined('ABSPATH') || exit;`, stałe
  (`GEOB_VERSION`, `GEOB_FILE`, `GEOB_DIR`, `GEOB_URL`), require autoload, `Plugin::boot()`.
- `composer.json` — `name: empiria/geo-block`, `require: php >=8.1`, `geoip2/geoip2 ^3.1`,
  `autoload.psr-4: {"GeoBlock\\": "src/"}`, `require-dev: phpunit ^10, wp-coding-standards/wpcs`,
  skrypty `test`, `lint`.
- `src/Plugin.php` — `final class Plugin`, statyczna `boot()`, rejestracja hooków
  aktywacji/deaktywacji i `init` dla i18n; bez logiki dostępu.
- `src/Support/Requirements.php` — sprawdzenie wersji PHP i WP, komunikat `admin_notices`
  i bezpieczne wyjście (bez fatala), gdy wymagania nie są spełnione.
- `uninstall.php` — na razie: guard `WP_UNINSTALL_PLUGIN`, usunięcie `geob_settings`,
  `geob_settings_version`, `geob_db_version`; tabela i crony w tasku 09 (zostaw komentarz).
- `.gitignore` — `vendor/` **nie** ignorujemy (decyzja: commit vendor), ignorujemy
  `tests/.phpunit.cache`, `*.log`, `*.mmdb`, `.idea`, `.vscode`.
- `phpcs.xml.dist` — standard WordPress, text domain `geo-block`, prefiks `geob_`,
  wyłączenie reguł dla `vendor/`.
- `tests/bootstrap.php` — minimalny bootstrap PHPUnit (autoload + stała `ABSPATH` stub),
  bez WP test suite (patrz task 11).
- `languages/.gitkeep`.

## Kroki
1. `composer init`-owy `composer.json` ręcznie; w kontenerze `composer install`.
2. Nagłówek pluginu: Name, Description, Version 0.1.0, Requires at least 6.4,
   Requires PHP 8.1, License GPL-2.0-or-later, Text Domain `geo-block`, Domain Path `/languages`.
3. `Plugin::boot()` uruchamiane z `geo-block.php` po sprawdzeniu `Requirements`.
4. Rejestracja: `register_activation_hook` → ustawienie domyślnych opcji przez
   `Settings::installDefaults()` (w tym zadaniu może być zaślepka klasy w `src/Settings/Settings.php`
   z `defaults()` — pełna implementacja w 02), `register_deactivation_hook` → clear
   zaplanowanych cronów (pusto do 09).
5. Sprawdź, że aktywacja nie generuje notice przy braku `vendor/`: `class_exists` guard
   + admin notice „uruchom composer install”.

## Weryfikacja
- `docker compose exec php php -l` na każdym pliku (lub `find . -name '*.php' -exec php -l {} \;`).
- `vendor/bin/phpcs` — 0 błędów.
- Aktywacja w WP: `wp plugin activate geo-block` (lub przez panel) → brak fatala, brak notice.
- Deinstalacja: opcje znikają z `wp_options`.
- `composer dump-autoload -o` przechodzi; klasa `GeoBlock\Plugin` jest widoczna.

## Ryzyka
- Kontenery mogą nie wstać (porty 8080/3306 zajęte przez `urok`, `urok-db`) — sprawdź
  `docker ps`, w razie konfliktu zatrzymaj tamten stack lub użyj override portów.
- `wordpress:latest` może mieć nowsze WP niż 6.7.2 — dopuszczalne, zgłoś różnicę w raporcie.

## Po zakończeniu
Commit `feat(task-01): szkielet pluginu i autoload`. Aktualizacja statusu w `00-plan.md`.
