# Task 04 — IP klienta i matcher CIDR

Status: done · Budżet: ~14k tokenów · Zależności: 02

## Cel
Wiarygodne IP klienta (D13: `REMOTE_ADDR` + filtr) oraz poprawny, testowalny matcher
IP/CIDR dla IPv4 i IPv6, używany przez bypass i sanitację ustawień.

## Kontekst
Serwer stoi bez proxy/CDN, więc `X-Forwarded-For` jest spoofowalny i **nie** jest czytany.
Matcher musi działać binarnie (`inet_pton`), a nie na stringach — inaczej `10.0.0.10`
wpadnie do `10.0.0.0/8` przypadkiem, a IPv6 CIDR będzie błędny.

## Zakres plików
- `src/Geo/ClientIp.php`:
  - `public static function get(): ?string` — czyta `$_SERVER['REMOTE_ADDR']`,
    waliduje `filter_var(..., FILTER_VALIDATE_IP)`, normalizuje IPv4-mapped IPv6
    (`::ffff:192.0.2.1` → `192.0.2.1`), zwraca `null` gdy brak/niepoprawne.
  - Filtr `geob_client_ip` na wyniku (dokumentacja: przyjmowanie nagłówków to decyzja
    właściciela, nie domyślne zachowanie).
  - `public static function isPrivate( string $ip ): bool` — RFC1918, loopback, link-local,
    ULA `fc00::/7`, `::1`; używane przy diagnostyce i logowaniu (nie do decyzji o blokadzie).
- `src/Http/IpMatcher.php` (czysta klasa, bez WP):
  - `public function matches( string $ip, string $rule ): bool` — `$rule` to pojedynczy IP
    lub CIDR `addr/prefix`.
  - `public function matchesAny( string $ip, array $rules ): bool`.
  - `public static function isValidRule( string $rule ): bool` — walidacja do sanitacji.
  - Obsługa: IPv4, IPv6, CIDR v4 (0–32), CIDR v6 (0–128), IPv4-mapped IPv6, wielkie/małe
    litery w hex, `::` kompresja. Różne rodziny (v4 vs v6) → `false`, bez wyjątku.
  - Implementacja: `inet_pton`, porównanie prefiksu bajt po bajcie + maska bitowa
    ostatniego bajtu; bez `ip2long` (32-bit overflow na starych platformach).
- `tests/unit/IpMatcherTest.php` — patrz Weryfikacja.

## Kroki
1. Napisz `IpMatcher` jako `final class` z metodami czystymi (żadnych superglobali).
2. `ClientIp` jako cienka warstwa WP: superglobal + filtr, deleguje walidację do `filter_var`.
3. Podłącz `IpMatcher::isValidRule` do `Sanitizer` (task 02) — zastąp zaślepkę regexem.
4. Dodaj `ClientIp::get()` do `Gatekeeper` w tasku 07 (tu tylko klasa gotowa).

## Weryfikacja (testy jednostkowe, bez WP)
- `192.168.1.5` ∈ `192.168.1.0/24` → true; `192.168.2.5` → false.
- `10.0.0.10` ∉ `10.0.0.0/31` (adres .10 nie jest w /31) → false.
- `0.0.0.0/0` dopasowuje dowolny IPv4, `::/0` dowolny IPv6.
- `2001:db8::1` ∈ `2001:db8::/32` → true; `2001:db9::1` → false.
- IPv4-mapped: `::ffff:192.0.2.1` vs `192.0.2.0/24` → true (po normalizacji).
- Reguły niepoprawne: `10.0.0.0/33`, `abc`, `1.2.3.4/`, puste → `isValidRule` false.
- `ClientIp::get()` z `REMOTE_ADDR=8.8.8.8` → `8.8.8.8`; brak → `null`;
  `REMOTE_ADDR=not-an-ip` → `null`; `::ffff:8.8.8.8` → `8.8.8.8`.
- Testy zielone, `phpcs` czysty.

## Uwagi
- Nie loguj `X-Forwarded-For` — nie ma go w zakresie i myli diagnostykę.
- Limit rozmiaru reguły (np. 64 znaki) w walidacji, żeby textarea nie przyjmowała śmieci.
- Jeśli w przyszłości pojawi się CDN, rozszerzenie to nowy task: zaufane proxy + nagłówki,
  bez zmiany kontraktu `IpMatcher`.

## Realizacja (notatki)

- `Http\IpMatcher`: porównanie binarnie przez `inet_pton`, pełne bajty + maska ostatniego
  bajtu; brak `ip2long`. Dorzucone dwie metody pomocnicze poza pierwotnym zakresem:
  `normalize( string $ip ): ?string` (kanoniczny tekst, mapowane IPv4 → IPv4) i
  `normalizeRule( string $rule ): ?string` — z nich korzysta `ClientIp` i `Sanitizer`.
- Walidacja reguł zaostrzona ponad literę zadania: odrzuca prefiks z zerem wiodącym
  (`/08`), spacje w środku (`1.2.3.4 /24`), więcej niż jeden `/`, prefiks spoza zakresu
  rodziny i reguły dłuższe niż 64 znaki.
- `Geo\ClientIp`: `$_SERVER['REMOTE_ADDR']` przez `wp_unslash()` (wymóg WPCS
  `ValidatedSanitizedInput.MissingUnslash`; `phpcs:ignore` tylko na `InputNotSanitized`,
  bo wartość jest walidowana w `IpMatcher::normalize`). Wynik filtra `geob_client_ip`
  jest ponownie normalizowany — filtr zwracający śmieci daje `null`, nie wyjątek.
- `isPrivate()` używa `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE` na
  znormalizowanym adresie: 10/8, 172.16/12, 192.168/16, 127/8, 169.254/16, `::1`,
  `fc00::/7`, `fe80::/10`; niepoprawny adres → `false`.
- `Sanitizer::ip_or_cidr()` nie ma już własnego regexu — deleguje do
  `IpMatcher::normalizeRule()`, więc reguły w opcji są zapisywane w kanonicznej postaci
  (`2001:DB8::/32` → `2001:db8::/32`, `::ffff:1.2.3.4` → `1.2.3.4`).
- Testy: `IpMatcherTest` (9 metod: v4, granice prefiksów, /0, v6 + hex/kompresja, mapped,
  niepoprawne dane, walidacja reguł, `matchesAny`, normalizacja) i `ClientIpTest`
  (6 metod). Stub `apply_filters` ma teraz rejestr callbacków, więc filtr jest testowany
  naprawdę, nie tylko po sygnaturze.
- Weryfikacja: `phpcs` 0 błędów / 0 ostrzeżeń, 66 testów zielonych na PHP 8.1 i 8.5.

