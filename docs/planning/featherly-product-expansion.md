# Featherly — plan rozwoju

Plan produktowy uzgodniony w zakresie realizacji fundamentu wydania. Kolejne
pakiety mają uzgodniony kierunek, lecz wymagają doprecyzowania przed wdrożeniem.
Identyfikatory poniżej śledzą wymagania, nie zastępują zadań Paperclip ani
[obecnej kolejki](mvp-next-commits.md). Plan nie ogłasza gotowości produkcyjnej.

| ID | Pakiet i zależności | Kryterium odbioru |
| --- | --- | --- |
| EXP-01 | Wersje, zakres wydania, paczka PHP i proces Coolify. | Numer na artefakcie i w panelu zgodny z tagiem. Najpierw ręczna instalacja i aktualizacja wraz z udokumentowanym odtworzeniem na obu środowiskach; dopiero potem jawnie włączane aktualizacje automatyczne. |
| EXP-02 | Animacje, interakcje i kotwice. Po EXP-01. | Jedna scena na płótnie i na stronie, zgodność starych zapisów, płynne linki `#sekcja` bez zmiany zachowania historii, klawiatury i ograniczonego ruchu. Szczegóły poniżej. |
| EXP-03 | Motyw, popupy, mapy i rozszerzenia. Po EXP-02. | Macierz blok → token → kontrolka, konfigurator inspirowany daisyUI, podgląd dzień/noc/system niezależnie od panelu. Dziedziczenie motyw → typ → wystąpienie. Popup z edytora, akcje, limity odsłon, klawiatura i fokus. Wybór Google Maps/dostawcy opartego na OSM lub trybu linku; zewnętrzne osadzenie zgodne z ustawieniami prywatności. Najpierw gotowe integracje zamiast dowolnego JS w edytorze; ewentualne skrypty stanowią odrębną decyzję bezpieczeństwa. |
| EXP-04 | Antyspam, media, logowanie, profil, role i wsparcie. | Cloudflare Turnstile sprawdzany na serwerze dla obu sposobów osadzenia formularza. Wspólne style i ergonomia biblioteki/selektora bez utraty ochrony użyć. Uspójnione logowanie i odzyskiwanie hasła, avatar, macierz ról z testami bezpośredniego dostępu. Wersjonowana instrukcja całego CMS i zgłoszenia z numerem wersji oraz podglądem wysyłanych danych. |
| EXP-05 | Wiadomości e-mail i newsletter. Przed automatami sklepu i wizyt. | Wspólny edytor wiadomości, osobny renderer e-mail, szablony z nagłówkiem i stopką, kolejka i historia. Zapis przez istniejące formularze, grupy, subskrypcje i wypisy, własna wysyłka przez skonfigurowany transport i adaptery Brevo/Mailchimp. Szczegóły poniżej. |
| EXP-06 | Statystyki. | Jawnie zdefiniowane wewnętrzne agregaty i osobny widok raportów GA4 po autoryzacji właściwości; istniejące wysyłanie zdarzeń GA4/GTM zostaje osobną funkcją z kontrolą zgód. |
| EXP-07 | Konta klientów, komentarze i rezerwacje. Po EXP-04; rezerwacje używają EXP-05. | Publiczne konta z weryfikacją, żadnych uprawnień panelu, dostęp tylko do własnych danych. Komentarze bloga mają moderację, antyspam i zgłoszenia; opinie produktowe mają odrębny typ i weryfikację zakupu. Wizyty są odrębne od kalendarza publikacji: usługi, zasoby, dostępność, strefy, anulowanie, zmiana terminu i blokada podwójnej rezerwacji. Najpierw Google Calendar i eksport ICS, później uzgodniona synchronizacja Apple/iCloud/Outlook. Eksport nie jest synchronizacją. |
| EXP-08 | Sklep. Po gotowości EXP-04, poczcie transakcyjnej EXP-05 i decyzji o kontach EXP-07. | Katalog, warianty, kategorie, produkt jako źródło bloków, szablony, stany, podatki, ceny, koszyk, zakup, zamówienia, płatności, dostawa, etykiety, śledzenie i zwroty. Następnie upsell, cross-sell i odzyskiwanie koszyka z kontrolą zgód. Test zakupu, zwrotu i powtórzonego zdarzenia operatora. |

## EXP-02: model edytora animacji

- **Efekt, wyzwalacz i scena to osobne elementy.** Blok może łączyć start,
  wejście/wyjście z viewportu (kierunek, raz lub powtórnie), hover, focus,
  kliknięcie, pętlę i postęp sterowany przewijaniem.
- Inspektor przypina preset i wyzwalacz. Moduł presetów projektuje efekt albo
  wieloetapową sekwencję. Do uzgodnienia: przypięta wersja vs aktualizacja w
  miejscach użycia. Zalecenie: przypięcie z jawną akcją aktualizacji.
- Timeline dokumentu działa na prawdziwych blokach, z torami, nakładaniem,
  markerami, odtwarzaniem, pauzą, restartem i przesuwaniem głowicy. Sceny
  mogą odtwarzać się niezależnie od przewijania, w pętli albo w trybie scrub.
- Interakcje wybierają cel w Warstwach: pokaż/ukryj/przełącz, otwórz/zamknij,
  odtwórz/cofnij, przewiń. Cel w powtarzanej karcie jest lokalny dla karty.
  Hover potrzebuje odpowiednika klawiaturowego i funkcjonalnej akcji dotykowej.
- Wspólny wykonawca i walidowany format, osobna wersja schematu, zgodność
  dokumentów historycznych, sprzątanie po zmianie strony, kontrola konfliktów
  właściwości i brak ukrytej treści, gdy animacja nie działa. Interakcja ma
  pierwszeństwo przed dekoracyjną pętlą. Kotwice uwzględniają nagłówek i
  zachowują natywny hash oraz historię; bez globalnego przejmowania scrolla.

## EXP-05: wspólny edytor wiadomości

1. **Szablony → E-mail**: osobny typ szablonu z dedykowanym nagłówkiem,
   zawartością i stopką. Wspólne płótno, Warstwy, media i wersje językowe;
   osobna paleta bloków (tekst, obraz, przycisk, kolumny i odstępy).
   Bez JavaScriptu, animacji, formularzy i publicznego layoutu wewnątrz e-maila.
2. **Wiadomości → Edycja**: szablon dla powiadomień formularzy, rezerwacji,
   zamówień i kampanii. Dozwolone zmienne per rodzaj wiadomości, temat,
   podgląd wraz z danymi testowymi oraz wysyłka próbna. Renderer serwerowy
   generuje HTML kompatybilny z klientami pocztowymi i wersję tekstową.
   Wysyłka zachowuje wersję szablonu i język użyte w danej wiadomości.
3. **Newsletter** dopina akcję zapisu do istniejącego formularza. Formularz
   przyjmuje zgłoszenie, a moduł subskrypcji odpowiada za grupy, potwierdzenie,
   zgodę, wypisy, blokady wysyłki i synchronizację z dostawcami. Lokalne
   strony zapisu, wypisu i preferencji działają w języku witryny. Szablony i
   kolejka są wspólne, ale uprawnienia, podstawy wysyłki i listy nie są wspólne
   dla wiadomości transakcyjnych i marketingowych.

Przed wdrażaniem EXP-05: zatwierdzić źródło prawdy dla grup i wypisów,
pierwszego dostawcę i reguły zwrotek oraz duplikatów. Przed EXP-07: decyzja o
rezerwacji bez konta i zakresie synchronizacji. Przed EXP-08: rynek, towary,
operator płatności, kurier, historia cen z regułami Omnibus, obowiązki
sprzedawcy oraz ocena prawna opinii, promocji i wiadomości o koszyku.

## Bramka bezpieczeństwa i jakości każdego pakietu

Przed zmianą: zakres, właściciel, decyzje i kontrakty. Przed domknięciem:
testy uprawnień, danych i integracji, mieszane języki panelu i treści,
responsywność, dostępność, zgodność starych danych i dokumentacja. Rozróżniać
wyniki lokalne, środowisko testowe dostawcy oraz prawdziwy hosting. Testy
lokalne na danych przykładowych; nie wymagają witryny klienta.
