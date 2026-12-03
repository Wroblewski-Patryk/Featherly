# Popupy

**Szablony → Popupy → Utwórz popup** otwiera zwykły edytor blokowy.
Treść składa się z bloków tak jak na stronie. **Podgląd okna** pokazuje
bieżącą treść bez jej zapisywania. Linki i formularze w edytorze są
nieaktywne; działają w publicznym oknie.

W **Inspektor → Informacje → Wyświetlanie popupu** wybierz:

- gdzie: opublikowane strony całej witryny, tylko stronę główną albo dokładne
  ścieżki bez domeny (po jednej na wiersz). Dla ścieżki z prefiksem języka
  dopasowana jest tylko ta wersja. Bez prefiksu dopasowuje się ta sama
  ścieżka w aktywnych językach; parametry zapytania nie mają znaczenia;
- kiedy: kliknięcie linku, 1–120 s od wejścia lub 10–100% przewinięcia;
- limit: raz przy każdym wejściu albo raz w karcie przeglądarki. Limit
  dotyczy automatycznych otwarć. Strona nie otwiera kolejnego popupu
  automatycznie po wyświetleniu jednego. Akcja użytkownika może go ponownie
  otworzyć. Oczekujący baner zgód ma pierwszeństwo przed automatycznym otwarciem;
- **Aktywny po zapisaniu** — nowy popup jest domyślnie wyłączony.

Po pierwszym zapisie inspektor pokazuje link `#popup-ID`. Wstaw go jako URL
przycisku lub linku na stronie objętej regułą wyświetlania. W treści okna
można użyć `#popup-close`, np. dla przycisku „Nie teraz”. Okno zamyka się
także przez Escape, przycisk zamknięcia i kliknięcie poza treścią. Natywny
dialog ogranicza fokus do wnętrza i oddaje go przyciskowi otwierającemu.

Popup to typ szablonu z regułami w kolumnie `templates.popup_rules`.
Nie można przypisać go jako układu strony, nagłówka ani zwykłego bloku
odwołania do szablonu. Panel używa dotychczasowego uprawnienia
`manage-settings`. Historia edytora przywraca zawartość, nie reguły wyświetlania.
Publicznie wystawiane są tylko aktywne popupy dopasowane do opublikowanej
treści. Błędy, strony oczekiwania i podglądy szkiców nie uruchamiają popupów.
Limit w karcie korzysta z `sessionStorage`, bez identyfikatora analitycznego.
