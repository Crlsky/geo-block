# Plan realizacji GEO BLOCK

Dokument nadrzędny do `tasks/*.md`. Specyfikacja i decyzje: `../HERMES.md`.
Każde zadanie jest samodzielną jednostką pracy dla jednej sesji agenta — mieści się
w budżecie ~40k tokenów (wejście + wyjście) i kończy się weryfikowalnym rezultatem.

## Zasady pracy

1. Przed startem zadania przeczytaj `../HERMES.md` (decyzje D1–D14, konwencje, bezpieczeństwo)
   oraz własny plik zadania. Nie czytaj zadań późniejszych — chyba że robisz code review.
2. Zadanie zaczynaj od sprawdzenia stanu repo: `git status`, lista plików z `src/`.
   Jeśli zależności z tabeli poniżej nie są ukończone — nie zaczynaj, zgłoś to.
3. Kod pisz według konwencji z HERMES.md: `declare(strict_types=1)`, guard `ABSPATH`,
   prefiks `geob_`, namespace `GeoBlock`, PSR-4.
4. Po implementacji: `vendor/bin/phpcs` (zero błędów), testy zakresu zielone,
   ręczny smoke tam, gdzie zadanie tego wymaga.
5. Aktualizuj status w tym pliku (checkbox) i w nagłówku zadania (`Status: done`).
   Jeśli decyzja projektowa okaże się niemożliwa — dopisz notatkę w zadaniu i w HERMES.md,
   nie zmieniaj zakresu po cichu.
6. Commituj per zadanie: `git commit -m "feat(task-NN): <zakres>"`, bez commitowania
   sekretów, logów, plików `.mmdb`.

## Graf zależności

```
01 fundament
 └─ 02 ustawienia
     ├─ 03 panel ustawień
     ├─ 04 IP i CIDR
     │   └─ 05 GeoLite2
     │       └─ 06 obszary i reguły
     │           └─ 07 gatekeeper i bypass
     │               ├─ 08 odpowiedź i redirect
     │               └─ 09 logowanie
     │                   └─ 10 diagnostyka i CLI
     └─ 11 testy jednostkowe   (po 06–08, przed 12)
         └─ 12 e2e weryfikacja
             └─ 13 dokumentacja
```

Uwaga: 03 (panel) można równolegle z 04–08, ale panel bez 02 nie ma czego pokazywać.
11 wymaga ukończonych 04, 06, 08; 12 wymaga 01–10.

## Budżet i zakres

| # | Zadanie | Tokeny | Zależności | Rezultat |
|---|---------|--------|------------|----------|
| 01 | Fundament | ~18k | — | aktywujący się plugin, autoload, uninstall |
| 02 | Ustawienia | ~24k | 01 | opcje, defaults, sanitacja, migracje |
| 03 | Panel ustawień | ~26k | 02 | działający ekran ustawień |
| 04 | IP i CIDR | ~14k | 02 | IP klienta + matcher v4/v6 |
| 05 | GeoLite2 | ~22k | 04 | lookup kraju, status bazy |
| 06 | Obszary i reguły | ~22k | 05 | decyzja allow/block per obszar |
| 07 | Gatekeeper i bypass | ~24k | 06 | pełna egzekwowanie na froncie |
| 08 | Odpowiedź i redirect | ~16k | 07 | 302/403, szablon, loop protection |
| 09 | Logowanie | ~22k | 07 | tabela, zapis, retencja, podgląd |
| 10 | Diagnostyka i CLI | ~16k | 09 | notices, `wp geob …` |
| 11 | Testy jednostkowe | ~28k | 04, 06, 08 | PHPUnit + phpcs zielone |
| 12 | E2E weryfikacja | ~18k | 01–10 | macierz scenariuszy w przeglądarce |
| 13 | Dokumentacja | ~14k | 12 | README, POT, changelog |

Suma ~264k tokenów pracy agenta; każde zadanie poniżej limitu 40k.

## Definition of Done (dla każdego zadania)

- [ ] Kod zgodny z konwencjami i decyzjami z HERMES.md
- [ ] `vendor/bin/phpcs` bez błędów w plikach zadania
- [ ] Testy/smoke z sekcji „Weryfikacja” przechodzą (wynik zacytowany w raporcie)
- [ ] Brak `TODO` bez powiązania z numerem zadania
- [ ] Status zaktualizowany tutaj i w pliku zadania
- [ ] Commit na `main` z opisem zakresu

## Status

- [x] 01 Fundament — zmergowany do `main` (PR #1)
- [x] 02 Ustawienia — zmergowany do `main` (PR #2)
- [x] 03 Panel ustawień — zmergowany do `main` (PR #3)
- [x] 04 IP i CIDR — zmergowany do `main` (PR #4)
- [x] 05 GeoLite2 — zmergowany do `main` (PR #5)
- [x] 06 Obszary i reguły — zmergowany do `main` (PR #6)
- [x] 07 Gatekeeper i bypass — zmergowany do `main` (PR #7)
- [x] 08 Odpowiedź i redirect — zmergowany do `main` (merge lokalny)
- [x] 09 Logowanie — zmergowany do `main` (merge lokalny)
- [x] 10 Diagnostyka i CLI — zmergowany do `main` (merge lokalny)
- [x] 11 Testy jednostkowe — zmergowany do `main` (merge lokalny)
- [x] 12 E2E weryfikacja — zmergowany do `main` (merge lokalny)
- [x] 13 Dokumentacja — gotowe na branchu `task-13-dokumentacja` (README, POT/PL, LICENSE,
  CHANGELOG, deinstalacja, 168 testów); tag `v0.1.0`

## Ryzyka przekrojowe

| Ryzyko | Kiedy widać | Działanie |
|--------|-------------|-----------|
| Kontenery WP nie startują (porty zajęte przez PrestaShop) | 01, 12 | `docker stop urok urok-db` lub override portów |
| Brak composera/mbstring na hoście | 01, 11 | wszystko w `docker compose exec php` |
| `wordpress:latest` ≠ 6.7.2 z repo | 12 | testować na obrazie, dokumentować różnicę |
| Blokada loginu odcina personel | 07, 12 | zaufane IP w README, ostrzeżenie w panelu |
| Redirect na własną domenę → pętla | 08, 12 | wykluczenie ścieżki celu + `geob=1` |
| Brak `.mmdb` na produkcji | 05, 10 | fail-open domyślnie + notice + `db-check` |
