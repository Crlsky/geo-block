# Changelog

## 0.1.0

Pierwsze wydanie.

### Dodane

- Allowlist / blocklist krajów (ISO 3166-1 alpha-2) z pełną listą 249 krajów i nazwami PL.
- Lokalny resolver MaxMind GeoLite2 (`geoip2/geoip2`) z walidacją ścieżki w `wp-content/uploads`
  i ochroną katalogu (`.htaccess` + `index.php`).
- Osobne przełączniki obszarów: frontend, WooCommerce, AJAX, REST, login, wp-admin,
  feedy, sitemap, cron.
- Reakcja na blokadę: redirect 302 (z obsługą celu same-host i znacznikiem `geob=1`
  chroniącym przed pętlą) albo fallback 403/404 z samodzielnym szablonem.
- Wyjątki: filtr `geob_bypass`, boty wyszukiwarki (przełącznik, domyślnie włączone),
  zalogowani użytkownicy z konfigurowalnym uprawnieniem, zaufane IP/CIDR (IPv4 i IPv6).
- Tryb awaryjny dla nieznanego kraju (`fail-open` domyślnie / `fail-closed`).
- Opcjonalny log zablokowanych żądań (domyślnie wyłączony), retencja 1–365 dni,
  codzienny cron `geob_daily_cleanup`, podgląd w `Narzędzia → Log Geo Block`,
  przycisk czyszczenia z nonce i capability.
- Panel ustawień z listą krajów, wyszukiwarką i ostrzeżeniami o brakującej/starej
  bazie, ryzyku blokady loginu i podatnym na podszywanie bypassie botów.
- Krytyczne admin notices (brak vendor, brak bazy, `fail_mode=closed` bez bazy)
  oraz ostrzeżenia (baza > 30 dni, login bez zaufanych IP).
- Komendy WP-CLI: `wp geob status`, `lookup`, `db-check`, `clear-log`, `bypass`.
- i18n: teksty źródłowe EN, szablon POT, tłumaczenie PL (`.po`/`.mo`).
- Testy jednostkowe PHPUnit (166 testów) bez bootstrapu WordPressa oraz PHPCS
  z WordPress Coding Standards.

### Ograniczenia

- Brak wsparcia multisite.
- Brak automatycznego pobierania bazy GeoLite2 (wymaga klucza licencyjnego MaxMind).
- Bypass botów oparty na User-Agent jest łatwy do podszycia (ochrona SEO, nie
  mechanizm bezpieczeństwa).
- Blokada działa w PHP; page cache/CDN może ominąć plugin.
- Brak wykrywania VPN/proxy i geolokalizacji po stronie JS.
