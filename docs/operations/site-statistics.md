# Statystyki lokalne Featherly

W panelu **Statystyki** włącz „Zliczaj lokalne odsłony”. Opcja jest domyślnie
wyłączona. Uprawnienie do zarządzania ustawieniami jest wymagane zarówno do
odczytu raportu, jak i zmiany przełącznika. Wyłączenie zatrzymuje kolejne
pomiary; nie usuwa dotychczasowych sum.

## Co oznacza odsłona

Jeden zakończony sukcesem odczyt opublikowanej strony, wpisu albo projektu
przez gościa to jedna odsłona. Pełne przejście w Inertia jest uwzględniane,
ale przekierowania, żądania wstępne, częściowe przeładowania danych i błędy
nie są liczone. Nie są liczone podglądy, strony zapowiedzi, techniczne strony
błędów, osobne formularze ani archiwa kategorii i tagów.

Zliczanie pomija rozpoznane roboty, zalogowanych użytkowników oraz żądania
z deklaracją DNT lub GPC. Rozpoznawanie robotów jest heurystyką, a nie
gwarancją. Odświeżenie może dać kolejną odsłonę. Nie ma metryk unikalnych
odwiedzających, sesji ani zliczania historii z cache przeglądarki lub CDN,
gdy żądanie nie dotarło do aplikacji. Nie jest to raport GA4.

## Dane i źródła

Featherly zapisuje dzienne sumy UTC według publicznej ścieżki, języka
treści oraz kategorii źródła. Nie zapisuje parametrów adresu, pełnego
adresu odsyłającego, IP, agenta przeglądarki, identyfikatora sesji ani
rekordów poszczególnych wizyt. Licznik nie dodaje nowych ciasteczek ani
zewnętrznych skryptów.

Źródło to kategoria rozpoznana na podstawie nagłówka odsyłającego:
witryna, typowe wyszukiwarki, typowe media społecznościowe, inne strony
albo brak informacji. Brak informacji obejmuje także ukryte źródło.
Kategorie nie są atrybucją kampanii. Wykres, suma i ranking używają tych
samych filtrów dat (maksymalnie 366 dni na widok) i języka treści.

Dane zbierają się od momentu włączenia. Ustawienia Google Analytics,
GTM oraz banera zgód nie są przez ten licznik zmieniane.

## Osobny raport Google Analytics 4

1. W projekcie Google Cloud włącz **Google Analytics Data API** i przygotuj
   dedykowane konto usługi. W Google Analytics dodaj jego adres do
   wybranej właściwości GA4 z rolą **Przeglądający (Viewer)**. Nie nadaj
   uprawnień do całego konta, jeśli ma raportować jedną właściwość.
2. W **Statystyki → Raporty GA4** podaj numeryczny identyfikator właściwości
   (nie identyfikator pomiaru zaczynający się od G-) i wczytaj plik JSON
   klucza konta usługi. Plik przechowuj w bezpiecznym miejscu; nie dodawaj
   go do projektu ani nie przesyłaj przez czat. Aplikacja szyfruje zapisane
   poświadczenia, nie zwraca ich w panelu i nie przechowuje tokenu dostępu.
3. Wybierz daty i pobierz raport. Pierwszy odczyt wykonuje żądanie do Google;
   wyniki z tego samego zakresu i połączenia są buforowane przez 5 minut.
   Google zwraca dane w strefie czasowej właściwości. Raport obejmuje całą
   właściwość — nie jest filtrowany według języka treści Featherly.

Widok pokazuje odsłony, aktywnych użytkowników, sesje, popularne ścieżki
i kanały pozyskania. Dane z Google nie są dopisywane do lokalnego licznika.
Jeśli Google oznaczy raport jako próbkowany lub objęty progami prywatności,
panel to sygnalizuje. Brak zwróconej wartości nie jest wyświetlany jako zero.
Odłączenie usuwa zapisany klucz z aplikacji; aby cofnąć uprawnienia
lub unieważnić klucz, zrób to również po stronie Google.

Zobacz [instrukcję Google Analytics Data API](https://developers.google.com/analytics/devguides/reporting/data/v1/quickstart)
i [znaczenie dostępnych wskaźników](https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema).
