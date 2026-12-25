# Grenzen des Kanonisierers (Z8, Zweig «Kanon»)

Gesammelte Gruppe-C-Grenzen der Codex-Runden 20 bis 26: seltene oder
konstruierte Schreibweisen, die der Kanonisierer absichtlich sperrt statt
umschreibt (`*:reference_spelling`, `*:unread_reference`,
`*:unread_credential`, `*:unreadable_value`). Je Grenze ein Satz mit
Beispiel und Sperrgrund; die Sperre trifft die Einheit (Spalte, Meta-Zeile,
Widget-Instanz, Option), nicht nur die Stelle. Alle Fälle sind in den
Suiten als Sperrfälle belegt (SyncCoreReads «unsafeAddresses»,
SyncNetTest, SyncCanonFormTest).

## Adressen und IDs

- Ein Verweis auf ein Objekt in einer Schreibweise, die nicht Byte für Byte
  so gespeichert ist, wie der Kern sie liest, sperrt – etwa `/?p=1&#50;`
  in einem Attribut oder `/?p=1\32` in CSS – weil die ID sonst an einer
  Stelle umgeschrieben würde, die der Kern anders liest (Runde 20).
- Ein doppelter JSON-Schlüssel, dessen verworfener Wert einen Verweis
  trägt (`{"url":"/?p=12","url":"x"}`), sperrt, weil `json_decode()` nur
  den letzten Wert kennt und der verworfene Verweis sonst stehen bliebe
  (Runden 20–23).
- Ein escapeter JSON-Schlüssel mit wirksamer ID (`{"\u0075rl":"/?p=12"}`)
  sperrt, weil kein Erzeuger des Kerns ihn so schreibt und der Pfad des
  Werts nicht Byte für Byte feststeht (Runde 20).
- Gemischte Slash-Escapes in derselben JSON-Adresse (`"\/blog/?p=12"`) und
  ungewöhnliche JSON-Escapes in einer Adresse (`"\u002f?p=12"`) sperren,
  weil die Adresse nicht in genau einer Schreibweise gespeichert ist
  (Runden 20, 23).
- Escapete CSS-Funktions- und At-Regel-Namen (`u\72l(…)`, `@imp\6Frt`) und
  Escapes oder Kommentare in einer Adresse (`url(/?p=1/**/2)`) sperren,
  weil der Browser mehr liest, als der Text zeigt (Runden 17, 20).
- Eine relative ID-Adresse in einer CSS-Variablen oder einem CSS-String
  ausserhalb von `url()`, `@import` und `image-set()`
  (`.x{--bild:"/?attachment_id=12"}`) sperrt, weil nur die Adresskonstrukte
  von CSS gelesen werden (Runden 22, 23).
- Eine Objektadresse in Titel, Alt-Text, Tooltip oder HTML-Kommentar
  (`<p title="/?p=12">`) sperrt, weil diese Stellen kein Leser des Kerns
  als Adresse liest (Runde 20).
- Eine root-relative Objektadresse in einem Textknoten mit
  Zeichenreferenzen wird nur umgeschrieben, wenn sie im gespeicherten
  Knoten genau einmal, an einem Adressanfang und ausserhalb jeder anderen
  Adresse steht (`<p>A &amp; B /?p=12</p>` wird umgeschrieben); sonst
  sperrt sie – nur dekodiert vorhanden (`&#47;?p=12`), zweimal dieselbe
  Adresse (`Preis &lt; 5: /?p=12, dann /?p=12`), Fundstelle in einem Wort
  oder in einer fremden Adresse (`&#47;&#63;p&#61;12 https://other.test/?p=12`)
  –, weil die Rohposition nicht eindeutig ist (Runden 21, 23, 24).
- Ein Verweis relativ zur Seite mit Ziffern (`../12/`, `index.php?p=12`)
  sperrt, weil er gegen die Adresse der Seite aufgelöst wird, die keine
  Regel kennt (Runden 11, 21).

## Abfragewerte (redirect_to, Share-Links)

- Ein kodierter Abfragewert in Klein- oder Mischschreibung der
  Percent-Escapes (`redirect_to=%2f%3fp%3d12`, `%2F?p%3D12`) sperrt, weil
  keine Kodierung (roh, `rawurlencode()`, `urlencode()`) den Wert Byte für
  Byte reproduziert (Runde 23). Das gilt für die eigene Adresse mit http
  wie mit https (`u=http%3a%2f%2fstaging.test%2f`).
- Ein Abfragewert, der tiefer als zwei Stufen verschachtelt ist
  (`?a=enc(/?b=enc(/?c=enc(/?p=12)))`), sperrt, weil die Rundreise sonst
  die Tiefe neu zählte (Runden 22, 23).
- Ein doppelt kodierter Abfragewert
  (`url=https%253A%252F%252Fstaging.test%252F%253Fp%253D12`) sperrt, weil
  erst eine zweite Dekodierung die Adresse zeigt, die kein Leser liest
  (Runden 23, 24).
- Ein Abfragewert in einer Adresse, die selbst nicht umschreibbar ist
  (seitenrelativ `wp-login.php?redirect_to=…`, ein Pfad ab «/», wenn die
  Kopie in einem Ordner liegt, eine andere Schreibweise des Hosts, auf der
  Live-Website die Adresse der Kopie), sperrt, weil die äussere Adresse nicht
  kanonisch ist (Runde 23). Nur http statt https ist keine andere Schreibweise: Der
  Host wird ersetzt, und der Wert mit ihm.
- Ein root- oder seitenrelatives Ziel in einem Abfragewert unter einem
  fremden Host – der Wert selbst oder eine Adresse in einem Share-Text –
  sperrt, wenn es eine Objektreferenz trägt, wie der Adressleser sie
  kennt: eine ID-Variable des Kerns mit Ziffern
  (`https://other.test/wp-login.php?redirect_to=%2F%3Fp%3D12`,
  `redirect_to=index.php%3Fp%3D12`, `//other.test/?u=%2F%3Fpage_id%3D13`)
  oder einen Pfad, den die Rewrite-Regeln auf eine ID-Variable abbilden
  (`%2Farchives%2F12%2F`; ohne lesbare Regeln jedes Ziffernsegment), weil
  das Ziel dort das Objekt der fremden Site meint. Ohne Objektreferenz
  bleibt der Wert frei: `?subject=Warum%3F`, `?subject=Preis%201%20%2F2`,
  `?text=Termin%20%2F2026%2F11%2F04`, `redirect_to=%2Fkontakt%2F`
  (Runden 24, 25).
- Eine ID in einem Abfragewert, die der Leser dort nicht wie gespeichert
  liest (eine Variable zweimal, `%2F%3Fp%3D12%26p%3D13`), sperrt den
  ganzen Wert, weil die Rundreise sonst eine andere Stelle umschriebe
  (Runde 23).

## Hosts

- http und https einer Adresse sind dieselbe Website, auch wo die Datenbank
  noch http nennt und die Anfragen über https kommen. Rechnet dort eine der
  zwei Websites in einer Anfrage ohne https, stimmt der Vergleich nicht:
  Seiten, die niemand geändert hat, gelten als geändert. Gemessen am
  25.12.2026 mit WP Staging: Im Klick kam das bei 442 Anfragen nie vor.
- Nennt die Datenbank https, werden seit dieser Regel nur Seiten anders
  verglichen, die in einem Abfragewert auf die eigene Website zeigen,
  verschlüsselt oder nicht. Wer davor schon verglichen hat, kann eine
  solche Seite einmal als auf beiden Seiten geändert sehen.
- Lässt das Werkzeug, das die Kopie macht, die Adresse der Live-Website
  verschlüsselt in einem Link stehen (`u=https%3A%2F%2Flive.test%2F…`), liest
  die Kopie sie dort wie die Live-Website ihre eigene, und die Seite gilt
  nicht als geändert. Mit einer Nummer darin (`%3Fp%3D12`) sperrt sie auf der
  Kopie, weil es die Nummer der Live-Website ist; die Seite gilt dann als
  geändert, wo sie auf der Live-Website nicht auch sperrt.
  Dasselbe gilt für die Adresse der Live-Website, die jemand auf der Kopie
  selbst in einen Link tippt, verschlüsselt oder nicht.
- Die Adresse der Kopie wird nur ersetzt, wo sie als Adresse steht oder in
  einem Abfragewert. Verschlüsselt an anderer Stelle geht sie mit auf die
  Live-Website: hinter «#» (`/#u=https%3A…`), im Pfad einer fremden Adresse
  (`https://other.test/save/https%3A…`), in einem data-Attribut. Ebenso ein
  Ziel, das nur als Pfad im Ordner der Kopie steht
  (`redirect_to=%2Fkopie%2Fkonto%2F`).
- Liegt die Kopie in einem Unterordner, geht ihre Adresse in der Schreibweise
  mit www (`https://www.live.test/kopie/kontakt/`), von Hand getippt,
  unverändert live und zeigt dort auf die Kopie. WordPress bietet diese
  Schreibweise nirgends an. Gemessen am 25.12.2026.
- Nennt ein Link die Kopie mit http statt https und mit einer Nummer
  (`http://staging.test/?page_id=12`), bleibt die Seite mit Grund auf der
  Kopie. Mit https geht sie live, mit der Nummer der Live-Website.
- Userinfo vor dem Host (`https://viewer@staging.test/?p=12`,
  `https://_user:pw@staging.test/`), eigener wie fremder Host, auch ohne
  Ziffer, sperrt, weil der URL-Parser einen anderen Host liest als der
  Text zeigt und Zugangsdaten im Text stehen können (Runden 23, 24).
- Ein Percent-Escape im Host oder direkt hinter dem eigenen Host
  (`https://staging.test%2Eother.test/?p=12`, `%73taging.test`) sperrt,
  weil der Browser einen fremden Host liest (Runde 23).

## data:-Adressen und Zeichensätze

- Ein data:-Kopf mit Klammer, ohne Komma innerhalb von 512 Bytes oder mit
  einem Typ, der nach dem Entfernen von Tabs und Zeilenumbrüchen keiner
  ist, sperrt dort, wo die Adresse strukturell als Adresse steht – als
  Wert eines Adressattributs (`src`, `href`, ein `srcset`-Kandidat), als
  Argument von `url()`, `@import` oder als Kandidat von `image-set()` in
  CSS, als Stringwert in geparstem JSON (auch einem Blockattribut oder
  einem Interactivity-Kontext) –, weil der Kopf nicht nach dem
  MIME-Sniffing-Standard lesbar ist. `data:` in Prosa, auch in
  Anführungszeichen (`Format: "Data: CSV/JSON"`), in einem anderen
  Attribut (`title`) oder als JSON-Schlüssel ist keine Adresse
  (Runden 23–25).
- Ein Parameter zweimal im data:-Kopf (`charset=utf-16le;charset=utf-16be`,
  `Name=a;NAME=b`) sperrt, weil der Standard den ersten nähme und das Netz
  nicht entscheidet (Runde 23).
- Ein data:-Körper mit Texttyp, der kein UTF-8 ergibt (UTF-16 ohne BOM und
  ohne XML-Deklaration, Nullbytes) oder einen unbekannten Zeichensatz
  nennt (`charset=koi8-r`), sperrt, weil der Text nicht gelesen werden kann
  (Runden 21–23).
- Eine Verschachtelung von Kodierungen über die Entfaltungsgrenzen hinaus
  (Tiefe 4, 64 Schichten) sperrt die Einheit als nicht zu Ende gelesen
  (Runden 20–22).

## Zugangsdaten in Code

- Code, dessen Klammerzählung nicht entscheidbar ist – ein RegExp-Literal
  mit `}` vor einem Namen (`{r:/}/,api_key:"…"}`, `x:1+/}/.test("x")`,
  `void /}/`, nach einer Division `x:1/2+/}/.test("x")`, `6/2 + /}/`, nach
  der Klammer von `if (a) /}/`) oder mehr geschlossene als geöffnete
  Klammern – sperrt, weil das Netz nicht entscheidet, ob ein Name in einem
  offenen Objekt steht. Gefragt wird nur für den Namen eines Zugangs; jeder
  andere sperrt so nicht (ein `style="a:1;b:2"` nach dem Ende eines Blocks
  eines Plugins, `<!-- /wp:acme/box -->`; «klick-svg»). In der
  Code-Schicht liest ein Scanner Token für Token; ein `/` nach einem Operanden (Bezeichner ausser Schlüsselwörtern,
  auch in Unicode, nach `.` jeder Name als Eigenschaft; Zahl, `)`, `]`,
  String-Ende, Postfix `++`/`--`) ist eine Division, der `/` eines
  HTML-Endtags (`</a>`) beginnt nichts: `a/b/c`, `(1)/2/3`, `x++ / 2 / 3`,
  `obj.if(a) / 2 / 3`, `1 / π / 3` und Prosa mit `</a> …, Ort: Zürich`
  bleiben frei (Runden 23–26).
- Dynamisch zusammengesetzte Namen in JavaScript (`${…}`, Verkettung)
  werden nicht als Zugangsdaten erkannt; das ist eine dokumentierte
  Grenze, keine Sperre (Runde 22).

## HTML ausserhalb der kses-Liste

- Tags und Attribute ausserhalb von `$allowedposttags` (ergänzt um iframe,
  script/style als Daten, img/picture/source mit srcset, sizes, class,
  data-*, dazu Symbole und Formulare, nächster Punkt) sperren als
  `html_outside_kses`, weil der Kern sie beim Speichern ohne
  `unfiltered_html` entfernte (Runden 16, 23, 24).
- Jeder Text mit HTML muss für sich abgeschlossen sein, denn die Seite wird
  am Stück gelesen. Endet er mitten in einem Kommentar, einem Tag oder einem
  Element, dessen Inhalt anders gelesen wird, oder mit `<` als letztem
  Zeichen, bleibt er liegen (`*:unreadable_value`), auch wo er harmlos wäre
  (ein vergessenes `-->`).
- WordPress darf einen Text nur zwischen seinen Tags schneiden
  (`AB_MCP_Sync_Html::holds_together()`). Ein rohes `<` oder `>` in einem
  Attribut, eine Blockgrenze oder der Anfang oder das Ende einer Kurzform in
  einem Textfeld, einem Symbol oder einem Kommentar hält ihn
  (`*:html_outside_kses`), auch wo es harmlos wäre: ein Alternativtext
  `a>b` aus einem Import, ein Textfeld mit `<!--more-->`. Die Editoren
  schreiben dort `&lt;` und `&gt;`. Ebenso ein Formular ohne sein Ende
  auf derselben Seite, im selben Block und in derselben Kurzform.
- Gleicht WordPress die Tags eines Texts aus (vor «Weiterlesen» in Listen,
  oder beim Speichern, wenn die Website es so einstellt), darf danach kein Tag
  dastehen, das vorher keines war (`AB_MCP_Sync_Html::balances()`).
- Was WordPress im Browser selbst einsetzt, liest hier niemand: Setzt eine
  Angabe `data-wp-bind--…` eine Adresse, ein Ereignis oder `srcdoc`, bleibt
  der Text liegen, ebenso ein Daten-Skript mit einer Kennung `wp-…`. Andere
  Angaben `data-wp-…` gehen (etwa `hidden`, `aria-expanded`).
- Ein Wert, der nur aus `<` besteht (ein Vergleich in den Einstellungen
  eines Plugins), geht mit; ` <`, `a <` und das Zeichen als Titel oder
  Inhalt bleiben liegen.
- Nicht gelesen wird, was Filter und Kurzformen von Plugins aus einem Text
  machen.
- Eine Formel (`math`), deren Elemente nicht in ihrer Reihenfolge schliessen,
  bleibt liegen (`*:html_outside_kses`), auch wo der Browser sie zeigt.
- Von den Skripten gehen nur Daten mit, `application/ld+json` und
  `application/json`; `importmap` und `speculationrules` sagen dem Browser,
  was er laden soll, und bleiben wie jedes Skript liegen (`*:script`).
- Symbole und Formulare der Block-Plugins gehen mit, Tag für Tag und Attribut
  für Attribut nach den Listen `SVG` und `FORMS` in
  class-sync-credentials.php («klick-svg»). Gesperrt bleiben in svg: script,
  style, a, image, foreignObject, animate, set, text, filter, pattern,
  marker, jedes on…, jede Adresse ausser `#…` (use, Verlauf, `url(…)`, auch
  in style). In Formularen: `formaction`, `src`, `list`, ein Kennwortfeld mit
  einem Wert und jedes Feld, dessen Name oder Kennung wie ein Zugang heisst,
  ganz oder in einem Teil zwischen Klammern (`a[token]`, `a[token][b]`;
  `fields[name]` ist frei).
- In CSS stehen in svg nur diese Funktionen (Liste `SVG_FUNCTIONS`): url mit
  `#…`, var, calc, min, max, clamp; rgb, rgba, hsl, hsla, hwb, lab, lch,
  oklab, oklch, color, color-mix; matrix, translate, translateX, translateY,
  scale, scaleX, scaleY, rotate, skew, skewX, skewY. Jede andere sperrt:
  image-set, image und src machen aus einem Text eine Adresse, auch über
  eine Variable (`--b:'https://…'`, `image-set(var(--b) 1x)`).
- svg und select sperren auch dort, wo der Browser sie anders lesen kann als
  die HTML-API: ein Tag darin, das nicht zu ihnen gehört, ein Tag im Text von
  title oder desc, CDATA, in svg ein Tag ohne sein Ende (`<path …>` ohne
  `/>` und ohne `</path>`, sonst erlaubtes HTML; in select ist das Ende von
  option und optgroup freigestellt), ein leeres `<svg/>`.
- math ebenso: title, textarea, style, script oder iframe darin, CDATA; und
  nach einer Formel jedes dieser Tags, dessen Inhalt ein `<` hat, weil der
  Browser `</math>` übergehen kann. Gewöhnliche Formeln gehen mit.
- svg, math, select und Formulare werden ab WordPress 7.0 gelesen
  (`ICONS_SINCE`); darunter sperren sie. Geprüft an den Fällen von
  SyncCoreReadsTest:

  | WordPress | Ergebnis |
  |---|---|
  | 6.9 | nicht geprüft, darum gesperrt; `ICONS_SINCE` sinkt, sobald die Fälle dort bestehen |
  | 7.0.2 | alle Fälle bestehen |
  | 7.1.3 | alle Fälle bestehen |
  | 7.2 | alle Fälle bestehen |
  | neuer | nicht geprüft, wird gelesen (keine obere Grenze) |

  Wer die WordPress-Fassung der CI hebt, fährt diese Fälle mit und trägt sie
  hier ein; einen Ordner einer anderen Fassung nimmt die Umgebung auf dem Mac
  mit `AB_IT_WP_CORE` und `AB_IT_WP_VERSION` (tests/integration/README.md).
  Verglichen ist mit einem HTML-Parser nach dem Standard, nicht mit einem
  Browser.
- `action` eines Formulars sperrt, wo es auf die Kopie zeigt und nicht
  umgeschrieben wird: der Host in anderer Schreibweise
  (`https://Staging.test/suche/`, mit www. oder Port), ein Pfad ab «/» in
  den Ordner einer Kopie (`/kopie/suche/`). An jedem anderen Tag, etwa in
  einem Link, bleibt eine solche Adresse ohne Nummer stehen, wie sie ist.
  Ein Ziel, das relativ in den Ordner der Kopie führt
  (`../kopie/wp-admin/admin-post.php`), geht unverändert mit.
- Ein Formular von Kadence Blocks nennt seine Seite mit ihrer Nummer
  (postID, `_kb_form_post_id`, der Anfang von uniqueID und `_kb_form_id`).
  Hat die Seite auf der Live-Site eine andere Nummer oder noch keine (eine
  neue Seite), sperrt sie als `*:possible_reference` und bleibt auf der
  Kopie. Auf einer Kopie ohne «Make a staging copy» bleibt eine Seite mit
  einem solchen Formular, die auf beiden Websites verschieden ist, liegen,
  ohne dass die Person dort wählen kann, auch bei gleicher Nummer.
- Ein Auswahlfeld, das Seiten mit ihrer Nummer anbietet (`<select
  name="page_id"><option value="12">`), geht mit den Nummern der Kopie mit;
  auf einer Seite, die es dort neu gibt, stimmen sie nicht.
- Ein Zugang, dessen Name nicht am Feld selbst steht, wird nicht erkannt:
  der Name nur in placeholder, title oder label, ein Kennwort in einem
  anderen Attribut als value (`data-value`). Bekannte Formen eines Zugangs
  (`sk_live_…`, JWT, PEM) sperren auch dort.
- Eine data:-Adresse in `href` oder ein data:-Bild, dessen Bytes nicht zu
  seinem Typ passen (`data:image/png` mit SVG-Bytes), sperrt, weil ein
  eingebettetes Dokument mehr tragen kann als ein Bild (Runden 16, 22).

## Serialisierte Werte (Zweig 11b)

- Seit Zweig 11b liest das Netz die Zugangsdaten einer Meta-Zeile, einer
  Option und eines Widget-Bereichs entpackt, jeden Schlüssel und jedes
  Blatt für sich; die Verweise zählt es weiter über den Rohwert
  (GRENZEN-STRUKTUR.md, Abschnitt «Serialisierte Werte im Netz»). Ein
  serialisierter Wert, der aus seinem Wert nicht Byte für Byte zurück
  serialisiert, wird zusätzlich über jede Zeichenkette seines Formats
  gelesen, jede für sich, weil das Entpacken dort etwas verworfen haben
  kann (ein Schlüssel zweimal, Bytes nach dem Ende). Ein Wert, bei dem
  nichts verloren ging (eine Gleitkommazahl, geschrieben mit einer anderen
  `serialize_precision` als der der prüfenden Site: 17 Stellen,
  `d:0.10000000000000001;`, schreibt jedes PHP mit
  `serialize_precision=17`, auch PHP 8.5, und PHP vor 7.1 als Vorgabe;
  ein Schlüssel aus Ziffern als Text), urteilt so wie sein Inhalt: Prosa
  darin bleibt frei (SyncNetTest
  `testAValueThatDoesNotSerializeBackIsReadByTheStringsOfItsFormat`).

## Zugangsdaten nach festen Formaten (Zweig 11b)

Neben den Namen mit Wert (oben) zählt das Netz feste Formate, wo immer sie
stehen und welcher Name auch davorsteht: im einfachen Wert, im Blatt eines
serialisierten Werts (auch verschachtelt), in `post_content`, in Meta, in
einer Option und im Widget, in jeder Schicht (Dekodierungen, Base64,
`data:`). Neuansatz nach dem Stopp (Thomas 09.11.2026 früh, «a»,
decisions.md). Jede Regel wurde vor dem Commit in WordPress über die zehn
Tutorials (`tests/fixtures/sync-tutorials.php`) und 47 Prosafälle in den
sieben Formen gezählt: gegenüber `8df6146` sperrt kein gewöhnlicher Text
neu.

- Tokens eines Dienstes nach Präfix und Form (`TOKENS`): `ghp_` und 36
  Buchstaben und Ziffern, `github_pat_` und 36 oder mehr, `sk_live_` und
  `rk_live_` mit 24, `AKIA` und 16 Grossbuchstaben und Ziffern (auch als
  Anfang eines längeren Laufs: der ganze Lauf ist der Wert; nie in Base64:
  links kein Zeichen aus `[A-Za-z0-9+/]`, rechts nach dem Lauf kein kleiner
  Buchstabe, `+` oder `=`, Codex-Runde 5 zu 11b, C1: «Binärdaten
  (Base64): /AKIA…g==» bleibt frei; vor einem «/» sperrt der Schlüssel,
  dort beginnt der Scope von SigV4, `AKIA…/20261109/eu-central-1/s3/
  aws4_request`, Codex-Runde 6, A1; die ID der AWS-Doku bleibt dort frei,
  weil ihr Wert am «/» endet), `xoxb-` und
  `xoxp-` mit ihren Nummern, Mailchimp mit 32 Hex und `-us` mit der Nummer
  des Rechenzentrums (aufgenommen, weil zwei der zehn Tutorials seinen
  Schlüssel nennen, keines in dieser Form). Die Form entscheidet, kein Wort
  darin: `…EXAMPLE`, `fake`, `my_` im Token sperren (Codex-Runde 3 zu 11b,
  A1); frei ist nur ein dokumentiertes Beispiel als ganzer Wert (Liste
  unten).
- Ein JSON Web Token (`JWT`): drei Teile base64url, der Kopf `eyJ…` ein
  Objekt von JSON mit `alg`, Nutzlast und Signatur base64url. Gekürzt
  (`eyJhbGciOi…`) hat er keine zwei Punkte.
- Der Header `Authorization` (auch `Proxy-Authorization`) mit `Bearer`
  oder `Basic` am Anfang einer Zeile oder eines Felds (`AUTHORIZATION`): am
  Textanfang, nach einem Zeilenumbruch, nach «;» (Zeile mit Headern), nach
  einem Anführungszeichen (`-H "…"`) oder nach dem «:» eines Header-Arrays.
  `Bearer` sperrt mit einem Wert in der Form eines Tokens: ab 20 Zeichen
  aus dem Vorrat von b64token (RFC 6750), mit oder ohne Ziffer
  (`TOKEN_LENGTH`; Steuerung nach Codex-Runde 4 zu 11b, wie nach Runde 2).
  Frei bleiben ein exakter Platzhalter, ein gekürzter Wert («…» oder
  «...» unmittelbar danach oder darin), ein Wert unter 20 Zeichen
  (`abc123`, `TOKEN`, `REVIEW_ONLY`) und ein wortartiger Platzhalter: nur
  Buchstaben in einer Schreibweise, in Gruppen aus mindestens zwei
  Buchstaben, getrennt durch «_» oder «-», ohne Ziffer
  (`WORD_PLACEHOLDER`: `your_api_token_goes_here`,
  `YOUR-PERSONAL-ACCESS-TOKEN`); ohne Trennzeichen keine Ausnahme
  (`abcdefghijklmnopqrstuvwx` sperrt). Codex-Runde 4 zu 11b, B: vorher
  sperrte jeder Wert, auch die Beispiele der API-Anleitungen
  («Authorization: bearer TOKEN» von GitHub, «Bearer abc123»).
  `Basic` zählt nach dem Ort des Werts (Thomas, 09.11.2026 vormittags,
  «A: nach Kontext», decisions.md; `prose_unit()`): in `post_content`
  nicht, für jedes Paar und jede Schreibweise, auch `admin:admin` (Grenze
  C wie Zugangsdaten in Prosa, unten); überall sonst, in der Meta von
  Post, Term und Menüeintrag, in Optionen, Widgets und den anderen Spalten
  wie `post_excerpt` und der Beschreibung eines Terms, in der Art wie im
  Export und im Paket, sperrt es an jeder Stelle der Regel, wo das Base64
  zu `user:password` dekodiert: jedes Paar, auch ein dokumentiertes
  Beispiel (`Aladdin:open sesame` aus RFC 7617, `user:password`) und eine
  gespeicherte Liste von Headern (`{"headers":["Authorization: Basic …"]}`,
  als einfacher Wert und als Blatt). Frei bleibt dort nur ein Passwort
  (bei leerem Passwort der Benutzer: ein Schlüssel als Benutzer), das ein
  exakter Platzhalter ist (`admin:YOUR_PASSWORD`). Die Weiche hängt an der
  Einheit, aus der der Wert stammt (`$at`, `$kind`), nicht an der Stelle
  im Text: was aus `post_content` stammt, urteilt im Export und im Paket
  wie `post_content`; das CSS eines Themes, das als `post_content`
  gespeichert ist, zählt Basic. Die Liste der Beispielpaare und die
  Sonderregel für Standardzugänge der Runden 5 und 6 sind gestrichen. Der Wert endet an «;» und «,»: ein Feld
  danach wird als eigenes gelesen (Codex-Runde 3 zu 11b, A3).
  `"Authorization":` von JSON und `Authorization=` oder `=>` zählen wie
  bisher nach dem Namen.
- Ein privater Schlüssel in PEM (`PEM`: RSA, EC, OPENSSH, ENCRYPTED, PGP …
  PRIVATE KEY, bis zur END-Zeile derselben Bezeichnung): wo sein Körper
  ohne die Kopfzeilen eines verschlüsselten Schlüssels und ohne die
  Prüfsumme von PGP gültiges Base64 ist (nur das Alphabet mit Auffüllung,
  eine Länge in Vielfachen von vier), auch auf einer Zeile oder mit `<br>`.
  Frei bleiben ein gekürztes Beispiel (`...`, `…`), Text im Block
  («(dein Schlüssel)», «Hier kommt der Key 2 hin»), ein Wort einer anderen
  Länge, ein Satz mit BEGIN und END, öffentliche Schlüssel und
  Zertifikate.
- Der Wert eines Login-Cookies (`COOKIE`) in der Form von
  `wp_generate_auth_cookie()`: ab dem ersten «|» der Ablauf mit zehn
  Ziffern, das Token mit 43 Buchstaben und Ziffern, das HMAC mit 64 Hex,
  jedes «|» roh oder URL-kodiert. Mit dem Namen des Cookies oder ohne (ein
  Blatt für sich), was auch immer der Benutzer ist: mit Leerzeichen roh,
  als «+» und als `%20` (Codex-Runde 3 zu 11b, A4). Frei bleiben der Name
  allein (`wordpress_sec_[hash]`), ein gekürzter Wert, `deleted` und
  `wordpress_test_cookie`.
- Passwort- und Secret-Felder nur in Code- und Konfigurationsform: `=`,
  `=>`, `"password":` von JSON, das Array von PHP (alle schon vorher) und
  neu der Schlüssel des serialisierten Formats mit Wert
  (`s:8:"password";s:…;`, `i:`, `d:`) in einem Text, der nicht entpackt
  wird (eine Spalte, ein Blatt, ein Bruchstück in Prosa).
- Ein Platzhalter ist nur einer in exakter Form als ganzer Wert
  (`PLACEHOLDER`): `<token>` (in HTML `&lt;token&gt;`), `{var}`, `{{var}}`,
  `$VAR`, `${VAR}`, `YOUR_` mit Grossbuchstaben (`YOUR_TOKEN`,
  `YOUR_PASSWORD`), `xxx` (auch in Gruppen, `xxxx xxxx`), `***`, `...`,
  `…`, `[REDACTED]`; nie als Teil eines Worts (Codex-Runde 3 zu 11b, A1).
- Öffentlich dokumentierte Beispielwerte (`EXAMPLES`, Steuerung nach
  Codex-Runde 4 zu 11b) sind frei, nur als ganzer Wert und in jeder Form,
  die das Netz nach dem Wert beurteilt: als Token eines Dienstes, als JWT,
  nach Bearer (Basic geht nach seinem Ort, oben, ohne Liste). Höchstens ein
  «.» am Ende fällt vor dem Vergleich weg, das Satzende (Codex-Runde 5 zu
  11b, A5): der Geheimschlüssel von AWS mit «.» bleibt frei, mit «..»
  sperrt er. Ein Zeichen
  mehr oder weniger sperrt (die Access Key ID der AWS-Doku mit einer 2
  dahinter, ein echt gebildeter AKIA-Schlüssel mit `EXAMPLE`, ein
  verändertes Token von jwt.io). Die
  Liste steht als SHA-256 des genauen Werts im Code, nie als Wert, damit
  der Push-Schutz von GitHub und andere Scanner nichts finden; die Tests
  setzen jeden Wert aus Teilen zusammen und prüfen ihn gegen seinen Hash.
  Gelesen an der Quelle am 09.11.2026:
  - AWS IAM User Guide, «Manage access keys for IAM users»: die Access Key
    ID des Beispiels (`AKIA` und 16 Zeichen, endet auf `EXAMPLE`) und der
    Secret Access Key des Beispiels (40 Zeichen, endet auf `EXAMPLEKEY`);
  - jwt.io: das Token des Debuggers vor 2024 (HS256, sub 1234567890, name
    John Doe, iat 1516239022, Schlüssel `your-256-bit-secret`) und seit
    2024 (dazu `admin: true`, Schlüssel
    `a-string-secret-at-least-256-bits-long`); beide hier mit HMAC aus dem
    dokumentierten Schlüssel nachgerechnet, die Seite zeigt das Token nur
    als Bild;
  - RFC 6750, Abschnitte 2.1 bis 2.3 und 4: das Access Token des
    Beispiels (15 Zeichen, nach Bearer schon unter 20 frei);
  - Slack, docs.slack.dev/authentication/tokens: die drei Beispiele von
    Benutzer-Tokens mit den Nummern 111, 222 und 333 (kurz, vor August
    2016, mit langem Geheimnis).
  GitHub (Blog zu den Formaten der Tokens) und Stripe (Seite der
  API-Schlüssel) zeigen kein vollständiges Token einer der Formen oben;
  `sk_test_…` zählt nicht. Dazu die Base64-Werte aus RFC 7617
  (`Aladdin:open sesame`) und MDN (`aladdin:opensesame`): sie wirken nur
  noch nach Bearer (`Authorization: Bearer` mit einem davon bleibt frei,
  auch in `post_content`, wie auf `d37bc83`); Basic fragt keine Liste
  mehr und geht nach seinem Ort (Codex-Runde 8 zu 11b, C1: sie zu
  streichen, hätte diesen Bearer-Fall neu gesperrt).
  Gezählt mit einer AWS-Anleitung mit beiden
  Schlüsseln (Fliesstext und `aws configure`), zwei JWT-Anleitungen, dem
  Beispiel aus RFC 6750, dem Block der Slack-Doku, dem Geheimschlüssel von
  AWS nach Bearer und im Basic-Paar: auf `8df6146` frei, vor der Liste
  gesperrt, mit ihr frei in allen sechzehn Formen der Vergleichstabelle.

Grenzen (Gruppe C):

- Zugangsdaten in Prosa sperren nicht, wie auf `8df6146`: «password:
  Sommer2026» im Beitragstext, `<p>password: …</p>` vor einem Endtag
  (Codex-Runde 3 zu 11b, A2), «user: anna, password: …» (A3), «Token:
  Zugreihenfolgemarkierung», «Password: RESET». Grund: `wp_get_post` gibt
  den Rohinhalt eines Beitrags ohnehin aus
  (`includes/tools/class-tools-content.php:83`); verweigert werden dort nur
  Meta-Schlüssel mit Namen eines Zugangsdatums. Prosa zeigt das
  Lesewerkzeug also schon heute; das Paket zeigt nichts, was es nicht
  zeigt. Ein Name mit Doppelpunkt in Prosa lässt sich nach der Form nicht
  von einem Satz unterscheiden (der Versuch auf `heikel/z8-netz-referenz`
  scheiterte an A2 und A3); die festen Formate oben schon.
- `Authorization` im Satz («den Header Authorization: Basic mit …»), nach
  einem Tag (`<code>Authorization: …`) oder nach «,» steht am Anfang
  keiner Zeile und keines Felds und zählt nicht nach seinem Wert; so
  bleiben die Beispiele in Code-Blöcken (T1, T3, T10) frei. Ein Token
  einer festen Form sperrt auch dort.
- Andere Schemata als Bearer und Basic (`Token`, `Digest`) zählen nicht
  nach dem Wert, und `Bearer` ohne `Authorization` davor nicht
  (`Bearer REVIEWONLY`, «This is a bearer instrument.»); ein Token einer
  festen Form darin sperrt.
- Ein Platzhalter `<token>` unkodiert in einem Text sperrt in WordPress
  weiter als Tag ausserhalb der kses-Liste (vorbestehend).
- Codex-Runde 5 zu 11b, A1 und A2: ein echter Wert nach `Authorization:
  Bearer` bleibt frei, wo er kürzer als 20 Zeichen aus dem Vorrat von
  b64token ist (A2: `R7v2K9m4Q6s8T3p5N1x`, 19 Zeichen; mit einem `Z`
  dahinter sperrt er; ein einzelner Punkt am Ende zählt nicht mit, er
  schliesst den Satz) oder wortartig: nur Buchstaben in einer
  Schreibweise, in Gruppen aus mindestens zwei Buchstaben, getrennt durch
  «_» oder «-», ohne Ziffer (A1: `birke-wolke-fluss-kiesel`;
  `WORD_PLACEHOLDER`). Grund: Anleitungen und Platzhalter bleiben frei
  (decisions.md, 09.11.2026 früh, Punkt 7 (b); Codex-Runde 4, B). Ein
  zufälliges b64token ab 20 Zeichen ist wortartig höchstens mit
  2 · (28/64)^20 ≈ 1,3 · 10^-7 (nur kleine Buchstaben, «_» und «-» oder nur
  grosse und diese, dazu Gruppen aus mindestens zwei Buchstaben); eines
  nur aus Buchstaben und Ziffern (Base62, Hex, Base32) nie, es hat kein
  «_» oder «-». Eine echte Form, die so aussieht: eine Passphrase aus
  Wörtern mit «-» (Diceware). Was das Restrisiko klein hält: ein Feld mit
  dem Namen eines Zugangsdatums sperrt nach dem Namen, welcher Wert auch
  darin steht. Die Zugangsprüfung (`AB_MCP_Sync_Credentials::flat()` und
  `unit()`) sperrt so `name=…`, `"name": …`, `'name': …`, die Schlüssel
  einer Struktur (auch JSON und serialisiert) und den Namen eines
  Formularfelds; das Netz sperrt nach dem Namen `name']=…`, `=>`, `{name:`
  im Code und `name: "…"` am Textanfang. Ob ein Name der eines
  Zugangsdatums ist, sagt `AB_MCP_Redactor::redacts_key()`, in dieser
  Reihenfolge:
  1. der Name wie geschrieben, in kleinen Buchstaben
     (`is_credential_key()`): genau ein Wort von `CREDENTIAL_EXACT`
     (`pass`, `token`, `tokens`, `secret`, `secrets`, `password`,
     `passwords`, `passphrase`, `passphrases`, `passcode`, `passcodes`,
     `pwd`, `pwds`, `otp`, `otps`, `credential`, `credentials`; nicht
     `passes`: `passes` und `userPasses` sind keine Namen eines
     Zugangsdatums, Codex-Runde 7, C1) oder irgendwo
     wörtlich ein Teil von `CREDENTIAL_NEEDLES` (darunter `api_key`,
     `apikey`, `access_token`, `consumer_key`, `oauth`, `_token`,
     `_secret`, `_password`, `passwd`): ja;
  2. der normalisierte Name (`normalize_key()`: camelCase getrennt, «-» und
     Leerzeichen als «_», kleine Buchstaben) ist einer von `EXTRA_NAMES`
     (`authorization`, `proxy_authorization`, `auth`, `user_pass`,
     `user_activation_key`, `php_auth_pw`) oder von `ab_mcp_redact_keys`:
     ja;
  3. sein erstes Wort ist eines von `ABOUT` (`has`, `is`, `total`, `num`,
     `count`, `max`, `min`, `use`, `show`, `enable`, `require`): nein;
  4. sein letztes Wort ist eines von `CREDENTIAL_EXACT` oder
     `authorization`, oder ein Teil von `CREDENTIAL_NEEDLES` ohne «_» am
     Anfang steht darin: ja.
  Darum bleiben `hasToken`, `show-password` und `totalTokens` frei (Schritt
  1 findet wörtlich nichts, Schritt 3 nimmt sie aus), während `has_token`,
  `show_password` und `total_tokens` sperren (Schritt 1 findet `_token`
  und `_password`, vor der Ausnahme); `consumer_key` sperrt in Schritt 1,
  `user_activation_key` in Schritt 2, `githubToken`, `accessToken` und
  `userPassword` in Schritt 4. Geprüft am 09.11.2026: `github_token`,
  `webhook_secret`, `api_key` und `aws_secret_access_key` sperren;
  `bearer`, `jwt`, `key`, `cookie`, `session_id`, `signature`, `hmac`,
  `dsn`, `client_id` und `pin` sind keine solchen Namen. Prosa
  zeigt `wp_get_post` ohnehin. Betroffen ist also nur ein solcher Wert in
  einem Feld mit einem anderen Namen, in Prosa nach einem Doppelpunkt
  (`github_token: …` ohne Anführungszeichen) oder im Text.
- Codex-Runde 5 zu 11b, A3: ein Wert nach Bearer mit «...» darin, mit
  «...» oder «…» unmittelbar danach, gilt als gekürzt und bleibt frei
  (`R7v2K9m4...Q6s8T3p5N1xZ`). Die Schärfung der Steuerung (gekürzt nur,
  wo ohne die Auslassung weniger als 20 Zeichen bleiben) ist nicht gebaut:
  gezählt am 09.11.2026 sperrte sie das Tutorial T3 mit dem Header auf
  eigener Zeile neu («<code>\nAuthorization: Bearer
  eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOi…», auf `8df6146` und
  `5312d68` frei, ein Fall von B in Codex-Runde 4), ebenso denselben
  gekürzten JWT mit «...» und einen gekürzten Schlüssel von Stripe mit
  14 Zeichen vor «...». Keine bekannte Tokenform enthält drei Punkte
  hintereinander; ein JWT hat einzelne zwischen seinen Teilen.
- Grenze C, `Basic` in `post_content` (Thomas, 09.11.2026 vormittags,
  «A: nach Kontext», decisions.md): ein Header `Authorization: Basic …`
  im Text eines Posts sperrt nicht, welches Paar auch darin steht, auch
  ein echtes (`admin:admin`, `review:Sommer2026`), am Textanfang, nach
  einem Zeilenumbruch und in Anführungszeichen. Grund wie für Zugangsdaten
  in Prosa: `wp_get_post` gibt den Rohinhalt ohnehin aus
  (`includes/tools/class-tools-content.php:83`). Gezählt am 09.11.2026:
  die Anleitungen mit Basic von Quarkus (`Alice:secret`), Swagger
  (`demo:p@55w0rd`), Ruby (`my_account:my_password`), Veeam, RFC 7617,
  MDN und curl bleiben in `post_content` frei; gegenüber `8df6146` sperrt
  dort kein gewöhnlicher Text neu. `"Authorization":` von JSON und
  `'Authorization' =>` sperren dort wie auf `8df6146` nach dem Namen.
- Seltener Fall nach demselben Entscheid: eine Anleitung mit einem
  Basic-Header ausserhalb von `post_content` (ein HTML-Widget, die
  Beschreibung eines Terms, ein Auszug, ein Meta-Feld eines Builders)
  sperrt. Gezählt: das Tutorial T10 mit dem Header auf eigener Zeile, die
  Anleitungen von Veeam und CycleSoftware, das Beispiel aus RFC 7617 und
  die Anleitungen von Quarkus, Swagger, Ruby, MDN, curl und mit
  `admin:admin` oder `review:Sommer2026` sperren in Meta, Option, Widget,
  `post_excerpt` und der Beschreibung eines Terms, in `post_content` nicht.
  Steht der Header wie in der Spur von curl (`> Authorization: Basic …`)
  nach einem Zeichen, steht er am Anfang keiner Zeile und zählt nicht nach
  dem Wert (die Grenze der Stellung oben).
- Die Anzeige der Schreiber (`AB_MCP_Sync_Post_Writer::shown_value()`,
  `checked_before()`) fragt `over_name()`, das keinen Ort kennt: sie
  verbirgt jedes Paar von Basic, auch aus `post_content`. Das hält
  nichts fest, was das Paket enthält, und zeigt nur weniger.
- Ein dokumentiertes Beispiel in einem Feld mit dem Namen eines
  Zugangsdatums (`aws_secret_access_key = …`, `"password": "…"`) sperrt
  weiter wie auf `8df6146`: dort sperrt die Zugangsprüfung
  (`AB_MCP_Sync_Credentials::flat()`) nach dem Namen, vor dem Netz und ohne
  den Wert anzusehen («Values are never looked at, only names»). Die Liste
  dort gelten zu lassen, hiesse, diese Prüfung Werte vergleichen zu lassen;
  das ist eine eigene Entscheidung, nicht Teil dieses Zweigs.
- `define( 'DB_PASSWORD', '…' )` aus `wp-config.php` ist keine der Formen
  oben und bleibt frei wie auf `8df6146` (Tutorials zu `wp-config.php`
  zeigen `password_here`).
- Ein JWT ohne Signatur (`alg: none`, zwei Punkte und nichts danach) und
  ein Login-Cookie in der Form vor WordPress 4.0 (ohne Token) zählen nicht
  nach der Form.
