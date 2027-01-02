# shopRex

[English](README.md) | [Deutsch](README.de.md) | [Français](README.fr.md) | [Español](README.es.md) | **Nederlands** | [Polski](README.pl.md)

[![Versie](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![Licentie: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![Geen buildstap](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> [!IMPORTANT]
> **Geen garantie, geen aansprakelijkheid - gebruik op eigen risico.** shopRex
> wordt gratis gepubliceerd door een privépersoon, die geen garantie geeft en
> geen enkele aansprakelijkheid voor gebreken aanvaardt. U gebruikt het op eigen
> risico. Zie [Disclaimer](#disclaimer).

Een framework voor webwinkels in PHP en MySQL: gewoon PHP (PDO, geen
Composer-pakketten nodig), objectgeoriënteerd met een structuur van router,
controllers en views, bedoeld als uitgangspunt dat u uitbreidt en niet als
kant-en-klaar product. De winkel draait op Bootstrap 5 (+ SortableJS voor
sorteren, SunEditor voor opgemaakte tekst, Cropper.js voor het bijsnijden van
afbeeldingen - alles meegeleverd, zie [Externe bibliotheken](#externe-bibliotheken)).
De hele site (winkel en beheer) is standaard beschikbaar in zes talen
(Engels/Duits/Frans/Spaans/Nederlands/Pools); elke taal kan afzonderlijk worden
in- of uitgeschakeld (tot er maar één overblijft, waarna de taalkeuze helemaal
verdwijnt) en er kunnen talen bij. De btw is volledig instelbaar, bij het
afrekenen ontstaat een echte pdf-factuur, en er zijn een werkend herroepingsrecht,
garantiemeldingen (RMA), een contactformulier en beheer van juridische documenten -
zie de lijst met functies hieronder.

## shopRex vergeleken

Vergeleken met de gratis basisversies van WooCommerce, PrestaShop, Magento Open
Source en Shopware 6, zonder uitbreidingen. Stand januari 2027, naar ons beste
weten. De andere systemen veranderen voortdurend en zijn sterk uit te breiden.

### 1. Wat shopRex ook heeft

- **Producten** met varianten, afbeeldingen, kortingen, voorraad, downloads en licentiesleutels
- **Categorieën** zo diep genest als u wilt, zoeken, filters en sorteren
- **Klantaccounts** en bestellen als gast, verlanglijst, beoordelingen en kortingscodes
- **Betalen** met PayPal, met creditcard, Klarna, Amazon Pay, SEPA-incasso en meer
  (Stripe), per overschrijving, op factuur en contant, met terugbetalingen
- **Verkopen naar het buitenland** met belastingtarieven en verzendkosten per land, en
  meerdere valuta's
- **Zakelijke klanten** met groepen, staffelprijzen, prijzen exclusief btw,
  minimumaantallen, offertes en **e-facturen** (ZUGFeRD, XRechnung)
- **Nieuwsbrief** met bevestigde adressen
- **Verzendmethoden**, ook op gewicht, en meerdere belastingtarieven
- **Bestelbeheer** met pakbonnen en bewerkbare e-mails
- **Medewerkersaccounts** met rollen
- **Eigen pagina's en menu's**, zoekmachinevriendelijke adressen en een sitemap
- **CSV-import** van producten, **CSV-export** van producten en bestellingen
- **Meerdere winkels** in één installatie, met eigen domeinen of submappen

### 2. Wat shopRex heeft en de andere niet

Het ene of andere systeem heeft misschien een deel hiervan, maar voor zover wij
weten biedt geen enkel systeem het standaard in deze vorm:

- **De hele winkel in de terminal:** meer dan 100 opdrachten, van de bestelling tot de
  factuur en de herroeping, desgewenst met JSON-uitvoer - zie
  [Opdrachtregel](#opdrachtregel)
- **Testaccounts:** bestellingen lopen via de echte kassa, maar met een gesimuleerde
  betaling, zonder de voorraad of de omzetcijfers te raken - zie
  [Testgebruikers](#testgebruikers)
- **Garantiemeldingen met termijncontrole:** klanten melden gebreken met foto's en de
  winkel controleert de wettelijke of fabrieksgarantietermijn van het product
- **Onderhoud in twee stappen:** helemaal gesloten, of alleen de verkoop gepauzeerd
  terwijl klanten nog bij hun bestellingen, facturen en herroepingen kunnen - zie
  [Onderhoud](#onderhoud)
- **Veel van wat verkopen in de EU vraagt, in één pakket:** online herroepen,
  pdf-factuur, basisprijs, levertijd, gegevensexport en verwijderen van het account
- **Niets eronder:** geen cms, geen framework, geen Composer, geen npm. Bestanden
  kopiëren, installatieprogramma openen, klaar
- **Code om van te leren:** elke functie is uitgelegd voor beginners, en een
  [handleiding](docs/CODE_GUIDE.md) (Engels) leidt door de broncode

### 3. Wat shopRex niet heeft

- **Uitbreidingen:** geen pluginsysteem en geen marktplaats voor plugins en thema's. U
  past de winkel aan in de broncode
- **Koppelingen:** geen REST- of GraphQL-API, geen kant-en-klare verbinding met
  ERP-systemen, marktplaatsen of vervoerders
- **Betaalproviders** anders dan PayPal en Stripe
- **Automatische wisselkoersen en btw-nummercontrole:** beide gebeuren met de hand
- **Meerdere magazijnen**
- **Marketing:** geen herinnering aan verlaten winkelwagens, geen productaanbevelingen,
  geen cadeaubonnen
- **Abonnementen**
- **Een paginabouwer:** er is een teksteditor, maar u klikt geen lay-outs in elkaar
- **Een beveiligingsaudit door buitenstaanders** en ervaring met heel grote winkels

## Functies

**Winkel**
- Moderne opmaak met **Bootstrap 5**, **om te schakelen in het beheer** (Admin → Instellingen → 3 meegeleverde thema's: standaard, middernacht/donker, oceaan) - zie [Thema van de winkel](#thema-van-de-winkel)
- **Zes talen (Engels/Duits/Frans/Spaans/Nederlands/Pools) standaard, uit te breiden met elke taal, en per taal in of uit te schakelen in het beheer** - zodra er meer dan één taal is ingeschakeld, staat er een taalkeuze in de kop; zie [Talen](#talen)
- Productoverzicht met sortering (nieuwste, prijs, naam), **filters** (prijs, beschikbaarheid, opties zoals maat en kleur) en **instelbare paginering** (20/50/200/alles, onthouden per bezoeker) - zie [Paginering](#paginering)
- Categorieën met **onbeperkte nesting** (categorie > subcategorie > subcategorie > ...), met kruimelpad, uitklapmenu en een eigen afbeelding en volgorde
- **Zoeken** in producten en categorieën (`/search`): woorden in elke volgorde, meervouden, umlauten, typefouten, artikelnummers met of zonder streepjes, optiewaarden - beste resultaten eerst, met dezelfde sortering en filters als de categorieën
- Productpagina met optiekeuze (bijv. maat, kleur) die prijs, voorraad, artikelnummer en afbeelding van de gekozen combinatie toont, "In winkelwagen" afhankelijk van de voorraad, een **galerij met meerdere afbeeldingen** (Bootstrap-carrousel + miniaturen) met bijschrift per afbeelding, en **tijdelijke kortingslabels** met de looptijd - zie [Kortingen en beschikbaarheidsperioden](#kortingen-en-beschikbaarheidsperioden)
- **Instelbare btw** - alle prijzen zijn inclusief belasting, van het overzicht tot de factuur; winkelwagen, kassa en factuur vermelden de inbegrepen belasting per tarief - zie [Btw](#btw)
- Winkelwagen in de sessie (toevoegen/wijzigen/verwijderen, met voorraadcontrole) en een knop **"Verder winkelen"** die teruggaat naar het laatst bekeken product
- Afrekenen met **PayPal**, **creditcard**, Klarna, Amazon Pay, SEPA-incasso, EPS, Bancontact, iDEAL, Przelewy24 en TWINT (Stripe Checkout), **bankoverschrijving**, factuur, contant bij afhalen of onder rembours - zie [Betalingen](#betalingen)
- **Land en valuta** van de bezoeker, met de juiste belasting en verzendkosten - zie [Verkopen naar het buitenland](#verkopen-naar-het-buitenland)
- **Algemene voorwaarden** waarmee klanten akkoord gaan, en desgewenst opnieuw na een wijziging
- **Nieuwsbrief** met dubbele bevestiging - zie [Nieuwsbrief](#nieuwsbrief)
- Bij het afrekenen ontstaat een **pdf-factuur** in de taal van de klant, met btw-specificatie, als bijlage gemaild en in het account bewaard - zie [Facturen](#facturen)
- **Digitale producten** - bestanden om na betaling te downloaden, zonder voorraad of verzending, met een link per e-mail en desgewenst met **licentiesleutels** - zie [Digitale producten](#digitale-producten)
- **Kortingscodes**, een **verlanglijst**, **beoordelingen** van klanten die het product hebben ontvangen (zichtbaar na goedkeuring) en **"Opnieuw bestellen"** - zie [Kortingscodes en beoordelingen](#kortingscodes-en-beoordelingen)
- **Levertijd** en **basisprijs** (per kg, liter, meter ...) bij product, winkelwagen en kassa; het **pakketnummer** linkt naar de vervoerder
- **Klaar voor zoekmachines** - beschrijvingen, canonieke adressen, taallinks, gestructureerde gegevens, `sitemap.xml`; verkleinde productafbeeldingen met `srcset`
- Bevestigingspagina + bewerkbare HTML-e-mails voor registratie, wachtwoordherstel en elke stap van de bestelling - zie [E-mailsjablonen](#e-mailsjablonen)
- Klantaccounts (registreren/inloggen/bestelgeschiedenis, eigen gegevens, wachtwoord, e-mailadres, meerdere adressen) met **zelf gegevens exporteren en het account verwijderen** - zie [Gegevensbescherming (AVG)](#gegevensbescherming-avg)
- **Bewerkbare pagina's** - juridische informatie, privacy, over ons en auteursrecht zijn als sjabloon aanwezig, en u kunt eigen pagina's toevoegen (`/page/{slug}`)
- **Toegankelijk** - gemaakt voor schermlezers, toetsenbord en vergrote tekst, volgens WCAG 2.2 AA - zie [Toegankelijkheid](#toegankelijkheid)
- **Bewerkbaar hoofdmenu en voettekstmenu**, beide te nesten en in het beheer te onderhouden ([Menu's](#menus))
- **Contactformulier** (met verzendlimiet en lokveld) met een inbox in het beheer
- **Werkend herroepingsrecht** - klanten openen een geschikte bestelling, of vullen zonder account bestelnummer en e-mailadres in, en herroepen zelf (welke artikelen, optioneel een reden); u beoordeelt dat in het beheer. Hygiëneartikelen en vrijgegeven downloads worden automatisch uitgesloten
- **RMA / garantiemeldingen** - een probleem met een bepaald artikel melden onder de wettelijke of fabrieksgarantie, met foto's; of dat kan, volgt uit de garantieduur van het product en wordt op de server gecontroleerd
- **Juridische documenten** om te downloaden per soort/taal (`/legal/{type}`) - herroepingsinformatie, garantievoorwaarden enz. - als pdf geüpload of gemaakt uit tekst die u in het beheer typt

**Opdrachtregel** (`bin/shoprex`)
- **Elke functie van de winkel in een terminal**, met JSON-uitvoer voor scripts - zie [Opdrachtregel](#opdrachtregel)

**Beheer** (`/admin`)
- **Installatie met hulpprogramma** - geen SQL met de hand importeren, zie hieronder
- **Onderhoudsmodus in twee varianten** met bewerkbare teksten: helemaal gesloten, of gesloten voor aankopen terwijl klanten hun bestellingen nog kunnen regelen; zie [Onderhoud](#onderhoud)
- **Meerdere winkels in één installatie** - elk met een eigen domein of submap, klanten, bestellingen, pagina's, e-mails en instellingen; artikelen, voorraad en beheer zijn gedeeld, en accounts kunnen tot bepaalde winkels worden beperkt; zie [Meerdere winkels](#meerdere-winkels-domeinen-en-submappen)
- **Meerdere beheerdersaccounts met rollen** - superbeheerder (volledige toegang), manager (producten, bestellingen, inhoud) en klantenservice (aanvragen en beoordelingen), met optioneel **inloggen in twee stappen**; zie [Beheerdersrollen](#beheerdersrollen)
- **Testaccounts** om te oefenen - bestellingen daarmee gebruiken een gesimuleerde betaling, raken nooit de echte voorraad en tellen niet mee in financiële overzichten; zie [Testgebruikers](#testgebruikers)
- Productbeheer (aanmaken, bewerken, verwijderen, dupliceren, filters, opties met **toeslagen** en **voorraad, artikelnummer en afbeelding per combinatie**, een afbeelding per optie, **korting per artikel + geplande beschikbaarheid**, **prijs netto of bruto met directe omrekening**, wettelijke/fabrieksgarantie per product + markeringen voor batterij/hygiëne) en een eigen **afbeeldingenbeheer**: meerdere tegelijk uploaden (locatie- en cameragegevens worden verwijderd), elk een bijschrift geven, slepen om te sorteren, de hoofdafbeelding kiezen en **bijsnijden met Cropper.js** (kader en uitvoermaat; de server maakt de bijgesneden versie met GD)
- **CSV-export** van producten, bestellingen en boekingen, en **productimport** met voorbeeld - zie [CSV-bestanden](#csv-bestanden)
- Categoriebeheer (onbeperkte nesting, volgorde, afbeelding, verbergen, dezelfde naam op verschillende plekken; oude adressen van hernoemde categorieën en producten worden doorgestuurd)
- Voorraadbeheer (voorraad van elk product en elke combinatie met zoeken en filters, handmatige correcties, mutatielogboek dat testbestellingen duidelijk markeert, waarschuwing bij lage voorraad)
- **Belastingtarieven** - meerdere btw-tarieven met één standaard; btw kan helemaal uit - zie [Btw](#btw)
- **Pagina's** - teksteditor (SunEditor) met tabellen en een HTML-weergave voor de bovengenoemde pagina's
- **Menu's** - hoofdmenu en voettekstmenu door slepen (SortableJS) sorteren, met links naar eigen URL's, categorieën of pagina's en nesting voor uitklapmenu's
- **Zakelijke klanten**, elk onderdeel apart in te schakelen: bedrijfsaccounts, klantgroepen, staffelprijzen, prijzen exclusief btw, minimumaantallen, offertes, e-facturen - zie [Zakelijke klanten](#zakelijke-klanten)
- **E-mailsjablonen** - gemeenschappelijke kop en voet en onderwerp/tekst van elke e-mail, per taal, met een overzicht van de plaatshouders - zie [E-mailsjablonen](#e-mailsjablonen)
- **Instellingen** - winkelgegevens, bankgegevens, standaardaantal per pagina, standaardtaal, btw aan/uit, bewaartermijn en thema van de winkel
- Financiën (omzetoverzicht, omzet per maand/betaalmethode, transactieboek, een **afdrukbaar jaarverslag** van alle betaalde bestellingen van een gekozen jaar, alleen echte bestellingen) - alleen superbeheerder
- Klantenbeheer (lijst, bestelgeschiedenis, blokkeren/deblokkeren, testgebruikers aanmaken, **AVG-export en -verwijdering**) - alleen superbeheerder
- **Bestelbeheer** - bestel- en betaalstatus wijzigen, klanten informeren, factuur downloaden en **opnieuw per e-mail sturen**, markering en filter voor testbestellingen, **bestellingen met de hand aanmaken** (bestaande klant of gast, met op de server herberekende prijs/belasting/verzending/voorraad) en **artikelen van een bestelling wijzigen** (ook als die al betaald of gefactureerd is - boeking en factuur blijven kloppen en elke wijziging wordt vastgelegd) - dat alles voor manager en superbeheerder. Voor meerdere bestellingen tegelijk: status instellen, **pakbonnen** of een **verzamellijst** afdrukken. **Een bestelling annuleren** (nooit echt verwijderen - de voorraad wordt teruggeboekt en de bestelling blijft voor de boekhouding bestaan) en **terugbetalen** via PayPal/Stripe is voorbehouden aan de superbeheerder.
- **Contactberichten** - inbox voor het contactformulier, met status - superbeheerder en klantenservice
- **Herroepingen** - aanvragen van klanten bekijken/goedkeuren/afwijzen, met optionele e-mail aan de klant - superbeheerder en klantenservice
- **Garantiemeldingen** - gemelde gebreken beoordelen en de oplossing vastleggen, met optionele e-mail aan de klant - superbeheerder en klantenservice
- **Juridische documenten** - de documenten per soort en taal van hierboven beheren, een pdf uploaden of uit tekst maken - alleen superbeheerder

## Vereisten

- PHP 8.1+ met de extensies `pdo_mysql`, `curl`, `gd` (afbeeldingen bijsnijden), `iconv` en `mbstring` (tekstcodering van pdf-facturen) - op de meeste PHP-installaties standaard aanwezig en ingeschakeld
- MySQL 5.7+ / MariaDB 10.3+
- Voor e-mails: de inloggegevens van een e-mailaccount (SMTP), of een server waarop `mail()` van PHP werkt
- Apache met `mod_authz_core`/`mod_headers`, zodat de meegeleverde `.htaccess`-bestanden werken (zie [Beveiliging](#beveiliging)) - neem bij nginx de regels over in uw serverblok, want nginx leest geen `.htaccess`

## Installatie

1. **Lokaal uitvoeren** met de ingebouwde server van PHP, vanuit de hoofdmap van het project:
   ```bash
   php -S localhost:8000
   ```
   Voor echte hosting laat u de documentroot van uw webserver naar deze map wijzen
   **of naar een submap ervan** (bijv. `https://example.com/shopRex/`) - beide werkt
   zonder codewijziging, zie [Meerdere winkels, domeinen en submappen](#meerdere-winkels-domeinen-en-submappen).
   Zorg dat `config/`, `lang/`, `sql/`, `src/`, `storage/`, `bin/` en `tests/` **niet** via
   het web bereikbaar zijn (of voeg een regel in `.htaccess`/nginx toe die ze blokkeert) -
   alles wat de browser nodig heeft, staat in de hoofdmap, `assets/`, `themes/` en
   `uploads/`.

2. **De site in een browser openen.** De eerste keer leidt elke pagina (winkel of beheer)
   naar het installatieprogramma, [install.php](install.php):
   1. **Controle van de vereisten** - PHP-versie, extensies `pdo_mysql`/`curl` en of `config/` en `uploads/products/` beschrijfbaar zijn.
   2. **Site en database** - het veld **Site-URL** is al ingevuld, doordat protocol, host en submap uit dit verzoek worden afgeleid (corrigeer het als het niet klopt, bijv. achter een reverse proxy - zie [Meerdere winkels, domeinen en submappen](#meerdere-winkels-domeinen-en-submappen)); voer host, poort, naam, gebruiker en wachtwoord van de database in. Bestaat de database nog niet, dan wordt ze aangemaakt en wordt het schema automatisch geïmporteerd (met optionele voorbeeldinhoud). Dit schrijft `config/installed.php` - **niet opgenomen in git**, want het bevat uw databasewachtwoord.
   3. **Beheerdersaccount** - gebruikersnaam, e-mailadres en wachtwoord van de eerste beheerder, die de rol **superbeheerder** krijgt.

   Zodra er een beheerdersaccount bestaat, weigert `install.php` definitief opnieuw te
   draaien (ook als u het rechtstreeks opent), zodat het niet kan worden gebruikt om een
   winkel in bedrijf te wissen. Moet u de databaseverbinding ooit met de hand wijzigen,
   bewerk dan `config/installed.php` (of wijzig het adres in **Admin → Winkels**
   zonder de verbinding aan te raken).

   Winkel: http://localhost:8000/index.php
   Beheer: http://localhost:8000/admin/login

   **Opnieuw installeren en de gegevens behouden:** voer dezelfde database in. Het
   installatieprogramma stopt, omdat er al een winkel in staat, en biedt "Ik installeer deze
   winkel opnieuw: gegevens behouden" aan. Vinkt u dat aan, dan wordt alleen
   `config/installed.php` geschreven; producten, klanten, bestellingen, instellingen en
   beheerdersaccounts blijven zoals ze zijn. Kopieer ook de oude mappen `uploads/` en
   `storage/` (afbeeldingen, facturen, documenten). Twee verschillende winkels hebben elk een
   eigen database nodig. Op de opdrachtregel: `bin/shoprex install --keep-data`.

   Zonder browser: `bin/shoprex install`, zie [Opdrachtregel](#opdrachtregel).

   *(Helemaal met de hand: u kunt het installatieprogramma ook overslaan door zelf
   `mysql -u root -p uw_db < sql/schema.sql` uit te voeren en de omgevingsvariabelen
   `SHOPREX_DB_*` in te stellen - zie `config/config.php`. U moet dan nog
   wel zelf een rij in `admin_users` invoegen.)*

## Meerdere winkels, domeinen en submappen

Het programma werkt zowel in de hoofdmap van een domein als in een submap, bijv.
`https://example.com/shopRex`. Het installatieprogramma vraagt naar het adres; later
wijzigt u het in **Admin → Winkels**, waar u ook winkels toevoegt. Alle winkels
gebruiken dezelfde programmamap en dezelfde database. Voor bezoekers zijn het aparte
winkels.

**1. Het adres op de webserver naar deze map laten leiden:**

| Nieuw adres | Wat te doen |
|---|---|
| Een ander domein of subdomein | Dezelfde documentroot instellen. Voor HTTPS is een certificaat nodig. |
| Een map onder een adres dat al hierheen leidt, bijv. `example.com/outlet` als `example.com` een winkel is | Niets |
| Elke andere map | In Apache `Alias /outlet /pad/naar/shopRex`, of een symbolische koppeling naar deze map |

**2. De winkel toevoegen in Admin → Winkels.** Een nieuwe winkel begint als kopie van
een andere: instellingen, pagina's, menu's, e-mails en verzendmethoden, en desgewenst
dezelfde artikelen. Kies de winkel daarna bovenaan in het beheer en controleer de
instellingen, juridische teksten en betaalrekeningen.

| Elke winkel apart | Gedeeld door alle winkels |
|---|---|
| Naam, ontwerp, talen, bedrijfsgegevens, betaal- en verzendmethoden | Artikelen, categorieën, prijzen en **voorraad** |
| Klanten, winkelwagens, bestellingen, facturen, retouren, berichten, offertes, beoordelingen | Btw-tarieven, valuta, klantgroepen, landen |
| Pagina's, menu's, e-mails, kortingscodes, nieuwsbrief, juridische documenten, onderhoud | Nummerreeksen, zodat geen factuurnummer twee keer voorkomt |

- **Artikelen en categorieën**: vink in het formulier aan in welke winkels ze worden
  aangeboden. Teksten en prijzen zijn overal gelijk; dupliceer het artikel voor een
  andere prijs.
- **Beheer**: er is er één, op het adres van de hoofdwinkel. Bovenaan kiest u één
  winkel of alle.
- **Medewerkers**: in **Admin → Beheerdersaccounts** kan een account van een manager of
  de klantenservice tot een of meer winkels worden beperkt. Het ziet dan niets van de
  andere.
- **Bezoekers** hebben in elke winkel een eigen account, winkelwagen en aanmelding, ook
  op hetzelfde domein.
- **Opdrachtregel**: `shop:list`, `shop:create`, `shop:update` en `shop:delete`. Met
  `--shop=<naam>` geldt elke opdracht voor één winkel; zonder zijn instellingen en
  pagina's die van de hoofdwinkel.

Een adres dat met `https://` begint, stuurt elk onversleuteld HTTP-verzoek door naar
HTTPS.

## Opdrachtregel

Alles wat de winkel kan, is ook beschikbaar in een terminal:

```bash
bin/shoprex                       # alle opdrachten
bin/shoprex help product:create   # één opdracht in detail

bin/shoprex product:create --name="T-shirt" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Maat=S,M" --option "Kleur=Rood,Blauw" --variant "S,Rood=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Blauw" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language nl
```

| Groep | Waarvoor |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Catalogus, vertalingen, opties, afbeeldingen, licentiesleutels, voorraad |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Bestellingen (met de hand of via de kassa), offertes, facturen, herroepingen, garantiemeldingen, jaarverslag |
| `customer:` `group:` `contact:` `admin:` | Klanten, klantgroepen, AVG-export/-verwijdering, berichten, beheerdersaccounts |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Pagina's, menu's, nieuwsbrief, juridische documenten, e-mailsjablonen, testmail en e-maillogboek |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Instellingen, winkel openen en sluiten, btw, verzendmethoden, nummerreeksen |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Installatie, controle, kerncijfers, auditlogboek, foutenrapport, dagelijkse taken, rechtstreekse toegang tot elke pagina of elk formulier |

- **Geen inloggen.** Wie bestanden in de projectmap kan uitvoeren, kan `config/installed.php` en
  daarmee de database toch al lezen, dus de opdrachtregel heeft altijd alle rechten. Wijzigingen
  verschijnen in Admin → Auditlogboek als `cli:<systeemgebruiker>`. De webserver levert `bin/`
  nooit uit.
- **Dezelfde regels als de website.** Opdrachten lopen via dezelfde controllers als de pagina's,
  met dezelfde controles, voorraadwijzigingen en e-mails.
- **Bijwerken verandert alleen wat u opgeeft.** Al het andere behoudt zijn waarde.
- **Voor scripts:** `--json` geeft gegevens, fouten gaan naar de foutuitvoer, en de exitcode is 0
  (klaar), 1 (mislukt) of 2 (verkeerd gebruik). Verwijderen en annuleren vragen eerst om
  bevestiging; `--yes` slaat de vraag over en is verplicht als niemand kan antwoorden.
  `--content=@page.html` leest een waarde uit een bestand, `-` uit de standaardinvoer - gebruik dat
  laatste voor wachtwoorden, die anders in de proceslijst zouden verschijnen. Een waarde die echt
  met `@` begint, schrijft u met `@@`.
- **Voer het uit als de gebruiker van de webserver** wanneer er bestanden worden geschreven
  (afbeeldingen, facturen), anders kan de website ze later misschien niet vervangen:
  `sudo -u www-data bin/shoprex ...`

Installeren zonder browser:

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Beveiliging

- **CSRF**: elk formulier en elke AJAX-aanroep die iets wijzigt, is beveiligd met een token per
  sessie (`Core\Csrf`, plus een kleine eigen kopie van
  `csrfField()`/`requireCsrf()`/`verifyCsrf()` in `install.php`, dat de klassen van de toepassing
  op dat moment nog niet kan gebruiken - beide gebruiken dezelfde sessiesleutel). `verifyCsrf()`
  eist dat *zowel* het verzonden token als dat van de sessie niet leeg is voordat ze worden
  vergeleken: `hash_equals('', '')` geeft in PHP `true`, dus zonder die controle zou een vervalst
  verzoek zonder token kunnen slagen zolang de sessie van het slachtoffer er nog geen had. De
  sessiecookie is `HttpOnly`, `SameSite=Lax` en bij HTTPS `Secure` (`config/config.php`), en bij
  inloggen en registreren wordt de sessie-ID vernieuwd (`regenerateSession()`) tegen fixatie.
- **Beveiliging met `.htaccess`** (alleen Apache, zie [Vereisten](#vereisten)): de hoofdmap stuurt
  `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` en `Permissions-Policy` mee en
  blokkeert verborgen bestanden; `config/`, `lang/`, `sql/`, `src/`, `bin/`, `tests/` en `storage/`
  zijn volledig afgesloten voor rechtstreekse webtoegang; `uploads/` voert geen PHP uit (extra
  bescherming tegen kwaadaardige uploads); facturen in `storage/` worden alleen geleverd via de
  route met toegangscontrole `/order/{orderNumber}/invoice`.
- **HTTPS afdwingen**: gebruikt het adres van de winkel (**Admin → Winkels**) `https://`, dan
  wordt elk HTTP-verzoek met 301 naar HTTPS doorgestuurd (`config/config.php`, dat rekening houdt
  met `X-Forwarded-Proto` achter een reverse proxy). Het hangt af van het protocol van het adres
  en staat niet altijd aan, dus een adres met `http://` - lokale ontwikkeling, een testomgeving
  zonder HTTPS - wordt nooit gedwongen en raakt nooit in een lus. Een gelijkwaardige versie op
  serverniveau (standaard uitgecommentarieerd) staat in de `.htaccess` van de hoofdmap voor wie dit
  liever door Apache laat doen.
- Wachtwoorden worden gehasht met `password_hash()`/`password_verify()` (bcrypt); overal worden
  prepared statements gebruikt.

Een volledige professionele beveiligingsaudit is er niet geweest - controleer de code vóór gebruik
in productie, vooral het uploaden van bestanden en de toegang tot het beheer.

## Beheerdersrollen

Vastgelegd in `Core\Auth\AdminAuth`:

| Rol | Toegang |
|---|---|
| **Superbeheerder** | Alles: producten, categorieën, voorraad, pagina's, menu's, bestellingen (ook annuleren), financiën, klanten, instellingen, onderhoud, verzending en het beheer van andere beheerdersaccounts |
| **Manager** | Producten, licentiesleutels, klantgroepen, offertes, kortingscodes, beoordelingen, categorieën, voorraad, pagina's, menu's en de nieuwsbrief, plus **bestellingen** (bekijken, status wijzigen, met de hand aanmaken en artikelen wijzigen, maar niet annuleren of terugbetalen) - geen toegang tot financiën, klanten, instellingen, verzending, landen en valuta's of beheerdersaccounts |
| **Klantenservice** | Ziet bestellingen zonder ze te wijzigen en behandelt herroepingen, garantiemeldingen, contactberichten en beoordelingen |

Accounts beheert u onder **Admin → Beheerdersaccounts** (alleen superbeheerder): accounts aanmaken,
een rol toewijzen, uit- en weer inschakelen, wachtwoorden herstellen of verwijderen. Er blijft altijd
minstens één actieve superbeheerder - de laatste kunt u niet verwijderen, een lagere rol geven of
uitschakelen.

Een account van een manager of de klantenservice kan tot bepaalde winkels worden
beperkt, zie [Meerdere winkels](#meerdere-winkels-domeinen-en-submappen).

Iedereen stelt **inloggen in twee stappen** in en wijzigt het eigen wachtwoord onder de eigen naam
onder aan het menu. Inloggen vraagt dan ook een code uit een authenticatie-app, of een van tien
herstelcodes. Raakt iemand beide kwijt, dan schakelt een superbeheerder het uit bij de
beheerdersaccounts, of op de server met `bin/shoprex admin:update <naam> --reset-two-factor`.

Een nieuwe rol toevoegen: voeg een label toe aan `AdminAuth::ROLES` en vermeld in
`AdminAuth::CAPABILITIES` in hetzelfde bestand tot welke onderdelen ze toegang geeft; pas ook de
`ENUM` van de kolom `role` in `sql/schema.sql` aan (of `ALTER TABLE admin_users MODIFY role
ENUM(...)` in een bestaande database). "Bestellingen" en "een bestelling annuleren" zijn twee aparte
rechten (`orders` / `orders_delete`), juist zodat een rol het ene zonder het andere kan krijgen, zoals
hier de manager.

## Thema van de winkel

**Admin → Instellingen** heeft twee onafhankelijke keuzes, die allebei direct voor alle bezoekers
gelden:

### Lay-out (themapakketten)

Een lay-out is een heel andere paginastructuur en niet alleen andere kleuren - het meegeleverde pakket
**Sidebar Filters** zet bijvoorbeeld de categorieboom in een vaste zijbalk links in plaats van in de
rij bovenaan. Pakketten staan in `themes/<key>/` en worden net als de talen in `lang/*.php` automatisch
gevonden. **Een pakket toevoegen**: maak `themes/<key>/theme.json` (`{"name": "...", "description":
"..."}`, voor andere talen ook `"translations": {"de": {"name": "...", ...}}`); het verschijnt vanzelf
in Admin → Instellingen → Lay-out, zonder codewijziging. Een pakket kan elk van de drie sjablonen
vervangen met een bestand met dezelfde naam:

| Bestand | Vervangt | Ontbreekt het, dan |
|---|---|---|
| `header.php` | Alles van `<html>` tot en met het begin van `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Alles vanaf het einde van `<main>` | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | Het productoverzicht (startpagina, categorie, zoeken in een categorie) | `src/Views/storefront/theme/default/home.php` |

Een pakket heeft alleen de bestanden nodig die het echt verandert - het pakket **Default** heeft er geen
enkele, en **Sidebar Filters** vervangt alleen `home.php` en heeft een eigen `style.css` (geladen na
`assets/css/style.css`, zodat het de opmaak kan aanvullen of wijzigen zonder het hoofdbestand aan te
raken). De *sjablonen* van een pakket staan onder `src/Views/storefront/theme/<key>/` (afgesloten voor
webtoegang), het *manifest en de statische bestanden* (`theme.json`, `style.css`) in `themes/<key>/`
(wel bereikbaar) - zie [claude_architecture.md](claude_architecture.md). `Core\ThemeManager::resolve()`
kiest het bestand, aangeroepen vanuit `Core\Renderer::render()`/`renderSlot()`; elke controller van de
winkel gebruikt een van die twee in plaats van zelf een kop in te voegen. Met opzet kunt u **geen**
thema als .zip in de browser uploaden - daarmee zou iedereen met beheerderstoegang willekeurige PHP op de
server kunnen uitvoeren; zoiets toevoegen is een aparte wijziging met een eigen beveiligingscontrole.

### Accentkleur

Kleurt knoppen, links, labels en de navigatiebalk binnen de gekozen lay-out. Er zijn er drie
(`src/Support/ColorThemes.php`): **Standaard** (licht), **Middernacht** (donker, met de eigen donkere
modus `data-bs-theme="dark"` van Bootstrap 5.3) en **Oceaan** (licht, blauwgroen accent). Bootstrap is
kant-en-klaar meegeleverd en niet uit Sass gebouwd, dus de kleuren van onderdelen zijn vaste waarden en
geen CSS-variabelen; daarom stelt elk thema een eigenschap `--shop-accent` in, waarmee
`assets/css/style.css` precies de Bootstrap-klassen kleurt die dit project gebruikt (knoppen, links,
labels, vakjes enz.). Een thema toevoegen is één regel in dat bestand met `bs_theme` (`light`/`dark`), een
kleur `accent` en een kleur `navbar_bg` - zonder CSS, tenzij u iets wilt kleuren wat nog niet in
`style.css` staat.

## Talen

Beschikbaar in het Engels, Duits, Frans, Spaans, Nederlands en Pools, **zowel** in de winkel als in het
beheer, en gemaakt om meer talen op te nemen zonder de code van elke pagina te wijzigen:

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` en `pl.php` geven elk een platte lijst
  `'namespace.key' => 'string'` terug (meer dan 1900 sleutels, in elk bestand dezelfde);
  `__('key', ['token' => $value])` (`Services\I18n::t()`) zoekt in de huidige taal, valt terug op Engels
  als er iets ontbreekt en vult `{token}` in.
- **Een taal toevoegen**: zet een nieuw bestand `lang/xx.php` met dezelfde sleutels neer (`_meta_name`
  bepaalt de weergavenaam, bijv. `'Italiano'`) - ze wordt overal gevonden waar een taal te kiezen is,
  verder verandert er niets. **Admin → Instellingen → Talen** legt dit ook in het beheer uit.
- **Talen in- en uitschakelen** onder **Admin → Instellingen → Talen**, zonder het bestand te verwijderen -
  een taal blijft bekend (en bruikbaar voor bijvoorbeeld een oudere bestelling of klant in die taal),
  maar verdwijnt uit elke taalkeuze, uit `?lang=` en uit de taaltabs bij
  Pagina's/E-mailsjablonen/Categorieën/Producten zodra u ze uitvinkt
  (`Services\I18n::enabledLanguages()`, tegenover `::availableLanguages()` voor "elk bestand dat
  bestaat"). **Is er maar één taal ingeschakeld, dan verdwijnt de taalkeuze helemaal** - ze wordt alleen
  bij meer dan één taal getoond. Er blijft altijd minstens één taal ingeschakeld; slaat u op zonder
  vinkje, dan worden ze allemaal weer ingeschakeld.
- Bezoekers en beheerders kunnen **op elk moment van taal wisselen** in de navigatiebalk (winkel) of de
  zijbalk (beheer) - `?lang=xx` blijft de rest van het bezoek in `$_SESSION['language']` staan
  (`getCurrentLanguage()`/`languageSwitchUrl()`). Zolang ze niet kiezen, geldt **Admin → Instellingen →
  Taal** (`default_language`), die zelf ingeschakeld moet zijn. Verandert u die, dan wisselen de namen van
  producten, categorieën, menu-items, verzendmethoden en belastingtarieven van plaats met hun
  vertalingen. Het installatieprogramma, zelf in elke taal van `lang/`, vraagt er ook naar
  (`bin/shoprex install --language=nl`).
- Ook datums volgen de taal (`formatLocalDate()`: `Aug 25, 2026` / `25.08.2026` / `25 août 2026`, in het
  Nederlands `25-08-2026`) - `date()` van PHP kent geen talen, dus een taal met uitgeschreven maandnamen
  heeft daar een eigen lijst nodig, zoals Frans; een notatie met cijfers heeft er geen nodig. Goed om te
  weten als u zelf een taal toevoegt en de datums Engels lijken.
- **Reikwijdte**: dit dekt de interface (navigatie, labels, knoppen, meldingen, e-mails, facturen) in alle
  ingeschakelde talen. **Productnaam, korte beschrijving, beschrijving en de namen en waarden van opties**
  (bijv. "Maat" / "S, M, L") zijn ook te vertalen - **Admin → Producten → bewerken** heeft een tab per taal;
  een leeg veld toont de tekst in de standaardtaal. Onder water bevatten
  `products`/`product_options`/`product_option_values` alleen de standaardtaal; elke andere taal staat in
  `product_translations` / `product_option_translations` / `product_option_value_translations`
  (`Services\TranslationOverlay` legt ze er bij het tonen overheen). Zoeken en sorteren op naam
  (`Services\ProductListing`) gebruiken ook de vertaalde tekst. **Categorienamen** en hun `intro_text`
  vertaalt u op dezelfde manier onder Admin → Categorieën. Pagina's (tabel `pages`) werken anders: één hele
  rij per taal - zie Admin → Pagina's.

## Toegankelijkheid

Winkel, beheer en installatieprogramma volgen de Web Content Accessibility Guidelines (WCAG) 2.2, niveau
AA. In de praktijk: elke functie werkt met het toetsenbord, ook sorteren en bijsnijden; velden, knoppen,
afbeeldingen en tabellen hebben een naam; fouten leiden naar hun veld; kleuren hebben in alle drie
kleurthema's voldoende contrast; tekst kan tot 400% worden vergroot.

Wat van u afhangt:

- **Beschrijf uw productafbeeldingen** (Product → Afbeeldingen). Schermlezers lezen die tekst voor.
- Gebruik op uw pagina's koppen en lijsten uit de editor, en links die zeggen waar ze naartoe gaan.
- Nieuwe winkels hebben een pagina "Toegankelijkheid" in de voettekst. **Het is een sjabloon**: controleer
  ze, vul ze aan of verberg het menu-item. In de EU kan de Europese toegankelijkheidsrichtlijn zulke
  informatie en een toegankelijke winkel verplicht stellen.

Bekende grenzen: pdf-bestanden (facturen, jaarverslag) zijn niet gelabeld voor schermlezers; de pagina van
een bestelling bevat dezelfde informatie. De winkel is gecontroleerd met automatische tests, in een browser
en met het toetsenbord, maar niet door een onafhankelijke deskundige en niet met elke schermlezer.

## Menu's

**Admin → Menu's** beheert twee onafhankelijke menu's, die allebei genest kunnen worden:
- **Hoofdmenu** - de navigatiebalk in `header.php` van het actieve thema, met uitklapmenu's voor items met onderliggende items.
- **Voettekstmenu** - een lijst met links in `footer.php` van het actieve thema.

Elk item is een **eigen URL**, een **categorie** (linkt naar `/category/{slug}`, inclusief de producten van
subcategorieën) of een **pagina** (linkt naar `/page/{slug}`). Sorteer door aan het handvat &#10021; te
slepen (direct opgeslagen via `POST /admin/menus/reorder`) - slepen verandert alleen de volgorde binnen
hetzelfde niveau en zet een item nooit per ongeluk onder een ander. De diepte is onbeperkt, net als bij
categorieën.

## Onderhoud

**Admin → Onderhoud** (alleen superbeheerder) sluit de winkel voor bezoekers:

| Toestand | Bezoekers | Ingelogde klanten |
|---|---|---|
| **Winkel is open** | alles | alles |
| **Gesloten, klanten kunnen inloggen** | onderhoudspagina, inloggen, wachtwoordherstel, contactformulier, pagina's, juridische documenten | daarnaast: bestelgeschiedenis en -details, een openstaande bestelling betalen, facturen, herroepen, een probleem melden, gegevensexport |
| **Helemaal gesloten** | alleen de onderhoudspagina | alleen de onderhoudspagina |

- Kop en tekst zijn voor beide varianten in elke ingeschakelde taal te bewerken. Het is platte tekst; een leeg
  veld brengt de standaardtekst terug.
- Het beheer werkt altijd, en elke pagina ervan herinnert eraan zolang de winkel gesloten is. Beheerders zien
  de gesloten winkel net als iedereen. Kunt u niet inloggen: `bin/shoprex maintenance:set off`.
- Winkelwagens blijven bewaard. Nieuwe accounts en het verwijderen van accounts wachten tot de winkel weer open
  is.
- Wie net bij PayPal of Stripe betaalde toen de winkel sloot, krijgt de betaling bij terugkeer toch geboekt, in
  beide varianten.
- Gesloten pagina's antwoorden met status 503 en `Retry-After`, zodat zoekmachines later terugkomen.
  Afbeeldingen en stijlbladen blijven bereikbaar en de dagelijkse taken lopen door.
- "Helemaal gesloten" sluit ook de juridische informatie. Moet die altijd bereikbaar zijn, zet de gegevens dan
  in de tekst.

## Testgebruikers

Onder **Admin → Klanten** staat een formulier "Testgebruiker aanmaken" (gebruikersnaam/e-mail/wachtwoord naar
keuze), dat een klantaccount met `is_test_account = 1` aanmaakt. Wie daarmee in de winkel inlogt, ziet steeds een
balk **TESTMODUS**, en elke bestelling:

- gebruikt `Payment\TestGateway`, dat **geen enkel netwerkverzoek naar PayPal, Stripe of elders** doet en de
  bestelling direct als betaald markeert (gesimuleerd) - er gaat nooit echt geld om, welke betaalmethode er ook
  wordt gekozen;
- komt wel in `inventory_log` (zodat de proef in **Admin → Voorraad** te volgen is), maar **verlaagt nooit de
  echte voorraad** - de bijbehorende `UPDATE products SET stock_quantity = ...` wordt overgeslagen;
- krijgt `orders.is_test_order = 1` en telt daardoor **nergens mee in de financiële cijfers**: omzet,
  terugbetalingen en gemiddelde bestelling, de verdeling per maand en betaalmethode, de cijfers op het dashboard en
  het transactieboek (voor testbestellingen wordt niet eens een rij in `transactions` geschreven).

Testbestellingen staan wel in **Admin → Bestellingen** en bij de recente bestellingen op het dashboard (beide met
filter en het label `TEST`), zodat u de proef kunt bekijken; ze tellen alleen niet mee in de cijfers van de echte
handel. Een testaccount verwijdert u via **Admin → Klanten → [account] → Testgebruiker verwijderen**.

## Paginering

Het productoverzicht (startpagina, categorieën en resultaten van `/search`) biedt **20 / 50 / 200 / Alles tonen**
per pagina. De keuze van de bezoeker staat in `$_SESSION['per_page']` en geldt de rest van het bezoek voor alle
overzichten, zonder ze in het adres te herhalen. Zolang er niets is gekozen, geldt de instelling in **Admin →
Instellingen → Productoverzichten** (`items_per_page_default`, standaard `20`). De paginaknoppen van Bootstrap
(`renderPagination()` in `src/view-helpers.php`, dat `Support\Pagination` gebruikt) verschijnen bij meer dan één
pagina.

## Kortingen en beschikbaarheidsperioden

Elk product (**Admin → Producten → bewerken → Korting / Beschikbaarheidsperiode**) kan los van elkaar hebben:

- **Een korting** - percentage of vast bedrag, desgewenst met begin- en/of einddatum en -tijd. Zolang ze geldt,
  staat er een label (bijv. "20%" of het bespaarde bedrag) naast de prijs in het overzicht en op de productpagina,
  met een regel over de geldigheid als er data zijn ingesteld (`formatDiscountDateRange()` in
  `src/view-helpers.php`). Sorteren op prijs gebruikt de actuele kortingsprijs.
- **Een beschikbaarheidsperiode** - `available_from`/`available_until`. Daarbuiten is het product volledig
  verborgen: niet in overzichten of zoekresultaten, *en* het rechtstreekse adres geeft 404, alsof het niet bestaat
  (`isProductCurrentlyAvailable()`). Zo laat u een product op een bepaalde dag beginnen of eindigen zonder de
  `status` aan te passen.

## Kortingscodes en beoordelingen

**Admin → Kortingscodes**: een percentage, een bedrag inclusief belasting of gratis verzending, desgewenst met een
periode, een minimumwaarde, een totaal aantal keren en één keer per klant. De korting wordt naar verhouding over de
regels verdeeld en de belasting van elke regel wordt over de rest berekend, zodat factuur en boekingen ook bij
meerdere belastingtarieven kloppen. Geannuleerde bestellingen geven het gebruik terug.

**Admin → Beoordelingen**: klanten kunnen een product beoordelen zodra een bestelling ervan is verzonden, en hun
beoordeling later wijzigen. Er verschijnt niets voordat iemand het heeft goedgekeurd, en de productpagina vermeldt
hoe beoordelingen worden gecontroleerd. Ze zijn uit te schakelen in de instellingen.

## Digitale producten

Vink "Digitaal product" aan in het productformulier en kies er direct onder een of meer bestanden, ook al bij het
aanmaken. Later vervangt en verwijdert u ze onder "Bestanden beheren". Voorraad, gewicht en levertijd gelden dan
niet; een winkelwagen met ook gewone artikelen betaalt alleen daarvoor verzendkosten. Zonder bestand is het product
niet te koop.

- **Vrijgave:** zodra de bestelling is betaald, hoe dan ook, of wanneer u ze zelf op verzonden of voltooid zet
  (bijv. voor klanten die op factuur betalen). De klant krijgt een e-mail met een geheime link die zonder account
  werkt; de bestanden staan ook op de pagina van de bestelling. Een bestelling met alleen downloads wordt vanzelf
  voltooid.
- **Limieten:** standaard 10 downloads per bestand en 365 dagen (**Admin → Instellingen**, 0 = geen limiet),
  vermeld op de productpagina. Op de pagina van een bestelling ziet u wat er is gedownload en kunt u de link opnieuw
  sturen of vernieuwen; na vernieuwen werkt de oude link niet meer. Een bestelling annuleren of volledig
  terugbetalen blokkeert de downloads.
- **Herroepingsrecht:** bij het afrekenen moet de klant ermee instemmen dat de download direct wordt geleverd en dat
  het herroepingsrecht daarmee eindigt. Het tijdstip wordt bewaard en in de e-mail bevestigd. Bestellingen die u met
  de hand invoert, hebben die instemming niet en kunnen dus nog worden herroepen.
- **Bestanden** staan in `storage/downloads/` en zijn nooit rechtstreeks bereikbaar. Grote bestanden zet u via FTP in
  `storage/incoming/` en kiest u daarna in het beheer, of u voegt ze toe met `bin/shoprex file:add`. Vervangt u een
  bestand, dan krijgen eerdere kopers ook de nieuwe versie.

**Licentiesleutels** schakelt u in onder **Admin → Instellingen → Meer functies** en kiest u daarna per digitaal
product. Elk verkocht stuk krijgt een eigen sleutel:

| Waar de sleutel vandaan komt | Wat er gebeurt |
|---|---|
| Eigen sleutels, uit een voorraad | Voer ze in, één per regel, bij het product of onder **Admin → Licentiesleutels**. Na betaling krijgt de klant er een. Er kunnen er niet meer worden verkocht dan er zijn. |
| Door u per bestelling gemaakt | Voor sleutels uit een eigen programma. Na betaling kan de klant de bestanden direct downloaden en leest dat de sleutel volgt. De bestelling wacht op het dashboard; voer de sleutel op de pagina ervan in en de winkel mailt hem. |
| Door de winkel gegenereerd | Willekeurige sleutels zoals `K7PQM-2XH4D-9RTWA-BC6EF`. De winkel heeft geen dienst waar uw programma ze kan controleren. |

De klant vindt de sleutels in de e-mail, op de pagina van de bestelling en achter de downloadlink. Een uitgegeven
sleutel wordt nooit opnieuw verkocht, ook niet na een annulering.

Niet inbegrepen: streaming. Voor digitale producten aan consumenten in andere EU-landen kan het belastingtarief van
hun land gelden, zie [Verkopen naar het buitenland](#verkopen-naar-het-buitenland); vraag het uw belastingadviseur.

## CSV-bestanden

Producten, bestellingen (lijsten, één regel per artikel) en boekingen (**Financiën**) kunt u als CSV opslaan. In het
Engels gebruiken de bestanden komma's en punten, in alle andere talen puntkomma's en decimale komma's;
spreadsheetprogramma's openen beide direct.

**Admin → Producten → CSV-import** leest het geëxporteerde formaat weer in. Producten worden herkend aan de `sku`;
kolommen die in het bestand ontbreken, blijven ongewijzigd en regels met fouten worden overgeslagen. Het voorbeeld
toont elke wijziging voordat er iets wordt geschreven. Nieuwe producten zonder kolom `tax_rate` krijgen het
standaardtarief. Opties, en de voorraad van producten met opties, horen er niet bij.

## Btw

**Admin → Instellingen → Btw** schakelt de belasting voor de hele winkel in of uit (`vat_enabled`). Onder **Admin →
Belastingtarieven** beheert u zoveel tarieven als u wilt (bijv. "Hoog 21%", "Laag 9%"), waarvan één standaard is voor
nieuwe producten.

- **Productprijs** (Admin → Producten → bewerken → Prijs en btw): kies een tarief en voer de prijs **netto of bruto**
  in - een aanwijzing in JavaScript toont tijdens het typen de andere waarde, en de server berekent en bewaart zelf de
  **nettoprijs** (en vertrouwt nooit op de berekening in de browser). `products.price_entry_mode` onthoudt welke u
  hebt ingevoerd, zodat het formulier die de volgende keer weer zo toont.
- **In de winkel** staat altijd de **brutoprijs** (inclusief belasting) (`getGrossPrice()` in
  `src/view-helpers.php`, dat `Services\TaxCalculator` gebruikt), met de vermelding dat de btw is inbegrepen.
- **Winkelwagen, kassa, bestellingen, e-mails en factuur** gebruiken dezelfde brutoprijzen en vermelden de in het totaal
  **inbegrepen** btw, één regel per tarief. Verzending wordt belast zoals de goederen: bij twee tarieven verdeeld naar
  hun waarde. De nettoprijs wordt met vier decimalen bewaard, zodat elke brutoprijs precies uitkomt.
- Elke rij in `order_items` legt `tax_rate_percent`/`tax_amount` bij de aankoop vast, dus oude bestellingen en facturen
  blijven kloppen, ook als u een tarief later wijzigt of verwijdert.
- Staat de btw uit, dan worden prijzen precies getoond en berekend zoals ze zijn ingevoerd, zonder belasting erbij of
  apart vermeld.

## Betalingen

De koppelingen staan in `src/Payment/` (`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/`InvoiceGateway.php`/`TestGateway.php`, achter de gemeenschappelijke interface `PaymentGateway`):

- **PayPal** - echte REST-aanroepen van Orders v2 (standaard de testomgeving). Stel
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` in onder **Admin → Instellingen → Betaling** (gaat voor, bewaard
  in de tabel `settings`) of als constanten in `config/config.php` / omgevingsvariabelen `SHOPREX_PAYPAL_*` (als
  terugval). Zonder geldige gegevens wordt de bestelling toch aangemaakt en blijft ze "in afwachting", zodat u de rest
  lokaal kunt testen.
- **Creditcard** - Stripe Checkout Sessions (standaard testmodus). Voor
  `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY` geldt hetzelfde: instellingen gaan voor constanten, en zonder echte
  sleutels blijft de bestelling in afwachting.
- **Andere methoden via Stripe** - Klarna, Amazon Pay, SEPA-incasso, EPS, Bancontact, iDEAL, Przelewy24 en TWINT, elk met
  een eigen schakelaar in de instellingen en eerst uit. Ze moeten ook in uw Stripe-account aanstaan. Apple Pay en Google
  Pay horen bij de creditcard. Een incasso duurt dagen; tot die tijd vermeldt de bestelling dat de bank ermee bezig is.
- **Contant bij afhalen** en **onder rembours** - zonder provider, met optionele toeslag. De eerste verschijnt bij
  verzendmethoden die als afhalen zijn gemarkeerd, de tweede bij alle andere.
- **Bankoverschrijving** - geen externe API. De bestelling wordt "in afwachting" aangemaakt, de klant krijgt uw
  bankgegevens per e-mail (**Admin → Instellingen → Winkelgegevens**) en een beheerder markeert de bestelling in
  **Admin → Bestellingen** als "betaald" zodra het geld binnen is.

**Meldingen (webhooks):** voer de adressen uit **Admin → Instellingen → Betaling** in bij PayPal en Stripe. Een betaling
telt dan direct, ook als de klant de browser sluit voordat die terugkeert. De winkel vertrouwt niets uit het bericht: het is
alleen aanleiding om het bij de provider na te vragen. Zonder webhooks doet `order:check-payments` (zie hieronder) hetzelfde
op vaste tijden.

**Terugbetalingen:** op de pagina van de bestelling (superbeheerder), geheel of gedeeltelijk, of bij het annuleren. Raakt het
antwoord van een provider verloren, dan blijft de terugbetaling als open gemarkeerd en blokkeert ze verdere, totdat u het
daar hebt nagekeken en afgehandeld.

## Verkopen naar het buitenland

Eerst uitgeschakeld, onder **Admin → Landen en valuta's** (superbeheerder):

- **Hoofdland** van de winkel en de **landen waar ze bezorgt**, elk belast zoals het hoofdland, met eigen
  belastingtarieven, of belastingvrij als export.
- **Prijzen in het buitenland** blijven inclusief belasting gelijk, of de belasting van het land komt bij de nettoprijs.
- **Valuta's** met een wisselkoers die u zelf bijhoudt. De bestelling bewaart belasting, valuta en koers, en de boekhouding
  blijft in de eigen valuta van de winkel.
- **Verzendkosten** per methode op gewicht (**Admin → Verzending**), met een lijst van landen en een toeslag per land. Naar
  een land waar geen methode bezorgt, kan niets worden besteld.

Bedrijven in andere EU-landen kopen belastingvrij zodra u hun btw-nummer hebt gecontroleerd. Welke belasting geldt, vanaf
welke omzet en waar u die aangeeft, is een vraag voor uw belastingadviseur.

## Zakelijke klanten

Elk onderdeel heeft een eigen schakelaar in **Admin → Instellingen → Zakelijke klanten**, allemaal eerst uit:

- **Bedrijfsaccounts:** klanten registreren zich met bedrijf, btw-nummer en een referentie voor facturen. Een superbeheerder
  keurt ze goed of af op de pagina van de klant, die een e-mail krijgt. Pas daarna gelden de zakelijke prijzen.
- **Klantgroepen** met korting (**Admin → Klantgroepen**).
- **Staffelprijzen**, voor iedereen of één groep, in het productformulier.
- **Prijzen exclusief btw** voor groepen die dat willen; de btw komt er in de winkelwagen bij.
- **Minimumaantallen**, verpakkingseenheden en een minimale bestelwaarde.
- **Offertes:** klanten vragen een prijs voor hun winkelwagen. U noemt die onder **Admin → Offertes** en de klant bestelt
  daarvoor.
- **E-facturen**, zie [Facturen](#facturen).

## Nieuwsbrief

In te schakelen onder **Admin → Instellingen → Meer functies**. Daarna kan men zich onder aan elke pagina, bij het registreren
en in het account aanmelden. Daarvoor moet een vakje worden aangevinkt, dat nooit vooraf is aangevinkt, en daarna bevestigt men
met de link in een e-mail; adressen die niemand bevestigt, worden na 7 dagen verwijderd.

Klanten melden zich af met de link in elke nieuwsbrief, zonder in te loggen, of onder **Mijn account → Mijn gegevens**. Dat werkt
ook als de nieuwsbrief uitstaat; er wordt dan niets verzonden. Wijzigt een klant het e-mailadres van het account, dan gaat de
nieuwsbrief naar het nieuwe adres.

Nieuwsbrieven schrijft u onder **Admin → Nieuwsbrief**, voor alle abonnees of één taal; stuur ze eerst naar uzelf en dan naar
iedereen. Ze gaan stukje bij beetje weg met `cron:mails` of met de knop op het dashboard. De afmeldlink wordt toegevoegd, ook als
het e-mailsjabloon er geen heeft, en werkt ook met de knop die sommige e-mailprogramma's tonen. Wie zich afmeldt, wordt van de
lijst verwijderd.

## E-mailsjablonen

Voer de SMTP-server van uw e-mailprovider in onder **Admin → Instellingen → E-mail verzenden** (of
`bin/shoprex setting:set smtp_host ...`) en stuur uzelf daar een testmail. Bij een andere server moet het wachtwoord opnieuw worden
ingevoerd. U kunt ook `SHOPREX_SMTP_HOST`, `_PORT`, `_ENCRYPTION` (`tls`, `ssl` of `none`), `_USER` en `_PASS` in de omgeving
instellen. Zonder server wordt `mail()` van PHP gebruikt.

`Services\Mailer` verzendt met de meegeleverde PHPMailer. Elke poging komt in de tabel `email_log`, en het dashboard toont hoeveel
er in de laatste 7 dagen zijn mislukt. Een e-mail die niet kan worden verzonden, houdt nooit een bestelling of registratie tegen.
E-mails hebben een HTML- en een tekstversie; de afzender is `SHOPREX_MAIL_FROM` of, als dat niet is ingesteld, het e-mailadres van
de winkel uit **Admin → Instellingen**.

Elke e-mail bestaat uit `{{_header}}` + de tekst van het sjabloon + `{{_footer}}`, allemaal per taal te bewerken onder **Admin →
E-mailsjablonen**, waar ook de beschikbare `{{token}}`s staan:

| Sjabloon | Verzonden wanneer |
|---|---|
| `_header` / `_footer` | Staan om elke e-mail hieronder heen (gemeenschappelijke huisstijl) |
| `order_confirmation` | Er wordt besteld - met de tabel van artikelen (automatisch, niet bewerkbaar), de pdf-factuur als bijlage en de pagina's "Algemene voorwaarden" en "Herroepingsrecht" van de winkel |
| `order_notify_shop` | Er wordt besteld - aan de winkel, met een link en de klant als antwoordadres |
| `order_status_update` | Admin → Bestellingen → bij een statuswijziging is aangevinkt dat de klant een e-mail krijgt |
| `registration_welcome` | Een klant registreert zich |
| `password_reset` | Wachtwoord vergeten (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Bestellingen → factuur opnieuw sturen |
| `payment_problem_notify_shop` | Er kwam geld binnen voor een geannuleerde bestelling, dubbel of met een verkeerd bedrag - aan de winkel |
| `download_ready` | De downloads van een bestelling zijn vrijgegeven of de link wordt opnieuw gestuurd |
| `license_keys` | Een bestelling krijgt licentiesleutels na de downloads |
| `terms_changed` | De algemene voorwaarden wijzigen, als u die e-mail wilt |
| `newsletter_confirm` / `newsletter` | Iemand meldt zich aan / er wordt een nieuwsbrief verzonden |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | Een bedrijf registreert zich - aan de winkel / uw beslissing - aan de klant |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | Een klant vraagt een offerte aan - aan de winkel / uw antwoord - aan de klant |
| `payment_reminder` | Een betalingsherinnering, met de hand of door de dagelijkse taak |
| `contact_form_notify_shop` / `contact_form_confirmation` | Het contactformulier wordt verzonden - aan de winkel / aan de afzender |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | Er wordt herroepen - aan de klant / aan de winkel |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Admin → Herroepingen → beslissing met e-mail aan de klant |
| `rma_ticket_received` / `rma_ticket_notify_shop` | Er wordt een gebrek gemeld - aan de klant / aan de winkel |
| `rma_ticket_status_update` | Admin → Garantiemeldingen → statuswijziging met e-mail aan de klant |
| `account_deletion_warning` | De AVG-opschoning van inactieve accounts, 3 maanden voor het verwijderen - zie [Gegevensbescherming (AVG)](#gegevensbescherming-avg) |

Ontbreekt een sjabloon in een taal, dan wordt de Engelse versie gebruikt (`Mailer::getTemplate()`), dus u hoeft alleen te vertalen
wat u zelf hebt aangepast.

## Facturen

Bij het afrekenen ontstaat een pdf-factuur (`InvoiceGenerator::generateForOrder()`, aangeroepen door
`Services\CheckoutService::placeOrder()` direct nadat de bestelling is aangemaakt) in de taal van de bestelling. Ze wordt:

- **gemaild** als bijlage bij de bestelbevestiging;
- **bewaard** in `storage/invoices/` (nooit rechtstreeks via het web bereikbaar - zie [Beveiliging](#beveiliging)) en vastgelegd in
  de tabel `invoices`;
- **te downloaden** aangeboden aan de klant in de bestelgeschiedenis (`/account`) en aan elke beheerder in Admin → Bestellingen, beide
  via `/order/{orderNumber}/invoice`, dat eerst controleert of de bestelling van de aanvrager is of dat het een beheerder is.

De factuur zelf - winkelnaam, factuur- en bestelnummer, factuuradres, een tabel met artikelen en waar van toepassing de btw per tarief -
wordt gemaakt met `Services\SimplePdf`, een dunne laag over de meegeleverde tFPDF met een ingebed lettertype.

**E-facturen** (**Admin → Instellingen → Zakelijke klanten**, eerst uit): de factuur van een bedrijf is dan een PDF/A-3-bestand met de
gegevens als XML erin (ZUGFeRD / Factur-X, profiel EN 16931). Is de referentie van de klant een Leitweg-ID, zoals Duitse overheden die
hebben, dan is er ook een XRechnung-bestand, in de e-mail en op `/order/{orderNumber}/invoice.xml`. De instellingen noemen wat er nog
ontbreekt, zoals het adres van de winkel of een IBAN. De bestanden worden volgens de norm gemaakt en door de eigen tests van de winkel
gecontroleerd, maar niet met de officiële validator; probeer er eerst een met uw ontvanger.

## Gegevensbescherming (AVG)

- **Export**: elke klant kan alles downloaden wat shopRex over hem of haar bewaart (profiel, adressen, volledige bestelgeschiedenis,
  licentiesleutels, offertes, nieuwsbrief, verlanglijst, beoordelingen) als JSON via **Mijn account → Mijn gegevens exporteren**
  (`/account/export`); een beheerder kan dat ook voor elke klant via **Admin → Klanten → [klant]**. Beide gebruiken
  `Services\GdprService::exportData()`.
- **Verwijderen ("recht op vergetelheid")**: klanten kunnen hun eigen account verwijderen (het wachtwoord wordt opnieuw gevraagd,
  `/account/delete`); beheerders dat van elke klant via **Admin → Klanten → [klant] → Account verwijderen (AVG)**. Beide roepen
  `Services\GdprService::deleteCustomer()` aan, dat de rij in `customers` echt verwijdert (met adressen, verlanglijst en beoordelingen),
  maar **de bestellingen behoudt** zonder naam, adres en opmerkingen - een uitleg van art. 17 lid 3 onder b AVG, dat gegevens uitzondert
  die voor een wettelijke bewaarplicht nodig zijn (boekhouding/belasting). Al gemaakte pdf-facturen worden **niet** achteraf aangepast
  (wijzig `Services\GdprService::deleteCustomer()` als bij u andere regels gelden).
- **Automatisch verwijderen bij inactiviteit**: in **Admin → Instellingen** (gegevensbewaring) stelt u in na hoeveel maanden zonder
  activiteit een account wordt verwijderd (standaard 24). 3 maanden daarvoor krijgt de klant een waarschuwing per e-mail (sjabloon
  `account_deletion_warning`); inloggen stopt het. `Services\GdprService::runInactivityCleanup()` doet beide stappen; voer het dagelijks uit
  met cron:
  ```bash
  0 3 * * * php /pad/naar/shopRex/bin/shoprex cron:gdpr
  ```
  Beheerders kunnen het ook starten via **Admin → Instellingen → Nu opschonen**. Testaccounts (`is_test_account`) blijven hier altijd buiten.
- **Automatische betalingsherinneringen**: in **Admin → Instellingen → Betalingsherinneringen** stelt u in na hoeveel dagen een onbetaalde
  bestelling een herinnering kan krijgen, en of die automatisch of alleen met de hand wordt verzonden. Dit geldt alleen voor overschrijving
  en betalen op factuur (PayPal/kaart worden via de provider afgehandeld). `Services\PaymentReminderService::runAutomaticReminders()` is het
  automatische deel (mag altijd dagelijks draaien, want het doet niets als het uitstaat):
  ```bash
  0 4 * * * php /pad/naar/shopRex/bin/shoprex cron:reminders
  ```
  Onlinebetalingen hebben een eigen taak: die vraagt bij PayPal/Stripe naar openstaande betalingen, voor het geval een klant de browser direct
  na het betalen sloot:
  ```bash
  */15 * * * * php /pad/naar/shopRex/bin/shoprex order:check-payments
  ```
  E-mails aan veel mensen, zoals nieuwsbrieven of nieuwe algemene voorwaarden, worden stukje bij beetje verzonden. Zonder deze taak is er een
  knop op het dashboard:
  ```bash
  */10 * * * * php /pad/naar/shopRex/bin/shoprex cron:mails
  ```
  Net als de AVG-opschoning is dit alleen op de opdrachtregel uit te voeren, niet via HTTP. Een manager of beheerder kan op de pagina van een
  bestelling ook altijd zelf een herinnering sturen met **Betalingsherinnering verzenden**, los van de automatische instelling; automatisch gaat
  er één per bestelling uit, met de hand kan het altijd nog eens. Testbestellingen (`is_test_order`) blijven hier altijd buiten.

- **Naast elkaar werken:** heeft iemand anders een gegeven gewijzigd terwijl u het formulier open had, dan vraagt de winkel het voordat die
  wijziging wordt overschreven. Dubbelklikken telt één keer. Komt er een betaling binnen voor een geannuleerde bestelling, dubbel of met een
  verkeerd bedrag, dan staat dat op het dashboard en krijgt de winkel een e-mail.
- **Auditlogboek van medewerkers** (**Admin → Auditlogboek**, alleen superbeheerder): welk account wat wanneer heeft gedaan, bij welk gegeven en
  of het lukte; ook exports en pogingen om iets te openen wat niet mag. Het legt alleen medewerkers vast, geen bezoekers, mislukte
  inlogpogingen of handelingen van klanten, en geen formulierinhoud, IP-adressen of klantnamen (een klant verschijnt als nummer). Vermeldingen
  worden na 90 dagen verwijderd, instelbaar van 1 tot 365; dat gebeurt vanzelf bij gebruik van het beheer, en met `cron:gdpr`. Iedereen met een
  account leest dit op de eigen accountpagina. Hebt u personeel, vermeld het logboek dan in de privacyinformatie voor hen; waar een
  ondernemingsraad is, heeft die er mogelijk iets over te zeggen.

- **E-maillogboek**: ontvanger, onderwerp en resultaat van elke e-mail, om uit te zoeken waarom er een niet aankwam (`bin/shoprex email:log`).
  Vermeldingen worden na 90 dagen verwijderd, instelbaar van 7 tot 365, en eerder als de klant wordt verwijderd.

## Als er iets misgaat

**Admin → Foutenlogboek** (superbeheerder) verzamelt alles wat in de winkel mislukt: fouten met hun plaats in de broncode, wat PayPal of Stripe
antwoordde, e-mails die niet zijn verzonden, en de versies en instellingen die nodig zijn om het te begrijpen. Lees het rapport, download het,
voeg het toe aan een e-mail en stuur het naar degene die de winkel onderhoudt; `bin/shoprex error:report --output=report.txt` doet hetzelfde.
Vermeld erbij wat u aan het doen was. Verkeerde resultaten zonder foutmelding, bijvoorbeeld een e-factuur die de ontvanger weigert, staan er niet
in: beschrijf die.

- **Gegevensbescherming:** namen, adressen, e-mail- en IP-adressen, bankgegevens, bestelnummers, formulierinhoud, wachtwoorden en sleutels worden
  verwijderd voordat er iets wordt opgeslagen, hier en in het logboek van de webserver. Dat werkt met patronen, dus lees het rapport door voordat u
  het verstuurt.
- Vermeldingen worden na 30 dagen verwijderd, en er is een knop om het logboek te legen.
- Opent het beheer niet meer, stuur dan het bestand `storage/logs/errors.log`. De webserver heeft schrijfrechten op die map nodig;
  `bin/shoprex doctor` controleert dat.

## Externe bibliotheken

Allemaal meegeleverd in `assets/vendor/` en `src/vendor/`, elk met de eigen licentie - geen buildstap met Composer/npm en geen verzoeken aan andere
servers: Bootstrap, Bootstrap Icons, Cropper.js, SortableJS, SunEditor, PHPMailer, tFPDF en het lettertype DejaVu.
[docs/LIBRARIES.md](docs/LIBRARIES.md) noemt versies, licenties en bronnen, en hoe u er een bijwerkt.

## Projectstructuur

Gebaseerd op een router en niet op één bestand per pagina - zie het hoofdstuk "Architecture" van [claude_architecture.md](claude_architecture.md) voor het
volledige overzicht (namespaces, taken van de klassen en waarom `install.php` als enige bestand niet via `src/` kan lopen).

```
install.php           Installatieprogramma (zie Installatie) - draait zelfstandig, buiten src/, met
                       eigen kopieën van e()/CSRF; deelt src/Services/Installer.php met bin/shoprex
config/                Database- en site-instellingen; installed.php wordt gegenereerd, niet in git
lang/en.php, de.php, ...      Vertaalde teksten (taal toevoegen: hier een nieuwe xx.php neerzetten)
bin/shoprex            De opdrachtregel - afgesloten voor webtoegang
src/                   De objectgeoriënteerde toepassing - geen rechtstreekse webtoegang
                       (src/.htaccess); alleen bereikbaar via index.php
src/bootstrap.php       Configuratie + autoloader + container
src/container.php       Bouwt de DI-container en registreert elke Core/Service/Payment-klasse
src/view-helpers.php    Globale hulpfuncties (e()/__()/formatPrice()/...) die elke view gebruikt
src/routes/web.php, admin.php   Routetabellen - een nieuwe pagina is hier één regel
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstract) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            Interfaces PaymentGateway/CapturableGateway + implementaties voor
                       PayPal/CreditCard/BankTransfer/Invoice/Test
src/Controllers/Storefront/, src/Controllers/Admin/   Eén controllerklasse per pagina/onderdeel
src/Views/storefront/, src/Views/admin/               Eén viewbestand per pagina
src/Views/storefront/theme/<key>/   Sjablonen van themapakketten (zie Thema van de winkel)
src/Cli/                De opdrachtregel: Application, Input/Output, Kernel (voert verzoeken uit via
                       de gewone controllers), Commands/ (één klasse per onderwerp)
src/Support/            Statische klassen alleen voor weergave (Pagination, menubomen, ...)
assets/                CSS/JS/afbeeldingen; in assets/vendor/ staan de bibliotheken
themes/                 Te installeren lay-outpakketten - themes/default/, themes/sidebar/ en die u
                       toevoegt; elk is een theme.json + style.css (de PHP-sjablonen staan onder
                       src/Views/storefront/theme/<key>/)
tests/cli.php          Volledige test in een tijdelijke kopie met eigen database
tests/accessibility.php  Namen, koppen, groepen en contrast voor schermlezers en toetsenbord
tests/business.php     Betaalmethoden, landen, valuta's, zakelijk, e-facturen, nieuwsbrief, sleutels
tests/catalog.php      Zoeken, filters, categorieën, opties, afbeeldingen en lijsten via HTTP
tests/parallel.php     Meerdere mensen tegelijk, dubbelklikken
tests/phpdoc.php       Is elke functie beschreven? (heeft geen database nodig)
tests/web.php          Hetzelfde via HTTP: sessies, rechten, kassa, betaling, alle e-mails (Mailpit)
uploads/products/      Productafbeeldingen (originelen, uitsneden en kleine kopieën in thumbs/)
storage/invoices/      Gemaakte pdf-facturen (nooit via het web bereikbaar, zie Beveiliging)
storage/legal_documents/   Geüploade of gemaakte pdf's van juridische documenten
storage/rma/            Foto's bij garantiemeldingen
storage/downloads/      Bestanden van digitale producten
storage/logs/           Wat er misging, voor Admin → Foutenlogboek
storage/incoming/       Zet hier via FTP grote bestanden voor digitale producten neer
sql/schema.sql         Databasestructuur + standaardinstellingen, pagina's, menu, belastingtarieven,
                       e-mailsjablonen en een verzendmethode
sql/seed_demo.sql      Optionele voorbeeldcategorieën/-producten/-menulinks (vakje bij installatie)
```

## Belastingstest

Tot 1.000 bezoekers tegelijk, elk tiende bezoek met een bestelling, op een server met twee kernen: zie [docs/LOAD_TEST.md](docs/LOAD_TEST.md) (Engels)
voor de cijfers, de serverinstellingen en de grenzen van de test.

## Opmerkingen / bekende vereenvoudigingen

- CSRF-bescherming, wachtwoordhashing (`password_hash`/`password_verify`) en prepared statements worden overal gebruikt, maar een volledige
  beveiligingsaudit is er niet geweest - controleer de code voordat u die in productie neemt, vooral bestandsuploads, de toegang tot het beheer en het
  afsluiten van `install.php` (het sluit zichzelf af zodra er een beheerder is, maar overweeg het na de installatie te verwijderen).
- De inhoud van pagina's (`Controllers\Storefront\PageController`) wordt als **vertrouwde HTML** getoond, zonder escaping - zoals bij de meeste cms'en
  (WordPress enz.). Wie pagina's mag bewerken (superbeheerder of manager), kan willekeurige opmaak en scripts in de winkel plaatsen; beschouw "wie mag
  pagina's bewerken" als gelijk aan "wie mag de code van de site bewerken".
- Afbeeldingen bijsnijden (`Services\ImageProcessor`) vereist de PHP-extensie `gd`; zonder die extensie werkt uploaden wel, maar geeft de knop voor
  bijsnijden een foutmelding.
- Bijsnijden levert één versie per afbeelding op (die de vorige vervangt). De kleinere kopieën in `uploads/products/thumbs/` worden daaruit gemaakt als
  ze voor het eerst nodig zijn; u kunt de map altijd leegmaken.
- Een bestelling telt alleen als test als men met het testaccount is **ingelogd** - een "testbestelling als gast" bestaat niet (`is_test_account` hoort
  bij het account).
- De formule voor de kortingsprijs staat met opzet twee keer in de code: in SQL (`Services\ProductListing`, voor sorteren en filteren) en in PHP
  (`Services\DiscountCalculator`, voor de weergave met `getActiveDiscount()` en de definitieve prijs in `Models\Cart`) - pas bij een wijziging beide aan.
- **Talen**: de interface van winkel en beheer en alle e-mails zijn volledig vertaald (EN/DE/FR/ES/NL/PL), pagina's hebben één rij per taal, en
  productnaam, beschrijvingen en opties zijn ook per taal (Admin → Producten → bewerken) - zie [Talen](#talen). Dat geldt ook voor namen en
  inleidingen van categorieën.
- **Pdf-bestanden** ondersteunen alle Europese schriften, ook Grieks en Cyrillisch, maar niet bijv. Arabisch, Chinees of emoji's; daarvoor is een ander
  lettertype in `Services\SimplePdf` nodig.
- Verwijderen volgens de AVG behoudt bestellingen en financiële gegevens (geanonimiseerd) in plaats van ze te wissen, en past al gemaakte pdf-facturen
  niet aan - zie [Gegevensbescherming (AVG)](#gegevensbescherming-avg) voor de reden en waar u dat wijzigt als uw bewaarplicht anders is.
- `tests/cli.php` (opdrachtregel), `tests/web.php`, `tests/catalog.php`, `tests/accessibility.php`, `tests/parallel.php` en `tests/business.php` (HTTP,
  e-mails via Mailpit) testen de winkel van begin tot eind in een tijdelijke kopie met eigen database - zie [CONTRIBUTING.md](CONTRIBUTING.md#tests).
  JavaScript en de echte aanroepen van PayPal/Stripe vallen daarbuiten.

## Bijdragen

Foutmeldingen, wensen en pull requests zijn welkom - zie [CONTRIBUTING.md](CONTRIBUTING.md) (Engels) voor de ontwikkelomgeving, de coderegels en hoe u een
beveiligingsprobleem vertrouwelijk meldt.

Nieuw met PHP, MySQL, JavaScript, HTML of CSS? [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) (Engels) volgt één pagina door de code en legt onderweg de
technieken uit.

Wilt u shopRex met uw eigen Claude verder ontwikkelen? [claude_takeover.md](claude_takeover.md) helpt u en Claude op weg.

## Disclaimer

Ik publiceer shopRex als privépersoon en gratis. **Ik geef geen garantie en aanvaard geen enkele aansprakelijkheid voor gebreken** - niet dat het foutloos,
veilig of altijd beschikbaar is, en niet dat het voor een bepaald doel geschikt is of aan de wettelijke eisen voor een webwinkel voldoet. **U gebruikt het op
eigen risico.** Test het grondig en maak back-ups voordat u het gebruikt. Daarnaast gelden de voorwaarden van de [MIT-licentie](LICENSE).

## Licentie

[MIT](LICENSE) - doe ermee wat u wilt, ook commercieel; laat alleen de copyrightvermelding staan. De [meegeleverde bibliotheken](docs/LIBRARIES.md) hebben
eigen licenties (MIT en LGPL), die commercieel gebruik ook toestaan.
