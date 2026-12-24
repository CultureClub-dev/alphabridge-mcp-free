# Grenzen: Seiten aus Elementor

Was «Put this state live» und die Übernahme durch die KI von Seiten aus dem kostenlosen Elementor nicht mitnehmen, und
warum. Der Code dazu steht an einer Stelle: `AB_MCP_Sync_Elementor` (`class-sync-elementor.php`), gefragt von
`AB_MCP_Sync_Builder_Lock::locked()`. Geprüft werden nur die gespeicherten Zeilen einer Seite, nie Elementor selbst; so
lesen Kopie, Live-Website und ein späteres «Undo» dieselbe Seite gleich. Die Namen sind aus Elementor 4.4.4 abgeschrieben.

**Grundsatz:** geschlossene Listen. Was auf keiner steht, hält die Seite auf der Kopie. Eine Seite, die auf der
Live-Website falsch aussähe, ist schlimmer als eine, die liegen bleibt. Die übrigen Änderungen gehen trotzdem live.

Der Grund steht im `at` der Sperre `post:builder`, nach `builder:elementor:`. Genannt wird der erste, der zutrifft.

| `at` | Die Seite bleibt, weil |
|---|---|
| `type:<Name>` | ein Element auf keiner Liste steht: Shortcode, Seitenleiste, `read-more`, WordPress-Widgets (`wp-widget-…`), Formulare, Vorlagen, globale Elemente, Komponenten und jedes Element einer Erweiterung. Ihr Inhalt hängt an etwas, das nur eine der beiden Websites hat |
| `part:<Name>` | ein Element einen unbekannten Schlüssel trägt, etwa `templateID` (Verweis auf eine Vorlage) |
| `dynamic` | ein Wert erst beim Anzeigen entsteht (`__dynamic__`), auch in einem Listeneintrag oder in den Einstellungen der Seite |
| `custom_css` | eigenes CSS am Element, in seinem Stil oder an der Seite steht (Elementor Pro) |
| `html` | das Widget für HTML ein Tag enthält, das nicht auf der Liste des Kerns steht: Skript, Rahmen, Formular, `style`, `svg` |
| `value:<Typ>` | ein Wert von Elementor 4 (`$$type`) auf keiner Liste steht: dynamische Werte, Komponenten, Variablen der Website (`global-…-variable`), Abfragen, `unknown`; bei einem bisherigen Element jeder solche Wert |
| `classes` | ein Element von Elementor 4 eine Klasse der ganzen Website trägt (`g-…`) |
| `attributes`, `interactions` | ein Element von Elementor 4 eigene Attribute oder Interaktionen hat |
| `pro` | die Seite mit Elementor Pro gespeichert wurde (`_elementor_pro_version`) |
| `kind:<Art>` | das Dokument weder Seite noch Beitrag ist |
| `field:<Name>` | ein Feld `_elementor_…` steht, das hier niemand kennt |
| `rows:<Feld>` | ein Feld, das die Anzeige bestimmt, mehrfach gespeichert ist. Elementor liest die erste Zeile, übernommen würden alle |
| `data`, `settings`, `mode` | Baum, Einstellungen oder Bearbeitungsmodus nicht so gespeichert sind, wie Elementor sie schreibt, oder der Baum tiefer als 64 Ebenen reicht |
| `empty` | der Baum leer ist und auch in `post_content` nichts steht |
| `kept:<Feld>` | auf der Live-Website ein Feld stehen bliebe, das die alte Seite weiter zeigt (nächster Abschnitt) |

## Leerer Baum und Rückkehr zum Block-Editor

- Ist der Baum leer (`_elementor_data` fehlt, `''` oder `[]`), zeigt Elementor `post_content`. Die Seite gilt dann als
  gewöhnliche Seite. Alle andern Zeilen der Tabelle gelten für sie trotzdem.
- Wer auf der Kopie zum Block-Editor zurückgeht, löscht damit den Bearbeitungsmodus; der alte Baum bleibt gespeichert.
  Live geht das nur, wenn der Modus auch dort weggeht. `AB_MCP_Sync_Post_Writer::keeping()` lässt ein Feld stehen,
  dessen Wegnahme nicht bewiesen ist (etwa weil die Seite auf der Live-Website inzwischen geändert wurde). Bliebe so
  der Modus stehen oder, bei einer Seite mit Modus, ein alter Baum oder alte Einstellungen, wird die Seite nicht
  geschrieben, auch nicht nach «Yes».

## Das Widget für HTML

- Gefragt wird die Liste der Tags des Kerns (`$allowedposttags`) auf dem geparsten HTML, nicht `wp_kses_post()`: Dessen
  Filter kann ein Plugin auf einer der beiden Websites anders beantworten, und er dürfte in `includes/sync/` nicht
  laufen (`SyncSafeCallsTest`). Attribute prüft weiterhin die allgemeine Prüfung (`AB_MCP_Sync_Credentials`).
- Die allgemeine Prüfung liest `_elementor_data` zurzeit auch als rohen Text. Ein Rahmen im JSON ist dort nicht
  geschlossen (`<\/iframe>`) und sperrt zusätzlich mit `*:unreadable_value`.

## Nicht gemessen

- Elementor Pro und Erweiterungen; sie bleiben nach den Listen oben liegen.
- Elemente, die noch keine Messung mit echtem Elementor haben, sind in `WIDGETS` von den gemessenen getrennt.
- Von Elementor 4 stehen nur die vier gemessenen Elemente auf der Liste: `e-flexbox`, `e-heading`, `e-image`,
  `e-button`. Die andern (`e-div-block`, `e-paragraph`, `e-divider`, `e-svg`, `e-youtube` und jedes weitere) bleiben.
