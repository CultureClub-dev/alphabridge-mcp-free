# Grenzen der Inhalte (Z8, Zweige «Inhalte» und «Vorlagen»)

Gesammelte Gruppe-C-Grenzen von Zweig 9 (`heikel/z8-inhalte`): die Term-Art
(Schreiber in Pro) und die Post-Art mit Feldregel, Slug,
Sanitizern vorab und Beitragsbild (`AB_MCP_Sync_Post_Writer`; Entscheide
17, 19, 21, 25, 28, 30, 31). Eine eigene Datei statt eines Abschnitts in
`GRENZEN-LAUF.md`, weil diese Grenzen die Arten betreffen und nicht den
Lauf; die Grenzen des Laufs (Sperre, Unterbrechung, Journal, die eine
Grenze «Abweichung im Schritt», Rückweg) gelten für beide Arten unverändert
weiter. Je Grenze ein Satz mit Beispiel und Grund; wo eine Sperre entsteht,
nennt ihre Meldung den Weg.

Die Grenzen der übrigen Kern-Typen der Post-Art aus Zweig 9b
(`heikel/z8-vorlagen`: Vorlagen, Vorlagenteile, globale Stile, Navigationen
und wiederverwendbare Blöcke; bis dahin der Abschnitt «Post: Vorlagen,
Vorlagenteile, globale Stile, Navigationen und wiederverwendbare Blöcke
(Zweig 9b)» mit seinen sechs Unterabschnitten) stehen in Pro in
`includes/sync/GRENZEN-VORLAGEN.md`.

## Der Schreiber je Art

- Die Engine wählt den Schreiber nach der Art des Plans
  (`AB_MCP_Sync_Engine::WRITERS`: `post`, seit Zweig 10 auch
  `attachment`, siehe `GRENZEN-MEDIEN.md`; weitere Arten meldet ein anderes
  Plugin an der Aktion `ab_mcp_sync_writers` an); alle Aufrufe am Objekt
  (Vorbereitung, Vorprüfung, Lesen, Journal-Teile, Schreiben, Rücklesen,
  Rückweg, Rechte, alter Wert, Caches, Sperre) gehen über ihn. Eine Art
  ohne Schreiber (Menü, Widget-Bereich, CSS, Option) schreibt
  kein Schritt; der Plan nimmt sie ohnehin nicht (`verdict()`), die
  Gesamtvorprüfung meldet sie als Befund. Grund: ein Vertrag je Art
  (Vertrag A), keine zweite Grenze.
- Ein Journal aus Zweig 8 ohne `object.kind` gilt als Post-Journal
  (`writer_of()`); Zweig 8 schrieb nur Posts.
- Kein Speichern eines Posts hier löscht eine Revision (in Z8 wird nichts
  gelöscht; Zweig 11, nach Codex-Runde 1): wo diese Site eine Zahl von
  Revisionen hält (`WP_POST_REVISIONS`, Filter `wp_revisions_to_keep`),
  löscht `wp_save_post_revision()` sonst die ältesten darüber. Für den
  eigenen Aufruf auf genau diesen Post gilt «alle behalten» (-1,
  `AB_MCP_Sync_Post_Writer::keeping_revisions()`, im allgemeinen Filter und
  im Filter seines Typs `wp_{$post_type}_revisions_to_keep`, den der Kern
  danach fragt; beide zuletzt, Codex-Runde 2, A7), vorwärts
  (`wp_update_post()`) und zurück (die Zeile), für Beiträge, Seiten und die
  Vorlagen und übrigen Typen aus Zweig 9b. Die Zahl kann die Grenze so
  übersteigen, bis ein späteres Speichern in wp-admin aufräumt; eine Site
  ohne Revisionen (0) bekommt keine. Ein neuer Post hat keine älteren.
  Anhänge legen keine Revisionen an (`wp_insert_post()` kehrt für ein
  Attachment vor `post_updated` zurück, wp-includes/post.php:5212), auch
  wo ein Plugin sie für Attachments meldet. Prüffall
  `SyncContentTest::testATakeOverOfAPageDeletesNoRevisionOfItWhereTheSiteKeepsANumberOfThem`.

## Post: Feldregel (Entscheid 28)

- Teil eines Schritts ist nur ein Meta-Schlüssel, dessen Werte zwischen
  Sollwert und Live-Post abweichen (`differing()`); ein Schlüssel, der auf
  beiden Seiten gleich ist, bleibt unberührt, auch ein geschützter
  Plugin-Schlüssel (`_yoast_…`, `_seo_title`). Vorher sperrte jeder
  Live-Post mit einem Schlüssel ausserhalb der Regel von Zweig 8 die
  Übernahme (`post:meta_rule`), also fast jede Seite mit Plugins. Prüffall
  `testAPluginKeyEqualOnBothSidesStaysUntouchedAndOneThatDiffersWaitsForARuleOfTheSite`.
- Ein abweichender Schlüssel fragt das Recht jeder Operation, die
  `write_meta()` für ihn ausführt (`meta_ops()`, die eine Stelle für das
  Schreiben und seine Rechte), über `map_meta_cap` am Live-Post: bleibt eine
  Zeile eine Zeile, `edit_post_meta` (`update_metadata()`); sonst
  `delete_post_meta`, wo Zeilen da sind (`delete_metadata()` entfernt alle
  Zeilen des Schlüssels), und `add_post_meta`, wo Werte zu speichern sind
  (`add_metadata()` je Wert). Vorher galt die Nettoanzahl der Zeilen: zwei
  Zeilen zu zwei anderen fragten nur `edit_post_meta`, und eine Regel, die
  `edit` gab, `add` und `delete` aber verweigerte, liess zwei andere Werte
  durch (Codex-Runde 1, A2; Prüffall
  `testTheRightsOfAKeyOfSeveralRowsAreTheOperationsTheWriteMakes`). Der
  Rückweg (`restore_meta()`, Zeile um Zeile roh) fragt seine eigenen
  Operationen (`restore_ops()`): `edit` für Zeilen beidseits, `add` für
  Zeilen, die der Schritt entfernte, `delete` für Zeilen, die er anlegte.
  Verweigert, sperrt der Post vor jeder Mutation mit `*:meta_without_rule`
  (Z8d, «Feldregel folgt mit Z8d»); das gilt für geschützte Schlüssel ohne
  Regel ihres Plugins. Gibt eine Regel der Site das Recht
  (`register_meta()` mit `auth_callback`, Filter `auth_post_meta_<key>`),
  geht der Schlüssel hin und zurück. Grund: Entscheid 28 wörtlich; die
  Metadaten-API fragt selbst kein Recht.
- Ein Schlüssel eines Page-Builders (`AB_MCP_Builders::markup_meta_refusal()`)
  braucht zusätzlich `unfiltered_html`, wie der Free-Meta-Schreiber, vorwärts
  (`precheck()`) und auf dem Rückweg (`restore_right()`, vor dem rohen
  `restore_meta()`): hat das Konto das Recht seit dem Lauf verloren
  (`DISALLOW_UNFILTERED_HTML`), bleibt der Teil `left` mit Grund und altem
  Wert wie bei jedem verweigerten Recht des Rückwegs (GitHub-Codex 1 auf
  free#138, P2; Prüffälle
  `testAPageBuilderKeyGoesBackOnlyWithTheRightToStoreUnfilteredHtml`,
  `testTheWayBackAsksTheRightsAtTheObjectAsTheForwardWriteDoesBeforeAPartGoesBack`).
  Term-Meta kennt diese Regel weder vorwärts noch im Free-Undo von Term-Meta
  (die Liste nennt Post-Meta der Builder); dort fehlt sie darum auch auf dem
  Rückweg nicht. Einen anderen Weg zu `restore_meta()` als über
  `restore_right()` gibt es nicht (`put_back()`).
- Ein Schlüssel mit dem Namen eines Zugangsdatums (B9) und ein Schlüssel
  der Gruppe B (`_edit_lock`, `_wp_old_slug`, …) ist nie Teil: nie
  gepackt, nie verglichen, nie geschrieben, auf keiner Seite.
- Neue Posts: Vor dem Anlegen gehen nur Schlüssel, deren Recht dem Recht
  am eigenen neuen Post folgt (nicht geschützt, ohne eigene
  `auth_post_meta_<key>`- oder `…_for_<type>`-Regel; `new_meta_allowed()`)
  und die Kern-Schlüssel mit eigener API; jeder andere sperrt den Post vor
  dem Anlegen (`post:create_with_object_meta`, Z8d). Unmittelbar vor jedem
  Meta-Aufruf fragt `write_part()` das Recht am inzwischen angelegten Post;
  verweigert, wird der Aufruf nicht gemacht, das Objekt weicht ab, bleibt
  als Rest (`residual`) und steht in der Antwort (Entscheid 28, «Fehler
  erst nach dem Anlegen»; Prüffall
  `testANewPostWithAPlainKeyGoesAndOneWhoseRightTheNewPostRefusesStaysAsARest`).
  Grenze C: Ein Filter von `map_meta_cap`, der für ein neues Objekt anders
  antwortet als `is_protected_meta()` und `has_filter()` vorhersagen,
  zeigt sich erst so.
- Serialisierte Werte: nur ein Array, das `serialize()` bytegleich
  wiedergibt (`meta_value()`); ein serialisierter Skalar (`b:1;`) oder ein
  Wert, den ein älteres PHP anders schrieb (`d:0.10000000000000001;`),
  sperrt `post:meta_rule` (Z8d). Grund: die Metadaten-API speichert
  `maybe_serialize()` des Übergebenen; der Wert läse anders zurück.
- `post:meta_spelling` und `post:term_order` bleiben gesperrt (Stufe jetzt
  Z8d): Zweig 9 bringt keine Feldregel für zwei Schreibweisen unter der
  Kollation oder für sortierte Zuordnungen; die Grenzen aus
  `GRENZEN-LAUF.md` gelten weiter. Die Schreibweisen-Sperre fragt jetzt
  die Schlüssel, die der Schritt schreibt (die abweichenden, dazu
  `_wp_page_template`, den die Zeile immer mitschreibt).

## Post: Beitragsbild

- `_thumbnail_id` geht über `set_post_thumbnail()` und
  `delete_post_thumbnail()` mit `edit_post` (Entscheid 28), der Wert über
  das Paar des Attachments (`post:reference_unmapped` ohne Paar). Vor dem
  Schreiben muss das Attachment hier ein Bild sein, das WordPress zeigt
  (`wp_get_attachment_image()`), sonst `post:thumbnail` (Z8): sonst
  entfernte `set_post_thumbnail()` das Beitragsbild statt es zu setzen.
- Grenze C (bis Zweig 10): Attachments sind noch nicht im Bestand, also
  hat kein Attachment ein Paar; der Bericht lässt einen Post mit
  Beitragsbild auf das Attachment warten. Der Weg über
  `set_post_thumbnail()` ist darum nur in der Unit-Suite belegt
  (`testTheFeaturedImageGoesThroughItsOwnApiToAnAttachmentWordPressShowsAsAnImage`).

## Post: Slug

- Die Vorprüfung rechnet den Slug, den `wp_insert_post()` speichern würde
  (`slug_refusal()`): ein `pending`-Post eines Kontos ohne Recht zum
  Veröffentlichen verliert ihn; ein veröffentlichter ohne Slug bekäme einen
  aus dem Titel; `sanitize_title()` (bei einem Update in der alten
  Fassung, wo der Post sie hat); `wp_unique_post_slug()` mit den Filtern
  des Kerns und der Plugins. Weicht er ab, sperrt `post:slug_collision`
  bzw. `post:sanitizer` (Z8) mit dem Slug, den WordPress speichern würde.
  Ein Entwurf behält seinen Slug wie im Kern (`wp_unique_post_slug()` gibt
  ihn für `draft`, `pending` und `auto-draft` unverändert zurück).
- Grenze C (konstruiert): Ein Post im Papierkorb, der den Slug hält
  (seit WordPress 5.5 bekommt ein Post beim Verschieben in den Papierkorb
  `__trashed`; so entsteht er nur mit einem Status `trash` beim Anlegen oder
  per SQL), sperrt den Schritt, in jedem Status ausser `trash`, auch für
  einen Entwurf: `wp_insert_post()` benennt ihn vor `wp_unique_post_slug()`
  für jeden Post mit Slug um, der nicht in den Papierkorb geht
  (`wp_add_trashed_suffix_to_post_name_for_trashed_posts()`,
  wp-includes/post.php:4884), eine Zeile eines fremden Posts (Prüffälle
  `testANewPageWhoseSlugAPostInTheTrashHoldsIsLockedBeforeAnythingIsWritten`,
  für den Entwurf `testTheSlugIsWhatWordPressWouldStoreOrTheStepIsLocked`).
  Vorher übersprang die Vorprüfung diese Frage für Entwürfe, und die
  Sperrzusage stimmte für sie nicht (Codex-Runde 1, C). Ein Entwurf ohne
  Slug benennt nichts um.
- Ein neuer Post, dessen Slug ein anderer Post seines Typs hält, ist meist
  ein Paar, das der Bericht als «auf beiden Seiten neu» vorschlägt
  (Identität Typ, Theme, Slug); die Sperre trifft die Fälle daneben
  (anderer Elternteil, Attachment mit dem Slug einer Seite, Filter).

## Post: Sanitizer vorab und Sperren der kanonischen Form

- `sanitize_post( …, 'db' )` prüft jetzt auch `comment_status`,
  `ping_status` und `post_mime_type`, `sanitize_meta()` jeden
  geschriebenen Wert; eine Abweichung sperrt `post:sanitizer` vor dem
  ersten Teil. Verglichen werden die Bytes, die WordPress speichern würde
  (`db_form()`: `maybe_serialize()`, ein Skalar als sein Text, ein Bool als
  `1` oder leer), nicht der PHP-Wert: `absint()` gibt für `'5'` die Zahl 5,
  gespeichert wird wieder `5`, nichts ändert sich (Codex-Runde 1, B3;
  vorher sperrte `!==` jeden numerischen Sanitizer; Prüffall
  `testASanitizerIsComparedByTheBytesWordPressWouldStore`). Ein unbekannter Hook, der erst beim Schreiben ändert
  (`updated_post_meta`), bleibt «geschrieben, abweichend» nach der einen
  Grenze von `GRENZEN-LAUF.md`.
- Was die kanonische Form einer Seite sperrt, sperrt auch der Schreiber:
  die Zeile des Pakets (`line_lock()`: Builder nach Entscheid 31,
  Zugangsdaten in Feldern, unlesbare Werte) und der Live-Post
  (`live_rule()` über `read_lock()`); ein Typ, den die Tabelle sperrt
  (Changeset, Entscheid 30; Schriften; Typen von Plugins), mit seiner
  eigenen Sperre und Stufe. Der Bericht hält solche Einträge schon zurück;
  der Schreiber prüft es unter der Sperre der Grenze noch einmal.
  WPBakery gesperrt, Kadence übernommen: Prüffall
  `testAWpBakeryPageIsLockedAndAKadencePageGoesOver`.

## Term (Entscheid 25, A4)

Die Art `term` meldet ein anderes Plugin an der Aktion
`ab_mcp_sync_writers` mit eigenem Schreiber an; dieses Plugin meldet sie
nicht mehr an. Die Grenzen des Schreibers (bis dahin dieser Abschnitt)
stehen dort in `includes/sync/GRENZEN-TERME.md`.
Der Schreiber ist in Pro.
Die Mutationseinträge mit dem Term-Schreiber als Ziel sind aus den Listen
hier genommen; ohne Nachfolger dort (Gründe in jener Datei):
`naht/n-nc-1265` und `naht-nachfolger/inhalte-plan-term-taxonomy`.
`struktur/a6-menu-meta-whole` steht seit Zweig 5 des Umzugs mit dem
Menü-Schreiber in der Liste der Struktur dort
(`test/mutation/lists/struktur.php`).

## Paket der Objekte: Status und B9

- Die Ergebnisse von `AB_MCP_Sync_Kind::export()` trugen keinen Status;
  die Prüfung auf B9 in `AB_MCP_Sync_Export::sort()` las einen fehlenden
  Schlüssel (PHP-Warnung `class-sync-export.php:437`, schon auf `a2e4fc3`)
  und griff nie. Seit Zweig 9 gibt `make_objects()` jedem Ergebnis den
  Status nach der Regel des Bestands (`AB_MCP_Sync_Inventory::status_of()`,
  dieselbe Stelle wie `entry()`); `sort()` lässt ein Objekt ohne Status
  draussen und zählt es als zurückgehalten (`needs: status`), `line()`
  macht aus einem Objekt ohne Status eine gehaltene Zeile ohne Hash und
  Inhalt (fail closed). Der Weg des Bestands (`make()` über
  `AB_MCP_Sync_Inventory::run()`) gab jedem Objekt schon über `entry()`
  seinen Status; dort war keine Lücke.
- Ins Paket kam dadurch nie ein Objekt mit dem Namen eines Zugangsdatums:
  einen Status `b9` tragen nur Optionen und Theme-Mods (die Options-Art,
  `bare()`), und diese Arten machen kein Paket von Objekten
  (`ab_mcp_sync_not_in_branch`); Posts und Terme kennen B9 nur je Einheit
  (eine Meta-Zeile mit dem Namen eines Zugangsdatums fehlt in Form und
  Inhalt). Prüffälle `testAnObjectWithTheNameOfACredentialNeverLandsInAPackageOfObjects`
  (Integration), `testAnObjectWithoutTheStatusOfTheInventoryIsNeverPackedAndOneNamedAsACredentialIsCounted`
  (Unit, ohne die Behebung rot).

## Paaren (Zweig «Paaren», P1 und P2)

- Umfang (§3): Eine Zeile mit dem Knopf «Take over the staging version»
  gibt es nur für eine Seite, einen Beitrag oder ein Bild, dessen Paar
  `unclear` ist und das nur auf diese Wahl wartet
  (`AB_MCP_Sync_Push::decidable()`); `uncertain` hat keinen Knopf, es gibt
  keinen Textvergleich und kein Sammel-Verwerfen, und die Wahl ist nur die
  Fassung von Staging (`choice` `live` ist eine Absage). Ein Konflikt eines
  aktiven Paars (B1) zeigt den Satz von «Bildschirm» A mit dem Weg über den
  KI-Assistenten, ohne Knopf; Konflikte ohne KI kommen mit «Paaren 2».
- Je Abholen kommen die Inhalte der ersten 20 solchen Zeilen
  (`AB_MCP_Transfer::CHOSEN`, F7b); die späteren zeigen keinen Knopf und
  sagen, zuerst die oberen zu übernehmen und dann erneut abzuholen, ihr
  Klick wird ohne Schreiben abgesagt
  (`testThePackagesWithoutThePieceRefuseItsClickUntilFetchingBringsIt`).
  Wer keine der ersten entscheiden will, erreicht die späteren nur über den
  KI-Assistenten.
- Gleich ist eng, aber nicht eindeutig (F2e): Zwei unabhängig angelegte
  Stücke, die in Art, Adresse, Sprache, Elternpfad und allem Verglichenen
  gleich sind, gelten beim Abholen als dasselbe und bekommen ein Paar
  `active`. Geschrieben wird dabei nichts; eine Wirkung hat das erst durch
  einen späteren Klick mit seiner eigenen Liste `effect`.
- Ein auf Staging in den Papierkorb gelegtes Bild (nur mit `MEDIA_TRASH`,
  Standard aus) kann ein Paar `unclear` bekommen, weil das Inventar den
  Status nur für Beiträge nennt (M1, F2d). Das entscheidet nichts: Der Plan
  der Wahl sagt ab (`post:in_trash` im Schreiber der Bilder), die Zeile
  hat keinen Knopf.
- «Take back» stellt nicht her (M2, F3e): was auf Live seither geändert
  wurde, einen Status, dessen Termin inzwischen abgelaufen ist, eine Seite
  der obersten Ebene bei einem Menü, das Seiten selbst ergänzt, und ein
  Paar, das inzwischen `unclear` oder `residual` ist. Wo die Rücknahme ganz
  gelingt, steht die Zeile wieder mit Knopf da; sonst die Zeile von A mit
  ihrem Hinweis. Die Zeile verspricht nicht mehr als die von A.
- Verwerfen auf der Seite gilt dauerhaft, aber begrenzt (M3, F7c, W3):
  `AB_MCP_Transfer::discard()` schreibt den Ausschluss in die Option
  `ab_mcp_sync_pairs_apart`, dann verwirft es über
  `discard_as_shown()`; sagt das ab, wird der Ausschluss wieder entfernt.
  Ein Abbruch dazwischen lässt höchstens einen Ausschluss zu einem Paar,
  das noch besteht, ohne Wirkung, solange es besteht. Mit dem 2001.
  Ausschluss (`APART_MAX`) fällt der älteste heraus: Dieses Paar wird beim
  nächsten Abholen wieder zugeordnet, wenn beide Objekte gleich sind
  (`active`, nichts geschrieben), oder steht als `unclear` wieder mit
  Knopf da; ohne Klick wird nichts überschrieben. Erreichbar nur mit 2000
  einzelnen Klicks; der Satz des Verwerfens («… each without a pair from
  now on.») verspricht kein «für immer». Über das Werkzeug Verworfenes
  merkt die Option nicht: Beim nächsten Abholen wird es wieder zugeordnet,
  wenn gleich.
- Nach dem Entscheid über ein Bild (M4) bleibt der gespeicherte Bericht,
  wie er war: Die Seite, die auf das Bild wartet, bleibt bis zum nächsten
  Abholen gesperrt, und ihre Zeile nennt beide Schritte («Decide the image
  "…" first (it is in this list), then fetch the state from staging
  again.»). Kein Schaden, ein Abholen mehr; ein im Klon gleiches Bild ist
  schon `active` und hält nichts auf. Das frische Nachrechnen von `held`
  kommt mit «Paaren 2»
  (`testAnImageHasItsOwnRowAndThePageThatWaitsNamesBothSteps`).
- Abweichung im Lauf: `AB_MCP_Sync_Run::create()` fragt
  `AB_MCP_Sync_Pickup::fetching()` statt der blossen Sperre des Abholens,
  weil der Klick diese Sperre selbst hält (`idle_for()`) und seinen Lauf
  darunter beginnt; ein Abholen, das die Sperre hält, sperrt einen Lauf
  weiter (`ab_mcp_sync_pickup_lock`).

## Nicht als Mutation geführt

- Die Weiche in `AB_MCP_Sync_Kind_Term::export()`, die eine andere Art von
  Termen als `term` mit `ab_mcp_sync_not_in_branch` abweist: seit Zweig 11
  hat die einzige solche Art, das Menü (`AB_MCP_Sync_Kind_Menu`), ihr
  eigenes `export()`, die Weiche ist darum unerreichbar und ihr Mutant
  gleichwertig (vorher `inhalte/export-term-only`, gestrichen nach der CI
  von free#141).
- `writer()` mit einer Art ohne Schreiber in `boundary()` (der Plan nimmt
  keine solche Art; die Gesamtvorprüfung ist geführt:
  `inhalte/engine-check-no-writer`). `revert_boundary()` erreicht einen
  solchen Schritt, wo ein Rückweg, geplant mit dem Schreiber, ohne ihn
  weiterläuft: Er schliesst `skipped` mit Marke, unverbraucht (siehe
  `GRENZEN-LAUF.md`, «Rückweg»; geführt in Pro: `naht/n-rueckweg`).
- Die Fehlerwege, wenn eine Zeile nicht lesbar ist (keine Test-Site
  verweigert das Lesen), und die Texte der Meldungen (AnswerWayTest).
- Die Reservierung der Sicherung eines neuen Terms (Grösse einer Marke).
- `live_key()` im Plan des Rückwegs (Post-ID und Term-ID im selben
  Zustands-Hash getrennt; ein gleicher Wert beider Räume in einem Rückweg
  lässt sich auf den Test-Sites nicht gezielt stellen).
- Zweig 9b (Liste `vorlagen`, `tests/mutation/gen/vorlagen.py`; eine eigene
  Liste, weil ihre Klauseln die von Zweig 9b sind und fast alle von
  `SyncTemplatesTest` gehalten werden): nicht geführt sind die Texte der
  Meldungen (der Name «keine Navigation», «zwei Navigationen desselben
  Datums» in `fallback_moves()`: dieselben Zeilen vor und nach dem Schreiben,
  so dass der Name das Urteil nicht ändert; ein Objekt ohne Term von
  `wp_theme`, das die Prüfung des aktiven Themes ohnehin sperrt), die
  Fehlerwege einer nicht lesbaren Zeile (`fallback_moves()`, `part_row()`,
  `pending_named()` bei einem fehlenden Paket), ein Objekt hier mit zwei
  Themes (`theme_refusal()` am Objekt hier: ein Paar dieser Identität lässt
  sich auf den Test-Sites nur mit Zeilen am Kern vorbei stellen) und die
  Art in `AB_MCP_Sync_Engine::viewable()` (ein Term hat keinen Status für
  die Stichprobe).
