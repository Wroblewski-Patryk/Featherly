# Budowa wersjonowanego wydania Featherly

## Tożsamość wydania

- `VERSION` jest domyślnym numerem uruchomionego kodu. Środowiska, które
  świadomie ustawiają `APP_VERSION`, zachowują to nadpisanie; przy wdrożeniu
  należy je usunąć albo zsynchronizować z numerem budowanego artefaktu.
  Po zmianie wydania należy odtworzyć cache konfiguracji. Historia sprawdzeń
  aktualizacji nie jest źródłem wersji zainstalowanej.
- Używamy SemVer: poprawki, rozszerzenia i zmiany niekompatybilne opisujemy
  w changelogu; tag ma postać `vX.Y.Z` lub `vX.Y.Z-beta.N` (obsługiwane są
  również `alpha` i `rc`). Wersjonowanie schematu bloków i migracji pozostaje
  niezależne. Opublikowanego numeru i odpowiadającego mu tagu nie przesuwamy.
- `0.1.0-beta.2` jest kandydatem w źródłach. Nie jest tagiem, opublikowaną
  paczką, zaktualizowaną instancją ani potwierdzeniem gotowości.

## Paczka PHP do ręcznej próby

CI nie może generować kosztów. Na publicznym repozytorium używamy wyłącznie
standardowych runnerów GitHub. Na prywatnym repozytorium wolno uruchomić CI
tylko w potwierdzonym darmowym limicie, bez płatnych runnerów i nadwyżek.
Jeżeli nie można potwierdzić bezpłatnego wykonania, zachowujemy dowody z
prób lokalnych, ale nie traktujemy ich jako zaliczonych workflow GitHuba.
Zob. [zasady rozliczania GitHub Actions](https://docs.github.com/en/actions/concepts/billing-and-usage).

1. Zamknąć checklistę [kandydata](release-candidate-checklist.md). Uzgodnić
   dokładny commit w istniejącym toku Paperclip; nie tagować brudnej kopii,
   nie wypychać bez uprawnienia i nie omijać bramek konwergencji. Przejrzeć
   również zapisane w Git publiczne zasoby graficzne pod kątem pochodzenia i
   przeznaczenia; paczka zachowuje wersjonowane zasoby aplikacji.
2. W czystym checkoutcie uzgodnionego tagu: zainstalować zależności PHP,
   wykonać testy i zbudować Vite (`npm ci`, `npm run build`), następnie
   zainstalować produkcyjne zależności przez
   `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`.
3. Uruchomić `php scripts/release/build-archive.php v0.1.0-beta.2 <nowy-katalog>`
   (PHP ZipArchive i Git). Alternatywnie uruchomić workflow **Build Featherly
   release candidate** dla istniejącego tagu, gdy workflow jest dostępny na
   gałęzi domyślnej. Wynikiem jest plik ZIP i `build-metadata.json` z
   numerem, tagiem, SHA commita i SHA-256 paczki. To artefakt do weryfikacji,
   nie GitHub Release, publiczny manifest ani wdrożenie.
4. Zweryfikować SHA-256 z zaufanego źródła przed przeniesieniem na hosting.
   Na instancji próbnej: test świeżego startu z document root `public/`,
   następnie test ręcznej aktualizacji wcześniejszej instalacji. Zachować
   lokalne `.env`, bazę, media i storage; zrobić kopie i sprawdzić odtworzenie
   również wtedy, gdy migracji nie da się bezpiecznie cofnąć. Sprawdzić
   wersję w panelu, zdrowie aplikacji, zadania i rzeczywiste udostępnianie mediów.

   Starszy mechanizm podmiany plików nie chroni SQLite wewnątrz katalogu
   wydania. Aktualizując z takiej wersji, przenieś bazę poza wymieniany katalog
   (po zatrzymaniu zapisów, z niezależną kopią i weryfikacją) albo użyj ręcznej
   aktualizacji, która jej nie nadpisuje. Nie traktuj kopii katalogu wydania jako
   kopii bazy gotowej do odtworzenia.

## Coolify i dalsze bramki

Coolify buduje zatwierdzony tag lub dokładny commit zgodnie z istniejącym
[runbookiem](coolify-update-rollout-runbook.md). Potwierdzenie aktualizacji
zapisujemy dopiero po uruchomieniu nowej wersji, sprawdzeniu zdrowia oraz
udokumentowanej próbie cofnięcia na środowisku testowym. Paczka PHP nie jest
obrazem dla Coolify.

Automatyczne aplikowanie pozostaje domyślnie wyłączone. Przed jego włączeniem
potrzebne są dowody ręcznego przebiegu na wspieranym środowisku, zaufane źródło
manifestu, kontrola integralności i zatwierdzenie właściciela. Status
lokalnych testów, artefakt CI i wdrożenie są oddzielnymi dowodami.
