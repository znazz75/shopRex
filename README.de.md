# shopRex

[English](README.md) | **Deutsch** | [Français](README.fr.md) | [Español](README.es.md) | [Nederlands](README.nl.md) | [Polski](README.pl.md)

[![Version](https://img.shields.io/badge/version-5.00-blue.svg)](https://github.com/znazz75/shopRex/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B%20%2F%20MariaDB%2010.3%2B-4479a1)
![No build step](https://img.shields.io/badge/dependencies-zero%20required-brightgreen)

> Diese Übersetzung wird manuell parallel zur englischen README.md gepflegt.
> Bei Abweichungen ist die englische Version maßgeblich.

> [!IMPORTANT]
> **Keine Garantie, keine Gewährleistung - Benutzung auf eigene Gefahr.**
> shopRex wird von einer Privatperson kostenlos veröffentlicht, die keinerlei
> Garantie oder Gewährleistung übernimmt. Die Benutzung erfolgt auf eigene
> Gefahr. Siehe [Haftungsausschluss](#haftungsausschluss).

Ein PHP + MySQL Online-Shop-Framework — reines PHP (PDO, keine
Composer-Abhängigkeiten zum Ausführen nötig), objektorientiert mit einer
Router-/Controller-/View-Struktur, gedacht als Ausgangspunkt zum
Weiterbauen, nicht als fertiges Produkt. Das Frontend läuft auf Bootstrap 5
(+ SortableJS zum Sortieren, SunEditor für
Rich-Text, Cropper.js für den Bildzuschnitt — alle liegen bei,
siehe [Externe Bibliotheken](#externe-bibliotheken)). Die gesamte
Seite (Shop und Backend) gibt es von Haus aus in sechs Sprachen (Englisch/Deutsch/
Französisch/Spanisch/Niederländisch/Polnisch), einzelne Sprachen lassen sich aktivieren/deaktivieren (bis
hin zu nur einer, wodurch die Sprachumschaltung komplett entfällt) oder
weitere hinzufügen, die MwSt. ist vollständig konfigurierbar, die Kasse
erzeugt eine echte PDF-Rechnung, und ein funktionierendes Widerrufsrecht,
Mängelmeldungen (RMA)/Garantie-Tickets, ein Kontaktformular sowie die
Verwaltung von Rechtsdokumenten sind enthalten — siehe die Funktionsliste
unten.

## shopRex im Vergleich

Verglichen mit den kostenlosen Grundversionen von WooCommerce, PrestaShop,
Magento Open Source und Shopware 6, ohne Erweiterungen. Stand: Januar 2027,
nach bestem Wissen. Die anderen Systeme ändern sich laufend, und vieles lässt
sich dort nachrüsten.

### 1. Was shopRex ebenfalls hat

- **Artikel** mit Varianten, Bildern, Rabatten, Lagerbestand, Downloads und
  Lizenzschlüsseln
- **Kategorien** in beliebiger Tiefe, Suche, Filter und Sortierung
- **Kundenkonten** und Bestellen als Gast, Merkliste, Bewertungen und Gutscheine
- **Bezahlen** per PayPal, per Kreditkarte, Klarna, Amazon Pay, SEPA-Lastschrift
  und mehr (Stripe), per Überweisung, Rechnung und bar, mit Erstattungen
- **Verkauf ins Ausland** mit Steuersätzen und Versandkosten je Land und mehreren
  Währungen
- **Firmenkunden** mit Kundengruppen, Staffelpreisen, Nettopreisen, Mindestmengen,
  Angeboten und **E-Rechnung** (ZUGFeRD, XRechnung)
- **Newsletter** mit bestätigten Adressen
- **Versandarten**, auch nach Gewicht, und mehrere Steuersätze
- **Bestellverwaltung** mit Lieferscheinen und anpassbaren E-Mails
- **Mitarbeiterkonten** mit Rollen
- **Eigene Seiten und Menüs**, suchmaschinenfreundliche Adressen und Sitemap
- **CSV-Import** für Artikel, **CSV-Export** für Artikel und Bestellungen
- **Mehrere Shops** in einer Installation, mit eigenen Domains oder Unterverzeichnissen

### 2. Was shopRex hat und die anderen nicht

Einzelnes davon gibt es auch in einem der anderen Systeme, aber unseres
Wissens in keinem so von Haus aus:

- **Der ganze Shop im Terminal:** über 100 Befehle, von der Bestellung über die
  Rechnung bis zum Widerruf, auf Wunsch mit JSON-Ausgabe - siehe
  [Kommandozeile](#kommandozeile)
- **Testkonten:** Bestellungen laufen durch die echte Kasse, aber mit
  simulierter Zahlung, ohne Lagerabgang und ohne Einfluss auf die
  Umsatzzahlen - siehe [Testbenutzer](#testbenutzer)
- **Mängelmeldungen mit Fristprüfung:** Kunden melden Defekte mit Fotos, und
  der Shop prüft die Gewährleistungs- oder Garantiefrist des Artikels
- **Wartung in zwei Stufen:** ganz geschlossen, oder nur der Verkauf ruht und
  Kunden kommen weiter an Bestellungen, Rechnungen und Widerruf - siehe
  [Wartung](#wartung)
- **Viel für den Verkauf in der EU in einem Paket:** Widerruf online,
  PDF-Rechnung, Grundpreis, Lieferzeit, Datenauskunft und Kontolöschung
- **Kein Unterbau:** kein CMS, kein Framework, kein Composer, kein npm. Dateien
  kopieren, Installer öffnen, fertig
- **Code zum Lernen:** Jede Funktion ist für Einsteiger erklärt, dazu gibt es
  einen [Leitfaden](docs/CODE_GUIDE.md) durch den Quellcode (beides Englisch)

### 3. Was shopRex nicht hat

- **Erweiterungen:** kein Plugin-System und kein Marktplatz für Plugins und
  Designs. Anpassungen macht man im Quellcode
- **Schnittstellen:** keine REST- oder GraphQL-API, keine fertige Anbindung an
  Warenwirtschaft, Marktplätze oder Versanddienste
- **Zahlungsanbieter** außer PayPal und Stripe
- **Automatische Wechselkurse und USt-IdNr.-Prüfung:** beides geschieht von Hand
- **Mehrere Lager**
- **Marketing:** keine Erinnerung an vergessene Warenkörbe,
  keine Artikelempfehlungen, keine Geschenkgutscheine
- **Abos**
- **Baukasten für Seiten:** Es gibt einen Texteditor, aber kein
  Zusammenklicken von Layouts
- **Sicherheitsprüfung durch Außenstehende** und Erfahrung mit sehr großen Shops

## Funktionen

**Shop**
- Modernes **Bootstrap-5-Layout**, **umschaltbar im Backend** (Admin → Einstellungen → 3 integrierte Themes: Default, Midnight/Dunkel, Ocean) — siehe [Frontend-Theme](#frontend-theme)
- **Sechs Sprachen (Englisch/Deutsch/Französisch/Spanisch/Niederländisch/Polnisch) ab Werk, erweiterbar auf jede Sprache, und pro Sprache im Backend umschaltbar** — eine Sprachauswahl ist im Header verfügbar, sobald mehr als eine Sprache aktiviert ist; siehe [Sprachen](#sprachen)
- Produktliste mit Sortierung (neueste, Preis, Name), **Filtern** (Preis, Verfügbarkeit, Optionen wie Größe und Farbe) und **konfigurierbarer Paginierung** (20/50/200/alle, pro Besucher gemerkt) — siehe [Paginierung](#paginierung)
- Kategorien mit **unbegrenzter Verschachtelung** (Kategorie > Unterkategorie > Unterkategorie > ...), mit Breadcrumbs, Dropdown-Navigation, eigenem Bild und eigener Reihenfolge
- **Seitensuche** über Produkte und Kategorien hinweg (`/search`): Wörter in beliebiger Reihenfolge, Mehrzahl, Umlaute, Tippfehler, Artikelnummern mit und ohne Bindestrich, Werte der Optionen — beste Treffer zuerst, mit derselben Sortierung und denselben Filtern wie in den Kategorien
- Produktdetailseite mit Optionsauswahl (z. B. Größe, Farbe), bestandsbewusstem „In den Warenkorb", einer **Mehrbild-Galerie** (Bootstrap-Carousel + Vorschaubilder) mit Bildunterschrift je Bild, und **zeitlich begrenzten Rabatt-Badges** mit angezeigtem Datumsbereich — siehe [Rabatte & Verfügbarkeitszeiträume](#rabatte--verfügbarkeitszeiträume)
- **Konfigurierbare MwSt.** — alle Preise enthalten die Steuer, von der Artikelliste bis zur Rechnung; Warenkorb, Kasse und Rechnung nennen die enthaltene Steuer je Satz — siehe [MwSt.](#mwst)
- Sitzungsbasierter Warenkorb (hinzufügen/ändern/entfernen, Live-Bestandsprüfung) mit einem **„Weiter einkaufen"-Button**, der zum zuletzt angesehenen Produkt zurückführt
- Kasse mit **PayPal**, **Kreditkarte**, Klarna, Amazon Pay, SEPA-Lastschrift, EPS, Bancontact, iDEAL, Przelewy24 und TWINT (Stripe Checkout), **Überweisung**, Rechnung, Barzahlung bei Abholung oder Nachnahme — siehe [Zahlungen](#zahlungen)
- **Land und Währung** des Besuchers, mit den passenden Steuern und Versandkosten — siehe [Verkauf ins Ausland](#verkauf-ins-ausland)
- **AGB**, denen Kunden zustimmen, auf Wunsch nach Änderungen erneut
- **Newsletter** mit Bestätigung per E-Mail — siehe [Newsletter](#newsletter)
- Eine **PDF-Rechnung** wird an der Kasse erzeugt, in der Sprache des Kunden, mit MwSt.-Aufschlüsselung, als E-Mail-Anhang versendet und im Kundenkonto gespeichert — siehe [Rechnungen](#rechnungen)
- **Digitale Artikel** — Dateien zum Herunterladen nach der Zahlung, ohne Bestand und Versand, mit Link per E-Mail, auf Wunsch mit **Lizenzschlüssel** — siehe [Digitale Artikel](#digitale-artikel)
- **Gutscheincodes**, ein **Merkzettel**, **Bewertungen** von Kunden, die den Artikel erhalten haben (sichtbar nach Freigabe), und **„Nochmal bestellen“** — siehe [Gutscheine und Bewertungen](#gutscheine-und-bewertungen)
- **Lieferzeit** und **Grundpreis** (je kg, Liter, Meter ...) bei Artikel, Warenkorb und Kasse; die **Sendungsnummer** führt zum Versender
- **Für Suchmaschinen vorbereitet** — Beschreibungen, eindeutige Adressen, Verweise zwischen den Sprachen, strukturierte Daten, `sitemap.xml`; verkleinerte Artikelbilder mit `srcset`
- Bestellbestätigungsseite + editierbare HTML-E-Mails für Registrierung, Passwort-Reset und jedes Bestellereignis — siehe [E-Mail-Vorlagen](#e-mail-vorlagen)
- Kundenkonten (Registrierung/Login/Bestellhistorie, eigene Daten, Passwort, E-Mail-Adresse, mehrere Anschriften) mit **Selbstbedienungs-Datenexport und Kontolöschung** — siehe [Datenschutz (DSGVO)](#datenschutz-dsgvo)
- **Editierbare CMS-Seiten** — Impressum, Datenschutzerklärung, Über uns, Copyright kommen als editierbare Startinhalte mit, plus eigene Seiten lassen sich ergänzen (`/page/{slug}`)
- **Barrierefrei bedienbar** — für Screenreader, Tastatur und vergrößerte Schrift, nach WCAG 2.2 AA — siehe [Barrierefreiheit](#barrierefreiheit)
- **Editierbares Hauptmenü und Footer-Untermenü**, beide verschachtelbar, beide im Backend verwaltbar ([Menüs](#menüs))
- **Kontaktformular** (ratenbegrenzt, Honeypot-Feld) mit Admin-Posteingang
- **Funktionierendes Widerrufsrecht** — ein Kunde kann eine berechtigte Bestellung öffnen, oder ohne Konto Bestellnummer und E-Mail-Adresse angeben, und einen Widerruf mit Selbstbedienung einreichen (welche Artikel, optionaler Grund), der im Backend geprüft/genehmigt wird; Hygieneartikel werden automatisch ausgeschlossen
- **RMA-/Mängel-Tickets** — ein Problem mit einem bestimmten Bestellartikel unter gesetzlicher oder Herstellergarantie melden, mit Fotoanhängen; die Berechtigung wird aus der konfigurierten Garantiedauer des Produkts berechnet und serverseitig durchgesetzt
- **Rechtsdokumente** pro Typ/Sprache herunterladbar (`/legal/{type}`) — Widerrufsbelehrung, Garantiebedingungen usw. — jeweils entweder als PDF hochgeladen oder im Backend aus eingegebenem Text generiert

**Kommandozeile** (`bin/shoprex`)
- **Jede Funktion des Shops im Terminal**, mit JSON-Ausgabe für Skripte — siehe [Kommandozeile](#kommandozeile)

**Backend** (`/admin`)
- **Installationsgeführte Einrichtung** — kein manueller SQL-Import nötig, siehe unten
- **Mehrere Shops in einer Installation** — jeder mit eigener Domain oder eigenem Unterverzeichnis, eigenen Kunden, Bestellungen, Seiten, E-Mails und Einstellungen; gemeinsam sind Artikel, Bestand und Verwaltung, und Mitarbeiter lassen sich auf einzelne Shops beschränken; siehe [Mehrere Shops](#mehrere-shops-domains-und-unterverzeichnisse)
- **Mehrere Admin-Konten mit Rollen** — Super Admin (voller Zugriff), Manager (Artikel, Bestellungen, Inhalte) und Kundendienst (Anfragen und Bewertungen), auf Wunsch mit **Zwei-Faktor-Anmeldung**; siehe [Admin-Rollen](#admin-rollen)
- **Testbenutzerkonten** für Testläufe — Bestellungen unter einem Testkonto nutzen eine simulierte Zahlung, rühren nie den echten Lagerbestand an und sind aus jedem Finanzbericht ausgeschlossen; siehe [Testbenutzer](#testbenutzer)
- Produktverwaltung (Anlegen/Bearbeiten/Duplizieren/Löschen, Filter, Optionen mit **Aufpreis** sowie **Bestand, Artikelnummer und Bild je Kombination**, einem Bild je Option, **Rabatt + Verfügbarkeitsplanung je Artikel**, **Netto-/Brutto-Preiseingabe mit Live-Umrechnung**, gesetzliche/Herstellergarantiedauer je Produkt + Batterie-/Hygiene-Kennzeichnung) plus ein eigener **Bildmanager**: mehrere Bilder auf einmal hochladen (Aufnahmeort und Kameradaten werden entfernt), jedes beschriften, per Drag & Drop neu anordnen, das Hauptbild festlegen, und **mit Cropper.js zuschneiden** (Zuschneidebereich und Ausgabebreite/-höhe festlegen; ein zugeschnittenes Derivat wird serverseitig mit GD erzeugt)
- **CSV-Export** von Artikeln, Bestellungen und Buchungen sowie **Artikelimport** mit Vorschau — siehe [CSV-Dateien](#csv-dateien)
- Kategorieverwaltung (unbegrenzte Verschachtelung, Reihenfolge, Bild, Ausblenden, gleiche Namen an verschiedenen Stellen; alte Adressen umbenannter Kategorien und Produkte werden weitergeleitet)
- Lagerverwaltung (Bestand jedes Artikels und jeder Kombination mit Suche und Filter, manuelle Anpassungen, Bewegungsprotokoll mit klarer Kennzeichnung von Testbestellungen, Niedrigbestandswarnungen)
- **Steuersätze** — mehrere MwSt.-Sätze mit einem als Standard markiert; MwSt. komplett ein-/ausschaltbar — siehe [MwSt.](#mwst)
- **Seiten** — Rich-Text-Editor (SunEditor) mit Tabellen und HTML-Ansicht für die oben genannten CMS-Seiten
- **Menüs** — Drag-&-Drop-Verwaltung (SortableJS) des Hauptmenüs und des Footer-Untermenüs, mit Linktypen für benutzerdefinierte URL/Kategorie/Seite und Verschachtelung für Dropdowns
- **E-Mail-Vorlagen** — gemeinsamen Header/Footer und Betreff/Text jeder E-Mail bearbeiten, pro Sprache, mit Referenz der verfügbaren Platzhalter — siehe [E-Mail-Vorlagen](#e-mail-vorlagen)
- **Einstellungen** — Shop-Daten, Bankdaten für Überweisungen, Standardanzahl Artikel pro Seite, Standardsprache, MwSt.-Umschalter, Datenaufbewahrungsdauer und Frontend-Theme-Umschalter
- Finanzverwaltung (Umsatz-Dashboard, Umsatz nach Monat/Zahlungsart, Transaktionsjournal, ein **druckbarer Jahresbericht** aller bezahlten Bestellungen eines gewählten Jahres — nur echte Bestellungen) — nur Super Admin
- Kundenverwaltung (Liste, Bestellhistorie, sperren/entsperren, Testbenutzer anlegen, **DSGVO-Datenexport/-löschung**) — nur Super Admin
- **Bestellverwaltung** — Status- und Zahlungsstatus-Updates, Kundenbenachrichtigungen, Rechnungsdownload/**erneuter E-Mail-Versand**, Testbestellungs-Badges/Filter, **eine Bestellung manuell anlegen** (bestehender Kunde oder Gast, mit serverseitig neu berechnetem Preis/Steuer/Versand/Bestand) und **die Artikel einer bestehenden Bestellung bearbeiten** (auch bei einer bereits bezahlten/in Rechnung gestellten Bestellung — Buchhaltungsjournal und Rechnung bleiben dabei konsistent, und jede Änderung wird protokolliert) — alles für Manager und Super Admin verfügbar. Für mehrere Bestellungen auf einmal: Status setzen, **Lieferscheine** oder eine **Packliste** drucken. Das **Stornieren einer Bestellung** (niemals ein echtes Löschen — der Bestand wird zurückgebucht, die Bestellzeile bleibt aus buchhalterischen Gründen erhalten) und das **Erstatten** über PayPal/Stripe sind dem Super Admin vorbehalten.
- **Kontaktnachrichten** — Posteingang für das Kontaktformular im Shop, mit Statusverfolgung — Super Admin und Kundendienst
- **Widerrufe** — Widerrufe mit Selbstbedienung prüfen/genehmigen/ablehnen, optional mit Kundenbenachrichtigung per E-Mail — Super Admin und Kundendienst
- **Reklamationen** — Mängelmeldungen prüfen, Lösungshinweise erfassen, optional mit Kundenbenachrichtigung per E-Mail — Super Admin und Kundendienst
- **Rechtsdokumente** — die oben verlinkten Dokumente pro Typ/Sprache verwalten, PDF hochladen oder aus eingegebenem Text generieren — nur Super Admin

## Voraussetzungen

- PHP 8.1+ mit den Erweiterungen `pdo_mysql`, `curl`, `gd` (Bildzuschnitt), `iconv` und `mbstring` (Zeichenkodierung für PDF-Rechnungen) - bei den meisten PHP-Installationen standardmäßig gebündelt/aktiviert
- MySQL 5.7+ / MariaDB 10.3+
- Für E-Mails: die Zugangsdaten eines E-Mail-Kontos (SMTP) oder ein Server, auf dem PHPs `mail()` funktioniert
- Apache mit `mod_authz_core`/`mod_headers`, damit die mitgelieferten `.htaccess`-Dateien wirksam werden (siehe [Sicherheit](#sicherheit)) - unter nginx die Regeln stattdessen in den Server-Block übertragen, da nginx keine `.htaccess` liest

## Installation

1. **Lokal ausführen** mit dem eingebauten PHP-Server aus dem Projektstamm:
   ```bash
   php -S localhost:8000
   ```
   Für echtes Hosting das Document Root des Webservers auf diesen Ordner
   **oder ein Unterverzeichnis davon** zeigen lassen (z. B. `https://example.com/shopRex/`)
   - beides funktioniert ohne Codeänderungen, siehe [Mehrere Shops, Domains und Unterverzeichnisse](#mehrere-shops-domains-und-unterverzeichnisse).
   Stellen Sie sicher, dass `config/`, `lang/`, `sql/`, `src/`, `storage/`, `bin/` und `tests/` **nicht** über
   den Browser erreichbar sind (oder fügen Sie eine `.htaccess`-/nginx-Regel
   hinzu, die dies blockiert) — alles, was der Browser braucht, liegt im
   Projektstamm, in `assets/`, `themes/` und `uploads/`.

2. **Die Seite im Browser öffnen.** Jede Seite (Shop oder Backend) leitet
   beim ersten Aufruf zum Installer weiter, [install.php](install.php):
   1. **Voraussetzungsprüfung** — PHP-Version, Erweiterungen `pdo_mysql`/`curl`, sowie ob `config/` und `uploads/products/` beschreibbar sind.
   2. **Seite & Datenbank einrichten** — das Feld **Site-URL** wird durch automatische Erkennung von Schema+Host+Unterverzeichnis aus genau dieser Anfrage vorausgefüllt (korrigieren Sie es, falls falsch, z. B. hinter einem Reverse-Proxy - siehe [Mehrere Shops, Domains und Unterverzeichnisse](#mehrere-shops-domains-und-unterverzeichnisse)); geben Sie Datenbank-Host, -Port, -Name, -Benutzer und -Passwort ein. Die Datenbank wird angelegt, falls sie noch nicht existiert, und das Schema wird automatisch importiert (mit optionaler Checkbox für Demo-Inhalte). Dies schreibt `config/installed.php` — **nicht ins Git-Repository übernommen**, da es Ihr DB-Passwort enthält.
   3. **Administratorkonto** — Benutzername, E-Mail und Passwort für den ersten Admin eingeben. Dieses Konto erhält die Rolle **Super Admin**.

   Sobald ein Admin-Konto existiert, verweigert `install.php` dauerhaft die
   erneute Ausführung (auch bei direktem Aufruf), damit es keinen laufenden
   Shop überschreiben kann. Falls Sie die Datenbankverbindung jemals von
   Hand neu konfigurieren müssen, bearbeiten Sie `config/installed.php`
   direkt (oder ändern Sie die Adresse unter **Admin → Shops**,
   ohne die Datenbankverbindung anzufassen).

   Shop: http://localhost:8000/index.php
   Admin: http://localhost:8000/admin/login

   **Neu installieren und Daten behalten:** Geben Sie dieselbe Datenbank an.
   Der Installer hält an, weil darin schon ein Shop liegt, und bietet
   „Ich installiere diesen Shop neu: Daten behalten“ an. Mit diesem Haken schreibt er
   nur `config/installed.php`; Artikel, Kunden, Bestellungen, Einstellungen
   und Administratorkonten bleiben, wie sie sind. Kopieren Sie auch die alten
   Ordner `uploads/` und `storage/` (Bilder, Rechnungen, Dokumente). Zwei verschiedene Shops
   brauchen je eine eigene Datenbank. Auf der Kommandozeile:
   `bin/shoprex install --keep-data`.

   Ohne Browser: `bin/shoprex install`, siehe [Kommandozeile](#kommandozeile).

   *(Ganz von Hand: Sie können den Installer auch
   komplett überspringen, indem Sie selbst
   `mysql -u root -p your_db < sql/schema.sql` ausführen und die
   Umgebungsvariablen `SHOPREX_DB_*` setzen — siehe
   `config/config.php`. In diesem Fall müssen Sie selbst eine Zeile in
   `admin_users` anlegen.)*

## Mehrere Shops, Domains und Unterverzeichnisse

Das Programm läuft im Hauptverzeichnis einer Domain genauso wie in einem
Unterverzeichnis, z. B. `https://example.com/shopRex`. Der Installer fragt nach
der Adresse. Später ändern Sie sie unter **Admin → Shops**, dort fügen Sie auch
weitere Shops hinzu. Alle nutzen dasselbe Programmverzeichnis und dieselbe
Datenbank. Für Besucher sind es getrennte Shops.

**1. Die Adresse auf dem Webserver zu diesem Ordner führen:**

| Neue Adresse | Was zu tun ist |
|---|---|
| Eine andere Domain oder Subdomain | Dasselbe Document Root eintragen. Für HTTPS braucht sie ein Zertifikat. |
| Ein Ordner unter einer Adresse, die schon hierher führt, z. B. `example.com/outlet`, wenn `example.com` ein Shop ist | Nichts |
| Jeder andere Ordner | In Apache `Alias /outlet /pfad/zu/shopRex` oder ein symbolischer Link auf diesen Ordner |

**2. Den Shop unter Admin → Shops hinzufügen.** Er beginnt als Kopie eines
anderen: Einstellungen, Seiten, Menüs, E-Mails und Versandarten, auf Wunsch
auch dieselben Artikel. Wählen Sie ihn danach oben in der Verwaltung aus und
prüfen Sie Einstellungen, Rechtstexte und Zahlungskonten.

| Jeder Shop für sich | Alle Shops gemeinsam |
|---|---|
| Name, Design, Sprachen, Firmendaten, Zahlungs- und Versandarten | Artikel, Kategorien, Preise und **Bestand** |
| Kunden, Warenkörbe, Bestellungen, Rechnungen, Rückgaben, Nachrichten, Angebote, Bewertungen | Steuersätze, Währung, Kundengruppen, Länder |
| Seiten, Menüs, E-Mails, Gutscheine, Newsletter, Rechtsdokumente, Wartung | Nummernkreise, damit keine Rechnungsnummer doppelt vorkommt |

- **Artikel und Kategorien**: Im Formular kreuzen Sie an, in welchen Shops sie
  angeboten werden. Texte und Preise sind überall gleich. Für einen anderen
  Preis duplizieren Sie den Artikel.
- **Verwaltung**: Es gibt nur eine, unter der Adresse des Hauptshops. Oben
  wählen Sie einen Shop oder alle.
- **Mitarbeiter**: Unter **Admin → Admin-Konten** lässt sich ein Manager oder
  Kundendienst auf einen oder mehrere Shops beschränken. Von den anderen sieht
  das Konto dann nichts.
- **Besucher** haben in jedem Shop ein eigenes Konto, einen eigenen Warenkorb
  und eine eigene Anmeldung, auch auf derselben Domain.
- **Kommandozeile**: `shop:list`, `shop:create`, `shop:update` und `shop:delete`.
  Mit `--shop=<Name>` gilt jeder Befehl für einen Shop. Ohne die Angabe sind
  Einstellungen und Seiten die des Hauptshops.

Beginnt eine Adresse mit `https://`, wird jede unverschlüsselte HTTP-Anfrage
zu HTTPS weitergeleitet.

## Kommandozeile

Alles, was der Shop kann, geht auch im Terminal:

```bash
bin/shoprex                       # alle Befehle
bin/shoprex help product:create   # ein Befehl im Detail

bin/shoprex product:create --name="T-Shirt" --sku=TS-1 --price=19.90 --price-mode=gross \
    --status=active --option "Größe=S,M" --option "Farbe=Rot,Blau" --variant "S,Rot=5"
bin/shoprex product:update TS-1 --price=17.90
bin/shoprex stock:adjust TS-1 10 --variant="M,Blau" --reason=restock
bin/shoprex order:list --status=pending --json
bin/shoprex order:update 42 --status=shipped --notify
bin/shoprex setting:set default_language de
```

| Gruppe | Wofür |
|---|---|
| `product:` `file:` `license:` `image:` `category:` `stock:` | Katalog, Übersetzungen, Optionen, Bilder, Lizenzschlüssel, Lager |
| `order:` `quote:` `invoice:` `withdrawal:` `rma:` `finance:` | Bestellungen (von Hand oder über die Kasse), Angebote, Rechnungen, Widerrufe, Defekte, Jahresbericht |
| `customer:` `group:` `contact:` `admin:` | Kunden samt DSGVO-Export/-Löschung, Kundengruppen, Nachrichten, Backend-Konten |
| `page:` `menu:` `newsletter:` `legal:` `email:` | Seiten, Menüs, Newsletter, Rechtsdokumente, E-Mail-Vorlagen, Test-E-Mail und E-Mail-Protokoll |
| `setting:` `maintenance:` `tax:` `shipping:` `numbering:` | Einstellungen, Shop öffnen und schließen, MwSt., Versandarten, Nummernkreise |
| `install` `doctor` `dashboard` `audit:` `error:` `cron:` `route:` | Installation, Prüfung, Kennzahlen, Audit-Protokoll, Fehlerbericht, tägliche Aufgaben, direkter Zugriff auf jede Seite und jedes Formular |

- **Keine Anmeldung.** Wer Dateien im Projektordner ausführen kann, kann auch
  `config/installed.php` und damit die Datenbank lesen. Die Kommandozeile hat
  deshalb immer volle Rechte. Änderungen stehen unter Admin → Audit-Protokoll
  als `cli:<Systembenutzer>`. Der Webserver liefert `bin/` nie aus.
- **Gleiche Regeln wie auf der Website.** Die Befehle laufen durch dieselben
  Controller wie die Seiten, mit denselben Prüfungen, Lagerbuchungen und
  E-Mails.
- **Änderungen betreffen nur, was Sie angeben.** Alles andere behält seinen
  Wert.
- **Für Skripte:** `--json` gibt Daten aus, Fehler gehen auf die
  Standardfehlerausgabe, der Exit-Code ist 0 (erledigt), 1 (fehlgeschlagen)
  oder 2 (falscher Aufruf). Löschen und Stornieren fragen vorher nach;
  `--yes` überspringt die Frage und ist nötig, wenn niemand antworten kann.
  `--content=@seite.html` liest einen Wert aus einer Datei, `-` von der
  Standardeingabe - Letzteres empfiehlt sich für Passwörter, die sonst in der
  Prozessliste stehen. Ein Wert, der wirklich mit `@` beginnt, wird mit `@@`
  geschrieben.
- **Als Benutzer des Webservers ausführen**, wo Dateien geschrieben werden
  (Bilder, Rechnungen), sonst kann die Website sie später eventuell nicht
  ersetzen: `sudo -u www-data bin/shoprex ...`

Installation ohne Browser:

```bash
SHOPREX_INSTALL_DB_PASS=... SHOPREX_INSTALL_ADMIN_PASS=... bin/shoprex install \
    --db-name=shoprex --db-user=shoprex --url=https://shop.example.com \
    --admin-user=admin --admin-email=admin@example.com
```

## Sicherheit

- **CSRF**: jedes zustandsändernde Formular/jeder AJAX-Aufruf ist durch ein
  sitzungsgebundenes Token geschützt (`Core\Csrf`, plus eine kleine,
  eigenständige Kopie von `csrfField()`/`requireCsrf()`/`verifyCsrf()` in
  `install.php` selbst, das die übrigen Klassen der App zu diesem
  frühen Zeitpunkt noch nicht nutzen kann - beide lesen/schreiben denselben
  Sitzungsschlüssel). `verifyCsrf()` verlangt, dass *beide* - das
  übermittelte und das Sitzungs-Token - vor dem Vergleich nicht leer sind -
  `hash_equals('', '')` liefert in PHP `true`, ohne diese Prüfung könnte
  also eine gefälschte Anfrage ohne Token-Feld durchgehen, solange die
  Sitzung des Opfers noch keines erzeugt hatte. Das Session-Cookie selbst
  ist `HttpOnly`, `SameSite=Lax` und über HTTPS `Secure`
  (`config/config.php`), und Login/Registrierung erzeugen die Session-ID
  neu (`regenerateSession()`), um Session-Fixation zu verhindern.
- **`.htaccess`-Härtung** (nur Apache, siehe [Voraussetzungen](#voraussetzungen)):
  im Projektstamm werden `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy` und ein `Permissions-Policy`-Header gesetzt sowie
  Dotfiles blockiert; `config/`, `lang/`, `sql/`, `src/`, `bin/`, `tests/` und `storage/` sind
  vom direkten Webzugriff vollständig ausgeschlossen; `uploads/` blockiert
  die Ausführung von PHP (zusätzliche Absicherung gegen einen bösartigen
  Datei-Upload); Rechnungen in `storage/` werden
  ausschließlich über die zugriffsgeprüfte Route `/order/{orderNumber}/invoice`
  ausgeliefert.
- **HTTPS erzwingen**: sobald die Adresse des Shops (**Admin →
  Shops**) `https://` verwendet, wird jede reine HTTP-Anfrage mit
  301 auf ihr HTTPS-Äquivalent umgeleitet (`config/config.php`, erkennt
  `X-Forwarded-Proto` hinter einem Reverse-Proxy). An das Schema der
  Adresse selbst gebunden statt immer aktiv, sodass eine `http://`-Adresse
  - lokale Entwicklung, eine noch nicht auf HTTPS umgestellte Staging-Seite
  - nie erzwungen wird und nie in eine Umleitungsschleife gerät. Eine
  äquivalente, optionale serverseitige Variante (standardmäßig
  auskommentiert) befindet sich in der root-`.htaccess` für alle, die das
  lieber Apache erledigen lassen, bevor PHP überhaupt läuft.
- Passwörter werden mit `password_hash()`/`password_verify()` (bcrypt)
  gehasht; durchgängig werden Prepared Statements verwendet.

Es gab noch kein vollständiges professionelles Sicherheitsaudit - vor dem
Produktiveinsatz prüfen, insbesondere die Datei-Upload-Verarbeitung und die
Zugriffskontrolle des Admin-Bereichs.

## Admin-Rollen

Definiert in `Core\Auth\AdminAuth`:

| Rolle | Zugriff |
|---|---|
| **Super Admin** | Alles: Produkte, Kategorien, Lager, Seiten, Menüs, Bestellungen (einschließlich Stornieren), Finanzen, Kunden, Einstellungen, Versand, und Verwaltung anderer Admin-Konten |
| **Manager** | Produkte, Lizenzschlüssel, Kundengruppen, Angebote, Gutscheine, Bewertungen, Kategorien, Lager, Seiten, Menüs und Newsletter, plus **Bestellungen** (ansehen, Status ändern, manuell anlegen und Artikel einer Bestellung bearbeiten — aber nicht stornieren oder erstatten) — kein Zugriff auf Finanzen, Kunden, Einstellungen, Versand, Länder und Währungen oder Admin-Konten |
| **Kundendienst** | Sieht Bestellungen, ohne sie zu ändern, und bearbeitet Widerrufe, Garantiefälle, Kontaktnachrichten und Bewertungen |

Admin-Konten verwalten unter **Admin → Admin-Konten** (nur Super Admin,
Admin → Admin-Konten): zusätzliche Konten anlegen, Rolle
zuweisen, deaktivieren/reaktivieren, Passwörter zurücksetzen oder löschen.
Das System behält immer mindestens einen aktiven Super Admin - der letzte
kann nicht gelöscht, herabgestuft oder deaktiviert werden.

Manager und Kundendienst lassen sich auf bestimmte Shops beschränken, siehe
[Mehrere Shops](#mehrere-shops-domains-und-unterverzeichnisse).

Die **Zwei-Faktor-Anmeldung** und das eigene Passwort stellt jeder selbst über
den eigenen Namen unten im Menü ein. Zum Anmelden gehört dann auch ein Code aus
einer Authenticator-App oder einer von zehn Ersatzcodes. Ist beides verloren,
schaltet ein Super Admin sie in den Admin-Konten aus, oder auf dem Server
`bin/shoprex admin:update <name> --reset-two-factor`.

Um eine neue Rolle hinzuzufügen: eine Bezeichnung zu `AdminAuth::ROLES`
hinzufügen und in `AdminAuth::CAPABILITIES` in derselben Datei auflisten,
welche Bereiche/Capabilities sie freischaltet; das `ENUM` der Spalte
`role` in `sql/schema.sql` entsprechend anpassen (oder bei einer
bestehenden Datenbank `ALTER TABLE admin_users MODIFY role ENUM(...)`).
"Bestellungen" und "eine Bestellung stornieren" sind zwei getrennte
Capabilities (`orders` / `orders_delete`), gerade damit eine Rolle die
eine ohne die andere erhalten kann, wie hier beim Manager.

## Frontend-Theme

**Admin → Einstellungen** hat zwei unabhängige Regler, beide wirken sofort
auf jeden Besucher:

### Layout (Theme-Pakete)

Ein Layout ist eine komplett andere Seitenstruktur, nicht nur andere
Farben - das mitgelieferte Paket **Sidebar Filters** verschiebt z. B. den
Kategoriebaum in eine dauerhafte linke Seitenleiste statt der
Standard-Breadcrumb-/Chip-Zeile oben. Pakete liegen in `themes/<key>/` und
werden auf dieselbe Art automatisch erkannt wie `lang/*.php`-Sprachen
- **um eines hinzuzufügen**, eine neue `themes/<key>/theme.json`
(`{"name": "...", "description": "..."}`, für weitere Sprachen auch
`"translations": {"de": {"name": "...", ...}}`) anlegen, sie erscheint dann
automatisch unter Admin → Einstellungen → Layout, ohne Codeänderungen.
Ein Paket kann jeden der drei Template-Slots überschreiben, indem es eine
Datei mit passendem Namen ablegt:

| Datei | Überschreibt | Fällt zurück auf |
|---|---|---|
| `header.php` | Alles von `<html>` bis zum Beginn von `<main>` | `src/Views/storefront/theme/default/header.php` |
| `footer.php` | Alles vom Ende von `<main>` an | `src/Views/storefront/theme/default/footer.php` |
| `home.php` | Den Produktlisten-Inhalt (Startseite, Kategorie- und Suche-innerhalb-einer-Kategorie-Ansichten) | `src/Views/storefront/theme/default/home.php` |

Ein Paket muss nur die Dateien bereitstellen, die es tatsächlich ändert -
das eingebaute Paket **Default** liefert gar keine (Beweis, dass der
Fallback transparent funktioniert), und **Sidebar Filters** überschreibt
nur `home.php` sowie sein eigenes `style.css` (geladen nach
`assets/css/style.css`, damit es Layout-CSS ergänzen oder weiter
überschreiben kann, ohne das Kern-Stylesheet anzufassen). Die *Vorlagen*
eines Pakets liegen unter `src/Views/storefront/theme/<key>/` (vom
direkten Web-Zugriff gesperrt), während *Manifest und statisches Asset*
(`theme.json`, `style.css`) weiterhin in `themes/<key>/` liegen
(Web-zugänglich) - siehe [claude_architecture.md](claude_architecture.md). Der Resolver ist
`Core\ThemeManager::resolve()`, aufgerufen von `Core\Renderer::render()`/
`renderSlot()`; jeder Shop-Controller rendert über eine der beiden Methoden,
statt eine Header-Datei direkt einzubinden. Bewusst **nicht** enthalten ist ein
Im-Browser-„Theme-.zip hochladen"-Ablauf - das würde jedem mit
Admin-Zugriff erlauben, beliebigen PHP-Code auf dem Server hochzuladen und
auszuführen; das später hinzuzufügen wäre eine eigene, sicherheitsgeprüfte
Änderung.

### Akzentfarbe

Färbt Buttons, Links, Badges und die Navigationsleiste innerhalb des
jeweils aktiven Layouts ein. Drei sind ab Werk dabei
(`src/Support/ColorThemes.php`): **Default** (hell),
**Midnight** (dunkel, mit Bootstrap 5.3s nativem
`data-bs-theme="dark"`-Farbmodus) und **Ocean** (hell, Türkis-Akzent).
Bootstrap liegt fertig bei statt aus Sass gebaut zu werden, daher sind die
Komponentenfarben in feste Werte kompiliert statt als Laufzeit-CSS-Variablen
verfügbar — jedes Theme setzt eine benutzerdefinierte Eigenschaft
`--shop-accent`, die `assets/css/style.css` nutzt, um genau die
Bootstrap-Klassen einzufärben, die dieses Projekt tatsächlich verwendet
(Buttons, Links, Badges, Formular-Checkboxen usw.). Zum Hinzufügen: eine
Zeile in dieser Datei mit `bs_theme` (`light`/`dark`),
einer `accent`-Hexfarbe und einer `navbar_bg`-Hexfarbe hinzufügen — keine
CSS-Änderungen nötig, außer Sie möchten etwas über die bereits in
`style.css` gelisteten Elemente hinaus einfärben.

## Sprachen

Gibt es von Haus aus auf Englisch, Deutsch, Französisch, Spanisch, Niederländisch und Polnisch, sowohl
im **Shop** als auch im **Backend**, und darauf ausgelegt, weitere Sprachen
ohne Codeänderungen auf jeder Seite aufzunehmen:

- `lang/en.php`, `de.php`, `fr.php`, `es.php`, `nl.php` und `pl.php` geben jeweils ein flaches
  Array `'namespace.key' => 'string'` zurück (über 1.900 Schlüssel, über alle
  synchron gehalten); `__('key', ['token' => $value])`
  (`Services\I18n::t()`) schlägt die aktuelle Sprache nach, fällt bei
  fehlenden Einträgen auf Englisch zurück und ersetzt `{token}`-Platzhalter.
- **Eine Sprache hinzufügen**, indem eine neue `lang/xx.php`-Datei
  mit denselben Schlüsseln abgelegt wird (ein Eintrag `_meta_name` legt den
  Anzeigenamen fest, z. B. `'Italiano'`) - sie wird überall dort automatisch
  erkannt, wo eine Sprachauswahl erscheint, keine weiteren Änderungen
  nötig. **Admin → Einstellungen → Sprachen** zeigt diese Anleitung auch
  direkt im Backend.
- **Einzelne Sprachen aktivieren/deaktivieren** unter **Admin →
  Einstellungen → Sprachen**, ohne die zugrunde liegende Datei zu löschen -
  eine Sprache bleibt erkannt (z. B. weiterhin nutzbar, um eine bestehende
  Bestellung/einen bestehenden Kunden zu formatieren, der sie erfasst
  hatte, bevor sie deaktiviert wurde), verschwindet aber aus jeder
  Sprachauswahl, aus `?lang=` und aus den Sprach-Tabs in
  Seiten/E-Mail-Vorlagen/Kategorien/Produkten, sobald sie abgewählt wird
  (`Services\I18n::enabledLanguages()`, im Unterschied zu
  `::availableLanguages()` für „jede vorhandene Datei"). **Wird nur eine
  Sprache aktiviert, entfällt die Sprachumschaltung vollständig** - die
  Auswahl wird nur angezeigt, wenn mehr als eine Sprache aktiviert ist.
  Mindestens eine Sprache bleibt immer aktiviert; wird ohne Auswahl
  gespeichert, werden stattdessen wieder alle aktiviert, statt den Shop
  ganz ohne Sprache dastehen zu lassen.
- Besucher und Admins können **jederzeit die Sprache wechseln** über die
  Auswahl in der Navigationsleiste (Shop) bzw. der Seitenleiste (Admin) -
  `?lang=xx` wird in `$_SESSION['language']` für den Rest des Besuchs
  gemerkt (`getCurrentLanguage()`/`languageSwitchUrl()`). Bis eine Wahl
  getroffen wurde, legt **Admin → Einstellungen → Sprache** die
  Standardsprache fest (`default_language`), die selbst eine aktivierte
  Sprache sein muss. Beim Umstellen tauschen die Namen von Artikeln,
  Kategorien, Menüpunkten, Versandarten und Steuersätzen den Platz mit ihren
  Übersetzungen. Auch die Installation, selbst in jeder Sprache aus `lang/`,
  fragt danach (`bin/shoprex install --language=de`).
- Auch Daten werden pro Sprache formatiert (`formatLocalDate()`: `Aug 25, 2026` /
  `25.08.2026` / `25 août 2026`) - PHPs `date()` ist nicht locale-fähig,
  daher braucht eine Sprache mit ausgeschriebenen (nicht-englischen)
  Monatsnamen eine von Hand hinterlegte Namensliste, ebenso wie Französisch;
  ein numerischer Stil wie beim Deutschen braucht keine solche Liste.
  Wichtig zu wissen, falls Sie eine eigene Sprache hinzufügen und deren
  Datumsangaben englisch aussehen.
- **Umfangshinweis**: Dies deckt die UI-Umgebung (Navigation, Beschriftungen,
  Schaltflächen, Meldungen, E-Mails, Rechnungen) in allen aktivierten
  Sprachen ab. **Produktname, Kurzbeschreibung, Beschreibung sowie
  Options-/Wertebezeichnungen** (z. B. „Größe" / „S, M, L") sind ebenfalls
  übersetzbar - **Admin → Produkte → bearbeiten** hat einen Sprach-Tab je
  verfügbarer Sprache; eine leer gelassene Sprache fällt je Feld auf den
  Basis-/Standardsprachtext zurück. Technisch gesehen behalten die Zeilen
  in `products`/`product_options`/`product_option_values` weiterhin nur den
  Text der Standardsprache wie bisher; jede weitere Sprache liegt in einer
  eigenen Zeile in `product_translations` /
  `product_option_translations` / `product_option_value_translations`
  (`Services\TranslationOverlay` legt die Sprache des Besuchers bei der
  Anzeige über diese Basiszeilen). Suche und Sortierung
  nach Namen (`Services\ProductListing`) nutzen ebenfalls den übersetzten
  Text. **Kategorienamen** und ihr `intro_text` werden genauso übersetzt,
  unter Admin → Kategorien. CMS-Seiten (Tabelle `pages`) sind wieder anders
  aufgebaut: eine komplette Zeile pro Sprache - siehe
  Admin → Seiten.

## Barrierefreiheit

Shop, Adminbereich und Installer richten sich nach den Web Content
Accessibility Guidelines (WCAG) 2.2, Stufe AA. Das heißt: Jede Funktion geht
mit der Tastatur, auch Sortieren und Zuschneiden. Felder, Knöpfe, Bilder und
Tabellen haben Namen. Fehler führen zu ihrem Feld. Die Farben haben in allen
drei Farbschemata genug Kontrast. Texte lassen sich auf 400 % vergrößern.

Was von Ihnen abhängt:

- **Beschreiben Sie Ihre Artikelbilder** (Artikel → Bilder). Screenreader
  lesen den Text vor.
- Nutzen Sie in Ihren Seiten die Überschriften und Listen des Editors und
  Links, die sagen, wohin sie führen.
- Neue Shops haben im Fußmenü eine Seite „Barrierefreiheit“. **Sie ist eine
  Vorlage**: prüfen, ergänzen oder den Menüpunkt ausblenden. In der EU können
  Gesetze (in Deutschland das BFSG) solche Angaben und einen barrierefreien
  Shop verlangen.

Bekannte Grenzen: PDF-Dateien (Rechnungen, Jahresbericht) sind nicht für
Screenreader aufbereitet; die Seite der Bestellung enthält dieselben Angaben.
Geprüft wurde mit automatischen Tests, im Browser und mit der Tastatur, aber
nicht von einer unabhängigen Stelle und nicht mit jedem Screenreader.

## Menüs

**Admin → Menüs** verwaltet zwei unabhängige, verschachtelbare Menüs:
- **Hauptmenü** — als Navigationsleiste im `header.php` des aktiven Theme-Pakets gerendert, mit Dropdowns für jeden Eintrag mit Untereinträgen.
- **Footer-Menü** — als Linkliste im `footer.php` des aktiven Theme-Pakets gerendert.

Jeder Eintrag ist eine **benutzerdefinierte URL**, eine **Kategorie**
(verlinkt zu `/category/{slug}`, inklusive der Produkte aus deren
Unterkategorien) oder eine **Seite** (verlinkt zu `/page/{slug}`).
Einträge per Drag am &#10021;-Griff neu anordnen (sofort
gespeichert über `POST /admin/menus/reorder`) — Ziehen ordnet nur innerhalb
derselben Geschwisterebene neu, ein Eintrag kann dabei nie versehentlich
unter ein anderes übergeordnetes Element verschoben werden.
Verschachtelungstiefe ist unbegrenzt, genau wie bei Kategorien.

## Wartung

**Admin → Wartung** (nur Super Admin) schließt den Shop für Besucher:

| Zustand | Besucher | Angemeldete Kunden |
|---|---|---|
| **Shop ist geöffnet** | alles | alles |
| **Geschlossen, Kunden können sich anmelden** | Wartungsseite, Anmeldung, Passwort zurücksetzen, Kontaktformular, Seiten, Rechtstexte | zusätzlich: Bestellverlauf, Bestelldetails, offene Bestellung bezahlen, Rechnungen, Widerruf, Problem melden, Datenexport |
| **Komplett geschlossen** | nur die Wartungsseite | nur die Wartungsseite |

- Überschrift und Text sind für beide Arten in jeder aktiven Sprache
  bearbeitbar. Es ist reiner Text; ein leeres Feld holt den Standardtext zurück.
- Der Adminbereich funktioniert immer und erinnert auf jeder Seite daran,
  dass der Shop geschlossen ist. Admins sehen den geschlossenen Shop wie alle
  anderen. Falls die Anmeldung nicht geht: `bin/shoprex maintenance:set off`.
- Warenkörbe bleiben erhalten. Neue Konten und das Löschen eines Kontos
  warten, bis der Shop wieder geöffnet ist.
- Wer beim Schließen gerade bei PayPal oder Stripe bezahlt, dessen Zahlung
  wird bei der Rückkehr noch verbucht, in beiden Arten.
- Geschlossene Seiten antworten mit Status 503 und `Retry-After`, damit
  Suchmaschinen später wiederkommen. Bilder und Stildateien bleiben
  erreichbar, die täglichen Aufgaben laufen weiter.
- „Komplett geschlossen" schließt auch das Impressum. Muss es ständig
  verfügbar sein, gehören die Angaben in den Text.

## Testbenutzer

**Admin → Kunden** hat ein Formular „Testbenutzer anlegen"
(Benutzername/E-Mail/Passwort frei wählbar), das ein Kundenkonto mit
`is_test_account = 1` erzeugt. Wer sich im Shop mit diesem Konto anmeldet,
sieht ein dauerhaftes **TEST-MODUS**-Banner, und jede Bestellung, die
dabei aufgegeben wird:

- nutzt `Payment\TestGateway`, das **keinen
  Netzwerkaufruf zu PayPal/Stripe/irgendwohin** macht und die Bestellung
  sofort als bezahlt markiert (simuliert) - unabhängig davon, welche
  Zahlungsart an der Kasse gewählt wurde, bewegt sich nie echtes Geld;
- wird weiterhin in `inventory_log` erfasst (der Testlauf ist also unter
  **Admin → Lager** sichtbar und nachvollziehbar), verringert aber **nie
  den echten Bestand** - das entsprechende
  `UPDATE products SET stock_quantity = ...` wird komplett übersprungen;
- wird mit `orders.is_test_order = 1` markiert und ist dadurch **aus jeder
  Finanzkennzahl ausgeschlossen**: den Umsatz-/Erstattungs-/
  Durchschnittsbestellwert-Summen sowie den Monats-/Zahlungsart-Aufschlüsselungen
  im Finanz-Dashboard, den Umsatz- und Bestellzahl-Kacheln des
  Dashboards, und dem Transaktionsjournal (für Testbestellungen wird von
  vornherein keine Zeile in `transactions` angelegt).

Testbestellungen erscheinen weiterhin unter **Admin → Bestellungen** und
in den „Letzte Bestellungen" des Dashboards (beide filterbar, beide mit
einem `TEST`-Badge markiert), sodass sich der Testlauf tatsächlich
überprüfen lässt - sie sind lediglich aus den Zahlen ausgeschlossen, die
das echte Geschäft abbilden. Ein Testkonto löschen (und nicht mehr
verwenden) unter **Admin → Kunden → [Konto] → Testbenutzer löschen**.

## Paginierung

Das Produktraster im Frontend (Startseite/Kategorien, sowie die
Produktergebnisse auf `/search`) bietet **20 / 50 / 200 / Alle anzeigen** Artikel pro
Seite an. Sobald ein Besucher eine Wahl trifft, wird sie in
`$_SESSION['per_page']` gespeichert und gilt für den Rest des Besuchs für
jede Liste - keine Notwendigkeit, sie in der URL zu wiederholen. Bis eine
Wahl getroffen wurde, nutzt die Seite den unter **Admin → Einstellungen →
Produktlisten** konfigurierten Standard (`items_per_page_default`, ab
Werk `20`). Bootstrap-Paginierungssteuerelemente (`renderPagination()` in
`src/view-helpers.php`, delegiert an `Support\Pagination`) erscheinen,
sobald es mehr als eine Seite gibt.

## Rabatte & Verfügbarkeitszeiträume

Jedes Produkt (**Admin → Produkte → bearbeiten → Bereiche Rabatt /
Verfügbarkeitszeitraum**) kann unabhängig voneinander haben:

- **Einen Rabatt** - prozentual oder als Festbetrag, optional begrenzt
  durch ein Start- und/oder Enddatum/-uhrzeit. Solange aktiv, wird er als
  Badge (z. B. „20% Rabatt" oder „3,00 € sparen") neben dem Preis sowohl im
  Produktraster als auch auf der Produktseite angezeigt, mit einer Zeile
  „Angebot gültig ..." / „Angebot endet ...", sobald eine Datumsgrenze
  gesetzt ist (`formatDiscountDateRange()` in `src/view-helpers.php`).
  Die Sortierung nach Preis im Produktraster nutzt den aktuell
  rabattierten Preis.
- **Einen Verfügbarkeitszeitraum** - `available_from`/`available_until`.
  Außerhalb dieses Zeitraums ist das Produkt vollständig verborgen: weder
  in Listen/Suche vorhanden, *noch* liefert seine direkte URL etwas
  anderes als einen 404-Fehler, genau als würde es nicht existieren
  (`isProductCurrentlyAvailable()`). Damit lässt sich ein Produkt zu einem
  bestimmten Datum live schalten oder ablaufen lassen, ohne dessen
  `status` anzufassen.

## Gutscheine und Bewertungen

**Admin → Gutscheine**: Prozent, ein Betrag inkl. Steuer oder versandkostenfrei,
auf Wunsch mit Zeitraum, Mindestwert, Gesamtzahl der Einlösungen und nur einmal
pro Kunde. Der Rabatt wird anteilig auf die Positionen verteilt und die Steuer
jeder Position aus dem Rest berechnet. So stimmen Rechnung und Buchungen auch
bei mehreren Steuersätzen. Stornierte Bestellungen geben die Einlösung zurück.

**Admin → Bewertungen**: Kunden können einen Artikel bewerten, sobald eine
Bestellung davon versandt wurde, und die Bewertung später ändern. Nichts
erscheint vor der Freigabe, und die Artikelseite erklärt, wie geprüft wird.
Bewertungen lassen sich in den Einstellungen ausschalten.

## Digitale Artikel

Im Artikelformular „Digitaler Artikel“ ankreuzen und darunter gleich eine oder
mehrere Dateien auswählen, auch schon beim Anlegen. Ersetzen und löschen geht
später unter „Dateien verwalten“. Bestand, Gewicht und
Lieferzeit gelten dann nicht; liegen auch Waren im Warenkorb, zählt für den
Versand nur die Ware. Ohne Datei kann der Artikel nicht gekauft werden.

- **Freigabe:** sobald die Bestellung bezahlt ist, egal auf welchem Weg, oder
  wenn du sie selbst auf versendet oder abgeschlossen setzt (z. B. bei Kauf auf
  Rechnung). Der Kunde bekommt eine E-Mail mit einem geheimen Link, der ohne
  Konto funktioniert; die Dateien stehen auch auf der Seite der Bestellung.
  Eine Bestellung nur aus Downloads wird von selbst abgeschlossen.
- **Grenzen:** standardmäßig 10 Downloads je Datei und 365 Tage (**Admin →
  Einstellungen**, 0 = unbegrenzt), angezeigt auf der Produktseite. In der
  Bestellung siehst du, was heruntergeladen wurde, und kannst den Link erneut
  senden oder erneuern; dabei wird der alte Link ungültig. Eine stornierte oder
  ganz erstattete Bestellung sperrt ihre Downloads.
- **Widerrufsrecht:** An der Kasse muss der Kunde zustimmen, dass der Download
  sofort bereitgestellt wird und das Widerrufsrecht damit erlischt. Der
  Zeitpunkt wird gespeichert und in der E-Mail bestätigt. Bei Bestellungen, die
  du von Hand anlegst, fehlt diese Zustimmung, sie bleiben also widerrufbar.
- **Dateien** liegen in `storage/downloads/` und sind nie direkt erreichbar.
  Große Dateien kannst du per FTP in `storage/incoming/` legen und dann im
  Backoffice auswählen, oder mit `bin/shoprex file:add` hinzufügen. Wird eine
  Datei ersetzt, bekommen auch frühere Käufer die neue Fassung.

**Lizenzschlüssel** schaltest du unter **Admin → Einstellungen → Weitere
Funktionen** ein und wählst sie dann je digitalem Artikel. Jedes verkaufte Stück
bekommt einen eigenen:

| Woher der Schlüssel kommt | Was geschieht |
|---|---|
| Eigene Schlüssel auf Vorrat | Einer pro Zeile, beim Artikel oder unter **Admin → Lizenzschlüssel**. Nach der Zahlung bekommt der Kunde einen davon. Es lassen sich nicht mehr verkaufen, als da sind. |
| Je Bestellung von dir erstellt | Für Schlüssel aus deinem eigenen Programm. Nach der Zahlung kann der Kunde die Dateien sofort herunterladen und liest, dass der Schlüssel folgt. Die Bestellung wartet auf der Übersicht; trage den Schlüssel auf ihrer Seite ein, und der Shop schickt ihn per E-Mail. |
| Vom Shop erzeugt | Zufällige Schlüssel wie `K7PQM-2XH4D-9RTWA-BC6EF`. Einen Dienst, bei dem dein Programm sie prüfen könnte, hat der Shop nicht. |

Der Kunde findet die Schlüssel in der E-Mail, auf der Seite der Bestellung und
hinter dem Download-Link. Ein vergebener Schlüssel wird nie wieder verkauft, auch
nicht nach einer Stornierung.

Nicht enthalten: Streaming. Digitale Artikel für Verbraucher in anderen EU-Ländern
können den Steuersatz ihres Landes brauchen, siehe
[Verkauf ins Ausland](#verkauf-ins-ausland); bitte frage deine Steuerberatung.

## CSV-Dateien

Artikel, Bestellungen (eine Zeile pro Position) und Buchungen (**Finanzen**)
lassen sich als CSV speichern. Auf Englisch haben die Dateien Kommas und
Punkte, in allen anderen Sprachen Strichpunkte und Dezimalkommas;
Tabellenprogramme öffnen beides direkt.

**Admin → Produkte → CSV-Import** liest dieses Format wieder ein. Artikel
werden an der `sku` erkannt. Fehlende Spalten bleiben unverändert, Zeilen mit
Fehlern werden ausgelassen. Die Vorschau zeigt jede Änderung, bevor etwas
geschrieben wird. Neue Artikel ohne die Spalte `tax_rate` bekommen den
Standardsatz. Optionen und der Bestand von Artikeln mit Optionen gehören nicht
dazu.

## MwSt.

**Admin → Einstellungen → MwSt.** schaltet die Steuer für den gesamten
Shop ein/aus (`vat_enabled`). **Admin → Steuersätze** verwaltet beliebig
viele Sätze (z. B. „Standard 19%", „Ermäßigt 7%"), einer davon als
Standard für neue Produkte markiert.

- **Produktpreise** (Admin → Produkte → bearbeiten → Preis & MwSt.): einen
  Steuersatz wählen und den Preis **entweder netto oder brutto** eingeben -
  ein Live-JS-Hinweis zeigt beim Tippen den jeweils anderen Wert an, und
  der Server berechnet und speichert unabhängig davon den maßgeblichen
  **Netto**-Preis (vertraut nie der clientseitigen Umrechnung).
  `products.price_entry_mode` merkt sich, welches Feld zuletzt genutzt
  wurde, damit das Formular es beim nächsten Mal wieder so anzeigt.
- **Anzeige im Shop**: Produktlisten und die Produktseite zeigen immer den
  **Brutto**-Preis (inkl. Steuer) (`getGrossPrice()` in
  `src/view-helpers.php`, delegiert an `Services\TaxCalculator`), mit dem
  Hinweis „Preise inkl. MwSt.".
- **Warenkorb, Kasse, Bestellungen, E-Mails und Rechnung** verwenden
  dieselben Bruttopreise und nennen die im Gesamtbetrag **enthaltene**
  MwSt., eine Zeile je Satz. Der Versand wird wie die Ware besteuert: bei
  zwei Sätzen anteilig nach deren Wert. Der Nettopreis wird mit vier
  Nachkommastellen gespeichert, damit jeder Bruttopreis genau getroffen wird.
- Jede Zeile in `order_items` erfasst ihren `tax_rate_percent`/`tax_amount`
  zum Zeitpunkt der Bestellung, sodass historische Bestellungen/Rechnungen
  auch dann korrekt bleiben, wenn Sie später einen Steuersatz ändern oder
  löschen.
- MwSt. ausschalten: Preise werden überall genau so angezeigt und
  berechnet, wie eingegeben, ohne jegliche hinzugefügte oder
  ausgewiesene Steuer.

## Zahlungen

Die Anbindungspunkte der Zahlungsanbieter liegen in `src/Payment/`
(`PayPalGateway.php`/`StripeGateway.php`/`BankTransferGateway.php`/
`InvoiceGateway.php`/`TestGateway.php`, hinter dem gemeinsamen
`PaymentGateway`-Interface):

- **PayPal** — echte Orders-v2-REST-Aufrufe (standardmäßig Sandbox).
  `PAYPAL_CLIENT_ID`/`PAYPAL_CLIENT_SECRET`/`PAYPAL_MODE` entweder unter
  **Admin → Einstellungen → Zahlung** konfigurieren (hat Vorrang, in der
  Tabelle `settings` gespeichert) oder als Konstanten in
  `config/config.php` / Umgebungsvariablen `SHOPREX_PAYPAL_*` (der
  Fallback-Standard für eine unkonfigurierte Installation). Ohne gültige
  Zugangsdaten wird die Bestellung trotzdem angelegt und als „pending"
  markiert, damit der übrige Ablauf für lokale Tests funktionsfähig bleibt.
- **Kreditkarte** — Stripe Checkout Sessions (standardmäßig Testmodus).
  Dasselbe Muster „Admin-Einstellung überschreibt Konstante" für
  `STRIPE_SECRET_KEY`/`STRIPE_PUBLISHABLE_KEY`. Derselbe
  Pending-Bestellung-Fallback gilt ohne echte Schlüssel.
- **Weitere Zahlungsarten über Stripe** — Klarna, Amazon Pay, SEPA-Lastschrift,
  EPS, Bancontact, iDEAL, Przelewy24 und TWINT, jede mit eigenem Schalter in den
  Einstellungen und anfangs aus. Sie müssen auch im Stripe-Konto eingeschaltet
  sein. Apple Pay und Google Pay gehören zur Kreditkarte. Eine Lastschrift dauert
  Tage; bis dahin steht bei der Bestellung, dass die Bank sie bearbeitet.
- **Barzahlung bei Abholung** und **Nachnahme** — ohne Anbieter, auf Wunsch mit
  Gebühr. Die erste erscheint bei Versandarten, die als Abholung gekennzeichnet
  sind, die zweite bei allen anderen.
- **Überweisung** — keine externe API. Die Bestellung wird als „pending"
  angelegt, dem Kunden werden Ihre Bankdaten per E-Mail geschickt
  (**Admin → Einstellungen → Shop-Details**), und ein Admin markiert die
  Bestellung unter **Admin → Bestellungen** als „bezahlt", sobald die
  Überweisung eingeht.

**Benachrichtigungen (Webhooks):** Tragen Sie die unter **Admin →
Einstellungen → Zahlung** angezeigten Adressen bei PayPal und Stripe ein. Dann
gilt eine Zahlung sofort, auch wenn der Kunde den Browser vor der Rückkehr
schließt. Der Shop glaubt dabei nichts aus der Nachricht, sondern fragt
daraufhin selbst beim Anbieter nach. Ohne Webhooks erledigt das
`order:check-payments` nach Zeitplan.

**Erstattungen:** auf der Bestellseite (Super Admin), ganz oder teilweise, oder
beim Stornieren. Ging die Antwort des Anbieters verloren, gilt die Erstattung
als offen und sperrt weitere, bis Sie dort nachgesehen und sie abgeschlossen
haben.

## Verkauf ins Ausland

Anfangs aus, unter **Admin → Länder & Währungen** (Super Admin):

- **Hauptland** des Shops und die **Länder, in die versendet wird**, jedes mit den
  Steuern des Hauptlands, mit eigenen Steuersätzen oder steuerfrei als Ausfuhr.
- **Preise im Ausland** bleiben entweder samt Steuer gleich, oder die Steuer des
  Landes kommt auf den Nettopreis.
- **Währungen** mit einem Wechselkurs, den Sie pflegen. Die Bestellung behält
  Steuer, Währung und Kurs; die Buchhaltung bleibt in der Währung des Shops.
- **Versandkosten** je Versandart nach Gewicht (**Admin → Versand**), mit einer
  Länderliste und einem Zuschlag je Land. In ein Land, in das keine Versandart
  liefert, kann niemand bestellen.

Firmen in anderen EU-Ländern kaufen steuerfrei, sobald Sie ihre USt-IdNr. geprüft
haben. Welche Steuern gelten, ab welchem Umsatz und wo sie zu melden sind, klären
Sie bitte mit Ihrer Steuerberatung.

## Firmenkunden

Jeder Teil hat einen eigenen Schalter unter **Admin → Einstellungen → Firmenkunden
(B2B)**, anfangs sind alle aus:

- **Firmenkonten:** Kunden registrieren sich mit Firma, USt-IdNr. und einer Referenz
  für Rechnungen. Ein Super Admin gibt sie auf der Kundenseite frei oder lehnt sie
  ab, der Kunde bekommt eine E-Mail. Erst danach gelten Firmenpreise.
- **Kundengruppen** mit Rabatt (**Admin → Kundengruppen**).
- **Staffelpreise**, für alle oder eine Gruppe, im Artikelformular.
- **Nettopreise** für Gruppen, die sie wollen; die MwSt. kommt im Warenkorb dazu.
- **Mindestmengen**, Verpackungseinheiten und ein Mindestbestellwert.
- **Angebote:** Kunden fragen einen Preis für ihren Warenkorb an. Nennen Sie ihn
  unter **Admin → Angebote**, und der Kunde bestellt dazu.
- **E-Rechnung**, siehe [Rechnungen](#rechnungen).

## Newsletter

Eingeschaltet unter **Admin → Einstellungen → Weitere Funktionen**. Dann kann man
sich unten auf jeder Seite, bei der Registrierung und im Kundenkonto anmelden. Dazu
muss man mit einem Häkchen einwilligen, das nie vorab gesetzt ist, und danach den Link
in einer E-Mail bestätigen; unbestätigte Adressen werden nach 7 Tagen gelöscht.

Abbestellen können Kunden über den Link in jedem Newsletter, ohne Anmeldung, oder im
Konto unter **Meine Daten**. Das geht auch, solange der Newsletter ausgeschaltet ist;
gesendet wird dann nichts. Ändert ein Kunde die E-Mail-Adresse seines Kontos, geht der
Newsletter an die neue.

Schreiben Sie Newsletter unter **Admin → Newsletter**, für alle Abonnenten oder eine
Sprache, schicken Sie ihn zuerst sich selbst, dann allen. Er geht nach und nach
hinaus, mit `cron:mails` oder der Schaltfläche auf der Übersicht. Der Link zum
Abmelden kommt auch dann dazu, wenn er in der E-Mail-Vorlage fehlt, und funktioniert
auch als Schaltfläche in manchen Mailprogrammen. Wer sich abmeldet, wird aus der Liste gelöscht.

## E-Mail-Vorlagen

Tragen Sie den SMTP-Server Ihres E-Mail-Anbieters unter **Admin →
Einstellungen → E-Mail-Versand** ein (oder `bin/shoprex setting:set smtp_host
...`) und schicken Sie sich dort eine Test-E-Mail. Bei einem anderen Server muss
das Passwort neu eingegeben werden. Alternativ `SHOPREX_SMTP_HOST`, `_PORT`,
`_ENCRYPTION` (`tls`, `ssl` oder `none`), `_USER` und `_PASS` in der Umgebung
setzen. Ganz ohne Server wird PHPs `mail()` verwendet.

`Services\Mailer` verschickt mit dem mitgelieferten PHPMailer. Jeder
Sendeversuch wird in der Tabelle `email_log` protokolliert, und die Übersicht
zeigt, wie viele in den letzten 7 Tagen fehlgeschlagen sind. Eine E-Mail, die
nicht gesendet werden kann, verhindert nie eine Bestellung oder Registrierung.
E-Mails haben eine HTML- und eine Textversion; Absender ist
`SHOPREX_MAIL_FROM` oder, wenn das nicht gesetzt ist, die Shop-E-Mail aus
**Admin → Einstellungen**.

Jede E-Mail besteht aus `{{_header}}` + dem Textkörper einer Vorlage +
`{{_footer}}`, alle pro Sprache editierbar unter **Admin →
E-Mail-Vorlagen** (Admin → E-Mail-Vorlagen)
mit einer Referenz der `{{Platzhalter}}` beim Bearbeiten jeder Vorlage:

| Vorlage | Wird gesendet, wenn |
|---|---|
| `_header` / `_footer` | Umschließt jede der unten genannten E-Mails (gemeinsames Branding) |
| `order_confirmation` | Eine Bestellung aufgegeben wird (Kasse) - enthält die automatisch erzeugte, nicht editierbare Artikeltabelle die PDF-Rechnung als Anhang sowie die Seiten „AGB“ und „Widerrufsrecht“ des Shops |
| `order_notify_shop` | Eine Bestellung aufgegeben wird - an den Shop, mit Link dorthin und dem Kunden als Antwortadresse |
| `order_status_update` | Admin → Bestellungen → ein Admin aktiviert „Kunden per E-Mail informieren" bei einer Statusänderung |
| `registration_welcome` | Ein Kunde sich registriert |
| `password_reset` | Anfrage „Passwort vergessen" (`/forgot-password` / `/reset-password`) |
| `invoice_resend` | Admin → Bestellungen → Rechnung erneut senden |
| `payment_problem_notify_shop` | Geld für eine stornierte Bestellung, doppelt oder mit falschem Betrag eingegangen ist - an den Shop |
| `download_ready` | Die Downloads einer Bestellung sind freigegeben, oder der Link wird erneut gesendet |
| `license_keys` | Eine Bestellung bekommt Lizenzschlüssel erst nach ihren Downloads |
| `terms_changed` | Die AGB ändern sich, wenn Sie diese E-Mail wollen |
| `newsletter_confirm` / `newsletter` | Jemand abonniert den Newsletter / ein Newsletter wird gesendet |
| `company_request_notify_shop` / `company_approved` / `company_rejected` | Eine Firma registriert sich - an den Shop / Ihre Entscheidung - an den Kunden |
| `quote_request_notify_shop` / `quote_offered` / `quote_rejected` | Ein Kunde fragt ein Angebot an - an den Shop / Ihre Antwort - an den Kunden |
| `payment_reminder` | Eine Zahlungserinnerung, von Hand oder durch die tägliche Aufgabe |
| `contact_form_notify_shop` / `contact_form_confirmation` | Das Kontaktformular wird abgeschickt - an den Shop / an den Absender |
| `withdrawal_request_received` / `withdrawal_request_notify_shop` | Ein Widerruf wird eingereicht - an den Kunden / an den Shop |
| `withdrawal_request_approved` / `withdrawal_request_rejected` | Entscheidung über einen Widerruf mit Benachrichtigung des Kunden |
| `rma_ticket_received` / `rma_ticket_notify_shop` | Ein Defekt wird gemeldet - an den Kunden / an den Shop |
| `rma_ticket_status_update` | Statusänderung einer Reklamation mit Benachrichtigung des Kunden |
| `account_deletion_warning` | Die DSGVO-Inaktivitätsbereinigung, 3 Monate bevor ein ruhendes Konto gelöscht wird - siehe [Datenschutz (DSGVO)](#datenschutz-dsgvo) |

Eine Sprache ohne eigene Fassung eines Schlüssels fällt auf die englische
Version zurück (`Mailer::getTemplate()`), sodass nur übersetzt werden
muss, was tatsächlich angepasst wurde.

## Rechnungen

Eine PDF-Rechnung wird an der Kasse erzeugt
(`InvoiceGenerator::generateForOrder()`, aufgerufen aus
`Services\CheckoutService::placeOrder()` direkt nach dem Anlegen der
Bestellung), in der Sprache der Bestellung, und:

- wird **per E-Mail** als Anhang an die Bestellbestätigung angehängt (eine
  von Hand gebaute `multipart/mixed`-MIME-Nachricht in
  `Mailer::deliver()` - keine Bibliothek nötig);
- wird unter `storage/invoices/` **gespeichert** (nie direkt über den
  Browser erreichbar - siehe [Sicherheit](#sicherheit)) und in der Tabelle
  `invoices` erfasst;
- ist **herunterladbar** vom Kunden aus seiner Bestellhistorie
  (`/account`) und von jedem Admin aus
  Admin → Bestellungen, beide über
  `/order/{orderNumber}/invoice`, das prüft, ob der Anfragende
  der Besitzer der Bestellung oder ein Admin ist, bevor die Datei
  ausgeliefert wird.

Die Rechnung selbst - Shop-Name, Rechnungs-/Bestellnummer, Rechnungsadresse,
eine Artikeltabelle und eine nach Satz gruppierte MwSt.-Aufschlüsselung,
sofern zutreffend - wird mit `Services\SimplePdf`
gerendert, einer dünnen Schicht über dem mitgelieferten tFPDF mit eingebetteter
Schriftart.

**E-Rechnung** (**Admin → Einstellungen → Firmenkunden (B2B)**, anfangs aus): Die
Rechnung einer Firma ist dann eine PDF/A-3-Datei mit ihren Daten als XML darin
(ZUGFeRD / Factur-X, Profil EN 16931). Ist die Rechnungsreferenz des Kunden eine
Leitweg-ID, wie sie deutsche Behörden haben, gibt es zusätzlich eine
XRechnung-Datei, in der E-Mail und unter `/order/{orderNumber}/invoice.xml`. Die
Einstellungen nennen, was noch fehlt, etwa die Anschrift des Shops oder eine IBAN.
Die Dateien sind nach der Norm gebaut und von den eigenen Tests geprüft, aber nicht
mit dem amtlichen Prüfprogramm; probieren Sie zuerst eine mit Ihrem Empfänger aus.

## Datenschutz (DSGVO)

- **Export**: jeder Kunde kann alles, was shopRex über ihn gespeichert hat
  (Profil, Adressen, vollständige Bestellhistorie, Lizenzschlüssel, Angebote,
  Newsletter, Merkliste, Bewertungen), als JSON unter **Mein
  Konto → Meine Daten exportieren** herunterladen
  (`/account/export`); ein Admin kann dasselbe für
  jeden Kunden unter **Admin → Kunden → [Kunde] → Daten exportieren**
  (Admin → Kunden → Daten exportieren) tun. Beide
  rufen dieselbe Funktion `Services\GdprService::exportData()` auf.
- **Löschung ("Recht auf Vergessenwerden")**: Kunden können ihr eigenes
  Konto löschen (erneute Passworteingabe erforderlich,
  `/account/delete`); Admins können das jedes
  Kunden unter **Admin → Kunden → [Kunde] → Konto löschen (DSGVO)** tun.
  Beide rufen `Services\GdprService::deleteCustomer()` auf, das die Zeile in
  `customers` unwiderruflich löscht (und deren Adressen kaskadierend
  mitlöscht), aber **die Bestellungen behält**, mit bereinigtem
  `shipping_name`/Adresse/Notizen - eine Auslegung von Art. 17 Abs. 3 lit.
  b DSGVO, der Daten ausnimmt, die für eine gesetzliche
  Aufbewahrungspflicht (Buchhaltungs-/Steuerunterlagen) benötigt werden.
  Bereits erzeugte Rechnungs-PDFs werden **nicht** rückwirkend geschwärzt
  (passen Sie `Services\GdprService::deleteCustomer()` an, falls die
  Aufbewahrungsregeln in Ihrer Rechtsordnung von diesem Standard
  abweichen).
- **Automatisierte Inaktivitätslöschung**: **Admin → Einstellungen →
  Datenaufbewahrung** legt fest, nach wie vielen Monaten Inaktivität die
  Löschung ausgelöst wird (Standard 24). 3 Monate vor Erreichen dieser
  Schwelle erhält ein Kunde eine Warn-E-Mail (Vorlage
  `account_deletion_warning`) - jede erneute Anmeldung storniert die
  Löschung. `Services\GdprService::runInactivityCleanup()` erledigt beide
  Schritte; täglich per Cron ausführen:
  ```bash
  0 3 * * * php /path/to/shopRex/bin/shoprex cron:gdpr
  ```
  Admins können den Lauf auch bei
  Bedarf über **Admin → Einstellungen → Bereinigung jetzt ausführen**
  anstoßen. Testkonten (`is_test_account`) sind davon nie betroffen.
- **Automatisierte Zahlungserinnerungen**: **Admin → Einstellungen →
  Zahlungserinnerungen** legt fest, nach wie vielen Tagen eine unbezahlte
  Bestellung für eine Erinnerungs-E-Mail infrage kommt, sowie einen
  Schalter, ob diese automatisch oder nur manuell versendet wird. Gilt nur
  für Vorkasse-/Rechnungsbestellungen (PayPal-/Kartenbestellungen werden
  über einen Gateway-Callback abgewickelt).
  `Services\PaymentReminderService::runAutomaticReminders()` ist die
  automatische Seite (unbedenklich täglich auszuführen, unabhängig vom
  Schalter, da der Service selbst nichts tut, wenn er deaktiviert ist):
  ```bash
  0 4 * * * php /path/to/shopRex/bin/shoprex cron:reminders
  ```
  Für Online-Zahlungen gibt es eine eigene Aufgabe: Sie fragt bei
  PayPal/Stripe nach offenen Zahlungen, falls ein Kunde den Browser direkt
  nach dem Bezahlen geschlossen hat:
  ```bash
  */15 * * * * php /path/to/shopRex/bin/shoprex order:check-payments
  ```
  E-Mails an viele, etwa Newsletter oder neue AGB, werden nach und nach
  verschickt. Ohne diesen Job gibt es dafür eine Schaltfläche auf der Übersicht:
  ```bash
  */10 * * * * php /path/to/shopRex/bin/shoprex cron:mails
  ```
  Gleiche HTTP-gesperrte/Nur-CLI-Absicherung wie das GDPR-Bereinigungsskript
  oben. Ein Manager oder Admin kann jederzeit auch manuell über den
  Button **Zahlungserinnerung senden** auf der jeweiligen Bestellseite eine
  Erinnerung versenden, unabhängig vom Automatik-Schalter - pro Bestellung
  wird so oder so eine Erinnerung versendet (ein zweiter manueller Versand
  ist weiterhin jederzeit möglich). Testbestellungen (`is_test_order`) sind
  davon nie betroffen.

- **Nebeneinander arbeiten:** Hat jemand anderes einen Datensatz geändert,
  während Sie das Formular offen hatten, fragt der Shop, bevor er die Änderung
  überschreibt. Doppelklicks zählen einmal. Trifft eine Zahlung für eine
  stornierte Bestellung, doppelt oder mit falschem Betrag ein, steht das auf der
  Übersicht, und der Shop bekommt eine E-Mail.
- **Protokoll der Mitarbeiter** (**Admin → Audit-Log**, nur Super Admin):
  welches Konto wann was an welchem Vorgang getan hat und ob es geklappt hat;
  auch Exporte und Versuche, etwas nicht Erlaubtes zu öffnen. Erfasst werden
  nur Mitarbeiter, keine Besucher, keine fehlgeschlagenen Anmeldungen und
  nichts, was Kunden tun, außerdem keine Eingaben, IP-Adressen oder Kundennamen
  (ein Kunde erscheint als Nummer). Einträge werden nach 90 Tagen gelöscht,
  einstellbar von 1 bis 365 in den Einstellungen; das geschieht von selbst,
  während der Adminbereich benutzt wird, und mit `cron:gdpr`. Jeder mit einem
  Konto liest das unter **Mein Konto**. Wer Mitarbeiter hat, sollte das
  Protokoll in deren Datenschutzhinweisen nennen; ein Betriebsrat kann
  mitzubestimmen haben.

- **E-Mail-Protokoll**: Empfänger, Betreff und Ergebnis jeder E-Mail, um zu
  klären, warum eine nicht ankam (`bin/shoprex email:log`). Einträge werden
  nach 90 Tagen gelöscht, einstellbar von 7 bis 365, und früher, wenn der Kunde
  gelöscht wird.

## Wenn etwas schiefgeht

**Admin → Fehlerprotokoll** (Super Admin) sammelt alles, was im Shop fehlschlägt:
Fehler mit ihrer Stelle im Quellcode, Antworten von PayPal oder Stripe, nicht
gesendete E-Mails sowie Versionen und Einstellungen, die man zum Verstehen braucht.
Lesen Sie den Bericht, laden Sie ihn herunter, hängen Sie ihn an eine E-Mail und
schicken Sie ihn an die Person, die den Shop betreut;
`bin/shoprex error:report --output=bericht.txt` macht dasselbe. Schreiben Sie dazu,
was Sie gerade gemacht haben. Falsche Ergebnisse ohne Fehlermeldung, etwa eine
E-Rechnung, die der Empfänger ablehnt, stehen nicht darin: Beschreiben Sie diese.

- **Datenschutz:** Namen, Anschriften, E-Mail- und IP-Adressen, Bankdaten,
  Bestellnummern, Formulareingaben, Passwörter und Schlüssel werden entfernt, bevor
  etwas gespeichert wird, hier und im Protokoll des Webservers. Das geschieht nach
  Mustern; lesen Sie den Bericht deshalb vor dem Verschicken.
- Einträge werden nach 30 Tagen gelöscht, und eine Schaltfläche leert das Protokoll.
- Öffnet sich der Adminbereich nicht mehr, schicken Sie die Datei
  `storage/logs/errors.log`. Der Webserver braucht Schreibrechte für diesen Ordner;
  `bin/shoprex doctor` prüft das.

## Externe Bibliotheken

Alle liegen samt Lizenz in `assets/vendor/` und `src/vendor/` - kein
Composer-/npm-Build-Schritt und keine Abrufe von anderen Servern: Bootstrap,
Bootstrap Icons, Cropper.js, SortableJS, SunEditor, PHPMailer, tFPDF und die
Schrift DejaVu. [docs/LIBRARIES.md](docs/LIBRARIES.md) nennt Versionen,
Lizenzen und Quellen und beschreibt, wie man eine aktualisiert.

## Projektstruktur

Router-basiert, nicht eine physische Datei pro Seite - die vollständige
Aufschlüsselung (Namespaces, Klassenverantwortlichkeiten, warum
`install.php` die einzige Datei ist, die nicht über `src/` läuft) steht im
Abschnitt "Architecture" von [claude_architecture.md](claude_architecture.md).

```
install.php           Ersteinrichtungsassistent (siehe Installation oben) - läuft eigenständig,
                       außerhalb von src/, mit eigenen kleinen Kopien von e()/CSRF;
                       teilt sich src/Services/Installer.php mit bin/shoprex
config/                DB- und Site-Konfiguration; installed.php wird generiert, nicht eingecheckt
lang/en.php, de.php, ...      Übersetzungsstrings (Sprache hinzufügen: neue xx.php
                       hier ablegen)
bin/shoprex            Die Kommandozeile (siehe Kommandozeile) - vom Web-Zugriff gesperrt
src/                   Die objektorientierte Anwendung - per src/.htaccess vom direkten Web-
                       Zugriff gesperrt; nur über index.php erreichbar
src/bootstrap.php       Konfiguration + Autoloader + Container
src/container.php       Baut den DI-Container auf, bindet jede Core-/Service-/Payment-Klasse
src/view-helpers.php    Globale Hilfsfunktionen (e()/__()/formatPrice()/...), die jede View nutzt
src/routes/web.php, admin.php   Routentabellen - eine Seite hinzufügen ist eine Zeile
src/Core/               Router, Route, Request, Response, Renderer, ThemeManager, Container,
                       Model, Controller/AdminController, Csrf, FlashBag, Session, Auth/*
src/Models/             Product, Category, Cart, Order, Customer, ShippingMethod, TaxRate,
                       MenuItem, Page, CustomerRequest (abstrakt) + WithdrawalRequest/RmaTicket,
                       ContactMessage, LegalDocument, ...
src/Services/           CategoryTreeService, MenuTreeService, TaxCalculator, DiscountCalculator,
                       TranslationOverlay, CheckoutService, InvoiceGenerator,
                       SimplePdf, Mailer, ImageProcessor, GdprService, RateLimiter,
                       SettingsRepository, I18n, ...
src/Payment/            PaymentGateway-/CapturableGateway-Interfaces + PayPal-/CreditCard-/
                       BankTransfer-/Invoice-/Test-Implementierungen
src/Controllers/Storefront/, src/Controllers/Admin/   Eine Controller-Klasse je Seite/Bereich
src/Views/storefront/, src/Views/admin/               Eine View-Datei je Seite
src/Views/storefront/theme/<key>/   Theme-Paket-Vorlagen (siehe Frontend-Theme oben)
src/Cli/                Die Kommandozeile: Application, Input/Output, Kernel (führt Anfragen
                       über die normalen Controller aus), Commands/ (eine Klasse je Thema)
src/Support/            Präsentations-Hilfsklassen (Pagination, Menübaum-Renderer, ...)
assets/                CSS/JS/Bilder; assets/vendor/ enthält die Bibliotheken
themes/                 Installierbare Layout-Pakete (siehe Frontend-Theme oben) - themes/default/,
                       themes/sidebar/ und alle, die Sie hinzufügen; jedes ist eine theme.json +
                       style.css (die PHP-Vorlagen selbst liegen unter src/Views/storefront/theme/<key>/)
tests/cli.php          Test des ganzen Shops in einer Wegwerf-Kopie mit eigener Datenbank
tests/accessibility.php  Namen, Überschriften, Gruppen und Kontrast für Screenreader und Tastatur
tests/catalog.php      Suche, Filter, Kategorien, Optionen, Bilder und Listen über HTTP
tests/parallel.php     Mehrere Personen im selben Moment, Doppelklicks
tests/business.php     Zahlungsarten, Länder, Währungen, Firmenkunden, E-Rechnung, Newsletter, Lizenzschlüssel
tests/phpdoc.php       Ist jede Funktion beschrieben? (braucht keine Datenbank)
tests/web.php          Dasselbe über HTTP: Sitzungen, Rechte, Kasse, Zahlung, alle E-Mails (braucht Mailpit)
uploads/products/      Hochgeladene Produktbilder (Originale + erzeugte zugeschnittene Derivate)
storage/invoices/      Erzeugte Rechnungs-PDFs (nie über den Browser erreichbar, siehe Sicherheit)
storage/legal_documents/   Hochgeladene/generierte Rechtsdokument-PDFs
storage/rma/            Fotos zu Reklamationen
storage/downloads/      Dateien der digitalen Artikel
storage/logs/           Was schiefging, für Admin → Fehlerprotokoll
storage/incoming/       Große Dateien für digitale Artikel hier per FTP ablegen
sql/schema.sql         Datenbankstruktur + Standardwerte für Einstellungen/Seiten/Menü/Steuersätze/
                       E-Mail-Vorlagen/eine Standard-Versandmethode
sql/seed_demo.sql      Optionale Demo-Kategorien/-Produkte/-Menülinks (Checkbox im Installer)
```

## Lasttest

Bis zu 1.000 Besucher gleichzeitig, jeder zehnte Besuch mit Bestellung, auf
einem Server mit zwei Kernen: Messwerte, Servereinstellungen und Grenzen des
Tests stehen in [docs/LOAD_TEST.md](docs/LOAD_TEST.md) (Englisch).

## Hinweise / bekannte Vereinfachungen

- CSRF-Schutz, Passwort-Hashing (`password_hash`/`password_verify`) und
  Prepared Statements werden durchgängig verwendet, aber es gab noch kein
  vollständiges Sicherheitsaudit — vor dem Produktiveinsatz prüfen,
  insbesondere die Datei-Upload-Verarbeitung, die Zugriffskontrolle des
  Admin-Bereichs, und `install.php` absichern (es sperrt sich selbst,
  sobald ein Admin existiert, aber erwägen Sie, es nach der Einrichtung
  ganz zu entfernen).
- CMS-Seiteninhalte (`Controllers\Storefront\PageController`) und deren Darstellung im Shop gelten als
  **vertrauenswürdiges HTML**, unescaped — dasselbe Modell wie bei den
  meisten CMS (WordPress-Beitrags-/Seiteninhalte usw.). Wer Seiten
  bearbeiten kann (Super Admin oder Manager), kann beliebiges
  Markup/Skripte in den Shop einschleusen; behandeln Sie „wer darf Seiten
  bearbeiten" als gleichbedeutend mit „wer darf den Code der Seite
  bearbeiten".
- Der Bildzuschnitt (`Services\ImageProcessor`) benötigt die
  PHP-Erweiterung `gd`; ohne sie funktionieren Uploads weiterhin, aber der
  Zuschneiden-Button zeigt einen Fehler an, statt ein zugeschnittenes
  Derivat zu erzeugen.
- „Zuschneiden" erzeugt ein Derivat pro Bild (ersetzt beim erneuten
  Zuschneiden das vorherige). Die kleineren Kopien in
  `uploads/products/thumbs/` entstehen daraus beim ersten Abruf; der Ordner
  darf jederzeit geleert werden.
- Die Erkennung von Testbestellungen setzt voraus, dass man **als
  Testkonto angemeldet** ist - es gibt kein „Test-Gastbestellung"-Konzept
  (ein Konto ist das, was Admin → Kunden anlegt, und `is_test_account`
  lebt auf dieser Zeile).
- Die Formel für den rabattierten Preis ist bewusst zweimal vorhanden:
  einmal in SQL (`Services\ProductListing`, für Sortierung/Filterung) und einmal in PHP
  (`Services\DiscountCalculator`, genutzt sowohl vom View-Helper-Shim
  `getActiveDiscount()` für die Anzeige als auch direkt von `Models\Cart`
  für den maßgeblichen Preis beim Hinzufügen zum Warenkorb/an der Kasse)
  - bei Änderungen an der Rabattlogik müssen beide aktualisiert werden.
- **Sprachabdeckung**: die UI-Umgebung im Shop/Backend und alle E-Mails
  sind vollständig übersetzt (EN/DE/FR/ES/NL/PL),
  CMS-Seiten unterstützen eine Zeile pro Sprache, und
  Produktname/Kurzbeschreibung/Beschreibung/Optionsbezeichnungen sind
  ebenfalls pro Sprache (Admin → Produkte → bearbeiten) - siehe
  [Sprachen](#sprachen). Namen und
  Einleitungstexte der Kategorien ebenso.
- **PDF-Dateien** decken alle europäischen Schriften samt Griechisch und
  Kyrillisch ab, aber z. B. nicht Arabisch, Chinesisch oder Emojis; dafür
  braucht es eine andere Schriftart in `Services\SimplePdf`.
- Die DSGVO-Löschung behält Bestell-/Finanzdatensätze (anonymisiert), statt
  sie ganz zu löschen, und bearbeitet bereits erzeugte Rechnungs-PDFs nicht
  rückwirkend - siehe [Datenschutz (DSGVO)](#datenschutz-dsgvo) für die
  Begründung und wo das anzupassen ist, falls Ihre
  Aufbewahrungspflichten abweichen.
- `tests/cli.php` (Kommandozeile), `tests/web.php`, `tests/catalog.php`, `tests/accessibility.php`, `tests/parallel.php` und `tests/business.php`
  (HTTP, E-Mails über Mailpit) testen den Shop von Anfang bis Ende, in einer Wegwerf-Kopie mit
  eigener Datenbank - siehe
  [CONTRIBUTING.md](CONTRIBUTING.md#tests). JavaScript und die echten
  PayPal-/Stripe-Aufrufe sind nicht abgedeckt.

## Mitwirken

Fehlermeldungen, Feature-Wünsche und Pull Requests sind willkommen - siehe
[CONTRIBUTING.md](CONTRIBUTING.md) für die Entwicklungsumgebung,
Coding-Richtlinien und wie ein Sicherheitsproblem vertraulich gemeldet
wird.

Neu in PHP, MySQL, JavaScript, HTML oder CSS?
[docs/CODE_GUIDE.md](docs/CODE_GUIDE.md) (Englisch) folgt einer Seite durch den
Code und erklärt dabei die verwendeten Techniken.

Sie möchten shopRex mit Ihrem eigenen Claude weiterentwickeln?
[claude_takeover.md](claude_takeover.md) (Englisch) hilft beim Einstieg.

## Haftungsausschluss

Ich veröffentliche shopRex als Privatperson und kostenlos. **Ich übernehme
keinerlei Garantie oder Gewährleistung** - weder dafür, dass die Software
fehlerfrei, sicher oder jederzeit verfügbar ist, noch dafür, dass sie sich für
einen bestimmten Zweck eignet oder die rechtlichen Anforderungen an einen
Online-Shop erfüllt. **Die Benutzung erfolgt auf eigene Gefahr.** Testen Sie
sie gründlich und legen Sie Sicherungen an, bevor Sie sie einsetzen. Es gelten
außerdem die Bedingungen der [MIT-Lizenz](LICENSE).

## Lizenz

[MIT](LICENSE) - nutzen Sie es, wie Sie möchten, auch kommerziell; behalten
Sie nur den Copyright-Hinweis bei. Die [mitgelieferten
Bibliotheken](docs/LIBRARIES.md) haben eigene Lizenzen (MIT und LGPL), die
ebenfalls die kommerzielle Nutzung erlauben.
