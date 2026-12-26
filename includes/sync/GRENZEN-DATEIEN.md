# Grenzen: Dateien der Site (Z8b, Zweig 7 und 8)

Benannte Grenzen des Abgleichs der Dateien der Site (Must-use-Dateien, Sprachdateien, Dateien der Uploads), angelegt
mit der zweiten Behebung des Free-Teils von Zweig 7 (`heikel/z8b-dateien`) nach dem Muster von
`includes/sync/GRENZEN-CODE.md`: Befunde, die weder den Normalfall noch eine Kernzusage treffen, oder eine Sperre,
die im Normalfall greift und bewusst so bleibt.

Je Eintrag: Name, aktuelle Fundstelle (Stand der Zeile im Baum, in dem der Eintrag geschrieben wurde; die Funktion ist
die dauerhafte Angabe), Quelle, «trifft Normalfall» und Begründung.

### G-7-1 Eine von Hand abgelegte Datei in einem Jahr/Monat-Ordner bleibt gesperrt, solange die Anhangslisten des Ordners verschieden sind

- **Fundstelle:** `AB_MCP_Sync_Env::media_maybe()` (`includes/sync/class-sync-env.php:3138`), `groups_of()` (:3111),
  `attached_line()` (:2290); die Auswahl der Einheiten in `candidates()` (:1590); der Sperrgrund `files:media_file`
  in `CODE_LOCKS`.
- **Quelle:** Behebung des Free-Teils von Zweig 7, (a) (Codex HOCH 1, Fable M2), und ihre zweite Behebung (a'), (e).
- **Was:** Eine Datei der Uploads, die nur eine Seite hat, wird weder angelegt noch entfernt, wo die Dateilisten der
  Anhänge ihres Ordners (die ersten zwei Ordner des Pfads, oben `''`) auf beiden Seiten nicht gleich sind, auf einer
  Seite nicht ganz gelesen wurden, einen Pfad halten, der sich nicht sicher einem Pfad unter den Uploads zuordnen lässt
  (`unsure`), oder von der Staging-Site nicht gesendet wurden (`wp_site_export` ohne `attachment_lists=true`). Sie ist
  dann gesperrt (`files:media_file`). Das trifft auch eine von Hand abgelegte Datei, die keinem Anhang gehört: Solange
  sich die Mediathek in diesem Monat zwischen den Seiten unterscheidet, was im Relaunch der gewöhnliche Fall ist, bleibt
  sie gesperrt. Als Einheit bietet der Bericht unter den Uploads nur an, was `candidates()` wählt (:1590): direkt oben
  jeden Eintrag, der kein Ordner ist, ausser `.htaccess` und `.user.ini` (`UPLOADS_TOP`), `fonts`, den Namen von
  AlphaBridge (`ab-mcp-undo`, `ab-mcp-store-*`) und den Dateien der Anhangslisten; in einem Jahresordner (Name aus vier
  Ziffern, ein Ordner, keine Verknüpfung) jeden Eintrag in jeder Tiefe, der kein Ordner ist, ausserhalb der
  Anhangslisten, dazu einen Ordner der Versionsverwaltung als Einheit, die gesperrt wird (eine Verknüpfung sperrt das
  Manifest, `link`). Die Ordner oben in den Uploads ausserhalb der Jahresordner werden nie übernommen: gezählt und
  summiert (`uploads`), ihr Inhalt nicht verglichen.
- **Trifft Normalfall:** ja, bewusst. Ohne gleiche Listen lässt sich nicht ausschliessen, dass die Datei auf der
  anderen Seite einem Anhang gehört; ein Anlegen überschriebe dort dessen Datei, ein Entfernen nähme sie ihm. Der Weg
  steht im Sperrgrund: zuerst die Anhänge des Ordners übernehmen und neu berichten; bleiben die Listen verschieden,
  die Datei von Hand (SFTP) kopieren oder entfernen.
- **Seit den Grenzen 11 und 12 des Z8b-Bündels (Free, F1):** Eine Datei nur auf Staging wird angelegt, wo die Listen
  ihres Ordners auf beiden Seiten ganz gelesen, gesendet und sicher sind, auch wenn sie verschieden sind (ob eine Liste
  hier ihren Pfad nennt, prüft Pro im Plan mit `named_by()`); das Entfernen bleibt wie oben. Die Ordner oben ausserhalb
  der Jahresordner halten Einheiten wie ein Jahresordner (`upload_pick()`), ausser den Caches der Builder je
  Beitrags-ID (`UPLOAD_CACHES`, nur gezählt) und dem, was WooCommerce dort selbst ablegt (Protokolle, Belege, Berichte,
  Importe und Listen für andere Kanäle in `UPLOAD_CACHES`, Produkt-Ausgaben oben in den Uploads und die Länderdatei in
  `woocommerce_uploads` in `UPLOAD_FILES`, ebenso nur gezählt: keine Änderung der Person, und Kunden- und Bestelldaten
  bleiben auf ihrer Website; ein Eintrag der Mediathek, dessen Datei dort liegt, gehört ebenso nicht zur Übernahme,
  `AB_MCP_Sync_Kind_Attachment::rows()`; schickt ihn eine Kopie mit älterer Fassung doch, schreibt diese Website ihn
  nicht, `AB_MCP_Sync_Attachment_Writer::target_of()`, und ausdrücklich verlangt gibt die Kopie weder ihn noch eine Datei
  von dort heraus); `attached_groups()` summiert jeden Ordner. Dort wird eine auf Staging
  entfernte Datei behalten (`unit_gone()`), und ein Ordner, den auf Staging eine Datei des Servers schützt und hier
  nicht dieselbe, ist ganz gesperrt (`files:guarded_folder`, `guarded()`).

### G-7-2 Ein Zwischenordner, der zwischen der Link-Prüfung und dem Öffnen gegen einen Link getauscht wird

- **Fundstelle:** `AB_MCP_Sync_File_Manifest::whole()` (`includes/sync/class-sync-file-manifest.php:302` bis :311,
  `lstat()` jedes Zwischenordners), das Öffnen über den Pfad danach (`fopen()`, :94); `AB_MCP_Sync_Export::code_unit()`
  (`includes/sync/class-sync-export.php:942`).
- **Quelle:** Behebung des Free-Teils von Zweig 7, (b) (Codex HOCH 2, Fable M4); Codex-Runde «astra» zu Zweig 7,
  Punkt 2.
- **Was:** Das Manifest fragt jeden Ordner auf dem Weg zu einer Einheit mit `lstat()` und sperrt die Einheit bei einem
  Link (`link`); `code_unit()` verwirft sie dann. Geöffnet wird danach weiterhin über den Pfad. Wird ein Zwischenordner
  nach seiner Prüfung und vor dem Öffnen gegen einen Link getauscht, kann das Öffnen ausserhalb des Ordners der Art
  enden. PHP bietet kein Öffnen relativ zu einem geöffneten Ordner (`openat()` mit `O_NOFOLLOW` je Schritt), das die
  Lücke schlösse.
- **Trifft Normalfall:** nein. Das Fenster ist eng (zwischen zwei Systemaufrufen desselben Lesens), und den Ordner zu
  tauschen braucht Schreibrecht auf die Dateien der Site; wer es hat, kann die Datei selbst ändern.

### G-8-1 Die Prüfung einer Schriftdatei belegt einen Schriftkopf, nicht, dass nichts anderes in der Datei steckt

- **Fundstelle:** `AB_MCP_Sync_File_Kind::font()` (`includes/sync/class-sync-file-kind.php:177`), `FONT_SIGNATURES`
  (:76); der Sperrgrund `font:file_type` in `CODE_LOCKS`.
- **Quelle:** Plan E14 «Dateitypen» (Grenze, benannt); Zweig 8, P1 (`heikel/z8b-schriften`).
- **Was:** Eine Schriftdatei geht nur mit einer der vier Endungen (`otf`, `ttf`, `woff`, `woff2`), ohne PHP-Teil im
  Namen, mit dem Typ nach Inhalt, den die Prüfung des Kerns findet, und mit der Signatur ihres Formats in den ersten vier
  Bytes. Was nach dem Kopf in der Datei steht, prüft niemand: Eine Datei mit gültigem Schriftkopf kann weitere Bytes
  tragen, auch Text in der Form von Code.
- **Trifft Normalfall:** nein. Dass solche Bytes nicht als Code laufen, sichert die Endung (Punkt 1 von E14): Der
  Webserver führt `.woff2` und die anderen drei nicht aus, wie bei jedem Schrift-Upload des Kerns in die Schriftbibliothek.

### G-8-2 Schriftbytes nur nach Signatur: Länge und Tabellenverzeichnis werden nicht geprüft

- **Fundstelle:** `AB_MCP_Sync_File_Kind::font()` (`includes/sync/class-sync-file-kind.php:177`), `FONT_SIGNATURES`
  (:76).
- **Quelle:** Festlegung der Lead zu Zweig 8 (plan-8-pro.md, Abschnitt 3 Punkt 2) gegen E14 Punkt 3.
- **Was:** Geprüft wird die Signatur (wOF2, wOFF, OTTO, 0x00010000 oder «true») passend zur Endung. Nicht geprüft
  werden das Feld `length` von WOFF und WOFF2 gegen die Dateigrösse, `numTables` und das Tabellenverzeichnis von OTF und
  TTF (Lage jedes Eintrags in der Datei). Eine beschädigte oder abgeschnittene Schrift mit richtiger Signatur geht
  durch.
- **Trifft Normalfall:** nein. Sie fällt live aus wie auf Staging (der Browser verwirft die Schrift und nimmt die
  Ersatzschrift); kein Datenverlust, kein Code: Endung und Prüfung des Kerns bleiben.

### CSS und JavaScript in den Uploads (Zweig «Ablage», R5)

- Eine CSS-Datei ist schon am Namen gesperrt, weil WordPress ihren Inhalt als reinen Text liest und darum jede ablehnt (`PLAIN`, 152 von 152 des Kerns 7.1.3); JavaScript bleibt offen, denn seinen Inhalt erkennt es meistens (210 von 233). Ein Skript, das die Prüfung doch ablehnt, kündigt die Rückfrage an, und es bleibt auf der Kopie.

### Sprachdateien mit demselben Klick (Zweig «Ablage», N1)

- Eine auf der Kopie geänderte Sprachdatei geht mit, wo der Anfangsstand der Kopie oder ein Holen mit gleichem Stand sie kennt und Live sie seither nicht änderte (`AB_MCP_Sync_Env::began()`, `COPY_PARTS`). Eine auf der Kopie gelöschte bleibt auf Live, ohne ein Wort; hat Live sie seither auch geändert, zählt sie zur einen Zeile der Übersetzungen (`AB_MCP_Put_Live::folded()`). Eine Kopie, deren Anfangsstand vor dieser Fassung entstand, kennt keine Sprachdatei: Dort bleibt, was schon vor dem ersten Holen verschieden war.

### Viele Dateien in einem Klick (Zweig «Ablage»)

- Eine Runde des Klicks bringt höchstens 600 Sprachdateien, Dateien in uploads und Schriften zusammen (`AB_MCP_Put_Live::ROUND_FILES`, zwei Schritte je Datei gegen `MAX_STEPS`), die übrigen kommen in den nächsten Runden desselben Klicks. Gezählt wird die Zahl, nicht die Grösse: Sind die Dateien einer Runde zusammen grösser, als die Ablage aufnimmt, hält der Klick mit dem Satz zu den grössten Dateien an.
