# Task 03 — Panel ustawień w WP-Admin

Status: done · Budżet: ~26k tokenów · Zależności: 02

## Cel
Administrator konfiguruje plugin bez dotykania kodu: tryb, kraje, redirect, obszary,
wyjątki i opcje zaawansowane. Panel pokazuje ostrzeżenia, które realnie chronią przed
odcięciem personelu (D1 + D11).

## Kontekst
Wszystkie klucze są już zdefiniowane w `Settings`. Używamy Settings API (nie własnego
formularza), żeby nonce, capability i zapis były standardowe. Kraje: ~250 pozycji —
potrzebna wyszukiwarka po stronie JS (bez zewnętrznych bibliotek).

## Zakres plików
- `src/Admin/SettingsPage.php`:
  - `add_options_page( 'Geo Block', 'Geo Block', 'manage_options', 'geo-block', … )`,
    slug `geo-block`, ikona nie jest potrzebna (podmenu Ustawień).
  - `register_setting( 'geob_settings_group', Settings::OPTION, ['sanitize_callback' =>
    [Sanitizer::class, 'sanitize'], 'type' => 'array', 'show_in_rest' => false] )`.
  - Sekcje: `general` (enabled, mode, countries), `response` (redirect_url,
    fallback_status), `areas` (9 checkboxów), `bypass` (logged_in, capability, trusted_ips,
    search_bots), `advanced` (fail_mode, db_path, log_enabled, log_retention_days).
  - Pola: `renderCountryPicker()` — `<select multiple>` z optgroup „Popularne” (PL, DE, CZ,
    SK, LT, UA, GB, US) + wszystkie kraje alfabetycznie; `renderAreas()` — tabela checkboxów
    z opisami; `renderTrustedIps()` — textarea, jeden wpis na linię; `renderCapability()` —
    `<select>` z `get_editable_roles()` przeliczonym na uprawnienia (pokaż `manage_options`,
    `manage_woocommerce`, `edit_posts`, `read`), z możliwością wpisania własnego.
  - `enqueueAssets( $hook )` — tylko na `settings_page_geo-block`; `wp_enqueue_script`
    z `assets/admin.js` (wersja `GEOB_VERSION`), `wp_localize_script` z listą krajów.
- `assets/admin.js` — filtrowanie listy krajów po wpisaniu, licznik wybranych,
  ostrzeżenie gdy `mode=allow` i lista pusta; brak jQuery.
- `assets/admin.css` — minimalny styl pickera (wysokość, scroll).
- Komunikaty inline:
  - `areas.login` włączone i `trusted_ips` puste → żółte ostrzeżenie „personel z zagranicy
    nie zaloguje się; dodaj zaufane IP”.
  - `mode=allow` + pusta lista krajów → czerwone ostrzeżenie „wszyscy zostaną zablokowani”.
  - `bypass.search_bots` włączone + tryb allow → żółte ostrzeżenie „bypass botów działa po
    User-Agencie i pozwala ominąć blokadę; wyłącz, jeśli ograniczenie jest prawnie wiążące”.
  - `fail_mode=closed` + brak pliku bazy → czerwone ostrzeżenie (status z taska 05/10).
- `src/Admin/SettingsPage.php::renderStatusBox()` — na górze strony: wersja pluginu,
  ścieżka i wiek bazy, liczba krajów w regule, tryb — wartości z `DatabaseStatus`.

## Kroki
1. Zarejestruj stronę i ustawienia w `admin_init`; dodaj link „Ustawienia” w `plugin_action_links`.
2. Zbuduj formularz: `settings_fields( 'geob_settings_group' )`, `do_settings_sections`,
   `submit_button()`.
3. Nazwy pól zgodne z array: `geob_settings[areas][rest]` itd. — sanitacja dostaje cały array.
4. JS: filtrowanie `option` po `textContent`, `change` na liście aktualizuje licznik.
5. Sprawdź dostępność: użytkownik bez `manage_options` nie widzi strony (WP to załatwia),
   a POST bez nonce jest odrzucany.

## Weryfikacja
- Zapis ustawień w panelu → `wp option get geob_settings --format=json` pokazuje nowe wartości.
- Próba zapisu z poziomu konta `subscriber` → brak dostępu (403 w WP).
- Wstrzyknięcie `<script>` w `redirect_url` i `trusted_ips` → oczyszczone po zapisie.
- Wyłączenie wszystkich krajów w trybie allow → czerwone ostrzeżenie widoczne.
- `phpcs` czysty; brak błędów JS w konsoli.

## Uwagi
- Nie dodawaj zapisu przez AJAX — standardowy POST z Settings API wystarcza.
- Wszystkie teksty przez `esc_html__()`/`esc_attr__()`, text domain `geo-block`.
- Pola liczbowe: `type="number" min="1" max="365"`.
- Panel nie może wykonywać lookupów GeoIP przy każdym renderze — status bazy liczony
  z `filemtime`, bez otwierania czytnika.

## Realizacja (notatki)

- Panel powstał jako `src/Admin/SettingsPage.php` (5 sekcji, 12 pól) + `assets/admin.js`
  i `assets/admin.css`. Rejestracja w `Plugin::boot()`; `render()` dodatkowo sprawdza
  `current_user_can( 'manage_options' )`.
- Checkboxy idą z ukrytym polem `0` (kontrakt z taska 02). Kraje mają ukryty znacznik
  pustej wartości `geob_settings[countries][]=""`, żeby wyczyszczenie listy dało się
  odróżnić od braku pola — `Sanitizer` przyjmuje wtedy pustą listę. `add_settings_field`
  dla krajów ma tytuł „Countries”; select jest `multiple`, z optgroup Popularne + reszta.
- SSRF/escaping: wszystkie wartości z opcji przez `esc_attr`/`esc_textarea`/`esc_html`;
  test renderu sprawdza, że `<script>` w `redirect_url`, `capability` i `trusted_ips`
  nie trafia do HTML nieescapowany.
- `Geo\CountryList` (249 kodów ISO2 + nazwy PL z CLDR) i `Geo\DatabaseStatus`
  (`inspect()`, `exists`, `readable`, `size`, `modified_at`, `ageDays()`, `isFresh()`)
  musiały powstać już tutaj — panel bez nich nie ma nazw krajów ani statusu bazy.
  Klasy są 1:1 z API opisanym w tasku 05, więc task 05 tylko z nich korzysta
  i dokłada `DatabaseLocator`, `CountryResolverInterface`, `MaxMindResolver`.
  `Sanitizer` przeszedł na `CountryList::codes()` (usunięta stała z kodami).
- `Settings::sanitizeCallback()` przy nie-array zwraca dotychczasowe ustawienia (nie
  defaulty), żeby dziwny POST nie wyczyścił konfiguracji.
- Sortowanie krajów w pickerze: po nazwie z mapowaniem polskich znaków na bazowe
  (`ą→a`, `ł→l` itd.), bez zależności od `intl` (host go nie ma).
- Callbacki sekcji i pól nie przyjmują argumentu `$args`/`$section` — WP podaje go,
  ale PHP ignoruje nadmiarowy argument dla funkcji użytkownika; dzięki temu phpcs nie
  zgłasza nieużywanych parametrów.
- Weryfikacja automatyczna: `phpcs` czysty (0 błędów, 0 ostrzeżeń), 50 testów zielonych
  na PHP 8.1 i 8.5, `node --check assets/admin.js` ok. Scenariusze wymagające
  działającego WordPressa (zapis w panelu, konto `subscriber`, konsola przeglądarki)
  zostają do taska 12 — stack WP nie jest tu uruchomiony.

