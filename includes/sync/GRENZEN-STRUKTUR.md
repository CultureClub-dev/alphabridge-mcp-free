# Grenzen der Struktur (Z8, Zweig «Struktur»)

Gesammelte Gruppe-C-Grenzen von Zweig 11 (`heikel/z8-struktur`): die Arten
`menu` und `menu_item`, `widget_area`, `custom_css` und `option`
(Entscheide 23, 24, 25 und 27; die Schreiber dieser Arten und die
geteilte Zeile in Pro). Die Grenzen des Laufs (`GRENZEN-LAUF.md`:
Sperre, Unterbrechung, Journal, Abweichung im Schritt, Rückweg) und der
Arten Post und Term (`GRENZEN-INHALTE.md`) gelten unverändert; ein Menü
ist ein Term von `nav_menu`, ein Menüeintrag ein Post von
`nav_menu_item`. Je Grenze ein Satz mit Beispiel und Grund; wo eine Sperre
entsteht, nennt ihre Meldung Schlüssel, Etappe und Weg.

Die Grenzen der Schreiber dieser Arten und der geteilten Zeile (bis
dahin die Abschnitte «Normalfall (hin und zurück)», «Geteilte Zeilen»,
«Menüs und Positionen», «Menüeinträge», «Widget-Bereiche», «Zusätzliches
CSS», «Kern-Optionen», «Reichweite der neuen Sperren» und «Laufzeit» sowie
drei Punkte unter «Nicht als Mutation geführt») stehen in Pro in
`includes/sync/GRENZEN-STRUKTUR.md`.

## Rechte

- Die Rechte jedes Schritts werden unmittelbar vor dem Schreiben noch
  einmal gefragt, auf jedem Weg, auch nach den Filtern, die dazwischen
  laufen (Codex-Runde 1, A5): vorwärts nach `update()` eines Widgets,
  zurück vor dem Zurücksetzen einer Option (nach `sanitize_option()`, mit
  der Klasse des Namens samt Option Guard), einer Position, des
  Zusätzlichen CSS, der Zeile eines Menüeintrags (nach `sanitize_post()`)
  und der Liste und jeder Instanz eines Bereichs (nach `update()` in
  `restore_right()`). Fehlt ein Recht, bleibt der Teil stehen (`left`) mit
  Grund und Weg.
- Die Reihenfolge jedes Schreibens mit einem Kernaufruf, vorwärts und
  zurück, steht an einer Stelle (`AB_MCP_Sync_Write`, Codex-Runden 2 und 3,
  A6): erst die Rechte (ihre Hooks, `map_meta_cap` und `user_has_cap`,
  laufen hier), dann die letzte Lesung des Objekts, dann der Vergleich
  dieser Lesung mit dem Stand, den die Engine für diesen Schritt erwartet,
  dann sofort der Aufruf; zwischen Lesung und Aufruf läuft kein Hook.
  Vorwärts ist der Stand das ganze Objekt, wie die Engine es unmittelbar
  vor dem Aufruf gelesen hat (`current()`, Byte für Byte), zurück die ganze
  Zeile, wie der Schritt sie geschrieben hat. Weicht er ab (ein Rechtehook,
  `update()` eines Widgets oder ein Filter hat das Objekt geändert, auch das
  Feld, das der Aufruf schreiben soll), wird nichts geschrieben: vorwärts
  weicht der Schritt ab (`ab_mcp_sync_changed_before_write`; die Engine
  vermerkt jeden veränderten Teil als fremd, keinen als eigen, Entscheid
  A), zurück bleibt der Teil stehen (`left`). Ein Objekt hier ohne Stand
  der Engine wird nie geschrieben (fail closed). Durch diesen Helfer
  schreiben alle Schreiber, die vor ihrem Aufruf ein Recht fragen: Meta
  eines Posts, eines Terms und die eigenen Schlüssel eines Anhangs, das
  Menü und seine Positionen, die Zeile und die Meta eines Menüeintrags, die
  Liste und die Instanzen eines Bereichs, das CSS, die Option (die Meta
  eines Menüs verglichen als ganzes Menü samt Positionen, nicht nur als
  Term: ein Rechtehook, der eine Position umhängt, wird vor dem Schreiben
  erkannt; Codex-Runde 4, Punkt 2); zurück die
  Zeile eines Posts (auch Vorlagen), eines Terms (auch des Menüs), eines
  Menüeintrags und das CSS; seit Codex-Runde 4 (Punkt 4) auch die Terme
  und das Beitragsbild eines Posts, ohne eigene Rechtefrage beim Aufruf,
  weil die Engine zwischen ihrer Lesung und dem Aufruf das Journal
  speichert (über `$wpdb` und dessen Filter `query`). Ohne den Helfer geht
  nur die Zeile eines Posts oder Terms vorwärts: dort fragt zwischen der
  Lesung der Engine und dem Aufruf niemand ein Recht (keine Rechtefrage).
  Ein Hook lief dort bis Runde 4 doch: `with_row()` des Posts liest für
  einen Post ohne Kategorie `get_option( 'default_category' )` mit dessen
  Optionsfiltern (class-sync-post-writer.php:2381); es läuft seither vor
  der Lesung der Engine, so dass zwischen ihr und dem Aufruf nichts mehr
  läuft. Die rohen Wege (Option, Position, Liste und Instanz
  eines Bereichs, Meta) schreiben nur, wo die Zeile genau die Bytes hält,
  die vor den Hooks gelesen wurden (`put_back()`), und rufen keinen Kern.
  Prüffälle `testTheOneWriteOfAStepAsksTheRightThenReadsThenComparesThenCalls`
  (die Reihenfolge), `testEveryWriterWritesNothingWhereAHookOfItsRightChangesItsOwnFieldRightBeforeTheCall`
  (ein Fall je Schreiber; der Term in
  `testTheRowOfATermIsWrittenThroughTheCoreAndAnIdWordPressGaveBackIsNotTheStepsOwn`).
- Die Tokens eines Plans und eines Rückwegs decken auch die Reihenfolge,
  in der die Teile jeder Art zurückgehen (`PART_ORDER`, Codex-Runde 1, C2).

## Grenze C: die letzte Lesung des Helfers und der Kernaufruf (Codex-Runden 4 und 5)

- Fenster: die letzte Lesung des Helfers und der Kernaufruf. Die letzte
  Lesung ist das, was `AB_MCP_Sync_Write` unmittelbar vor dem Vergleich
  liest (vorwärts `$needs` und `current()` des Schreibers, zurück die
  Lesung in `back()`); sie läuft über `$wpdb` und damit über dessen Filter
  `query` (wp-includes/class-wpdb.php:2230), bei jeder ihrer Abfragen. Der
  Kernaufruf ist `wp_insert_post()` und `wp_update_post()` (auch innerhalb
  von `wp_update_nav_menu_item()` und `wp_update_custom_css_post()`),
  `wp_update_term()`, `update_metadata()`, `add_metadata()` und
  `delete_metadata()`, `wp_set_object_terms()` und `set_post_thumbnail()`,
  `update_option()` (auch innerhalb von `wp_set_sidebars_widgets()` und auf
  dem Weg einer Instanz) und `set_theme_mod()`. Andere Lesungen zwischen
  Vergleich und Kernaufruf gibt es nicht (folgender Punkt); was vor der
  letzten Lesung läuft, gehört nicht zum Fenster.
- Zwischen dem Vergleich des Helfers (`AB_MCP_Sync_Write`) und dem
  Kernaufruf läuft kein Hook und keine Lesung: keine Option, kein
  `$wpdb`, keine Rechtefrage über `map_meta_cap`, kein Sanitizer, kein
  Cache. Was der Aufruf braucht, liest der Helfer als ersten Teil der
  letzten Lesung, vor dem Vergleich (`forward()` mit `$needs`). Je Art
  geprüft:
  - Post: Meta über `write_meta()`, dessen erster Aufruf der Kern ist;
    Terme und Beitragsbild über den Helfer, dann `wp_set_object_terms()`
    bzw. `set_post_thumbnail()`; die Zeile vorwärts ohne Helfer, die
    Lesung der Engine unmittelbar vor `wp_update_post()` (`with_row()`
    davor). Zurück: `back()`, danach unmittelbar `wp_update_post()`.
  - Term: Meta wie beim Post; die Zeile wie beim Post, unmittelbar
    `wp_update_term()`; zurück `back()`, dann `wp_update_term()`.
  - Menü: die Zeile über den Helfer, dann `wp_update_term()`; die Meta wie
    beim Term, verglichen als ganzes Menü samt Positionen.
  - Position: das Leeren der Caches und die Positionen als erster Teil der
    letzten Lesung, dann `set_theme_mod()` (vorher las der Aufruf die
    Positionen nach dem Vergleich noch einmal).
  - Menüeintrag: die Daten der Zeile als erster Teil der letzten Lesung,
    dann nur `wp_slash()` und `wp_update_nav_menu_item()` (vorher las
    `item_call()` die Zeile nach dem Vergleich); die Meta wie beim Post;
    zurück `back()`, dann `wp_update_post()`.
  - Widget: die Liste (`sidebars_widgets`) und die Zeile des Widgets mit
    dem Leeren ihrer Caches als erster Teil der letzten Lesung; der
    Vergleich deckt beide Zeilen ganz (jede Liste, jede Instanz und ihr
    Rest sind Felder). Dann `wp_set_sidebars_widgets()` bzw.
    `update_option()` (vorher lasen beide Aufrufe ihre Zeile nach dem
    Vergleich).
  - CSS: das Leeren der Caches als erster Teil der letzten Lesung, der
    Post des Aufrufs aus der verglichenen Lesung, dann
    `wp_update_custom_css_post()` (vorher las `css_call()` den Post nach
    dem Vergleich); zurück `back()`, dann `wp_update_post()`.
  - Option: das Leeren der Caches als erster Teil der letzten Lesung,
    dann `update_option()` (vorher leerte der Aufruf den Cache nach dem
    Vergleich).
  - `keeping_revisions()` hängt vor dem Aufruf nur zwei Filter ein
    (`add_filter()`); es liest nichts und löst keinen Hook aus.
- Welche Hooks (WordPress 7.1.3), die des Kerns in diesem Aufruf: beim
  Post `wp_insert_post_empty_content` (wp-includes/post.php:4695),
  `wp_insert_post_parent` (:4868), `wp_insert_post_data` (:4978),
  `pre_post_update` (:4993), die Filter von `sanitize_post()` und
  `wp_unique_post_slug` (:5730); beim Term `sanitize_term()` mit seinen
  Filtern (taxonomy.php:3297), `wp_update_term_parent` (:3363),
  `edit_terms` (:3398), `wp_update_term_data` (:3412); bei der Option
  `pre_update_option_{$option}` (option.php:901), `pre_update_option`
  (:912), `update_option` (:943), und das Lesen des alten Werts über
  `get_option()` mit `pre_option_{$option}` (:132), `pre_option` (:150)
  und `option_{$option}` (:256); bei den Theme-Mods
  `pre_set_theme_mod_{$name}` (theme.php:1121); beim CSS
  `update_custom_css_data` (theme.php:2133); bei der Meta `sanitize_meta()`
  (meta.php:223), `update_{$meta_type}_metadata` (:250),
  `update_{$meta_type}_meta` (:306), `add_{$meta_type}_metadata` (:90) und
  `add_{$meta_type}_meta` (:128); in jedem dieser Aufrufe der Filter
  `query` von `$wpdb` (class-wpdb.php:2230) auf das eigene SQL des Kerns.
- Welcher Teil: derselbe Teil, den der Kernaufruf schreibt. Ändert ein
  Hook in diesem Fenster genau diesen Teil, im Kernaufruf oder in der
  letzten Lesung, nachdem dieser Teil schon gelesen ist (Codex-Runde 5,
  C2: beim Menüeintrag ist die Zeile gelesen, der Filter `query` der
  folgenden Lesung der Meta setzt den Titel um; der Helfer vergleicht die
  schon gelesene Zeile, und der Kern schreibt das Ziel), überschreibt ihn
  der Kern.
- Folge, ohne Beschönigung: Diese Änderung geht verloren und wird nicht
  erkannt. So verhält sich WordPress auch beim Speichern in wp-admin.
- Bei einer geteilten Zeile kann auch ein Nachbarfeld verloren gehen.
  Im eigenen Kernaufruf nimmt die Zeile nur den geplanten Wert an, ein
  Schreibversuch über die API der Optionen auf ein anderes Feld wird
  abgewiesen und genannt (C1, oben unter «Geteilte Zeilen»). Verloren
  geht ein Nachbarfeld trotzdem, wo ein Hook es in diesem Fenster ausserhalb
  dieser Sperre schreibt: in der letzten Lesung, bevor `only()` gilt (beim
  Umsortieren von sidebar-1 setzt der Filter `query` der Lesung von
  `widget_text` die Liste von sidebar-2, nachdem `sidebars_widgets`
  gelesen ist, und der Kernaufruf schreibt die vorbereitete Liste;
  Codex-Runde 6), an der Sperre vorbei (über `$wpdb` selbst), oder über
  einen späteren Filter auf `pre_update_option`, der einen verschachtelten
  Aufruf mit genau dem geplanten Wert verändert (oben). Die Folge ist
  dieselbe wie beim eigenen Teil. Alle diese Fälle sind konstruiert: ein
  Hook schreibt während des eigenen Aufrufs verschachtelt dieselbe Zeile;
  laut Zählung (oben unter «Geteilte Zeilen») tut das im gewöhnlichen Lauf
  weder der Kern noch die geprüften Plugins (Codex-Runde 6: Kern, WP
  Rocket, WPGraphQL Smart Cache, Polylang).
- Was der Vergleich nach dem Aufruf sieht: eine Änderung an einem anderen
  Teil des Objekts, den `current()` des Schreibers liest, die nach dem
  Aufruf noch steht; dann weicht der Schritt ab (Entscheid A: nichts davon
  geht von selbst zurück). Er sieht nicht, was `current()` nicht liest
  (die ausgeschlossenen Spalten und Schlüssel, andere Objekte), und nicht,
  was ein Hook vor dem Zurücklesen wieder zurücknimmt.
- Zuordnung in der Meldung: Schreibt ein Hook in `pre_update_option_*`
  verschachtelt genau den Zielwert und verändert er zugleich den Wert des
  äusseren eigenen Aufrufs, so schreibt der innere Aufruf, und die Sperre
  weist den äusseren ab. Die Zeile hält dann den Zielwert, und die Meldung
  sagt, der eigene Aufruf habe geschrieben und ein anderer Schreibversuch
  sei abgewiesen worden (`class-sync-engine.php` um :1655, :1666; Codex-Runde
  7). Daten gehen dabei nicht verloren: Der Teil liest als sein Ziel, und die
  Abweisung steht im Journal; nur die Zuordnung, welcher Aufruf schrieb, ist
  vertauscht. Konstruiert wie die Fälle oben: ein Hook schreibt während des
  eigenen Aufrufs verschachtelt dieselbe Zeile.
- Nicht weiter: Rechtehooks, die Filter von `update()` eines Widgets, die
  Sanitizer der Vorprüfung, das Speichern des Journals und `with_row()`
  liegen vor dem Vergleich; dort sieht der Vergleich jede Änderung, auch am
  eigenen Feld. Prüffälle:
  `testEveryWriterWritesNothingWhereAHookOfItsRightChangesItsOwnFieldRightBeforeTheCall`,
  `testAHookAtTheLastReadOfTheObjectBeforeTheWriteIsSeenByTheComparison`
  (die erneuten Lesungen, je Schreiber rot ohne die Behebung),
  `SyncRunTest::testAHookAsTheJournalIsSavedBeforeTheCallOfTheTermsIsSeenAndNothingIsWritten`
  und `SyncRunTest::testAnOptionFilterAsTheRowCallIsPreparedIsReadBeforeTheCallAndItsChangeIsAnotherHands`.
- Ein neues Objekt hat keinen Stand, den der Helfer vergleichen könnte:
  dort fragt er die Rechte und ruft dann den Kern (für einen neuen Term
  davor die höchste Id, `MAX(term_id)`, damit ein zurückgegebener Term
  nicht als eigener gilt).

## Serialisierte Werte im Netz (Zweig 11b)

- Das Netz über den Rohwert (`AB_MCP_Sync_Net::check()`, Zweig 4) prüft
  die Zugangsdaten von Post-, Term- und Menüeintrag-Meta und von Optionen
  in der Form, in der WordPress sie herausgibt: entpackt, jeden Schlüssel
  und jedes Blatt als eigenen Text mit allen seinen Schichten (Dekodierungen,
  Base64, `data:`), verschachtelte serialisierte Texte ebenso, so wie die
  Instanzen eines Widget-Bereichs (`$stored`, `texts()`; Thomas 08.11.2026
  abends «a», decisions.md). Vorher prüfte es den serialisierten Wert als
  Text; seine Klammern liessen Prosa als Feld in Code lesen, und
  «Spieler: Anna, Token: drei» in einem serialisierten Array sperrte mit
  `*:unread_credential`. Der Export prüft den fertigen Inhalt in derselben
  Form (`AB_MCP_Sync_Export::checked_content()`: jede Meta-Zeile und die
  Spalte, die die Art als gespeicherten Wert nennt,
  `AB_MCP_Sync_Db_Kind::stored_column()`, bei der Option `value`), über
  dieselbe Funktion wie die Arten. Die Spalten einer Zeile (Post, Term,
  Menüeintrag, CSS) gibt WordPress heraus, wie sie gespeichert sind: dort
  bleibt die Prüfung über den Text. Prüffälle
  `SyncNetTest::testProseInASerializedValueIsProseWhereTheValueIsReadUnpacked`,
  `SyncStructureWritersTest::testTheFinishedContentReadsSerializedMetaAndAnOptionUnpackedAsTheirKinds`,
  `SyncStructureTest::testProseInASerializedValueOfMetaAndOfACoreOptionGoesThroughTheReportAndIntoThePackage`
  (Bericht und Paket: Meta von Post, Term und Menüeintrag, verschachtelt,
  die Kern-Option `image_default_link_type`, deren Schema Text zulässt;
  `sticky_posts` mit gültigen Ids wie bisher).
- Entpackt wird nur über `AB_MCP_Sync_Canon::unserialized()` (seine
  Prüfung des Datensatzes vor `unserialize()`: kein Objekt, keine Enum,
  keine Referenz), innerhalb der Tiefe und der Schichten der Leser
  (`AB_MCP_Sync_Canon::MAX_DEPTH`, `MAX_LAYERS`; ein Widget-Bereich zählt
  wie `AB_MCP_Sync_Canon::structure()` ab der ersten Schicht). Was nicht
  entpackt, ein Objekt enthält oder tiefer reicht, sperrt
  (`*:unreadable_value`, `*:php_object`): bei den Arten schon durch die
  Zugangsprüfung, das Netz allein ebenso.
- Nichts geht beim Entpacken ungeprüft verloren. Die Schlüssel eines
  Arrays sind Texte der Prüfung (auch im Widget-Bereich, der sie vorher
  ausliess) und zählen für die Verweise mit. Serialisiert der entpackte
  Wert nicht Byte für Byte zu seinem Text zurück, kann das Entpacken etwas
  verworfen haben (ein Schlüssel zweimal, dessen erster Wert ersetzt wird;
  Bytes nach dem Ende des Werts): dann wird zusätzlich jede Zeichenkette
  des Formats geprüft, jede für sich, nach der Länge, die sie angibt
  (`serialized_strings()`, Ort `string.<n>`), die verworfenen darunter;
  eine serialisierte darunter wird ihrerseits entpackt. Die Klammern des
  Formats sind auch dort kein Code. Die Orte einer Sperre nennen im Wert nur
  Positionen (`meta:<Meta-Schlüssel>:net:php.0.key:raw/base64`: der
  Schlüssel des ersten Eintrags des entpackten Werts), nie einen Schlüssel
  oder Wert des Arrays, der selbst ein Zugangsdatum sein kann.
- Die Zählung der Verweise aus Zweig 4 bleibt über den Rohwert: bei Meta
  und Optionen über den serialisierten Text, beim Widget-Bereich über
  Schlüssel und Blätter. Was die Schichten des Rohwerts nicht zu Ende
  lesen (ein Körper, der kein UTF-8 ist, tiefer als das Netz liest),
  sperrt wie bisher. Ebenso sperrt, was die Schichten eines einzelnen
  Texts nicht zu Ende lesen, wie bei einer Spalte (Codex-Runde 1 zu 11b,
  A2): eine `data:`-Adresse in einem Blatt, die tiefer reicht, als das Netz
  liest, ein Körper in UTF-16 ohne Zeichensatz. Der Rohwert steht dafür
  nicht ein: die Anführungszeichen des serialisierten Texts beenden die
  Adresse dort an anderer Stelle (`… x"`), ihr Körper dekodiert dann nicht.
  Prüffälle
  `SyncNetTest::testALeafTheNetDoesNotReadToItsEndLocksAsAColumnDoes` und
  zwei Fälle in
  `SyncStructureTest::testACredentialInASerializedValueOfMetaAndOfAnOptionStillHoldsItInTheReportAndThePackage`;
  auf `8df6146` gingen beide durch. Aus demselben Grund sperrt eine
  Adresse mit Id in einer Schicht, die aus einem Text des Werts
  herausgelöst ist (`data:`, Base64), auch wo der Rohwert sie nicht
  herauslöst: etwa ein Körper in UTF-16LE mit Zeichensatz, dessen Adresse
  im Rohwert erst am Anführungszeichen endet und dessen Base64 ohne BOM
  dort keine Schicht ist (vorbestehend, gefunden bei A2). Die Adressen des
  Texts selbst und seiner Dekodierungen zählt das Netz weiter über den
  Rohwert, gegen das, was die Leser gelesen haben. Prüffälle
  `SyncNetTest::testAReferenceInALayerTakenOutOfALeafLocks` und
  `SyncLocksTest::testTheNetLocksAHiddenReferenceInEveryUnit`.
- Ein echtes Zugangsdatum sperrt weiter: im Blatt als Code
  (`{api_key:"…"}`), verschachtelt, in Base64 in einem Blatt oder einem
  Schlüssel, im verdrängten ersten Wert eines doppelten Schlüssels, in
  einer `data:`-Adresse. Prüffälle
  `SyncNetTest::testACredentialInASerializedValueLocksWhereverItStands`,
  `testAStoredValueThatDoesNotUnpackOrHoldsAnObjectIsNeverClean`,
  `testEachKeyAndLeafOfAStructureIsReadOnItsOwn` und
  `SyncStructureTest::testACredentialInASerializedValueOfMetaAndOfAnOptionStillHoldsItInTheReportAndThePackage`.
- Ein Wert, der nicht Byte für Byte zurück serialisiert, ohne dass etwas
  verloren ging, urteilt so wie sein Inhalt: eine Gleitkommazahl, die mit
  einer anderen `serialize_precision` geschrieben wurde als der, mit der
  die prüfende Site zurück serialisiert, etwa mit 17 Stellen,
  `d:0.10000000000000001;` (so schreibt jedes PHP mit
  `serialize_precision=17`, auch PHP 8.5, und PHP vor 7.1 als Vorgabe),
  ein Schlüssel aus Ziffern als Text (`s:1:"5"`). Prosa darin bleibt frei;
  vorher wurde ein solcher Wert als Ganzes geprüft, und «…, Token: drei»
  in seinen Klammern sperrte (Codex-Runde 1 zu 11b, Tabelle zu A1 und B).
  Als Ganzes geprüft wird ein Text, dessen Format sich nach den
  angegebenen Längen nicht zu Ende lesen lässt. Ein Skalar zählt dabei nur
  in der strengen Form, die `serialize()` schreibt (`i:` Ziffern mit
  Vorzeichen, `d:` eine Zahl der Form von PHP samt `INF` und `NAN`, `b:`
  0 oder 1; `SCALARS`): Codex-Runde 2 zu 11b, A, fand
  `a:1:{s:4:"note";s:4:"frei";}i:password=REVIEW_ONLY;`, dessen Anhang
  `unserialize()` verwirft und den der Leser vorher als Zahl übersprang;
  jetzt wird der Text als Ganzes gelesen und sperrt, ebenso mit `d:`, `b:`
  und Base64 hinter `i:`. Prüffall
  `SyncNetTest::testAScalarOfTheFormatOnlyInItsStrictFormElseTheTextIsReadWhole`.
  Prüffall
  `SyncNetTest::testAValueThatDoesNotSerializeBackIsReadByTheStringsOfItsFormat`.
- Ein Text in einem serialisierten Wert urteilt wie derselbe Text als
  einfacher Wert seiner Art: derselbe Leser, derselbe Textanfang, dieselbe
  Erkennung von Feldern nach einem Trenner, ob eine Klammer des Formats
  davor steht oder nicht (Codex-Runde 1 zu 11b, A1 und B). Der Prüffall
  `SyncNetTest::testATextInASerializedValueIsJudgedAsTheSameTextAsAPlainValue`
  hält das für Meta (Blatt, verschachtelt, mit Gleitkommazahl), Option,
  Option eines Plugins und Text-Widget fest, dazu
  `SyncCoreReads::testATextIsJudgedAlikeInEveryFormItIsStoredIn` in
  sieben Formen (auch `post_content` und Widget, Unit und Integration).
  Auf `8df6146` sperrte der einfache Wert nicht bei einem
  Authorization-Header mit Bearer oder Basic nach «;», einem privaten
  Schlüssel im PEM-Format und einem Login-Cookie; im serialisierten Wert
  sperrten die Header nur über die Klammern des Formats. Seit dem
  Neuansatz nach festen Formaten (GRENZEN.md, Abschnitt «Zugangsdaten nach
  festen Formaten») sperren sie in jeder Form. `api_key: abc123def` und
  andere Zugangsdaten in Prosa bleiben frei (Grenze C dort); zitierte
  Prosa am Textanfang (`Token: "Ein Spielstein pro Zug"`) sperrt wie auf
  `8df6146` im einfachen Wert, jetzt auch im Blatt.
- Gezählt am 09.11.2026 auf dem lokalen Paar (Site B, Inventar aller
  Arten, vorher auf `8df6146`, nachher auf diesem Zweig): die frische Site
  mit 93 Objekten gleich, ohne Sperre der Zugangsprüfung. Mit sieben
  gewöhnlichen serialisierten Werten mit Prosa (Meta eines Posts flach und
  verschachtelt, `_elementor_page_settings`, `panels_data` von SiteOrigin,
  Term-Meta, die Kern-Option `image_default_link_type`, die Option eines
  Plugins) und drei echten Zugangsdaten (Code in einem Blatt, Base64 in
  einem Blatt und als Schlüssel): vorher zehn Sperren
  `*:unread_credential`, nachher nur die drei echten.
- Die Klauseln stehen in der Mutationsliste `netz` (175 Einträge, 171 über
  Unit-Tests, 3 über `SyncStructureTest`, 1 über `SyncLocksTest`;
  geschrieben von `tests/mutation/gen/netz.py`), die Klauseln des Netzes
  aus Zweig 4 weiter in `kanon`. Die festen Formate (GRENZEN.md) brachten
  83 Einträge; auf dem Stand nach ihnen lief jeder davon einzeln, dazu die
  24 Einträge von `kanon` in `credentials()` und die 3 von `inventar` am
  geänderten Prüffall von `SyncEnvTest`: alle 110 getötet. Die Behebung
  nach Codex-Runde 4 (Bearer nach der Form eines Tokens, die
  Beispielwörter von Basic, die Liste der dokumentierten Beispiele) brachte
  32 Einträge, änderte 6 und strich 2 (`token-aws-after`: die Form von AKIA
  endet nicht mehr nach 16 Zeichen; `bearer-empty`: aufgegangen in
  `bearer-length`); danach liefen 147 einzeln (113 von `netz`, 29
  von `kanon` in `credentials()`, 5 von `lauf` an der Anzeige des
  Post-Writers): alle getötet, drei erst mit neuen Prüffällen
  (`bearer-dot`, `bearer-start`, `token-aws-before`). Die Behebung nach
  Codex-Runde 5 (die Beispielpaare von Basic, ein Punkt als Satzende, die
  Grenzen von AKIA) brachte 20 Einträge, änderte 9 und strich 9 (die
  Beispielwörter von Basic, `basic-words`, `basic-words-case`,
  `basic-example-password`: die Regel gibt es nicht mehr); danach liefen
  127 einzeln (93 von `netz`, 29 von `kanon`, 5 von `lauf`): alle
  getötet, `token-aws-run` erst mit einem neuen Prüffall (ein Lauf von 18
  Grossbuchstaben vor einem kleinen Buchstaben).
  Die Behebung nach Codex-Runde 6 (die Beispielpaare ohne Rücksicht auf
  die Schreibweise, «/» nach einem Schlüssel von AWS) brachte 9 Einträge,
  änderte 26 und strich 1 (`basic-pairs-exact`, ersetzt durch
  `basic-pairs-case`); danach liefen
  135 einzeln (101 von `netz`, 29 von `kanon`, 5 von `lauf`): alle
  getötet.
  Der Entscheid vom 09.11.2026 vormittags (Basic nach dem Ort, ohne
  Liste) brachte 11 Einträge (die Weiche, `basic-place`, `basic-check`,
  `prose-unit` und ihre Varianten), änderte 6 und strich 18: die Liste
  der Beispielpaare (`basic-pairs`, `basic-pairs-case`,
  `basic-pairs-whole`, je ein Eintrag je Paar) gibt es nicht mehr; danach
  liefen 133 einzeln (98 von `netz`, 30 von `kanon`, 5 von `lauf`): alle
  getötet. Lokal lief jeder Eintrag von `netz` und jeder Eintrag von
  `kanon` und `struktur`, dessen Suchtext im geänderten Code liegt, einzeln
  (76 Einträge): 73 getötet; `b-widget-form`, `b-widget-form-it` und
  `b-reader` überlebten, weil das Netz des Exports jetzt jede Meta-Zeile
  selbst entpackt. `b-widget-form` und `b-reader` laufen jetzt über den
  Prüffall an der Art und sind getötet, `b-widget-form-it` ist gestrichen
  (siehe unten).

## Nicht als Mutation geführt

- In `texts()` des Netzes (Zweig 11b): das `trim()` des Texts vor der
  Rundreise (ein Text mit Leerraum darum urteilt über die Zeichenketten
  seines Formats so wie über seinen Wert; die Mutation überlebte, keine
  Probe unterscheidet sie). Der Rückfall auf den ganzen Text, wo sich das
  Format nicht nach seinen Längen lesen lässt, ist seit Codex-Runde 2 zu
  11b erreichbar und geführt (`texts-strings-whole`, unten).

- Das Beitragsbild eines Posts über den Helfer (Codex-Runde 4, Punkt 4):
  es hat beim Aufruf keine eigene Rechtefrage, an der ein Hook sässe; sein
  Fenster ist das Speichern des Journals wie bei den Termen, deren Fall
  geführt ist (`a4-terms-helper`).

- Die Texte der Meldungen und die Einträge der Sperrtabelle
  (`AB_MCP_Sync_Kinds`); sie hält `SyncKindsTest` und der Abgleich der
  Gründe (`SyncCoreReasonsTest`).
- Die Optionen der Übernahmesperre in `shared_back()` waren hier zuerst
  als gleichwertig begründet; das traf bei parallelem Zugriff nicht zu
  (Codex-Runde 1, C3). Sie sind jetzt geführt (`c3-guard-options`).
- Die abschliessende Prüfung des Inhalts im Paket der Medien (A8): ein
  Anhang hängt nach seiner Form nichts an, das seine Art nicht schon prüft;
  kein Prüffall kann den Aufruf dort von seinem Fehlen unterscheiden. Er
  steht da, damit ein künftiges angehängtes Feld nicht vorbeikommt.
- Dass die Tokens die Reihenfolge der Teile decken (C2), zeigt kein Test:
  eine andere Reihenfolge bräuchte eine Änderung des Codes zwischen Plan
  und Bestätigung; geführt sind `part_order()` und, für den Rückweg und
  seine Fortsetzung, die Arten aus den Journalen der Schritte
  (`AB_MCP_Sync_Revert::part_orders_of()`; vorher las der Token des
  Rückwegs die Arten aus Einträgen, die keine tragen, und band nichts:
  Codex-Runde 2, C4).
