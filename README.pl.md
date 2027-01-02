# shopRex

[English](README.md) | [Deutsch](README.de.md) | [Français](README.fr.md) | [Español](README.es.md) | [Nederlands](README.nl.md) | **Polski**

[![Wersja](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![Licencja: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![Bez kompilacji](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> [!IMPORTANT]
> **Bez gwarancji i rękojmi – używasz na własne ryzyko.** shopRex jest
> publikowany bezpłatnie przez osobę prywatną, która nie udziela żadnej gwarancji
> ani rękojmi i nie odpowiada za wady. Używasz go na własne ryzyko. Zobacz
> [Wyłączenie odpowiedzialności](#wyłączenie-odpowiedzialności).

Framework sklepu internetowego w PHP i MySQL: czysty PHP (PDO, bez pakietów
Composera), obiektowy, z podziałem na router, kontrolery i widoki, pomyślany jako
punkt wyjścia do rozbudowy, a nie gotowy produkt. Sklep korzysta z Bootstrap 5
(+ SortableJS do sortowania, SunEditor do tekstu formatowanego, Cropper.js do
przycinania zdjęć – wszystko w zestawie, zobacz
[Biblioteki zewnętrzne](#biblioteki-zewnętrzne)). Cała witryna (sklep i panel) jest
od razu dostępna w sześciu językach
(angielski/niemiecki/francuski/hiszpański/niderlandzki/polski); każdy język można
osobno włączyć lub wyłączyć (nawet do jednego, a wtedy przełącznik języka znika), a
kolejne można dodać. VAT jest w pełni konfigurowalny, przy składaniu zamówienia
powstaje prawdziwa faktura PDF, a do tego dochodzą działające prawo odstąpienia od
umowy, reklamacje (RMA), formularz kontaktowy i zarządzanie dokumentami prawnymi –
zobacz listę funkcji poniżej.

## shopRex w porównaniu

W porównaniu z bezpłatnymi wersjami podstawowymi WooCommerce, PrestaShop, Magento
Open Source i Shopware 6, bez rozszerzeń. Stan na styczeń 2027, według naszej
najlepszej wiedzy. Inne systemy stale się zmieniają i można do nich wiele dodać.

### 1. Co shopRex też ma

- **Produkty** z wariantami, zdjęciami, rabatami, stanami magazynowymi, plikami do pobrania i kluczami licencyjnymi
- **Kategorie** zagnieżdżane dowolnie głęboko, wyszukiwanie, filtry i sortowanie
- **Konta klientów** i zakupy bez konta, lista życzeń, opinie i kody rabatowe
- **Płatności** przez PayPal, kartą, Klarna, Amazon Pay, poleceniem zapłaty SEPA i inne
  (Stripe), przelewem, na fakturę i gotówką, ze zwrotami pieniędzy
- **Sprzedaż za granicę** ze stawkami podatku i kosztami wysyłki dla każdego kraju oraz
  wieloma walutami
- **Klienci biznesowi** z grupami, cenami progowymi, cenami netto, minimalnymi ilościami,
  ofertami i **e-fakturami** (ZUGFeRD, XRechnung)
- **Newsletter** z potwierdzonymi adresami
- **Metody wysyłki**, także według wagi, i wiele stawek podatku
- **Zarządzanie zamówieniami** z dokumentami dostawy i edytowalnymi e-mailami
- **Konta pracowników** z rolami
- **Własne strony i menu**, adresy przyjazne wyszukiwarkom i mapa witryny
- **Import CSV** produktów, **eksport CSV** produktów i zamówień
- **Wiele sklepów** w jednej instalacji, z własnymi domenami lub podkatalogami

### 2. Co shopRex ma, a inne nie

Któryś z systemów może mieć część z tego, ale o ile nam wiadomo, żaden nie oferuje
tego w takiej postaci od razu:

- **Cały sklep w terminalu:** ponad 100 poleceń, od zamówienia po fakturę i odstąpienie
  od umowy, na życzenie z wynikiem w JSON – zobacz [Wiersz poleceń](#wiersz-poleceń)
- **Konta testowe:** zamówienia przechodzą przez prawdziwą kasę, ale z symulowaną
  płatnością, bez wpływu na magazyn i przychody – zobacz
  [Użytkownicy testowi](#użytkownicy-testowi)
- **Reklamacje z kontrolą terminu:** klienci zgłaszają wady ze zdjęciami, a sklep sprawdza
  okres odpowiedzialności ustawowej lub gwarancji producenta
- **Konserwacja w dwóch stopniach:** sklep całkiem zamknięty albo wstrzymana tylko
  sprzedaż, a klienci nadal mają dostęp do zamówień, faktur i odstąpień – zobacz
  [Konserwacja](#konserwacja)
- **Wiele z tego, czego wymaga sprzedaż w UE, w jednym pakiecie:** odstąpienie online,
  faktura PDF, cena jednostkowa, czas dostawy, eksport danych i usuwanie konta
- **Nic pod spodem:** bez CMS-a, bez frameworka, bez Composera, bez npm. Skopiuj pliki,
  otwórz instalator, gotowe
- **Kod do nauki:** każda funkcja jest objaśniona dla początkujących, a
  [przewodnik](docs/CODE_GUIDE.md) (po angielsku) prowadzi przez kod źródłowy

### 3. Czego shopRex nie ma

- **Rozszerzenia:** brak systemu wtyczek i sklepu z wtyczkami i motywami. Sklep
  dostosowujesz w kodzie źródłowym
- **Interfejsy:** brak API REST i GraphQL, brak gotowych połączeń z systemami ERP,
  platformami handlowymi i przewoźnikami
- **Operatorzy płatności** inni niż PayPal i Stripe
- **Automatyczne kursy walut i kontrola numeru VAT UE:** jedno i drugie robi się ręcznie
- **Wiele magazynów**
- **Marketing:** brak przypomnień o porzuconym koszyku, polecanych produktów i kart
  podarunkowych
- **Subskrypcje**
- **Kreator stron:** jest edytor tekstu, ale układów nie składa się myszą
- **Audyt bezpieczeństwa z zewnątrz** i doświadczenie z bardzo dużymi sklepami

## Funkcje

**Sklep**
- Nowoczesny wygląd z **Bootstrap 5**, **przełączany w panelu** (Admin → Ustawienia → 3 motywy w zestawie: standardowy, północ/ciemny, ocean) – zobacz [Motyw sklepu](#motyw-sklepu)
- **Sześć języków (angielski/niemiecki/francuski/hiszpański/niderlandzki/polski) od razu, z możliwością dodania dowolnego innego, a każdy język można włączyć lub wyłączyć w panelu** – gdy włączony jest więcej niż jeden, w nagłówku jest przełącznik; zobacz [Języki](#języki)
- Lista produktów z sortowaniem (najnowsze, cena, nazwa), **filtrami** (cena, dostępność, opcje takie jak rozmiar i kolor) i **konfigurowalnym stronicowaniem** (20/50/200/wszystko, zapamiętywane dla odwiedzającego) – zobacz [Stronicowanie](#stronicowanie)
- Kategorie o **nieograniczonym zagnieżdżeniu** (kategoria > podkategoria > podkategoria > ...), ze ścieżką nawigacji, menu rozwijanym oraz własnym zdjęciem i kolejnością
- **Wyszukiwanie** w produktach i kategoriach (`/search`): słowa w dowolnej kolejności, liczba mnoga, znaki diakrytyczne, literówki, numery artykułów z myślnikami i bez, wartości opcji – najlepsze wyniki na początku, z tym samym sortowaniem i filtrami co w kategoriach
- Strona produktu z wyborem opcji (np. rozmiar, kolor), która pokazuje cenę, stan, numer artykułu i zdjęcie wybranej kombinacji, przycisk „Do koszyka” zależny od stanu magazynowego, **galeria wielu zdjęć** (karuzela Bootstrap + miniatury) z opisem każdego oraz **oznaczenia rabatów czasowych** z okresem obowiązywania – zobacz [Rabaty i okresy dostępności](#rabaty-i-okresy-dostępności)
- **Konfigurowalny VAT** – wszystkie ceny zawierają podatek, od listy po fakturę; koszyk, kasa i faktura podają zawarty podatek według stawek – zobacz [VAT](#vat)
- Koszyk w sesji (dodawanie/zmiana/usuwanie, z kontrolą stanu) i przycisk **„Kontynuuj zakupy”**, który wraca do ostatnio oglądanego produktu
- Kasa z **PayPal**, **kartą kredytową**, Klarna, Amazon Pay, poleceniem zapłaty SEPA, EPS, Bancontact, iDEAL, Przelewy24 i TWINT (Stripe Checkout), **przelewem**, fakturą, gotówką przy odbiorze osobistym lub za pobraniem – zobacz [Płatności](#płatności)
- **Kraj i waluta** odwiedzającego, z odpowiednim podatkiem i kosztami wysyłki – zobacz [Sprzedaż za granicę](#sprzedaż-za-granicę)
- **Regulamin**, który klienci akceptują, a na życzenie ponownie po jego zmianie
- **Newsletter** z podwójnym potwierdzeniem – zobacz [Newsletter](#newsletter)
- Przy składaniu zamówienia powstaje **faktura PDF** w języku klienta, z zestawieniem VAT, wysyłana jako załącznik i przechowywana na jego koncie – zobacz [Faktury](#faktury)
- **Produkty cyfrowe** – pliki do pobrania po zapłacie, bez magazynu i wysyłki, z linkiem w e-mailu, a na życzenie z **kluczami licencyjnymi** – zobacz [Produkty cyfrowe](#produkty-cyfrowe)
- **Kody rabatowe**, **lista życzeń**, **opinie** klientów, którzy otrzymali produkt (widoczne po zatwierdzeniu), i **„Zamów ponownie”** – zobacz [Kody rabatowe i opinie](#kody-rabatowe-i-opinie)
- **Czas dostawy** i **cena jednostkowa** (za kg, litr, metr ...) przy produkcie, w koszyku i kasie; **numer przesyłki** prowadzi do przewoźnika
- **Gotowy dla wyszukiwarek** – opisy, adresy kanoniczne, powiązania języków, dane strukturalne, `sitemap.xml`; zmniejszone zdjęcia produktów z `srcset`
- Strona potwierdzenia zamówienia + edytowalne e-maile HTML dla rejestracji, resetu hasła i każdego etapu zamówienia – zobacz [Szablony e-maili](#szablony-e-maili)
- Konta klientów (rejestracja/logowanie/historia zamówień, własne dane, hasło, e-mail, wiele adresów) z **samodzielnym eksportem danych i usunięciem konta** – zobacz [Ochrona danych (RODO)](#ochrona-danych-rodo)
- **Edytowalne strony** – dane firmy, prywatność, o nas i prawa autorskie są przygotowane jako szablony do edycji, a własne strony możesz dodać (`/page/{slug}`)
- **Dostępny** – przystosowany do czytników ekranu, klawiatury i powiększonego tekstu, zgodnie z WCAG 2.2 AA – zobacz [Dostępność](#dostępność)
- **Edytowalne menu główne i menu stopki**, oba zagnieżdżane i zarządzane w panelu ([Menu](#menu))
- **Formularz kontaktowy** (z limitem wysyłek i polem-pułapką) ze skrzynką w panelu
- **Działające prawo odstąpienia od umowy** – klient otwiera kwalifikujące się zamówienie albo bez konta podaje numer zamówienia i e-mail i sam składa odstąpienie (które artykuły, opcjonalnie powód), a Ty je sprawdzasz i zatwierdzasz w panelu; artykuły higieniczne i udostępnione pliki są wykluczane automatycznie
- **RMA / reklamacje** – zgłoszenie problemu z konkretnym artykułem w ramach odpowiedzialności ustawowej lub gwarancji producenta, ze zdjęciami; uprawnienie wynika z okresu ustawionego przy produkcie i jest sprawdzane na serwerze
- **Dokumenty prawne** do pobrania według rodzaju/języka (`/legal/{type}`) – pouczenie o odstąpieniu, warunki gwarancji itd. – przesłane jako PDF lub utworzone z tekstu wpisanego w panelu

**Wiersz poleceń** (`bin/shoprex`)
- **Każda funkcja sklepu w terminalu**, z wynikiem JSON dla skryptów – zobacz [Wiersz poleceń](#wiersz-poleceń)

**Panel administracyjny** (`/admin`)
- **Instalacja z asystentem** – bez ręcznego importu SQL, zobacz niżej
- **Tryb konserwacji w dwóch wariantach** z edytowalnymi tekstami: całkiem zamknięty albo zamknięty dla zakupów, a klienci nadal mogą zająć się zamówieniami; zobacz [Konserwacja](#konserwacja)
- **Wiele sklepów w jednej instalacji** – każdy z własną domeną lub podkatalogiem, klientami, zamówieniami, stronami, e-mailami i ustawieniami; wspólne są produkty, stan magazynowy i panel, a konta pracowników można ograniczyć do wybranych sklepów; zobacz [Wiele sklepów](#wiele-sklepów-domen-i-podkatalogów)
- **Wiele kont administratorów z rolami** – superadministrator (pełny dostęp), menedżer (produkty, zamówienia, treści) i obsługa klienta (wnioski i opinie), z opcjonalnym **logowaniem dwuetapowym**; zobacz [Role administratorów](#role-administratorów)
- **Konta testowe** na próby – zamówienia z nich używają symulowanej płatności, nigdy nie zmieniają prawdziwego stanu magazynu i nie wchodzą do raportów finansowych; zobacz [Użytkownicy testowi](#użytkownicy-testowi)
- Zarządzanie produktami (tworzenie, edycja, usuwanie, powielanie, filtry, opcje z **dopłatami** oraz **stanem, numerem artykułu i zdjęciem dla każdej kombinacji**, jedno zdjęcie na opcję, **rabat na artykuł + planowanie dostępności**, **cena netto lub brutto z przeliczaniem na żywo**, długość rękojmi/gwarancji producenta dla każdego produktu + oznaczenia baterii/higieny) i osobny **menedżer zdjęć**: przesyłanie wielu naraz (dane o miejscu i aparacie są usuwane), opis każdego, sortowanie przeciąganiem, wybór głównego i **przycinanie w Cropper.js** (ramka i szerokość/wysokość wyniku; przyciętą wersję tworzy serwer przez GD)
- **Eksport CSV** produktów, zamówień i księgowań oraz **import produktów** z podglądem – zobacz [Pliki CSV](#pliki-csv)
- Zarządzanie kategoriami (nieograniczone zagnieżdżenie, kolejność, zdjęcie, ukrywanie, ta sama nazwa w różnych miejscach; stare adresy kategorii i produktów po zmianie nazwy są przekierowywane)
- Zarządzanie magazynem (stan każdego produktu i kombinacji z wyszukiwaniem i filtrami, ręczne korekty, dziennik ruchów wyraźnie oznaczający zamówienia testowe, ostrzeżenia o niskim stanie)
- **Stawki podatku** – wiele stawek VAT z jedną domyślną; VAT można całkiem wyłączyć – zobacz [VAT](#vat)
- **Strony** – edytor tekstu formatowanego (SunEditor) z tabelami i widokiem HTML dla wymienionych stron
- **Menu** – zarządzanie menu głównym i menu stopki przeciąganiem (SortableJS), z linkami do własnych adresów, kategorii lub stron i zagnieżdżaniem dla menu rozwijanych
- **Klienci biznesowi**, każda część włączana osobno: konta firmowe, grupy klientów, ceny progowe, ceny netto, minimalne ilości, oferty, e-faktury – zobacz [Klienci biznesowi](#klienci-biznesowi)
- **Szablony e-maili** – wspólny nagłówek i stopka oraz temat/treść każdego e-maila, w każdym języku, z listą symboli zastępczych – zobacz [Szablony e-maili](#szablony-e-maili)
- **Ustawienia** – dane sklepu, dane bankowe, domyślna liczba produktów na stronę, język domyślny, VAT, czas przechowywania danych i motyw sklepu
- Finanse (pulpit przychodów, przychody według miesiąca/metody płatności, księga transakcji, **roczny raport do druku** ze wszystkimi opłaconymi zamówieniami wybranego roku, tylko prawdziwe zamówienia) – tylko superadministrator
- Zarządzanie klientami (lista, historia zamówień, blokowanie/odblokowanie, tworzenie użytkowników testowych, **eksport/usuwanie danych według RODO**) – tylko superadministrator
- **Zarządzanie zamówieniami** – zmiana statusu zamówienia i płatności, powiadamianie klientów, pobieranie faktury i **ponowne wysyłanie jej e-mailem**, oznaczenie i filtr zamówień testowych, **ręczne tworzenie zamówień** (istniejący klient lub gość, z ceną/podatkiem/wysyłką/stanem przeliczanymi na serwerze) i **zmiana pozycji zamówienia** (także opłaconego lub zafakturowanego – księga i faktura pozostają zgodne, a każda zmiana jest zapisywana) – wszystko to dla menedżera i superadministratora. Dla wielu zamówień naraz: ustawienie statusu, druk **dokumentów dostawy** lub **listy kompletacji**. **Anulowanie zamówienia** (nigdy prawdziwe usunięcie – stan wraca do magazynu, a zamówienie zostaje dla księgowości) i **zwrot pieniędzy** przez PayPal/Stripe może wykonać tylko superadministrator.
- **Wiadomości kontaktowe** – skrzynka formularza kontaktowego, ze statusem – superadministrator i obsługa klienta
- **Odstąpienia od umowy** – sprawdzanie/zatwierdzanie/odrzucanie wniosków klientów, z opcjonalnym e-mailem do klienta – superadministrator i obsługa klienta
- **Reklamacje** – sprawdzanie zgłoszonych wad i zapis rozwiązania, z opcjonalnym e-mailem do klienta – superadministrator i obsługa klienta
- **Dokumenty prawne** – zarządzanie wspomnianymi dokumentami według rodzaju i języka, przesłanie PDF lub utworzenie z tekstu – tylko superadministrator

## Wymagania

- PHP 8.1+ z rozszerzeniami `pdo_mysql`, `curl`, `gd` (przycinanie zdjęć), `iconv` i `mbstring` (kodowanie tekstu faktur PDF) – w większości instalacji PHP wszystkie są dostępne i domyślnie włączone
- MySQL 5.7+ / MariaDB 10.3+
- Do e-maili: dane logowania do konta pocztowego (SMTP) albo serwer, na którym działa `mail()` z PHP
- Apache z `mod_authz_core`/`mod_headers`, aby działały dołączone pliki `.htaccess` (zobacz [Bezpieczeństwo](#bezpieczeństwo)) – w nginx przenieś ich reguły do bloku serwera, bo nginx nie czyta `.htaccess`

## Instalacja

1. **Uruchomienie lokalne** na wbudowanym serwerze PHP, z katalogu głównego projektu:
   ```bash
   php -S localhost:8000
   ```
   Na prawdziwym hostingu skieruj katalog główny serwera WWW na ten folder **albo na jego
   podkatalog** (np. `https://example.com/shopRex/`) – jedno i drugie działa bez zmian w
   kodzie, zobacz [Wiele sklepów, domen i podkatalogów](#wiele-sklepów-domen-i-podkatalogów). Upewnij się, że `config/`,
   `lang/`, `sql/`, `src/`, `storage/`, `bin/` i `tests/` **nie** są dostępne z sieci (albo
   dodaj blokującą je regułę w `.htaccess`/nginx) – wszystko, czego potrzebuje przeglądarka,
   jest w katalogu głównym, `assets/`, `themes/` i `uploads/`.

2. **Otwórz witrynę w przeglądarce.** Za pierwszym razem każda strona (sklep lub panel)
   przekierowuje do instalatora, [install.php](install.php):
   1. **Sprawdzenie wymagań** – wersja PHP, rozszerzenia `pdo_mysql`/`curl` oraz prawo zapisu w `config/` i `uploads/products/`.
   2. **Witryna i baza danych** – pole **Adres witryny** jest już wypełnione, bo protokół, host i podkatalog są rozpoznawane z żądania (popraw je, jeśli się nie zgadza, np. za odwrotnym proxy – zobacz [Wiele sklepów, domen i podkatalogów](#wiele-sklepów-domen-i-podkatalogów)); podaj host, port, nazwę, użytkownika i hasło bazy danych. Jeśli baza nie istnieje, zostanie utworzona, a schemat zaimportowany automatycznie (opcjonalnie z przykładową zawartością). Powstaje wtedy `config/installed.php` – **nie trafia do gita**, bo zawiera hasło do bazy danych.
   3. **Konto administratora** – nazwa użytkownika, e-mail i hasło pierwszego administratora, który otrzymuje rolę **superadministratora**.

   Gdy istnieje już konto administratora, `install.php` na stałe odmawia ponownego
   uruchomienia (także przy bezpośrednim otwarciu), więc nie da się nim wymazać działającego
   sklepu. Jeśli kiedyś trzeba będzie ręcznie zmienić połączenie z bazą danych, edytuj
   `config/installed.php` (albo zmień adres w **Admin → Sklepy** bez ruszania
   połączenia).

   Sklep: http://localhost:8000/index.php
   Panel: http://localhost:8000/admin/login

   **Ponowna instalacja z zachowaniem danych:** podaj tę samą bazę danych. Instalator
   zatrzyma się, bo jest w niej już sklep, i zaproponuje „Instaluję ten sklep ponownie:
   zachowaj jego dane”. Po zaznaczeniu zapisywany jest tylko `config/installed.php`; produkty,
   klienci, zamówienia, ustawienia i konta administratorów pozostają bez zmian. Skopiuj też
   stare foldery `uploads/` i `storage/` (zdjęcia, faktury, dokumenty). Dwa różne sklepy
   potrzebują osobnych baz danych. W wierszu poleceń: `bin/shoprex install --keep-data`.

   Bez przeglądarki: `bin/shoprex install`, zobacz [Wiersz poleceń](#wiersz-poleceń).

   *(Całkiem ręcznie: możesz też pominąć instalator, wykonując samodzielnie
   `mysql -u root -p twoja_baza < sql/schema.sql` i ustawiając zmienne środowiskowe
   `SHOPREX_DB_*` – zobacz `config/config.php`. Trzeba wtedy jeszcze samemu
   dodać wiersz w `admin_users`.)*

## Wiele sklepów, domen i podkatalogów

Program działa zarówno w katalogu głównym domeny, jak i w podkatalogu, np.
`https://example.com/shopRex`. Instalator pyta o adres; później zmienia się go w
**Admin → Sklepy**, gdzie dodaje się też kolejne sklepy. Wszystkie korzystają z tego
samego folderu programu i tej samej bazy danych. Dla odwiedzających są to osobne sklepy.

**1. Skieruj adres do tego folderu** na serwerze WWW:

| Nowy adres | Co zrobić |
|---|---|
| Inna domena lub subdomena | Ustaw ten sam katalog główny. Do HTTPS potrzebny jest certyfikat. |
| Folder pod adresem, który już tu prowadzi, np. `example.com/outlet`, jeśli `example.com` jest sklepem | Nic |
| Każdy inny folder | W Apache `Alias /outlet /sciezka/do/shopRex` albo dowiązanie symboliczne do tego folderu |

**2. Dodaj sklep w Admin → Sklepy.** Nowy sklep zaczyna jako kopia innego: ustawienia,
strony, menu, e-maile i metody wysyłki, a na życzenie także te same produkty. Potem
wybierz go u góry panelu i sprawdź ustawienia, teksty prawne i konta płatności.

| Osobno w każdym sklepie | Wspólne dla wszystkich |
|---|---|
| Nazwa, wygląd, języki, dane firmy, metody płatności i wysyłki | Produkty, kategorie, ceny i **stan magazynowy** |
| Klienci, koszyki, zamówienia, faktury, zwroty, wiadomości, oferty, opinie | Stawki VAT, waluta, grupy klientów, kraje |
| Strony, menu, e-maile, kupony, newsletter, dokumenty prawne, konserwacja | Numeracja, aby żaden numer faktury się nie powtórzył |

- **Produkty i kategorie**: w formularzu zaznacza się sklepy, w których są dostępne.
  Teksty i ceny są wszędzie takie same; aby mieć inną cenę, zduplikuj produkt.
- **Panel**: jest jeden, pod adresem sklepu głównego. U góry wybiera się jeden sklep lub
  wszystkie.
- **Pracownicy**: w **Admin → Konta administratorów** konto menedżera lub obsługi klienta
  można ograniczyć do jednego lub kilku sklepów. Nie widzi wtedy niczego z pozostałych.
- **Odwiedzający** mają w każdym sklepie osobne konto, koszyk i logowanie, także w tej
  samej domenie.
- **Wiersz poleceń**: `shop:list`, `shop:create`, `shop:update` i `shop:delete`. Z
  `--shop=<nazwa>` każde polecenie dotyczy jednego sklepu; bez tego ustawienia i strony
  należą do sklepu głównego.

Adres zaczynający się od `https://` przekierowuje każde nieszyfrowane żądanie HTTP na
HTTPS.

## Wiersz poleceń

Wszystko, co potrafi sklep, jest też dostępne w terminalu:

```bash
bin/shoprex                       # wszystkie polecenia
bin/shoprex help product:create   # jedno polecenie szczegółowo

bin/shoprex product:create --name="Koszulka" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Rozmiar=S,M" --option "Kolor=Czerwony,Niebieski" --variant "S,Czerwony=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Niebieski" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language pl
```

| Grupa | Do czego |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Katalog, tłumaczenia, opcje, zdjęcia, klucze licencyjne, magazyn |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Zamówienia (ręcznie lub przez kasę), oferty, faktury, odstąpienia, reklamacje, raport roczny |
| `customer:` `group:` `contact:` `admin:` | Klienci, grupy klientów, eksport/usuwanie według RODO, wiadomości, konta administratorów |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Strony, menu, newsletter, dokumenty prawne, szablony e-maili, e-mail testowy i dziennik e-maili |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Ustawienia, otwieranie i zamykanie sklepu, VAT, metody wysyłki, numeracja |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Instalacja, kontrola stanu, najważniejsze liczby, dziennik audytu, raport błędów, zadania codzienne, bezpośredni dostęp do każdej strony lub formularza |

- **Bez logowania.** Kto może uruchamiać pliki w folderze projektu, i tak może odczytać
  `config/installed.php`, a więc i bazę danych, dlatego wiersz poleceń ma zawsze pełne uprawnienia.
  Zmiany widać w Admin → Dziennik audytu jako `cli:<użytkownik systemu>`. Serwer WWW nigdy nie
  udostępnia `bin/`.
- **Te same reguły co na stronie.** Polecenia przechodzą przez te same kontrolery co strony, z tymi
  samymi kontrolami, zmianami stanu i e-mailami.
- **Aktualizacja zmienia tylko to, co podasz.** Wszystko inne zachowuje wartość.
- **Do skryptów:** `--json` wypisuje dane, błędy trafiają na wyjście błędów, a kod wyjścia to 0
  (gotowe), 1 (niepowodzenie) lub 2 (błędne użycie). Usuwanie i anulowanie wymaga potwierdzenia;
  `--yes` pomija pytanie i jest konieczne, gdy nikt nie może odpowiedzieć. `--content=@page.html`
  czyta wartość z pliku, a `-` ze standardowego wejścia – tak podawaj hasła, które inaczej byłyby
  widoczne na liście procesów. Wartość, która naprawdę zaczyna się od `@`, zapisz z `@@`.
- **Uruchamiaj jako użytkownik serwera WWW**, gdy zapisywane są pliki (zdjęcia, faktury), bo inaczej
  strona może ich później nie móc zastąpić: `sudo -u www-data bin/shoprex ...`

Instalacja bez przeglądarki:

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Bezpieczeństwo

- **CSRF**: każdy formularz i wywołanie AJAX, które coś zmienia, chroni token sesji (`Core\Csrf` oraz mała
  własna kopia `csrfField()`/`requireCsrf()`/`verifyCsrf()` w `install.php`, które w tym momencie nie może
  jeszcze używać klas aplikacji – oba korzystają z tego samego klucza sesji). `verifyCsrf()` wymaga, aby
  *zarówno* przesłany token, jak i token sesji były niepuste, zanim je porówna: `hash_equals('', '')` zwraca w
  PHP `true`, więc bez tej kontroli sfałszowane żądanie bez tokenu mogłoby przejść, gdy sesja ofiary jeszcze
  go nie miała. Ciasteczko sesji jest `HttpOnly`, `SameSite=Lax`, a przy HTTPS także `Secure`
  (`config/config.php`), a logowanie i rejestracja odnawiają identyfikator sesji (`regenerateSession()`), co
  chroni przed jej przejęciem.
- **Zabezpieczenia w `.htaccess`** (tylko Apache, zobacz [Wymagania](#wymagania)): katalog główny wysyła
  `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` i `Permissions-Policy` oraz blokuje ukryte
  pliki; `config/`, `lang/`, `sql/`, `src/`, `bin/`, `tests/` i `storage/` są całkiem zamknięte dla
  bezpośredniego dostępu z sieci; `uploads/` nie wykonuje PHP (dodatkowa ochrona przed złośliwymi plikami);
  faktury w `storage/` wydaje tylko trasa z kontrolą dostępu `/order/{orderNumber}/invoice`.
- **Wymuszanie HTTPS**: gdy adres sklepu (**Admin → Sklepy**) używa `https://`, każde żądanie
  HTTP jest przekierowywane kodem 301 na HTTPS (`config/config.php`, z uwzględnieniem `X-Forwarded-Proto` za
  odwrotnym proxy). Zależy to od protokołu w adresie witryny i nie jest zawsze włączone, więc adres
  `http://` – praca lokalna, środowisko testowe jeszcze bez HTTPS – nigdy nie jest wymuszany ani nie wpada w
  pętlę. Równoważna wersja na poziomie serwera (domyślnie zakomentowana) jest w `.htaccess` katalogu
  głównego, jeśli wolisz, by robił to Apache jeszcze przed PHP.
- Hasła są haszowane przez `password_hash()`/`password_verify()` (bcrypt); wszędzie używane są zapytania
  przygotowane.

Pełnego profesjonalnego audytu bezpieczeństwa nie było – przed użyciem produkcyjnym sprawdź kod, zwłaszcza
przesyłanie plików i dostęp do panelu.

## Role administratorów

Zdefiniowane w `Core\Auth\AdminAuth`:

| Rola | Dostęp |
|---|---|
| **Superadministrator** | Wszystko: produkty, kategorie, magazyn, strony, menu, zamówienia (także anulowanie), finanse, klienci, ustawienia, konserwacja, wysyłka i zarządzanie innymi kontami administratorów |
| **Menedżer** | Produkty, klucze licencyjne, grupy klientów, oferty, kody rabatowe, opinie, kategorie, magazyn, strony, menu i newsletter oraz **zamówienia** (podgląd, zmiana statusu, ręczne tworzenie i zmiana pozycji, ale bez anulowania i zwrotów pieniędzy) – bez dostępu do finansów, klientów, ustawień, wysyłki, krajów i walut oraz kont administratorów |
| **Obsługa klienta** | Widzi zamówienia, nie zmieniając ich, i zajmuje się odstąpieniami, reklamacjami, wiadomościami kontaktowymi i opiniami |

Kontami zarządzasz w **Admin → Konta administratorów** (tylko superadministrator): tworzenie kont,
przypisywanie roli, wyłączanie i ponowne włączanie, reset hasła lub usuwanie. Zawsze zostaje co najmniej
jeden aktywny superadministrator – ostatniego nie można usunąć, obniżyć mu roli ani go wyłączyć.

Konto menedżera lub obsługi klienta można ograniczyć do wybranych sklepów, zobacz
[Wiele sklepów](#wiele-sklepów-domen-i-podkatalogów).

Każdy ustawia **logowanie dwuetapowe** i zmienia swoje hasło pod własnym nazwiskiem na dole menu. Logowanie
wymaga wtedy także kodu z aplikacji uwierzytelniającej albo jednego z dziesięciu kodów odzyskiwania. Jeśli
ktoś straci jedno i drugie, superadministrator wyłącza je w kontach administratorów albo na serwerze:
`bin/shoprex admin:update <nazwa> --reset-two-factor`.

Aby dodać rolę, dopisz etykietę do `AdminAuth::ROLES` i w `AdminAuth::CAPABILITIES` w tym samym pliku wskaż, do
których działów daje dostęp; dostosuj też `ENUM` kolumny `role` w `sql/schema.sql` (albo `ALTER TABLE
admin_users MODIFY role ENUM(...)` w istniejącej bazie). „Zamówienia” i „anulowanie zamówienia” to dwa osobne
uprawnienia (`orders` / `orders_delete`), właśnie po to, by rola mogła mieć jedno bez drugiego, tak jak tutaj
menedżer.

## Motyw sklepu

**Admin → Ustawienia** ma dwa niezależne wybory, oba działają od razu dla wszystkich odwiedzających:

### Układ (pakiety motywów)

Układ to całkiem inna budowa strony, a nie tylko kolory – na przykład dołączony pakiet **Sidebar Filters**
umieszcza drzewo kategorii w stałym pasku po lewej zamiast w górnym rzędzie. Pakiety leżą w `themes/<key>/` i są
rozpoznawane automatycznie, tak jak języki z `lang/*.php`. **Aby dodać pakiet**, utwórz
`themes/<key>/theme.json` (`{"name": "...", "description": "..."}`, dla innych języków także `"translations":
{"de": {"name": "...", ...}}`); pojawi się sam w Admin → Ustawienia → Układ, bez zmian w kodzie. Pakiet może
zastąpić dowolny z trzech szablonów plikiem o tej samej nazwie:

| Plik | Zastępuje | Gdy go brak |
|---|---|---|
| `header.php` | Wszystko od `<html>` do otwarcia `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Wszystko od zamknięcia `<main>` | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | Listę produktów (strona główna, kategoria, wyszukiwanie w kategorii) | `src/Views/storefront/theme/default/home.php` |

Pakiet potrzebuje tylko tych plików, które naprawdę zmienia – pakiet **Default** nie ma żadnego, a **Sidebar
Filters** zastępuje tylko `home.php` i ma własny `style.css` (ładowany po `assets/css/style.css`, więc może
uzupełnić lub zmienić wygląd bez ruszania głównego arkusza). *Szablony* pakietu leżą w
`src/Views/storefront/theme/<key>/` (bez dostępu z sieci), a jego *manifest i pliki statyczne* (`theme.json`,
`style.css`) w `themes/<key>/` (dostępne) – zobacz [claude_architecture.md](claude_architecture.md). Wyborem
pliku zajmuje się `Core\ThemeManager::resolve()`, wywoływane z `Core\Renderer::render()`/`renderSlot()`; każdy
kontroler sklepu używa jednej z nich, zamiast samemu dołączać nagłówek. Celowo **nie** da się przesłać motywu
jako .zip w przeglądarce – pozwoliłoby to każdemu z dostępem do panelu uruchomić na serwerze dowolny kod PHP;
dodanie tego byłoby osobną zmianą z własną kontrolą bezpieczeństwa.

### Kolor akcentu

Zmienia kolor przycisków, linków, oznaczeń i paska nawigacji w aktywnym układzie. W zestawie są trzy
(`src/Support/ColorThemes.php`): **Standardowy** (jasny), **Północ** (ciemny, z wbudowanym trybem
`data-bs-theme="dark"` z Bootstrap 5.3) i **Ocean** (jasny, akcent morski). Bootstrap jest dołączony w gotowej
postaci, a nie budowany z Sass, więc kolory jego elementów to stałe wartości, a nie zmienne CSS; dlatego każdy
motyw ustawia własność `--shop-accent`, którą `assets/css/style.css` koloruje dokładnie te klasy Bootstrap,
których używa ten projekt (przyciski, linki, oznaczenia, pola wyboru itd.). Nowy motyw to jeden wiersz w tym
pliku z `bs_theme` (`light`/`dark`), kolorem `accent` i kolorem `navbar_bg` – bez zmian w CSS, chyba że chcesz
pokolorować coś, czego `style.css` jeszcze nie obejmuje.

## Języki

Dostępny po angielsku, niemiecku, francusku, hiszpańsku, niderlandzku i polsku, **zarówno** w sklepie, jak i w
panelu, i przygotowany na kolejne języki bez zmiany kodu każdej strony:

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` i `pl.php` zwracają każdy prostą tablicę `'namespace.key'
  => 'string'` (ponad 1900 kluczy, w każdym pliku te same); `__('key', ['token' => $value])`
  (`Services\I18n::t()`) szuka w bieżącym języku, w razie braku używa angielskiego i wstawia `{token}`.
- **Dodanie języka**: umieść nowy plik `lang/xx.php` z tymi samymi kluczami (`_meta_name` ustala jego nazwę, np.
  `'Italiano'`) – zostanie znaleziony wszędzie tam, gdzie wybiera się język, bez innych zmian. **Admin →
  Ustawienia → Języki** wyjaśnia to również w samym panelu.
- **Włączanie i wyłączanie języków** w **Admin → Ustawienia → Języki** bez usuwania pliku – język pozostaje znany
  (i przydatny np. dla starszego zamówienia lub klienta w tym języku), ale po odznaczeniu znika z każdego
  przełącznika, z `?lang=` i z kart języków w Stronach/Szablonach e-maili/Kategoriach/Produktach
  (`Services\I18n::enabledLanguages()`, w odróżnieniu od `::availableLanguages()` dla „każdego istniejącego
  pliku”). **Gdy włączony jest tylko jeden język, przełącznik znika całkiem** – jest widoczny tylko przy więcej
  niż jednym. Zawsze pozostaje włączony co najmniej jeden język; zapis bez żadnego zaznaczenia włącza z powrotem
  wszystkie.
- Odwiedzający i administratorzy mogą **w każdej chwili zmienić język** przełącznikiem w pasku nawigacji (sklep)
  lub w pasku bocznym (panel) – `?lang=xx` pozostaje w `$_SESSION['language']` do końca wizyty
  (`getCurrentLanguage()`/`languageSwitchUrl()`). Dopóki nie wybiorą, obowiązuje **Admin → Ustawienia → Język**
  (`default_language`), który sam musi być włączony. Po jego zmianie nazwy produktów, kategorii, pozycji menu,
  metod wysyłki i stawek podatku zamieniają się miejscami ze swoimi tłumaczeniami. Pyta o niego także instalator,
  dostępny w każdym języku z `lang/` (`bin/shoprex install --language=pl`).
- Daty również zależą od języka (`formatLocalDate()`: `Aug 25, 2026` / `25.08.2026` / `25 août 2026`, po polsku
  `25.08.2026`) – `date()` w PHP nie zna języków, więc język z nazwami miesięcy słownie potrzebuje tam własnej
  listy, jak francuski; zapis cyframi nie potrzebuje żadnej. Warto o tym wiedzieć, gdy dodasz własny język, a
  daty wyglądają po angielsku.
- **Zakres**: powyższe obejmuje interfejs (nawigację, etykiety, przyciski, komunikaty, e-maile, faktury) we
  wszystkich włączonych językach. **Nazwa produktu, krótki opis, opis oraz nazwy i wartości opcji** (np. „Rozmiar”
  / „S, M, L”) też można tłumaczyć – **Admin → Produkty → edycja** ma kartę dla każdego języka; puste pole
  pokazuje tekst w języku domyślnym. Wewnętrznie `products`/`product_options`/`product_option_values` zawierają
  tylko język domyślny; pozostałe są w `product_translations` / `product_option_translations` /
  `product_option_value_translations` (`Services\TranslationOverlay` nakłada je przy wyświetlaniu). Wyszukiwanie i
  sortowanie według nazwy (`Services\ProductListing`) też używają przetłumaczonego tekstu. **Nazwy kategorii** i
  ich `intro_text` tłumaczysz tak samo w Admin → Kategorie. Strony (tabela `pages`) działają inaczej: jeden cały
  wiersz na język – zobacz Admin → Strony.

## Dostępność

Sklep, panel i instalator stosują wytyczne Web Content Accessibility Guidelines (WCAG) 2.2 na poziomie AA. W
praktyce: każda funkcja działa z klawiatury, także sortowanie i przycinanie; pola, przyciski, zdjęcia i tabele mają
nazwy; błędy prowadzą do swojego pola; kolory mają wystarczający kontrast we wszystkich trzech motywach; tekst można
powiększyć do 400%.

Co zależy od Ciebie:

- **Opisz zdjęcia swoich produktów** (Produkt → Zdjęcia). Czytniki ekranu odczytują ten tekst.
- Używaj na stronach nagłówków i list z edytora oraz linków, które mówią, dokąd prowadzą.
- Nowe sklepy mają w stopce stronę „Dostępność”. **To szablon**: sprawdź go, uzupełnij albo ukryj pozycję menu. W UE
  europejski akt o dostępności może wymagać takich informacji i dostępnego sklepu.

Znane ograniczenia: pliki PDF (faktury, raport roczny) nie są oznaczone dla czytników ekranu; strona zamówienia
zawiera te same informacje. Sklep sprawdzono testami automatycznymi, w przeglądarce i z klawiatury, ale nie robił tego
niezależny ekspert ani nie użyto każdego czytnika ekranu.

## Menu

**Admin → Menu** zarządza dwoma niezależnymi menu, które można zagnieżdżać:
- **Menu główne** – pasek nawigacji w `header.php` aktywnego motywu, z listami rozwijanymi dla pozycji zawierających inne.
- **Menu stopki** – lista linków w `footer.php` aktywnego motywu.

Każda pozycja to **własny adres URL**, **kategoria** (prowadzi do `/category/{slug}`, łącznie z produktami podkategorii)
albo **strona** (prowadzi do `/page/{slug}`). Kolejność zmieniasz, przeciągając uchwyt &#10021; (zapis od razu przez
`POST /admin/menus/reorder`) – przeciąganie zmienia tylko kolejność na tym samym poziomie i nigdy przypadkiem nie
przenosi pozycji pod inną. Głębokość jest nieograniczona, tak jak w kategoriach.

## Konserwacja

**Admin → Konserwacja** (tylko superadministrator) zamyka sklep dla odwiedzających:

| Stan | Odwiedzający | Zalogowani klienci |
|---|---|---|
| **Sklep jest otwarty** | wszystko | wszystko |
| **Zamknięty, klienci mogą się logować** | strona konserwacji, logowanie, reset hasła, formularz kontaktowy, strony, dokumenty prawne | dodatkowo: historia i szczegóły zamówień, opłacenie otwartego zamówienia, faktury, odstąpienie, zgłoszenie problemu, eksport danych |
| **Całkiem zamknięty** | tylko strona konserwacji | tylko strona konserwacji |

- Nagłówek i tekst można edytować dla obu wariantów w każdym włączonym języku. To zwykły tekst; puste pole przywraca
  tekst standardowy.
- Panel działa zawsze, a każda jego strona przypomina, że sklep jest zamknięty. Administratorzy widzą zamknięty sklep tak
  jak wszyscy. Jeśli nie możesz się zalogować: `bin/shoprex maintenance:set off`.
- Koszyki zostają zachowane. Nowe konta i usuwanie kont czekają na ponowne otwarcie sklepu.
- Jeśli ktoś właśnie płacił w PayPal lub Stripe, gdy sklep zamknięto, płatność zostanie po powrocie zaksięgowana, w obu
  wariantach.
- Zamknięte strony odpowiadają statusem 503 i `Retry-After`, więc wyszukiwarki wrócą później. Zdjęcia i arkusze stylów są
  nadal dostępne, a codzienne zadania działają dalej.
- „Całkiem zamknięty” zamyka też stronę z danymi firmy. Jeśli musi być zawsze dostępna, wpisz te dane w tekst.

## Użytkownicy testowi

W **Admin → Klienci** jest formularz „Utwórz użytkownika testowego” (dowolna nazwa użytkownika/e-mail/hasło), który tworzy
konto klienta z `is_test_account = 1`. Po zalogowaniu na nie w sklepie stale widać pasek **TRYB TESTOWY**, a każde
zamówienie:

- używa `Payment\TestGateway`, który **nie wysyła żadnych żądań do PayPal, Stripe ani nigdzie indziej** i od razu oznacza
  zamówienie jako opłacone (symulacja) – prawdziwe pieniądze nigdy nie są przekazywane, bez względu na wybraną metodę
  płatności;
- trafia do `inventory_log` (próbę można więc prześledzić w **Admin → Magazyn**), ale **nigdy nie zmniejsza prawdziwego
  stanu** – odpowiednie `UPDATE products SET stock_quantity = ...` jest pomijane;
- ma `orders.is_test_order = 1` i dlatego **nie liczy się w żadnych danych finansowych**: przychodach, zwrotach i średniej
  wartości zamówienia, zestawieniach według miesiąca i metody płatności, liczbach na pulpicie ani w księdze transakcji (dla
  zamówień testowych nie powstaje nawet wiersz w `transactions`).

Zamówienia testowe widać w **Admin → Zamówienia** i wśród ostatnich zamówień na pulpicie (w obu miejscach z filtrem i
oznaczeniem `TEST`), żeby można było sprawdzić próbę; nie liczą się tylko w wynikach prawdziwej sprzedaży. Konto testowe
usuniesz w **Admin → Klienci → [konto] → Usuń użytkownika testowego**.

## Stronicowanie

Lista produktów (strona główna, kategorie i wyniki `/search`) oferuje **20 / 50 / 200 / Pokaż wszystko** na stronę. Wybór
odwiedzającego jest zapisany w `$_SESSION['per_page']` i do końca wizyty obowiązuje na wszystkich listach, bez powtarzania w
adresie. Dopóki nic nie wybrano, obowiązuje ustawienie **Admin → Ustawienia → Listy produktów** (`items_per_page_default`,
fabrycznie `20`). Przyciski stron z Bootstrap (`renderPagination()` w `src/view-helpers.php`, korzystające z
`Support\Pagination`) pojawiają się, gdy stron jest więcej niż jedna.

## Rabaty i okresy dostępności

Każdy produkt (**Admin → Produkty → edycja → Rabat / Okres dostępności**) może niezależnie mieć:

- **Rabat** – procentowy lub kwotowy, opcjonalnie z datą i godziną początku i/lub końca. Dopóki obowiązuje, obok ceny na
  liście i na stronie produktu widać oznaczenie (np. „20%” lub oszczędność w euro), a gdy ustawiono daty, także wiersz o
  ważności (`formatDiscountDateRange()` w `src/view-helpers.php`). Sortowanie według ceny używa aktualnej ceny po rabacie.
- **Okres dostępności** – `available_from`/`available_until`. Poza nim produkt jest całkiem ukryty: nie ma go na listach ani
  w wyszukiwaniu, *a* jego bezpośredni adres zwraca 404, jakby nie istniał (`isProductCurrentlyAvailable()`). Dzięki temu
  sprzedaż może się zacząć lub skończyć określonego dnia bez zmiany pola `status`.

## Kody rabatowe i opinie

**Admin → Kody rabatowe**: procent, kwota z podatkiem albo darmowa wysyłka, opcjonalnie z okresem, minimalną wartością, łączną
liczbą użyć i jednym użyciem na klienta. Rabat jest dzielony proporcjonalnie na pozycje, a podatek każdej pozycji liczony od
reszty, więc faktura i księgowania zgadzają się także przy wielu stawkach. Anulowane zamówienia zwracają użycie kodu.

**Admin → Opinie**: klienci mogą ocenić produkt, gdy zamówienie z nim zostało wysłane, i później zmienić swoją opinię. Nic się
nie pojawia, zanim ktoś tego nie zatwierdzi, a strona produktu wyjaśnia, jak opinie są sprawdzane. Można je wyłączyć w
ustawieniach.

## Produkty cyfrowe

Zaznacz „Produkt cyfrowy” w formularzu produktu i tuż pod spodem wybierz jeden lub kilka plików, także już przy tworzeniu.
Później zamieniasz i usuwasz je w „Zarządzaj plikami”. Stan magazynowy, waga i czas dostawy wtedy nie obowiązują; w koszyku ze
zwykłymi artykułami wysyłka jest liczona tylko za nie. Bez pliku produktu nie da się kupić.

- **Udostępnienie:** gdy zamówienie jest opłacone, obojętnie jak, albo gdy ustawisz je na wysłane lub zrealizowane (np. dla
  klientów płacących na fakturę). Klient dostaje e-mail z tajnym linkiem, który działa bez konta; pliki są też na stronie
  zamówienia. Zamówienie złożone z samych plików realizuje się samo.
- **Limity:** fabrycznie 10 pobrań na plik i 365 dni (**Admin → Ustawienia**, 0 = bez limitu), podane na stronie produktu. Na
  stronie zamówienia widzisz, co pobrano, i możesz wysłać link ponownie lub go odnowić; po odnowieniu stary przestaje działać.
  Anulowanie lub pełny zwrot pieniędzy blokuje pliki zamówienia.
- **Prawo odstąpienia:** w kasie klient musi się zgodzić na natychmiastowe udostępnienie pliku i na to, że prawo odstąpienia
  wtedy wygasa. Chwila zgody jest zapisywana i potwierdzana w e-mailu. Zamówienia wpisane ręcznie nie mają takiej zgody, więc
  można od nich odstąpić.
- **Pliki** leżą w `storage/downloads/` i nigdy nie są dostępne bezpośrednio. Duże możesz skopiować przez FTP do
  `storage/incoming/` i potem wybrać w panelu albo dodać przez `bin/shoprex file:add`. Gdy zamienisz plik, wcześniejsi kupujący też
  dostaną nową wersję.

**Klucze licencyjne** włączasz w **Admin → Ustawienia → Więcej funkcji**, a potem wybierasz przy każdym produkcie cyfrowym. Każda
sprzedana sztuka dostaje własny klucz:

| Skąd pochodzi klucz | Co się dzieje |
|---|---|
| Własne klucze, z zapasu | Wpisz je po jednym w wierszu, przy produkcie lub w **Admin → Klucze licencyjne**. Po zapłacie klient dostaje jeden. Nie da się sprzedać więcej, niż jest. |
| Tworzone przez Ciebie do każdego zamówienia | Dla kluczy z własnego programu. Po zapłacie klient może od razu pobrać pliki i czyta, że klucz przyjdzie później. Zamówienie czeka na pulpicie; wpisz klucz na jego stronie, a sklep wyśle go e-mailem. |
| Generowane przez sklep | Losowe klucze, np. `K7PQM-2XH4D-9RTWA-BC6EF`. Sklep nie ma usługi, w której Twój program mógłby je sprawdzić. |

Klient znajdzie klucze w e-mailu, na stronie zamówienia i pod linkiem do pobrania. Wydany klucz nigdy nie jest sprzedawany
ponownie, także po anulowaniu.

Nie ma: streamingu. Produkty cyfrowe dla konsumentów z innych krajów UE mogą wymagać stawki ich kraju, zobacz
[Sprzedaż za granicę](#sprzedaż-za-granicę); zapytaj doradcę podatkowego.

## Pliki CSV

Produkty, zamówienia (listy, jeden wiersz na artykuł) i księgowania (**Finanse**) można zapisać jako CSV. Po angielsku pliki
używają przecinków i kropek, we wszystkich innych językach średników i przecinków dziesiętnych; arkusze kalkulacyjne otwierają
oba od razu.

**Admin → Produkty → Import CSV** wczytuje z powrotem wyeksportowany format. Produkty są rozpoznawane po `sku`; kolumny, których
brak w pliku, pozostają bez zmian, a wiersze z błędami są pomijane. Podgląd pokazuje każdą zmianę, zanim cokolwiek zostanie
zapisane. Nowe produkty bez kolumny `tax_rate` dostają stawkę domyślną. Opcje oraz stan produktów z opcjami nie są objęte.

## VAT

**Admin → Ustawienia → VAT** włącza lub wyłącza podatek w całym sklepie (`vat_enabled`). W **Admin → Stawki podatku** zarządzasz
dowolną liczbą stawek (np. „Podstawowa 23%”, „Obniżona 8%”), z których jedna jest domyślna dla nowych produktów.

- **Cena produktu** (Admin → Produkty → edycja → Cena i VAT): wybierz stawkę i podaj cenę **netto lub brutto** – podpowiedź w
  JavaScript pokazuje podczas pisania drugą wartość, a serwer sam liczy i zapisuje cenę **netto** (nigdy nie ufa obliczeniom
  przeglądarki). `products.price_entry_mode` pamięta, którą podano, żeby formularz następnym razem pokazał ją tak samo.
- **W sklepie** zawsze widać cenę **brutto** (z podatkiem) (`getGrossPrice()` w `src/view-helpers.php`, korzystające z
  `Services\TaxCalculator`), z informacją, że zawiera VAT.
- **Koszyk, kasa, zamówienia, e-maile i faktura** używają tych samych cen brutto i podają VAT **zawarty** w sumie, jeden wiersz na
  stawkę. Wysyłka jest opodatkowana jak towary: przy dwóch stawkach dzielona według ich wartości. Cena netto jest zapisywana z
  czterema miejscami po przecinku, więc każda cena brutto wychodzi dokładnie.
- Każdy wiersz `order_items` zapisuje `tax_rate_percent`/`tax_amount` z chwili zakupu, więc stare zamówienia i faktury pozostają
  poprawne, nawet gdy później zmienisz lub usuniesz stawkę.
- Gdy VAT jest wyłączony, ceny są pokazywane i naliczane dokładnie tak, jak je wpisano, bez doliczania i wyszczególniania podatku.

## Płatności

Połączenia z operatorami są w `src/Payment/` (`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/`InvoiceGateway.php`/`TestGateway.php`, za wspólnym interfejsem `PaymentGateway`):

- **PayPal** – prawdziwe wywołania REST Orders v2 (domyślnie środowisko testowe). Ustaw
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` w **Admin → Ustawienia → Płatność** (ma pierwszeństwo, zapis w tabeli
  `settings`) albo jako stałe w `config/config.php` / zmienne `SHOPREX_PAYPAL_*` (wartość zapasowa). Bez ważnych danych zamówienie i
  tak powstaje i pozostaje „oczekujące”, więc resztę można przetestować lokalnie.
- **Karta kredytowa** – Stripe Checkout Sessions (domyślnie tryb testowy). Dla `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY` jest tak
  samo: ustawienia mają pierwszeństwo przed stałymi, a bez prawdziwych kluczy zamówienie pozostaje oczekujące.
- **Inne metody przez Stripe** – Klarna, Amazon Pay, polecenie zapłaty SEPA, EPS, Bancontact, iDEAL, Przelewy24 i TWINT, każda z
  własnym przełącznikiem w ustawieniach i na początku wyłączona. Muszą być włączone także na Twoim koncie Stripe. Apple Pay i Google
  Pay należą do karty. Polecenie zapłaty trwa kilka dni; do tego czasu zamówienie informuje, że bank je przetwarza.
- **Gotówka przy odbiorze osobistym** i **za pobraniem** – bez operatora, z opcjonalną dopłatą. Pierwsza pojawia się przy metodach
  wysyłki oznaczonych jako odbiór osobisty, druga przy wszystkich innych.
- **Przelew** – bez zewnętrznego API. Zamówienie powstaje jako „oczekujące”, klient dostaje e-mailem Twoje dane bankowe (**Admin →
  Ustawienia → Dane sklepu**), a administrator oznacza zamówienie w **Admin → Zamówienia** jako „opłacone”, gdy wpłyną pieniądze.

**Powiadomienia (webhooki):** wpisz w PayPal i Stripe adresy podane w **Admin → Ustawienia → Płatność**. Płatność liczy się wtedy od
razu, także gdy klient zamknie przeglądarkę przed powrotem. Sklep nie ufa niczemu, co jest w wiadomości: to tylko powód, by zapytać
operatora. Bez webhooków to samo robi w stałych odstępach `order:check-payments` (zobacz niżej).

**Zwroty pieniędzy:** na stronie zamówienia (superadministrator), w całości lub części, albo przy anulowaniu. Jeśli odpowiedź operatora
przepadnie, zwrot pozostaje oznaczony jako otwarty i blokuje kolejne, dopóki nie sprawdzisz go u operatora i nie rozstrzygniesz.

## Sprzedaż za granicę

Na początku wyłączona, w **Admin → Kraje i waluty** (superadministrator):

- **Kraj główny** sklepu i **kraje dostawy**, każdy opodatkowany jak kraj główny, z własnymi stawkami albo bez podatku jako eksport.
- **Ceny za granicą** albo pozostają takie same z podatkiem, albo do ceny netto dolicza się podatek danego kraju.
- **Waluty** z kursem, który ustawiasz samodzielnie. Zamówienie zachowuje swój podatek, walutę i kurs, a księgowość pozostaje w
  walucie sklepu.
- **Koszty wysyłki** dla metody według wagi (**Admin → Wysyłka**), z listą krajów i dopłatą dla każdego. Do kraju, do którego nie
  dociera żadna metoda, nie da się zamówić.

Firmy z innych krajów UE kupują bez podatku, gdy sprawdzisz ich numer VAT UE. Jaki podatek obowiązuje, od jakiego obrotu i gdzie go
zgłosić, to pytanie do doradcy podatkowego.

## Klienci biznesowi

Każda część ma własny przełącznik w **Admin → Ustawienia → Klienci biznesowi**, wszystkie na początku wyłączone:

- **Konta firmowe:** klienci rejestrują się z firmą, numerem VAT UE i oznaczeniem do faktur. Superadministrator zatwierdza je lub odrzuca
  na stronie klienta, a klient dostaje e-mail. Dopiero wtedy obowiązują ceny dla firm.
- **Grupy klientów** z rabatem (**Admin → Grupy klientów**).
- **Ceny progowe**, dla wszystkich lub jednej grupy, w formularzu produktu.
- **Ceny netto** dla grup, które ich chcą; VAT jest doliczany w koszyku.
- **Minimalne ilości**, jednostki opakowania i minimalna wartość zamówienia.
- **Oferty:** klienci proszą o cenę za swój koszyk. Podajesz ją w **Admin → Oferty**, a klient zamawia po tej cenie.
- **E-faktury**, zobacz [Faktury](#faktury).

## Newsletter

Włączasz go w **Admin → Ustawienia → Więcej funkcji**. Wtedy można się zapisać na dole każdej strony, przy rejestracji i na koncie.
Wymaga to zaznaczenia pola zgody, które nigdy nie jest zaznaczone z góry, a następnie potwierdzenia linkiem z e-maila; adresy, których
nikt nie potwierdzi, są usuwane po 7 dniach.

Klienci wypisują się linkiem w każdym newsletterze, bez logowania, albo w **Moje konto → Moje dane**. Działa to także przy wyłączonym
newsletterze; wtedy nic nie jest wysyłane. Gdy klient zmieni e-mail konta, newsletter trafia pod nowy adres.

Newslettery piszesz w **Admin → Newsletter**, dla wszystkich subskrybentów lub jednego języka; wyślij go najpierw do siebie, a potem do
wszystkich. Wychodzą stopniowo przez `cron:mails` albo przycisk na pulpicie. Link do wypisania jest dodawany, nawet gdy szablon e-maila go
nie ma, i działa też z przyciskiem, który pokazują niektóre programy pocztowe. Kto się wypisze, zostaje usunięty z listy.

## Szablony e-maili

Podaj serwer SMTP swojego dostawcy poczty w **Admin → Ustawienia → Wysyłanie e-maili** (lub `bin/shoprex setting:set smtp_host ...`) i
wyślij tam do siebie e-mail testowy. Po zmianie serwera trzeba ponownie wpisać hasło. Możesz też ustawić w środowisku
`SHOPREX_SMTP_HOST`, `_PORT`, `_ENCRYPTION` (`tls`, `ssl` lub `none`), `_USER` i `_PASS`. Bez serwera używane jest `mail()` z PHP.

`Services\Mailer` wysyła przez dołączony PHPMailer. Każda próba trafia do tabeli `email_log`, a pulpit pokazuje, ile nie powiodło się w
ostatnich 7 dniach. E-mail, którego nie da się wysłać, nigdy nie zatrzymuje zamówienia ani rejestracji. E-maile mają wersję HTML i
tekstową; nadawcą jest `SHOPREX_MAIL_FROM` lub, gdy go nie ustawiono, e-mail sklepu z **Admin → Ustawienia**.

Każdy e-mail to `{{_header}}` + treść szablonu + `{{_footer}}`, wszystko edytowalne w każdym języku w **Admin → Szablony e-maili**, gdzie
podane są też dostępne `{{token}}`:

| Szablon | Wysyłany, gdy |
|---|---|
| `_header` / `_footer` | Otaczają każdy e-mail poniżej (wspólny wygląd) |
| `order_confirmation` | Złożono zamówienie – z tabelą artykułów (tworzona automatycznie, bez edycji), fakturą PDF w załączniku oraz stronami „Regulamin” i „Prawo odstąpienia od umowy” ze sklepu |
| `order_notify_shop` | Złożono zamówienie – do sklepu, z linkiem i klientem jako adresem odpowiedzi |
| `order_status_update` | Admin → Zamówienia → przy zmianie statusu zaznaczono powiadomienie klienta |
| `registration_welcome` | Klient się rejestruje |
| `password_reset` | Nie pamiętam hasła (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Zamówienia → ponowne wysłanie faktury |
| `payment_problem_notify_shop` | Pieniądze wpłynęły za anulowane zamówienie, dwa razy lub w złej kwocie – do sklepu |
| `download_ready` | Pliki zamówienia są dostępne albo link jest wysyłany ponownie |
| `license_keys` | Zamówienie dostaje klucze licencyjne później niż pliki |
| `terms_changed` | Zmienia się regulamin, jeśli chcesz wysłać ten e-mail |
| `newsletter_confirm` / `newsletter` | Ktoś się zapisuje / wysyłany jest newsletter |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | Rejestruje się firma – do sklepu / Twoja decyzja – do klienta |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | Klient prosi o ofertę – do sklepu / Twoja odpowiedź – do klienta |
| `payment_reminder` | Przypomnienie o płatności, ręcznie lub przez codzienne zadanie |
| `contact_form_notify_shop` / `contact_form_confirmation` | Wysłano formularz kontaktowy – do sklepu / do nadawcy |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | Złożono odstąpienie – do klienta / do sklepu |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Admin → Odstąpienia od umowy → decyzja z powiadomieniem klienta |
| `rma_ticket_received` / `rma_ticket_notify_shop` | Zgłoszono wadę – do klienta / do sklepu |
| `rma_ticket_status_update` | Admin → Reklamacje → zmiana statusu z powiadomieniem klienta |
| `account_deletion_warning` | Czyszczenie nieaktywnych kont według RODO, 3 miesiące przed usunięciem – zobacz [Ochrona danych (RODO)](#ochrona-danych-rodo) |

Gdy szablonu brakuje w danym języku, używana jest wersja angielska (`Mailer::getTemplate()`), więc tłumaczyć trzeba tylko to, co samodzielnie
zmienisz.

## Faktury

Przy składaniu zamówienia powstaje faktura PDF (`InvoiceGenerator::generateForOrder()`, wywoływane z
`Services\CheckoutService::placeOrder()` zaraz po utworzeniu zamówienia) w języku zamówienia. Jest ona:

- **wysyłana** jako załącznik do potwierdzenia zamówienia;
- **przechowywana** w `storage/invoices/` (nigdy niedostępnym bezpośrednio z sieci – zobacz [Bezpieczeństwo](#bezpieczeństwo)) i zapisywana w
  tabeli `invoices`;
- **do pobrania** dla klienta w historii zamówień (`/account`) i dla każdego administratora w Admin → Zamówienia, w obu przypadkach przez
  `/order/{orderNumber}/invoice`, które najpierw sprawdza, czy zamówienie należy do pytającego albo czy jest to administrator.

Samą fakturę – nazwę sklepu, numer faktury i zamówienia, adres rozliczeniowy, tabelę artykułów i w razie potrzeby VAT według stawek – rysuje
`Services\SimplePdf`, cienka warstwa nad dołączonym tFPDF z osadzoną czcionką.

**E-faktury** (**Admin → Ustawienia → Klienci biznesowi**, na początku wyłączone): faktura dla firmy jest wtedy plikiem PDF/A-3 z danymi w XML
w środku (ZUGFeRD / Factur-X, profil EN 16931). Jeśli oznaczenie klienta to Leitweg-ID, jakie mają niemieckie urzędy, jest też plik XRechnung, w
e-mailu i pod `/order/{orderNumber}/invoice.xml`. Ustawienia wymieniają, czego jeszcze brakuje, np. adresu sklepu lub IBAN. Pliki powstają według
normy i sprawdzają je własne testy sklepu, ale nie oficjalny walidator; najpierw wypróbuj jeden ze swoim odbiorcą.

## Ochrona danych (RODO)

- **Eksport**: każdy klient może pobrać wszystko, co shopRex o nim przechowuje (profil, adresy, pełną historię zamówień, klucze licencyjne, oferty,
  newsletter, listę życzeń, opinie), jako JSON w **Moje konto → Eksportuj moje dane** (`/account/export`); administrator może zrobić to samo dla
  każdego klienta w **Admin → Klienci → [klient]**. Oba korzystają z `Services\GdprService::exportData()`.
- **Usunięcie („prawo do bycia zapomnianym”)**: klienci mogą usunąć własne konto (trzeba ponownie podać hasło, `/account/delete`), a administratorzy
  konto każdego klienta w **Admin → Klienci → [klient] → Usuń konto (RODO)**. Oba wywołują `Services\GdprService::deleteCustomer()`, które naprawdę
  usuwa wiersz w `customers` (z adresami, listą życzeń i opiniami), ale **zachowuje zamówienia** bez nazwiska, adresu i uwag – to interpretacja art.
  17 ust. 3 lit. b RODO, który wyłącza dane potrzebne do wypełnienia prawnego obowiązku przechowywania (księgowość/podatki). Utworzone już faktury PDF
  **nie** są później zmieniane (dostosuj `Services\GdprService::deleteCustomer()`, jeśli obowiązują Cię inne zasady).
- **Automatyczne usuwanie z powodu nieaktywności**: w **Admin → Ustawienia** (przechowywanie danych) ustawiasz, po ilu miesiącach bez aktywności konto
  jest usuwane (domyślnie 24). 3 miesiące wcześniej klient dostaje e-mail z ostrzeżeniem (szablon `account_deletion_warning`); zalogowanie się to
  wstrzymuje. Oba kroki wykonuje `Services\GdprService::runInactivityCleanup()`; uruchamiaj je codziennie przez cron:
  ```bash
  0 3 * * * php /sciezka/do/shopRex/bin/shoprex cron:gdpr
  ```
  Administratorzy mogą to też uruchomić w **Admin → Ustawienia → Wyczyść teraz**. Konta testowe (`is_test_account`) nigdy nie są objęte.
- **Automatyczne przypomnienia o płatności**: w **Admin → Ustawienia → Przypomnienia o płatności** ustawiasz, po ilu dniach nieopłacone zamówienie może
  dostać przypomnienie i czy jest ono wysyłane automatycznie, czy tylko ręcznie. Dotyczy to tylko przelewu i płatności na fakturę (PayPal/kartę rozlicza
  operator). Część automatyczną wykonuje `Services\PaymentReminderService::runAutomaticReminders()` (może działać codziennie w każdym przypadku, bo po
  wyłączeniu nic nie robi):
  ```bash
  0 4 * * * php /sciezka/do/shopRex/bin/shoprex cron:reminders
  ```
  Płatności online mają osobne zadanie: pyta PayPal/Stripe o otwarte płatności na wypadek, gdyby klient zamknął przeglądarkę zaraz po zapłacie:
  ```bash
  */15 * * * * php /sciezka/do/shopRex/bin/shoprex order:check-payments
  ```
  E-maile do wielu osób, np. newslettery lub nowy regulamin, wychodzą stopniowo. Bez tego zadania jest przycisk na pulpicie:
  ```bash
  */10 * * * * php /sciezka/do/shopRex/bin/shoprex cron:mails
  ```
  Podobnie jak czyszczenie według RODO, działa to tylko w wierszu poleceń, nie przez HTTP. Menedżer lub administrator może też zawsze wysłać przypomnienie
  ręcznie na stronie zamówienia przyciskiem **Wyślij przypomnienie o płatności**, niezależnie od ustawienia automatycznego; automatycznie wychodzi jedno na
  zamówienie, ręcznie można wysłać kolejne. Zamówienia testowe (`is_test_order`) nigdy nie są objęte.

- **Praca w kilka osób:** jeśli ktoś inny zmienił rekord, gdy masz otwarty jego formularz, sklep pyta przed nadpisaniem tej zmiany. Podwójne kliknięcie liczy
  się raz. Gdy wpłynie płatność za anulowane zamówienie, podwójna lub w złej kwocie, widać to na pulpicie, a sklep dostaje e-mail.
- **Dziennik audytu pracowników** (**Admin → Dziennik audytu**, tylko superadministrator): które konto co i kiedy zrobiło, na którym rekordzie i czy się udało;
  także eksporty i próby otwarcia czegoś niedozwolonego. Zapisuje tylko pracowników, a nie odwiedzających, nieudane logowania ani działania klientów, i nie
  zapisuje treści formularzy, adresów IP ani nazwisk klientów (klient widnieje jako numer). Wpisy są usuwane po 90 dniach, z możliwością ustawienia od 1 do 365;
  dzieje się to samo podczas korzystania z panelu oraz przez `cron:gdpr`. Każdy, kto ma konto, czyta o tym na swojej stronie. Jeśli zatrudniasz ludzi, wspomnij o
  dzienniku w informacji o ochronie danych dla nich; tam, gdzie działa przedstawicielstwo pracowników, może mieć w tej sprawie coś do powiedzenia.

- **Dziennik e-maili**: odbiorca, temat i wynik każdego e-maila, by ustalić, dlaczego któryś nie dotarł (`bin/shoprex email:log`). Wpisy są usuwane po 90 dniach,
  z możliwością ustawienia od 7 do 365, a wcześniej, gdy klient zostanie usunięty.

## Gdy coś pójdzie nie tak

**Admin → Dziennik błędów** (superadministrator) zbiera wszystko, co się w sklepie nie powiedzie: błędy z miejscem w kodzie źródłowym, odpowiedzi PayPal lub Stripe,
niewysłane e-maile oraz wersje i ustawienia potrzebne do zrozumienia. Przeczytaj raport, pobierz go, załącz do e-maila i wyślij osobie, która opiekuje się sklepem;
to samo robi `bin/shoprex error:report --output=report.txt`. Dopisz, co było robione, gdy to się stało. Złych wyników bez błędu, np. e-faktury odrzuconej przez
odbiorcę, tam nie ma: opisz je.

- **Ochrona danych:** nazwiska, adresy, adresy e-mail i IP, dane bankowe, numery zamówień, treści formularzy, hasła i klucze są usuwane, zanim cokolwiek zostanie
  zapisane, tutaj i w dzienniku serwera WWW. Działa to na podstawie wzorców, więc przeczytaj raport przed wysłaniem.
- Wpisy są usuwane po 30 dniach, a dziennik można opróżnić przyciskiem.
- Jeśli panel się nie otwiera, wyślij plik `storage/logs/errors.log`. Serwer WWW potrzebuje prawa zapisu w tym folderze; sprawdza to `bin/shoprex doctor`.

## Biblioteki zewnętrzne

Wszystkie dołączone w `assets/vendor/` i `src/vendor/`, każda ze swoją licencją – bez budowania przez Composer/npm i bez żądań do innych serwerów: Bootstrap, Bootstrap
Icons, Cropper.js, SortableJS, SunEditor, PHPMailer, tFPDF i czcionka DejaVu. [docs/LIBRARIES.md](docs/LIBRARIES.md) podaje wersje, licencje i źródła oraz wyjaśnia, jak
zaktualizować każdą z nich.

## Struktura projektu

Oparta na routerze, a nie na osobnym pliku dla każdej strony – pełny opis (przestrzenie nazw, zadania klas i powód, dla którego `install.php` jako jedyny plik nie może
przechodzić przez `src/`) jest w rozdziale „Architecture” w [claude_architecture.md](claude_architecture.md).

```
install.php           Asystent instalacji (zobacz Instalacja) - działa samodzielnie, poza src/, z
                       własnymi kopiami e()/CSRF; dzieli src/Services/Installer.php z bin/shoprex
config/                Ustawienia bazy danych i witryny; installed.php jest generowany, nie w gicie
lang/en.php, de.php, ...      Przetłumaczone teksty (nowy język: umieść tu nowy plik xx.php)
bin/shoprex            Wiersz poleceń - niedostępny z sieci
src/                   Obiektowa aplikacja - bez bezpośredniego dostępu z sieci (src/.htaccess);
                       dostępna tylko przez index.php
src/bootstrap.php       Konfiguracja + autoloader + kontener
src/container.php       Buduje kontener DI i rejestruje wszystkie klasy Core/Service/Payment
src/view-helpers.php    Globalne funkcje pomocnicze (e()/__()/formatPrice()/...) dla widoków
src/routes/web.php, admin.php   Tabele tras - nowa strona to jeden wiersz tutaj
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstrakcyjna) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            Interfejsy PaymentGateway/CapturableGateway + implementacje
                       PayPal/CreditCard/BankTransfer/Invoice/Test
src/Controllers/Storefront/, src/Controllers/Admin/   Jedna klasa kontrolera na stronę/dział
src/Views/storefront/, src/Views/admin/               Jeden plik widoku na stronę
src/Views/storefront/theme/<key>/   Szablony pakietów motywów (zobacz Motyw sklepu)
src/Cli/                Wiersz poleceń: Application, Input/Output, Kernel (wykonuje żądania przez
                       zwykłe kontrolery), Commands/ (jedna klasa na temat)
src/Support/            Statyczne klasy tylko do wyświetlania (Pagination, drzewa menu, ...)
assets/                CSS/JS/obrazy; w assets/vendor/ są biblioteki
themes/                 Instalowalne pakiety układów - themes/default/, themes/sidebar/ i dodane
                       przez Ciebie; każdy to theme.json + style.css (szablony PHP są w
                       src/Views/storefront/theme/<key>/)
tests/cli.php          Pełny test w tymczasowej kopii z własną bazą danych
tests/accessibility.php  Nazwy, nagłówki, grupy i kontrast dla czytników ekranu i klawiatury
tests/business.php     Płatności, kraje, waluty, klienci biznesowi, e-faktury, newsletter, klucze
tests/catalog.php      Wyszukiwanie, filtry, kategorie, opcje, zdjęcia i listy produktów przez HTTP
tests/parallel.php     Kilka osób w tej samej chwili, podwójne kliknięcia
tests/phpdoc.php       Czy każda funkcja jest opisana? (nie potrzebuje bazy danych)
tests/web.php          To samo przez HTTP: sesje, uprawnienia, kasa, płatność, e-maile (Mailpit)
uploads/products/      Zdjęcia produktów (oryginały, przycięcia i małe kopie w thumbs/)
storage/invoices/      Utworzone faktury PDF (nigdy niedostępne z sieci, zobacz Bezpieczeństwo)
storage/legal_documents/   Przesłane lub utworzone pliki PDF dokumentów prawnych
storage/rma/            Zdjęcia dołączone do reklamacji
storage/downloads/      Pliki produktów cyfrowych
storage/logs/           Co się nie powiodło, dla Admin → Dziennik błędów
storage/incoming/       Tu przez FTP umieść duże pliki produktów cyfrowych
sql/schema.sql         Struktura + domyślne ustawienia, strony, menu, stawki podatku, szablony
                       e-maili i metoda wysyłki
sql/seed_demo.sql      Opcjonalne przykładowe kategorie/produkty/menu (pole wyboru w instalatorze)
```

## Test obciążenia

Do 1000 odwiedzających naraz, co dziesiąta wizyta z zamówieniem, na serwerze z dwoma rdzeniami: liczby, ustawienia serwera i ograniczenia testu są w
[docs/LOAD_TEST.md](docs/LOAD_TEST.md) (po angielsku).

## Uwagi / znane uproszczenia

- Ochrona CSRF, haszowanie haseł (`password_hash`/`password_verify`) i zapytania przygotowane są używane wszędzie, ale pełnego audytu bezpieczeństwa nie było – przed
  użyciem produkcyjnym sprawdź kod, zwłaszcza przesyłanie plików, dostęp do panelu i blokadę `install.php` (blokuje się sam, gdy istnieje administrator, ale rozważ usunięcie
  go po instalacji).
- Treść stron (`Controllers\Storefront\PageController`) jest wyświetlana jako **zaufany HTML**, bez zabezpieczania znaków – tak jak w większości systemów CMS (WordPress
  itd.). Kto może edytować strony (superadministrator lub menedżer), może wstawić do sklepu dowolne znaczniki i skrypty; traktuj „kto może edytować strony” tak samo jak „kto
  może edytować kod witryny”.
- Przycinanie zdjęć (`Services\ImageProcessor`) wymaga rozszerzenia PHP `gd`; bez niego przesyłanie działa, ale przycisk przycinania pokaże błąd.
- Przycinanie tworzy jedną wersję na zdjęcie (zastępującą poprzednią). Mniejsze kopie w `uploads/products/thumbs/` powstają z niej, gdy są po raz pierwszy potrzebne; folder
  można w każdej chwili opróżnić.
- Zamówienie jest testowe tylko po **zalogowaniu** na konto testowe – „testowych zakupów bez konta” nie ma (`is_test_account` należy do konta).
- Wzór na cenę po rabacie jest w kodzie celowo dwa razy: w SQL (`Services\ProductListing`, do sortowania i filtrowania) i w PHP (`Services\DiscountCalculator`, do
  wyświetlania przez `getActiveDiscount()` i ceny ostatecznej w `Models\Cart`) – przy zmianie popraw oba miejsca.
- **Języki**: interfejs sklepu i panelu oraz wszystkie e-maile są w pełni przetłumaczone (EN/DE/FR/ES/NL/PL), strony mają jeden wiersz na język, a nazwa, opisy i opcje
  produktów też są tłumaczone (Admin → Produkty → edycja) – zobacz [Języki](#języki). To samo dotyczy nazw i wstępów kategorii.
- **Pliki PDF** obsługują wszystkie europejskie pisma, także greckie i cyrylicę, ale nie np. arabskie, chińskie ani emoji; do tego potrzebna byłaby inna czcionka w
  `Services\SimplePdf`.
- Usuwanie według RODO zachowuje zamówienia i dane finansowe (zanonimizowane), zamiast je kasować, i nie zmienia utworzonych już faktur PDF – powód i miejsce zmiany, jeśli Twoje
  obowiązki są inne, opisuje [Ochrona danych (RODO)](#ochrona-danych-rodo).
- `tests/cli.php` (wiersz poleceń), `tests/web.php`, `tests/catalog.php`, `tests/accessibility.php`, `tests/parallel.php` i `tests/business.php` (HTTP, e-maile przez Mailpit)
  testują sklep od początku do końca w tymczasowej kopii z własną bazą danych – zobacz [CONTRIBUTING.md](CONTRIBUTING.md#tests). Nie obejmują JavaScriptu ani prawdziwych wywołań
  PayPal/Stripe.

## Współpraca

Zgłoszenia błędów, propozycje i pull requesty są mile widziane – [CONTRIBUTING.md](CONTRIBUTING.md) (po angielsku) opisuje środowisko programistyczne, zasady kodu i poufne zgłaszanie
problemów z bezpieczeństwem.

Zaczynasz z PHP, MySQL, JavaScriptem, HTML lub CSS? [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) (po angielsku) śledzi jedną stronę przez cały kod i po drodze wyjaśnia użyte techniki.

Chcesz rozwijać shopRex ze swoim Claude? [claude_takeover.md](claude_takeover.md) pomoże zacząć Tobie i Claude.

## Wyłączenie odpowiedzialności

Publikuję shopRex jako osoba prywatna i bezpłatnie. **Nie udzielam żadnej gwarancji ani rękojmi i nie odpowiadam za wady** – ani za to, że jest wolny od błędów, bezpieczny lub zawsze
dostępny, ani za to, że nadaje się do określonego celu lub spełnia wymogi prawne dla sklepu internetowego. **Używasz go na własne ryzyko.** Przed użyciem dokładnie go przetestuj i rób
kopie zapasowe. Dodatkowo obowiązują warunki [licencji MIT](LICENSE).

## Licencja

[MIT](LICENSE) – rób z nim, co chcesz, także komercyjnie; zachowaj tylko informację o prawach autorskich. [Dołączone biblioteki](docs/LIBRARIES.md) mają własne licencje (MIT i LGPL),
które również pozwalają na użycie komercyjne.
