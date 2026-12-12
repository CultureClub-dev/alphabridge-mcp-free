# Grenzen: Dateien der Site (Z8b, Zweig 7)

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
