# Grenzen: Seiten aus Elementor

Was «Put this state live» und die Übernahme durch die KI von Seiten aus dem kostenlosen Elementor nicht mitnehmen, und
warum. Der Code dazu steht an einer Stelle: `AB_MCP_Sync_Elementor` (`class-sync-elementor.php`), gefragt von
`AB_MCP_Sync_Builder_Lock::locked()`. Geprüft werden nur die gespeicherten Zeilen einer Seite, nie Elementor selbst; so
lesen Kopie, Live-Website und ein späteres «Undo» dieselbe Seite gleich. Ihr eigenes Elementor fragen beide Websites nur für
den Vergleich («Beide Websites vergleichen»), die Live-Website noch einmal vor dem Schreiben (`site`, `text`). Die Namen sind
aus Elementor 4.4.4 abgeschrieben.

**Grundsatz:** geschlossene Listen. Was auf keiner steht, hält die Seite auf der Kopie. Eine Seite, die auf der
Live-Website falsch aussähe, ist schlimmer als eine, die liegen bleibt. Die übrigen Änderungen gehen trotzdem live.

Der Grund steht im `at` der Sperre `post:builder`, nach `builder:elementor:`. Genannt wird der erste, der zutrifft.

| `at` | Die Seite bleibt, weil |
|---|---|
| `type:<Name>` | ein Element auf keiner Liste steht: Shortcode, Seitenleiste, `read-more`, WordPress-Widgets (`wp-widget-…`), Formulare, Vorlagen, globale Elemente, Komponenten und jedes Element einer Erweiterung. Ihr Inhalt hängt an etwas, das nur eine der beiden Websites hat |
| `part:<Name>` | ein Element einen unbekannten Schlüssel trägt, etwa `templateID` (Verweis auf eine Vorlage) |
| `name` | ein Name in den Einstellungen andere Zeichen als Buchstaben, Ziffern, `_`, `-` und `$` hat. Elementor schreibt keine solchen; schreibt eine Erweiterung Einstellungen mit Leerschlag, Punkt oder Umlaut im Namen in ein Element von Elementor, bleibt die ganze Seite liegen, auch wenn der Wert harmlos ist. Der Name selbst wird nicht genannt, er könnte ein Zugang sein |
| `dynamic` | ein Wert erst beim Anzeigen entsteht (`__dynamic__`), auch in einem Listeneintrag oder in den Einstellungen der Seite |
| `custom_css` | eigenes CSS am Element, in seinem Stil oder an der Seite steht (Elementor Pro) |
| `html` | das Widget für HTML ein Tag enthält, das nicht auf der Liste des Kerns steht: Skript, Rahmen, Formular, `style`, `svg` |
| `frame` | ein Text einen eingebetteten Rahmen enthält (`<iframe>`), gleich in welchem Element |
| `address` | eine Adresse ein Skript startet oder selbst ein Dokument ist (`javascript:`, `vbscript:`, `data:`), gelesen wie im Browser: Gross- und Kleinschreibung, Leerraum davor und Umbrüche mitten im Wort zählen nicht. Auch ein Bild, das als `data:` im Bildfeld steht, bleibt |
| `unread:<Sperre>` | die allgemeine Prüfung (`AB_MCP_Sync_Credentials`, `AB_MCP_Sync_Net`) im Baum oder in den Einstellungen etwas nicht nimmt: ein Skript, ein `on…`-Attribut, `javascript:` in einem Link (`script`), ein Tag oder Attribut auf keiner Liste (`html_outside_kses`), etwas, das nicht bis ans Ende zu lesen ist (`unreadable_value`). Diese Sperre steht zuerst, damit der Klick die Seite liegen lässt und weitergeht; die der Prüfung stehen dahinter. Zugangsdaten behalten ihre eigene Sperre |
| `json` | der Baum, neu als JSON geschrieben, nicht genau derselbe wäre: die Zahl `1.0`, ein Schlüssel, der zweimal steht. Elementor schreibt beides nicht. Gefragt wird schon vor dem Klick |
| `value:<Typ>` | ein Wert von Elementor 4 (`$$type`) auf keiner Liste steht: dynamische Werte, Komponenten, Variablen der Website (`global-…-variable`), Abfragen (`query-array`, `query-filter`), `unknown`; bei einem bisherigen Element jeder solche Wert |
| `classes` | ein Element von Elementor 4 eine Klasse der ganzen Website trägt (`g-…`) |
| `attributes` | ein Link oder ein Element eigene Attribute hat (bei einem Link unter «Custom Attributes»). Die Namen der Attribute schreibt dort die Person selbst, und die allgemeine Prüfung liest sie nicht als Attribute |
| `tag` | ein Regler für den HTML-Tag (`html_tag`, `header_size`, `title_size`, `title_tag`, `title_html_tag`, bei Elementor 4 `tag`) einen Wert hat, den Elementor dort nicht anbietet |
| `interactions` | ein Element von Elementor 4 Interaktionen hat |
| `pro` | die Seite mit Elementor Pro gespeichert wurde (`_elementor_pro_version`) |
| `kind:<Art>` | das Dokument weder Seite noch Beitrag ist |
| `field:<Name>` | ein Feld `_elementor_…` steht, das hier niemand kennt |
| `rows:<Feld>` | ein Feld, das die Anzeige bestimmt, mehrfach gespeichert ist. Elementor liest die erste Zeile, übernommen würden alle |
| `size` | der Baum grösser ist als 300 000 Bytes. Gezählt wird jede Adresse mit 40 Bytes und keine Zahl, damit Kopie und Live gleich zählen. So viel liest ein Klick in rund fünf Sekunden, alle neun Lesungen zusammen (gemessen auf einem MacBook mit M3, die Seite auf Live war vorher klein; ist auch sie so gross, wird sie dort mehrmals gelesen, nicht gemessen). Gewöhnliche Seiten haben einen Bruchteil davon; wer die Grenze erreicht, kann die Seite in zwei teilen |
| `data`, `settings`, `mode` | Baum, Einstellungen oder Bearbeitungsmodus nicht so gespeichert sind, wie Elementor sie schreibt (etwa eine Liste unter `id` oder `isInner` eines Elements), oder der Baum tiefer als 64 Ebenen reicht |
| `empty` | der Baum leer ist und auch in `post_content` nichts steht |
| `kept:<Feld>` | auf der Live-Website ein Feld stehen bliebe, das die alte Seite weiter zeigt (nächster Abschnitt) |
| `site`, `site:<Name>` | Elementor auf der Live-Website nicht läuft oder ein Element der Seite dort nicht kennt (ausgeschaltet, anderer Umfang). Sperre `post:builder_inactive`, `post:builder_off` oder `post:builder_missing`. Gefragt vor dem ersten Schreiben, auch wenn nur der Titel sich ändert |
| `text` | Elementor auf der Live-Website den Textabzug der Seite nicht herstellen kann (es bricht ab, oder ein Filter dort ändert ihn bei jedem Speichern). Sperre `post:builder_text`. Erst im Schreibschritt bekannt, an der Seite geschrieben ist dann noch nichts; der Klick lässt sie liegen und geht weiter |

## Beide Websites vergleichen

Vor der Frage an die Person vergleicht die Live-Website, wie Elementor auf beiden läuft (`here()`, `apart()`). Für jede
geänderte oder neue Seite, die ihren Baum zeigt, gilt der erste Grund, der zutrifft; je Lage steht ein Satz.

| Sperre | Die Seite bleibt, weil | Satz |
|---|---|---|
| `post:builder_right` | das Konto auf Live kein ungefiltertes HTML speichern darf; auch wenn nur der Titel sich ändert | der allgemeine |
| `post:builder_inactive` | Elementor auf Live nicht läuft | eigener |
| `post:builder_missing` | Live ein Element der Seite nicht hat und die ältere Fassung | eigener |
| `post:builder_site` | die Fassungen nicht genau gleich sind, oder Elementor auf der Kopie nicht läuft | B |
| `post:builder_design` | die Einstellungen verschieden sind oder ein Element der Seite auf der Kopie fehlt oder ausgeschaltet ist; auch, wenn das Paket nichts davon sagt | A |
| `post:builder_off` | ein Element der Seite nur auf Live ausgeschaltet ist | eigener |

- **Einstellungen** (`design()`): das aktive Website-Kit samt Farben, Schriften und Abständen, ohne Name, Beschreibung,
  Logo und Symbol der Website; ob Google-Schriften laden; die zwei Schalter für Farben und Schriften des Themes; die
  Standardstile und die globalen Variablen von Elementor 4 (ohne Zeitpunkte, Zähler und Reihenfolge). Die Adressen beider
  Websites zählen gleich, eine Datei zählt nach ihrer Adresse, nicht nach ihrer Nummer. Verglichen wird nur ein Abdruck
  (SHA-256). Die übrigen Schalter von Elementor (etwa «Optimized Markup», die Art der CSS-Ausgabe) vergleicht niemand.
- **Was beim Speichern der Website-Einstellungen von selbst dazukommt, zählt nicht:** Wer sie zum ersten Mal speichert,
  und sei es nur das Logo, speichert auch Farben, Schriften und zwei weitere Werte in ihrer Vorgabe. Ein Wert, der gleich
  der Vorgabe seines Reglers ist, zählt darum wie keiner; die Vorgabe sagt Elementor selbst (`preset()`). Kennt es den
  Regler nicht, zählt der gespeicherte Wert. `viewport_md` und `viewport_lg` leitet Elementor jedes Mal aus den
  Umbruchpunkten ab; es zählen nur diese.
- Eine globale Farbe oder Schrift zählt nach ihrer `_id`, wie die Seiten sie nennen: Umbenennen und Umsortieren ändert
  nichts, auch nicht der Titel in einer andern Sprache. Der Name einer Variablen von Elementor 4 zählt, weil eigenes CSS ihn
  nennen kann.
- Ein Bild in einem Standardstil von Elementor 4 steht dort mit seiner Nummer. Dieselbe Nummer kann auf Live ein anderes
  Bild sein (dann geht die Seite und sieht dort anders aus), und dasselbe Bild kann eine andere Nummer haben (dann bleibt
  sie mit Satz A).
- Eine globale Farbe auf der Kopie geändert heisst: Keine geänderte Seite aus Elementor geht mit, bis beide Kits gleich sind.
- Fassung und Kit gehören nicht zur Prüfsumme einer Seite. Sind beide Websites angeglichen, geht sie mit dem nächsten
  Klick, ohne dass jemand sie noch einmal speichert.
- Eine Seite, die auf der Kopie zum Block-Editor zurückging, braucht den Vergleich nicht.
- Der Bericht hält fest, was beim Holen galt. Ändert sich Elementor auf Live danach, fragt der Klick vor dem Schreiben nur
  noch, ob es läuft und die Elemente kennt.
- **Ausnahme, befristet** (Steuerung, 24.12.2026, wie bei `series`): Das Feld `builders` im Paket und die Elementnamen an den
  Zeilen (`builder`) gehen immer mit, auch ohne Ankündigung der Live-Website, damit auch der Export der KI sie trägt. Eine
  Live-Website mit älterer Fassung von AlphaBridge lehnt das Paket ab. Vor dem ersten Release mit dem Abgleich fällt die
  Ausnahme.

## Leerer Baum und Rückkehr zum Block-Editor

- Ist der Baum leer (`_elementor_data` fehlt, `''` oder `[]`), zeigt Elementor `post_content`. Die Seite gilt dann als
  gewöhnliche Seite. Alle andern Zeilen der Tabelle gelten für sie trotzdem.
- Wer auf der Kopie zum Block-Editor zurückgeht, löscht damit den Bearbeitungsmodus; der alte Baum bleibt gespeichert.
  Live geht das nur, wenn der Modus auch dort weggeht. `AB_MCP_Sync_Post_Writer::keeping()` lässt ein Feld stehen,
  dessen Wegnahme nicht bewiesen ist (etwa weil die Seite auf der Live-Website inzwischen geändert wurde). Bliebe so
  der Modus stehen oder, bei einer Seite mit Modus, ein alter Baum oder alte Einstellungen, wird die Seite nicht
  geschrieben, auch nicht nach «Yes». Jedes andere Feld von Elementor, das stehen bliebe, wird mit dem Neuen zusammen
  beurteilt wie eine Seite der Kopie: `_elementor_pro_version` oder ein unbekanntes Feld hält sie mit seinem eigenen Grund.
- Der alte Baum einer solchen Seite bleibt gespeichert und geht mit. Er wird entpackt gelesen wie der einer Seite mit
  Bearbeitungsmodus, wenn dieselbe Tabelle (`judge()`) die Seite mit eingeschaltetem Modus durchliesse; auch bei jeder
  späteren Änderung ihres Inhalts. Sonst wird er gelesen, wie er gespeichert ist («Wie der Baum geprüft wird»): Ein
  zentrierter Absatz neben einem Element, das auf keiner Liste steht, hält die Seite auf der Kopie
  (`*:html_outside_kses`), obwohl den alten Baum niemand mehr sieht.
- Darf das Konto auf Live kein ungefiltertes HTML speichern (`unfiltered_html`), bleibt jede Seite liegen, an der ein Feld
  von Elementor zu schreiben oder wegzunehmen wäre. Der Rest des Klicks geht weiter.

## Was Elementor selbst herstellt

- **Erzeugte Felder** (`GENERATED`, dazu alles mit `_elementor_migrations_state` am Anfang) werden nie verglichen, gepackt
  oder geschrieben: CSS, gezeichnetes HTML, Titel und Vorschaubilder von Videos, Zähler. Jede Website hat ihre eigenen.
- **Der Textabzug in `post_content`:** Zeigt eine Seite ihren Baum (Modus an und Baum nicht leer), ist `post_content` nur ein
  Text, den Elementor daraus gemacht hat. Er bleibt im Vergleich und im Paket leer. Die Live-Website macht ihn aus dem
  umgeschriebenen Baum neu; der Abzug der Kopie geht nie live, auch nicht als Ersatz, denn die Lightbox einer Galerie
  trägt darin Nummer und Adresse der Kopie in Base64. Ist der Baum auf Live schon derselbe, bleibt der Abzug, wie er ist.
  Eine Änderung nur am Abzug, ohne Änderung am Baum, ist keine Änderung der Seite.
- **Zwischenspeicher:** Mit jedem Teil, den der Klick oder «Undo» an einer Seite schreibt, leert die Live-Website CSS,
  gezeichnetes HTML, Videotitel und die Stile von Elementor 4 dieser Seite, wenn sie vorher oder nachher eine von Elementor
  war oder ihr alter Baum im Block-Editor ein anderer wird; am Ende des Laufs noch einmal. So bleibt nichts Altes stehen,
  wenn der Klick mittendrin endet, auch wenn ein Plugin auf Live beim Speichern ein eigenes Feld schreibt und der Schritt
  deshalb nach der Zeile anhält. Das gilt auch, wenn Elementor inzwischen aus ist (dann ohne die Dateien von Elementor 4,
  die nur es selbst löscht). Der nächste Besucher bekommt sie neu.
- «Undo» leert sie dazu vor seinem ersten Teil, weil eine Anfrage genau zwischen dem Zurückschreiben und dem Leeren enden
  kann und dieser Schritt dann nicht wiederholt wird. Der Klick tut das nicht: Endet er im ersten Teil einer Seite zwischen
  Schreiben und Leeren, stehen die alten Zwischenspeicher bis zum «Undo» oder zum nächsten Speichern.
- Mit ihnen geht der Vermerk, dass der alte Baum auf die Werttypen dieser Fassung umgestellt ist
  (`_elementor_migrations_state…`): Sonst hielte Elementor 4 den neuen Baum für schon umgestellt.
- Den Textabzug macht Elementor, indem es jedes Element zeichnet, bevor die Seite gesichert und geschrieben wird. Dabei
  laufen die Filter der Plugins, ein Audio-Element fragt seinen Dienst, und an einem SVG-Bild ohne gespeicherte Zeichnung
  legt Elementor diese als Feld am Bild ab.
- Elementor 4 kann einen Baum beim ersten Besuch selbst umstellen und speichern. Dann gilt die Seite als seither geändert,
  und «Undo» nimmt sie nicht zurück.

## Reihenfolge und «Undo»

- Wird eine Seite des Block-Editors zu einer von Elementor, schreibt der Klick zuerst Einstellungen, Vorlagenart und Baum,
  solange der Modus noch aus ist, dann den Modus, zuletzt Titel, Textabzug und Vorlage. Verweigert ein Plugin den Baum,
  sieht der Besucher weiter den alten Inhalt. Umgekehrt kommt zuerst der wirkliche Inhalt, dann geht der Modus weg.
  «Undo» hält dieselbe Ordnung. Beim Wechsel von einem Baum zum nächsten bleibt es bei Zeile, dann Felder nach dem
  Alphabet: Wird dort ein Feld verweigert, können neuer Baum und alte Einstellungen nebeneinander stehen. Ebenso stehen
  neue Zeile und alter Baum nebeneinander, wenn auf dem Weg zum Block-Editor ein Plugin auf Live das Ausschalten des Modus
  verweigert; der Besucher sieht dann weiter den alten Baum unter dem neuen Titel.
- «Undo» nimmt Titel und übrige Zeile, Baum, Modus, Einstellungen, Vorlagenart und Seitenvorlage gemeinsam zurück oder gar
  nicht. Hat jemand seither eines davon geändert, bleibt alles, wie es jetzt ist; ebenso, wenn die Zeile nicht zurück kann,
  weil die Seite vorher für einen Tag geplant war, der vorbei ist, oder ein Menü sie von selbst aufnähme. Das fragt «Undo»
  vor dem ersten Teil. Scheitert erst beim Schreiben ein Teil, bleiben die übrigen stehen; die schon zurückgenommenen
  bleiben zurückgenommen. Andere Felder und Begriffe der Seite entscheidet «Undo» weiterhin je für sich.
- Dasselbe gilt für eine Seite im Block-Editor, deren alter Baum mit dem Klick ein anderer wurde. Hat sie seither jemand auf
  Live mit Elementor geöffnet (das schaltet den Modus ein), bleibt sie ganz, wie sie jetzt ist.
- Eine neue Seite kommt mit «Undo» in den Papierkorb, wie jede neue Seite.

## Nummern, Links und Adressen

- Eine Nummer wird an der Form der Daten erkannt: `id` neben `url` ist eine Datei der Mediathek, in Bild, Galerie,
  Karussell, Hintergrund und eigenem Zeichen gleich. Fehlt das Ziel auf der Kopie, ist es gelöscht oder auf Live keine
  Datei, bleibt die Seite liegen. Das gilt auch, wenn nur eine alte Nummer in der Seite steht und Elementor die
  gespeicherte Adresse zeigen würde, und für den alten Baum einer Seite im Block-Editor (am Code gelesen).
- Gefragt wird das für jeden Baum, den der Klick schreibt, und für einen, der auf Live schon gleich steht, wenn er mit dem
  Klick sichtbar wird, weil der Modus angeht oder ein Entwurf veröffentlicht wird: Liegt das Ziel eines Links seit dem
  Holen im Papierkorb, bleibt die Seite liegen.
- Elementor 4 schreibt zu jeder Nummer ihren Typ: `image-attachment-id` und `video-attachment-id` sind Dateien der
  Mediathek, die Nummer in `query` ist die Seite, der Beitrag oder die Datei, auf die ein Link führt (`typed()`). Für sie
  gilt dasselbe. Führt ein solcher Link auf eine Art von Inhalt, die der Klick nicht bringt (etwa ein Produkt), geht er mit
  derselben Nummer, wenn das auf Live nachweislich dasselbe Objekt ist: über sein aktives Paar oder gleiche Beitragsart und
  gleiche Adresse (`proven()`, der Beweis von `stays()`). Die Nummer allein genügt nie. Sonst bleibt die Seite liegen: ein
  Produkt, das es nur auf der Kopie gibt, eines, dessen Adresse sich auf einer Website geändert hat, ein gelöschtes.
- Links als `?page_id=` und als Adresse sowie Texte mit Kurzform, Block oder `wp-image-…` gehen wie im Inhalt eines
  Beitrags. Adressen der Kopie werden im entpackten Baum ersetzt, nie im gespeicherten Text.
- Geschrieben wird, wie Elementor schreibt (`wp_json_encode()`), `{}` und `[]` getrennt; ohne Änderung bleiben die Bytes.
- Was Elementor misst, ist keine Nummer: Grössen und Abstände mit ihrer Einheit, Breite und Höhe eines Bilds, Schatten,
  dazu die Regler, die eine blosse Zahl speichern (Zeiten, Spalten, Schriftstärke, Reihenfolge, Zähler, Sterne). Beide
  Listen sind geschlossen (`MEASURES` nach der Form, `COUNTS` nach dem Namen des Reglers).
- Jede andere Zahl kennt niemand, auch die in der Kurzform eines Plugins. Ist sie auf der Kopie die Nummer eines Objekts,
  das hier ein anderes ist, bleibt die Seite liegen (`*:possible_reference`).

## Wie der Baum geprüft wird

- Die Prüfung auf Skripte, Tags und Zugangsdaten bekommt den Baum entpackt, jeden Text für sich, wie er gezeigt wird.
  Als HTML gelesen, zerfiele im gespeicherten JSON jedes Attribut mit einem Leerschlag, weil vor jedem
  Anführungszeichen ein Rückstrich steht.
- Das gilt nur für `_elementor_data` einer Seite mit Bearbeitungsmodus oder einer im Block-Editor, deren alten Baum
  `judge()` mit eingeschaltetem Modus durchliesse, und nur, wenn der gespeicherte Text Byte für Byte das ist, was
  Elementor für diesen Baum schreibt. Alles andere wird gelesen, wie es gespeichert ist: ein doppelter Schlüssel, eine
  andere Schreibweise, jeder andere alte Baum, das JSON eines andern Plugins.
- Die Suche nach Zugangsdaten läuft über den gespeicherten Text und über jeden Namen und jeden Wert, diesen auch neben
  seinem Namen und Pfad und neben dem Namen, den ein Eintrag ihm gibt (`name` oder `key`, für alles unter `value`). Sie
  folgt vier Entschlüsselungen. Dass sie am gespeicherten Text nicht ans Ende kommt, zählt hier nicht; jeder Fund darin
  zählt. Ein einzelner Text, der selbst tiefer verschachtelt ist, hält die Seite zurück.
- Jeder Text wird für sich geprüft. Was einer enthält, beendet nur seine eigene Prüfung, nie die eines andern. Weggelassen
  wird nur, was die Lesung des gespeicherten Texts selbst vermerkt hat.
- Kopie und Live entscheiden je selbst aus den Zeilen, die sie haben: beim Lesen, vor dem Packen und auf Live beim
  Einlesen des Pakets (`AB_MCP_Sync_Builder_Lock::taken()`). Live geht dort die ganze Tabelle oben noch einmal durch, samt
  Rahmen und Adresse, und sucht im Baum nach Zugangsdaten. Findet es etwas, das die Kopie durchliess (etwa weil eine
  Website eine andere Fassung hat), hält es diese eine Seite zurück, nicht das Paket: wegen der Tabelle mit
  `post:builder` und Satz A (`page_builder`), wegen Zugangsdaten oder einem Skript mit einem Code
  (`credential_field`, `unreadable_name`).
- Entpackt geht durch, was auch im Inhalt eines gewöhnlichen Beitrags durchgeht: `style` als Tag, Zeichen als `svg` und
  Formulare im Textfeld. Im Widget für HTML bleiben sie gesperrt. Und es bleibt liegen, was dort liegen bleibt: Jeder Text
  muss für sich vollständig sein (`GRENZEN.md`), denn der Browser liest die Texte einer Seite am Stück.

## Das Widget für HTML

- Gefragt wird die Liste der Tags des Kerns (`$allowedposttags`) auf dem geparsten HTML, nicht `wp_kses_post()`: Dessen
  Filter kann ein Plugin auf einer der beiden Websites anders beantworten, und er dürfte in `includes/sync/` nicht
  laufen (`SyncSafeCallsTest`). Attribute prüft weiterhin die allgemeine Prüfung (`AB_MCP_Sync_Credentials`).

## Gemessen mit echtem Elementor (4.4.4, WordPress 7.1.3, 24.12.2026)

- Auf der Kopie geändert, neu und umgebaut, ein Klick: Seiten aus Containern, eine aus Abschnitten und Spalten, Beiträge,
  eine Seite mit Hintergrundbild und Vorlage «Canvas» in ihren Einstellungen. Auf Live steht derselbe Baum mit den
  Nummern und Adressen von Live, der Abzug ist Zeichen für Zeichen der, den Elementor dort selbst macht, und die Seiten
  sehen im Browser gleich aus. «Undo» bringt Daten und Bild zurück, auch wenn Elementor inzwischen aus ist.
- Eine Seite, die niemand geändert hat, behält auf Live jede Zeile, jedes Feld und jede Datei.
- Nach dem Klick im Editor geöffnet und unverändert gespeichert, bleibt der Baum Byte für Byte derselbe, und ein zweiter
  Klick findet keine Änderung.
- Elementors eigene Haken ändern beim Schreiben kein Feld, das nicht in `GENERATED` steht.
- Ist auf Live der Container, Elementor 4 oder ein einzelnes Element (Element Manager) ausgeschaltet, meldet `site:<Name>`
  das vor dem Schreiben.
- **Jedes Element der Listen auf einer eigenen neuen Seite** (28 Widgets, Abschnitt mit Spalten, Container, vier von
  Elementor 4), mit neuem Bild und neuem Linkziel der Kopie, wo es sie nennt: Alle 34 gehen, Baum und Felder gleich, im
  Browser höchstens 75 Bildpunkte anders (grösster Abstand 20 von 255; dieselbe Seite zweimal aufgenommen streut ebenso).
  Verglichen ist, was die eigene Website zeichnet, dazu die Adresse fremder Rahmen und der Google-Schriften; Karte, Film und
  Schriften selbst lädt die Messung nicht. Beim Audio-Element antwortete anstelle von SoundCloud eine nachgestellte Antwort.
- Bilder, Hintergrundbild und Links von Elementor 4 zeigen auf Live die Dateien und Seiten von Live.
- Klick, Besuch abgemeldet, Besuch angemeldet, «Undo»: Jeder Teil geht zurück, bei klassischen Seiten, solchen von
  Elementor 4 und gemischten. Der Baum bleibt durch die Besuche Byte für Byte gleich.
- Verschiedene Einstellungen, je Lage ein Klick: Google-Schriften nur auf Live aus, eine Farbe des Kits nur auf der Kopie, ein
  Element oder der Container nur auf Live aus, Live mit älterer Fassung (dieselben Dateien, die sich 4.3.6 nennen). Die
  betroffenen Seiten bleiben mit ihrem Satz, die übrigen gehen; angeglichen gehen auch sie, ohne neu gespeichert zu sein.
- Der Abdruck der Einstellungen ist als Website, über REST, in WP-Cron, in wp-admin und in admin-ajax derselbe, auf beiden
  Websites; auch nachdem jemand die Website-Einstellungen nur auf einer gespeichert hat, ohne etwas zu ändern.

## Nicht gemessen

- Elementor Pro und Erweiterungen; sie bleiben nach den Listen oben liegen.
- Eine wirklich andere Fassung von Elementor; ein eigenes Zeichen als SVG-Datei (Elementor nimmt es nur nach einer
  Freigabe an).
- Von Elementor 4 stehen nur die vier gemessenen Elemente auf der Liste: `e-flexbox`, `e-heading`, `e-image`,
  `e-button`. Die andern (`e-div-block`, `e-paragraph`, `e-divider`, `e-svg`, `e-youtube` und jedes weitere) bleiben.
