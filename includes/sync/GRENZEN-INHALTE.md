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
  Verweigert, sperrt der Post vor jeder Mutation: mit `*:meta_refused`, wo
  eine Regel, ein Filter oder ein ausdrückliches Nein der Site verweigert
  (`meta_lock()`; die Karte nennt dann das Feld), sonst mit
  `*:meta_without_rule` (etwa ohne das eigene Recht von Rank Math).
  Grund: Entscheid 28 wörtlich; die Metadaten-API fragt selbst kein Recht.
- Seit `klick-felder-ohne-regel` (Entscheid der Steuerung 22.12.2026, für
  Klick und KI): Verweigert WordPress einen geschützten Schlüssel nur, weil
  niemand eine Regel dafür gemacht hat (`AB_MCP_Meta_Right::UNRULED`),
  genügt das Recht am Post; vorwärts, am neuen Post und auf dem Rückweg
  (`ops_right()`). Eine Regel (`register_meta()` mit `auth_callback`, Filter
  `auth_post_meta_<key>`), ein Filter und ein ausdrückliches Nein gewinnen
  weiter. Schlüssel von Rank Math verlangen dazu dessen Recht
  `rank_math_onpage_general`, wenn es eingerichtet ist. Terme bleiben, wie
  sie waren.
- Ein Feld, das es nur auf Live gibt (Entscheid der Steuerung 23.12.2026;
  Beiträge, Seiten und Anhänge, Klick und KI, geschützt und ungeschützt
  gleich; die eine Stelle ist `AB_MCP_Sync_Post_Writer::keeping()`): Es
  verschwindet nur mit dem Nachweis, dass es auf der Kopie entfernt wurde.
  Das Paar ist aktiv, seine Basis stammt aus einem gemeinsamen Stand (`push`
  oder `clone`), und Live ist seither unverändert (`base_live`). Ein mit
  `wp_site_pairs` bestätigtes oder im selben Klick neu gesetztes Paar
  (`proposal`) genügt nicht. Ohne Nachweis bleibt das Feld stehen, und der
  Rest des Beitrags geht mit. Vorher löschte die Übernahme ein
  ungeschütztes Feld, das ein Plugin auf Live erst später schrieb (etwa
  einen Besucherzähler), sobald der Beitrag auch auf der Kopie geändert war.
- Was so stehen blieb, und was ein Plugin auf Live beim Anlegen selbst
  schrieb, merkt sich das Paar mit Namen (`base_extra`, `live_only`), sonst
  sähe es beim nächsten Mal aus wie auf der Kopie entfernt. Der Name gilt,
  solange die Kopie das Feld nicht hat; der erste Schritt, der es von dort
  schreibt, streicht ihn, und danach verschwindet es mit Nachweis wie jedes
  andere. Er gilt auch nicht mehr, wenn es das Feld auf Live nicht mehr
  gibt, und nicht für eine neu erstellte Kopie, die eigene Paare bekommt.
  «Undo» gibt dem Paar die Namen von vorher zurück. Jede Übernahme schreibt
  die Liste, auch leer. Fehlt sie an einem Paar aus einer Übernahme
  (`push`), stammt es aus einer früheren Fassung, die sich nichts merkte:
  kein Nachweis, das Feld bleibt.
  **Grenze:** Hat die Person das Feld auf der Kopie selbst entfernt und hat
  sich Live inzwischen geändert, bleibt es auf Live stehen, ohne eigenen
  Satz; es bleibt dann auch bei jedem späteren Mal.
  **Grenze, vor allem auf dem Weg der KI:** Ein mit `wp_site_pairs`
  bestätigtes Paar gibt den Nachweis erst, nachdem ein erster Lauf den
  Beitrag geschrieben hat, auch wenn beide Seiten bei der Bestätigung gleich
  waren. Ein vorher auf der Kopie entferntes Feld bleibt darum auf Live,
  auch später. Beim Klick entstehen gleiche Paare beim Abholen (`clone`).
- Zählt nur die Kopie den Namen eines Felds zu den Zugangsangaben
  (`ab_mcp_redact_keys` dort), fehlt es in dem, was sie abgibt, ohne dass
  es jemand entfernt hat: Es bleibt auf Live (`b9` der Zeile).
- «Nur auf Live bleibt stehen» gilt für Felder von Plugins. Was WordPress
  selbst zum Beitrag oder Bild zählt und der Schreiber über einen eigenen
  Weg schreibt (`CORE_META`, `OWN_META`), geht wie der Text: Beitragsbild,
  Seitenvorlage und Alternativtext. Dort gewinnt die Kopie, auch wenn sie
  leer ist.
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
  gepackt, nie verglichen, nie geschrieben, auf keiner Seite. Auf dem
  Rückweg zählen die Zugangsangaben von jetzt (`restore_right()`): Heisst
  ein Schlüssel erst seit dem Lauf so, bleibt der Teil `left`.
  **Grenze:** Ein Schlüssel aus `CORE_META` oder `OWN_META` geht trotzdem
  zurück.
- Neue Beiträge und Seiten: Ihr Entwurf wird vor dem ersten Feld nach jedem
  Schlüssel gefragt (`precheck()`), darum sperren vor dem Anlegen nur
  Felder von ACF, wo ACF sie jedem anderen Werkzeug verweigert
  (`acf_keys()`; nicht für die Person am Klick, siehe «Felder von Advanced
  Custom Fields»), Schlüssel von Rank Math ohne dessen Recht und Schlüssel,
  deren Regel jedem nein sagt: `__return_false`, das `register_meta()` für
  einen geschützten Schlüssel ohne eigene Rechteprüfung einhängt. Geht der
  Beitrag nicht live (Entwurf, ausstehend, privat), fragt der Schritt erst
  vor jedem Feld; ein Nein hält dann den Klick an, wie jede Abweichung.
  **Grenze:** Sagt eine Regel mit eigener Prüfung erst am Entwurf nein,
  bleibt der Entwurf auf Live liegen, und der Beitrag wird nicht mehr
  angeboten.
- Was ein Plugin auf Live in derselben Anfrage in einen neuen Beitrag
  schreibt, während seine Zeile entsteht, ist keine fremde Hand
  (`write_parts()`): Ein Feld, das die Kopie nicht hat, bleibt und gehört
  zum Sollwert; gleicher Wert gilt als erledigt; anderer Wert bekommt den
  der Kopie. **Grenze:** Schreibt das Plugin sein Feld beim Veröffentlichen
  nochmals anders, ist der Beitrag vollständig öffentlich, gilt aber als
  abgewichen, und der Klick hält an. Vorhandene Beiträge bleiben streng.
- Neue Objekte anderer Art: Vor dem Anlegen gehen nur Schlüssel, deren Recht
  dem Recht am eigenen neuen Post folgt (nicht geschützt, ohne eigene
  `auth_post_meta_<key>`- oder `…_for_<type>`-Regel; `new_meta_allowed()`),
  bei Anhängen auch geschützte ohne jede Regel, und die Kern-Schlüssel mit
  eigener API; jeder andere sperrt den Post vor dem Anlegen
  (`post:create_with_object_meta`, Z8d). Unmittelbar vor jedem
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

## Nummern in den Feldern von Plugins

Regeln und Listen: `AB_MCP_Sync_Field_Refs`. Bekannte Felder werden umgerechnet, bei allen anderen bleibt ein
Beitrag oder Bild liegen, wenn eine Zahl auf der Kopie ein Objekt nennt, das hier ein anderes ist
(`*:possible_reference`). Nicht erkannt werden:

- Zahlen in anderer Schreibweise (`5|7`, `5.0`), Nummern als Schlüssel, Nummern in Blöcken fremder Bibliotheken
  (ausser dem Formular von Kadence Blocks, «Seiten mit Symbolen und Formularen»), Nummern von Benutzern und von
  Einträgen eines Menüs, Felder an Kategorien und Schlagwörtern.
- Ein Objekt ohne Paar, das die Kopie dem Konto nicht zeigt (fehlende Rechte): Seine Nummer steht nicht im Inventar.

Unnötig liegen bleibt ein Beitrag, wenn eine gewöhnliche Zahl zufällig die Nummer eines neuen Objekts ist (auf
jungen Websites möglich), oder die eines alten Objekts ohne Paar, das auf der Kopie umbenannt wurde oder keine
Adresse hat (ein Entwurf ohne Kurzname in der Adresse). Dasselbe gilt für eine kleine Zahl (Sterne, Preis), wenn das
Objekt mit dieser Nummer hier eine andere hat. Fehlt ein Paket der Serie, vom ersten bis zum letzten (Feld `series` im
Manifest), bleibt jede Zahl liegen, die kein Paar auflöst; der Assistent erfährt den Weg.

Als gleich gilt ein Objekt ohne Paar schon mit gleicher Art und Adresse, ein Bild mit gleichem Dateinamen: Luden beide
Seiten nach dem Kopieren je ein anderes Bild unter demselben Namen und derselben Nummer hoch, geht die Nummer live. Beim
Paar wird nur geprüft, ob sein Objekt hier noch da ist, in einem Status, den sein Schreiber selbst schreibt
(`STATUSES`). Nicht aufgefangen sind ausserdem:

- Hat ein Feld zwei Werte und ist nur bei einem nicht lesbar, was seine Zahl hier meint, kann die Ablehnung des anderen
  den Lesefehler verdecken: Das Feld bleibt so oder so liegen, die übrigen Stücke gehen weiter.
- Fehlen Pakete und nennt ein Feld auch eine Zahl mit einem Paar, liest der Assistent den allgemeinen Hinweis statt den
  auf die fehlenden Pakete.
- Ein Lesefehler auf der Kopie beim Packen, der ein Objekt auslässt: Die Serie gilt trotzdem als ganz.
- Eine Liste mit vielen tausend Nummern in einem Feld: Je nach Einstellung von PHP wird keine davon erkannt.
- Der Vergleich (nicht das Schreiben) kann zwei verschiedene Punktzahlen für gleich halten, wenn unter beiden Zahlen
  dasselbe Bild liegt.
- Ein zweiter Lesefehler der Paare gleich nach dem Anlegen eines Bildes bricht den Lauf ab: Das Bild steht hier, sein
  Paar fehlt.

## Felder von Advanced Custom Fields (Zweig «klick-acf»)

Ein Feld sind zwei Zeilen, der Wert (`bild`) und der Verweis auf das Feld (`_bild` = `field_…`), und die beiden gelten
überall als ein Ding. `AB_MCP_Sync_Acf` erkennt die Art nur am Verweis und liest den Wert auf beiden Seiten gleich;
`AB_MCP_Sync_Post_Writer::acf_refusal()` beurteilt vor dem ersten Schreiben immer beide Zeilen; das Journal hält die
Lesart fest (`acf`, `acf_was`), und «Undo» liest und schreibt damit, auch wenn ACF, die Feldgruppe oder ein Bild
inzwischen fehlt. ACF verweigert seit 6.8.11 jedem anderen Werkzeug seine Felder; die Ausnahme davon
(`AB_MCP_Sync_Acf_Right`) gilt nur für die Person am Klick und nur für das eine geprüfte Feld, nie für die KI.

Grenzen:

- Ein fremder Filter, der genau dann verweigert, wenn ACF es tut, ist von ACF allein nicht zu unterscheiden.
- Mit ACF Pro geht dort, wo ACF das Schreiben verweigert, kein geändertes Feld mit. Vor 6.8.11 verweigert ACF nichts:
  Dort gelten seine Felder als Felder ohne Regel, auch für die KI; die Nummern werden trotzdem umgerechnet.
- Eine Feldgruppe geht nicht mit. Gibt es sie nur auf der Kopie, oder ist sie dort eine andere, bleibt jede Seite
  liegen, die sie nutzt, auch wenn dort nur der Text geändert ist, bis beide Seiten ihre Felder gleich lesen.
- Haben beide Websites eine Feldgruppe seit dem Kopieren weiterentwickelt, überschreibt der Import auf der einen deren
  Fassung.
- Was in ACF eingerichtet ist (Feldgruppe, Feld, Beitragsart, Taxonomie, Optionsseite), zählt mit demselben Schlüssel und
  derselben Einrichtung auf beiden Websites nicht als Änderung: Verglichen wird ohne Datum und Verfasser
  (`AB_MCP_Sync_Identity::SETUPS`), denn der Import legt es neu an. Hat eine der Websites eine ältere Fassung von
  AlphaBridge, steht es weiter in der Liste. Optionsseiten gibt es nur mit ACF Pro; nicht gemessen. Haben die beiden
  schon ein aktives Paar, zählt eine Änderung allein des Datums weiter.
- `user`, `password`, `gallery`, `repeater`, `flexible_content`, `clone` und weitere Arten ausserhalb von `KINDS` bleiben
  liegen, wo sie geändert sind, auch in einer Gruppe; leer gehen sie mit, ausser `password`. Felder in einem Wiederholer
  gehen auch leer nicht mit.
- Eine Liste (`relationship`, mehrere Beiträge oder Kategorien, `page_link`) geht ganz mit oder gar nicht. Fehlt auf Live
  das Gegenstück eines einzigen Eintrags, bleibt die Seite liegen, wie bei einem einzelnen Bild auch dann, wenn die Liste
  unverändert ist. Ein Eintrag, den die Kopie selbst gelöscht hat, hält nur eine geänderte Liste auf.
- Nennt ein Feld einen Eintrag einer anderen Beitragsart als Beitrag, Seite oder Bild (ein Produkt, ein Teammitglied),
  bleibt die Seite liegen, wo das Feld geändert ist.
- Eine Kategorie, die es nur auf der Kopie gibt, legt der Klick nicht an; die Seite wartet und nennt sie.
- Felder, die sich gegenseitig nachführen (`bidirectional`), gehen zwischen Beiträgen mit. Bleibt die andere Seite aus
  eigenem Grund liegen, zeigt Live die Verbindung bis dahin nur auf der einen. Bei `taxonomy` bleiben sie liegen, wo sie
  einen Wert haben: Die andere Seite ist ein Feld der Kategorie, und das bringt kein Klick. Leer geht ein solches Feld mit
  wie jede andere Art ausserhalb von `KINDS`; das Feld der Kategorie auf Live nennt den Beitrag dann weiter.
- Nennen sich zwei neue Seiten gegenseitig, bleiben beide liegen (`*:mutual_references`, GRENZEN-LAUF.md), ob über ein Feld
  oder im Text. «Takeover» sagt bei der einen, wie es geht, und bei der andern, dass sie wartet (weiter unten, «Verweisen
  zwei neue Seiten aufeinander»).
- Liest eine der Websites mit einer älteren Fassung von AlphaBridge, bleibt jede Seite mit einem Feld in einer Gruppe oder
  einer dieser Arten liegen, auch wenn dort nur der Text geändert ist, bis beide dieselbe Fassung haben.
- Steht im geänderten Inhalt ein Block von ACF, bleibt die ganze Seite liegen.
- Ein Text oder WYSIWYG, das ein Bild nennt, das auf Live fehlt, hält seinen Beitrag auf wie der Inhalt, auch
  unverändert; ebenso ein Bildfeld, dessen Bild auf Live fehlt oder dort im Papierkorb liegt.
- Hat die Person auf Live nur den Wert oder nur den Verweis eines Felds seit dem Klick geändert, lässt «Undo» beide
  stehen.
- Zeigte der Verweis vor dem Klick auf ein Feld, das ACF auf Live nicht mehr kannte, und verweigert ACF dort das
  Schreiben, bringt «Undo» das Feld nicht zurück; Wert und Verweis bleiben beide, wie der Klick sie schrieb.
- Nicht gemessen: Secure Custom Fields, Felder an Bildern, Kategorien und Benutzern, eigene Beitragsarten, Felder mit
  Begriffen einer eigenen Taxonomie, ein ACF, das ein Theme mitbringt.

## Zähler der Seitenaufrufe

`AB_MCP_Sync_Exclusions` lässt die Zähler von fünf Plugins aus (dort mit Fassung und Datei): nie verglichen, nie
geschrieben, Live behält seinen Stand. `views` zählt nur auf einer Website mit einer Option von WP-PostViews
(`VIEWS_OPTIONS`); überall sonst ist es ein gewöhnliches Feld und geht mit.

- Auf einer Website mit WP-PostViews geht kein Feld `views` mit, auch kein eigenes und nicht der Verweis von ACF daneben.
  Die Option bleibt nach dem Abschalten des Plugins stehen; erst das Löschen des Plugins nimmt sie weg.
- Hat nur eine der beiden Seiten WP-PostViews, bleibt ein Feld `views` auf Live, wie es ist.
- Wer ein eigenes Feld `views` auf der Kopie entfernt, entfernt es damit auf Live nicht: Fehlt es in dem, was die Kopie
  bringt, kann dort auch das Plugin zählen. Ein Schreiber, der es nicht behält (Vorlagen, wiederverwendbare Blöcke und
  Menüpunkte in Pro), lässt sein Stück liegen.
- The Post Grid lässt seinen Feldnamen einstellen; erkannt wird nur der ab Werk.
- Ein selbst geschriebener Zähler in einem Theme, meist `post_views_count`, ist nicht erfasst; er geht mit wie jedes Feld.
- Visual Portfolio zählt an jedem Beitrag und jeder Seite neben den Besuchen auch die Wörter, bei jedem Speichern;
  beides bleibt je Website.
- Was Popup Maker beim Öffnen, Klicken und Absenden an einem Popup zählt (`COUNTS`), zählt nur dort nicht als Änderung;
  dasselbe Feld an einer Seite ist ein gewöhnliches. Der Schalter `enabled` und `data_version` werden verglichen, auch wo
  das Plugin sie selbst ergänzt.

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

## Platz für ein Paket (Zweig «Ablage»)

- Fehlt beim Holen der Platz, gehen nur eigene Pakete früherer Holen derselben Person; Pakete anderer Personen und von KI-Verbindungen bleiben bis zum Aufräumen (ein Tag), weil deren Bericht sie noch lesen kann (`AB_MCP_Sync_Import::make_room()`).

## Paaren (Zweige «Paaren», P1 und P2, und «Paaren 2», PW)

- Umfang (§3): Eine Zeile mit dem Knopf «Put the version from the copy live»
  gibt es nur für eine Seite, einen Beitrag oder ein Bild, dessen Paar
  `unclear` ist oder dessen aktives Paar einen Konflikt hat (auf beiden
  Sites geändert, seit es angeglichen ist; «Paaren 2») und das nur auf
  diese Wahl wartet (`AB_MCP_Sync_Push::decidable()`); die Wahl gilt nur
  dem Stück selbst, was mit ihm geht, behält seine Sperre, und das Werkzeug
  plant keinen Lauf eines Stücks (`single_item`), auch nicht mit Wahl.
  `uncertain` hat keinen Knopf, es gibt keinen Textvergleich und kein
  Sammel-Verwerfen, und die Wahl ist nur die Fassung von Staging (`choice`
  `live` ist eine Absage).
- Satz R auf jeder Zeile mit diesem Knopf, vor dem Knopf
  (`AB_MCP_Transfer_View::replaces_html()`): «The click replaces the
  version on the live site.» und die Frist, die die Bereinigung der
  Sicherung gibt: «That version is kept in the backup of this takeover for
  at least %d days; …» mit `AB_MCP_Sync_Schema::kept_days()` von
  `AB_MCP_Protected_Store::backup_days()`, derselben Quelle, aus der
  `keep_until()` die Frist jedes Abschlusses speichert (seit «alles
  übernehmen», Thomas 17.12.2026: Free 7, Pro 30, nie eine feste Zahl im
  Text). Gibt der Filter keine ganze Zahl (`null`), speichert der Abschluss
  keine Frist und die Bereinigung behält die Sicherung, solange der Lauf da
  ist; der Satz sagt dann 7 Tage, mindestens so lang. Der frühere Satz «If
  this takeover finishes, … until %1$d more takeovers have finished …» der
  Behebung am Ende von «Paaren 2» (B3, T2) entfällt. Ist der Titel der Seite
  auf Live ein anderer als der der Fassung von Staging, die die Zeile
  nennt, sagt der erste Satz, welche Seite der Klick ersetzt: «The click
  replaces the version on the live site, the page “%s”.» mit dem Titel auf
  Live (`live_title` in `AB_MCP_Sync_Push::effect()`, B1); bei gleichem
  Titel bleibt der Satz, wie er ist. Der Knopf ist nie Hauptknopf (`ab-btn
  ab-btn--ghost`; `testOnlyARowChangedOnBothSitesSaysSo`, PA-7, PA-8,
  `testAConflictWhoseTitlesDifferNamesTheLivePageItReplaces`).
- Datum («Datum», D2): Über Satz R nennt die Zeile, wann die Seite auf Live
  zuletzt geändert wurde («Last changed on the live site: %s.»), und
  darunter, wann auf Staging («Last changed on the staging site: %s.»),
  nur wo Staging ein geprüftes Datum gab (`modified` der Zeile von Staging,
  auf beiden Sites mit `AB_MCP_Sync_Rows::modified_at()` geprüft, auf Live
  in `AB_MCP_Sync_Push::staging_at()`); ohne Datum steht nur das von Live,
  nie ein Satz mit leerem Datum. Ein Staging ohne diese Version oder eine
  Bestellung ohne Ankündigung gibt kein Datum. Die Zeile sagt nie, welche
  Fassung neuer ist, und der Knopf bleibt Nebenknopf; auch «alles
  übernehmen» sagt es nicht, dort wartet jeder Konflikt auf seinen eigenen
  Knopf (Abschnitt «Alles übernehmen»; die Aussage «neuer» bei mehr als 5
  Minuten Abstand entfiel mit Variante 0). `modified` geht in keinen
  Vergleich, kein Paar, keinen Hash und keinen Formularstand (PA-9, PA-10,
  `testTheDateOfStagingComesOnlyWithTheAnnouncementAndStandsBelowThatOfLive`).
- N3: Der Klick auf einen Konflikt schreibt nur, wo der Konflikt am frisch
  gelesenen Paar noch gilt: `active`, `base_live` ungleich dem Hash von
  Live, `base_staging` ungleich dem Hash der Zeile von Staging (am Ende von
  `AB_MCP_Sync_Push::person_plan()`, nur ohne offenen eigenen Lauf; ein
  offener Lauf geht wie in «Paaren» über `goes_on_with()` weiter). Sonst
  wird nichts geschrieben, die Zeile hat keinen Knopf und nennt «Put this
  state live» als Weg. Ein Paar, das sich nicht lesen lässt, sagt
  mit seinem Fehler ab; ein fehlendes Item oder ein leerer Hash sagt ab und
  gilt nie als «ungleich»
  (`testTheClickOnAConflictWritesNothingWhereItsPlanNoLongerHolds`).
- «Keep the live version» gibt es nicht (§5 (1), W1 auf der Merkliste):
  Wer die Fassung auf Live behalten will, klickt nicht; die Zeile bleibt,
  bis Staging angeglichen und neu abgeholt ist, das Paar verworfen ist oder
  der KI-Assistent die Live-Fassung wählt.
- Je Abholen kommen die Inhalte der ersten 20 solchen Zeilen
  (`AB_MCP_Transfer::CHOSEN`, F7b); die späteren zeigen keinen Knopf und
  sagen «This gets its button once you have decided the ones above and
  clicked Put this state live again.» (T1); ihr Klick wird ohne Schreiben
  abgesagt
  (`testThePackagesWithoutThePieceRefuseItsClickUntilFetchingBringsIt`,
  `testTheRowAfterTheFirstTwentyConflictsWaitsForTheDecisionsAbove`).
  Wer keine der ersten entscheiden will, erreicht die späteren nur über den
  KI-Assistenten. Ein Konflikt jenseits der ersten 20 bekommt seinen Knopf
  erst, wenn frühere entschieden sind und neu abgeholt ist, nicht schon
  beim nächsten Abholen (§5 (5) nach Prüfstelle N2). Der Satz dieser
  Zeilen rät nicht zum Übernehmen und damit nicht zum Überschreiben der
  Fassungen auf Live (B2); der Satz «AlphaBridge has to look at the copy
  again …» bleibt den Stücken der Liste ohne Konflikt (nach der ersten
  Seite der Liste). Konflikte von
  Kategorien und anderem, das kein eigenes Stück ist, bleiben beim
  KI-Assistenten.
- «Alles übernehmen» (eigener Zweig, später) nimmt ein Stück mit neuerer
  Fassung auf Live nie mit; der Konflikt bleibt ein Klick je Zeile.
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
- Der Rückweg («Undo» in der Zeile, dort «Undo this change») stellt
  nicht her (M2, F3e): was auf Live seither geändert wurde, einen Status,
  dessen Termin inzwischen abgelaufen ist, eine Seite der obersten Ebene
  bei einem Menü, das Seiten selbst ergänzt, und ein Paar, das inzwischen
  `unclear` oder `residual` ist. Das gilt ebenso für die Fassung auf Live,
  die der Klick auf einen Konflikt überschrieben hat. Wo die Rücknahme ganz
  gelingt, steht die Zeile wieder mit Knopf da; sonst die Zeile von A mit
  ihrem Hinweis. Die Zeile verspricht nicht mehr als die von A.
- Die Sicherung der überschriebenen Fassung hält nur so lange, wie die
  Bereinigung sie behält (Entscheid 20): in Free jeder Abschluss mindestens
  7 Tage (`AB_MCP_Sync_Schema::kept_days()`, seit «alles übernehmen» auch
  ein gelungener), und darüber hinaus, solange er unter den letzten
  `KEEP_LAST` (3) gelungenen Abschlüssen ist; in Pro 30 Tage (Filter
  `ab_mcp_staging_backup_days`). Danach kann der Rückweg sie nicht mehr
  zurückholen. Satz R nennt nur die Frist, die `kept_days()` von
  `backup_days()` gibt, dieselbe, die der Abschluss speichert.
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
  ist nicht Teil von «Paaren 2» (nur PW) und bleibt offen
  (`testAnImageHasItsOwnRowAndThePageThatWaitsNamesBothSteps`).
- Folge von B3 (Behebung am Ende von «Paaren», Weg A): Die Elternseite
  eines Bilds, das auf dieser Site schon ist, bleibt beim Lauf eines
  Stücks draussen (Fall 1 an A in `AB_MCP_Sync_Single::place()`, `out`;
  `single.out` nennt sie). Das Bild bekommt seinen Knopf, seine
  Elternseite auf Live bleibt, wie sie ist; ein
  Bild, dessen Elternseite ein unklares Paar hat, geht darum mit den Eltern
  wie auf Live, statt auf die Wahl der Seite zu warten.
- Abweichung im Lauf: `AB_MCP_Sync_Run::create()` fragt
  `AB_MCP_Sync_Pickup::fetching()` statt der blossen Sperre des Abholens,
  weil der Klick diese Sperre selbst hält (`idle_for()`) und seinen Lauf
  darunter beginnt; ein Abholen, das die Sperre hält, sperrt einen Lauf
  weiter (`ab_mcp_sync_pickup_lock`).

## Alles übernehmen (Zweig «alles übernehmen», A1 bis A3)

- Was mitgeht (`AB_MCP_Transfer_All::goes_along()`, die eine Stelle): ein
  Stück der Liste «Changed on staging», neu auf Staging oder nur dort
  geändert (sein Paar `active`, Live wie bei der letzten Übernahme nach dem
  Hash des Paars), mit dem Stand seines Formulars und ohne Ergebnis; je
  Stück derselbe Plan und dieselben Schreiber wie der Knopf seiner Zeile
  (`AB_MCP_Transfer::take_over()`). Jede andere Zeile der ersten Seite zählt
  der Block über der Liste unter genau einem Grund (`choose()`, `WAITS`)
  mit seinem Weg.
- Jeder Konflikt wartet einzeln: Eine Zeile, die auf beiden Sites geändert
  ist (Konflikt eines aktiven Paars, unklares Paar), geht nie mit, wie
  immer ihre Daten stehen, und behält ihren Knopf. Grund: Das Datum gilt der
  Zeile der Seite (`post_modified_gmt`), nicht Meta, Begriffen oder der
  Bilddatei, die es nicht bewegen; es belegt also nicht, welche Fassung
  neuer ist. Der Nutzer entscheidet je Zeile mit ihrem Knopf.
- Nach einem Klon ohne Abdruck (unten, «Der Stand vor der Kopie») wird beim
  ersten Holen, was auf beiden Sites verschieden ist, ein unklares Paar
  (`AB_MCP_Sync_Pickup`, `same()`): Der Knopf nimmt das Neue, jede so
  geänderte Seite braucht ihren eigenen Klick (E3; der Block sagt die Zahl).
- Die ersten 50 (`AB_MCP_Transfer::PIECES`): Der Knopf nimmt nur die erste
  Seite der Liste; die weiteren zählt der Block unter `later` mit dem Weg
  «Put this state live», das die ganze Liste ansieht (AU-5).
- Zwei Stücke, die dasselbe Neue mitbringen (Messung (c)): Das erste nimmt
  es mit, das Neue kommt als eigenes Stück mit ihm an (`arrived`, kein
  eigener Lauf); das zweite wartet unter `next` auf das nächste Holen,
  weil sein Plan nach dem ersten absagen würde (`ab_mcp_sync_push_pair`).
- Ein Stück je Anfrage: `take()` und `back()` nehmen zuerst die Sperre der
  Ketten (`LOCK`, 300 Sekunden), dann geht genau ein Stück oder ein Lauf
  des Rückwegs. Die Seite schickt die nächste Anfrage selbst, solange die
  Kette in den letzten zehn Minuten weiterkam (`FRESH`); danach gilt sie
  als beendet, ihr Formular schreibt nichts, und «Put all live» steht für
  den Rest neu da (M2). Eine Absage vor dem Beginn oder ein offen
  bleibender Lauf beendet die Kette mit ihrem Satz (M1).
- «Undo all» nimmt nur die Läufe, die der Eintrag der Kette hält, den
  jüngsten zuerst, je Anfrage einen ganzen Lauf mit dem Stand, den die
  Seite zeigte (`back_of()`, beim ersten Klick verglichen und gespeichert);
  ein fremder Lauf dazwischen (Werkzeug oder andere Person) bleibt. Nicht
  zurück kommt: was seither auf Live geändert wurde (bleibt, wie es jetzt
  ist, ganz oder in den geänderten Teilen; der Lauf gilt als nur teilweise
  zurück); neue Bilder (bleiben als Rest, unter Medien löschen); neue
  Seiten und Beiträge gehen in den Papierkorb (dort wiederherstellen, nie
  endgültig gelöscht); ein Lauf, dessen Sicherungen nicht mehr da sind
  (`gone`), schon zurückgenommen oder nicht lesbar ist, wird gezählt und
  nicht genommen; eine neue Kategorie nimmt Free gar nicht erst mit
  (Fall 11 der Zeile), also auch nicht zurück (N1). Ist ein Lauf der Site
  offen, sagt «Undo all» mit seiner Nummer ab (N6).
- Die Frist: Jeder Abschluss behält seine Sicherung mindestens
  `AB_MCP_Sync_Schema::kept_days()` (Free 7, Pro 30 Tage), darüber hinaus
  nur unter den letzten `KEEP_LAST` (3); der Block nennt das früheste Ende
  der Läufe (`until`). Beginnt eine neue Kette, behält die Option jede
  ältere, deren «Undo all» noch einen Lauf mit Sicherung hat, der
  nicht ganz zurückgenommen ist (`kept()`, Beh-C A4); eine ohne Lauf oder
  ohne solchen verliert ihren Eintrag, der Rückweg je Lauf bleibt in seiner
  Zeile (AU-3 (8), AU-6).

## Der Stand vor der Kopie (Zweig «klick-anfangsstand»)

«Make a staging copy» hält auf Live fest, wie jedes Stück jetzt aussieht (der
Abdruck, `AB_MCP_Sync_Start`: Art, Unterart, Nummer oder Schlüssel, Hash,
canon, bei einem Widget-Bereich die Instanzen; nie Inhalte). Das erste Holen
von genau dieser Kopie macht daraus Paare mit den Fassungen von damals, und
die Entscheidtabelle weiss von jedem Stück, wer es geändert hat. Was trotzdem
nicht geht oder anders ist, als man erwartet:

- Kein Abdruck: Eine Kopie, die älter ist als der Knopf, die der Hoster ohne
  ihn anlegte oder die über den Verbindungscode kam, hat keinen. Gleiche
  Stücke werden Paare, ungleiche entscheidet die Person je Zeile. Eine Seite,
  die auf Live inzwischen gelöscht wurde, gilt dort als neu und kommt mit dem
  Klick zurück. Lässt sich ein Abdruck zweimal hintereinander nicht lesen,
  macht dieses Holen gar keine Paare, auch nicht für gleiche Stücke, und bei
  einem dauerhaft unlesbaren bleibt es bei jedem weiteren Holen so.
- Zwischen Knopf und Kopie: Der Ausweis gilt 24 Stunden. Was in dieser Zeit
  auf Live geändert wird, steht in der Kopie, aber nicht im Abdruck, und gilt
  als auf der Kopie geändert. Ändert Live dasselbe Stück danach nochmals,
  gilt es als auf beiden geändert: Die Rückfrage nennt es, und nach «Yes»
  ersetzt die ältere Fassung der Kopie die neuere von Live, obwohl auf der
  Kopie niemand daran war. «Undo» bringt sie zurück.
- Dasselbe Fenster, Live geht später genau auf die Fassung des Abdrucks
  zurück: Das gilt als auf Live nicht geändert, und der Klick bringt die
  Fassung aus dem Fenster. «Undo» hilft.
- Felder: `keeping()` (`AB_MCP_Sync_Post_Writer`) nimmt ein Paar aus dem
  Abdruck als Nachweis, dass die Kopie ein Feld hatte. Lässt ein
  Kopierwerkzeug ein Feld weg, sieht das aus wie auf der Kopie entfernt, und
  der erste Klick löscht es auf Live. Bei WP Staging und All-in-One WP
  Migration kam es in der Messung nicht vor.
- Eine Bilddatei, die das Kopierwerkzeug weglässt, ist keine Änderung der
  Kopie. Ein dort geänderter Alternativtext eines solchen Bilds wird darum
  nicht genannt und geht nicht live.
  Liefert jemand eine solche Datei auf der Kopie später nach, zählt das Bild
  dort als geändert. Hat Live dasselbe Bild inzwischen ersetzt, nennt die
  Rückfrage es als auf beiden geändert; nach «Yes» gilt die nachgelieferte
  Datei, «Undo» bringt die von Live zurück.
- Felder, die ein Plugin auf Live laufend selbst schreibt, machen einen auf
  der Kopie geänderten Beitrag zu «auf beiden geändert»; nach «Yes» gilt der
  Stand der Kopie, «Undo» bringt den von Live zurück. Ausgenommen sind die
  bekannten Zähler der Seitenaufrufe (unten); ein Zähler, den jemand selbst in
  ein Theme geschrieben hat (oft `post_views_count`), wird nicht erkannt.
- Nach dem ersten Holen gilt wieder die Zuordnung nach dem Namen: Wer auf der
  Kopie eine Seite durch eine neue mit derselben Adresse ersetzt, entscheidet
  beim nächsten Holen selbst. Eine Seite, die beim ersten Holen auf der Kopie
  im Papierkorb lag und auf Live gelöscht war, gilt nach dem
  Wiederherstellen als neu.
- Wechselt eine Seite auf Live nach dem Kopieren ihre Sprache oder ihre Art,
  passt der Abdruck nicht mehr zu ihr, und die Fassung der Kopie gilt als neu.
- Auf der Kopie gelöscht heisst nicht auf Live gelöscht: Die Seite bleibt
  live, die Karte zählt sie, und die Liste unter «Übernahme» sagt es (unten,
  «Was auf der Kopie blieb»).
- Vergleich mit der Adresse der Kopie: Stand die Adresse der Kopie schon vor
  dem Kopieren in einem Inhalt von Live, gilt dieses Stück als auf der Kopie
  geändert.
- Haben beide Sites die Unterseiten eines Stücks gleich geändert und nur eine
  das Eltern-Stück umbenannt, können die Unterseiten als auf beiden geändert
  gelten; die Rückfrage nennt sie.
- «Undo» einer Seite, deren alte Adresse auf Live inzwischen eine andere hat:
  Die Seite kommt zurück, die alte Adresse nicht.
- Eine Seite geht live, das geänderte synchronisierte Muster darin nicht: Es
  braucht AlphaBridge Pro und bleibt auf der Kopie; die Karte nennt es.
- Der letzte Schritt des Abdrucks liest das Verzeichnis aller Stücke auf
  einmal; reicht der Speicher einer sehr grossen Website dafür nicht, macht
  sie die Kopie ohne Abdruck. Wer nach dem Knopf doch den Verbindungscode
  nimmt, behält den alten Abdruck bis zu 180 Tage im geschützten Speicher.
- Bricht das erste Holen ab, nachdem es die Paare geschrieben hat, kann die
  Zahl «are the same on both sites» gleiche Stücke doppelt zählen.

### Plugins und Themes (Zweig «l1-einheiten-paaren»)

Der Knopf hält auch je Plugin, je Theme und die Themenwahl fest: Art, Name,
Prüfsumme je Teil (`AB_MCP_Sync_Start::units()`). Die Stufe «Paare» gibt ihnen
bei jedem Holen eine Grundlage (`units_made()`, `set_unit_base()` mit dem Beleg
`AB_MCP_Sync_Unit_Proof::of_report()`): auf beiden gleich den Stand von jetzt,
verschieden den Anfangsstand. Was bleibt und warum:

- Welche Hauptdateien eines Plugins laufen, bekommt nur dann eine Grundlage,
  wenn die Kopie das Plugin eingeschaltet hat (`turns_on()`: jede Hauptdatei,
  die auf Live läuft, läuft auch dort, und mindestens eine mehr) und Live noch
  so geschaltet ist wie beim Knopf; auch bei einem Paar von früher. Dann schaltet der
  Klick es ein, die Rückfrage nennt es, «Undo» schaltet es aus. Ohne Stand vom
  Knopf (Verbindungscode) bleibt der Schalter offen.
- Der Klick schaltet nie ein Plugin aus, auch nicht bei einem bestätigten Paar
  (Pro: `never_off()`): Kopierwerkzeuge schalten Plugins von sich aus aus, vor
  allem solche für Anmeldung und Sicherheit. Rückfrage und Liste sagen, dass es
  auf Live weiterläuft; eine neue Fassung seiner Dateien geht live. Läuft auf
  der Kopie nur eine von zwei Hauptdateien nicht, sagt die Rückfrage nichts, die
  Liste nennt das Plugin mit dem allgemeinen Satz. Schaltet Live seit dem Knopf
  selbst, bleibt es so, genannt. Wer eine Übernahme mit der Nummer des Eintrags
  verlangt (`wp_site_push`, accept), kann bei einem bestätigten Paar ausschalten.
- Der Knopf beim Hinweis (`AB_MCP_Put_Live_Plugin`) schaltet ein Plugin auf
  Live sofort aus oder ein, auf Wahl der Person. Er schaltet nur, was der
  jetzige Vergleich nennt, nie AlphaBridge selbst, und nicht, solange ein
  Klick, ein «Undo» oder ein Lauf der KI offen ist.
- Braucht ein laufendes Plugin das genannte («Requires Plugins»), steht dort
  kein Knopf zum Ausschalten, wie unter «Plugins» auch.
- Einschalten prüft die Website danach und nimmt es zurück, wenn sie nicht
  antwortet. Erreicht sich die Website selbst nicht, entfällt diese Prüfung,
  wie beim Einschalten unter «Plugins». Lässt sich ein abgestürztes Plugin
  nicht zurücknehmen, steht der Text der Prüfung da.
- Ein Ordner mit mehreren Hauptdateien gilt als ein Plugin: Der Knopf schaltet
  alle, die der Vergleich nennt.
- Steht die Rückfrage offen, während die Person ein Plugin für eine wartende
  Seite einschaltet, nimmt dieser Klick die Seite noch nicht mit, erst der
  nächste.
- Die Knöpfe an einer Seite (`AB_MCP_Put_Live_Post`) holen sie aus dem
  Papierkorb von Live zurück oder veröffentlichen den Entwurf, den ein Klick
  dort zurückliess. Beides nur für ein Stück, das «Takeover» jetzt nennt, und
  nicht, solange ein Klick, ein «Undo» oder ein Lauf der KI offen ist.
- Zurück kommt es mit dem Status von vorher. Kennt WordPress diesen Status
  nicht mehr, kommt es als Entwurf.
- Der dritte Knopf (`TRASH`) legt eine Seite oder einen Beitrag, die auf der
  Kopie gelöscht wurden und hier stehen blieben, in den Papierkorb von Live.
  Er löscht nie endgültig: Ohne Papierkorb gibt es ihn nicht. Es gibt ihn auch
  nicht für die Startseite, die Beitragsseite und eine Seite mit Unterseiten.
- Der Knopf zum Zurückholen steht nur einmal neben der Antwort. Nach dem
  Neuladen holt die Person die Seite im Papierkorb von wp-admin zurück, wo
  WordPress sie als Entwurf zurückgibt.
- «Undo» eines früheren Klicks holt eine so weggelegte Seite nicht zurück: Es
  gilt dem Klick, das Weglegen war eine eigene Tat danach. Die Karte sagt
  trotzdem «Your live site is as it was before.» Für diese Seite stimmt das
  nicht. So ist es auch, wenn jemand sie in wp-admin weglegt.
- «Undo» nimmt einen Entwurf nicht zurück, auch nicht, wenn ihn die Person
  inzwischen veröffentlicht hat. Er zählt dann als live.
- Das Paar einer solchen Seite bleibt ein Rest: Kein Klick nimmt spätere
  Änderungen der Kopie an ihr mit. Die Liste nennt sie, solange die beiden
  Fassungen verschieden sind, aber nur wenn der Lauf noch da ist, der den
  Entwurf machte.
- Der Link unter einem Satz, der einen Weg in wp-admin beschreibt
  (`AB_MCP_Put_Live_Way`), führt genau dorthin und ändert nichts. Ohne das
  Recht, ohne das Stück (gelöscht oder im Papierkorb) und ohne den Ort (ein
  Theme ohne Menüs) steht keiner; der Satz bleibt.
- Nennt eine Zeile der Karte mehrere Dinge, hat sie keinen Link; in der Liste
  «Stayed on the copy» hat jedes seinen eigenen. Ebenso wenig die Meldung von
  «Alles übernehmen», die mehrere Sätze in einer Zeile sagt.
- Welches Popup ausgeschaltet ist, weiss nur der Vergleich. Wird es erst nach
  der Rückfrage ausgeschaltet, fehlt der Link bis zum nächsten Klick auf «Put
  this state live». In der Antwort an eine KI steht die Nummer nicht.
- Zur Kopie führt der Link unter der Adresse der Verbindung, deren Schlüssel
  hier bestätigt ist; von der Kopie kommt nur die Nummer des Stücks. Keiner
  steht, wenn sicher ist, dass diese Kopie nicht mehr verbunden ist, und
  keiner, wenn WordPress dieser Website anderswo liegt als die Website: Wo es
  auf der Kopie liegt, ist dann nicht bekannt. Ob das Stück dort noch besteht
  und ob die Person es bearbeiten darf, sagt erst die Kopie; wer dort nicht
  angemeldet ist, meldet sich zuerst an.
- Zu den Einstellungen eines Plugins führt der Link nur für Yoast SEO und Rank
  Math, zu einem Formular nur für Contact Form 7 und WPForms. Die Seite ist
  die, die das Plugin selbst in wp-admin anmeldet: Läuft es hier nicht oder
  fehlt das Recht dazu, steht keiner. Bei Rank Math ist es «Titles & Meta»;
  einzelne genannte Einstellungen stehen dort unter «General Settings» oder
  «Sitemap Settings».
- Bei Elementor führt der Link in den Element Manager, sobald dort etwas
  ausgeschaltet ist, sonst zu den Funktionen in den Einstellungen. Ist beides
  zugleich der Fall, kann es der andere der zwei Orte sein.
- Ein solches Paar trägt ein Kennzeichen (`base_extra`, `clone`; `by_copy()`),
  auch nachdem ein Lauf es weitergeführt hat. Es entfernt nie etwas auf Live
  und stellt Dateien, die beide Seiten geändert haben, nie zur Wahl: Sie
  bleiben, genannt. Bestätigt eine Person die Dateien (`wp_site_pairs`), gilt
  ihr Paar wie jedes andere.
- «Undo» eines Tauschs (Pro): Liegen die alten Dateien nachweislich wieder da,
  geht das Paar auf seinen Stand von vor dem Schritt zurück, und der nächste
  Klick nimmt die Einheit wieder mit. Nur wo der Rückweg unklar endet, wird das
  Paar unklar; dann gilt die Einheit wie eine ohne Paar: genannt, kein Klick
  nimmt sie mit. Sind beide Seiten wieder gleich, hat sie beim nächsten Holen
  wieder eine Grundlage.
- Fehlt den Dateien der Kopie eine Hauptdatei, die auf Live läuft, bleibt das
  Plugin, bei jedem Paar.
- Gleiche Version (oder auf der Kopie keine lesbare), und der Kopie fehlen
  Dateien, die Live hat: Das gilt als vom Kopierwerkzeug weggelassen, auch
  wenn jemand dort daneben eine andere Datei bearbeitet hat. Die Einheit hat
  ihr Paar aus dem Anfangsstand, ihre Dateien gelten aber als offen, und sie
  bleibt, genannt; eine höhere Version auf der Kopie geht mit. Waren die
  Dateien bei einem früheren Holen auf beiden Seiten gleich, hat die Kopie sie
  gehabt; dann geht mit, was dort danach gelöscht wurde. Wer beim Bearbeiten
  auch die Version erhöht, dessen Einheit gilt als aktualisiert: Was ihr dann
  gegenüber Live fehlt, geht mit dem Tausch.
- Schreibt ein Plugin in seinen eigenen Ordner, gilt es als geändert: nur auf
  der Kopie, dann nennt es die Rückfrage; auf beiden, dann bleibt es.
- Ohne Anfangsstand (Verbindungscode, Kopie von vor dieser Fassung) bleibt,
  was beim ersten Holen verschieden ist, wie bisher. Dasselbe gilt, wenn die
  Einheiten beim Knopf nicht in `UNIT_CALLS` Aufrufen zu lesen waren oder ein
  Aufruf dabei abbrach.
- Zwischen Knopf und Kopie: Aktualisiert Live ein Plugin in dieser Zeit und
  die Person es danach auf der Kopie noch einmal, gilt es als auf beiden
  geändert und bleibt. Das nächste gleiche Holen löst es. Geht Live auf die
  Version des Anfangsstands zurück, gilt die Version aus dem Fenster als
  Änderung der Kopie; die Rückfrage nennt sie.
- Ein Widget-Bereich, den das Theme der Kopie nicht hat, bekommt sein Paar aus
  dem Anfangsstand. Läuft auf den zwei Websites ein anderes Theme, zählt er
  nie als Änderung der Kopie; bei gleichem Theme hat ihn jemand entfernt, er
  zählt und wird genannt. Ist nicht zu lesen, welches Theme läuft, ebenso.
- Was Live nach dem Kopieren gelöscht hat und die Kopie beim ersten Holen noch
  hat, bekommt sein Paar aus dem Anfangsstand und kommt mit keinem Klick
  zurück. Auf der Kopie unverändert: niemand nennt es, wie bei Inhalten; dort
  geändert: genannt, mit dem Weg. Ohne Anfangsstand (Kopie mit
  Verbindungscode, Umgebung beim Kopieren nicht gelesen, Stufe «Paare»
  übersprungen, Anfangsstand verbraucht) gilt der Vermerk von Live
  (`AB_MCP_Sync_Gone::units_here()`): Eine Website mit einer Kopie, oder die
  auf eine wartet, vermerkt jedes dort gelöschte Plugin und Theme mit der
  Zeit. Was seit dem Entstehen der Kopie gelöscht wurde, kommt mit keinem
  Klick zurück und wird immer genannt, denn ob die Kopie es geändert hat,
  sagt dann nichts. Kein Vermerk entsteht, wenn jemand den Ordner von Hand
  löscht (SFTP), und keiner zwischen dem Kopieren mit einem fremden Werkzeug
  und der Verbindung mit dem Code; dann gilt es wie bisher als neu auf der
  Kopie.
- Nach dem ersten Holen ist der Anfangsstand verbraucht (`used()`), `units()`
  kennt ihn danach nicht mehr. Eine Einheit, die beim ersten Holen kein Paar
  bekam (nicht ganz gelesen, gesperrt, Bericht ohne Umgebung), bekommt später
  nur noch eine Grundlage, wenn beide Seiten gleich sind.
- Was auf der Kopie gelöscht wurde, bleibt auf Live und wird genannt. Vor dem
  ersten Holen braucht es dafür zweierlei: den Anfangsstand und den Vermerk
  der Kopie (`AB_MCP_Sync_Gone::deleted_unit()`, WordPress meldet die Löschung).
  Fehlt ein Plugin nur, hat es vielleicht das Kopierwerkzeug weggelassen; dann
  sagt niemand etwas. Ebenso, wenn jemand den Ordner von Hand löscht (SFTP)
  oder löschte, bevor die Kopie verbunden war.
- Ein Must-use-Plugin der Kopie geht nie mit, weder ein geändertes noch ein
  neues noch ein gelöschtes, mit und ohne AlphaBridge Pro, auch nicht mit
  bestätigtem Paar: Hoster und Kopierwerkzeuge sperren oder verbergen eine
  Kopie damit oder halten sie vom Mailen ab. Es ist genannt, ein neues oder
  geändertes mit eigenem Grund (`must_use`), ein gelöschtes wie anderes, das
  auf der Kopie entfernt wurde (`removed`), und zählt nicht zu dem, was Pro
  mitnähme.
- Must-use-Plugins, Sprachdateien, Schriften und Dateien in uploads bekommen
  hier keine Grundlage.

### Was die Karte dazu sagt

- «Nur auf der Kopie» hat eine Zahl, `AB_MCP_Put_Live::remains()`, aus dem
  neuesten Bericht der Person, mit den Namen derselben Stücke; nach «Undo»
  steht keine, bis neu geholt ist. Was der Klick zählte, nicht brachte und
  der Bericht nicht nennt, kommt dazu.
- Nicht als Änderung zählt, was sich ohne eine Person ändert
  (`AB_MCP_Transfer::stayed()`, Pro fragt dieselbe Regel): Werte des Servers,
  Tabellen, andere Dateien in uploads, Optionen von Plugins und Optionen von
  WordPress ohne Feld auf einer Einstellungsseite. Eine von Hand geänderte
  Einstellung eines Plugins nennt die Karte also nicht.
- Dasselbe gilt für Widgets, die kein Besucher sieht: «Inaktive Widgets», die
  Widgets eines Bereichs, den es nicht mehr gibt, und ein Bereich, der auf
  beiden Websites leer ist oder fehlt. Nimmt Pro einen davon mit, zählt ihn die
  Rückfrage von Pro weiter als Änderung am Design. Lässt sich die Option eines
  Widgets auf der Kopie nicht lesen, kann sein Bereich als leer gelten und
  ungenannt bleiben. Ein Bereich eines Themes, dessen Name mit
  «orphaned_widgets» beginnt, wird nicht gezählt.
- Eine neuere Fassung von WordPress auf der Live-Website zählt nicht: Es
  aktualisiert sich dort von selbst.
- «Random base» (`wp_random_base`, ab WordPress 7.2) gilt wie die anderen
  Einstellungen der Permalinks: Sie geht nie mit, auf der Kopie geändert steht
  sie in der Liste. Ihr Feld zeigt WordPress nur, wo die zufällige
  Weiterleitung eingeschaltet ist. Wer sie auf der Kopie setzt und danach
  ausschaltet, liest den Hinweis auf Einstellungen → Permalinks, findet das
  Feld dort aber nicht. Auch eine Website, die von 7.2 auf eine ältere
  Fassung zurückging, kann die Zeile noch haben.
- Eine Einstellung, die jede Website für sich hat
  (`AB_MCP_Sync_Option_Schema::FIELDS`, etwa die Permalinks), zählt nicht,
  wenn nur die Live-Website sie geändert hat: Der Anfangsstand sagt, dass die
  Kopie sie noch hat wie am Anfang (`AB_MCP_Sync_Start::as_began()`). Fehlt er
  (Kopie mit Verbindungscode) oder ist er nicht lesbar, zählt sie weiter, und
  die Liste rät, sie auf der Live-Website zu setzen, auch wenn sie nur dort
  geändert wurde. So bleibt es auch bei der Sprache der Website, die der
  Anfangsstand nicht kennt. Hat die Einstellung ein Paar (über die KI), gilt
  dessen Grundlage, nicht der Anfangsstand.
  Dasselbe gilt für jede Einstellung des Themes (Art `theme_mod`) ohne Paar:
  Hat nur die Live-Website sie geändert oder entfernt, zählt sie nicht. Auf der
  Kopie geändert, auch wenn Live dieselbe änderte, dort neu oder ohne
  Anfangsstand zählt sie weiter.
- Eine Theme-Einstellung reist mit ihrem Wert, wenn keine Prüfung sie sperrt;
  im Paket steht er mit `serialize()` gepackt, das Kopfbild als Feldliste, ohne
  die Felder, die keine Einstellung sind (`theme_kept()`): Wer schreibt, behält
  diese von der eigenen Website. Auf ihrer Website bleiben, mit der Sperre
  `theme_mod:*`: was nach einem Schlüssel oder Kennwort aussieht
  (`theme_mod:key`), und was einen Ordner des Servers nennt (`theme_mod:path`).
  Beide bekommen kein Paar.
- Das Logo ist ein Stück der Website, die Option `site_logo`, bei jedem Theme:
  Gelesen wird, was WordPress zeigt, also ihre Zeile, und nur ohne sie
  `custom_logo` aus den Einstellungen des laufenden Themes
  (`AB_MCP_Sync_Kind_Option::shown_logo()`). Ein `custom_logo` neben der Zeile
  wird nicht verglichen. Hält es eine Adresse statt einer Nummer (Themes vor
  WordPress 4.5), bleibt es auf der Kopie. Schreibt der Schreiber der Optionen
  das Logo nicht (`AB_MCP_Sync_Engine::writes_logo()`, älteres AlphaBridge Pro),
  geht es mit keinem Lauf. Eine Kopie auf älterem Stand schickt es noch als
  Theme-Einstellung: Bis beide aktualisiert sind, kann es doppelt zählen.
- Was nach einem Schlüssel aussieht, sagen der Name, auch der eines Unterfelds
  (`KEY_WORDS`), und der Wert, auch in einem längeren Text. Felder einer
  Lizenz fehlen im Paket; steht eines in einem gepackten Text oder in JSON,
  bleibt die ganze Einstellung. Lieber zu viel: Eine
  Zahl unter einem solchen Namen bleibt auch, eine Farbe nur, wenn der Name keine
  nennt. Ein langes gemischtes Wort in einem Text bleibt ebenfalls, ausser es ist
  ein Dateiname oder steht in der Pfadangabe eines SVG-Symbols (`SVG_PATH`: nur
  die Zeichen eines Pfads, vom ersten Befehl an). An den 1942 Feldern einer Astra-Startvorlage trifft es keines.
- Schwärzt eine Website die ganze Option ihres Themes (`ab_mcp_redact_keys`),
  zählt sie als ein Zugangsdatum: Kein Feld daraus wird genannt oder verglichen.
- Theme-Einstellungen bekommen beim Holen je Feld ein Paar, offen oder nur mit
  dieser einen Sperre: aus dem Anfangsstand, auch einem, den eine frühere Fassung schon
  verbraucht hat (einmal, `AB_MCP_Sync_Start::late()`), sonst wo beide Websites
  gleich sind. Danach sagt die Grundlage des Paars, wer ein Feld geändert hat.
  Jede andere Sperre hält das Paar zurück, auch wenn der Anfangsstand das Feld
  noch ohne sie kennt. Kein
  Paar hat ein Feld, das ohne Anfangsstand schon beim ersten Holen verschieden
  war, und eines, das die Kopie beim ersten Holen nicht hatte. Setzt die Kopie
  ein solches später wieder, sagt der Anfangsstand, ob die Live-Website es
  seither entfernt hat (`AB_MCP_Sync_Start::settings_removed()`); liegt er nicht
  mehr (180 Tage), gilt es als neu.
- Ein Feld, das die Live-Website entfernt und die Kopie geändert hat, geht nie
  als neu. Die Karte rät, die Änderung auf der Live-Website zu machen, und nennt
  nur die Zahl («2 other items»), nicht das Feld.
- Haben beide Websites ein Feld gleich geändert, zählt es nicht, und das nächste
  Holen macht diesen Stand zur Grundlage des Paars
  (`AB_MCP_Sync_Pickup::alike_made()`). Nur für Theme-Einstellungen: Die Paare
  aller andern Inhalte behalten ihre alte Grundlage, bis ein Lauf sie schreibt.
- Ein Feld, das ohne Paar verschieden ist, nennt die Karte mit dem Satz, dass
  nichts zeigt, wo es geändert wurde, in der Zeile von WordPress wie in der des
  Themes (Astra, GeneratePress, Kadence).
- Gemessen am 28.12.2026 mit 2'000 Feldern (249 KB) gegen 3: Das
  erste Holen dauert 2,7 Sekunden länger, bei einer Kopie mit Verbindungscode
  2,9, jedes weitere 1,2 bis 1,4, das Zeichnen der Karte 0,1.
  Darum liest, wer ein Feld will, nur dieses: Mit der ganzen Zeile je Feld
  brauchten schon 300 Felder 4,6 Sekunden für ihre Paare, so 0,3.
- Themes, die Einstellungen in einer eigenen Option ablegen: Welche Option das
  ist und zu welchem Theme sie gehört, sagt eine Tabelle
  (`AB_MCP_Sync_Kinds::THEME_ROWS`; Astra, GeneratePress, die Palette von
  Kadence). Jedes Feld zählt wie eine andere Theme-Einstellung, eine Palette
  als Ganzes. Zu einem Theme ausserhalb der Tabelle schweigt die Karte wie zur
  Option eines Plugins. Weiss niemand, wer ein Feld ohne Paar geändert hat
  (Kopie mit Verbindungscode; ein Anfangsstand, der die Option noch als Ganzes
  kennt oder sie nicht lesen konnte), nennt sie es mit genau diesem Satz. Sie
  schweigt, mit einem Paar wie ohne, wenn das Theme auf der Live-Website nicht
  oder nicht mehr läuft (nach seinem Ordner; ein umbenannter Ordner zählt
  nicht).
- Ohne Einstellungen ist ein Theme, wenn die Zeile fehlt oder lesbar ist und
  keine hält (leer, `false`, bei einer Zeile mit einzelnen Feldern auch jeder
  Text): Die Felder der andern Website sind dann neu, ausser ein Paar oder der
  Anfangsstand sagt, dass diese Website sie entfernt hat. Lässt sich die Zeile auf
  einer der zwei Websites nicht lesen (ein Objekt darin, beschädigt, bei einer
  Palette auch ein Text, der kein JSON ist), wird keines ihrer Felder
  verglichen, auch nicht mit einem Paar
  (`AB_MCP_Sync_Decision::unread_rows()`). Ebenso ein einzelnes Feld, dessen
  Bild auf einer der zwei nicht abzufragen war.
- Was ein Theme oder WordPress unter den Einstellungen für sich notiert, ist
  keine Einstellung (`AB_MCP_Sync_Kinds::THEME_NEVER`, nach dem Namen, auch in
  einem Unterfeld; nicht in einem Text aus JSON). Ein Merker, der dort nicht
  steht und den ein Update des Themes selbst setzt, zählt mit. Der Import einer
  Startvorlage kann hunderte Änderungen zählen: Astra legte beim ersten
  Speichern einer frischen Website 1'942 Felder an.
- Auf der Kopie entfernte Theme-Einstellungen nennt die Karte nicht, auch mit
  einem Paar nicht: Dass ein Feld fehlt, sagt nie, dass jemand es entfernte. Eine
  Kennung über 191 Zeichen, mit Steuerzeichen oder ungültigem UTF-8 wird nicht
  verglichen und nicht gezählt; bei `astra-settings` bleiben für den Namen des
  Feldes 169 Zeichen.
- Eine Zeile mit Theme-Einstellungen wird als Ganzes gelesen. Beim Export von
  Hand beginnt mit ihr das nächste Paket, wenn sie das Paket über seine Grenze
  bringen könnte. Die Optionen verteilen sich dann auf mehrere Pakete, und eine
  auf der Kopie gelöschte heisst «nicht verglichen». Eine einzelne Zeile mit
  über 5'000 Feldern hält kein Paket: Der Export bleibt dort stehen.
- Ist die Kopie auf diesem Stand und die Live-Website auf einem
  Entwicklungsstand davor, scheitert das Holen, sobald die Kopie eine solche
  Option hat, bis die Live-Website aktualisiert ist. Umgekehrt schweigt die
  Karte zu diesen Feldern.
- Eine Website mit einem Kopfbild aus dem Customizer: WordPress legt
  `header_image_data` als Objekt ab. Nur dieses eine Objekt wird gelesen, nur
  in der Zeile des Themes und nur, wenn das Gelesene wieder dieselben Bytes
  gibt (`AB_MCP_Sync_Canon::theme_row()`). Jedes andere Objekt in den
  Theme-Einstellungen sperrt die Zeile weiter ganz, und die Karte schweigt zu
  allen ihren Einstellungen. Die Menüs und das zusätzliche CSS einer solchen
  Website werden nur gelesen, wenn die Schreiber der Live-Website sagen, dass sie
  eine solche Zeile schreiben (Regel `header_rows()` am Schreiber der Menüs und
  des CSS, `AB_MCP_Sync_Db_Kind::header_rows()`). Die Kopie, die meist kein Pro
  hat, liest sie, wenn die Live-Website das beim Abholen ankündigt
  (`AB_MCP_Sync_Order::HEADER_ROWS`). Sonst bleiben sie gesperrt wie zuvor: mit
  einem älteren Pro, mit einer Kopie einer älteren Fassung, und wo eine KI das
  Paket selbst holt (`wp_site_export` kennt die Ankündigung nicht). Ein neues
  Kopfbild zählt als zwei Änderungen: die Adresse und die Daten dazu.
- Bilder in den Theme-Einstellungen: Welche Zahl ein Bild ist, sagt eine
  Tabelle (`AB_MCP_Sync_Refs::THEME_IMAGES`), nach dem Namen der Einstellung,
  nicht nach dem Theme. Verglichen wird dort das Bild (seine Datei und
  Sprache), nicht seine Nummer. Eine Zahl in einem andern Feld bleibt eine
  Zahl. Einen Text, der als Ganzes die Adresse einer Datei unter dem
  Upload-Ordner dieser Website ist, vergleicht der Bericht weiter als Adresse;
  dazu nennt er das Bild mit genau dieser Datei. Kein Bild nennt er bei der
  Adresse einer andern Website (einem CDN, wenn es nicht als Upload-Adresse
  dieser Website eingestellt ist), einer verkleinerten Grösse, einer Datei,
  die zwei Bilder der Mediathek haben, und in einem Netzwerk von Websites,
  dessen Upload-Ordner er nicht kennt (`AB_MCP_Sync_Rows::uploads_url()`).
- Eine Theme-Einstellung mit demselben Wert auf beiden Websites zählt nicht,
  wenn eine der zwei kein Bild (mehr) dazu hat. Zeigt derselbe Wert auf jeder
  Website ein anderes Bild, sagt der Anfangsstand, ob die Kopie sie geändert
  hat; hat nur die Live-Website das Bild bearbeitet, zählt sie nicht. Fehlt der
  Anfangsstand, zählt sie. Liegt die Bilddatei zweimal in der Mediathek, ist
  nicht zu sagen, ob beide Websites dasselbe Bild zeigen: Ein solches Logo
  gilt als verschieden, auch wenn es dasselbe ist. Es zählt, wenn es auf der
  Kopie neu gesetzt wurde oder der Anfangsstand fehlt. Das alles gilt für die
  Karte: Der Bericht für den Assistenten (`wp_site_diff`) nennt eine solche
  Einstellung als verschieden, weil er sie ohne den Anfangsstand vergleicht.
- Ist nur eine der zwei Websites auf diesem Stand, können unveränderte Logos
  und Bildadressen als verschieden gelten, bei einem Kopfbild jede
  Theme-Einstellung, und Änderungen auf der andern Seite können ungenannt
  bleiben, in beiden Richtungen, bis beide aktualisiert sind. Bei einer Kopie
  von vor der Aktualisierung trägt der Anfangsstand dafür noch den alten
  Abdruck oder keinen; Abhilfe ist eine neue Kopie. Keine veröffentlichte
  Fassung kennt den Anfangsstand.
- Die fünf Logos von Kadence und `background-media` von Astra in der Tabelle
  stammen aus der Registrierung und der Konfiguration der Themes, nicht aus
  gespeicherten Werten.
- Geschrieben wird keine Theme-Einstellung. Wer sie später schreibt, schreibt
  Nummern nur nach dieser Tabelle um. Eine Bildnummer über 0 ohne bestätigtes
  Ziel auf der Live-Website hält ihre Einstellung zurück, auch an einer Stelle
  der Tabelle; ist das Bild gepaart, muss dort die richtige Fassung liegen.
  Dasselbe gilt für Bildadressen. Eine Zahl ausserhalb der Tabelle geht nur
  mit, wenn sie auf der Kopie kein Objekt mit einer andern Nummer nennt
  (`AB_MCP_Sync_Field_Refs::stays()`). `header_image` und `header_image_data`
  gehen zusammen. Er schreibt nur in Optionen seiner eigenen Tabelle, denn der
  Eingang fragt sie nicht, und lässt der Live-Website die Unterfelder, die
  keine Einstellung sind (`theme_kept()`). Trägt ein Feld ein Kennwort, dessen
  Name nichts sagt (etwa `gmap_id`), hält es heute nur die Sperre jeder
  Theme-Einstellung zurück; vor dem Öffnen neu ansehen.
- Die Zahl neben «Get Pro» lässt weg, was Pro sicher nicht mitnimmt: ein
  Plugin oder Theme, das neu dazukommt oder dessen Dateien sich ändern, wenn es
  auf der Kopie älter ist oder seine Version fehlt oder sich nicht lesen lässt,
  eine andere Datei des Codes, die beide Websites geändert haben, und einen
  Widget-Bereich, eine Einstellung oder das zusätzliche CSS, das die
  Live-Website noch nicht hat. Wird ein Plugin nur ein- oder ausgeschaltet, das
  Theme gewechselt oder eines von beiden entfernt, zählt es ohne Blick auf die
  Version mit. Die Zahl ist in drei
  seltenen Fällen noch zu hoch: Widgets, die auf der Live-Website dazukamen oder
  wegfielen, ein neuer Menüeintrag, den die Live-Website vielleicht schon hat,
  und ein Konto, das Dateien nicht ändern darf. Nimmt Pro einen neuen
  Widget-Bereich mit dem Wechsel des Themes mit, ist sie zu tief.
- Ist WordPress auf der Kopie neuer als auf der Live-Website, geht nichts
  live, bis die Live-Website aktualisiert ist; das Holen sagt es. Umgekehrt
  geht es: Was nur die neuere Live-Website kennt, zählt nicht als Änderung.
- Ein mu-Plugin, das ein Kopierwerkzeug auf der Kopie anlegt, zählt als eine
  Änderung, ohne Namen.
- Ein neuer Menüeintrag, den nur die Kopie hat, heisst ohne Pro bloss «menu
  item»; ein umbenannter trägt den Namen von Live. Gleiche Bezeichnungen
  nennt der Satz einmal.
- Mit Pro gilt jede geschriebene Einstellung als sichtbar: Geht nur eine
  live, die kein Besucher sieht, sagt die Karte trotzdem «Live.».
- Eine Seite, die live öffentlich und auf der Kopie auf Entwurf gestellt ist:
  Die Rückfrage sagt «stays unpublished», am Ende steht richtig «Live.», denn
  Besucher sehen, dass sie weg ist.
- Die Namen von Widget-Bereichen, Plugins und Themes kommen von dieser
  Website, wie wp-admin sie zeigt; steht dort eine Zugangsangabe im Namen,
  steht sie auch auf der Karte (nur für Administratoren).
- «What belongs together on both sites» zeigt Kategorien und Schlagwörter auch ohne Pro, obwohl Free
  sie nicht schreibt.
- Schreibt ein Plugin auf Live beim Anlegen eines Beitrags ein Feld, dessen
  Name als Zugangsangabe zählt (endet etwa auf `token`), geht der neue
  Beitrag live, und «Undo» legt ihn nicht in den Papierkorb; die Karte sagt
  es.

### Eine Kopie mit WP Staging

WP Staging verlangt auf der Kopie für jede Seite eine Anmeldung, auch für den
signierten Abruf von Live. `AB_MCP_Sync_Copy::behind_login()` nimmt über den
Filter von WP Staging (`wpstg.frontend.allowRestRequestWithoutLogin`) genau
drei Adressen davon aus, nur auf der Kopie (Rolle Staging) und nur, wenn
WordPress wirklich diese Adresse ausliefert: `/alphabridge/v1/staging-order`
und `/alphabridge/v1/staging-package`, die nur mit der Unterschrift von Live
antworten, und `/alphabridge/v1/mcp`, das den Schlüssel der KI prüft. Ohne
gültigen Ausweis antwortet jede mit ihrer Absage und ohne Inhalt.

- Das Anmelden einer KI im Browser (`/oauth/…`) geht auf einer solchen Kopie
  nicht, nur die Verbindung mit einem Schlüssel.
- Geprüft mit einer nachgebauten Sperre nach dem Code von WP Staging 4.25.0,
  nicht mit dem Plugin selbst.

## Was auf der Kopie blieb (Zweig «klick-liegengeblieben»)

Eine Auswahl, drei Leser: `AB_MCP_Transfer::unpaired()` gibt jedem Stück seinen Grund (`why_stays()`), und
`AB_MCP_Put_Live::remains()` gibt daraus die Stücke, die ein Klick auf der Kopie lässt, an die Karte, die Rückfrage und
die Liste «Stayed on the copy». Die Rückfrage nennt mit Namen, was auf Live neu entsteht und was dort ersetzt wird;
ihr Ja gilt für genau diese Stücke.
Eine Seite, ein Grund, eine Stelle: Nennt schon die Zeile unter «On both sites» den Grund, steht das Stück nicht auch
in der Liste; Rückfrage und Karte zählen es weiter.

Ob ein Stück auf der Kopie entfernt wurde, sagt eine Stelle: `AB_MCP_Sync_Start::removed()`, gerechnet am Ende jedes
Berichts, für Stücke mit und ohne Paar. Der Satz dazu rät, es auf Live selbst zu entfernen, darum gilt: im Zweifel
schweigen. Genannt werden nur Seite, Beitrag, Bild, Menü und Menüeintrag, die auf der Kopie nachweislich fehlen oder dort
im Papierkorb liegen und auf Live noch dieselben sind. Eine nicht ganz gelesene Art, eine zurückgehaltene, gesperrte oder
unlesbare Zeile und etwas anderes unter derselben Nummer gelten als vorhanden. Seiten, Beiträge, Bilder und
Menüeinträge teilen sich ihre Nummern: Hält der Export auch nur ein Stück irgendeiner Beitragsart zurück, gilt keines
von ihnen als entfernt (ausser bei den Zwischenständen des Customizers, die er immer zurückhält). Was vor dem ersten
Holen entfernt wurde, hat kein Paar; davon bleiben Art, Nummer und Prüfsumme aus dem Abdruck, und jedes Holen streicht,
was es nicht mehr belegt.

Grenzen:

- Ohne Abdruck (Verbindung mit dem Code, Live ohne geschützte Ablage) sagt niemand, was vor dem ersten Holen entfernt
  wurde; es zählt als nur auf Live geändert.
- Ändert jemand auf Live ein Stück, das auf der Kopie vor dem ersten Holen entfernt wurde, liest niemand mehr davon. Bei
  Bildern gilt das auch mit Paar: Unter derselben Nummer kann ein anderes Bild liegen.
- Lässt ein Kopierwerkzeug eine ganze Beitragsart weg, gilt nichts davon als entfernt; darum liest auch niemand davon, wer
  vor dem ersten Holen den letzten Beitrag löscht. Lässt es nur einzelne Seiten oder Menüeinträge weg, nennt die Liste
  sie als «auf der Kopie entfernt», obwohl niemand sie entfernt hat, und der Satz rät, sie auf Live zu entfernen, wenn
  man sie nicht mehr braucht.
- Ersetzt jemand auf Live nach dem letzten Holen ein Bild unter derselben Nummer, steht bis zum nächsten Holen noch der
  alte Hinweis, mit dem Namen und dem Link des neuen Bilds.
- Ein entferntes Stück ohne Titel erscheint nur als «1 weiteres Element», ohne Link.
- Ein Bild im Papierkorb der Kopie (nur mit `MEDIA_TRASH`) gilt als vorhanden.
- Wer auf der Kopie das letzte Bild oder das letzte Menü entfernt, liest nichts davon: Ohne ein Stück dieser Art sagt
  das Paket nicht, dass sie ganz gelesen wurde. Dasselbe gilt für eine Art, die sich auf einer sehr grossen Website über
  mehr als ein Paket verteilt (je 4000 Stücke). Beides gilt auch für Stücke mit Paar.
- Ein Widget-Bereich gilt nie als entfernt, und ein daraus entferntes Widget nennt niemand: Ein anderes Theme auf der
  Kopie nimmt Bereiche weg und verschiebt Widgets, ohne dass jemand etwas entfernt. Die Liste nennt den Bereich und sagt,
  dass man die Änderung auf Live selbst macht.
- WordPress gibt die Nummer eines gelöschten Widgets dem nächsten neuen. Verschoben ist ein Widget darum nur, wenn auch
  sein Inhalt der von Live ist (Prüfsumme je Widget, `widgets` in der Zeile; das neue steht als `anew` im Eintrag seines
  Bereichs). Wer eines verschiebt und dabei ändert, hat es für den Bericht entfernt und neu gemacht. Eine Kopie mit einer
  Fassung ohne diese Prüfsumme, ein gleich gebliebenes neues Widget und ein Bereich, den auch Live geändert hat: wie
  verschoben, beide Bereiche bleiben.
- Bei einem Menü sagt die Liste, was daraus entfernt wurde; entfernt die Person dasselbe auf Live, ist die Sperre beim
  nächsten Klick weg. Den Rest des Menüs überträgt nur AlphaBridge Pro.
- Ein vor dem ersten Holen entfernter Menüeintrag steht allein in der Liste, sein Menü nicht: Es ist nicht gesperrt.
- Ein Menüeintrag ohne eigene Beschriftung trägt den Titel der verlinkten Seite, auch wenn das Konto diese Seite nicht
  lesen darf.
- Eine Seite, auf beiden Sites neu und verschieden, hat keinen Knopf; die Liste sagt dort, dass man sie auf Live selbst
  ändert.
- Kategorien und andere Teile, die Free nicht schreibt, bleiben auf der Kopie; ein neuer Beitrag geht ohne sie live.
- «This waits for …, which has to go live first» steht nur, wo das Genannte in der Liste steht oder dort auf einen Entscheid wartet. In einer
  langen Liste kann es erst auf einer späteren Seite stehen.
- Verweisen zwei neue Seiten aufeinander, bringt der Klick sie nicht zusammen: Bei der einen steht der Weg (jeden Verweis
  auf der Kopie herausnehmen, klicken, wieder eintragen, nochmals klicken), bei der andern, dass sie auf die erste wartet.
  Das steht nur, wo beide auf derselben Seite der Liste stehen und keine noch auf etwas Drittes wartet; sonst, und bei
  drei Seiten im Kreis, steht bei jeder weiter «This waits for …, which has to go live first». Sie heissen dort wie in der ganzen Liste: mit
  dem Namen aus der Adresse, denn ihr Inhalt wird nie geholt, solange sie keinen Knopf haben.
- Was der nächste Klick nehmen kann, zählt die Karte mit; die Liste nennt es nicht, denn es hat oben seinen Knopf, bei
  mehr als 50 vielleicht erst auf einer späteren Seite.
- Hat eine liegengebliebene Seite ihre Zeile auf einer späteren Seite der Liste, steht eine neue mit ihrem Namen aus der
  Adresse da, nicht mit dem Titel, ausser ihr Inhalt ist schon geholt. Eine, die es auf Live schon gibt, steht mit ihrem
  Titel von Live da, wo das Konto sie lesen darf. Der Grund ist der, den der letzte Klick fand; hält der Bericht sie zurück
  oder kam ihre Datei nicht mit, steht dort der allgemeine Satz, und den genauen nennt ihre Zeile.
- Je Grund stehen zehn Stücke offen da und bis zu 500 weitere hinter der Zeile «and … more» (`STAYED_MORE`); was darüber
  hinausgeht, nennt die Liste nur als Zahl.
- Was ein Klick bringt, sagt eine Stelle, `AB_MCP_Put_Live::going()`; Rückfrage, Karte und Liste lesen sie. Alles andere
  zählt zu «will not go live» und geht in diesem Klick auch dann nicht live, wenn seine Sperre unterwegs fällt; erst die
  nächste Rückfrage zählt es zu dem, was live geht. Eine Ausnahme: War die Datei eines neuen Bildes beim ersten Holen
  nicht lesbar und kommt sie mit, wenn derselbe Klick noch einmal holt, geht das Bild in dieser späteren Runde mit der
  neuen Unterseite live, die es braucht und auf ihre neue Elternseite wartete, obwohl die Rückfrage es zu dem zählte, was
  bleibt.
- Nicht bekannt ist vor dem Klick, was erst sein eigener Lauf findet (eine Seitenvorlage, die auf Live fehlt, eine belegte
  Adresse), und eine Bilddatei, die nicht mitkam, jenseits von zwei getrennten Grenzen: Geprüft sind die ersten 50 Stücke
  (`AB_MCP_Transfer::PIECES`) und von dem, was beide Websites geändert haben, die ersten 20 (`CHOSEN`). Was darüber liegt,
  zählt die Rückfrage zu dem, was live geht.
- Bei mehr als 50 Stücken gilt eine fehlende Bilddatei nur auf der Seite der Liste als erkannt, auf der das Bild steht;
  auf einer anderen fehlt das Bild unter «Stayed on the copy», als könnte der nächste Klick es nehmen.
- Kommt das «Yes» zehn Minuten nach der Rückfrage oder später (`AB_MCP_Transfer_All::FRESH`), holt derselbe Klick neu und
  geht nur live, wenn sich genau dieselbe Rückfrage ergibt (`AB_MCP_Put_Live::binds()`: alles, was sie sagt, und die
  Fassungen beider Websites). Im Zweifel steht sie neu da, auch wenn sie gleich lautet, etwa nach einem anderen Lauf oder
  wenn eine schon gezählte Seite noch einmal geändert wurde. Mit ihrer Fassung gebunden sind die Seiten, Beiträge und
  Bilder, die nur die Kopie geändert hat, auch die zurückgehaltenen: Ein neuer Titel an einem solchen Bild, das bleibt,
  fragt also noch einmal. Von dem, was beide Websites geändert haben, gilt das nur, wo der Bericht es nicht schon selbst
  sperrt: Ein neuer Titel an einem dort gesperrten Bild fragt nicht noch einmal. Alles andere, was auf der Kopie bleibt,
  ist nur mit Zahl und Grund gebunden.
- Wer die Seite während dieses Holens schliesst und innert zehn Minuten nach dem letzten Fortschritt wiederkommt, bestätigt
  nicht noch einmal: Der Klick geht weiter, sobald die Karte offen ist und die Seite ihre Schritte selbst sendet (mit
  JavaScript), sonst mit dem Knopf. Wer später kommt, klickt neu und wird wieder gefragt.
- Ein zweiter Klick auf «Put this state live» lässt eine Rückfrage stehen, die noch keine zehn Minuten alt ist; eine andere
  Person wird so lange abgewiesen. Steht sie länger, ersetzt sie der nächste Klick, auch der einer anderen Person. Ein «Yes»
  auf die alte sagt dann, die Seite sei veraltet oder es habe sich etwas geändert, auch wenn der andere Klick nichts
  schrieb; solange der Klick einer anderen Person noch läuft, meldet es diesen.
- «Putting live… 1 of 3» und «Stopped after 1 of 3 changes» zählen weiter alle Stücke des Berichts, auch die, von denen die
  Rückfrage sagte, dass sie bleiben; Mitgebrachtes (eine neue Kategorie) zählen sie nicht.
- Der Entwurf eines neuen Beitrags, der nicht ganz live ging, steht nur beim Klick, der ihn anlegte, auch nach einer Pause
  dieses Klicks, und nur, solange er auf Live ein Entwurf ist. Liess derselbe Lauf mehrere, fehlt der Link.

## Mailadressen mit der Domain der Kopie (Zweig «klick-mailadressen»)

Verbreitete Kopier-Plugins schreiben mit der Adresse der Website auch «@domain» um: aus info@shop.example.com wird auf
der Kopie info@staging.shop.example.com. Darum gilt «@» mit genau der Domain der Kopie beim Vergleichen und beim
Schreiben auf Live als «@» mit der Domain von Live, beide ohne «www.», Port und Ordner; bei gleicher Domain gilt nichts.
Eine Regel für beide Orte: `AB_MCP_Sync_Canon::mail_rule()` und `mail_cuts()`, gefragt in `text()` (nur beim Export der
Kopie) und in `AB_MCP_Sync_Refs::rewrite_text()`. Live liest sich selbst nicht so. Die einzige Ausnahme ist das erste
Holen (`AB_MCP_Sync_Pickup::pairs_made()`): Nennt Live selbst eine Adresse mit der Domain der Kopie, etwa die der
Agentur, auf deren Website die Kopie liegt, erkennt es damit, dass auf der Kopie niemand etwas geändert hat. Ein Bild,
dessen Datei der Kopie fehlt, liest es dafür nicht noch einmal; es könnte nie gleich sein.

Grenzen:

- Das erste Holen erkennt den Fall der Agentur nur mit Abdruck («Der Stand vor der Kopie»). Ohne ihn, also nach einer
  Verbindung mit dem Code, wartet eine solche Seite auf einen Entscheid, obwohl sie niemand geändert hat.
- Derselbe Fall trifft auch eine Kopie in einem Ordner der Hauptdomain (`https://example.com/test`), wenn Live auf
  einer Subdomain liegt (`https://shop.example.com`): Die gewöhnliche Kontaktadresse hat dann die Domain der Kopie.
- Wird genau dieser Beitrag auf der Kopie geändert, wird die Adresse mit ersetzt; «Undo» bringt sie zurück. Hat Live
  ihn seit dem Kopieren geändert, nennt ihn die Frage als auf beiden Seiten geändert.
- Steht auf Live eine Adresse mit der Domain der Kopie und ersetzt jemand auf der Kopie vor dem ersten Holen genau nur
  diese Domain durch die von Live, liest sich das wie eine unveränderte Seite und geht nicht live.
- Eine Mailadresse, die mit Umlauten statt mit `xn--` geschrieben ist, bleibt auf beiden Seiten stehen; geschrieben
  wird die Domain von Live immer mit `xn--`.
- Eine längere Domain, die nach dem Punkt mit einem nicht lateinischen Zeichen weitergeht, wird im vorderen Teil
  ersetzt; «…example.com.»), also Satzzeichen nach der Adresse, sieht genauso aus und kommt viel häufiger vor.
- Folgt auf die Domain ohne Leerzeichen ein Punkt und ein Wort («…example.com.Telefon»), gilt sie als längere Domain
  und bleibt stehen.
- Hat die Domain der Kopie zwei Bindestriche hintereinander und steht sie im Feld eines Plugins in der Schreibweise der
  Blockattribute, hält der Klick an; verloren geht nichts.
- JSON in einer Schreibweise, die kein Erzeuger des Kerns schreibt (etwa eingerückt), serialisierte Werte innerhalb von
  Objekten und Listen in JSON oder einem Blockattribut, die Kategorien im Block `core/latest-posts` (`term_objects`) und
  die Schlüssel von Arrays bleiben auf beiden Seiten stehen. Ein einzelner JSON-Text, der selbst einen serialisierten
  Wert enthält, wird wie gewöhnlicher Text behandelt.
- Steht die eigene Domain auf Live in Grossbuchstaben und schreibt das Plugin sie um, gilt der Beitrag als geändert und
  kommt mit kleingeschriebener Domain.

## Seiten mit Symbolen und Formularen (Zweig «klick-svg»)

- Seiten mit Symbolen (svg) und Formularen der verbreiteten Block-Plugins gehen mit dem Klick live, ab WordPress 7.0.
  Was in svg und in Formularen gesperrt bleibt, steht in `GRENZEN.md`, «HTML ausserhalb der kses-Liste». Eine solche
  Seite bleibt auf der Kopie.
- Ein Formular von Kadence Blocks nennt seine Seite mit ihrer Nummer. Eine neue Seite mit einem solchen Formular bekommt
  auf der Live-Site eine andere; sie bleibt darum auf der Kopie und steht mit Grund in der Liste.
- Gemessen ist, was der Block-Editor am 24.12.2026 für die Blöcke von Spectra, Spectra Blocks, Stackable,
  GenerateBlocks, Essential Blocks, Kadence Blocks und Otter mit ihren Vorgaben speicherte
  (`tests/fixtures/sync-block-markup.json`). Nicht gemessen: Pro-Fassungen, ältere Fassungen, Muster-Bibliotheken,
  selbst hochgeladene Symbole.
- Darf das Konto auf der Live-Site kein solches HTML speichern (ohne `unfiltered_html`), bleibt die Seite auf der Kopie
  und steht mit Grund in der Liste: WordPress nähme das Symbol heraus.
- Eine gesperrte Seite, die auf der Kopie geändert oder neu ist, steht in der Liste (nächster Abschnitt).
- Vorlagen und wiederverwendbare Blöcke mit einem Symbol gehen wie alle Vorlagen nur mit AlphaBridge Pro mit.

## Was der Klick nicht lesen darf (Zweig «klick-nie-stumm»)

Eine Seite mit einem Skript, einem Kennwort oder sonst einer Sperre aus `CREDENTIAL_LOCKS` geht nie mit, und ihre
Prüfsumme verlässt die Kopie nicht. Mit geht nur das Datum der letzten Speicherung. Ob ein Mensch sie auf der Kopie
geändert hat oder neu angelegt, sagt eine Stelle: `AB_MCP_Sync_Start::locked()`, gerechnet am Ende jedes Berichts.
`AB_MCP_Transfer::unpaired()` legt das Ergebnis zu dem, was auf der Kopie bleibt; Karte, Rückfrage und Liste lesen es dort.

- **Geändert:** auf der Kopie nach dem Abdruck gespeichert («Make a staging copy» hält das Datum je Seite und Bild fest).
  Nach dem ersten Holen dient der Abdruck nur noch dafür und bleibt so lange liegen wie seine Kopie, höchstens 180 Tage.
  Dasselbe Datum auf beiden Sites ist dieselbe Speicherung und zählt nie.
- **Neu:** Der Abdruck kennt die Nummer nicht, und kein Paar nennt sie.
- **Nur was ein Mensch macht** (`by_hand()`): Bilder, die Arten von WordPress selbst, und von Plugins nur Arten, deren
  Einträge eine eigene Seite für Besucher haben (`is_post_type_viewable()`, etwa ein Produkt). Eine Bestellung, ein
  Formular-Eintrag, ein Protokoll oder ein Zwischenspeicher erscheint nie.
- **Erledigt:** Speichert Live die Seite, nachdem sie genannt wurde und nach der Kopie, wird sie nicht mehr genannt, bis
  die Kopie sie wieder speichert. Dafür steht je genannter Seite ein Datum in der Zeile des Abdrucks (`told`). War sie auf
  Live schon später gespeichert, bevor sie zum ersten Mal genannt wurde, kann niemand sagen, ob das dieselbe Änderung war:
  Ein Klick nennt sie an seinem Ende (dann steht dort 0), danach keiner mehr. Ein Bericht allein, ein abgebrochenes Holen,
  ein angehaltener Klick und «Cancel» setzen nichts. Eine neue
  Seite, auf Live von Hand nachgebaut, erkennt Live an Art, Sprache und Adressnamen, wenn sie später gespeichert ist und der
  Abdruck sie nicht kennt; eine andere Seite mit demselben Namen (`/berlin/team/`, `/hamburg/team/`) war schon da.
- **Widget-Bereiche** (Fusszeile, Seitenleiste) haben in WordPress kein Datum. Darum merkt sich jede Site selbst, wann ein
  angemeldeter Mensch mit dem Recht `edit_theme_options` die Widgets eines Bereichs zuletzt gespeichert hat
  (`AB_MCP_Sync_Widget_Times`, Option `ab_mcp_widget_times`, nicht automatisch geladen, weg beim Deinstallieren). Diese
  Zeit geht mit wie das Datum einer Seite und steht wie dieses im Abdruck; ohne Zeit im Abdruck gilt jede spätere als
  neu. Gleich ist ein Bereich, wenn er gleich heisst. Kennt das Theme auf Live ihn, und niemand hat dort je etwas
  hineingelegt, gilt er als leer; kennt es ihn nicht, bleibt er still. «Inaktive Widgets» zählen
  nicht. Die Schritte einer Übernahme und ihres Rückwegs setzen keine Zeit, und auch nicht, was WordPress beim Wechsel des
  Themes selbst verschiebt: Sonst gälte ein Klick, der auf Live das Theme wechselt, als Nachziehen von Hand.
- Was gesperrt ist, zählt nur hier: Für den Bericht ist ein gesperrter Entwurf ohne Adressnamen «zu entscheiden», auch
  wenn ihn niemand geändert hat; `unpaired()` lässt einen solchen Eintrag weg.

Grenzen:

- Ohne Abdruck (Verbindung mit dem Code, Live ohne geschützte Ablage, ein Abdruck aus einer Fassung ohne Datum) nur, was
  sicher ist: auf der Kopie später gespeichert als auf Live, oder auf Live nichts unter dieser Nummer und Art. Hat Live
  die Seite danach gespeichert, bleibt sie still.
- War die Seite auf Live schon nachgezogen und bricht die Verbindung genau am Ende des Klicks ab, bevor die Antwort da
  ist, gilt sie als genannt, obwohl die Person es vielleicht nicht gelesen hat. Die Karte zeigt es bis zum nächsten Holen.
- Eine Kopie mit einer älteren Fassung schickt das Datum nicht mit; über ihre gesperrten Seiten sagt niemand etwas.
  Dasselbe gilt, wenn eine KI die Pakete von Hand überträgt.
- Speichert jemand die Seite auf Live aus einem anderen Grund, nachdem sie genannt wurde, hört die Erinnerung zu früh auf.
  Das gilt auch, wenn es in den Sekunden des Holens geschieht, bevor die Person die Liste gesehen hat.
- Fehlt einer auf Live von Hand nachgebauten Seite die Sprache, die sie auf der Kopie hat, bleibt sie genannt.
- Legt ein Plugin auf der Kopie von sich aus eine gewöhnliche Seite an, die gesperrt ist, sieht das aus wie die Arbeit
  eines Menschen.
- Ohne Abdruck: Haben beide Sites seit dem Kopieren je eine neue Seite derselben Art unter derselben Nummer und ist die
  auf Live später gespeichert, bleibt die der Kopie still. Eine neue Seite, auf Live von Hand nachgebaut, wird weiter
  genannt.
- Speichert jemand auf der Kopie, ohne etwas zu ändern, gilt die Seite als geändert. Ändert sich nur ein Feld, ohne dass
  der Beitrag gespeichert wird, oder schreibt ein Plugin am Datum vorbei, bleibt sie still; speichert ein Plugin eine Seite von sich aus neu, wird sie genannt.
- Auf der Kopie am Papierkorb vorbei gelöscht: Es gibt keine Zeile mehr, also liest niemand davon. Im Papierkorb der Kopie erkennt Live
  sie am Namen (`…__trashed`); ein Entwurf ohne Namen im Papierkorb bleibt still.
- Eine neue Seite steht mit ihrem Namen aus der Adresse da, nicht mit dem Titel, und ohne Link; ein Entwurf ohne Namen mit
  seiner Nummer.
- Ein Formular oder ein anderer Eintrag eines Plugins ohne eigene Seite für Besucher, der gesperrt ist, bleibt still.
- Kategorien, Menüeinträge, zusätzliches CSS und Einstellungen haben kein Datum; sind sie gesperrt, bleiben sie still.
- Widget-Bereiche: Was jemand auf der Kopie änderte, bevor sie diese Fassung hatte, bleibt still. Ebenso, was ohne
  angemeldeten Menschen geschah (WP-CLI, ein geplanter Vorgang) oder an WordPress vorbei direkt in die Datenbank ging.
- Widget-Bereiche: Wer auf der Kopie das Theme wechselt, liest nichts von den Bereichen, in die WordPress dabei Widgets
  verschiebt, bis jemand sie speichert. Wechselt er es über den Customizer statt unter Design → Themes, speichert WordPress
  die verschobenen Widgets selbst; das zählt dann als Änderung.
- Widget-Bereiche: Nimmt jemand auf der Kopie die Änderung eines KI-Assistenten zurück, ist der Inhalt wieder der alte, die Zeit
  bleibt; der Bereich wird trotzdem genannt.
- Widget-Bereiche: Ändert Live einen Bereich zwischen dem Abdruck und dem Kopieren und danach noch einmal, gilt die erste
  Änderung als eine der Kopie, und er wird genannt.
- Widget-Bereiche: Räumt WordPress beim Öffnen der Widget-Seite die Widgets eines abgeschalteten Plugins weg, oder
  speichert ein Plugin in der Anfrage eines angemeldeten Menschen selbst Widgets, gilt das als Arbeit dieses Menschen.
- Ein Widget-Bereich, den das Theme auf Live nicht kennt, steht mit seinem Kürzel da statt mit seinem Namen.

## Was der Klick zu Speicher und Lizenz sagt (Zweig «klick-saetze»)

- **Die Kopie kann ihren Stand nicht ablegen.** Sie nennt zwei Gründe
  (`AB_MCP_Sync_Order::refusal()`): `store_none`, kein Ordner, den Besucher
  nicht lesen können, und `store_full`, das Schreiben scheiterte. Alles
  andere aus der Ablage (Sperre gerade besetzt, Ort eben gewechselt, Prüfung
  älter als ein Tag, keine Uhr) ist keiner der zwei und kommt als `failed`,
  ebenso ein fertiges Paket, dessen Marke die Datenbank nicht nahm.
  - Läge ein Ordner neben WordPress im Web und nimmt der in den Uploads keine
    Datei, ist das `store_full` (`AB_MCP_Protected_Store::unwritable()`); die
    Seite der Kopie und die Karte auf Live nennen dafür Platz und Rechte.
  - «Voll» und «nicht beschreibbar» sind ein Grund: `write_file()` gibt für
    beides `ab_mcp_store_write`, und ein Kontingent des Hostings sieht PHP
    nicht.
  - Ist die Platte schon voll, bevor die Kopie ihren Ordner neben WordPress
    anlegen konnte, meldet der Befund `not_writable`, und die Person liest,
    dass der Ordner fehlt.
  - Neben WordPress heisst der Ordner `ab-mcp-store`, in den Uploads
    `ab-mcp-store-` mit 32 Zeichen dahinter; der Satz nennt den Anfang.
  - Für jeden anderen Grund ohne Ablage (keine Kennung in der Datenbank,
    kein Document Root) behält die Seite der Kopie ihren eigenen Text.
- **Die Lizenz von Pro endet im Klick.** Ob sie endete, weiss nur Pro
  (`ab_mcp_pro_licence_ended`), und erst nach seinem nächsten Abgleich. Bis
  dahin, und wo Pro abgeschaltet oder gelöscht ist, steht auf der Karte kein
  Wort dazu. Der Satz steht neben dem Klick, solange Pro es sagt; er ist nie
  der Grund, aus dem ein Klick anhält, und wird nicht gespeichert.
  Seiten, Beiträge und Medien gehen in jedem Fall live. Nur
  ein offener Lauf von Pro, der schon zu schreiben begann, hält jeden
  weiteren Klick auf, bis Pro ihn beendet oder die Person ihn unter
  «Takeover» abbricht; das war schon vorher so.
- **Gründe der Sperren.** Zwei Websites vergleichen die Gründe einer Zeile
  wörtlich (`AB_MCP_Sync_Import::lock_known()`), und nichts weist
  verschiedene Fassungen von AlphaBridge vorher ab: Verglichen werden nur
  das Format des Pakets und `canon/1`. Ab dem ersten Release mit dem
  Abgleich lehnt darum jede Änderung an einem Satz der Tabellen `LOCKS` und
  `OWNERSHIP` Pakete einer anderen Fassung ab, in denen er vorkommt.

## Papierkorb der Kopie, Papierkorb dieser Site (L1-1)

- Kommt der Eingang (Pro) erst nach dem ersten Holen dazu, holt das nächste Holen einmal nach, was auf der Kopie vorher im
  Papierkorb lag (`AB_MCP_Sync_Start::late()`): Ein Paar bekommt nur, was dort jetzt im Papierkorb liegt und auf Live noch
  den Vergleichswert und die Zeit des letzten Speicherns vom Anfangsstand hat. Alles andere bleibt live, ohne eigenen Grund
  in der Liste. Beides zusammen ist keine lückenlose Geschichte. Nachgeholt wird, solange der Anfangsstand liegt (180 Tage).
- Es bleibt live, was schon beim Kopieren im Papierkorb lag; der Anfangsstand kennt es nicht.
- Ohne Pro zählt «With Pro, …» gelöschte Seiten und Beiträge nach denselben Regeln wie der Klick
  (`AB_MCP_Transfer::with_pro()`); darum trägt ihr Eintrag im Bericht auch gesperrt die Zeit des Löschens (`trashed`). Nicht
  mitgezählt sind gelöschte Menüpunkte, Kategorien, Schlagwörter und Widgets, die der Klick mit Pro ebenfalls nimmt. Kam
  das Inventar der Kopie in mehreren Paketen (ab 1'000 Objekten), sagt der Bericht zu einer Seite ohne Paar
  `not_compared`; die Liste und die Zahl folgen auch dann dem Beleg des Anfangsstands (`removed`).
- Wer eine Seite auf der Kopie aus dem Papierkorb holt, während die Rückfrage offen ist, und dann «Yes» klickt, dessen
  Seite geht auf Live in den Papierkorb: Die Rückfrage hat sie genannt. «Undo» bringt sie zurück.
- Eine neue Seite der Kopie mit der Adresse der gelöschten geht erst im Lauf danach live, denn der Papierkorb kommt nach
  allem, was der Lauf schreibt (Phase 6).
- Zählt ein Plugin auf Live in einem verglichenen Feld mit, gilt die Seite als geändert und bleibt.
- Links in Texten anderer Seiten führen danach ins Leere. Menüeinträge und Links einer Navigation, die die Seite mit ihrer
  Nummer nennen, zeigt WordPress nicht mehr und nach dem Rückweg wieder.
- Eine Unterseite, die derselbe Lauf nur ändert oder wegbewegt, hält die Elternseite; diese geht mit dem nächsten Lauf.
- Nach dem Rückweg notiert WordPress die Adresse aus dem Papierkorb (`…__trashed`) als frühere Adresse (`_wp_old_slug`),
  wie bei jedem Zurückholen.
- Darf das Konto kein ungefiltertes HTML speichern, filtert WordPress den Inhalt schon beim Verschieben in den Papierkorb,
  wie bei jedem Papierkorb in wp-admin; der Stand davor liegt in der Sicherung des Schritts.

Endgültig gelöscht (`AB_MCP_Sync_Gone`): Leert jemand den Papierkorb der Kopie, löscht dort eine Seite oder tut es
WordPress nach 30 Tagen, hält die Kopie Nummer, Art, Sprache und Zeit fest, und ihre Pakete nennen die Seite wie zuvor im
Papierkorb. Dasselbe gilt für `wp_delete_post` mit `force`. Dass etwas fehlt, sagt nie, dass es gelöscht wurde.

- Es bleibt live, was am Papierkorb vorbei gelöscht wurde (ein Plugin im Hintergrund, ein Import, WP-CLI, eine Kopie ohne
  Papierkorb), was vor dieser Fassung oder vor der Verbindung geleert wurde, und von mehr als 500 das älteste. Hat ein
  Paket keinen Platz mehr, geht es ohne diese Zeilen hinaus.
- Nach dem Rückweg bietet der Bericht die Seite wieder an, wie eine im Papierkorb der Kopie. Die Zeile trägt die Zeit, die
  die Seite dort hatte, nicht die des Leerens. Auf der Kopie lässt sie sich nicht mehr zurückholen.
- Legt ein Import auf der Kopie unter derselben Nummer eine andere Seite an und löscht sie jemand, meint die Zeile die
  Seite, die auf Live mit dieser Nummer ein Paar hat; so ist es auch im Papierkorb. Die Rückfrage nennt ihren Titel.
- Verschwindet eine wieder angelegte Seite an WordPress vorbei, bevor jemand holt, gilt der alte Vermerk.
- Trägt die Seite nur auf der Kopie ein Kennwort oder eine andere Sperre der Zugangsdaten-Prüfung, bietet der Bericht sie
  im Papierkorb nicht an, nach dem Leeren schon: Gelöscht hat sie die Person, und «Undo» holt sie zurück.
- Drei Sätze für die KI (`AB_MCP_Sync_Decision`) sagen «in the trash», auch wenn er geleert ist.
- Ein Paar, dessen Seite auf beiden Seiten endgültig weg ist, bleibt bestehen (`deleted_both_trash`).

## Formulare anderer Plugins (`AB_MCP_Sync_Forms`)

Eine Seite (Beitrag, Muster, Vorlage, Widget-Bereich) bleibt auf der Kopie, wenn sie ein Formular zeigt, das Live nicht
sicher als dasselbe hat. Die Tabelle der sieben Plugins steht an einer Stelle: `AB_MCP_Sync_Forms::PLUGINS`. Ein Formular
von Contact Form 7 oder WPForms Lite ist selbst ein Stück (nächste Abschnitte); von den anderen Plugins nimmt der Klick
keines mit.

- **Zuerst muss das Plugin auf Live laufen** (`runs()`; gilt auch für Popup Maker). Läuft es dort nicht, bleibt das Stück
  mit dem Namen des Plugins, auch wenn das Formular noch in der Datenbank liegt; dieser Grund geht allen anderen vor. Als
  laufend gilt es, wenn sein Shortcode oder sein Inhaltstyp angemeldet ist (auch bei umbenanntem Ordner) oder WordPress
  eine seiner Hauptdateien lädt. Der Typ `popup` zählt nicht: So kann ihn jedes Plugin nennen.
- **Schaltet derselbe Klick das Plugin ein oder bringt er es neu** (`coming()`, nur mit Pro), zählt die Rückfrage das Stück
  mit, und es geht nach dem Plugin. Jeder Lauf fragt vor dem Schreiben, was dann läuft: Bricht das Einschalten ab, bleibt
  das Stück mit dem Satz. Ein neues Plugin läuft erst eine Runde nach seinen Dateien; das Stück wird dann nochmals versucht.
- **Ist auch das Formular neu**, nimmt der Klick nur das Plugin mit; Formular und Seite nimmt der nächste, und die Liste sagt
  das vorher und nachher (`NEXT`). Den Schreiber für Formulare gibt es auf Live erst, wenn das Plugin läuft.
- `[contact-form]` ohne Nummer gehört einem anderen Plugin (Jetpack) und bekommt den Namen Contact Form 7 nie; die Seite
  bleibt wie bisher mit dem Satz zum Formular.
- **Dasselbe Formular** heisst: gleiche Nummer und gleiche Erstellzeit. Gesucht wird der Eintrag wie im Plugin selbst;
  Contact Form 7 nimmt zuerst den Hash, dann die Nummer, dann den Titel. Der alte Shortcode `[contact-form 1 "…"]`
  geht wie dort über die frühere Nummer (`_old_cf7_unit_id`).
- **Steht der Aufruf an derselben Stelle auf Live schon**, geht das Stück wie bisher, auch wenn das Formular dort
  gelöscht ist.
- **Ein Formular im Papierkorb** von Live gilt als keines.
- **Was sich nicht lesen lässt, hält das Stück zurück**: ein Shortcode ohne Nummer, ein Formular ohne Erstellzeit, eine
  Tabelle, die es auf einer der beiden Websites nicht gibt.
- **Geprüft wird dreimal** mit derselben Regel: im Bericht (vor der Rückfrage), vor dem ersten Schreiben und unmittelbar
  vor dem Schreiben des Stücks; so gilt sie auch für «Takeover» und die KI.
- **Haben beide Websites das Stück geändert**, sagt die Liste das und nicht den Rat zum Formular.
- Eine NEUE Seite, die die Person auf Live nachgebaut hat, bleibt auf der Kopie weiter mit dem Satz zum Formular stehen.
- Ein Muster mit Paar, das auf der Kopie ein neues Formular bekam, bleibt; eine Seite, die es zeigt, geht mit seiner
  Fassung von Live. Ein neues Muster mit neuem Formular bleibt, und die Seite, die es zeigt, wartet darauf.
- **Eine ältere Kopie** nennt die Formulare nicht, ebenso ein Paket, das die KI mit `wp_site_export` macht. Dann zählt die
  Rückfrage oder der Plan die Seite noch mit, und erst die Prüfung vor dem ersten Schreiben lässt sie stehen. Weil die
  Erstellzeit fehlt, bleibt dort auch eine Seite, die ein altes Formular neu zeigt; nur ein Aufruf von Contact Form 7
  über den Hash geht, wenn genau ein Formular auf Live diesen Hash hat.
- **Spalten vom Typ TIMESTAMP** (Ninja Forms, Fluent Forms) gibt die Datenbank in ihrer Zeitzone aus. Haben beide
  Datenbanken verschiedene Zeitzonen, kann dasselbe Formular als ein anderes gelten; die Seite bleibt dann.
- **Codeblock und `[[…]]`** sind keine Aufrufe. Ein Codeblock, in dem die Klammer unverschlüsselt steht (von Hand
  geschrieben), ist einer: WordPress führt ihn aus.
- **Nicht erkannt**: Formulare in Elementor und in Feldern von ACF, in Widgets der Formular-Plugins selbst (ausser dem von
  WPForms), Popup Maker, die Blöcke der fünf
  Plugins neben Contact Form 7 und WPForms und die weiteren Namen ihrer Shortcodes (`ninja_forms`,
  `ninja_forms_display_form`). Solche Seiten gehen wie bisher.
- Gelesen, nicht mit den Plugins selbst gefahren: Typ, Tabellen und Spalten von Forminator, Ninja Forms, Fluent Forms und
  Formidable im öffentlichen Quelltext, von Gravity Forms in seiner Dokumentation.

## Seiten, die ein Popup von Popup Maker öffnen (`AB_MCP_Sync_Forms`)

Ein neues Popup geht nicht mit; die Karte nennt es. Eine Seite (Beitrag, Muster, Vorlage, Widget-Bereich), die eines öffnet, geht
nach derselben Regel wie eine mit Formular: gleiche Nummer und gleiche Erstellzeit, oder der Aufruf steht auf Live schon.
Zusätzlich muss das Popup dort veröffentlicht und eingeschaltet sein (`opens()`); ist es das nicht, sagt der Satz das.

- **Aufrufe über die Nummer** (`opened()`): Klasse `popmake-<Nummer>` an einem Element oder in `className` eines Blocks, ein
  Link, dessen Adresse auf `#popmake-<Nummer>` endet (auch der einer Navigation), `openPopupId` an jedem Block, `id` des
  Shortcodes `popup_trigger` (steht dort `custom`, dann `custom_id`) und `openpopup_id` von `pum_sub_form`, wenn
  `openpopup` gesetzt ist (`number()`).
- **Nicht erkannt**, die Seite geht wie bisher: die Klasse mit dem Namen des Popups statt der Nummer, eine eigene
  CSS-Auswahl im Auslöser des Popups. Ebenso Knöpfe in Elementor und in Feldern von ACF und HTML, das mitten in einem Tag
  endet.
- Ein Popup, das von selbst öffnet, hält keine Seite auf: In der Seite zeigt nichts auf das Popup.
- Ein Knopf zu einem Popup, das es auf der Kopie nicht (mehr) gibt, hält die Seite wie einer zu einem neuen.
- Fehlt ein Popup und ist ein zweites ausgeschaltet, steht der Satz zum fehlenden; zeigt die Seite auch ein Formular, das
  nicht mitgeht, steht der Satz zum Formular.
- Nennt die Kopie die Popups nicht (ältere Fassung, Paket der KI), gilt dasselbe wie bei den Formularen; ist das Popup
  dieser Nummer auf Live ausgeschaltet, sagt der Satz das.
- Gelesen in Popup Maker 1.25.1.

## Popups von Popup Maker als eigenes Stück (`AB_MCP_Sync_Popups`)

Die Typen `popup` und `popup_theme` werden gelesen, verglichen und gepaart wie ein Formular. Schreiben kann sie nur ein
Schreiber, der für die Typen angemeldet ist; dieses Plugin meldet keinen an.

- **Gelesen werden sie nur so, wo es den Schreiber gibt** (`on()`) und Popup Maker läuft. Die Live-Website sagt es der Kopie
  mit dem Wort `popups` (`AB_MCP_Sync_Order::READS`). Ohne Schreiber, mit einer älteren Live-Website, mit einem Paket der
  KI und dort, wo Popup Maker aus ist, sind sie weiterhin von einem unbekannten Typ. Hat die Kopie ihre Popups so gelesen,
  liest Live die eigenen für diesen Bericht ebenso (`as_the_copy()`).
- **Je Website eigen und nie eine Änderung** (`rows()`): Zähler, Datenstand, Vermerke des Plugins am Theme, Kategorien und
  Schlagwörter der Popups, der Name (`post_name`). Ohne das Feld `enabled` gilt ein Popup als eingeschaltet.
- **Was der Klick an den Einstellungen versteht,** steht in den Konstanten der Klasse. Alles andere ist fremd (`foreign()`):
  jede Bedingung auf Kategorien und andere Begriffe, `page_template`, eigene Inhaltstypen, die Bedingungen der Vorschau und
  der Erweiterungen, ein Auslöser oder ein Cookie auf ein bestimmtes Formular. Fremdes geht nur mit, wo das Popup auf Live
  wörtlich dasselbe hat, und nie beim Einschalten.
- **Ein Popup, das von selbst aufgeht und Bedingungen hat,** bleibt, solange Live es an einer Stelle mitlädt, die die Kopie
  nicht hat (`places()`, `held()`): ein Menüpunkt, ein Inhalt, ein Widget. Entwürfe, der Papierkorb und inaktive Widgets
  zählen nicht. Dieselbe Stelle hat die Nummer ihres Paars, ohne Paar dieselbe Nummer und dieselbe Erstellzeit, ein Widget
  dieselbe Nummer und denselben Bereich. Ist die Seite nur auf der Kopie privat, gilt sie dort trotzdem als dieselbe Stelle.
- Lädt die Kopie ein Popup über Menü oder Klasse auch auf anderen Seiten, tut Live nach dem Klick dasselbe.
- Ruft eine Seite, die später live geht, ein Popup auf, das von selbst aufgeht, geht es auch dort auf, wie auf der Kopie.
- **Solange sein Schreiber daran ist,** ist ein Popup auf Live ausgeschaltet, mit einem Vermerk daneben (`OFF`, `mark()`).
  Hat eine Anfrage mitten darin geendet, sagt die Karte es mit dem Namen (`switched_off()`), bis der nächste Klick oder
  «Undo» es wieder einschaltet. Das Inventar liest es so lange als ausgeschaltet; was Besucher vorher sahen, gilt für
  Fremdes weiterhin als eingeschaltet.
- **Nicht als Stelle erkannt:** ein Aufruf in Elementor und in Feldern von ACF, in einer Datei des Themes, über den Namen des
  Popups (`popmake-sommeraktion`) und über eine eigene CSS-Auswahl. Ein Link auf `#popmake-<Nummer>` zählt als Stelle,
  obwohl er das Popup nicht selbst lädt.
- Der Formularvergleich von Popup Maker prüft nur den Anfang (`wpforms_12` passt auf `wpforms_123`); solche Auslöser gehen
  nur unverändert mit.
- Ein schon gesetzter Cookie im Browser eines Besuchers bleibt nach «Undo».
- **Ein neues Popup und ein neues Theme** bleiben auf der Kopie, ebenso ein Popup mit «Call to Action» und eines mit altem
  Datenstand. Ein gelöschtes wird nur genannt.
- **Eine Kopie von vorher:** Ein Popup bekommt nachträglich nur ein Paar, wenn es auf beiden Websites gleich ist
  (`AB_MCP_Sync_Start::counts_late()`). Was die Person vorher daran geändert hat, bleibt ohne Paar und wird genannt.
- Ein eigener Inhaltstyp mit dem Namen `popup`, ohne Popup Maker, bleibt auf der Kopie.
- Ist Popup Maker auf der Kopie nach dem ersten Abholen aus, gilt ein Popup mit Paar dort als geändert und bleibt.
- Gelesen in Popup Maker 1.25.1.

## Formulare von Contact Form 7 als eigenes Stück

Der Typ `wpcf7_contact_form` wird gelesen, verglichen und gepaart wie ein Muster. Schreiben kann ihn nur ein Schreiber,
der für den Typ angemeldet ist; dieses Plugin meldet keinen an (AlphaBridge Pro tut es). Ohne ihn bleiben Formular und
Seite stehen, und die Liste nennt beide.

- **Verglichen** werden Titel und die sieben Felder von `AB_MCP_Sync_Forms::FIELDS`. Nicht verglichen: `post_content` (der
  Text aller Felder, für die Suche), `post_name`, `_config_validation` und `_flamingo`. Jedes andere Feld gehört einem
  Dienst (Brevo, Constant Contact, Stripe) und hält das Formular zurück, auch `_old_cf7_unit_id` aus Versionen vor 3.0.
- **Der Hash gehört zur Identität** (im Feld `theme`): Zwei nach dem Kopieren gemachte Formulare mit gleichem Titel und
  gleicher Adresse sind zwei.
- **Verweise:** Ein Aufruf über den Hash und die Nummer im Block nennen das Formular, damit es vor der Seite geschrieben
  wird. Der Shortcode bleibt, wie er ist; im Block wird die Nummer umgeschrieben. Ein Aufruf über Nummer, Titel oder die
  frühere Nummer führt nie zu einem neuen Formular.
- **Spitze Klammern** um eine Mailadresse oder `[your-email]` sind in `_mail`, `_mail_2` und `post_content` dieses Typs kein
  HTML (`AB_MCP_Sync_Forms::seen()`). Eine Mail mit anderem HTML ausserhalb der Liste von WordPress hält das Formular
  zurück; die Liste sagt dann, dass der Klick es nicht prüfen kann.
- **Eine ältere Live-Website** bekommt, was sie bisher bekam (`AB_MCP_Sync_Exclusions::$forms`): Dort ist der Typ
  weiterhin unbekannt.
- **Kopien von vor dem Update:** Seiten mit dem Block und die Formulare selbst werden anders gelesen als im Stand, den Live
  sich beim Kopieren merkte. Was die Person auf der Kopie daran geändert hat, gilt beim ersten Klick danach als auf beiden
  Websites geändert; Ungeändertes ist auf beiden gleich und fällt nicht auf.
- **Das einzige Formular der Kopie gelöscht:** Die Liste nennt es erst, wenn es ein Paar hat. Vorher lässt sich das nicht von
  einer Kopie unterscheiden, der alle Formulare fehlen.
- **Wohin die Nachrichten gehen**, sagt der Schreiber (`mails()`), und die Rückfrage nennt es
  (`AB_MCP_Sync_Forms::mails()`), auch für ein Formular, das mit seiner Seite kommt. Eine Adresse, die erst beim Absenden
  feststeht (ein Feld des Besuchers, `[_post_author_email]`), nennt sie nicht.
- **Ein Formular, das auf der Kopie keine Nachrichten verschickt** (`demo_mode`, `skip_mail`), bleibt dort, solange das auf
  Live es tut oder fehlt (`silent()`). Ein Plugin, das den Versand mit eigenem Code abschaltet, wird nicht erkannt.
- Nennt ein Paket der KI eine Seite, deren Aufruf auf Live schon steht und deren Formular dort gelöscht ist, wartet sie.

## Formulare von WPForms Lite als eigenes Stück

Der Typ `wpforms` wird gelesen, verglichen und gepaart wie ein Formular von Contact Form 7. Welche Typen es gibt und was je
Typ verglichen wird, steht an einer Stelle: `AB_MCP_Sync_Forms::TYPES`. Ohne Schreiber für den Typ bleiben Formular und
Seite stehen, und die Liste nennt beide.

- **Nur wo WPForms als Lite läuft** (`AB_MCP_Sync_Exclusions::owns_forms()`). Mit der bezahlten Fassung auf einer der beiden
  Websites, oder wenn das Plugin dort aus ist, gilt nur der Abschnitt «Formulare anderer Plugins».
- **Verglichen** werden Titel, Beschreibung und das JSON in `post_content`, ohne die eigene Nummer darin (`id`). Die
  Reihenfolge von allem, was WPForms nummeriert, zählt mit: Felder, Auswahlmöglichkeiten, Benachrichtigungen,
  Bestätigungen. Nicht verglichen: `post_name` und was WPForms nebenher notiert (`FORM_META_KEYS`). Jedes andere Feld hält
  das Formular zurück, ebenso ein Schlagwort (`wpforms_form_tag`).
- **Nummer und Erstellzeit gehören zur Identität** (im Feld `theme`): Zwei nach dem Kopieren gemachte Formulare mit gleichem
  Titel sind zwei.
- **Ein Dienst oder eine Zahlung im Formular** hält es zurück: ein Eintrag unter `providers` mit mehr als `__lock__`, oder
  ein eingeschalteter Anbieter unter `payments` (`enable…`). Einen leeren Eintrag hinterlässt der Baukasten bei jedem
  Speichern; er zählt nicht.
- **Verweise:** Die Nummer in Shortcode, Block (`formId`) und im Widget `wpforms-widget` wird umgeschrieben. Führt eine
  Bestätigung auf eine Seite, ist deren Nummer ein Verweis; steht der Typ der Bestätigung auf etwas anderem, bleibt die
  Nummer von früher, wie sie ist. Die Angaben aus der Zeit vor den Bestätigungen (`settings.confirmation_page`) werden
  nicht umgeschrieben.
- **In Feldern** (ACF, Elementor) wird die Nummer umgeschrieben, wenn das Formular ein Paar hat oder im selben Lauf davor
  kommt. Sonst geht die Seite wie bisher, mit der Nummer der Kopie (`in_field()`). In einer Einstellung des Themes gilt
  eine Nummer ohne Paar wie bisher als eine, die niemand kennt.
- **HTML in einer Nachricht** wird aus dem JSON gelesen. Was ausserhalb der Liste von WordPress liegt, hält das Formular
  zurück.

## Einstellungen von Yoast SEO und Rank Math (`AB_MCP_Sync_Plugin_Settings`)

- Mit gehen nur die Felder der Liste «goes», alle zusammen als ein Stück je
  Plugin. Was in keiner Liste steht, liest die Art nicht und nennt es nicht
  (Person statt Firma, Bilder für soziale Netze, Module von Rank Math,
  Weiterleitungen, eigene Tabellen, Premium-Fassungen).
- Haben beide Websites seit der Kopie ein Feld der Liste geändert, bleibt das
  ganze Stück, auch wenn es zwei verschiedene Felder sind.
- Ein einziger Wert mit einem HTML-Tag, ein Schlüssel oder ein Ordner des
  Servers hält das ganze Stück, auch wenn niemand diesen Wert geändert hat.
- Ein fehlendes Feld ist eine Änderung gegenüber einem leeren. Ausgenommen
  ist, was Rank Math beim Speichern von sich aus ergänzt (`fills`, gemessen in
  seinen Bildschirmen «Titles & Meta», «General» und «Sitemap»): Ein solches
  Feld mit genau diesem Wert, oder leer, gilt wie ein fehlendes. Ergänzt eine
  andere Version weitere Felder, gelten diese als Änderung.
- Einen Schalter speichert Rank Math einmal als `on`/`off`, einmal als
  `true`/`false`; beides gilt als gleich.
- Gemessen an Yoast SEO 29.1 und Rank Math 1.0.285. Yoast hält die Titel von
  Startseite, Archiven, Suche und 404 in einer eigenen Tabelle und den der
  Startseite dazu fünf Minuten im Objektcache. Das Auffrischen leert beides;
  mit einem dauerhaften Objektcache ist es nicht gemessen, ebenso wenig mit
  Archiven eigener Inhaltstypen.
- Rank Math zeigt Besuchern nichts, bis jemand es auf dieser Website verbindet
  oder den Schritt überspringt; Pro setzt darum mit den Einstellungen den
  Schalter dafür. Sein Name ist an Rank Math 1.0.285 gemessen; ändert ihn eine
  spätere Version, sieht der Besucher die Einstellungen erst, wenn jemand Rank
  Math auf Live verbindet oder den Schritt überspringt.
- «Undo» lässt diesen Schalter liegen. Lief Rank Math auf Live schon vor dem
  Klick, war aber nie verbunden und nie übersprungen, gibt es nach «Undo»
  weiter aus, mit den zurückgelegten Einstellungen.
- Ein Bild, das nur als Logo in diesen Zeilen steht, gilt beim Aufräumen der
  Medien weiter als vielleicht verwendet, nicht als sicher verwendet.

## Eigene Inhaltstypen (`AB_MCP_Sync_Types`)

Ein Eintrag eines Portfolios, eines Teams oder eines selbst angelegten Typs geht mit wie eine Seite, wenn es ihn auf
beiden Websites gibt. Welche Typen das sind, sagt eine Stelle, nach Typ **und** Plugin: eine kurze Tabelle gemessener
Plugins (`PLUGINS`) und was die Person in Custom Post Type UI oder Advanced Custom Fields selbst angelegt hat (`MADE`),
je auf beiden Websites vom selben Plugin, genau einmal angemeldet und für Besucher zu öffnen. Geschrieben wird nur mit
AlphaBridge Pro, das seinen Schreiber für diese Typen anmeldet.

- Alles andere bleibt auf der Kopie, mit dem Satz von vorher: Typen anderer Plugins und Themes, ein Name, den zwei
  Plugins anmelden, ein Typ aus einer Datei von ACF (`acf-json`), Einträge, die ein Besucher einsandte
  (`submit_date` von Strong Testimonials), das Portfolio von Phlox.
- **Neue und geänderte Kategorien** dieser Typen gehen mit wie die Kategorien der Beiträge: Name, Beschreibung, Adresse
  und Platz, eine übergeordnete vor ihren Unterkategorien, im selben Klick wie der Eintrag darin. Ob das Pro auf Live das
  kann, sagt der Schreiber der Einträge (`CAN`, `AB_MCP_Sync_Types::terms()`); mit einem älteren bleibt alles wie vorher,
  auch die Zahlen und Sätze auf der Karte. Die Kategorie bleibt auch, wenn ihre Taxonomie auf den zwei Websites nicht vom
  selben Plugin kommt: Die Kopie nennt das Plugin nur der Live-Website, die sie selbst fragt. In einem Paket, das ein
  Assistent holt, fehlt diese Angabe, weil eine ältere Live-Website es sonst ablehnt; dort bleiben diese Kategorien.
- Wie bei Beiträgen: Eine neue Kategorie mit eigenen Feldern bleibt auf der Kopie, und der Eintrag mit ihr. Auf der Kopie
  gelöschte Kategorien bleiben auf Live. Hat Live inzwischen selbst eine Kategorie derselben Adresse, gelten die zwei nur
  dann als dieselbe, wenn alles gleich ist (auch die übergeordnete); sonst bleibt der Eintrag.
- **Ein Eintrag geht nur in eine Kategorie, die noch dieselbe ist** (`AB_MCP_Sync_Decision::own_categories()`): Hat Live
  ihr seit dem Kopieren eine andere Sprache gegeben oder sie unter eine andere gehängt, oder gehört ihre Taxonomie auf
  Live nicht mehr zu diesem Typ, bleibt der ganze Eintrag. Hat die Kopie sie selbst umgehängt, geht beides zusammen. Nur
  die Zugehörigkeit zum Typ wird unmittelbar vor dem Schreiben nochmals gefragt: Ändert Live Sprache oder Platz der
  Kategorie genau während des Klicks, bekommt der Eintrag sie trotzdem. Gefragt wird die direkt übergeordnete, nicht der
  ganze Pfad. Bei der Kategorie und dem Schlagwort von Beiträgen, die ein solcher Typ auch tragen kann, gilt nur das
  Paar, wie bei Beiträgen.
- Diese Frage sieht vier Lagen nicht; dort geht das eine ohne das andere:
  - Hängt die Kopie eine vorhandene Kategorie um und bleibt diese Änderung zurück (etwa weil die neue übergeordnete eigene
    Felder hat) oder steht der Entscheid über sie noch aus, geht der Eintrag trotzdem in die Kategorie, wie sie auf Live
    steht.
  - Hat Live einer vorhandenen Kategorie eine andere Adresse gegeben, geht der Eintrag trotzdem in sie.
  - Kommt die Taxonomie auf Live inzwischen von einem anderen Plugin, bleibt die Kategorie, wie sie ist, ein Eintrag geht
    aber trotzdem in sie, wenn die zwei Websites sie schon als dieselbe kennen.
  - Eine neue Unterkategorie geht auch unter eine vorhandene Kategorie, der Live inzwischen eine andere Sprache gegeben hat.
- **«Undo» nimmt eine neue Kategorie nur weg, wenn auf Live sonst nichts daran hängt, auch nichts im Papierkorb** (Pro,
  `term_users()`). Ausgenommen sind nur die Einträge, die das «Undo» dieses Klicks selbst in den Papierkorb legte; legte
  eine Person den neuen Eintrag auf Live selbst hinein, bleibt die Kategorie. Liegt ein Eintrag eines anderen Klicks
  darin, bleibt die Kategorie auch, wenn dessen «Undo» ihn schon in den Papierkorb legte. Bei den Kategorien von
  Beiträgen zählt der Papierkorb nicht, wie vorher.
- **Auf der Kopie gelöscht,** im Papierkorb oder endgültig, kommt der Eintrag auf Live in den Papierkorb, nach denselben
  Regeln wie eine Seite (Abschnitt «Papierkorb der Kopie, Papierkorb dieser Site»), und «Undo» holt ihn zurück, auch
  ohne Lizenz und wenn das Plugin des Typs inzwischen aus ist. Ob das Pro auf Live das kann, sagt sein Schreiber (`CAN`,
  `AB_MCP_Sync_Out::page()`); mit einem älteren bleibt der Eintrag auf Live, und die Karte sagt so viel wie vorher.
  Ist das Plugin beim «Undo» aus, meldet AlphaBridge den Typ für diese eine Anfrage an (`lets_back()`), mit den Rechten
  eines Beitrags und für niemanden sichtbar. Ein geänderter und ein neuer Eintrag warten beim «Undo» weiter auf Pro und
  das Plugin.
- **Nie in den Papierkorb kommt,** was ein Besucher einsandte und was auf einer der zwei Websites einem anderen Plugin
  gehört. Gefragt werden beide Zeilen beim Entscheid (`laid_there()`) und der Eintrag von Live unmittelbar vor dem
  Schreiben (`stays()`). Die Liste nennt ihn mit dem Satz und dem Knopf einer Seite, die bleibt: Dort entscheidet die
  Person über genau diesen Eintrag.
- Endgültig gelöscht trägt der Vermerk der Kopie das Plugin des Typs; bei dem, was ein Besucher einsandte, steht dort
  keines, und der Eintrag bleibt. Ohne Vermerk bleibt er ebenso: gelöscht mit einer Fassung davor, vor der Verbindung, am
  Papierkorb vorbei, oder während das Plugin des Typs auf der Kopie aus war. War es der einzige seines Typs auf der
  Kopie, nennt ihn die Liste dann nicht: Das Paket der Kopie sagt nichts mehr von diesem Typ.
- Lag ein Eintrag schon im Papierkorb der Kopie, als eine Fassung davor sie zum ersten Mal mit diesem Typ abholte, hat
  er kein Paar und bleibt auf Live. Auf Live gelöscht und auf der Kopie geändert, bleibt er gelöscht.
- «Undo», während das Plugin des Typs aus ist: Die Zahl an seinen Kategorien zählt WordPress erst beim nächsten Speichern
  eines Eintrags nach, wie immer ohne das Plugin. Liegen bei einem Typ mit Ebenen zwei Einträge desselben Namens unter
  verschiedenen Eltern, bleibt der eine im Papierkorb, bis das Plugin wieder an ist.
- Die Vermerke endgültig gelöschter Einträge teilen sich die Obergrenze mit denen der Seiten. Wer sehr viele auf einmal
  leert, verdrängt die ältesten; was keinen Vermerk mehr hat, bleibt auf Live.
- **Ein neuer Eintrag** geht wie eine neue Seite: zuerst als Entwurf, dann öffentlich, und «Undo» legt ihn in den
  Papierkorb. Ob das Pro auf Live das kann, sagt sein Schreiber (`CAN`, `AB_MCP_Sync_Types::can()`); mit einem älteren
  bleibt der neue Eintrag auf der Kopie, mit dem Satz von vorher.
- Er bleibt auch, wenn sein Plugin auf Live fehlt oder aus ist. Bringt erst derselbe Klick das Plugin, geht der Eintrag
  mit dem nächsten.
- Kennt Live die Adressen des Typs noch nicht (das Plugin hat die Adressregeln nach dem Einschalten nicht erneuert),
  hält der Klick nach dem neuen Eintrag an, und die Karte bietet «Undo» an. Portfolio Post Type und Radius Team erneuern
  sie beim Einschalten selbst (gelesen).
- **Ein Typwechsel auf der Kopie ist nichts Neues** (eine Seite wurde zum Projekt, oder umgekehrt): Der Eintrag bleibt
  dort, auch vor dem ersten Abholen (`AB_MCP_Sync_Start::turned()`). Welcher Typ er war, sagt der Stand, mit dem die Kopie
  begann; hat ihn seither Live gewechselt, bleibt der Eintrag der Kopie ebenso. Kennt der Stand die Nummer nicht, haben
  die zwei Websites sie unabhängig vergeben, und der Eintrag geht als neuer mit. Gibt es keinen Stand (mit einem Code
  verbunden), gilt der Beitrag von Live mit derselben Nummer und demselben, nicht leeren Namen als derselbe; wurde er
  auf einer der zwei Websites umbenannt oder auf Live gelöscht, geht der gewechselte Eintrag dann als neuer mit.
- **Was ein Besucher einsandte,** ist nur an Strong Testimonials zu erkennen (`submit_date`). Füllt ein Formular einen
  Typ, den die Person in Custom Post Type UI oder Advanced Custom Fields angelegt hat, geht ein solcher Eintrag, der auf
  der Kopie neu ist, wie ein eigener mit. Auf der privaten Kopie sendet kein Besucher etwas ein, und was auf Live schon
  eingesandt war, ist auf der Kopie nicht neu. Löscht die Person einen solchen Eintrag auf der Kopie, kommt er auf Live
  in den Papierkorb wie ein eigener: Die Frage zählt ihn mit, und «Undo» holt ihn zurück. Was erst nach der Kopie
  eingesandt wurde, kennt sie nicht, und es bleibt.
- Was eine neue Seite über ihre Nummer nennt und heute mitgeht (Menüpunkt, Navigationsblock, `?p=…`), geht auch für einen
  neuen Eintrag mit. Ein Link mit der ausgeschriebenen Adresse wird wie bei einer Seite nur auf die Adresse von Live
  umgeschrieben: Heisst die Adressbasis des Typs auf den zwei Websites verschieden (`/projekte/`, `/portfolio/`), führt er
  auf Live ins Leere. Ein Feld von ACF oder Elementor, das einen Eintrag auswählt, wird nicht als Verweis gelesen, wie
  vorher.
- Ganz oder gar nicht: Fehlt auf Live das Beitragsbild oder eine Kategorie, bleibt der ganze Eintrag. Bei Seiten und
  Beiträgen fällt beides einzeln weg. Ein neues Bild der Kopie geht mit demselben Klick.
- Wer einen Typ in Custom Post Type UI samt Einträgen umbenennt, hat auf beiden Websites verschiedene Typen; der Eintrag
  bleibt.
- Eine Kopie, die vor dieser Fassung abgeholt wurde, bekommt ihre Paare beim nächsten Abholen aus dem Stand, mit dem sie
  begann.
- **Felder, die diese Fassung anders liest als die davor** (die zwei Zähler von Visual Portfolio an jeder Seite, Felder
  von ACF an diesen Typen, die Galerie von Radius Team): Ein Beitrag mit einem solchen Feld nennt daneben seine
  Prüfsumme nach der Regel davor (`before`, `AB_MCP_Sync_Canon::is_at()`). Gleicht sie dem Stand, mit dem die Kopie
  begann, gilt er als unverändert; was nur auf Live geändert wurde, bleibt dort. Wurde der Beitrag auf der Kopie nur
  geöffnet, rechnet sie bis zu 20 Besuche zurück (`VISITS`); nach mehr Besuchen nennt ihn die Frage als auf beiden
  geändert, und nach «Yes» gilt die Kopie. Auf Live werden keine Besuche zurückgerechnet: Hat Visual Portfolio dort
  seither gezählt und die Kopie denselben Beitrag geändert, nennt ihn die Frage auch als auf Live geändert. Beides gilt
  nur für Kopien von vor dieser Fassung, bis zum ersten Klick, der den Beitrag mitnimmt.
- In derselben Lage (Kopie von vor dieser Fassung, Visual Portfolio, seither ein Besuch auf Live) geht ein geänderter
  Text mit, ein auf der Kopie entferntes eigenes Feld bleibt auf Live aber stehen. An Bildern und Menüpunkten mit einem
  solchen Zähler fehlt der Vergleich nach der Regel davor: Sie heissen einmal «auf beiden geändert».
- Ein Beitrag mit einem Zähler wird beim Lesen der Kopie bis zu 22-mal geprüft statt einmal. Das kostet Rechenzeit, keine
  weitere Abfrage; gemessen ist es auf einer grossen Website nicht.
- In einem Paket, das ein Assistent holt, steht diese Prüfsumme nicht, weil eine ältere Live-Website es sonst ablehnt:
  Dort heisst ein solcher Beitrag einmal «auf beiden geändert», und jemand entscheidet.
- Hat die Kopie einen Eintrag in einen anderen Typ gewechselt, bleibt er dort; auf Live behält er seinen Typ.
- Fehlt auf Live nur die Datei eines Bildes, das dort noch in der Mediathek steht, gilt das Bild als vorhanden: Der
  Eintrag geht mit und zeigt dort so wenig ein Bild wie vorher.
- Gezählt werden die Anmeldungen nach dem Laden von AlphaBridge. Hat ein MU-Plugin oder ein früher geladenes Plugin
  denselben Namen schon beim Laden angemeldet, zählt diese erste nicht. Ist `debug_backtrace()` auf dem Server
  abgeschaltet, ist von keinem Typ das Plugin bekannt, und alle bleiben.
- Laufen auf den zwei Websites verschiedene, noch nie veröffentlichte Fassungen, von denen eine Formulare kennt und
  diese Typen nicht, kann ein Eintrag ohne Paar zweimal dastehen, als neu auf der Kopie und als neu auf Live.
  Kennt Live in dieser Lage die Kategorien dieser Typen noch nicht, lehnt es das Paket einer neueren Kopie ab, die solche
  Kategorien hat, bis auch Live aktualisiert ist.
- **«Undo», während das Plugin des Typs auf Live aus ist**, nimmt den Eintrag nicht zurück: Er bleibt, wie der Klick
  ihn brachte, alles andere geht zurück, und die Karte sagt, dass eine Änderung nicht ganz zurückging. Ist das Plugin
  wieder an, holt dasselbe «Undo» ihn zurück. Dasselbe gilt für eine neue oder geänderte Kategorie, deren Taxonomie mit
  dem Plugin fehlt (`AB_MCP_Sync_Engine::writer_of()`). Meldet inzwischen ein anderes Plugin der Tabelle denselben Namen an, legt
  «Undo» die Zeilen von vorher trotzdem zurück (gelesen, nicht gefahren). Unter «Details» sagt die Zeile, dass nur das
  Plugin fehlt, und hat den Knopf zu den Plugins (`AB_MCP_Sync_Types::waits()`), auch bei Popups und Formularen; läuft
  Pro dort nicht mit Lizenz, oder nennt die Zeile das Plugin nicht, bleibt der Satz zu AlphaBridge Pro.
- Gemessen an den Fassungen, die in `PLUGINS` stehen; Inhalte aus einem Page Builder in diesen Typen und mehrere
  Sprachen sind nicht gemessen.

## Sprachen (`AB_MCP_Sync_Languages`)

Neues geht nur in der Hauptsprache dieser Website live; alles andere Neue bleibt auf der Kopie, mit Satz und Knopf
(Sperre `*:language`), und mit Pro bleibt mit, was es als Kategorie braucht. Ein Objekt, das auf den zwei Websites
verschiedene Sprachen hat, bleibt ebenso (`*:language_apart`). Gefragt wird im Bericht und nochmals unmittelbar vor dem
Schreiben.

- Neues in der Hauptsprache kommt ohne Verknüpfung zu seiner Übersetzung an: Das Paket nennt keine Gruppe.
- Läuft auf Live kein Sprach-Plugin, entscheidet die Sprache der Website: Neues in dieser Sprache geht, anderes bleibt.
- Legt die Person eine wartende Kategorie auf Live von Hand an, hält AlphaBridge die zwei nicht von selbst für dieselbe;
  der Beitrag sagt das mit dem vorhandenen Satz.
- Eine neue deutsche Kategorie unter einer neuen englischen wird mit ihr gehalten, trägt aber selbst keine Sperre; ein
  Beitrag mit ihr geht wie bisher ohne sie live.
- Ohne Pro legt ein Klick keine Kategorie an: Ein Beitrag mit einer neuen Kategorie in einer anderen Sprache geht wie
  bisher ohne sie live.
- Wechselt eine Seite auf Live ihre Sprache nach dem Kopieren, aber vor dem ersten Klick, gibt es kein Paar (oben,
  «Wechselt eine Seite auf Live …»), und `*:language_apart` greift nicht: Die Rückfrage nennt sie als neu, und sie bleibt
  auf der Kopie, weil ihre Adresse auf Live vergeben ist. Die Seite auf Live bleibt, wie sie ist.
- Neue Bilder gehen wie bisher: Mit WPML kann ein Bild in der Mediathek von Live unter der falschen Sprache stehen; ein
  Besucher sieht das nicht.
- Was Live eben in einer anderen Sprache angelegt hat, kommt im selben Aufruf endgültig weg, bevor das Journal seine
  Nummer kennt. Bricht der Server genau dazwischen ab, bleibt ein Entwurf oder eine Kategorie liegen, wie bei jedem
  Abbruch.
- Findet erst die Frage vor dem Schreiben etwas und ist Pro älter, hält der Klick dort an, statt weiterzugehen.
- Ein Link auf eine Sprach-Subdomain der Kopie (`https://en.…`) steht unverändert auf Live; Menüs und Startseite je Sprache
  gehen nicht mit.
- Wechselt auf Live genau die Seite oder Kategorie ihre Sprache, die auf der Kopie in den Papierkorb kommt oder einem
  Beitrag zugeordnet wird, gilt das Paar weiter: Die Seite kommt auch auf Live in den Papierkorb («Undo» holt sie zurück),
  der Beitrag bekommt die Kategorie.
- Eine Seite, die auf Live endgültig gelöscht und auf der Kopie in einer anderen Sprache geändert wurde, bleibt mit dem
  Satz zum Löschen, nicht mit dem zur Sprache.
- Eine neue Vorlage (`wp_block`), der Live eine andere Sprache gibt, ist bis zum Entfernen im selben Aufruf
  veröffentlicht; ein Besucher sieht eine Vorlage nur über eine Seite, die sie zeigt.
- Wechselt die Hauptsprache von Live zwischen der Prüfung und dem Schreiben mit Pro, bleibt das Neue mit dem allgemeinen
  Satz.
- `wrong()` prüft das Ergebnis des Löschens nicht: Verweigert ein anderes Plugin das Löschen des eben angelegten Objekts,
  bleibt auf Live ein Entwurf oder eine leere Kategorie in der falschen Sprache liegen, ausserhalb des Rückwegs.

## Übersetzungen aus TranslatePress (`AB_MCP_Sync_Translations`)

Mit Pro geht live, was eine Person seit dem Kopieren auf der Kopie von Hand übersetzt hat, jeder Text für sich: nur
gewöhnliche Texte, ohne Link, Bild, Formatierung und Block. Hat Live denselben Text seither selbst geändert, bleibt der
von Live, und die Rückfrage und die Liste sagen es, mit dem Knopf, der jenen der Kopie nimmt. Was sonst auf der Kopie
bleibt (maschinelle, gehaltene, Sprachen ohne Tabelle auf Live), sagt ein Satz. Ohne Pro, mit einem älteren Pro, mit einer
älteren Kopie und für ein Konto, das auf Live nicht übersetzen darf, geht keine, und die Rückfrage sagt das, wo Live in
mehr als einer Sprache erscheint.

- Eine auf der Kopie entfernte Übersetzung bleibt auf Live.
- Ein Klick nimmt je Bündel (ein Sechzehntel der Texte einer Sprache) höchstens 40 Texte; der Rest geht mit dem nächsten.
- Bricht der Server genau während eines Textes ab, bleibt dieser eine beim «Undo» stehen. Ändert Live ein Bündel genau im
  Moment des Schreibens, bleibt das Bündel (höchstens 40 Texte), wie es dann ist, wie jedes andere Stück.
- Ist auf Live «Automatic Translation Memory» eingeschaltet, kann Live aus einer gebrachten Übersetzung eine eigene
  ähnliche ableiten; sie bleibt nach «Undo».
- Ein Text, der wie ein Schlüssel aussieht, bleibt ohne Hinweis. Ein kurzes Kennwort in gewöhnlichem Fliesstext erkennt
  die Prüfung nicht, wie bei Seiten.
- Haben die zwei Websites verschiedene Hauptsprachen, bleibt alles, mit dem Satz zu dem, was bleibt.
- «Use the translations from the copy» gilt bis «Cancel» an der Rückfrage danach. Schliesst jemand das Fenster, ohne «Cancel»
  zu drücken, bleibt die Wahl, und die nächste Rückfrage zählt die Texte mit; sie trifft nur den Stand von Live, den die
  Person sah.
- Übersetzungen gehen auch, wenn ihre Seite auf der Kopie bleibt.
- Eine Kopie von vorher hat keinen Anfangsstand je Text: Wurde eine Übersetzung auf Live in der Liste der Texte ganz
  gelöscht (nicht im Editor geleert), kommt jene der Kopie einmal wieder; die Rückfrage zählt sie, «Undo» nimmt sie zurück.
- Besucher können bis zum zweiten Teil des Klicks die neue Übersetzung schon dort sehen, wo derselbe Text bereits steht.
- Ein Bündel mit mehr Texten, als ein Paar fasst (rund 10'900), bleibt ohne Hinweis auf der Kopie.
- Texte aus Plugins und Theme, Adressen von Seiten, neue Sprachen und die Einstellungen von TranslatePress gehen nicht mit.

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
