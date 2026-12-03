# Warianty wyglądu witryny

W **Motyw → Kolory** warianty jasny i ciemny mają niezależne palety oraz
nadpisania komponentów daisyUI. Puste pole oznacza domyślną wartość
daisyUI w danym wariancie. Wariant systemowy w konfiguratorze tylko
pokazuje ustawienia zgodne z preferencją systemu; nie jest trzecią paletą.

Ustawienie **Tryb na publicznej stronie** wybiera jasny, ciemny lub system.
Istniejąca witryna bez tego ustawienia pozostaje w trybie jasnym.
Przycisk ze słońcem lub księżycem w edytorze przełącza wyłącznie płótno;
nie zmienia danych strony ani motywu panelu administracyjnego.

| Element | Ustawienia wariantu |
| --- | --- |
| Tła i tekst | Kolory `base-100`, `base-200`, `base-300` i `base-content` |
| Karty, okna i komunikaty | Kolory tła i treści, promień `radius-box` |
| Przyciski, pola i listy wyboru | Kolory roli, `radius-field` i `size-field` |
| Przełączniki i etykiety | `radius-selector` i `size-selector` |
| Komponenty daisyUI | Obramowanie, głębia i ziarnistość |

Gdy blok używa tokena, np. `var(--color-primary)`, reaguje na zmianę
wariantu. Kolor wpisany wprost przy typie bloku lub jego wystąpieniu
zostaje taki sam. Dziedziczenie pozostaje: motyw → typ bloku → wystąpienie.

Wybór koloru korzysta ze wspólnego selektora panelu. Wpisany HEX i selektor
aktualizują tę samą wartość. Wyczyszczenie pola przywraca domyślny kolor
danego wariantu. Paleta witryny używa kolorów bez kanału alfa.

### Ustawienia wspólne dla obu wariantów

| Zakładka | Gdzie działa po zapisie |
| --- | --- |
| Fonty | Stosy `font-sans/serif/mono` Tailwinda, niezależne od interfejsu panelu. Na beta.3 publiczne fonty Google są wczytywane dopiero po użyciu przycisku na stronie. Decyzję można cofnąć i jest przechowywana tylko w karcie. |
| Typografia | Skale `text-*`, `font-weight-*`, `leading-*` i `tracking-*`; bazowe nagłówki i akapity nie blokują zmian w skali. |
| Wymiary | Skala `--spacing`, limit szerokości bloków z zaznaczoną opcją wyśrodkowania, wspólne promienie komponentów daisyUI. Promień zapisany w wariancie ma pierwszeństwo. |
| Efekty | Klasy `shadow-*` i `blur-*` Tailwinda oraz presety cienia bloków. Cienie konfigurowalne mają zmienną odczytywaną podczas renderowania, nie tylko wartość z kompilacji. |
| Bloki | Domyślne style typów bloków, także kontrolek formularza. Ustawienie konkretnego bloku ma pierwszeństwo. |

Każda zakładka zapisuje własny zakres. Wspólne tokeny są używane na stronie
publicznej i płótnie. Nie zmieniają wyglądu menu ani kontrolek panelu.

Istniejąca paleta jasna używa rekordu `theme_colors`, a nowe ustawienia
są w `theme_config.globals.appearance`. Nie trzeba uruchamiać migracji.
Stare nazwy z podkreśleniem, których poprzedni renderer nie używał,
nie są automatycznie aktywowane. Zapis w innych zakładkach nie zmienia
opublikowanych wariantów.
