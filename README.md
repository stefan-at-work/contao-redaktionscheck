# Contao Redaktionscheck

Der Redaktionscheck findet Barrierefreiheitsfehler, die beim Pflegen von Inhalten entstehen: Bilder ohne Alternativtext, Links namens „hier“, Tabellen ohne Kopfzeile, PDFs ohne Struktur. Er zeigt sie im Contao-Backend an, sortiert nach Seite und mit einem Direktlink zur Bearbeitung. Grundlage ist die WCAG 2.2.

![Dashboard des Redaktionschecks im Dunkelmodus: Anzahl der Fehler, häufigste Funde und Messung der fertigen Seiten](docs/images/dashboard.png)

*Alle Bilder zeigen Beispieldaten.*

- **Für die Redaktion:** Jeder Fund erklärt, was zu tun ist. Nach dem Speichern geht es zurück in die gefilterte Liste.
- **Nur die eigenen Inhalte:** Redakteure sehen nur Funde auf Seiten und in Bereichen, die ihnen zugewiesen sind. Das folgt den [Benutzerrechten von Contao](#wer-welche-funde-sieht).
- **Für die Theme-Betreuung:** Farbkontraste und Schriftgrößen werden an den fertigen Seiten gemessen, in Desktop-Breite und mobil.
- **Ohne fremde Dienste:** Prüfung, Messung und Texterkennung laufen auf dem eigenen Server und im eigenen Browser.

Der Redaktionscheck ist kostenlos und Open Source.

## Installation

Der Redaktionscheck läuft mit diesen Versionen. Ältere Stände haben bekannte Sicherheitslücken.

| Contao | ab Version | PHP |
| --- | --- | --- |
| 5.3 LTS | 5.3.56 | ab 8.2 |
| 5.7 LTS | 5.7.19 | ab 8.3 |
| 6 | 6.0.9 | ab 8.4 |

Unter Contao 5.3 entfallen zwei Prüfungen, weil es die Felder dafür dort noch nicht gibt: Titel eingebetteter Videos und Autocomplete-Angaben in Formularen.

**Contao Manager:** Nach `stefan-at-work/contao-redaktionscheck` suchen, installieren und danach die Datenbank aktualisieren.

**Composer:**

```bash
composer require stefan-at-work/contao-redaktionscheck
vendor/bin/contao-console contao:migrate
```

## Benutzung

Das Dashboard steht im Backend unter **Inhalte → Redaktionscheck**. „Jetzt prüfen“ durchsucht alle Inhalte. Jeder Fund hat einen Direktlink zur Bearbeitung.

![Funde einer Seite mit Erklärung, WCAG-Kriterium und Schaltflächen zum Bearbeiten und Bestätigen](docs/images/funde.png)

- Nach dem Bearbeiten führen „Speichern und schließen“ und „Zurück zum Redaktionscheck“ wieder zur selben gefilterten Liste. Bearbeitete Funde sind bis zur nächsten Prüfung gekennzeichnet.
- Verdachtsfälle lassen sich als geprüft bestätigen, Bilder ohne Alternativtext als dekorativ. Ändert sich der betroffene Inhalt, ist der Fund wieder offen.
- Bilder mit dem Alternativtext `{{empty}}` gelten als bewusst dekorativ.

Die Prüfung läuft auch auf der Kommandozeile, zum Beispiel per Cronjob:

```bash
vendor/bin/contao-console redaktionscheck:scan
```

## Wer welche Funde sieht

Der Redaktionscheck richtet sich nach den Benutzerrechten von Contao. Redakteure sehen in der Liste und in den Zahlen im Überblick nur Funde, die sie selbst beheben dürfen. Administratoren sehen alles.

Eingestellt wird das in der Benutzergruppe oder beim Benutzer. Zuerst dort unter „Backend-Module“ den **Redaktionscheck** freigeben. Was darin erscheint, hängt von diesen Rechten ab:

| Funde in | Nötige Rechte |
| --- | --- |
| Artikeln | Backend-Modul „Artikel“, die Seite in den „Pagemounts“ und das Zugriffsrecht „Artikel bearbeiten“ der Seite |
| Seiteneinstellungen | Backend-Modul „Seiten“, die Seite in den „Pagemounts“ und das Zugriffsrecht „Seite bearbeiten“ |
| Nachrichten | Backend-Modul „Nachrichten“ und das Archiv in „Erlaubte Archive“ |
| Terminen | Backend-Modul „Events“ und der Kalender in „Erlaubte Kalender“ |
| FAQ | Backend-Modul „FAQ“ und die Kategorie in „Erlaubte FAQ-Kategorien“ |
| Formularen | Backend-Modul „Formulare“ und das Formular in „Erlaubte Formulare“ |
| Gestaltung der fertigen Seiten | Backend-Modul „Themes“ |

Die Zugriffsrechte einer Seite stehen in der Seitenstruktur unter „Zugriffsrechte zuweisen“ und gelten auch für ihre Unterseiten. Funde, die etwas über den Inhalt einer Datei verraten, etwa bei PDFs oder bei Text in Bildern, erscheinen nur, wenn die Datei in den „Filemounts“ liegt. Bei doppelten Seitentiteln werden nur Seiten genannt, die in den „Pagemounts“ liegen. Die Schaltfläche „Datei bearbeiten“ erscheint nur, wenn der Ordner in den „Filemounts“ liegt und das Bearbeiten von Dateien erlaubt ist.

„Jetzt prüfen“ durchsucht immer die ganze Website, auch wenn ein Redakteur es auslöst. Angezeigt werden ihm trotzdem nur die eigenen Funde.

## Was geprüft wird

Geprüft werden Fehler, die bei der Pflege der Inhalte entstehen, nicht Fehler in Templates oder im Programmcode. Durchsucht werden Artikel, Nachrichten, Termine, FAQ und Formulare sowie die dort verlinkten PDF-Dateien.

**Fehler** sind aus den Daten eindeutig erkennbar:

- Bild ohne Alternativtext
- verlinktes Bild ohne Alternativtext
- Link ohne Text
- leere Überschrift
- Tabelle ohne Kopfzeile
- Formularfeld ohne Beschriftung (ein Platzhalter zählt nicht)
- PDF ohne Struktur, ohne brauchbaren Titel oder ohne Sprache

**Zu prüfen** sind Verdachtsfälle, die ein Mensch beurteilen muss:

- übersprungene Überschriftenebene, mehrere h1, fetter Text statt Überschrift
- nichtssagender Linktext, Webadresse als Linktext, gleicher Linktext mit verschiedenen Zielen
- wenig hilfreicher Alternativtext
- Bild in einem Element einer anderen Erweiterung ohne Alternativtext
- von Hand getippte Aufzählung
- Video ohne Untertitel oder Titel, Autoplay mit Ton, automatisch wechselnder Slider
- gleicher Seitentitel auf mehreren Seiten
- Auswahl im Formular ohne gemeinsame Beschriftung, persönliche Angabe ohne Autovervollständigung
- zu geringer Kontrast oder sehr kleine Schrift, wenn Farbe oder Größe im Text selbst festgelegt sind
- PDF, das sich nicht auslesen lässt
- Bild, das Text enthält (siehe [Text in Bildern](#text-in-bildern))

Farben und Schriftgrößen aus dem CSS werden getrennt davon [an den fertigen Seiten gemessen](#gestaltung-der-fertigen-seiten). Nicht geprüft werden eigene Felder anderer Erweiterungen, die keine Schnittstelle zum Redaktionscheck haben (siehe [Eigene Inhaltselemente](#eigene-inhaltselemente)). Je Inhaltselement und Prüfung erscheinen höchstens 100 Funde auf einmal, weitere nach der nächsten Prüfung. Auch ohne Funde kann eine Website gegen WCAG 2.2 verstoßen.

### PDF-Dateien

Geprüft werden PDFs aus den Elementen „Download“ und „Downloads“, aus Anlagen und aus Links auf Dateien in der Dateiverwaltung. Dateien, die über einen symbolischen Link außerhalb des Upload-Verzeichnisses liegen, werden nicht geöffnet. Gelesen werden nur die Dokumenteigenschaften, nicht der Inhalt. Ob die Struktur sinnvoll ist, muss ein Mensch oder ein Programm wie PAC beurteilen.

### Farben

Hat ein Text eine eigene Farbe, aber keinen eigenen Hintergrund, rechnet die Prüfung mit der Hintergrundfarbe der Website (`background_color`). Farben, die sich davon fast nicht unterscheiden, werden nicht gemeldet, weil der Text dann sicher auf einer anderen Fläche steht.

### Text in Bildern

Nach „Jetzt prüfen“ untersucht das Dashboard neue Bilder automatisch mit einer Texterkennung. Sie läuft im Browser, kein Bild wird an einen fremden Dienst gesendet. Das Ergebnis bleibt gespeichert, bis sich die Datei ändert. Beim ersten Mal kann das je nach Zahl der Bilder einige Minuten dauern. Wer abbricht, macht später mit „Bilder untersuchen“ weiter.

Gemeldet werden Bilder ab etwa drei erkannten Wörtern, damit nicht jedes Logo in der Liste steht. SVG-Dateien werden nicht untersucht. Schreibschrift und Text auf unruhigen Fotos erkennt die Prüfung nicht immer. Redakteure untersuchen nur Bilder aus Ordnern, auf die sie Zugriff haben.

### Gestaltung der fertigen Seiten

„Seiten messen“ öffnet die öffentlichen Seiten unsichtbar im Browser und misst Farbkontraste und Schriftgrößen in Desktop-Breite (1280 Pixel) und mobil (390 Pixel). Den Bereich sieht nur, wer das Recht für das Modul „Themes“ hat.

![Messung der fertigen Seiten: Kontrastwerte mit Farben, zu kleine Schrift und die betroffenen Seiten](docs/images/gestaltung.png)

- Gemessen werden höchstens `max_measured_pages` Seiten aus allen Layouts und je ein Beitrag aus jedem Nachrichtenarchiv, Kalender und jeder FAQ-Kategorie. Geschützte Seiten sind nicht dabei, und die Seiten werden so geladen, wie sie ein Besucher ohne Anmeldung sieht.
- Bis zu vier Seiten werden gleichzeitig geladen, ein Balken zeigt den Fortschritt. Das Fenster muss dabei geöffnet bleiben.
- Backend und Website müssen unter derselben Domain laufen.
- Die Seiten sind beim Messen vom Backend getrennt, ihre Skripte haben dort keinen Zugriff. Inhalte, die ein Skript erst mit Cookies, gespeicherten Daten oder eigenen Anfragen an den Server anzeigt, fehlen deshalb in der Messung.
- Schickt der Server den Header `Cross-Origin-Embedder-Policy: require-corp`, fehlen beim Messen die Bilder der Seiten. Kontraste und Schriftgrößen werden trotzdem gemessen.
- Bei Text auf Bildern oder Verläufen lässt sich der Kontrast nicht sicher berechnen. Solche Stellen werden nur gezählt.
- Statistik-Skripte der Website können die geöffneten Seiten als Besuche zählen.

## Konfiguration

```yaml
# config/config.yaml
redaktionscheck:
    # Weitere Linktexte, die als nichtssagend gelten
    vague_link_texts: ['zur Seite']
    # Längere Alternativtexte werden zur Prüfung gemeldet
    max_alt_length: 150
    # Hintergrundfarbe der Website, für den Kontrast farbiger Texte
    background_color: '#ffffff'
    # Kleinere Schrift wird zur Prüfung gemeldet, in Pixeln
    min_font_size: 12
    # So viele fertige Seiten werden höchstens gemessen (1 bis 200)
    max_measured_pages: 50
```

## Eigene Prüfungen

Ein Service, der `StefanAtWork\RedaktionscheckBundle\Check\CheckInterface` implementiert, wird automatisch ausgeführt. Titel und Hilfetext kommen aus der Übersetzungsdomain `redaktionscheck` (`check.<id>.title` und `check.<id>.help`).

## Eigene Inhaltselemente

Speichert eine Erweiterung Inhalte in eigenen Feldern, macht ein Service sie für alle Prüfungen lesbar. Er implementiert `StefanAtWork\RedaktionscheckBundle\Element\ElementReaderInterface` und wird bei aktivem `autoconfigure` automatisch gefunden:

```php
final class TeaserReader implements ElementReaderInterface
{
    public function getColumns(): array
    {
        return ['teaser_text', 'teaser_image', 'teaser_alt'];
    }

    public function supports(string $type): bool
    {
        return 'teaser' === $type;
    }

    public function read(array $row, ElementContent $content): void
    {
        $content->addImages($row['teaser_image'], (string) $row['teaser_alt']);
        $content->addHtml((string) $row['teaser_text']);
    }
}
```

`ElementContent` kennt außerdem `addHeading()`, `addLink()`, `addDownloads()` und `setLabel()`. Wie ein Bild auf der Seite erscheint, entscheidet das Template der Erweiterung. Fehlende Alternativtexte gelten hier deshalb als Verdachtsfall und nicht als Fehler.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## Lizenz

[LGPL-3.0-or-later](LICENSE)

Mitgeliefert werden diese Bibliotheken, unverändert aus den npm-Paketen (bis auf den entfernten Verweis auf die Source-Map):

| Bibliothek | Version | Lizenz | Ordner |
| --- | --- | --- | --- |
| [axe-core](https://www.npmjs.com/package/axe-core) | 4.14.1 | MPL-2.0 | `public/axe` |
| [tesseract.js](https://www.npmjs.com/package/tesseract.js) | 7.0.0 | Apache-2.0 | `public/ocr` |
| [tesseract.js-core](https://www.npmjs.com/package/tesseract.js-core) (`simd-lstm`) | 7.0.0 | Apache-2.0 | `public/ocr` |
| [@tesseract.js-data/deu](https://www.npmjs.com/package/@tesseract.js-data/deu) (`4.0.0_best_int`) | 1.0.0 | Apache-2.0 | `public/ocr` |
