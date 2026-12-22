# P2P-Steuerrechner

Wie viel einer Auszahlung ist zurückgezahltes Kapital und wie viel ist Ertrag? Der P2P-Steuerrechner liest die Excel-Exporte von **Modena Capital** und **FF Forest** ein und berechnet diese Aufteilung für jede Auszahlung. Aus den Ergebnissen erstellt er pro Plattform und Steuerjahr einen deutschsprachigen Bericht als Ergänzung zur Anlage KAP.

Die Anwendung läuft lokal mit PHP im Browser. Du kannst den Bericht als eigenständige HTML-Datei herunterladen oder über den Druckdialog als PDF speichern.

> [!IMPORTANT]
> Der Rechner bildet die [alternative Berechnung für P2P-Kredite](https://passives-einkommen-mit-p2p.de/alternative-besteuerung-von-p2p-krediten/) als Modell ab. Er setzt den Zufluss anteilig bei der Auszahlung auf das Girokonto an. Ob das im Einzelfall zutrifft, hängt davon ab, wann du wirtschaftlich über die Erträge verfügen kannst. Bereits eine Gutschrift kann dafür ausreichen. Das Projekt bietet keine Steuerberatung und garantiert keine Anerkennung durch das Finanzamt. Siehe [§ 11 EStG](https://www.gesetze-im-internet.de/estg/__11.html) und [BFH, Urteil vom 12.07.2022, VIII R 18/19](https://www.bundesfinanzhof.de/de/entscheidung/entscheidungen-online/detail/STRE202250213/).

## Schnellstart

Lade das Repository über **Code → Download ZIP** herunter und entpacke es oder klone es mit Git. Du brauchst weder Composer noch eine Datenbank.

### Windows mit XAMPP

Wenn PHP unter `C:\xampp\php\php.exe` installiert ist, starte [Start.cmd](Start.cmd) per Doppelklick. Das Skript startet den lokalen PHP-Server und öffnet [http://127.0.0.1:8139/](http://127.0.0.1:8139/). Apache und MySQL können ausgeschaltet bleiben. Zum Beenden schließt du das Konsolenfenster.

### Windows, macOS oder Linux mit PHP im Terminal

Öffne ein Terminal im Projektordner. Die Anwendung wurde mit PHP 8.2 und 8.4 getestet. Prüfe mit `php -m`, ob `bcmath`, `ctype`, `Phar`, `SimpleXML` und `zlib` verfügbar sind.

```sh
php -S 127.0.0.1:8139 index.php
```

Öffne [http://127.0.0.1:8139/](http://127.0.0.1:8139/) im Browser. Mit `Strg+C` beendest du den Server.

## Vom Kontoauszug zum Bericht

1. Exportiere alle Buchungen einer Plattform **seit Kontoeröffnung** in einer unveränderten XLSX-Datei in Euro. Für den Jahresbericht muss der Zeitraum bis zum Ende des Steuerjahres abgedeckt sein.
2. Wähle die Plattform und die passende Datei aus. Bleibt das Steuerjahr leer, verwendet der Rechner das Jahr der letzten Buchung.
3. Trage bei Bedarf deinen Namen und deine Steuernummer ein. Beide Angaben erscheinen im Bericht. Wähle, wie Boni und taggleiche Buchungen behandelt werden sollen.
4. Klicke auf **Bericht berechnen**. Gleiche die Auszahlungen mit den Bankeingängen ab, besonders rund um den Jahreswechsel. Der Rechner verwendet das Buchungsdatum der Plattform.
5. Wähle **HTML herunterladen** oder **Anlage drucken / als PDF speichern**. Für ein PDF wähle im Druckdialog A4 und deaktiviere die Kopf- und Fußzeilen des Browsers.

Der Bericht enthält die Berechnung je Auszahlung, die Entwicklung des Bestands, die Zeilennummern im Export und die SHA-256-Prüfsumme der Quelldatei. Optional kannst du das vollständige Buchungsjournal einschließlich der Vorjahre anhängen.

**Die persönliche Steuerschätzung ist nur in der Browseransicht sichtbar.** Sie berücksichtigt den eingegebenen Rest des Sparer-Pauschbetrags, den Solidaritätszuschlag und die gewählte Kirchensteuer. Bei mehreren Plattformen darf derselbe Pauschbetrag in der eigenen Gesamtrechnung nur einmal angesetzt werden. Quellensteuern, Verlustverrechnung und Günstigerprüfung sind nicht abgebildet.

## Unterstützte Exporte

| Plattform | XLSX-Export | Tabellenblatt | Erwartete Spalten in dieser Reihenfolge |
| --- | --- | --- | --- |
| Modena Capital | Cash Flow Statement | `Transactions` | `Transaction type`, `Date`, `Amount` |
| FF Forest | FFForest_transactions | `All Transactions` | `Transaction ID`, `Currency`, `Amount`, `Type`, `Timestamp` |

- **Modena Capital** liefert Tagesdaten ohne Uhrzeit. Standardmäßig berücksichtigt der Rechner Gutschriften vor Auszahlungen desselben Tages. Die Reihenfolge lässt sich im Formular umkehren.
- **FF Forest** wird nach Zeitstempel und bei gleicher Uhrzeit nach Transaktions-ID sortiert. Investitionen und vorzeitige Rückzahlungen auf das Plattformkonto sind interne Umbuchungen. Rückbelastungen aus `early_exit_clawback` mindern den Ertragsbestand.
- **Boni** wie `Signup Bonus` und `cashback` erhöhen standardmäßig den Ertragsbestand. Bei separatem Ausweis werden sie für die Aufteilung wie Kapital fortgeführt.

Der Import erwartet ein einzelnes Tabellenblatt und Beträge mit höchstens vier Nachkommastellen. Bei unbekannten Buchungsarten, unpassenden Spalten oder doppelten Transaktions-IDs bricht er mit einer Fehlermeldung ab.

## So funktioniert die Berechnung

Vor jeder Auszahlung ermittelt der Rechner den Anteil der bisher angesammelten Erträge am gesamten Plattformbestand.

```text
Gesamtbestand      = Kapitalbestand + Ertragsbestand
Ertragsanteil      = Auszahlung × Ertragsbestand ÷ Gesamtbestand
Kapitalrückzahlung = Auszahlung − Ertragsanteil
```

**Fiktives Beispiel** mit 1.000 € Einzahlung, 100 € Zinsgutschriften und 220 € Auszahlung auf das Girokonto

| Position | Vor der Auszahlung | Ausgezahlt | Verbleibend |
| --- | ---: | ---: | ---: |
| Kapital | 1.000,00 € | 200,00 € | 800,00 € |
| Erträge | 100,00 € | 20,00 € | 80,00 € |
| **Gesamt** | **1.100,00 €** | **220,00 €** | **880,00 €** |

Der Ertragsanteil beträgt **220 € × 100 € ÷ 1.100 € = 20 €**. Für die nächste Auszahlung rechnet das Programm mit den verbleibenden 800 € Kapital und 80 € Erträgen weiter. Die Quote bleibt während der Rechnung ungerundet. Erst der Ertragsanteil jeder Auszahlung wird auf vier Nachkommastellen gerundet.

> [!WARNING]
> **Wechsel der Berechnungsmethode**
>
> Der Rechner beginnt bei null und wendet die gewählte Berechnung auf die gesamte Historie an. Das Steuerjahr bestimmt den Berichtszeitraum. Bereits in Vorjahren bei Gutschrift erklärte Zinsen werden nicht automatisch herausgerechnet. Ein abweichender Anfangsbestand lässt sich derzeit nicht eingeben. Prüfe vor der Verwendung des Berichts, ob Erträge doppelt erfasst würden.

## Datenschutz

Bei lokalem Betrieb verarbeitet der PHP-Server die hochgeladene Datei auf deinem Rechner. Die Anwendung legt keine Datenbank an und speichert keine dauerhafte Kopie des Uploads. Die heruntergeladenen Berichte enthalten sensible Finanzdaten sowie gegebenenfalls Name und Steuernummer.

- Betreibe den Rechner lokal und verwende nur vertrauenswürdige Exporte.
- Bewahre Kontoauszüge und Berichte außerhalb des Repositorys auf.
- Teile in öffentlichen Issues oder Pull Requests nur nachgestellte Buchungen mit fiktiven Beträgen und IDs.

## Tests und Mitarbeit

Die integrierten Tests laufen ohne private Kontoauszüge im Projektordner.

```sh
php test.php
```

Für zusätzliche Kontrollrechnungen kannst du zwei lokale Originalexporte übergeben. Die Reihenfolge ist Modena, dann FF Forest.

```sh
php test.php "pfad/zu/modena.xlsx" "pfad/zu/ffforest.xlsx"
```

Für eine neue Plattform sind vor allem das Exportformat und die Bedeutung der Buchungsarten wichtig. Beschreibe in einem Issue die Spalten, das Datumsformat und je eine fiktive Zeile pro Buchungsart. Gib an, welche Buchungen tatsächlich Geld auf das Girokonto übertragen.

| Datei | Aufgabe |
| --- | --- |
| [platforms.php](platforms.php) | XLSX-Import, Prüfung und Zuordnung der Buchungsarten |
| [calculator.php](calculator.php) | Bestandsfortschreibung, Ertragsanteile und Steuerschätzung |
| [index.php](index.php) | Formular, Dateiupload und Browseransicht |
| [report.php](report.php) und [report.css](report.css) | Gemeinsame Berichtsvorlage und Druckformat |
| [test.php](test.php) | Tests für Berechnung und Import |

## Lizenz

Das Projekt steht unter der [GNU General Public License Version 3](LICENSE).
