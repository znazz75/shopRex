# Technisches Audit von shopRex 3.12 → 3.13

Stand: 29.12.2026. Geprüft wurde der gesamte Quellcode von 3.12: Shop,
Verwaltung, Kommandozeile, Installation, Datenbank, Zahlung und E-Mails.
Alle Korrekturen sind in 3.13 enthalten; die Bestandteile und Abläufe des
Shops sind erhalten geblieben.

## Kurzfassung

- **Schwerster Fehler:** Kunden konnten ihr Passwort nicht zurücksetzen. Der
  Link aus der E-Mail meldete immer „ungültig oder abgelaufen“.
- **Schwerste Sicherheitslücke:** Fotos aus Reklamationen waren für jeden
  abrufbar, der die Adresse kannte.
- **SQL-Injection:** nicht gefunden. Alle Werte gehen getrennt vom Befehl an
  die Datenbank.
- **XSS und CSRF:** keine offene Stelle gefunden, die ein Besucher ausnutzen
  kann. Skript-Ausgaben wurden zusätzlich abgesichert.
- **E-Mails:** alle 16 Arten in drei Sprachen über Mailpit verschickt, dort
  ausgelesen und geprüft. Die französischen Texte fehlten ganz.
- **Tests:** 736 Prüfungen über HTTP und 350 über die Kommandozeile, alle
  bestanden.

## Sicherheitslücken

| Schwere | Gefunden | Korrektur |
|---|---|---|
| Hoch | Reklamationsfotos lagen offen unter `uploads/rma/` | Ordner gesperrt; Fotos gibt es nur nach Anmeldung in der Verwaltung |
| Hoch | Manager konnten Bestellungen über das Statusfeld stornieren, obwohl nur Super-Admins das dürfen | Rechteprüfung auch dort, Auswahl ausgeblendet |
| Mittel | Links zum Zurücksetzen des Passworts standen lesbar in der Datenbank, also auch in jeder Sicherung | Nur noch als Prüfsumme gespeichert |
| Mittel | Nach einer Passwortänderung blieben andere Geräte angemeldet; gesperrte Kunden ebenso | Beide sind sofort abgemeldet |
| Mittel | Fremd vorgegebene Sitzungskennungen wurden angenommen; mehrere Shops auf einem Server teilten sich Anmeldungen | Nur selbst vergebene Kennungen, eigener Sitzungsname je Installation |
| Mittel | Die Begrenzung für Passwortversuche galt nur je Konto, nicht für jemanden, der viele Konten durchprobiert | Zusätzliche Grenze je Adresse |
| Mittel | Währung und Status der eigentlichen Zahlung wurden bei PayPal und Stripe nicht geprüft | Beides muss zur Bestellung passen, sonst gilt sie nicht als bezahlt |
| Niedrig | An der Antwortzeit der Anmeldung war erkennbar, ob ein Konto existiert | Gleiche Dauer in beiden Fällen |
| Niedrig | Technische Datenbankmeldungen erschienen auf der Seite | Nur noch im Fehlerprotokoll |
| Niedrig | Versionsnummer und Dokumentation waren im Browser abrufbar | Gesperrt (Apache) |
| Niedrig | Unerwartete Eingaben und sehr große Bilder führten zu Fehlerseiten | Eingaben werden bereinigt, Bilder auf 50 Megapixel begrenzt |

## Fehler in Programm und Abläufen

**Artikel und Lager**

- Beim Speichern eines Artikels wurden alle Varianten gelöscht und neu
  angelegt. Sie verschwanden dadurch aus Warenkörben, und Verkäufe während
  der Bearbeitung gingen im Bestand verloren. Jetzt bleiben sie bestehen, und
  nur der Unterschied wird gebucht.
- Ein Storno über das Statusfeld buchte die Ware nicht zurück. Wurde ein Storno
  aufgehoben, wurde sie nicht wieder abgezogen. Beim Austausch von Positionen
  änderte sich der Bestand nicht.

**Warenkorb und Bestellung**

- Es ließen sich mehr Stück in den Warenkorb legen, als vorrätig waren.
- Bestellungen mit Endsumme 0 waren nicht möglich.
- Verfügbarkeitszeitraum und Höchstmenge werden beim Bestellen erneut geprüft.
- Gäste konnten die Rechnung ihrer eigenen Bestellung nicht herunterladen.

**Zahlung**

- Bei Stripe konnte der Betrag durch Rundung um einige Cent abweichen.
- Eine abgebrochene Zahlung ließ sich nicht fortsetzen. Auf der Bestellseite
  gibt es jetzt „Jetzt bezahlen“.
- Schloss ein Kunde nach dem Bezahlen den Browser, blieb die Bestellung offen.
  Der neue Befehl `order:check-payments` findet solche Zahlungen.
- Buchungen in den Finanzen entstanden doppelt oder fehlten bei
  Statuswechseln.

**Kunden und Datenschutz**

- Nach dem Löschen eines Kunden blieben Zahlungsdetails, Fotos,
  Kontaktnachrichten und E-Mail-Protokoll zurück. Der Datenexport war
  unvollständig.

**Sonstiges**

- Das Währungssymbol aus den Einstellungen wurde nicht verwendet.
- Rechnungen nutzten das Datumsformat dessen, der sie auslöste. Lange
  Versandnamen liefen in die Beträge.

## Datenbank und Ladezeit

- Neue Indizes für Bestellungen, Buchungen, Lagerprotokoll, E-Mail-Protokoll,
  Kontaktnachrichten und Anmeldeversuche.
- Übersetzungen, Varianten, Optionen und Versandstaffeln werden gesammelt
  geladen statt einzeln je Artikel.
- Der Warenkorb wird je Seitenaufruf nur noch einmal berechnet.

Die Ladezeit wurde nicht unter Last gemessen.

## E-Mails

**Gefundene Fehler**

- Französische Vorlagen fehlten; diese Kunden bekamen englische E-Mails.
- Artikeltabelle und Bankdaten standen in der Sprache des Mitarbeiters statt in
  der des Kunden. Meldungen an den Shop kamen in der Sprache des Kunden.
- Eine Textversion fehlte.
- Absender war `shop@example.com`, solange er nicht in einer Datei gesetzt war.
- Lange Zeilen konnten unterwegs umgebrochen werden.
- Erinnerungen gingen auch an stornierte Bestellungen und galten als
  verschickt, obwohl der Versand fehlgeschlagen war.
- Die Löschwarnung behauptete, der Bestellverlauf werde mitgelöscht. Er bleibt
  ohne persönliche Daten erhalten.

**Test mit Mailpit**

Der Test startet einen eigenen Mailpit und bedient den Shop wie ein Besucher.
Echte Empfänger und die SMTP-Einstellungen waren nicht beteiligt.

| Vorgang | Geprüft |
|---|---|
| Registrierung | Anrede, Link zum Konto, Sonderzeichen im Namen |
| Passwort zurücksetzen | Link in beiden Versionen, funktioniert genau einmal |
| Bestellbestätigung | Artikel, Summe, Bankdaten, Rechnung unbeschädigt im Anhang; auf Deutsch und Französisch |
| Versandmeldung | Status in der Sprache des Kunden, Notizen |
| Rechnung erneut senden | PDF im Anhang |
| Zahlungserinnerung | Sprache, Empfänger |
| Widerruf und Reklamation | Eingang, Meldung an den Shop, Entscheidung |
| Kontaktformular | Umlaute, €, Emoji, keine eingeschleusten Empfänger, Schutz vor Bots |
| Alle 16 Vorlagen in 3 Sprachen | keine offenen Platzhalter, eigener Betreff je Sprache |
| Mailserver nicht erreichbar | Registrierung, Bestellung und Kontaktnachricht gelingen trotzdem; Fehler steht im Protokoll und auf der Übersicht |

Bei jeder E-Mail wurden außerdem Absender, Betreff, Zeichensatz, Textversion
und Links geprüft. Mailpit bewertet die Darstellung mit 84 % voll unterstützt
und 13 % teilweise unterstützt; der Rest sind vor allem Verzierungen.

## Verbleibende Risiken

1. **Echte Zahlungen sind ungetestet.** PayPal und Stripe wurden durch einen
   lokalen Ersatz nachgestellt. Vor dem Einsatz mit deren Testzugängen prüfen.
2. **Keine automatische Rückmeldung (Webhook)** von PayPal und Stripe.
   Stattdessen muss `order:check-payments` regelmäßig laufen.
3. **Versandkosten enthalten keine Mehrwertsteuer.** So war es bisher, und so
   ist es geblieben. Ob das für einen Shop richtig ist, sollte eine
   Steuerberatung klären.
4. **Texte von Seiten dürfen HTML enthalten.** Wer Seiten bearbeiten darf, kann
   also auch Skripte einbauen.
5. **Die Inhaltsrichtlinie (CSP) erlaubt eingebettete Skripte**, weil die
   Seiten sie nutzen.
6. **Der Kopfzeile `X-Forwarded-Proto` wird vertraut.** Hinter einem Proxy muss
   dieser sie selbst setzen.
7. **Die Schutzregeln in `.htaccess` gelten nur für Apache.** Für nginx müssen
   sie übertragen werden.
8. **SMTP mit Anmeldung ist nicht eingebaut.** Die E-Mails gehen über den
   Mailversand des Servers.
9. **JavaScript** wird von den Tests nicht ausgeführt.

## Aktualisieren von 3.12

Sicherung anlegen, Programmdateien ersetzen und `sql/upgrade-3.13.sql` einmal
ausführen, siehe [CHANGELOG](../CHANGELOG.md). Danach müssen sich alle neu
anmelden.
