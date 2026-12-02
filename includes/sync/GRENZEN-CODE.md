# Grenzen: Code und Dateien (Z8b)

Benannte Grenzen des Austauschs von Code und Dateien (Plan Z8b, Fassung 4i, Abschnitte 6, 8.2 und 14). Angelegt mit
Zweig 3 (`heikel/z8b-ablage`); Zweig 4 ergänzt die Grenzen des Codepakets und der Bereitstellung; Zweig 5 ergänzt die Grenzen aus E1 und E6, Zweig 6 das Entfernen (E7); Zweig 5b führt G-3-4 und G-5-2 nach. Hierher kommen
auch die Grenzkandidaten der Codex-Runden der Zweige: Befunde, die weder den Normalfall noch eine Kernzusage treffen
(gleichzeitiger Schreiber ohne Sperre, exotische Dateiform, Fehler nur unter Fehlerinjektion), statt einer weiteren
Runde (`knowledge/conventions.md`, «Heikle Zweige», Punkt 4).

Je Eintrag: Name, aktuelle Fundstelle (Stand der Zeile im Baum, in dem der Eintrag geschrieben wurde; die Funktion ist
die dauerhafte Angabe), Quelle, «trifft Normalfall» und Begründung. Wo die Einstufung keine Messung ist, steht es dabei.

## Die Ablage (Zweig 3)

### G-3-1 Mount-Grenze mit gleicher Gerätenummer

- **Fundstelle:** `AB_MCP_Protected_Store::write_file()` (Prüfung der Gerätenummer von `<Ablage>/tmp/` und Zielordner
  vor dem Umbenennen) und `AB_MCP_Protected_Store::put_tree()` (Gerätenummer von Ablage und Ordner der Einheit,
  `code:store_device`), `includes/class-protected-store.php`.
- **Quelle:** Plan Abschnitt 6 und Z37 (Codex-Runde 12); Abschnitt 13, Zeile «Zweig 3 und 5».
- **Was:** Die Zusagen zum Schreiben der Ablage setzen voraus, dass die Ablage ein gewöhnliches Verzeichnis ohne innere
  Mount-Grenze ist und dass zwischen Ablage und Ordner einer Einheit keine Mount-Grenze liegt. Unter Linux meldet ein
  Bind-Mount desselben Dateisystems dieselbe Gerätenummer; `rename(2)` scheitert dort trotzdem mit `EXDEV` («rename()
  does not work across different mount points, even if the same filesystem is mounted on both», Linux-Handbuchseite
  `rename(2)`, Fehler `EXDEV`). PHP behandelt `EXDEV` in `php_plain_files_rename()` (`main/streams/plain_wrapper.c`):
  `php_copy_file()`, danach Eigentümer und Modus der Quelle, und erst wenn alles gelang `unlink()` der Quelle.
  - **Datei:** Sie wird kopiert und danach gelöscht, nicht in einem Schritt ersetzt; zwischen Kopie und Löschen liegen
    beide, und ein Abbruch in der Kopie lässt ein halbes Ziel. Die Prüfung in `write_file()` sieht das nicht. Ein
    `EPERM` beim Setzen von Eigentümer und Modus duldet PHP; scheitert eines davon anders, gibt `rename()` `false`, und
    die Kopie bleibt am Ziel. Das Löschen der Quelle prüft PHP nicht: scheitert es, gibt `rename()` `true`, und die
    Quelle bleibt liegen.
  - **Ordner:** `php_copy_file_ctx()` (`ext/standard/file.c`) lehnt einen Ordner als Quelle ab («The first argument to
    copy() function cannot be a directory», `FAILURE`); `rename()` gibt dann `false` mit einer Warnung, und nichts ist
    verschoben. Ein Tausch eines Ordners über eine solche Grenze scheitert also, statt nicht atomar zu kopieren: schon
    die erste Umbenennung (`AB_MCP_Sync_Code_Swap::rename_marked()` → `move()` → `AB_MCP_Sync_Code_Swap_Calls::rename()`,
    `includes/sync/class-sync-code-swap.php:1453`, `:1545`, `:268`, die erste Bewegung `:1510`), mit zwei Warnungen und
    ohne Bewegung.
  - **PHP 8.0 bis 8.4:** Gelesen am 16.11.2026 in den Tags php-8.0.0, 8.0.30, 8.1.0, 8.1.34, 8.2.0, 8.2.35, 8.3.0,
    8.3.36, 8.4.0 und 8.4.27 (`raw.githubusercontent.com/php/php-src/<Tag>/…`; Zeilen je Tag im Bauzettel
    `belege/z5r-g-zettel.md`, Abschnitt 4, etwa php-8.0.0 `plain_wrapper.c:1204`, `:1240`, `:1247`, `:1275` und
    `file.c:1633`, `:1650`, php-8.4.27 `plain_wrapper.c:1323`, `:1360`, `:1367`, `:1397` und `file.c:1508`, `:1526`).
    Der Weg ist in allen zehn gleich; sie unterscheiden sich nur im Leerraum eines Kommentars und, ab 8.3.36, in der
    Form der Warnungen. PHP vergleicht keine Gerätenummer; es entscheidet allein `EXDEV` von `rename(2)`. Nicht in der
    CI geprobt.
- **Trifft Normalfall:** nein. Eine Ablage mit innerer Mount-Grenze oder ein Bind-Mount zwischen `wp-content` und dem
  Ordner neben WordPress ist eine eigene Einrichtung eines Hosters. F54 prüft diesen Fall ausdrücklich nicht.

### G-3-2 Prüfdateien der Selbstprüfung nach einem harten Ende

- **Fundstelle:** `AB_MCP_Protected_Store::self_check()`; die Dateien werden im `finally` über `delete_path()` entfernt.
- **Quelle:** Vorabprüfung von Zweig 3 (V3), Test `StoreTreesTest::testAnEndOfTheProcessInTheSelfCheckLeavesItsTestFiles
  WhichTheNextCheckDoesNotNeed`.
- **Was:** Endet der Prozess während der Selbstprüfung hart (Signal, Zeitlimit), bleiben die Kontrolldatei neben der
  Ablage in den Uploads (Zufallsinhalt), die drei Prüfdateien und die beiden PHP-Prüfdateien mit ihren Ordnern unter
  `stage` und `backups` liegen. Keine Bereinigung kennt sie. Die nächste Prüfung braucht sie nicht und gelingt daneben.
  Die PHP-Prüfdatei gibt beim Ausführen nur einen Text aus.
- **Trifft Normalfall:** nein (harter Abbruch in einem Fenster von höchstens sechs Anfragen zu je fünf Sekunden).

### G-3-3 Aufbauordner nach einem harten Ende des Erstaufbaus

- **Fundstelle:** `AB_MCP_Protected_Store::ensure()`.
- **Quelle:** Vorabprüfung von Zweig 3 (V4).
- **Was:** Endet der Prozess hart zwischen dem Anlegen des Aufbauordners (`.ab-tmp-<Name>.<hex>` neben der künftigen
  Ablage) und seiner Umbenennung, bleibt er liegen; keine Bereinigung entfernt ihn. Er wird nie als Ablage genommen
  (anderer Name; die Eigentumsdatei wird zuletzt geschrieben, nach den Wachdateien, so dass sie in den Uploads nie
  ohne Wachdateien liegt). Die nächste Anfrage legt die Ablage neu an.
- **Trifft Normalfall:** nein (harter Abbruch im Erstaufbau).

### G-3-4 Halber Baum nach einem harten Ende beim Kopieren

- **Fundstelle:** `AB_MCP_Protected_Store::put_tree()` mit `copy_tree()`.
- **Quelle:** Test `StoreTreesTest::testAnEndOfTheProcessInTheMiddleOfACopyLeavesAHalfTreeThatIsNeverUsed`.
- **Was:** Endet der Prozess hart mitten im Kopieren, bleibt der halbe Baum in seiner Gruppe, bis die Gruppe nach ihrer
  Aufbewahrung geht. Er wird nie benutzt: `tree()` gibt ihn nur mit dem Hash zurück, den `put_tree()` gab, und den gab
  es nicht; `put_tree()` legt keinen Baum über ihn. Der Aufrufer nimmt eine neue Gruppe; das geht für beide Arten
  von Baum, aus einem Ordner und aus einer Datei. Ein anderer Name geht für einen Baum aus einer Datei nicht
  (`ab_mcp_store_tree_name`: er heisst wie die Datei seiner Einheit); so nennt es seit Zweig 5b auch die Ablehnung
  `ab_mcp_store_tree_exists` (G-5-2, «Behoben in Zweig 5b»).
- **Trifft Normalfall:** nein.

### G-3-5 Schreiber ausserhalb von AlphaBridge

- **Fundstelle:** die ganze Ablage; besonders `AB_MCP_Protected_Store::put_back()` (Prüfung «Ziel fehlt» über
  `listed()`, dann `rename()`) und `delete_path()` (Marken gelesen, dann gelöscht).
- **Quelle:** Plan 8.4 («Code ausserhalb von AlphaBridge … bleibt eine Grenze»); Test `StoreRemoverTest::
  testAFolderThatAppearsAtTheTargetIsNotWrittenOver`.
- **Was:** Hoster, FTP oder andere Plugins können in der Ablage schreiben oder löschen, ohne Sperre und ohne Marke.
  AlphaBridge ordnet nur die eigenen Schreiber unter der Sperre der Ablage. Legt jemand zwischen Prüfung und
  Umbenennung einen Ordner mit Inhalt an das Ziel, scheitert die Umbenennung (ein Ordner geht nicht über einen
  vollen Ordner); bei einer Einheit aus einer Datei ginge eine dort neu angelegte Datei verloren.
- **Trifft Normalfall:** nein (gleichzeitiger Schreiber ohne Sperre).

### G-3-6 Temporäre Dateien der Fassung vor Zweig 3

- **Fundstelle:** `AB_MCP_Protected_Store::sweep()` (nur noch `tmp/` mit Präfix).
- **Quelle:** Z37 («nie nach ihrer Endung»), Umbau in Zweig 3.
- **Was:** Abgebrochene Schreibvorgänge der Fassung vor Zweig 3 liessen `<Datei>.<hex>.tmp` neben dem Ziel (in Gruppen
  und in der Wurzel der Ablage), `.ab-test-write-<hex>.tmp` und `resources-<Prozess>.tmp` in der Wurzel. Die Bereinigung
  entfernt nach der Regel von Z37 keine Datei nach ihrer Endung mehr. In Gruppen gehen sie mit der Gruppe; in der
  Wurzel bleiben sie. Betroffen sind nur Ablagen des internen Stands 4.18.0 (Plan 3.1, Zu Z37).
- **Trifft Normalfall:** nein.

### G-3-7 Gruppe ohne Ordner nach einem Throwable beim Anlegen

- **Fundstelle:** `AB_MCP_Protected_Store::open()`.
- **Quelle:** Test `StoreRemoverTest::testAGroupThatCannotBeMadeLeavesNoSidecarAndTouchesNoTree`.
- **Was:** Wirft das Anlegen des Gruppenordners (nur unter Fehlerinjektion), bleibt die schon geschriebene
  Begleitdatei liegen: eine leere Gruppe, die die Bereinigung nach ihrer Zeit entfernt. Gibt das Anlegen `false`,
  entfernt `open()` die Begleitdatei sofort.
- **Trifft Normalfall:** nein (Fehler nur unter Fehlerinjektion).

### G-3-8 Grosser Baum in einem Aufruf

- **Fundstelle:** `AB_MCP_Protected_Store::put_tree()`: Lesen der Quelle und der Kopie mit `TREE_BUDGET` (45 s je
  Lesung, wie eine Einheit der Umgebung), das Kopieren selbst ohne eigene Zeitgrenze.
- **Quelle:** Bau von Zweig 3; Codex-Runde 1, C1; gemessen in Behebung 1.
- **Was:** Ein Baum wird in einem Aufruf kopiert und zweimal gelesen (Manifest mit SHA-256 jeder Datei vor und nach
  der Kopie). Ein Baum, der dafür nicht in die Zeit eines Aufrufs passt, wird nicht gelesen (`too_large`, nichts
  kopiert) oder endet wie G-3-4. Zweig 4 entscheidet, ob die Bereitstellung über mehrere Aufrufe gebaut wird; dann
  bleibt `put_tree()` der eine Eingang.
- **Lokale Messwerte** (12.11.2026, Mac mit Apple M1, 8 Kerne, 8 GB, APFS auf SSD, PHP 8.5.10, Integrationsumgebung
  der Ablage neben WordPress; synthetische Bäume ohne Downloads: 80 % PHP-Dateien von 1 bis 12 KB Text, 20 % Bilder als
  Zufallsbytes bis zur Gesamtgrösse, Ordner zu 40 Dateien in zwei Ebenen; je drei Läufe, Median, in Klammern Spanne;
  die Quelle war unmittelbar vorher geschrieben, der Seitencache nicht geleert):
  - 3001 Dateien, 30,1 MB: eine Lesung mit Hashes 0,28 s; `put_tree()` mit Lesen, Kopie und Rücklesen **1,53 s**
    (1,48–1,60 s);
  - 8001 Dateien, 79,9 MB: eine Lesung 0,75 s; `put_tree()` **3,91 s** (3,81–4,35 s).
- **Hochrechnung (Annahme, nicht gemessen):** mit dem Faktor 2 für langsamere Hosts rund 3,1 s und 7,8 s. Ein Host
  ohne Seitencache für die Quelle, mit langsamem Netzwerkspeicher oder mit vielen kleineren Dateien kann davon
  abweichen; dafür gibt es keine Messung.
- **Zeitbudget einer Anfrage: unbelegt.** Übliche Grenzen (`max_execution_time` 30 s, Zeitgrenzen von Proxy und
  Webserver) sind für die Hosts der Nutzer nicht gemessen.
- **Trifft Normalfall:** nein (Entscheid der Lead 12.11.2026 nach Messung). «Normalfall nein» trägt, weil die Zeit
  reicht und der Fehlweg sicher ist, nicht weil grosse Bäume selten wären: 8000 Dateien sind nicht selten;
  WooCommerce und Builder-Pakete liegen in dieser Grössenordnung. Begründung:
  - Gemessen sind 3,91 s für 8001 Dateien und 79,9 MB, lokal.
  - Mit dem angenommenen Faktor 2 sind es rund 7,8 s, also etwa ein Viertel der üblichen `max_execution_time` von 30 s.
  - Ein Host mit langsamem Netzwerkspeicher kann davon abweichen; das ist nicht gemessen.
  - Der Fehlweg bleibt sicher: `too_large` ohne Kopie, oder G-3-4 mit halbem Baum, ohne Verlust des Originals.
  - Es ist ein reiner Zeitbefund und darf nach der Merge-Regel heikel (12.11. 07:26) Grenze bleiben.
  - Zweig 4 misst `put_tree()` mit einem echten grossen Plugin auf einem gehosteten Server. Liegt das mit Faktor 2
    über 10 s, baut Zweig 4 die Bereitstellung über mehrere Aufrufe.
- **Gemessen in Zweig 4** (13.11.2026, von der Steuerung auf ab-unterordner, Infomaniak, PHP 8.4.27 fpm,
  `max_execution_time` 60, Ablage «outside», Rohantworten `~/Entwicklung/wt-ab/z8b-zweig-4-messung/belege/
  messung-ab-unterordner.json`): WooCommerce 11.3.0, 5452 Dateien, 56'489'851 B: `put_tree()` 2,367 / 2,024 /
  2,092 s, eine Lesung 0,156–0,166 s, Spitzenspeicher 82 MB; mit Faktor 2 rund 4,7 s. `put_tree()` bleibt in einem
  Aufruf (Entscheid der Lead 13.11.2026 01:49); die Grenze für langsamere Hosts ist G-4-3.

### G-3-9 Ordner der Ablage nach einer Deinstallation ohne Sperre

- **Fundstelle:** `AB_MCP_Protected_Store::uninstall()` mit `uninstall_locked()` (Sperre mit `LOCK_NB`, erneut alle
  0,1 s, `UNINSTALL_WAIT` = 10 s für die ganze Deinstallation, alle Ordner zusammen), `includes/class-protected-store.php`.
- **Quelle:** Codex-Runde 1 von Zweig 3, B3; Behebung 1. Tests `StoreRemoverTest::
  testTheUninstallLeavesAFolderWhoseLockIsHeldPastItsTimeAsItIs` und `testTheUninstallDoesNothingWhereTheLockCannotBeOpened`.
- **Was:** Lässt sich die Sperre eines Ordners nicht öffnen (`store.lock` ist ein Ordner, eine Verknüpfung oder ohne
  Rechte), scheitert sie aus einem anderen Grund als einem Halter, oder hält ein anderer Prozess sie über das Ende der
  10 s hinaus, läuft für diesen Ordner nichts: kein Original geht zurück, nichts wird entfernt. Nach der Deinstallation
  bleibt der Ordner mit Eigentumsdatei, Wachdateien, Marken, Sicherungen und Anleitungen (`WIEDERHERSTELLEN.txt`)
  liegen, der Handweg bleibt möglich. Das Plugin ist danach weg, die tägliche Bereinigung auch; den Ordner entfernt
  dann nur noch eine Person von Hand oder eine neue Installation mit erneuter Deinstallation. Die Optionen gehen wie
  bisher mit `uninstall.php`.
- **Trifft Normalfall:** nein, nach Einschätzung (nicht gemessen): WordPress deinstalliert nur ein deaktiviertes
  Plugin; die Sperre hält dann höchstens eine Anfrage, die vor der Deaktivierung begann und noch schreibt (etwa
  `put_tree()` eines grossen Baums, G-3-8), oder ein Hoster, der `flock()` oder die Rechte in dem Ordner verweigert.
  Die Alternative, ohne Sperre weiterzumachen, nähme einem laufenden Schreiber die Dateien unter der Hand weg
  (B3 der Codex-Runde 1); die Alternative, unbegrenzt zu warten, liesse die Deinstallation im Zeitlimit der Anfrage
  enden.

### G-3-10 Neuer Direktzugriff ausserhalb der Tabelle der Eingänge

- **Fundstelle:** `AB_MCP_Store_Inputs::TABLE` (`includes/class-store-inputs.php`) mit der Formlesestelle
  `AB_MCP_Shape::read()` (`includes/class-shape.php`); die Verbraucher in `includes/class-protected-store.php`
  (`kept()`, `inputs()`, `sweep()`, `delete_path()`, `guard()`, `read_mark()`, `sidecar()`, `entries()`, `stock()`,
  `open()`, `put()` mit `held()`), `includes/class-store-budget.php` (`book()`, `release()`, `package_refusal()`,
  `bookings()`), `includes/sync/class-sync-backup.php` (`group()`, `fits()`), `includes/sync/class-sync-schema.php`
  (`open_runs()`, `backup_rows()`, `keep_until()`) und `AB_MCP_Sync_Run::now()`.
- **Quelle:** Behebung 3 von Zweig 3, Fassung 2a, Abschnitt 6.5 (Entscheid der Lead: kein Tokenizer-Wächter);
  Behebung 4 (Option C1, Entscheid Thomas 12.11.): die Tabelle ersetzt die Liste `RETENTION_INPUTS` als Ort aller
  Eingänge von Aufbewahrung, Schutz, Dateizeiten, Budget und Uhr der Läufe.
- **Was:** Jeder dieser Eingänge steht als Zeile (Verbraucher, Quelle, Feld, Form) in der Tabelle und wird über
  `AB_MCP_Store_Inputs::read()` gelesen: Wert in seiner Form oder `null`, ohne Cast und ohne Ersatzwert. Der erzeugte
  Gegentest (`StoreInputsTest`, Unit und Integration) liest die Tabelle aus dem Code, verlangt für jede Zeile einen
  Treiber bis zu ihrem Verbraucher und führt jede falsche Form ihrer Form dorthin; eine neue Zeile ist rot, bis ein
  Treiber sie erreicht. Zwei Grenzen bleiben. Erstens fällt ein neuer Wert, der einen Entscheid trägt und nicht über
  die Tabelle kommt, durch keinen Test auf: ein neuer Dateizugriff in `sweep()`, `delete_path()` oder `held()`, eine
  neue Option, ein neuer Filter, ein Cast an einer Entscheidstelle. Ihn finden nur die Durchsicht und Codex. Ein Wächter
  über den PHP-Tokenizer hätte eine Liste aller erlaubten Aufrufe gebraucht, die selbst die Lücke geworden wäre
  («Wächterliste ist die Grenze»). Zweitens folgen die erzeugten falschen Formen der Form im Code: wer eine Form
  lockert, lockert sie mit. Dagegen halten die festen falschen Formen je Treiber («fixed: ...» nach der Liste des
  Auftrags), die gültigen Werte je Zeile und die Mutationseinträge der Formen (`ablage/table-*`, `ablage/a1r-*`,
  `ablage/input-*`); eine gelockerte Form, gegen die kein fester Fall steht, bleibt unbemerkt. Seit Behebung 5b halten
  zwei Wächter über die Tokens des Quelltexts (`StoreClockAndReadersTest`, `token_get_all()`): in den Dateien seiner
  Liste (die berührten des Zweigs und `class-sync-export.php`) kein `time()` ausser der Uhr `AB_MCP_Sync_Run::now()`
  und den benannten Ausnahmen, und jede Methode in `includes/`, die eine Zeile der Tabelle oder die Uhr liest, hat
  ihren Treiber oder ihren Grund. Ihre Reichweite ist die Grenze: ein `time()` in einer anderen Datei, ein Leser einer
  Funktion, die einen gelesenen Wert weitergibt (etwa `open_runs()`, `stock()`, `groups()`), und eine Zeitquelle,
  die nicht `time()` heisst (`microtime()`, `date()`, `$_SERVER['REQUEST_TIME']`), fallen ihnen nicht auf.
- **Trifft Normalfall:** nein. Es ist eine Grenze der Prüfung, kein Fehlweg im Code: ein Zugriff dieser Art entsteht
  nur mit einer künftigen Änderung. Die Durchsicht einer Änderung an diesen Funktionen prüft, ob jeder neue Wert eines
  Entscheids als Zeile der Tabelle kommt und ob eine geänderte Form ihren festen Fall hat.

## Das Codepaket und die Bereitstellung (Zweig 4)

### G-4-1 Installationsweg ohne `version`

- **Fundstelle:** `AB_MCP_Tools_Install_Update::install_plugin()` und `install_theme()` ohne `version`
  (`includes/tools/class-tools-install-update.php`): `plugins_api()`/`themes_api()` und deren `download_link` an den
  Upgrader des Kerns.
- **Quelle:** Vorabprüfung von Zweig 4 (V1); Entscheid der Lead 13.11.2026 01:43 («bleibt wie heute, Grenze,
  Folgeposten»).
- **Was:** Der Download läuft über `download_url()` des Kerns, nicht über `AB_MCP_Outbound`; er folgt bis zu fünf
  Weiterleitungen, und `plugins_api()` fällt bei einem Fehler von TLS auf `http` zurück, sodass `download_link` aus einer
  unverschlüsselten Antwort stammen kann. Mit `version` gilt der gemeinsame Downloader (`AB_MCP_Sync_Code_Stage::
  fetch_zip()`: https, `AB_MCP_Outbound`, keine Weiterleitung, `ORG_MAX`). Die Bereitstellung der Übernahme nutzt den
  Weg ohne `version` nie (Wächter `CodeStageGuardTest`).
- **Trifft Normalfall:** nein (der Rückfall auf `http` setzt einen gescheiterten TLS-Aufbau voraus). Folgeposten.

### G-4-2 PHP-Dateien über 1 MiB in der Parserprüfung

- **Fundstelle:** `AB_MCP_Sync_Code_Stage::parse_room()` und `parse_check()` (`PARSE_MAX_BYTES` = 1 MiB,
  Speicherprüfung `PARSE_MEMORY_FACTOR` × Grösse gegen `memory_limit`), `check_file()`: geprüft nach der Grösse, die das
  Manifest nennt, bevor die Datei gelesen wird (Behebung 5, GitHub-Codex auf free#153, P2); gelesen wird höchstens
  diese Grösse und ein Byte mehr.
- **Quelle:** Entscheid der Steuerung 13.11.2026 01:44 (O1); D6 (01:43).
- **Was:** Eine Datei über 1 MiB, oder eine, für die der Speicher nicht reicht, ist `skipped` und damit
  `code:syntax_unchecked`: Dass dieselben Bytes auf Staging liefen, belegt nichts (D6). Gemessen (Zentralverzeichnis der
  ZIPs von downloads.wordpress.org, 13.11.2026): grösste PHP-Datei von Yoast SEO 28.8 640'228 B
  (`src/generated/container.php`), All in One SEO 5.0.5 716'612 B, WPForms Lite 2.0.4 525'873 B, WooCommerce 11.3.0
  473'477 B; keine der zehn gezählten Pakete hat eine Datei über 1 MiB. Pro behält 512 KiB
  (`AB_MCP_Pro_Code_File_Guard::PARSE_MAX_BYTES`); die Angleichung ist ein Folgeposten für Pro.
- **Trifft Normalfall:** nein (bei den gemessenen verbreiteten Paketen keine Datei über der Grenze).

### G-4-3 Hosts, die mehr als doppelt so langsam sind wie Infomaniak

- **Fundstelle:** `AB_MCP_Sync_Code_Stage::stage()` (Aufbau und `put_tree()` in einem Aufruf, D4).
- **Quelle:** Messung der Steuerung auf ab-unterordner (13.11.2026, Rohantworten
  `~/Entwicklung/wt-ab/z8b-zweig-4-messung/belege/messung-ab-unterordner.json`); Entscheid der Lead 01:49 (O2: nicht
  fortsetzbar).
- **Was:** Die Bereitstellung baut die Einheit und nimmt sie mit `put_tree()` in einem Aufruf auf. Gemessen auf
  ab-unterordner (PHP 8.4.27 fpm, `max_execution_time` 60, `memory_limit` 640M, Ablage «outside»), WooCommerce 11.3.0
  (5452 Dateien, 56'489'851 B): `put_tree()` 2,367 / 2,024 / 2,092 s, eine Lesung 0,156–0,166 s, Spitzenspeicher 82 MB;
  mit Faktor 2 rund 4,7 s, unter den 5 s des Auftrags. Hosts, die mehr als doppelt so langsam sind, sind nicht gemessen;
  dort kann ein grosser Baum die Zeit eines Aufrufs überschreiten und endet wie G-3-4 (halber Baum, nie benutzt).
  Der Aufbau aus Codepaketen (`from_packages()`, ein Durchgang je Paket über seine Chunks seit Behebung 5) ist lokal
  gemessen (Apple M1, PHP 8.5.10, 13.11.2026): WooCommerce 11.3.0 aus zwei Paketen (5452 Dateien, 16 Chunks)
  2,97 s, Spitzenspeicher 95,2 MiB (Zuwachs 32,2 MiB); `stage()` ganz mit `put_tree()` 6,46 s. Der Weg davor (ein
  Durchgang je Datei) brauchte für dieselben Pakete 220,2 s.
- **Trifft Normalfall:** nein (Messung auf dem Hoster der Live-Sites).

### G-4-4 Ein Aufbau, der länger als TMP_AGE läuft

- **Fundstelle:** `AB_MCP_Protected_Store::delete_path()` mit `temp_gone()` (Alter eines Aufbauordners,
  `tmp.build_mtime`) und `own_temp()`, `build_dir()`, `includes/class-protected-store.php`.
- **Quelle:** D4 (Lead 13.11.2026 01:43 und 01:49).
- **Was:** Ein Aufbauordner gilt nach `TMP_AGE` (1 Stunde, nach seiner eigenen Zeit) als nicht mehr laufend; die
  Bereinigung einer anderen Anfrage nimmt ihn dann mit seinem Inhalt. Ein Aufbau dauert einen Aufruf; nur ein Aufruf
  ohne Zeitgrenze, der länger als eine Stunde baut (etwa WP-CLI), wäre betroffen. Dann scheitert er an der fehlenden
  Quelle (`put_tree()`: nicht gelesen), ohne halben Stand in `stage`.
- **Trifft Normalfall:** nein.

### G-4-5 Pfad mit dem Namen einer Zugangsdatenregel

- **Fundstelle:** `AB_MCP_Sync_Export::code_unit()` (`held_path`).
- **Quelle:** Bau von Zweig 4 (Plan E13: Namen werden geprüft, Inhalte nicht).
- **Was:** Eine Einheit, deren Datei einen Namen trägt, den die Prüfung auf Zugangsdaten hält, geht in kein Codepaket
  (`unread` mit `held_path`); ist sie auch auf wordpress.org nicht in der Version, bleibt sie gesperrt. Weg: von Hand.
- **Trifft Normalfall:** nein.

### G-4-6 Prüfung mit php -l über viele Aufrufe

- **Fundstelle:** `AB_MCP_Sync_Code_Stage::complete()` (`CHECK_BUDGET` 20 s je Aufruf), `AB_MCP_Sync_Code_Stage_Calls::
  lint()` (ein Prozess je Datei).
- **Quelle:** Bau von Zweig 4 (D7).
- **Was:** Wo ein PHP-Kommando gleicher Version da ist, läuft php -l je Datei in einem eigenen Prozess (Pro-Port; PHP
  vor 8.3 kennt kein Lint mehrerer Dateien). Ein Plugin mit tausenden PHP-Dateien braucht dafür mehrere Aufrufe von
  `complete()`; der Fortschritt steht im Zustand der Bereitstellung. Nicht gemessen ist, wie viele Aufrufe das auf
  einem Shared Hosting für WooCommerce (3658 PHP-Dateien) sind.
- **Trifft Normalfall:** nein (Dauer, kein Fehlweg; «bereit» erst nach jeder Datei).

### G-4-7 Budgetprüfung des Exports eines Codepakets ohne eigenen Test

- **Fundstelle:** `AB_MCP_Sync_Export::code_unit()` (`includes/sync/class-sync-export.php`), die Uhr des Budgets der
  Lesung einer Einheit (`UNIT_BUDGET`).
- **Quelle:** Behebung 2 von Zweig 4 (Codex-Runde 1, B4; Entscheid der Lead 13.11.2026 04:26: als benannte Grenze).
- **Was:** `code_unit()` prüft den Messwert der Uhr: ohne endliche Zahl liest es nichts (`unreadable`), es entsteht
  kein Paket der Einheit. Einen eigenen Test hat diese Prüfung nicht: der Export läuft in der Integrationsumgebung auf
  der Staging-Site im Kindprozess (`sync-site.php`), dessen Uhr der Test nicht setzt. Die gleiche Regel der Uhr ist
  an `AB_MCP_Sync_Code_Stage::clock()` und `AB_MCP_Sync_File_Manifest::now()` getestet
  (`StoreClockAndReadersTest::BUDGET`).
- **Trifft Normalfall:** nein (der Weg ist sicher: ohne Lesung kein Paket).

## Der Tausch (Zweig 5)

### G-5-1 Dauerhaft beschädigter Sidecar der Stufe lässt den Schritt «bereitstellen» geplant

- **Fundstelle:** `AB_MCP_Protected_Store::group()` und `no_group()` (`includes/class-protected-store.php`);
  `AB_MCP_Sync_Code_Stage::state()` (`includes/sync/class-sync-code-stage.php`) → `files()` → `group()`;
  `AB_MCP_Sync_Code_Stage::take_in()` und `write_state()`; `AB_MCP_Sync_Code_Ops::stage()`, `not_checked()` und
  `not_staged()` (`includes/sync/class-sync-code-ops.php`); `PERMANENT` in `AB_MCP_Sync_Code_Stage`.
- **Quelle:** gezielte Codex-Nachfrage zu `f24115a` (1 A), geschlossene Codex-Prüfung von K4 (2 A an derselben
  Stelle, Stoppfall), Entscheid Thomas vom 13.11.2026 16:04 («D: Eine ehrliche Meldung», Teil K4d), geschlossene
  Codex-Prüfung von K4d (1 A: der Satz über die Wirkung des Aufrufs), Entscheid der Steuerung in Thomas' Auftrag vom
  13.11.2026 16:28 (Teil K4e), geschlossene Codex-Bestätigung von K4e (1 A: die Klammer über die Aufbewahrung),
  Entscheid der Steuerung in Thomas' Auftrag vom 13.11.2026 16:43 und Fable-Prüfstelle 5 (Teil K4f: die Klammer ist
  gestrichen, die Meldung nennt keine Aufbewahrungsfristen mehr).
- **Was:** Gibt der Sidecar der Gruppe einer Stufe dauerhaft keinen Eintrag seiner Gruppe (nicht lesbar, keine Datei,
  nicht in der Form, ein Eintrag einer anderen Gruppe, oder er fehlt), lehnt `group()` mit `ab_mcp_store_no_group` ab.
  Die Meldung nennt beide Möglichkeiten (die Gruppe ist nicht da: nie geöffnet oder entfernt; oder sie ist da, und ihr
  Eintrag oder ihr Ordner fehlt oder liest nicht) und den Weg für beide und legt sich auf keine fest: der Store
  unterscheidet sie an dieser Stelle nicht. Darüber, was derselbe Aufruf vorher geschrieben hat, sagt sie nichts.
  - Ist die Stufe schon bereitgestellt (das Journal des Schritts steht), ist der Fehler vorübergehend
    (`ab_mcp_store_no_group` steht nicht in `PERMANENT`): `AB_MCP_Sync_Code_Ops::stage()` antwortet über
    `not_checked()`, der Schritt bleibt bei jedem `wp_site_push action=next` `planned`, nie `failed`, und an der Site
    wird nichts geschrieben. Den Ausweg nennt die Meldung des Schritts: `wp_site_push action=abort` schliesst den Lauf
    auch mit dem beschädigten Sidecar (belegt in
    `SyncCodeRunTest::testADamagedSidecarOfTheStageLeavesTheStepPlannedWithItsReasonUntilItIsBackOrTheRunIsAborted`,
    dort mit dem Schaden vor dem Aufruf: auch an der Stufe wird dann nichts geschrieben).
  - Fällt der Schaden in den ersten Aufruf, zwischen `put_tree()` und dem ersten Zustand (`take_in()` →
    `write_state()` → `put()`), gibt `AB_MCP_Sync_Code_Stage::stage()` den Fehler zurück, und
    `AB_MCP_Sync_Code_Ops::stage()` beendet den Schritt über `not_staged()` mit `failed`. Der schon geschriebene Baum
    bleibt in der Gruppe: `take_in()` entfernt nichts. Nach dem Code gelesen, ohne eigenen Test.
    In diesem Fall rät die Meldung des Stores «try again», der Schritt ist aber beendet (`failed`), und die Meldung
    des Schritts führt zum nächsten Schritt (`action=next`): ein neuer Versuch für diese Einheit geht dann nur über
    einen neuen Lauf. Die Meldung sagt das nicht (Befund K4e Nr. 2, nach dem Code gelesen, ohne eigenen Test;
    Folgeposten der Fehlerweg-Prüfung des Teils). In der Prüfrunde von Zweig 5b ist das Ablage Nr. 15; Grenze,
    zurückgestellt bis zu einem neuen Entscheid (G-5-2, «Ohne Normalfall: Zweig 5c»).
  - Ebenso nach einer Ablehnung von `AB_MCP_Sync_Code_Stage::stage()` selbst (Fable-Prüfstelle 2, C3; Entscheid der
    Lead vom 13.11.2026 18:51): `code:org_unzip` und zwei der drei `code:org_fetch` raten «Try again later, or send the
    unit as a package of code (wp_site_export with purpose=code)», das dritte `code:org_fetch` (wordpress.org gibt das
    Paket dieser Version nicht) rät nur «Send the unit as a package of code (wp_site_export with purpose=code)»;
    `not_staged()` (`class-sync-code-ops.php`) beendet den Schritt mit `failed` und hängt «The run goes on
    with the next step (action=next).» an. Ein neuer Versuch für diese Einheit geht auch hier nur über einen neuen
    Lauf. Folgeposten für Teil 2: `run_verify()` hängt beim Schliessen eines Laufs «The way back for its pairs is
    wp_site_revert (action=plan with this run_id).» an (`class-sync-engine.php:2812`), auch bei einem Code-Lauf, von
    dem kein Schritt etwas geschrieben hat. Seit Teil H (G3 von GitHub Codex auf #155) hat ein Code-Lauf einen
    eigenen Schlusssatz (`closing()`, ohne Stichprobe); der angehängte Satz zum Rückweg bleibt für beide Arten.
    Nach dem Code gelesen, ohne eigenen Test.
    **Trifft Normalfall:** nein.
  - B (kein Normalfall, keine Kernzusage): `read_entry()` gibt auch für einen formgerechten Eintrag eines anderen
    Bereichs null (`sidecar()`, Zustand `other`: der Eintrag nennt selbst einen anderen Bereich als den, in dem er
    liegt), und `group()` lehnt dann ebenso mit `ab_mcp_store_no_group` ab. Die Aufzählung der Meldung («is missing, is
    no plain file, cannot be read, is not of its form or names another group») nennt diesen Fall nicht wörtlich.
    Nötig ist ein fremder Schreiber oder ein Schaden auf der Platte; der Weg der Meldung («ask the host to check the
    folder of the protected store») gilt auch dafür. Die Tests erwarten den Teilsatz wörtlich
    (`ProtectedStoreTest`, `SyncCodeRunTest`), darum Vermerk statt Textänderung.
  Die genaue Trennung «fehlt / beschädigt / dauerhaft» (und damit ein `failed` für einen dauerhaft formwidrigen
  Sidecar) ist Folgeposten der Fehlerweg-Prüfung des Teils, zusammen mit `sidecar()`.
- **Trifft Normalfall:** nein. Der eigene Code schreibt einen Sidecar nur ganz (`write_entry()` über eine Temp-Datei,
  `bind()` prüft `whole()` vorher); nötig ist ein Schaden auf der Platte oder ein fremder Schreiber nach dem
  Bereitstellen. Der Weg bleibt fail-closed: kein Tausch ohne als bereit gelesene Stufe.

### G-5-2 Meldungen der Ablage und des Transports, die nicht in jedem Fall stimmen: eigener Zweig

- **Quelle:** Codex-Bestätigung und gesammelte Prüfung über K4f (`7d9fcc2..6f693f1`, 13.11.2026: B1 bis B7, A3 bis A10,
  B8; Wortlaut: `uebergaben/anhang/2026-11-11-z8b/codex-zweig-5-code-6f693f1.md` im knowledge-Repo) und Befund des
  Teils K4h; Entscheid der Steuerung in Thomas' Auftrag vom 13.11.2026 17:25 (Punkt 1: die B auf dem Pfad von Zweig 5
  als Grenze; Punkt 2: eigener Zweig «Meldungen der Ablage und des Transports» nach Zweig 5 und vor `text/z8b`, der
  alle Meldungen seines Bereichs in einem Durchgang prüft und behebt; bis dahin benannte Grenze). Teil K4g hat für B1
  bis B7 je Eintrag am Code gelesen, ob er über `wp_site_push` oder die Stufe erreichbar ist (Zeilen am Stand von
  K4g), für A3 bis A10 und B8 nur, dass Code und Wortlaut an der genannten Zeile stehen; keiner der Fälle ist
  nachgestellt.
- **Stand nach Zweig 5b** (`heikel/z8b-meldungen`, 30.11.2026): Die Prüfrunde von 5b hat alle 167 Stellen mit einer
  Meldung in den sieben Dateien der Ablage und des Transports gelesen (`includes/class-protected-store.php`,
  `includes/class-store-budget.php` und unter `includes/sync/` `class-sync-export.php`, `class-sync-import.php`,
  `class-sync-proposal.php`, `class-sync-report.php`, `class-sync-backup.php`) und je Befund eine Kennung vergeben
  (Ablage Nr. 1 bis 32, T1-1 bis T1-23, T2a-1 bis T2a-19, T2b-1 bis T2b-13). Behoben sind die elf festen Meldungen (A3
  bis A10, `:207`, B8, K4h) und die sechs mit Normalfall, je in den Fällen, die die Prüfrunde von 5b gelesen und
  bestätigt hat (unten «Behoben in Zweig 5b»); weitere Fälle an 13 dieser Meldungen fanden die Schlussprüfung von 5b
  (Befunde 1 bis 13) und B-1 (unten «Stand nach Zweig 5c»). Nach dem Entscheid vom 30.11.2026 («B: eigener Zweig
  danach») sollte Zweig 5c die 30 Meldungen ohne Normalfall beheben; nach dem Entscheid vom 01.12.2026 («B: Befunde
  zuerst») behebt Zweig 5c sie nicht: sie bleiben benannte Grenzen, und über einen späteren Zweig wird eigens
  entschieden. Bis dahin sind
  sie hier Grenze (unten «Ohne Normalfall: Zweig 5c»). Zeilen am Stand von Zweig 5b; die Funktion ist die dauerhafte
  Angabe.
- **Stand nach Zweig 5c** (`heikel/z8b-meldungen-5c`, 02.12.2026): In 5b behoben bleiben die Meldungen oben für die
  Fälle, die die Prüfrunde von 5b bestätigt hat. Zweig 5c hat behoben: den Anhang von `AB_MCP_Sync_Report::refusal()`
  (T2a-2 samt T2b-10, unten «Behoben in Zweig 5c»), an elf Meldungen die Befunde 1 bis 7 und 10 bis 13 der
  Schlussprüfung von 5b und B-1 (unten «Befunde der Schlussprüfung von Zweig 5b: behoben in Zweig 5c»), die Prüfaussagen
  der Testbefunde 14 und 15 und diese Kurzfassungen.
  Mit Text behoben sind die Befunde 8 und 9 an A9 und A10, nach dem Entscheid vom 02.12.2026 (Weg A: der Text bleibt,
  festes Ende); ein weiterer Befund dort wird als Grenze geführt (unten, Kandidaten 23, 24 und 35).
  Grenze bleiben die Meldungen ohne Normalfall (zurückgestellt), die Grenzen, deren Behebung mehr als Text braucht, die
  zwei Fälle von Nr. 20 und die Nachsätze der Aufrufer (Nr. 15) und die Grenzen unten «Grenzen nach Zweig 5c». Zeilen am
  Kopf von Zweig 5c; die Funktion ist die dauerhafte Angabe.
- **Auf dem Weg des Tauschs** (B1 bis B7, alle in `includes/class-protected-store.php`; in der Prüfrunde von 5b
  Ablage Nr. 26 bis 32, bleiben Grenze; Zeilen am Stand von 5b): In jedem Fall lehnt die Ablage
  ab (fail-closed); betroffen ist nur, was die Meldung als Grund oder Weg nennt. Keine Kernzusage ist berührt (Codex:
  überall nein). **Trifft Normalfall:** nein, je Eintrag begründet.
  - **`put()`, `ab_mcp_store_write` (`:1074`), «so it was taken out again».** Fall: die Datei ist geschrieben, der
    Sidecar lässt sich danach nicht schreiben (`write_entry()`), und auch `delete_path()` (`:1073`) entfernt die Datei
    nicht; sein Ergebnis wird nicht geprüft. Dann liegt die Datei noch da, die Meldung sagt das Gegenteil. Erreichbar
    über `AB_MCP_Sync_Backup::put()` (`includes/sync/class-sync-engine.php:1280`, Sicherung eines Schritts) und über
    `AB_MCP_Sync_Code_Stage::write_state()` (`includes/sync/class-sync-code-stage.php:1512`, Zustand der Stufe).
    **Trifft Normalfall:** nein (braucht zwei Schreibstörungen in Folge).
  - **`entry()`, `ab_mcp_store_entry` (`:1285`), Aufzählung «cannot be read, is not there, or is not of its form».**
    Fall: der Sidecar liest ganz und in seiner Form, nennt aber einen anderen Bereich (`sidecar()`: `other`) oder eine
    andere Gruppe (`$gid !== $read[1]['gid']`, `:1284`); die Aufzählung nennt beides nicht. Erreichbar über
    `AB_MCP_Sync_Code_Stage::foreign()` (aus `complete()` und `ready()`). **Trifft Normalfall:** nein (fremder Schreiber
    oder Schaden auf der Platte).
  - **`no_group()`, `ab_mcp_store_no_group` (`:5011`).** Die zwei Vermerke stehen in G-5-1: der Zustand `other` fehlt
    in der Aufzählung, und «try again» nach einem mit `failed` beendeten Schritt geht nur über einen neuen Lauf.
    **Trifft Normalfall:** nein.
  - **`tree()`, `ab_mcp_store_tree_missing` (`:2414`), «it was never put there, or its group was removed after its
    time. Use put_tree() to put it there again».** Fall: `lstat()` des Baums gibt nichts, obwohl `group()` die Gruppe
    eben gefunden hat: der Baum allein ist entfernt (fremder Eingriff), oder der Pfad lässt sich wegen der Rechte nicht
    ansehen. Keiner der zwei genannten Gründe trifft dann zu; «after its time» ist eine Fristaussage (Gruppen gehen
    auch über `remove()` und die Deinstallation); `put_tree()` ist eine Funktion der Ablage, kein Werkzeug, und ein
    Baum der Sicherungen lässt sich nicht noch einmal ablegen. Einzige Aufruferin: `AB_MCP_Sync_Code_Stage::complete()`
    (`includes/sync/class-sync-code-stage.php:1038`), dort bleibt der Schritt `planned` (der Code steht nicht in
    `PERMANENT`), der Weg des Schritts ist `action=next` oder `abort`. **Trifft Normalfall:** nein.
  - **`build_dir()` und `temp_file()`, `ab_mcp_store_tmp` (`:2219`, `:3269`), «is missing or is a link».** Fall:
    `way()` gibt auch dann nichts, wenn `tmp` eine gewöhnliche Datei ist, wenn `lstat()` wegen der Rechte scheitert
    oder wenn `holds()` den Ordner nicht der Ablage zuordnen kann; dann fehlt `tmp` nicht und ist kein Link.
    Erreichbar über `AB_MCP_Sync_Code_Stage::stage()` (`:751`, Aufbauordner) und über jedes Schreiben der Ablage
    (`write_file()` → `temp_file()`). Der Weg der Meldung («ask the host to check the folder of the store») gilt auch
    dafür. **Trifft Normalfall:** nein.
  - **`copy_tree()`, `ab_mcp_store_tree_unread` (`:2501`), «The source of the tree is gone».** Fall: `lstat()` der
    Quelle scheitert nach einer Änderung der Rechte, die Quelle liegt noch da. Erreichbar über
    `AB_MCP_Sync_Code_Stage::take_in()` → `put_tree()`; die Quelle ist dort der Aufbauordner derselben Anfrage und
    wurde unmittelbar davor ganz gelesen. **Trifft Normalfall:** nein.
  - **`unsafe()`, `ab_mcp_store_link` (`:4817`), «is a link, or lies outside the store … remove the link».** Fall:
    `way()` gibt auch für einen Ordner nichts, der fehlt oder sich nicht ansehen lässt (etwa ein nachträglich
    entfernter Bereich, `group()` `:4707`–`:4710`); dann gibt es keinen Link, und «remove the link» nennt ein
    Hindernis, das nicht besteht. Erreichbar über jeden Zugriff auf eine Gruppe (`group()`, `entry()`).
    **Trifft Normalfall:** nein (braucht einen Ordner der Ablage, der fehlt oder sich nicht ansehen lässt).
- **Behoben in Zweig 5b** (bisher «Fristen und Bestand»: A3 bis A10, B8, K4h; dazu `:207` und die sechs Meldungen mit
  Normalfall der Prüfrunde). In den Fällen, die die Prüfrunde von 5b gelesen und bestätigt hat, stimmen ihr Text und der
  genannte Weg; die Schlussprüfung von 5b fand weitere Fälle, in denen ein Satz oder ein Weg nicht stimmt; der Wortlaut
  steht an der Fundstelle, und die Tests des Zweigs binden ihn. Codes, Datenfelder und Bedingungen sind unverändert.
  Grenze bleiben die zwei Fälle von Nr. 20 an `code:store_web` in `web_ready()` und die Nachsätze der Aufrufer (Nr. 15;
  A8 nach `abort_at()` nennt die neue Planung nur für eine neue ID, Kandidat 6), beide nicht in Zweig 5c (unten «Ohne
  Normalfall: Zweig 5c» und «Grenzen nach Zweig 5c»). In Zweig 5c behoben: der Anhang von
  `AB_MCP_Sync_Report::refusal()` an A8 (T2a-2, `includes/sync/class-sync-report.php:999`, unten «Behoben in Zweig 5c»)
  und die Befunde der Schlussprüfung (Fundstellen unten «Befunde der Schlussprüfung von Zweig 5b: behoben in Zweig 5c»).
  A9 und A10 (Befunde 8 und 9) sind mit Text behoben (dort), nach dem Entscheid vom 02.12.2026 (Weg A, festes Ende).
  Die Zitate der alten Texte sind entfernt.
  - A3, A4, A5, `ab_mcp_store_quota`, `AB_MCP_Store_Budget::package_refusal()`, `includes/class-store-budget.php:158`,
    `:174`, `:189` (Teil 1): was als Export, als Paket und als deklarierte Grösse zählt (geschlossene Pakete
    eingeschlossen), wann ein Paket normalerweise geht, und ein Weg auch für die Grenze 0. Zum Datenfeld `open` unten.
  - A6, `ab_mcp_store_space`, `AB_MCP_Store_Budget::book()`, `:241` (Teil 1): kein fester Termin mehr; der Weg ist mehr
    Platz oder das Warten auf entfernte Pakete und Berichte, dann `wp_site_push` mit `action=plan`.
  - A7, `ab_mcp_sync_export_unknown`, `AB_MCP_Sync_Export::own()`, `includes/sync/class-sync-export.php:1927` (Teil 2a):
    jeder Grund, aus dem dieses Konto das Paket nicht lesen kann; ein Paket gilt einen Tag und kann früher gehen; der
    Weg mit und ohne Cursor.
  - `:207`, `ab_mcp_sync_export_index`, `AB_MCP_Sync_Export::make()`, `class-sync-export.php:207` (Teil 2a): der Index
    ist weg, nicht lesbar oder die Ablage nicht erreichbar; die Serie beginnt neu.
  - A8, `ab_mcp_sync_import_unknown`, `AB_MCP_Sync_Import::taken()`, `includes/sync/class-sync-import.php:385` (Teil
    2b): jeder Grund und der ganze Weg der Übernahme (`manifest`, `purpose`, `report_hash`); eine neue ID gilt nicht für
    einen Bericht, Vorschlag oder Lauf, der die alte nennt.
  - A9, `ab_mcp_sync_pairs_unknown`, `AB_MCP_Sync_Proposal::unknown()`, `includes/sync/class-sync-proposal.php:2525`
    (Teil 2b), und A10, `ab_mcp_sync_report_unknown`, `AB_MCP_Sync_Report::unknown()`,
    `includes/sync/class-sync-report.php:1011` (Teil 2b): jeder Grund, der Weg mit einem neueren Vorschlag oder Bericht
    derselben Verbindung oder mit einem gültigen Inventar und `environment`; bei A10 bis zur Planung.
  - B8, `ab_mcp_store_mark_read`, `AB_MCP_Protected_Store::close_mark()`, `includes/class-protected-store.php:2754`
    (Teil 3a): ob die Marke offen oder geschlossen ist, ist nicht bekannt, und sie wurde jetzt nicht geschlossen. Der
    Tausch antwortet für `code:mark_read` weiter mit seinem eigenen Satz.
  - K4h, `ab_mcp_store_tree_exists`, `AB_MCP_Protected_Store::put_tree()`, `includes/class-protected-store.php:2102`
    (Teil 3a): eine neue Gruppe für den Baum, für beide Arten von Baum (G-3-4); `ab_mcp_store_tree_name` (`:2121`)
    bleibt. Über `wp_site_push` weiter nicht erreichbar: die drei Aufrufer von `put_tree()` legen je in eine eben
    geöffnete Gruppe, `AB_MCP_Sync_Code_Stage::take_in()` (`includes/sync/class-sync-code-stage.php:963`) in die, die
    `stage()` je Aufruf neu öffnet (`:741`), der Tausch in `plan_of()` (`includes/sync/class-sync-code-swap.php:1309`)
    und in `restored()` (`:2382`) in die, die er in der Zeile davor öffnet (`:1308`, `:2381`).
  - Ablage Nr. 14, `code:store_web`, `put_tree()` (`includes/class-protected-store.php:2136`, `:2147`) und
    `web_ready()` (`:2310`, `:2321`) (Teil 3a): eine Datei, die den Webserver oder PHP einstellt, und der fehlende
    PHP-Nachweis in den Uploads, je mit dem Weg von Hand in wp-admin; beim Nachweis dazu der Weg über den Host und die
    neue Selbstprüfung.
  - T1-4, `ab_mcp_sync_export_media_none`, `make_media()`, `class-sync-export.php:589`, und T1-5,
    `ab_mcp_sync_export_code_none`, `make_code()`, `:805` (Teil 3b): jeder Grund mit einem Weg je Grund, ohne Verweis
    auf Daten, die kein Werkzeug ausgibt.
  - T2a-3, `ab_mcp_sync_import_unknown`, `AB_MCP_Sync_Import::held()`, `class-sync-import.php:566` (Teil 3b): keine
    begonnene Übernahme dieser `package_id`, die sich lesen lässt; der ganze erste Aufruf und der Weg nach Ablauf des
    Manifests.
  - T2b-4, `ab_mcp_sync_pairs_expired` und `ab_mcp_sync_report_expired`, je in `find()`, `class-sync-proposal.php:486`
    und `class-sync-report.php:862` (Teil 3c): der Weg nennt die Umgebung (`purpose=env`, `environment`), wenn der
    Vorschlag oder Bericht eine hatte.
  - T2b-13 (a), Feld `next` der Antwort von `AB_MCP_Sync_Proposal::page()`, `class-sync-proposal.php:1217` (Teil 3c):
    der erste Satz sagt, dass diese Antwort nichts gepaart hat, auch nach einer Bestätigung aus diesem Vorschlag. T2b-13
    (b), dasselbe Feld in `AB_MCP_Sync_Report::page()` (`class-sync-report.php:812`), ist nicht in 5b (C).
- **Datenfeld `open` (A3 bis A5), B:** `package_refusal()` gibt in den Fehlerdaten unter `open` Quoteneinheiten
  (Exporte, Pakete) und bei A5 die deklarierten Bytes aller vorhandenen Pakete, geschlossene eingeschlossen; der Name
  des Schlüssels sagt das nicht. Ein falscher Hinweis an Nutzer allein durch ihn ist nicht belegt: kein Werkzeug gibt
  die Fehlerdaten aus (`includes/class-rest-controller.php:1636`–`:1638` gibt nur Code und Text weiter). 5b ändert nur
  Texte. **Trifft Normalfall:** nein; Kernzusage nein.
- **Ohne Normalfall: Zweig 5c.** Die 30 Meldungen der Prüfrunde von 5b, die in einem Fall etwas Falsches sagen oder
  einen Weg nennen, der dort nicht geht, ohne den Normalfall zu treffen; Kernzusage: keine. Zweig 5c hat sie nicht
  behoben: Grenze, zurückgestellt bis zu einem neuen Entscheid (oben «Stand nach Zweig 5b»); «Zurückgestellt.» am Ende
  einer Zeile sagt das. Je Zeile Kennung (Einstufung A oder B), Code, Funktion, Fundstelle und was nicht stimmt.
  **Trifft Normalfall:** nein, für jede.
  - In `includes/class-store-budget.php`:
    - Nr. 7 (B), `ab_mcp_store_space_unknown`, `book()`, `:237`: «then try again» nach dem Abbruch des Laufs
      (`abort_at()`, Lauf `closed_aborted`); gangbar ist erst ein neuer Lauf. Zurückgestellt.
    - Nr. 8 (B), `ab_mcp_store_write`, `book()`, `:261`: «then try again» nach dem Abbruch des Laufs. Zurückgestellt.
    - Nr. 9 (B), `ab_mcp_store_test_write`, `test_write()`, `:388`: «then try again» nach dem Abbruch; «the run does not
      start» sagt nicht, dass der Lauf geschlossen ist. Zurückgestellt.
    - Nr. 10 (B), `ab_mcp_store_bookings_unread`, `unread()`, `:433`: «then try again» geht nach dem Abbruch nicht; über
      die Sicherung eines Schritts (`fits_bytes()`) gilt der Nachsatz von `fail_step()`. Zurückgestellt.
    - Nr. 11 (B), `ab_mcp_store_unpack_limit`, `unpack_refusal()`, `:332`: «Update … on the staging site» ist die
      falsche Richtung, wenn die Staging-Site die neuere Version hat (der Wert in der Klammer: T2a-15 unten).
      Zurückgestellt.
  - In `includes/class-protected-store.php` und `includes/class-store-budget.php`:
    - Nr. 15 (B), Sammelbefund: «then try again», «Try again», «Call it again» in Texten der Ablage, die `abort_at()`
      (`includes/sync/class-sync-engine.php:3680`), `fail_step()` (`:3704`) und `not_staged()`
      (`includes/sync/class-sync-code-ops.php:513`) weitergeben: der Aufrufer beendet Schritt oder Lauf, ein neuer
      Aufruf wiederholt den Vorgang nicht (dazu G-5-1). Zurückgestellt.
  - In `includes/class-protected-store.php`:
    - Nr. 16 (B), `ab_mcp_store_unavailable`, `refusal()` mit dem Text aus `message()`, `:646`: die Wege der Gründe
      `none`, `moved` und `no_document_root` gehen nicht in jedem Fall. Zurückgestellt.
    - Nr. 17 (B), `ab_mcp_store_corrupt`, `get()`, `:1154`: bei `size` und `large` wurde keine Prüfsumme verglichen;
      «Make it again» geht für die Sicherung eines Schritts nicht. Zurückgestellt.
    - Nr. 18 (B), `ab_mcp_store_tree_unread`, `put_tree()`, `:2125`: der Weg führt bei `too_large`, `too_many` und
      `unreadable` nicht zum Ziel. Zurückgestellt.
    - Nr. 19 (B), `ab_mcp_store_moved` und `ab_mcp_store_unproved`, `admitted()`, `:1838`, `:1841`: «another request
      moved it» ist nicht der einzige Grund; «Nothing was read or written» gilt nur für den einen Vorgang.
      Zurückgestellt.
    - Nr. 20 (B), `code:store_web`, `web_ready()`, `:2321` und `:2310`: lässt sich die Sperre nicht nehmen, nennt die
      Meldung trotzdem den fehlenden PHP-Nachweis; ein Pfad, der keine Zeichenkette ist, gibt eine leere Klammer.
      Zurückgestellt.
  - In `includes/sync/class-sync-export.php`:
    - T1-3 (B), `ab_mcp_sync_export_stale`, `own()`, `:1930`: «so it was discarded» ist nicht geprüft (`bound()` wertet
      `remove()` nicht aus); eine geänderte Adresse der Site nennt keiner der Gründe. Zurückgestellt.
    - T1-6 (A), `ab_mcp_sync_export_too_large`, `too_large()`, `:1531`: «call again with the same cursor» geht für ein
      Paket von Objekten nicht, es hat keinen Cursor. Zurückgestellt.
    - T1-7 (A), `ab_mcp_sync_multisite`, `multisite()`, `:1767`: der zweite Weg, `wp_export_content`, ist kein Werkzeug
      von Free. Zurückgestellt.
    - T1-8 (B), `ab_mcp_sync_export_object`, `pack()`, `:1474`: «the object named» steht nur in den Fehlerdaten, und
      «leave its kind out» kann `wp_site_export` nicht. Zurückgestellt.
    - T1-9 (B), `ab_mcp_sync_relay_http`, `relay_refusal()`, `:1676`: «a public address» auch bei einem Namen, der auf
      dem Server nicht auflöst; hinter einem Proxy, der TLS beendet und es nicht meldet, stimmt «not over https» nicht.
      Zurückgestellt.
    - T1-18 (B), Feld `withheld.way` der Antwort, `withheld_way()`, `:1999`: die Gründe `credential` und `status` von
      `needs` nennt der Text nicht, und für sie stimmen Grund und Weg nicht. Zurückgestellt.
  - In `includes/sync/class-sync-backup.php`:
    - T1-19 (B), `ab_mcp_sync_backup_readback`, `put()`, `:132`: «then call again» wiederholt den gescheiterten Schritt
      nicht; gangbar ist ein neuer Lauf. Zurückgestellt.
    - T1-20 (B), `ab_mcp_sync_backup_booking` und `ab_mcp_sync_backup_budget`, `fits_bytes()`, `:198`, `:217`: «Plan the
      run again» geht erst, wenn der offene Lauf zu Ende geführt oder abgebrochen ist. Zurückgestellt.
  - In `includes/sync/class-sync-import.php`:
    - T2a-5 (A), `ab_mcp_sync_import_pair_changed`, `taken()` `:398` und `held()` `:595`: der Weg nennt `purpose` und
      `report_hash` nicht; «what arrived of it was removed» ist nicht geprüft. Zurückgestellt.
    - T2a-6 (B), `ab_mcp_sync_import_incomplete`, `taken()`, `:419`: greift auch, wenn die Marke da ist und nicht liest;
      dann geht der Weg nicht. Zurückgestellt.
    - T2a-7 (B), `ab_mcp_sync_import_unread`, `lines()`, `:481`: dieselbe `package_id` wird nicht neu übernommen; der
      Weg braucht einen neuen Export und nennt `manifest`, `purpose` und `report_hash` nicht. Zurückgestellt.
    - T2a-8 (B), `ab_mcp_sync_import_purpose_held`, `held()`, `:580`: der Weg scheitert, solange die Staging-Site den
      Zweck so vergibt; `report_hash` fehlt. Zurückgestellt.
    - T2a-10 (B), `ab_mcp_sync_import_held`, `held_list()`, `:1743`: über `taken()` ist «what arrived of it was removed»
      falsch; die Klammer nennt nicht alle Ursachen. Zurückgestellt.
    - T2a-11 (B), `ab_mcp_sync_import_lines`, `unpack_refusal()`, `:1755`: «Update … on the staging site» ist die
      falsche Richtung, wenn die Staging-Site neuer ist; Schritt 3 nennt `purpose` nicht. Zurückgestellt.
    - T2a-12 (A), `ab_mcp_sync_import_fetch`, `arrived()`, `:901`: nennt drei Ursachen als die einzigen; bei 401, 403,
      5xx oder einer Weiterleitung helfen frische Adressen nicht. Zurückgestellt.
  - In `includes/sync/class-sync-proposal.php` (VO) und `includes/sync/class-sync-report.php` (BE):
    - T2b-3 (A), `ab_mcp_sync_pairs_foreign` und `ab_mcp_sync_report_foreign`, `foreign()` VO `:2532`, `find()` BE
      `:856`: der Weg mit den Paketen des fremden Vorschlags oder Berichts geht nicht, die andere Verbindung hat sie
      übernommen. Zurückgestellt.
    - T2b-5 (A), `ab_mcp_sync_pairs_no_anchor`, `source_id()`, VO `:591`: der Weg passt nicht zu jedem Zustand ohne
      aktiven Schlüssel (ohne Rolle und Paar, auf der Staging-Site, Schlüssel zurückgezogen). Zurückgestellt.
    - T2b-6 (a) (B), `ab_mcp_sync_pairs_parts` und `ab_mcp_sync_report_parts`, `concurrent()`, VO `:2553`, BE `:1018`:
      jeder Lesefehler der Ablage wird zu «not as one call after the other wrote them». Zurückgestellt.
    - T2b-11 (B), `ab_mcp_sync_report_wordpress`, `wordpress_refusal()`, BE `:394`, Schritte `:396`: über das Werkzeug
      ist nur ein Grund erreichbar, und für ihn führen die Schritte nicht zum Ziel. Zurückgestellt.
- **Behoben in Zweig 5c:** T2a-2 samt T2b-10 (A, Normalfall ja bei T2a-2). An M hängte `AB_MCP_Sync_Report::refusal()`
  an jeden Grund den Link zum Abschnitt des Schlüssels und den Übergabesatz (`AB_MCP_Guidance::compose()`,
  `includes/class-guidance.php:232`–`:239`), auch wo der Link zu keinem Schritt führt; das erreichte `wp_site_diff`,
  `wp_site_push` mit `action=plan`, `wp_site_pairs` mit `environment` und die Stufe. Am Kopf von 5c (BE =
  `includes/sync/class-sync-report.php`) tragen Link und Übergabesatz nur die fünf Codes der Konstante `LINKED` (BE
  `:105`), deren nächster Schritt eine Handlung einer Person in wp-admin dieser Site ist: `ab_mcp_sync_report_multisite`
  (`:223`), `ab_mcp_sync_report_pair` (`:232`), `ab_mcp_sync_report_unconfirmed` (`:242`),
  `ab_mcp_sync_report_no_anchor` (`:248`) und `ab_mcp_sync_report_wordpress` (`:398`, `:406`). `refusal()`
  (`:999`–`:1008`, Docblock `:985`–`:998`) gibt jeden anderen Code mit Grund und Schritten zurück, ohne Link und ohne
  Übergabesatz, auch jeden Code, den `packages()` und `environment()` von `taken()` durchreichen (`:274`, `:340`); der
  Fehlercode bleibt, Fehlerdaten gibt es keine. `:406` gibt als Link die Aktualisierung von WordPress dieser Site
  (`admin_url( 'update-core.php' )`, `:412`). Die übrigen Aufrufstellen sind unverändert; ihr Anker wirkt ohne Anhang
  nicht mehr.
  - Grenze: `:223` und `:398` behalten einen Link, der zu keinem Schritt dort führt (`:398` ist T2b-11, oben «Ohne
    Normalfall: Zweig 5c»).
  - Grenze (Kandidat 33): Wo der Link wegfällt, fällt auch der Übergabesatz weg, auch bei Gründen, die der Host behebt
    (Ablage, Uhr; etwa `includes/class-protected-store.php:1329`, `:4817`, `includes/sync/class-sync-manifest.php:341`);
    `AB_MCP_Guidance::handover()` (`includes/class-guidance.php:212`–`:214`) nennt Schritte und Link, ein Satz ohne Link
    wäre eine neue msgid. Fundstelle BE `refusal()` `:999`.
  - Abweichung: Punkt 32 der Entscheidliste des Plans von Z8 (`uebergaben/anhang/2026-11-01-z8/plan.md` :485–:487 im
    knowledge-Repo) sah den Link an jeder Ablehnung des ganzen Aufrufs vor; der Dateikopf (BE `:9`–`:12`) und der
    Docblock von `refusal()` (`:989`–`:990`) nennen die Abweichung.
  - Nicht eigens belegt: Über `wp_site_push` mit `action=plan` für Code steht der Grund in `locked[].reason` nur in der
    Ablehnung `ab_mcp_sync_push_nothing`, belegt an der Vorschau (`tests/integration/SyncCodeRunTest.php:6308`); der
    Friststopp in der Lesung der Umgebung ist über `AB_MCP_Sync_Code_Swap::prepare()` belegt
    (`tests/integration/ReadDeadlineTest.php:2533`), nicht über `wp_site_push` mit `action=next`.
- **Grenzen, deren Behebung mehr als Text braucht** (Prüfrunde von 5b). **Trifft Normalfall:** nein, für jede.
  - T2a-15: `AB_MCP_Sync_Import` (`includes/sync/class-sync-import.php:1059`, `:1073`, `:1079`) gibt an
    `AB_MCP_Store_Budget::unpack_refusal()` (`includes/class-store-budget.php:328`) für `object_bytes` und `depth` die
    Grenze plus 1 und für `objects` den Zähler beim Abbruch; die Meldung gibt das als gefundenen Wert aus. Ein Wert,
    kein Text.
  - T2a-17: `state()` (`includes/sync/class-sync-import.php:960`–`:963`) entfernt das Paket bei jedem Fehler von
    `unpacked()`, auch bei einem Lesefehler der Ablage; deren «Try again» führt dann nicht zum Ziel, und der Text sagt
    nicht, dass das Paket entfernt ist. Logik.
  - T2b-9: `AB_MCP_Sync_Proposal::unwritten()` (`includes/sync/class-sync-proposal.php:2546`) nennt «this proposal» auch
    für die Dateien eines Berichts; nach dem Code über kein Werkzeug erreichbar. Die Behebung braucht einen Parameter.
  - T2b-6 (b): `entries()` und `of_categories()` (`includes/sync/class-sync-proposal.php:527`, `:556`) rufen
    `read_part()` ohne den Text des Aufrufers; für einen Bericht (`includes/sync/class-sync-push.php:358`,
    `includes/sync/class-sync-code-plan.php:584`) käme der Text des Vorschlags. Nach dem Code nicht erreichbar;
    Parameter.
  - O4 (Beobachtung ohne Text): Scheitert in `AB_MCP_Protected_Store::put_mark()`
    (`includes/class-protected-store.php:2712`–`:2720`) das Schreiben oder Rücklesen der Anweisung, nachdem die Marke
    mit `state` `open` geschrieben ist, bleibt eine offene Marke liegen, deren `mid` der Tausch nicht bekommt
    (`includes/sync/class-sync-code-swap.php:1491`–`:1496`); ob später etwas sie schliesst, ist nicht gelesen. Mehr als
    Text.
- **Befunde der Schlussprüfung von Zweig 5b: behoben in Zweig 5c.** Quelle: Schlussprüfung von Zweig 5b durch Codex über
  `87d25b6a..cfb7f00f` (01.12.2026); nach dem Entscheid vom 01.12.2026 («A: so abschliessen») blieben die Texte in 5b.
  Zweig 5c hat die Befunde mit neuem Text behoben, dazu Befund 2, B-1 und die Testbefunde 14 und 15, die bisher nicht
  hier standen; Kernzusage: keine. Je Zeile Kennung der Meldung mit Befund und Kandidat, Code, Funktion, Fundstelle am
  Kopf von 5c und was der Text jetzt sagt; «Nicht eigens belegt» nennt, was kein Test über das Werkzeug zeigt (Grenze).
  Die Tests des Zweigs binden den Wortlaut.
  - In `includes/class-store-budget.php`, `ab_mcp_store_quota`, `AB_MCP_Store_Budget::package_refusal()` (Umbau:
    Kandidat 34, unten):
    - A3 und A4 (Befund 1, Kandidat 16; Befund 2, Kandidat 17), `:159`–`:160` und `:175`–`:176`: der Text nennt den
      Wert, den die Prüfung lieferte (für ein weiteres Paket einer schon gezählten Serie 0), und die aktuelle Grenze;
      die Grenze 0 verhindert auch dieses Paket; der Weg über die `package_id` nennt seine Bedingungen. Nicht eigens
      belegt: eine nachträglich gesenkte positive Grenze; das Zeitfenster von Befund 2 (Gruppe vor der Signatur des
      Manifests geöffnet, Räumung darin; `includes/class-protected-store.php:948`, `:955`, `:975`, `:1653`,
      `includes/sync/class-sync-manifest.php:173`–`:187`) öffnet kein Werkzeug gezielt, die sichtbare Folge zeigt
      `tests/integration/SyncPackageTest.php:1644`.
    - A4 (Befund 3, Kandidat 18), `:176`: eine offene Übernahme beendet nur das Konto über die Verbindung, die sie
      begann; der Weg je Grenze (0 oder darüber). Nicht eigens belegt: eine andere Verbindung desselben Kontos und eine
      Übernahme mit abgelaufenem Manifest (belegt ist ein zweites Konto, `tests/integration/SyncPackageTest.php:1742`).
    - A5 (Befund 4, Kandidat 19), `:191`: weniger `refs` für Objekte und Medien, für Code auch weniger `paths` derselben
      Einheit; ein Paket des Inventars oder der Umgebung lässt sich nicht verkleinern. Nicht eigens belegt: der Weg
      danach für Objekte und Medien und beim Übernehmen (belegt sind weniger `paths` beim Code,
      `tests/integration/SyncPackageTest.php:1869`).
  - A6 (Befund 5, Kandidat 20), `ab_mcp_store_space`, `AB_MCP_Store_Budget::book()`,
    `includes/class-store-budget.php:243`: nach dem Warten auf Platz ein frischer Bericht mit den Paketen seiner
    Auswahl, wenn Bericht oder Pakete abgelaufen oder entfernt sind. Nicht eigens belegt: «entfernt» (endet in
    `ab_mcp_sync_report_unknown` oder `ab_mcp_sync_import_unknown`; belegt ist «abgelaufen»,
    `tests/integration/SyncRunTest.php:838`); über das Werkzeug die Buchung vor `release()` und die Buchung der neuen
    `run_id` (belegt an `book()`, `tests/integration/ProtectedStoreTest.php:1410`–`:1415`, und über `next`,
    `tests/integration/SyncRunTest.php:1331`–`:1333`).
  - In `includes/class-protected-store.php`:
    - Nr. 14 `php_proof` (Befund 10, Kandidat 25), `code:store_web`, `put_tree()` `:2148` und `web_ready()` `:2322`: die
      Ablage wiederholt die Selbstprüfung bei einem späteren Zugriff, wenn sie fällig ist (üblich 15 Minuten nach einer
      gescheiterten, ein Tag nach einer bestandenen); danach nimmt sie Einheiten, die auch ihre anderen Bedingungen
      erfüllen. Nach dem Code gilt im Fall `php_proof` mit bewiesenem Ordner die Frist nach einer bestandenen: eine
      Selbstprüfung, die den Ordner beweist, PHP aber nicht, gibt `ok` true mit `php` false (`judge()` `:897`–`:904`)
      und zählt für die Frist als bestanden (`observe()` `:3863`–`:3867`, `:3874`; `needs_check()` `:822`);
      `put_tree()` `:2084`–`:2085` und `web_ready()` `:2296`–`:2297` erzwingen eine neue Selbstprüfung nur, wo PHP nie
      gefragt war. Nicht eigens belegt: dass die Prüfung erst beim Zugriff fällig wird (`RETRY` `:491`,
      `RECHECK` `:488`, `needs_check()` `:822`; `time()` ohne Naht in `php_proved()` `:2622` und `observe()` `:3870`);
      belegt am Ablagefall `tests/integration/StoreTreesTest.php:482`.
    - B8 (B-1, Kandidat 12), `ab_mcp_store_mark_read`, `close_mark()` `:2754`: sind Ordner und Datei lesbar und kommt
      die Meldung wieder, nennt der Text den Weg über den Host: prüfen, ob `mark.json` eine Marke mit der erwarteten ID
      und Form enthält. Nicht eigens belegt: Ordner oder Datei nicht lesbar, eine wohlgeformte Marke mit anderer ID oder
      mit einem Baum ausserhalb von stage und backups (der Test zeigt eine lesbare Datei, die keine Marke in ihrer Form
      ist); über ein Werkzeug, der Tausch ersetzt den Text durch seinen eigenen Satz
      (`includes/sync/class-sync-code-swap.php:1833`–`:1840`); belegt an der Ablage,
      `tests/integration/StoreTreesTest.php:956`.
  - In `includes/sync/class-sync-export.php`:
    - A7 (Befund 6, Kandidat 21), `ab_mcp_sync_export_unknown`, `own()` `:1927`: jeder Grund; der Weg je Zweck ohne die
      Eingaben des alten Pakets (Inventar und Umgebung ohne Cursor, den neuen Cursors folgen; Objekte, Medien, Code mit
      `report_hash` und `refs`). Nicht eigens belegt: der Weg nach der Ablehnung für die Umgebung und die übrigen
      Zwecke; belegt ist die Serie des Inventars über `wp_site_export_chunk`
      (`tests/integration/SyncPackageTest.php:909`), das Folgepaket dort durch die Räumung der Ablage entfernt.
    - T1-4 (Befund 11, Kandidat 26), `ab_mcp_sync_export_media_none`, `make_media()` `:589`: jeder Grund mit seinem Weg
      (Rechte, Dateien, Grösse). Nicht eigens belegt: der Fall des Befunds, ein Anhang, den das Konto nicht lesen darf
      und der zugleich zu gross ist (belegt: fehlende Datei, Anhang nicht mehr da,
      `tests/integration/SyncMediaTest.php:1612`). Hinweis (C): für einen zu grossen Anhang nennt der Text die Mediathek
      der Produktionssite, nicht das Hochladen von Hand.
    - T1-5 (Befund 12, Kandidat 27), `ab_mcp_sync_export_code_none`, `make_code()` `:805`: jeder Grund, auch eine
      verlangte Datei, die für ein Paket zu gross ist, obwohl die Einheit kleinere hat (belegt über `wp_site_export` mit
      `paths`, `tests/integration/CodeStageTest.php:471`). Hinweis (C): «unreadable» ist gröber als «does not read whole
      on this site»; das Feld `way` (`:818`) behält die alte Wendung.
  - A8 (Befund 7, Kandidat 22), `ab_mcp_sync_import_unknown`, `AB_MCP_Sync_Import::taken()`,
    `includes/sync/class-sync-import.php:385`: fehlt ein Paket einer Serie der Umgebung, die Umgebung neu ab ihrem
    ersten Paket, jedes Paket der neuen Serie der Reihe nach und die ganze neue Liste in `environment`. Nicht eigens
    belegt: der Weg danach für einen Vorschlag und im Lauf des Codes (dort bindet ein Test nur den Text,
    `tests/integration/SyncUnitPairsTest.php:1988`, `tests/integration/SyncCodeRunTest.php:6308`); belegt über
    `wp_site_diff` (`tests/integration/SyncEnvTest.php:1070`), B gibt das Paket dort nach der Räumung auf B nicht mehr.
  - In `includes/sync/class-sync-proposal.php` (VO) und `includes/sync/class-sync-report.php` (BE):
    - A9 (Befund 8, Kandidat 23), `ab_mcp_sync_pairs_unknown`, `unknown()`, VO `:2525`, nach dem Entscheid vom
      02.12.2026 (Weg A, festes Ende), mit Text behoben: ein neuerer
      Vorschlag derselben Verbindung nur, wenn er hier gilt und Inventar und Umgebung deckt, die gebraucht werden; ein
      neuer Vorschlag ersetzt ihn. Nicht eigens belegt: `action=confirm` mit einer abgelösten `proposal_id` (belegt nur
      eine ungültige, `tests/SyncPairsToolTest.php:141`) und ein passender, aber abgelaufener neuerer Vorschlag; belegt
      `tests/integration/SyncUnitPairsTest.php:2013`.
    - A10 (Befund 9, Kandidat 24), `ab_mcp_sync_report_unknown`, `unknown()`, BE `:1028` (an M `:1011`), nach dem
      Entscheid vom 02.12.2026 (Weg A, festes Ende), mit Text
      behoben: wie A9 für einen Bericht; bis `done` true, dann die Auswahl aus diesem Bericht mit ihren Paketen planen,
      wenn es wählbare Einträge gibt. Nicht eigens belegt: eine Auswahl von Plugins oder Themes, ein Bericht ohne
      wählbaren Eintrag, ein passender, aber abgelaufener neuerer Bericht, Medienpakete; belegt
      `tests/integration/SyncRunTest.php:988`.
      - Grenze (d1, Fable-Prüfstelle 2 in Zweig 5c): Bei «Use a newer report» ist der Bezug der Auswahl ungenauer als
        beim Weg über einen neuen Bericht; «review the entries» und «your selection from that report» stehen erst hinter
        «Otherwise make a report» (BE `:1028`). Gegenüber M ist das keine Verschlechterung: dort nannte der Text an
        `:1011` die Auswahl nicht. Bei einer reinen Auswahl von Plugins oder Themes von wordpress.org ohne Paket
        (`packages` leer; `includes/sync/class-sync-code-plan.php:128`–`:155`, `:391`) kann eine Nummer aus einem
        älteren Bericht im neueren ein anderes planbares Plugin oder Theme bezeichnen und in den Plan kommen: die
        Nummern werden nur gegen den Bericht aufgelöst, den `report_id` und Verbindung finden; die Herkunft der Nummer
        wird nicht geprüft (`includes/sync/class-sync-push.php:305`–`:321`, `:345`–`:368`, `:375`–`:381`). Aufgefangen
        wird das durch die Vorschau je Einheit (`code_shown`: Nummer, `ref`, Typ, Operation, Versionen, Quelle;
        `class-sync-code-plan.php:380`–`:391`) und die eigene Bestätigung (`state`, `:231`–`:246`); die volle
        Tokenprüfung und die Ausgabe der Vorschau sind nicht gelesen.
    - T2b-4 BE (Befund 13, Kandidat 28), `ab_mcp_sync_report_expired`, `find()`, BE `:868` (an M `:862`): solange `done`
      false ist, `wp_site_diff` mit der neuen `report_id` erneut, danach die Auswahl mit ihren Paketen planen, die
      Umgebung, wenn der Bericht eine hatte. Nicht eigens belegt: mit Umgebung die Planung nach `done` true
      (`tests/integration/SyncEnvTest.php:354` liest den neuen Bericht bis dahin) und ein Bericht ohne wählbaren
      Eintrag; belegt ohne Umgebung bis zur Planung, `tests/integration/SyncRunTest.php:885`.
  - Testbefunde 14 und 15: die Prüfaussage sagt nur noch, was die Zusicherungen prüfen. 14 (Kandidat 29):
    `tests/integration/SyncRunTest.php:782`–`:793`, `:817`, `:821` (Test `:794`); 15 (Kandidat 30):
    `tests/integration/SyncPackageTest.php:1830`–`:1839` (Test `:1840`), die unabhängige Nachrechnung ist Kandidat 36.
- **Grenzen nach Zweig 5c** (nicht in Zweig 5c behoben; je Kandidat eine Zeile mit Fundstelle am Kopf von 5c, bei
  Überschneidung ein Verweis). **Trifft Normalfall:** nein, für jede.
  - Punkt 2: die 30 Meldungen oben «Ohne Normalfall: Zweig 5c», zurückgestellt; Kandidat 5 nennt dieselben Stellen
    (T2b-3, T1-3, T2a-5, Nr. 7 bis 10 und 15).
  - Punkt 3, Stellen ausserhalb der sieben Dateien (Prüfrunde von 5b): `abort_at()` gibt den Text des Aufrufers ohne
    Nachsatz als `next` (`includes/sync/class-sync-engine.php:3689`); `fail_step()` mit Vorsatz und Nachsätzen (`:3706`,
    `:3719`); `not_staged()` (`includes/sync/class-sync-code-ops.php:524`); `plan_of()`
    (`includes/sync/class-sync-code-swap.php:1320`); `verify()` und `chunk()`
    (`includes/sync/class-sync-manifest.php:338`, `:382`); `check()`, ohne Ablage bleibt `free` leer
    (`includes/sync/class-sync-resources.php:207`–`:208`); die Beschreibung von `wp_site_export`
    (`includes/tools/class-tools-staging.php:99`); `ab_mcp_sync_pairs_no_anchor` in `plan()`
    (`includes/sync/class-sync-push.php:298`, `includes/sync/class-sync-revert.php:378`); `ab_mcp_sync_import_lines` in
    `refusal()` (`includes/sync/class-sync-media-package.php:470`, `includes/sync/class-sync-code-package.php:560`).
  - Kandidat 4 (a): ein Text für die Bereiche `in` und `out` in `package_refusal()`
    (`includes/class-store-budget.php:176`, `:191`). Der frühere A1, aus dem der Umbau-Hinweis kam, ist am heutigen
    Wortlaut erledigt; der Umbau nach `in` und `out` liegt ausserhalb von 5c (Kandidat 34).
  - Kandidat 4 (b): der Satz zum Lauf als Nachsatz in `abort_at()` statt in jedem Text der Ablage
    (`includes/sync/class-sync-engine.php:3689`).
  - Kandidat 4 (c): `AB_MCP_Sync_Export::make()` ersetzt den Fehler der Ablage durch einen eigenen Text, statt ihn
    durchzureichen (`includes/sync/class-sync-export.php:205`–`:208`).
  - Kandidat 4 (d): ein Rückweg je Aufrufer statt eines festen Texts an `AB_MCP_Sync_Import::taken()`
    (`includes/sync/class-sync-import.php:385`, A8).
  - Kandidat 5: dieselben Stellen wie Punkt 2.
  - Kandidat 6: A8 im Lauf, `run_check()` (`includes/sync/class-sync-engine.php:756`) und `abort_at()` (`:3689`): der
    Lauf ist `closed_aborted`, der Text nennt die neue Planung nur für eine neue ID; dazu der Nachsatz von `plan_of()`
    bei `server_config` (`includes/sync/class-sync-code-swap.php:1320`). Der Teil an `refusal()` ist mit T2a-2 behoben.
  - Kandidat 7: T2b-13 (b), Feld `next` der Antwort von `AB_MCP_Sync_Report::page()`
    (`includes/sync/class-sync-report.php:818`; oben «Behoben in Zweig 5b», T2b-13).
  - Kandidat 8: der Dateikommentar `includes/class-store-budget.php:35`–`:36` sagt, die Meldungen seien Englisch ohne
    gettext; seit 5b stehen A3 bis A6 in `__()`.
  - Kandidat 9 (bekannte Naht): die gestörte Zustandsbuchung in `abort_at()`
    (`includes/sync/class-sync-engine.php:3684`–`:3687`); mehr als Text.
  - Kandidat 10: der Kommentar `includes/sync/class-sync-code-swap.php:1836`–`:1839` und der `clause` des
    Mutationseintrags `tausch/b2-mark-read-own-words` (`tests/mutation/gen/tausch.py:465`,
    `tests/mutation/lists/tausch.php:1409`) begründen das Abschirmen damit, dass der Satz der Ablage einen Zustand der
    Marke nenne; `close_mark()` sagt, der Zustand sei nicht bekannt. Kommentar und Beschreibung, kein Nutzertext.
  - Kandidat 11: die Beschreibung des Felds `manifest` von `wp_site_import_chunk`
    (`includes/tools/class-tools-staging.php:188`) nennt weder Konto und Verbindung noch das abgelaufene Manifest.
  - Kandidat 13: die Kommentare `includes/class-store-budget.php:11`–`:12` und
    `includes/class-protected-store.php:1462`–`:1463` nennen für die Entfernung eines Pakets einen Tag nach dem Anlegen.
  - Kandidat 14: je ein Teilsatz der Beschreibungen von `wp_site_export`, `wp_site_import_chunk` und `wp_site_diff`
    (`includes/tools/class-tools-staging.php:99`, `:173`, `:338`).
  - Kandidat 15: T2a-18, `ab_mcp_sync_manifest_expired` in `verify()` (`includes/sync/class-sync-manifest.php:338`) mit
    dem Nachsatz von `fail_step()` (`includes/sync/class-sync-engine.php:3719`), stand bisher nicht in GC; ebenso T2a-19
    (`chunk()`, `includes/sync/class-sync-manifest.php:382`) und die 26 Hinweise (C) der Prüfrunde von 5b, die GC nicht
    einzeln führt.
  - Kandidat 34: Umbau von `AB_MCP_Store_Budget::package_refusal()` (`includes/class-store-budget.php:121`–`:200`) mit
    einer Weiche nach Bereich (`in`, `out`) und nach Anschluss an eine Serie; elf Befunde an dieser Funktion (A3 bis A5
    vom 13.11.2026, das Datenfeld `open`, der frühere A1, die Befunde 1 bis 4 der Schlussprüfung von 5b, zwei der
    Prüfung vor dem Bau von 5c). Zweig 5c behob mit Text; der Umbau liegt ausserhalb.
  - Kandidat 35: Umbau von `find()` in VO und BE, der den geltenden Vorschlag oder Bericht der Verbindung nennt; acht
    Befunde an `unknown()`, an VO `:2525` vier und an BE `:1028` (an M `:1011`) fünf, einer an beiden (A9 und A10 vom
    13.11.2026, der Weg nach dem Entfernen, die Befunde 8 und 9 der Schlussprüfung von 5b, drei der Bestätigung des
    neuen Texts). Zweig 5c behob mit Text (oben A9, A10), nach dem Entscheid vom 02.12.2026 (Weg A, festes Ende); der
    Umbau liegt ausserhalb, ein weiterer Befund dort wird als Grenze geführt (bisher einer: d1, oben bei A10).
  - Kandidat 36: kein Test rechnet die Grösse, die der Export eines Inventars deklariert
    (`includes/sync/class-sync-export.php:1802`–`:1806`), unabhängig nach; die Prüfaussage von Testbefund 15 sagt nur,
    was geprüft ist.
- **Schluss Zweig 5c:** Behoben sind T2a-2 samt T2b-10, die 13 Meldungen, die Prüfaussagen der Testbefunde 14 und 15 und
  die Kurzfassungen (Kandidaten 31 und 32).
  Davon A9 und A10 (Befunde 8 und 9) mit Text nach dem Entscheid vom 02.12.2026 (Weg A, festes Ende).
  Grenze bleiben Punkt 2, Punkt 3, die Kandidaten 4 bis 11 (4 (a) nur noch als Umbau), 13 bis 15 und 33 bis 36.

### G-5-3 Meldungen der Ablage und des Transports mit Aussagen über Fristen und Bestand — in G-5-2

- **Grund:** Mit G-5-2 zusammengelegt (Qualitätsdurchsicht vor Teil H, `belege/z5r-q-liste.md` Nr. 22): die Quelle steht
  dort in der gemeinsamen Quelle, Einträge und Normalfall unter «Behoben in Zweig 5b» (bisher «Fristen und Bestand»).
  Die Nummer bleibt, ohne Umnummerierung.
- **Stand nach Zweig 5c:** Die Einträge (A3 bis A10, `:207`, B8, K4h, dazu die sechs Meldungen mit Normalfall der
  Prüfrunde von 5b) sind in 5b behoben für die Fälle, die die Prüfrunde von 5b bestätigt hat; G-5-2 führt sie mit
  Fundstelle unter «Behoben in Zweig 5b». Die weiteren Fälle der Schlussprüfung von 5b und B-1 sind in Zweig 5c behoben
  (G-5-2, «Stand nach Zweig 5c»).
  A9 und A10 sind mit Text behoben, nach dem Entscheid vom 02.12.2026 (Weg A, festes Ende).
  Was ohne Normalfall bleibt, steht dort unter «Ohne Normalfall: Zweig 5c», zurückgestellt bis zu einem neuen Entscheid.

### G-5-4 Verwaiste Gruppe der Stufe, wenn das Journal nach `stage()` nicht gespeichert wird

- **Fundstelle:** `AB_MCP_Sync_Code_Ops::stage()` (`includes/sync/class-sync-code-ops.php:270`):
  `AB_MCP_Sync_Code_Stage::stage()` (`:196`), Prüfung des Journals (`:222`), `AB_MCP_Sync_Run::update_step()` (`:225`);
  der Tausch `AB_MCP_Sync_Code_Ops::swap()` (`:310`–`:326`) mit `staged()` (`:95`). Zeilen ausser der ersten am Stand von Teil D2b des
  Rests (Z5r).
- **Quelle:** Fable-Prüfstelle 2 über `90ab733..d1e0c77`, B2; Entscheid der Lead vom 13.11.2026 18:51 (Teil 1a-4d).
- **Fall:** `stage()` hat eine Gruppe im Bereich `stage` geöffnet und den Baum abgelegt; danach gibt `update_step()`
  einen Fehler (`:226`–`:228` gibt ihn zurück) oder die Anfrage endet vor dem Speichern (Zeitgrenze). Der Schritt
  bleibt `planned` ohne Journal (`parts` null); der nächste Aufruf stellt die Einheit noch einmal bereit, in einer
  neuen Gruppe (`stage()` öffnet je Aufruf eine, `class-sync-code-stage.php:775`).
- **Wirkung:** Die erste Gruppe mit ihrem Baum bleibt liegen; dieser Schritt und der nächste Aufruf entfernen sie
  nicht. Wann sie geht, regeln die Aufbewahrung des Bereichs `stage` (`KEEP` ein Tag,
  `includes/class-protected-store.php:432`) und `kept()` (`:1615`); nicht nachgestellt. Nach Fable zählt sie bis
  dahin im Budget (nicht nachgeprüft). Durch die Bereitstellung wurde nichts an der Site geschrieben. Der Tausch
  (Teil 2, gebaut) nimmt die Gruppe nicht: `swap()` liest die Stufe nur aus dem Journal des Schritts der
  Bereitstellung, wenn dieser `done` ist und dieselbe Einheit nennt (`:312`–`:316`, sonst `journal_unknown()`,
  `ab_mcp_sync_code_journal`), und der Tausch prüft den Baum dieser Gruppe gegen den Hash des Journals
  (`signed_stage()`, `code:stage_not_ready`, `class-sync-code-swap.php:1021`, Ablehnung `:1038`); `:312`–`:316` stehen
  am Stand der Fundstelle, die übrigen Zeilen dieses Punkts am Kopf. Belegt in
  `SyncCodeRunTest::testTheSwapTakesOnlyTheStageTheJournalOfItsStepNames`: eine verwaiste Gruppe derselben Einheit
  bleibt unberührt, getauscht wird die Stufe des Journals; ein Journal einer anderen Einheit oder einer anderen Gruppe
  wird vor der ersten Mutation abgelehnt (Schritt `planned`, kein Journal, keine Marke, kein Vermerk).
- **Trifft Normalfall:** nein (braucht einen Fehler der Datenbank beim Speichern oder ein Ende der Anfrage genau
  zwischen `stage()` und `update_step()`).
- **Folgeposten:** Test mit einem Fehler an `update_step()` in der Fehlerweg-Prüfung des Teils. Die Anforderung an
  Teil 2 (der Tausch nimmt nur die Stufe, die das Journal seines Schritts nennt, nie eine verwaiste Gruppe) ist mit
  dem Tausch gebaut und mit dem Test oben belegt (Teil D2b des Rests).

### G-5-5 Doppelfehler beim Binden der Pakete und beim Abbruch des neuen Laufs

- **Fundstelle:** `AB_MCP_Sync_Push`, `action=plan` eines Code-Laufs (`includes/sync/class-sync-push.php:1388`–`:1392`).
- **Quelle:** Fable-Prüfstelle 2, C1; Entscheid der Lead vom 13.11.2026 18:51.
- **Fall:** `AB_MCP_Sync_Code_Plan::bind()` gibt einen Fehler, und das folgende `AB_MCP_Sync_Engine::abort()` gibt
  ebenfalls einen.
- **Wirkung:** Zurück kommt nur der Fehler von `abort()` (`:1390`, `:1392`); der Bindungsfehler wird nicht ergänzt.
  Ob die Meldung die Laufnummer nennt, hängt vom Abbruchfehler ab (die Ablehnung, weil ein anderer Aufruf die Sperre
  hält, nennt sie: «Run %d is not aborted.», `class-sync-engine.php:422`, über `AB_MCP_Sync_Run::under_lock()`). In
  welchem Zustand der Lauf und seine Pakete dann bleiben, hängt daran, wo `abort()` scheitert; nicht nachgeprüft. An
  der Site ist bis dahin nichts geschrieben (der Lauf ist eben erst geplant).
- **Trifft Normalfall:** nein (zwei Fehler hintereinander).

### G-5-6 `by_label()` lehnt eine formwidrige Gruppe aus `groups( 'in' )` ab — entfällt

- **Grund:** Seit der Qualitätsdurchsicht vor Teil H (`belege/z5r-q-liste.md` Nr. 7, 17, 21) liest `by_label()` die
  Gruppen nicht mehr in einer eigenen Form und lehnt keine ab: `groups( 'in' )` gibt nur Einträge, die `entries()` über
  `sidecar()` und `whole()` ganz las, in denselben Formen `sidecar.gid` und `sidecar.label`. Fehlt dadurch ein
  benötigtes Paket, lehnt `bind()` dessen Bindung ab, und der neue Lauf wird wieder geschlossen (G-5-5 ohne den zweiten
  Fehler); kein Fall sperrt jeden Code-Lauf. Die Nummer bleibt, ohne Umnummerierung.

### G-5-7 Laufende Einheit ganz ohne PHP-Datei wird nicht getauscht

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::under_lock()` mit `php_file()` (`includes/sync/class-sync-code-swap.php:695`,
  `:855`), Ablehnung `code:opcache_file`.
- **Quelle:** Teil 2a, Befund 2 und Frage 8; Entscheid der Lead vom 13.11.2026 (nach 20:29).
- **Fall:** Code der Einheit läuft (`released()` ist wahr), die Einheit ist keine Neuanlage, und weder sie selbst noch
  ein Ordner unter ihr enthält eine PHP-Datei (etwa ein Block-Theme nur aus `style.css`, `theme.json` und Vorlagen).
- **Wirkung:** Die OPcache-Vorprüfung (E5 3) braucht eine vorhandene PHP-Datei; ohne sie lehnt `prepare()` mit
  `code:opcache_file` ab (Weg: von Hand in wp-admin aktualisieren). `style.css` ersetzt die Prüfung nicht. Eine
  Neuanlage ist davon nicht betroffen: Sie hat live keinen laufenden Code, die Vorprüfung entfällt; nennt WordPress sie
  trotzdem als laufend, lehnt die Regel von Z24 vorher ab, mit und ohne `accept`
  (`AB_MCP_Sync_Code_Ops::released()`, `class-sync-code-ops.php:196`, `ab_mcp_sync_code_create_runs` `:208`).
- **Trifft Normalfall:** nein. Am lokalen WordPress 7.1.3 (`~/Entwicklung/wp-core-7.1.3/wp-content/themes/`) hat jedes
  der 15 mitgelieferten Themes mindestens eine PHP-Datei; Twenty Twenty-Three hat keine im Wurzelordner, aber 7 unter
  `patterns/`, und `php_file()` sucht Ordner für Ordner.

### G-5-8 Frist vor jeder Lesung: 149 Stellen weichen von den Regeln des Wächters ab; an wie vielen davon eine Lesung ohne Prüfung der Frist beginnt, ist nicht gezählt

- **Fundstelle:** die Liste `OPEN` in `tests/ReadBudgetExceptions.php:198`, 149 Einträge in 70 Funktionen, so wie der
  Wächter der Lesungen sie am Stand `7d54485` auswies (`tests/ReadBudgetGuardTest.php` mit `ReadBudgetScan.php`,
  `ReadBudgetRules.php` und `ReadBudgetSoll.php`: grün, 40 Tests; jede Verletzung seiner Regeln steht in `OPEN`, und
  `OPEN` hält nichts darüber hinaus; 0 Probleme des Lesers und der Regeln). Ein Eintrag ist eine Abweichung von einer
  Regel des Wächters, nicht schon eine Lesung ohne Prüfung der Frist: Die Regeln verlangen eine bestimmte Schreibweise
  der Prüfung, und eine andere Schreibweise desselben Schutzes erkennt der Wächter nicht. Gezählt je Regel:
  - **R1, 65:** ein Schritt der Platte, der Datenbank, eines Codecs oder einer Sortierung direkt statt über den Helfer
    der Schritte `AB_MCP_Sync_Step` (`includes/sync/class-sync-step.php`), der die Frist vor dem Schritt prüft;
  - **R2, 20:** eine Schleife, deren Durchgang nicht mit einer Prüfung beginnt, die am Halt verlässt;
  - **R3, 10:** eine Rekursion ohne Prüfung davor oder danach (`AB_MCP_Shape`, `AB_MCP_Sync_Canon::prepared()`,
    `AB_MCP_Sync_File_Manifest::folder()`);
  - **R4, 4:** ein Eintritt in die Kette oder ein Aufruf einer Naht der Platte, dem keine Prüfung unmittelbar vorangeht,
    deren Halt in einer Form weitergegeben ist, die der Wächter liest;
  - **R7, 50:** der Halt eines Aufrufs, den die nächste Anweisung nicht in einer Form weitergibt, die der Wächter liest
    (`is_wp_error()` oder `true !==` mit `return`, oder ein Fachwert aus `FACHWERT` und `AB_MCP_Sync_Deadline::stop()`).

  **Regelabweichung und tatsächliche Lücke:** Die Zahlen zählen Abweichungen von den Regeln. Wie viele der 149 Einträge
  eine Lesung sind, die wirklich ohne jede Prüfung der Frist unmittelbar davor beginnt, oder ein Schritt nach einem
  Halt, hat niemand gezählt; eine solche Zählung gibt es nicht. Beide Arten sind belegt (Befund B1-1 der Codex-Runde
  über Teil B):
  - anders geschützt, nur eine Abweichung von der Regel: `AB_MCP_Sync_File_Manifest::whole()` (R4, unten) und
    `AB_MCP_Protected_Store::get()`, das den Halt von `group()` in der nächsten Anweisung zurückgibt
    (`if ( ! is_array( $found ) ) { return $found; }`, `includes/class-protected-store.php:1116–1118`); der Wächter liest
    diese Form nicht und zählt den Eintrag unter R7;
  - eine tatsächliche Lücke: die Schleife über `stylesheet` und `template` in `AB_MCP_Sync_Env::names_held()` (R2,
    unten unter «Die Namensprüfung»).

  Darunter:
  - **die acht Datenbankstellen** (R1; je Funktion mit ihrer Zeile am Kopf `7d54485`):
    `AB_MCP_Guidance::settings_url()` `admin_url()` (`includes/class-guidance.php:194`),
    `AB_MCP_Sync_Anchor::pair_print()` `home_url()` (`includes/sync/class-sync-anchor.php:352`), `::read()`
    `get_option()` (`:422`), `::retired_list()` `get_option()` (`:500`), `AB_MCP_Settings::get()` `get_option()`
    (`includes/class-settings.php:317`), `AB_MCP_Sync_Manifest::verify()` `home_url()`
    (`includes/sync/class-sync-manifest.php:310`), `AB_MCP_Protected_Store::candidates()` `wp_upload_dir()`
    (`includes/class-protected-store.php:3994`) und `::stored()` `$wpdb->get_var()` (`:4114`);
  - **`AB_MCP_Sync_File_Manifest::whole()`** (R4, Festlegung F3-2-5): dem Aufruf der Naht `lstat()` des Grundpfads
    einer Einheit (`includes/sync/class-sync-file-manifest.php:299`) geht die Prüfung der Frist unmittelbar voran
    (`self::left( $acc )`, `:296`); am Halt antwortet `whole()` mit `return $acc;`, einer Form, die der Wächter nicht
    als weitergegebenen Halt liest und die nicht in `FACHWERT` steht. Der Eintrag ist eine Abweichung von der Regel,
    keine Lesung ohne Prüfung.
  - **die Startlesung PS:2527** (Zählung des Auftrags R12b, Fassung 3c, Befund B1; am Kopf
    `AB_MCP_Protected_Store::read_tree()`, `includes/class-protected-store.php:2588`): die erste Lesung der Uhr des
    Baums liest die Zeit mit dem Cast `(float)`; unter einer Frist ist sie nicht streng, eine unbekannte Zeit wird dort
    nicht als `ab_mcp_read_clock` gehalten (B1 und B1-a in `auftrag-teil-r12b-fassung3c.txt:329–336`, B1-a nicht
    gebaut). Sie ist keine Regel des Wächters und kein Eintrag in
    `OPEN`; sie gehört zu derselben Grenze.
- **Quelle:** Entscheid 1 von Thomas vom 15.11.2026 (`knowledge/decisions.md` «2026-11-15 18:20», bestätigt in
  «2026-11-15 20:50»): die Frist vor jeder Lesung (R12b, Plan 15.20 bis 15.22) endet am Kopf, die 149 Stellen werden
  benannte Grenze; Plan Z8b 15.23, «Zeitbudget (R12b): endet am Kopf» und Grenze «Frist vor jeder Lesung am Kopf»;
  Textvorschlag `knowledge/uebergaben/anhang/2026-11-15-kuerzung/z8b-rest-lead.md:147–151`; Stand des Wächters und
  Festlegungen F3-2-1 bis F3-2-8 in `belege/r12b-3-2-uebergabe.md:83–87` und `:174–193` (von der Lead bestätigt; der
  Code bleibt, wie er am Kopf steht). Nicht mehr gebaut: Teil 3.3 (die acht Datenbankstellen, die übrigen A3-artigen
  Stellen der Ablage, B1-a an PS:2527, C1 an PS:2528) und die Teile 4 bis 7.
- **Was:** Auf den Wegen der Vorbereitung eines Tauschs (`AB_MCP_Sync_Code_Swap::prepare()`: Stufe, signiertes
  Manifest, Baum, Köpfe der Einheit) weichen diese Stellen von den Regeln ab, mit denen der Wächter die Prüfung der
  Frist vor jeder Lesung belegte. An einem Teil von ihnen beginnt eine Lesung tatsächlich, ohne dass die Frist
  unmittelbar davor geprüft ist, oder nach einem Halt folgt noch ein Schritt; an einem anderen Teil schützt eine
  Schreibweise, die der Wächter nicht erkennt. Wie gross welcher Teil ist, ist nicht gezählt (oben). Ein Tausch kann
  darum auf einem langsamen Host über sein Budget laufen. Schranken bleiben die Mittelprüfung
  (`AB_MCP_Sync_Code_Swap::time_left()`, `code:means`, `includes/sync/class-sync-code-swap.php:2646`; die letzte von
  `prepare()` `:725`, die letzte vor der ersten Mutation in `swapped()` `:1147`, diese zwei am Stand `7db0e52`) und die Zeitgrenze von PHP (`max_execution_time`). Für den Kunden heisst
  das: Ein Tausch auf einem langsamen Server kann ins Zeitlimit laufen (Vorschlag für den Kundentext in Zweig 11,
  `z8b-rest-lead.md:152–153`; ein eigener Kundentext besteht nicht). Dass der Halt ankommt, wo die Frist geprüft wird,
  zeigen die Tests des Abbruchs (`tests/integration/ReadDeadlineTest.php`, `tests/SyncStepTest.php`,
  `tests/SyncDeadlineTest.php`). Der Wächter der Lesungen ist nach T7 und T10 an `d1a0478` entfallen (Teil A1 des
  Rests: der Rückbau der Kernsperre machte ihn rot, Plan 15.23); seine Dateien und Zeilen in diesem Text sind die am
  Stand `7d54485`, und dieser Text trägt seither die Grenze.
  - **Von den Tests nicht unterschieden:** An vier Stellen sehen die Tests nicht, ob der Halt vor dem Zugriff auf die
    Platte gegeben wird oder erst danach: `AB_MCP_Protected_Store_Calls::read()` vor `lstat()`,
    `AB_MCP_Protected_Store::holds()` vor dem `stat()` eines Ordners, `AB_MCP_Sync_Env::head_read()` vor `filesize()`
    und `AB_MCP_Payload_File::read()` vor `file_get_contents()`. Die Antwort ist in beiden Fällen dieselbe. Ein Zugriff
    nach dem Halt kann aber auf einer langsamen Platte Zeit kosten, bei `file_get_contents()` je nach Länge der Datei.
    Gegenproben dazu überleben die Tests (Teil B des Rests, `belege/z5r-b-unsichtbar-liste.php`). Ein Test bräuchte
    eine Naht, die die Zugriffe innerhalb dieser Funktionen sieht; er ist nicht gebaut (Befund A-2 der Codex-Runde
    über Teil A).
  - **Die Namensprüfung:** In der Kette der Namensprüfung (`AB_MCP_Sync_Env::held()`,
    `includes/sync/class-sync-env.php:2413`; im Wächter `NAMED` → `CHAIN`, `tests/ReadBudgetExceptions.php:500`) wird
    die Frist vor den Aufrufen von `held()` geprüft, mit einer Ausnahme (Befund B1-2 der Codex-Runde über Teil B): In
    `AB_MCP_Sync_Env::names_held()` prüft die Schleife über `stylesheet` und `template` des Zweigs `theme_choice`
    (`includes/sync/class-sync-env.php:2584`) zwischen den beiden Namen keine Frist. Die zweite Namensprüfung beginnt
    also auch dann, wenn die erste die Frist überschritten hat. Die Stelle steht in `OPEN` (R2, am Stand `7d54485`).
    Ob weitere Aufrufe von `held()` ohne Prüfung davor beginnen, ist nach dem Wächter nicht noch einmal einzeln
    nachgelesen. Eine begonnene Prüfung eines Namens läuft ohne Prüfung zu Ende
    (Entscheid von Thomas vom 14.11.2026, Option 4; Zusage (b) in
    `knowledge/uebergaben/anhang/2026-11-11-z8b/stoppfall-zeitbudget/auftrag-teil-r12b-fassung3c.txt:89–95`). Ihre
    Einflussgrössen sind die Länge des Namens, die Schichten der Prüfung, die Zahl der Zusatzschlüssel aus dem Filter
    `ab_mcp_redact_keys`, die Datenbankabfragen über `uploads_url()` und die Kernaufrufe. Gemessen (Teil 1b, am Kopf
    `6e89b61`): **höchstens 43,266 ms** für einen Aufruf von `held()` über alle Pflichtfälle M0 bis M4 mit bis zu 100
    Zusatzschlüsseln (Fall M3c, erster kalter Aufruf; Median der warmen Aufrufe dort 28,164 ms; Schwelle 100 ms
    eingehalten); mit 1000 Zusatzschlüsseln 50,974 ms (gemessen, entscheidet nicht). Quelle:
    `knowledge/uebergaben/anhang/2026-11-11-z8b/stoppfall-zeitbudget/r12b-t1b-messbericht.md:16` und `:31`;
    `belege/lead-offen.md:898`.
- **Trifft Normalfall:** nicht gemessen (`z8b-rest-lead.md:150`): wie lange die Lesungen an diesen Stellen auf einem
  langsamen Host brauchen, ist nicht gemessen.

### G-5-9 Kernsperre: Der Tausch nimmt die Sperre `auto_updater` von WordPress nicht

- **Fundstelle:** `AB_MCP_Sync_Code_Swap` (`includes/sync/class-sync-code-swap.php`, Stand nach Teil 5-1a):
  `take()` (`:608`) nimmt nur den Change-Lock (`AB_MCP_Change_Lock::take()` über `Calls::take_lock()` (`:143`)); `release()`
  (`:565`) gibt nur ihn zurück (`Calls::release_lock()` (`:152`)); `checked()` liest vor der Antwort von `prepare()` nur ihn
  (`if ( ! self::lock_held( $row ) )` (`:784`); `lock_held()` (`:553`) fragt `AB_MCP_Change_Lock::owns()` der Zeile,
  die `lock_row()` (`:173`) liest; diese drei Zeilen am Stand nach Teil 5-1a). Eine Sperre für Updates nimmt
  der Tausch nicht.
  `includes/lifecycle/class-update-guard.php` und `class-update-log.php` stehen wieder wie auf main (`90ab733`).
  Rückbau der Kernsperre aus dem 2a-WIP: Commit `d1a0478` (Teil A1 des Rests).
- **Quelle:** Entscheid 1 von Thomas vom 15.11.2026 (Variante b; `knowledge/decisions.md` «2026-11-15 18:20»,
  bestätigt in «2026-11-15 20:50»). Er löst seine Wahl von Option A zur Kernsperre ab (`decisions.md` «2026-11-14
  00:03»). Plan Z8b 15.23, «Kernsperre: fällt» und Grenze «Kernsperre» unter «Neue Grenzen mit Ort»; Gewicht nach
  Option C der Vorlage (`stoppfall-kernsperre/vorlage-kernsperre-thomas.md:26`).
- **Was:** Der Tausch nimmt `auto_updater` nicht. Ein Hintergrund-Update von WordPress, ein Update von Hand oder über
  WP-CLI derselben Einheit kann neben dem Tausch laufen. AlphaBridge trennt nur seine eigenen Wege über den
  Change-Lock: Tausch, Update-Werkzeug, Aktivierung und Deploy von AlphaBridge laufen nacheinander
  (`AB_MCP_Change_Lock`, `includes/lifecycle/class-change-lock.php`). `held_elsewhere()` (`:702`) antwortet
  `ab_mcp_change_busy` nur, wo eine Zeile der Sperre gelesen wird, und nennt dann die möglichen Halter nur als Beispiele.
  Ist die Zeile nicht lesbar, antwortet sie `ab_mcp_change_failed` (Ablehnung der Datenbank); steht keine Zeile,
  ebenfalls `ab_mcp_change_failed`, mit «Not started» (der Versuch dieses Aufrufs ist nicht bestätigt). Dass der Tausch
  die Sperre für Updates nicht nimmt, belegt
  der Code: Unter `includes/sync/` steht ausser in diesem Text kein `auto_updater` (`git grep -n auto_updater --
  includes/sync`, Stand `7492dff`). Die Fälle in `tests/integration/ReadDeadlineTest.php`, die `assertNoLock()`
  aufrufen, prüfen nur den Endzustand: Nach dem Aufruf liegt weder die Sperre noch eine Notiz darauf. Ein Nehmen und
  Freigeben während des Aufrufs sähen sie nicht (Befund A-3 der Codex-Runde über Teil A).
- **Trifft Normalfall:** nein. Im Normalfall (F56: ein aktives Plugin mit `accept`) läuft neben dem Tausch kein Update
  derselben Einheit. Wie oft ein Hintergrund-Update von WordPress in einen Tausch fällt, ist nicht gemessen.

### G-5-10 Umbenennen nur auf einen freien Platz: Exklusivität für Ordner, Restfenster bei einer Datei

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::move()` (`includes/sync/class-sync-code-swap.php`): `lstat()` (Ziel frei),
  dann `rename()` (über `Calls::rename()`). Keine Reservierung, kein `unlink`, gelöscht wird nichts. Gerufen aus
  `rename_marked()`, für beide Umbenennungen und den Rückweg F35, und aus `moved_back()` für den Rückweg eines Tauschs.
- **Quelle:** Entscheid der Lead vom 16.11.2026 02:50 nach der zweiten Codex-Runde über D1
  (`belege/codex-free-z5r-d-2-antwort.md`: Befund 3 offen, zwei neue A an der Reservierung;
  `belege/lead-auftrag-z5r-teil-d2.md`, Vorpunkt): Die Reservierung des Platzes aus der Behebung von D1 (`de8caba`)
  fällt wieder weg. Eine leere Reservierung am Live-Ziel kannten Journal, Anleitung und Handweg nicht. Plan Z16.
- **Was:**
  - **Ordner** (der Normalfall: ein Plugin oder Theme mit Ordner): `rename()` ersetzt nach POSIX nie einen Ordner mit
    Inhalt (`ENOTEMPTY`/`EEXIST`) und keine Datei mit einem Ordner (`ENOTDIR`). Legt ein anderer Prozess zwischen
    `lstat()` und `rename()` etwas an den Platz, scheitert die Umbenennung oder ersetzt höchstens einen leeren Ordner,
    der keine Daten trägt. Das ist die Exklusivität nach Z16 für Ordner. Beleg: die Manpage `rename(2)` dieses
    Systems (`man 2 rename`, macOS 27.2, Fassung «BSD 4.2, June 3, 2021»; «The rename() function conforms to IEEE Std
    1003.1-1988 ("POSIX.1")»): «If new exists, it is first removed. Both old and new must be of the same type»,
    «[ENOTEMPTY] New is a directory and is not empty.», «[ENOTDIR] old is a directory, but new is not a directory.».
    `EEXIST` für einen vollen Zielordner nennt diese Manpage nicht; dass POSIX es neben `ENOTEMPTY` zulässt, ist hier
    nicht nachgelesen. Unter Windows scheitert `rename()` auf einen vorhandenen Ordner ganz: `MoveFileExW` meldet
    einen Fehler, wenn das Ziel ein vorhandener Ordner ist (learn.microsoft.com, «MoveFileExW function», Flag
    `MOVEFILE_REPLACE_EXISTING`: «If lpNewFileName names an existing directory, an error is reported.»; übernommen
    aus der Behebung von D1). Ob PHP unter Windows darüber umbenennt, ist nicht nachgelesen und nicht gemessen.
  - **Einzeldatei** (F6): `rename()` ersetzt eine vorhandene Datei (Manpage oben: «it is first removed»). Zwischen
    `lstat()` und `rename()` bleibt ein Restfenster: Eine Datei, die genau dann an den Platz kommt, wird ersetzt.
    Praktisch ist das ein gleichzeitiges Update derselben Einheit (G-5-9). Benannte Grenze nach dem Vorbild WordPress,
    das ebenso erst prüft und dann schreibt (WordPress 7.1.3 des Testsystems, `~/tmp/ab-it-z8b5/site-a`): `move_dir()`
    (`wp-admin/includes/file.php:2106`, `exists()` `:2113`, dann `move()` `:2122`) und `WP_Filesystem_Direct::copy()`
    (`wp-admin/includes/class-wp-filesystem-direct.php:332`, `exists()` `:333`, dann `copy()` `:337`; ebenso `move()`
    `:364` mit `exists()` `:365` und `rename()` `:375`).
  - Ganz schliessen würde das Fenster nur ein Umbenennen ohne Ersetzen (unter Linux `renameat2()` mit
    `RENAME_NOREPLACE`; unter macOS `renamex_np()` mit `RENAME_EXCL`, Manpage oben: «cause EEXIST to be returned if
    the destination already exists»). PHP bietet keines davon an.
  - Tests: `SyncCodeRunTest::testASwapRenamesOnlyOntoAFreePlaceAndReplacesNothingAnotherProcessPutThere` (ein
    leerer Ordner am Platz der Sicherung, bevor der Tausch nachsieht; ein Ordner mit Datei dort zwischen `lstat()` und
    `rename()`; F35; ein Ordner mit Datei am Ziel vor dem Rückweg). Gegenprobe `tausch/d1c-move-free`.
- **Trifft Normalfall:** nein. Im Normalfall legt kein anderer Prozess etwas an die Plätze, und die Einheit ist ein
  Ordner, für den die Exklusivität aus POSIX gilt.

### G-5-11 Rechte der neuen Fassung wie bei WordPress

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::given_rights()` (`includes/sync/class-sync-code-swap.php:1391`; Rechnung
  `:1366`–`:1367`, Rücklesung `:1378`), aus `swapped()` (`:1210`) nach `plan_of()` und vor der letzten Zeitprüfung
  (`time_left()`), also vor dem Ersatzvermerk; Zeilen ausser der ersten am Stand von Teil G, Abschnitt 3. Vorbild: WordPress 7.1.3 des
  Testsystems, `wp-admin/includes/file.php:2234`–`:2240` in `WP_Filesystem()` (`:2180`): `FS_CHMOD_DIR` gleich
  `fileperms( ABSPATH ) & 0777 | 0755`, `FS_CHMOD_FILE` gleich `fileperms( ABSPATH . 'index.php' ) & 0777 | 0644`, wo
  nicht definiert; `unzip_file()` legt Ordner und Dateien mit diesen Rechten an (`:1780`, `:1834`).
- **Quelle:** Befund A2 der Codex-Runde über D1, Entscheid 2 der Lead (`belege/lead-auftrag-z5r-d1-behebung.md`).
- **Was:**
  - Die Stage von wordpress.org kommt über `unzip_file()` (`class-sync-code-stage.php:122`) schon mit diesen Rechten;
    das Setzen ändert dort nichts. Die Stage eines Pakets bringt die Rechte ihres Bauordners mit (Ordner 0700,
    `AB_MCP_Sync_Code_Stage_Calls::mkdir()`, `class-sync-code-stage.php:233`); erst `given_rights()` gibt ihr die der
    Site.
  - Wo `FS_CHMOD_DIR` oder `FS_CHMOD_FILE` nicht definiert und `fileperms()` nicht lesbar ist, gilt wie bei WordPress
    0755 beziehungsweise 0644 (`false & 0777` ist 0). Eine Konstante, die keine ganze Zahl von 0 bis 07777 ist, lehnt
    der Tausch ab (`code:rights`), WordPress gäbe sie an `chmod()` weiter.
  - Braucht der Webserver eines Hosts andere Rechte, als WordPress setzt, gilt dasselbe für jedes Update über wp-admin.
  - Nicht gebaut (Alternative für Teil G): die Rechte der alten Fassung je gleichem Pfad übernehmen; neue Einträge
    bräuchten dann trotzdem eine Regel.
  - Das Setzen läuft je Eintrag und gehört zur Zeit des Aufrufs vor der letzten Zeitprüfung.
  - **Dauer** (gemessen 17.11.2026, drei Läufe; Apple M3, 24 GiB, Last vor dem Start 4,95; PHP 8.5.10 der
    Kommandozeile, OPcache dort aus: `opcache.enable_cli` Off, jedes `opcache()` «not_active»; Rohwerte und Protokoll
    `~/Entwicklung/wt-ab/z8b-zweig-5-messung/belege/z5r-g3-messung.log`, Auswertung `z5r-g3-auswertung.txt` daneben):
    WooCommerce 11.3.0 auf dem Weg von F56 in der Integrationsumgebung, hier mit gesenkter Versionszeile und aktiv, auf
    Staging unverändert, Stage von wordpress.org (das Paket lokal, sha256 `d9eb1e46…accc6`), mit `accept`. Die Einheit
    hat 6349 Einträge (5452 Dateien, 897 Ordner), davon 3658 PHP-Dateien. Je Lauf 1 / 2 / 3:
    - Bereitstellung (Schritt «bereitstellen», zwei Aufrufe bis bereit; geprüft eine PHP-Datei, die einzige neue oder
      geänderte): 5,553 / 5,608 / 5,491 s.
    - Vorher-Probe (`prepare()` allein, dann `release()`): 3,626 / 3,242 / 3,341 s, davon die Testanfragen 2,715 /
      2,355 / 2,467 s.
    - Tausch (`wp_site_push action=next` des Schritts «tauschen», darin `run()`): 3,856 / 3,805 / 3,661 s; davon der
      Teil `prepare()` 2,157 / 2,236 / 2,101 s (Testanfragen 1,268 / 1,312 / 1,217 s), danach 1,694 / 1,563 / 1,556 s.
      Netto (Tausch − Vorher-Probe) 0,230 / 0,563 / 0,320 s, kleiner als der Teil danach, weil die Testanfragen der
      Vorher-Probe in jedem Lauf länger dauerten als die des Tauschs.
    - Im Teil danach: die Rechte (`given_rights()`, je Eintrag `lstat()`, `chmod()`, `lstat()`, je Ordner `scandir()`)
      0,207 / 0,197 / 0,191 s, darin die 6349 `chmod()` zusammen 0,104 / 0,099 / 0,097 s; der Platz der Sicherung mit
      der Lesung des Ziels (`plan_of()`) 0,394 / 0,411 / 0,397 s; die zwei `rename()` zusammen 0,239 / 0,200 /
      0,189 ms; OPcache je PHP-Datei 0,121 / 0,096 / 0,093 s; `close()` bis zur geschlossenen Marke 0,968 / 0,855 /
      0,870 s.
    - Nicht gemessen: die Rechte an der Stage eines Pakets, OPcache an, ein Host.
- **Trifft Normalfall:** nein für eine Stage von wordpress.org (F56), ja für die Stage eines Pakets; dort ist es gebaut.

### G-5-12 Der Handweg leert OPcache nicht selbst

- **Fundstelle:** `AB_MCP_Protected_Store::guide()` (`includes/class-protected-store.php:2831`): nach jedem Befehl, der
  etwas bewegt, der Satz `$opcache` (`:2858`). Die Befehle eines Punkts sind eine Zeile, mit `&&` verkettet und mit
  `echo OK` am Ende (`$chain`, `:2850`). Zeilen am Stand von Teil G, Abschnitt 2.
- **Quelle:** Befunde A6 und A7 der Codex-Runde über D1, Entscheide 6 und 7 der Lead; Bauzettel F, Abschnitt 8 (P3).
- **Was:** Aus einer Shell lässt sich der OPcache der Prozesse, die die Site bedienen (PHP-FPM, Modul des Webservers),
  nicht leeren; die Kommandozeile von PHP hat einen eigenen. Der Handweg nennt darum das Leeren oder den Neustart von PHP
  beim Hoster als Satz, ohne Befehl. Bis dahin kann bei `opcache.validate_timestamps=0` der Code laufen, den PHP vor dem
  Zurücklegen gelesen hat. Nach einem harten Abbruch nach den Umbenennungen (P3, F58, G-5-17) lief kein
  `invalidate()`: Bis Weg (b), der OPcache je PHP-Datei am Ziel leert (G-5-26), oder bis zum Satz zu OPcache der
  Anleitung kann PHP Code der alten Fassung aus OPcache ausführen.
- **Trifft Normalfall:** nein. Im Normalfall braucht es den Handweg nicht.

### G-5-13 Z24: Eine Aktivierung nach der letzten Prüfung sieht der Tausch nicht

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::as_prepared()` (`includes/sync/class-sync-code-swap.php:1280`), gerufen in
  `swapped()` (`:1226`) nach der letzten Zeitprüfung und unmittelbar vor `rename_marked()` (`:1230`); die frische
  Lesung ist `runs()` (`:471`), der Stand der Vorbereitung `$prepared['runs']` aus `released()` in `under_lock()`
  (`:775`). Der Satz in der Antwort des gelungenen Tauschs: `after_renames()` (gebildet `:1632`, angehängt erst nach
  dem geschriebenen Ende `:1654`). Zeilen ausser der ersten am Stand von Teil G, Abschnitt 2.
- **Quelle:** Plan 15.23, Festlegung zu 1 (Z24 Option C) und Grenze Z24; Vorlage
  `stoppfall-z24/vorlage-z24-thomas.md`, «Was in jedem Fall gilt»; F57; Teil C des Rests, Lesart des Satzes nach dem
  Entscheid der Steuerung vom 16.11. 14:29.
- **Was:**
  - Der Tausch setzt keinen Wartungsmodus (keine Datei `.maintenance`) und hält die Option `active_plugins` nicht.
  - Die letzte Prüfung liegt unmittelbar vor dem ersten Schreiben des Schritts: ob die Einheit aktiv ist, an jedem
    Cache vorbei gelesen und streng mit dem Stand von `prepare()` verglichen. Weicht er ab oder ist er nicht lesbar,
    endet der Tausch ohne Mutation (`code:runs_changed`), der Schritt bleibt `planned`, der nächste Aufruf bereitet
    neu vor; `accept` ersetzt das nicht.
  - Eine gewöhnliche Aktivierung (oder ein Themewechsel), die nach dieser Prüfung beginnt, sieht der Tausch nicht,
    ebenso eine kurz an- und wieder ausgeschaltete zwischen zwei Lesungen. Nach der Prüfung liegen noch Journal
    (`:1444`), Marke mit Anleitung (`:1452`) und Vermerk (`:1464`) vor der ersten Umbenennung (`:1471`); eine
    Aktivierung in diesem Fenster oder danach läuft gegen die alte Fassung, einen leeren Platz oder die neue.
  - Gesehen wird nur die Zeile `active_plugins` (bei einem Theme `stylesheet` und `template`). Eine Aktivierung in
    wp-admin lädt das Plugin und lässt seine Routine laufen, bevor sie die Zeile schreibt (`activate_plugin()`). Auch
    eine Aktivierung, die vor der Prüfung begann, deren Zeile aber erst danach geschrieben wird, sieht der Tausch nicht;
    ihre Routine läuft womöglich schon gegen die alte Fassung, und die Umbenennungen laufen unter ihr durch.
  - Gelesen wird die Aktivierung, nicht der laufende Code: Die Vorschau eines inaktiven Themes (Customizer,
    `start_previewing_theme()`; Site-Editor, `wp_theme_preview`) lässt dessen Code laufen, der Tausch behandelt es als
    nicht aktiv (ohne `accept`). Die zwei Sätze des Tauschs sagen darum «active» (Bauzettel G, V4).
  - `prepare()` ermittelt nur, ob die Einheit aktiv ist (ja, nein), nicht welche Hauptdateien; eine weitere Hauptdatei
    eines schon aktiven Plugins ändert den Wert nicht, ebenso ein Wechsel zwischen Stylesheet und Template desselben
    Themes.
  - Die Grenze gilt für jede Antwort des Tauschs: für den gelungenen Tausch, die Enden nach einem Fehler (`failed`,
    `unclear`, das nicht geschriebene Ende in `ended()`) und die Ablehnungen. Den Satz dazu trägt nur die Antwort des
    gelungenen Tauschs, erst nachdem sein Ende geschrieben ist (nicht das gespeicherte Ergebnis des Schritts); die
    Antworten nach einem Fehler sagen nach Option B nur, was der Aufruf nachgeprüft hat, und eine Ablehnung hat nichts
    getauscht. Der Satz spricht nur von der getauschten Einheit: Die Antwort kennt, ob sie aktiv ist, so, wie die
    letzte Prüfung es las; eine Aktivierung von ihr (bei einem Theme ein Wechsel des Themes), die die Site erst nach
    dieser Prüfung festhält, und eine davor an- und wieder ausgeschaltete sieht sie nicht.
  - Tests: `SyncCodeRunTest::testAPluginActivatedAfterThePreparationIsNotSwappedUntilItIsPreparedAnew` (F57; vier
    Fälle, auch ein aktives Plugin, das nach `prepare()` deaktiviert wird) und
    `testASwapWhoseEndCannotBeWrittenSaysItIsSwappedAndTheNextCallChangesNothing` (D2a 5: der Satz nicht in der
    Ablehnung von `ended()`). Gegenproben `tausch/c-runs-fresh`, `tausch/c-runs-strict` und `tausch/cb-z24-in-result`.
- **Trifft Normalfall:** nein. Im Normalfall aktiviert niemand die Einheit in den Sekunden ihres Tauschs.

### G-5-14 Der Rückweg eines Tauschs: ein Eingang, keine eigene Marke, die Marke über ihre Liste

- **Fundstelle:** Der Platz des Eingangs `AB_MCP_Sync_Revert::admit()` und die Weiche `code()`
  (`includes/sync/class-sync-revert.php:126`, `:149`), belegt in der letzten Zeile von
  `includes/sync/class-sync-code-ops.php` (`:592`); der Rückweg im Tausch `back()`, `restore()`, `restored()`,
  `moved_back()`, `mark_id()` (`includes/sync/class-sync-code-swap.php:2249`, `:2313`, `:2354`, `:2480`, `:2613`); das
  Journal in der Form seiner Zeile `step.swap` (`includes/class-store-inputs.php:985`); die Fortsetzung eines
  unterbrochenen Rückweg-Schritts `begin_same_run()` (`class-sync-revert.php:986`). Zeilen in `class-sync-revert.php` und `class-sync-code-ops.php` am Stand des Abschnitts
  «ein Leser», Commit 2 (Qualitätsdurchsicht vor H).
- **Quelle:** Teil E des Rests, Bauzettel `z5r-e-zettel.md` (Grenzen) mit der Freigabe der Lead (Fragen 1 bis 5, N12)
  und der Kürzung nach `z5r-e1-abweichung.md`.
- **Was:**
  - Der Rückweg eines gelungenen Tauschs schreibt keine eigene Marke. Ein harter Abbruch zwischen seinen zwei
    Umbenennungen lässt das Ziel leer; die neue Fassung liegt dann in der Gruppe `back-<lauf>-<schritt>` der
    Sicherungen des Rückweglaufs, die alte in der Sicherung. Der Rückweg-Schritt wird bei der Fortsetzung `unclear`
    (`begin_same_run()`, deren Satz von «object» spricht), und einen Handweg gibt es nur, solange die Marke des Tauschs
    offen ist (nach einem gelungenen Tausch ist sie zu). Ein harter Abbruch eines Rückweg-Schritts ist nicht getestet
    (F58 bricht nur den Tausch ab).
  - Der Platz des Eingangs ist öffentlich wie jeder Aufruf in PHP: Code im selben Prozess könnte ihn belegen oder
    leeren. Free belegt ihn nur aus der Datei von `AB_MCP_Sync_Code_Ops`; leer lehnen Vorschau, Schritt und
    Fortsetzung eines Laufs mit Code-Schritten ab (`ab_mcp_sync_revert_code`).
  - Die Marke des Tauschs findet der Rückweg über die Liste der Marken (Lauf und Schritt). Ist sie weg (ihr Ordner
    einen Tag nach dem Schliessen) oder kann die Liste nicht gelesen werden, schliesst er keine und belegt allein am
    Ziel; die Marke eines `unclear`-Tauschs bleibt dann offen, und die Antwort sagt nichts über sie.
  - Nach einer gescheiterten Umbenennung sagt die Antwort nur, dass sie scheiterte (Option B), nicht, wo die neue
    Fassung liegt; das Ergebnis des Schritts nennt den Platz, wo er gefüllt blieb (auch wo die Rückkehr der neuen
    Fassung scheitert und das Ziel leer ist).
  - Der Rückweg-Schritt entscheidet den Speicher vor dem Journal `begun`, auch bei leerem Ziel (R12, wie
    `read_deadline()`; Befund 4636576533); ohne Speicher lehnt er mit dessen Ablehnung ab, nichts wird bewegt, und der
    Schritt bleibt `planned`. Die Zeit des Entscheids geht vom Rest des Aufrufs ab; eine zusätzliche Fristprüfung vor
    `begun` gibt es nicht (wie beim belegten Ziel). Läuft die Zeit danach ab, endet der Schritt `unclear`: bei
    belegtem Ziel kann zuerst `at_target()` scheitern (Satz von `code:close_target`), bei leerem Ziel bzw. beim
    Sicherungsnachweis gilt der Satz von `code:close_backup`.
  - Den Platz der neuen Fassung nimmt der Rückweg-Schritt vor dem Journal `begun` (wo das Ziel nicht leer ist);
    verweigert ihn der Speicher, bleibt der Schritt `planned`. Bewegt der Schritt danach nichts (die alte Fassung ist
    schon am Ziel, oder ein Nachweis scheitert), bleibt die Gruppe `back-<lauf>-<schritt>` leer stehen, so lange wie
    die Sicherungen des Rückweglaufs.
  - Die Ablehnung der Uhr auf dem Rückweg (`restored()`, `class-sync-code-swap.php:2365`) trägt den Satz von
    `clock_refusal()` (`:2676`): «the unit is not swapped». Er ist wörtlich wahr (nichts wird getauscht), und der Weg
    (`action=next`) stimmt; er nennt den Rückweg nicht als solchen.
  - Der Schlusssatz eines Rückweglaufs mit Befunden (`AB_MCP_Sync_Engine::closed_note()`,
    `includes/sync/class-sync-engine.php:3236`, Satz `:3261`) spricht für jeden Schritt, der `unclear` oder `failed`
    blieb, von Teilen und Resten («each part left names its value before; remove a rest by hand …»), auch für einen
    Code-Schritt, der weder Teile noch Rest hat; den Weg eines Code-Schritts (seine Antwort, die Anleitung der offenen
    Marke) nennt er nicht (Skeptiker E1, C4; wie der Satz von `begin_same_run()` oben). Von Paaren sagt er nichts mehr:
    ein Schritt, der sein Paar `unclear` liess, sagt es in seiner Antwort, ein `failed`-Schritt lässt es, wie es war
    (Befund G2, Nachtrag der Steuerung 16.11. 23:26).
- **Trifft Normalfall:** nein. Im Normalfall (F59, F1, F2, F6, F47, F55) ist der Eingang belegt, die Marke in der Liste,
  und beide Umbenennungen gelingen in einem Aufruf.

### G-5-15 Wiedereinschalten mit `accept` und Weg (a) für einen Lauf mit Code-Schritten

- **Fundstelle:** `accept` im Schema von `wp_site_revert` (`includes/tools/class-tools-staging.php:481`), durchgereicht
  von `AB_MCP_Sync_Revert::one()` und `code()`, geprüft in `AB_MCP_Sync_Code_Ops::back()`
  (`includes/sync/class-sync-code-ops.php:168`); im Tausch `back()`, `restored()`, `on_again()`, `closed_checked()`
  (`includes/sync/class-sync-code-swap.php:2249`, `:2354`, `:2524`, `:2566`); Weg (a) in
  `AB_MCP_Sync_Run::close_checked_on()` (`includes/sync/class-sync-run.php:1289`). Die Zeile in `class-tools-staging.php` am Stand des Abschnitts
  «ein Leser», Commit 2 (Qualitätsdurchsicht vor H).
- **Quelle:** Teil E des Rests, Abschnitt 2, Kurzzettel `z5r-e2-zettel.md` nach dem Bauzettel `z5r-e-zettel.md`
  (Bausteine 4 und 7, Frage 2 der Lead).
- **Was:**
  - Wieder eingeschaltet werden nur Plugins, deren Hauptdatei beim Beginn des Tauschs lief (Journal `active`, wie die
    Marke sie nennt). Ein Wechsel des Themes durch den Kern (`validate_current_theme()`, wo der Ordner fehlte) wird
    nicht zurückgestellt (G-5-18); das Journal hält für ein Theme kein `active`. Seit Teil F, Abschnitt 2 nennt die
    Antwort des Rückweg-Schritts ein Theme, das dieser Aufruf als nicht aktiv liest (weder Theme der Site noch sein
    Eltern-Theme, Wortlaut wie V4), mit dem Weg (wp-admin), ohne einen Wechsel zu behaupten und auch für ein Theme, das
    nie aktiv war («where it, or a child theme of it, was active before the swap»; Skeptiker Leser, C2: der Weg führt
    zum Theme, das lief); wo das nicht gelesen wird (`runs()` null), sagt sie nichts dazu (Option B).
  - `accept` wirkt nur für einen Schritt, dessen Rückweg geplant wird. Eine Nummer, die kein Schreibschritt des Laufs
    ist, nicht in `steps` steht, schon zurückgenommen wurde, oder `accept` für einen Lauf der Inhalte bleibt ohne
    Wirkung und wird nicht abgelehnt (wie `steps`). Bei der Fortsetzung eines unterbrochenen Rückwegs gilt der Eintrag
    des Rückweg-Schritts; ein neues `accept` wird dort weder genommen noch abgelehnt.
  - Mit `accept` fragt der Rückweg-Schritt den Guard für jede solche Hauptdatei; ob sie aktiv ist, liest der Guard
    selbst. Ohne `accept` und in der Vorschau nennt die Antwort jede, die `active_mains()` nicht als aktiv liest; ist
    die Zeile `active_plugins` nicht lesbar, nennt sie alle («not read as active»).
  - Die Aktivierung läuft im Aufruf des Rückweg-Schritts, mit dem Zeitbudget des Guards ab dem Beginn dieses Aufrufs;
    lehnt er ab (etwa keine Zeit mehr für seine Testanfragen), bleibt das Plugin inaktiv, der Schritt `done` (bei bestätigter eigener Sperrzeile im abschliessenden UPDATE, G-5-30), und die
    Antwort nennt die Ablehnung mit dem Weg. Einen zweiten Versuch über `wp_site_revert` gibt es nicht (ein Schritt geht
    einmal zurück); der Weg ist wp-admin oder `wp_activate_plugin`. Das gilt seit dem einen Leser auch, wo ein Eintrag
    oder Plan nicht liest (G-5-23).
  - Weg (a) schliesst nur, wo am Ziel die neue Fassung und in der Sicherung die alte ganz belegt ist, oder am Ziel die
    alte; sonst nennt die Ablehnung den Rückweg und den Handweg über die Anleitung der Marke nur, wo diese Marke noch
    offen ist (Skeptiker F2+G, C1; nach einem gelungenen Tausch ist sie zu). Die Marke schliesst dabei (bei `swap` mit dem Verwerfen der Datei-Undo-Punkte der Einheit wie Z20a). Die
    Meldung der Seite «Staging» danach sagt weiter «Nothing was written». Konnte die Sperre für Änderungen danach nicht
    zurückgegeben werden, nennt das nur eine Ablehnung, nicht ein gelungenes Schliessen. Ein Journal, das nicht als
    Tausch lesbar ist, lehnt mit dem Satz `journal_unknown` ab, der nur den Handweg nennt (die Teilmenge der Schritte
    nur in der Vorschau, wo `steps` gilt); der Lauf bleibt dann unterbrochen, und kein Weg schliesst ihn, solange das
    Journal nicht lesbar ist. Ein Lauf, dessen Datensatz nicht zurückliest, wird weder geplant noch zurückgelegt noch
    als geprüft geschlossen (`code()` über den einen Leser `AB_MCP_Sync_Run::wrote()`, fail closed; G-5-23).
- **Trifft Normalfall:** nein. Im Normalfall bleibt ein aktives Plugin über Tausch und Rückweg aktiv, und ein
  unterbrochener Tausch geht über Weg (b) zurück.

### G-5-16 Kein Rücktausch: eine fatale neue Fassung bleibt am Ziel

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::rename_marked()` (`includes/sync/class-sync-code-swap.php:1453`): nach den
  zwei Umbenennungen keine Probe der Site; `after_renames()` (`:1640`) leert OPcache, schliesst die Marke und antwortet
  mit Ziel, Sicherung, dem Rückweg des Laufs und den Zeilen von `by_hand()` (Antwort `:1670`–`:1671`, `by_hand()` `:2190`). Die
  Vorschau eines Laufs nennt nur die Probe davor (`AB_MCP_Sync_Push::begin()`, `shown()`,
  `includes/sync/class-sync-push.php:1408`, `:1492`). Vorbild, das zurücklegt: `wp_update_plugin`
  (`includes/lifecycle/class-update-guard.php:111`, wie auf main). Zeilen ausser denen in `class-sync-code-swap.php` am Stand von Teil G, Abschnitt 2.
- **Quelle:** Plan Z8b 15.23, «Benannte Grenze zum Rücktausch» und «Kein Rücktausch» (Entscheid 1 von Thomas,
  `decisions.md` «2026-11-15 18:20»); Bauzettel `belege/z5r-g-zettel.md`, Abschnitt 1.
- **Was:**
  - Der Tausch prüft die Site nach dem Umbenennen nicht und legt bei einem fatalen Fehler der neuen Fassung nicht
    selbst zurück.
  - Antworten MCP oder wp-admin noch, legt der Rückweg des Laufs die alte Fassung zurück (`wp_site_revert`, G-5-14).
    Endet die neue Fassung bei jedem Aufruf fatal, bleibt der Weg von Hand: Die Antwort jedes Tauschs nennt Zielordner,
    Sicherungsordner und die Befehle. Die Marke ist nach einem gelungenen Tausch geschlossen und ihr Ordner einen Tag
    danach weg; ihre Anleitung gilt dann nicht mehr. Daneben hilft der Wiederherstellungsmodus von WordPress; den
    Notweg bringt Z9a (Plan).
- **Trifft Normalfall:** nein. Im Normalfall (F59, Fall 1) ist die neue Fassung gesund; Fall 2 (fatal bei jedem
  Aufruf) prüft den Weg von Hand.

### G-5-17 Harter Abbruch: keine Rettung im Aufruf

- **Fundstelle:** `AB_MCP_Sync_Code_Swap` (`includes/sync/class-sync-code-swap.php`) ruft kein
  `register_shutdown_function` (`git grep -c` ohne Treffer); der Ersatzvermerk in `rename_marked()` (`noted()` `:1521`,
  vor der ersten Umbenennung `:1471`), «not taken back» (`not_swapped()`, `:1920`). Die Sperre für Änderungen
  `AB_MCP_Change_Lock::TIMEOUT` (600 s, `includes/lifecycle/class-change-lock.php:57`) und
  `AB_MCP_Sync_Run::settle()` (`includes/sync/class-sync-run.php:974`). Test
  `SyncCodeRunTest::testASwapAbortedHardAtEachPointLeavesAStateItsWaysBackKnow` (F58). Die Zeilen in `class-sync-code-swap.php` am Stand des Abschnitts
  «ein Leser», Commit 2 (Qualitätsdurchsicht vor H).
- **Quelle:** Plan 15.23, «Keine Shutdown-Rettung»; Bauzettel F, Abschnitt 8 (`belege/z5r-f-zettel.md`), am Bau von
  Teil F, Abschnitt 2 geprüft; Notiz G-2 (D2a).
- **Was:**
  - Endet der Aufruf hart zwischen Journal und Ende (SIGKILL, Ende des Prozesses), bleibt die Marke offen, bis Weg (b)
    oder Weg (a) sie schliesst. Der Handweg schliesst weder Marke noch Schritt noch Paar; ohne Eingang bleiben danach
    Lauf und Marke offen (die Marke hält Sicherung und Stage). Ob der Lauf nach einer Verlängerung weitergeht, ist der
    Prüfpunkt R1.
  - Nach SIGKILL hält die Sperre für Änderungen, bis ihre Zeile `TIMEOUT` alt ist, gerechnet ab dem in der Zeile gespeicherten `S` (mit Kennung übernommen ab `S + 601`); so lange liest `settle()` den
    Schritt als `running`, der Lauf bleibt offen, und Weg (b) und (a) warten (F58 prüft `running` vor dem Altern der
    Zeile).
  - Der Ersatzvermerk bleibt nach einem Abbruch an jedem der drei Punkte geschrieben (P1 vor, P2 zwischen, P3 nach den
    Umbenennungen); F58 prüft, dass er steht, nicht was danach mit ihm geschieht. Ebenso bleibt er ohne Ersatz stehen,
    wo nach ihm eine Umbenennung scheitert, bis zum nächsten Tausch oder Update der Einheit: Die Datei-Undo-Punkte der
    Einheit von vor dem Aufruf werden verweigert wie nach einem Tausch. Die Antwort von `not_swapped()` sagt es; die
    eines `unclear`-Endes zwischen den Umbenennungen nennt den Handweg, nicht den Vermerk.
  - Weg (a) und Handweg sind an P1 und P3 am Stand nach SIGKILL nicht gelaufen; F58 hält fest, dass dieser Stand dem
    der bestehenden Tests gleicht (Marke offen, Vermerk geschrieben, Journal `begun`), ausser der Sperre.
- **Trifft Normalfall:** nein. Im Normalfall endet der Aufruf des Tauschs nicht hart.

### G-5-18 Einheit bei offenem Tausch von WordPress abgeschaltet (Theme gewechselt, Plugin deaktiviert)

- **Fundstelle:**
  - Theme: Kern (WordPress 7.1.3): `validate_current_theme()` (`wp-includes/theme.php:898`, Filter `:906`,
    `switch_theme( WP_DEFAULT_THEME )` `:927`), gerufen aus `wp-admin/themes.php:264` und dem Customizer
    (`wp-includes/class-wp-customize-manager.php:668`); `includes/` hält keinen Filter darauf. Der Satz des Rückwegs in
    `AB_MCP_Sync_Code_Swap::restored()` (`includes/sync/class-sync-code-swap.php:2354`, Satz `:2421`–`:2423`).
  - Plugin: Kern: `wp-admin/plugins.php:639` ruft `validate_active_plugins()` (`wp-admin/includes/plugin.php:1075`),
    das ein Plugin ohne Datei still deaktiviert (`deactivate_plugins( $plugin, true )`, `:1099`). Die Anleitung der
    Marke sagt es und nennt den Weg von Hand (Plugins → Activate; `AB_MCP_Protected_Store::guide()`,
    `includes/class-protected-store.php:2981`–`:2982`; seit Skeptiker F2+G, C5 ohne Weg (a), der nichts einschaltet);
    Wiedereinschalten auf dem Rückweg mit `accept` (G-5-15).
- **Quelle:** Theme: Plan 15.23, «Kein Tauschvorbehalt» (E6); Bauzettel F, Abschnitt 8; Notiz G-24 (Teil E,
  Abschnitt 2). Plugin: Plan 15.23, «Kein Vergleich am Ende»; Plan E6 (Entscheid 2 von Thomas, 11.11.).
- **Was:**
  - **Theme, kein Vorbehalt:** Fehlt bei offenem Tausch der Ordner des aktiven Themes (zwischen den Umbenennungen, nach
    einem Abbruch an P2), wechselt WordPress beim nächsten Aufruf von «Design → Themes» oder des Customizers auf das
    Standard-Theme; der Tausch hält das nicht auf. Der Rückweg stellt den Wechsel nicht zurück (das Journal hält für
    ein Theme kein `active`, G-5-15); seine Antwort nennt ein Theme, das der Aufruf als nicht laufend liest, mit dem
    Weg in wp-admin, ohne einen Wechsel zu behaupten.
  - **Plugin, kein Aktivierungsvergleich am Ende:** Deaktiviert WordPress ein Plugin bei offenem Tausch oder danach,
    meldet der Tausch es nicht; er vergleicht am Ende keine Aktivierung. Die Prüfung des Laufs liest seit Teil H (G3
    von GitHub Codex auf #155) jede getauschte Einheit ganz und vergleicht ihren Hash mit der neuen Fassung des
    Journals (`AB_MCP_Sync_Code_Ops::finding()`); ob sie aktiv ist, prüft sie nicht. Die Deaktivierungshaken des
    Plugins laufen dabei nicht. Der nächste
    Bericht zeigt die Aktivierung als «live geändert». Eingeschaltet wird von Hand (wp-admin, `wp_activate_plugin`)
    oder, wo der Tausch zurückgeht, über den Rückweg mit `accept`. Die Grenze «Rennen nach dem Vergleich» aus E6
    entfällt mit dem Vergleich.
- **Trifft Normalfall:** nein. Im Normalfall liegen beide Umbenennungen im selben Aufruf, ohne Aufruf von wp-admin
  dazwischen (Theme), und zwischen den zwei Umbenennungen öffnet niemand «Plugins» (Plugin).

### G-5-19 Plugin bei offenem Tausch oder danach deaktiviert: kein Aktivierungsvergleich am Ende — in G-5-18

- **Grund:** Mit G-5-18 zusammengelegt (Qualitätsdurchsicht vor Teil H, `belege/z5r-q-liste.md` Nr. 20): Fundstelle,
  Quelle, Fall und Normalfall des Plugins stehen dort je unter «Plugin». Die Nummer bleibt, ohne Umnummerierung.

### G-5-20 Daten im Ordner eines Plugins

- **Fundstelle:** (a) `AB_MCP_Sync_Decision::unit_way()` (`includes/sync/class-sync-decision.php:1458`, Sperre
  `code:live_changed` `:1462`), `includes/sync/class-sync-env.php:473`, im Tausch
  `includes/sync/class-sync-code-swap.php:977`, `:1293`; (b) der Satz der Vorschau
  `includes/sync/class-sync-code-plan.php:433`. Zeilen ausser `class-sync-code-swap.php:977` am Stand von Teil G, Abschnitt 2.
- **Quelle:** Plan E1 (Entscheid 1 von Thomas, 11.11., «wie WP-Update»; Grenze A1).
- **Was:**
  - (a) Ein Plugin, das laufend in seinen eigenen Ordner schreibt (Logs, Caches, eigene Sicherungen), ist live nach
    jedem Schreiben wieder «live geändert». Ist es auch auf Staging geändert, ist es vom Tausch ausgeschlossen
    (`code:live_changed`, ohne Wahl «Staging gewinnt»); es bleibt das Update von Hand in wp-admin, das die Antwort
    nennt.
  - (b) Dateien, die im Ausgangsstand im Ordner lagen und die die neue Fassung nicht hat, liegen nach dem Tausch nur
    noch in der Sicherung, wie nach einem Update in wp-admin, und kommen über den Rückweg zurück, solange die
    Sicherung aufbewahrt wird; die Vorschau sagt es je Pfad.
- **Trifft Normalfall:** nein. Wie viele Plugins laufend in ihren Ordner schreiben, ist nicht gezählt (Plan 5.5).

### G-5-21 Rechte des Kontos: erst im Schritt des Tauschs, kein Weg über ein anderes Konto

- **Fundstelle:** `AB_MCP_Sync_Code_Kind::rights()` (`includes/sync/class-sync-code-kind.php:182`, angehängter Satz
  `:188`), gefragt im Tausch `run()` und `restore()` (`includes/sync/class-sync-code-swap.php:1201`, `:2318`), nicht
  beim Planen. Zeilen in `class-sync-code-kind.php` am Stand von Teil G, Abschnitt 2.
- **Quelle:** Notiz G-16 (D3b-2b, gestrichen nach dem vierten Befund) und G-7 (D3a).
- **Was:**
  - Jede Ablehnung von `rights()` endet mit dem einen Satz zum Lauf (abbrechen mit dem eigenen Konto, neu planen ohne
    den Eintrag, wo er abgelehnt bleibt). Dass ein Konto mit dem Recht die Einheit übernehmen darf, sagt keine
    Antwort; der Satz dazu ist gestrichen, weil er unter `DISALLOW_FILE_EDIT` in die nächste Ablehnung führte.
  - Ein Konto ohne das Recht bekommt Plan und Lauf; erst der Schritt des Tauschs lehnt ab, je Aufruf, und ändert
    nichts. `DISALLOW_FILE_EDIT` als Konstante ist nicht getestet, nur seine Wirkung über `map_meta_cap`.
- **Trifft Normalfall:** nein. Im Normalfall hat das Konto der Verbindung die Rechte eines Administrators.

### G-5-22 Reichweite der Wächter

- **Fundstelle:** Kopf von `tests/StoreRemoverGuardTest.php` (`:32`–`:56`), `walk()` (`:111`, `nikic/php-parser`),
  `callers()` (`:267`), `naming()` (`:286`), `testNoShippedFileNamesARemoverAsAValue()` (`:351`), die Wächter von
  `root()` (`:387`), `$building` (`:409`), `remove()` (`:443`), `uninstall()` (`:477`), `opens()` (`:489`);
  `tests/SyncSaidScanTest.php` `UNSEEN` (`:113`, `:114`). Zeilen am Stand der Behebung nach dem Skeptiker Leser.
- **Quelle:** Notiz G-20 (D3b-2c, Skeptiker C) und G-14 (D3b-1); Bauzettel G, V1 bis V3, gebaut in Teil G,
  Abschnitt 1 (echter Parser, Entscheid der Steuerung 16.11. 18:31).
- **Was:**
  - Gesehen wird jeder Aufruf, dessen Name als Name im Code steht (eine Funktion, ein Name nach `->`, `?->`, `::` oder
    `new`), aufgelöst wie PHP auflöst: jede Schreibweise und Gross/klein, Import und Namensraum, `self`, `static` und
    `parent` (im Trait bleiben sie wie geschrieben), `function &name`.
  - Nicht gesehen wird ein Name, der erst zur Laufzeit ein Wert ist: eine Variable (`$f( … )`, `$obj->$m( … )`), ein
    String (`'rename'( … )`), ein weitergereichter Callback (`call_user_func( 'rename', … )`), ein zusammengesetzter
    Name (`'un' . 'link'`). Dass keine ausgelieferte Datei `unlink`, `rmdir`, `rename`, `mkdir` oder `wp_delete_file`
    als String hält, prüft `testNoShippedFileNamesARemoverAsAValue()`; ein zusammengesetzter bleibt ungesehen. Im
    Tausch ist ein Name nur bei der Uhr (`call_user_func( self::$clock )`) und den eigenen Closures in
    `given_rights()` ein Wert.
  - Ebenso eine Klasse als Wert: Ein statischer Aufruf über eine Klasse in einer Variablen (`$c::delete_path( … )`) zählt
    nicht als Aufruf des Speichers (die Klasse steht dann als Quelltext in `of` und fällt durch jeden Filter, siehe
    unten); `new $c` und ein Methodenname als Wert (`X::$m( … )`) kommen gar nicht in die Aufrufe (`:154`, `:169`).
    Gezählt am Kopf `8a7d710` (Lead, 17.11.2026, ohne Commit, mit `nikic/php-parser` über die 195 Dateien von
    `shipped()`): 84 statische Aufrufe und 3 `new` mit der Klasse als Wert, 1 statischer Aufruf mit dem Methodennamen
    als Wert, 0 statische Eigenschaften über eine Klasse als Wert. Keiner ruft den Speicher: Die Klassen kommen aus
    `AB_MCP_Sync_Engine::WRITERS`, aus `AB_MCP_Sync_Db_Kinds`, aus den Formen von `AB_MCP_Shape` (nur Klassen mit
    `decode()` und `encode()`, die der Speicher nicht hat), aus `object_kinds()` von Undo, aus den Unterklassen von
    `AB_MCP_Builder_Writer`; der Methodenname ist `find_live` oder `find_staging` von `AB_MCP_Sync_Pairs`.
  - Kein Wächter dieses Tests sucht im Text einer Datei (Skeptiker F2+G, B1; Skeptiker Leser, B1: der Text
    `::delete_path(` übersah `::delete_path (`; Codex H1, F8: `opens()` las die Meta als Text). Alle lesen über
    `walk()`: die Aufrufe (`callers()`; `opens()` mit dem Bereich und den String-Schlüsseln der obersten Ebene der
    Meta, die dafür ein Array-Literal sein muss: eine Meta in einer Variablen oder aus einem Aufruf gilt als ohne
    Schlüssel, und die Prüfung, dass ein Schreiber von `backups` oder `stage` den Lauf gibt, wird rot; auch
    `delete_path()`, `temp_file()` und `remove()` mit einem Bereich als Variable), die Namen und die Werte der Strings
    einer Datei (`naming()`: die Naht `AB_MCP_Protected_Store_Calls`, der Ordner `ab-mcp-store`) und das Schreiben
    einer statischen Eigenschaft (die Marke `$building`). Ungesehen bleiben, wie oben, ein Name als Wert zur Laufzeit,
    ein zusammengesetzter String und eine Marke über eine Referenz. Der Aufruf über die Naht des Vorschlags
    (`->open(`, `->remove(`) zählt nur in dessen Datei. `named_by_swap()`
    (`includes/class-protected-store.php:3001`) gibt dem Tausch den Ordner der Marken, einen Pfad in der Ablage, und
    zählt nicht als `root()`. Zwei Stellen des Tauschs stehen mit Begründung in `UNSEEN` des Scans der Sätze.
  - Vier Felder von `walk()` halten den Quelltext eines einzelnen Knotens, wie er geschrieben steht (`text()`, `:236`;
    Codex nach der Behebung, Q2): `args`, das erste Argument eines Aufrufs (`:179`); `key` und `value` einer Zuweisung
    an eine statische Eigenschaft (`:189`, `:198`); `of`, die Klasse eines statischen Aufrufs oder einer statischen
    Eigenschaft, wo sie ein Wert ist (`class_of()`, `:217`, gerufen an `:153` und `:195`). `args`, `key` und `value`
    werden wörtlich mit festen Listen verglichen (`:401`, `:417`, `:463`, `:465`, `:528`; der Filter `:521`–`:523`
    liest den Bereich ohne Anführungszeichen, `:528` fängt jede andere Schreibweise): Eine andere Schreibweise gleicher
    Bedeutung macht rot (etwa `TRUE` statt `true` an `:417`), durch kommt nichts. `of` wird als Filter mit
    `strcasecmp` gelesen (`:258`, `:396`, `:413`, `:455`, `:472`, `:493`) und nur im Test der Schreibweisen über die
    Fixtures (`:325`) wörtlich mit einer festen Liste: Eine Klasse als Wert fällt durch jeden Filter, der Aufruf bleibt
    ungesehen (Grenze oben).
  - Sechs weitere Token-Scanner vergleichen Klassennamen wörtlich (`tests/SourceScan.php`, `SyncSafeCallsTest.php`,
    `WellKnownGuardTest.php`, `integration/support/class-test-seam-guard.php`, `support/class-said-scan.php`,
    `AnswerWayTest.php`); sie folgen nach H.
- **Trifft Normalfall:** nein. Die Wächter sind Tests; ein Aufruf, den sie nicht sehen, ändert an der Site nichts,
  solange der Code ihn nicht schreibt.

### G-5-23 Ungelesenes auf dem Rückweg: was nach dem einen Leser bleibt

- **Fundstelle:** der eine Leser `AB_MCP_Sync_Run::wrote()` (`includes/sync/class-sync-run.php:336`) mit
  `reverts_of()` (`:245`, nur Läufe mit grösserer Nummer), `close_checked_on()` (`:1289`) und `pair_of_revert_step()`
  (`:1379`); `AB_MCP_Sync_Revert::code()`, `way_back()` («a step goes back once» `:564`, `:566`) und `continuation()`
  (`includes/sync/class-sync-revert.php:149`, `:474`, `:778`); `AB_MCP_Sync_Engine::revert_boundary()`
  (`includes/sync/class-sync-engine.php:2966`). Ausserhalb des Lesers: die Seite «Staging»
  `AB_MCP_Transfer::way_back_open()`, `back_of()`, `pairs_back()` (`includes/class-transfer.php:565`, `:761`, `:789`;
  `reverts_of()` `:571`, `:792`; `plan_for_person()` `:736`); `AB_MCP_Sync_Engine::close_revert()` und `closed_note()`
  (`:3196`, `:3236`); `AB_MCP_Sync_Run::decode_step()` (`:1445`) mit `AB_MCP_Sync_Engine::pick()` (`:583`). Zeilen
  ausser denen von `AB_MCP_Sync_Run` am Stand des Abschnitts «ein Leser», Commit 2 (Qualitätsdurchsicht vor H).
- **Quelle:** Skeptiker E1b, B1 (`belege/skeptiker-e1b.md`, dritter Befund der Klasse «Ungelesenes wird
  durchgelassen»); Bauzettel des Lesers `belege/z5r-leser-zettel.md` (Stellen S1 bis S13, Abschnitt 9) mit der Freigabe
  der Steuerung vom 16.11. 21:43 (F2 B, F4 B, Frage 5 A).
- **Was:** Seit dem einen Leser liest kein Rückweg einen Datensatz, der nicht zurückliest, als leer, als nicht
  zurückgenommen oder als Lauf der Inhalte; er lehnt ab (Planen, Fortsetzen, Weg (a)), oder ein Rückweg-Schritt der
  Inhalte endet `failed` mit dem Satz des Lesers, nichts zurückgelegt, und der Lauf geht weiter. Ein Schritt geht damit
  einmal zurück, auch wo der Eintrag eines Rückweg-Schritts nicht liest. Es bleibt:
  - S2 (mit F4 B): Ein Rückweglauf, dessen Datensatz nicht zurückliest, sperrt den Rückweg jedes älteren Laufs der Site
    (welchen Lauf er zurücknimmt, ist dann nicht bekannt), bis der Host den Datensatz prüft; den Rückweg eines jüngeren
    Laufs sperrt er nicht.
  - S5 mit S7: Ein unterbrochener Rückweg, dessen offener Schritt nicht zurückliest, wird nicht fortgesetzt. Weg (a)
    liest nur begonnene Schritte: liest einer nicht, lehnt er ab, und der Lauf bleibt `interrupted`, bis der Host den
    Datensatz prüft (beim Code seit dem Rest von B4 ebenso). Liest nur ein geplanter nicht, schliesst Weg (a) den Lauf;
    der Schritt bleibt `planned` im geschlossenen Lauf, und der Rückweg des Laufs, der schrieb, lehnt danach an S3 ab
    (Skeptiker Leser, C3).
  - Folge von C3 für Inhalte: Liest ein Feld des Laufs, der schrieb, nicht zurück, das der Rückweg der Inhalte nicht
    braucht (sein `budget`), lehnt der Leser trotzdem ab (Planen, Schritt, Fortsetzen, Weg (a)); der Schritt bleibt
    `planned`, ein unterbrochener Rückweg offen wie bei S5.
  - Ausserhalb des Lesers bleibt es nach Frage 5 (A) beim heutigen Verhalten:
    - S11: Die Seite «Staging» überspringt einen solchen Schritt und liest einen Fehler von `reverts_of()` als leer.
      Sie zeigt nur an; der Rückweg selbst geht über `plan_for_person()` und `way_back()` und lehnt dort ab, was die
      Seite unter `no_back` zeigt.
    - S12: Ein `result` eines Rückweg-Schritts, das nicht zurückliest, zählt als ohne Rest; `close_revert()` kann den
      Lauf dann `closed_reverted` statt `closed_findings` schliessen, und `closed_note()` zählt den Schritt nicht.
    - S13: `decode_step()` liest ein `depends`, das nicht zurückliest, als keine Abhängigkeit, für jeden Lauf;
      Rückweg-Schritte haben `depends` leer.
  - Ein Fehler der Datenbank beim Lesen des genannten Schritts in `revert_boundary()` ist die Antwort, der Schritt
    bleibt `planned`; nicht getestet (keine Naht für ein scheiterndes `step()` im Integrationslauf).
- **Trifft Normalfall:** nein. Ein Eintrag, ein Plan, ein Ergebnis oder `depends`, das nicht zurückliest, ist ein
  beschädigter Datensatz.

### G-5-24 Sperre für Änderungen nach Ablauf übernommen: Weiterschreiben und Freigabe der fremden Zeile

- **Fundstelle:** `AB_MCP_Change_Lock` (`includes/lifecycle/class-change-lock.php`): `TIMEOUT` (`:54`), `take()` (`:82`),
  `release()` (`:131`), `touch()` (`:199`), `keep()` (`:233`), `owns()` (`:280`), `proof()` (`:297`), `create()` (`:316`),
  `claim()` (`:375`), `cached()` (`:535`). `AB_MCP_Sync_Code_Swap_Calls` (`includes/sync/class-sync-code-swap.php`):
  `keep_lock()` (`:163`), `lock_row()` (`:173`), `journal()` (`:306`). `AB_MCP_Sync_Code_Swap` (dieselbe Datei):
  `lock_held()` (`:553`), gefragt nur in `checked()` (`if ( ! self::lock_held( $row ) )` (`:784`)); `keep_lock()` (`:1473`)
  vor dem Journal des Tauschs und `keep_lock()` (`:2341`) vor dem des Rückwegs; `after_renames()` ruft `rebased()` (`:1656`)
  nach der zweiten Lesung `proved_now()` (`:1652`); `proved_now()` (`:1909`), `rebased()` (`:1927`), `ended()` (`:2102`).
  `AB_MCP_Sync_Run` (`includes/sync/class-sync-run.php`): `set_state()` (`:637`), `update_step()` (`:771`), `own_clause()`
  (`:877`), `lock_lost()` (`:894`), `close_checked_on()` (`:1284`). Die Fundstellen dieses Absatzes, der Folge 2,
  des Schlusses des Restfensters, der Absätze «Nach dem Posten» und «Posten» sowie die Engine-Fundstellen unter «Ab wann
  die 600 s laufen» gelten am Stand vor K1a. Die übrigen historischen Zeilenangaben unter «Was» beziehen
  sich auf die Behebung A1 (Teil H), vor dem Posten.

  Die Absätze zur damaligen Frist und zur Übernahme über Core beschreiben den Stand vor dem Posten. Den heutigen Erwerb
  und die heutige Auffrischung beschreibt «Nach dem Posten».
- **Quelle:** Fable-Prüfstelle «Lösch-, Überschreib- und Freigabestellen» vor dem Merge von Teil H, B1
  (`belege/fable-pruefstelle-ergebnis.md`); Entscheid der Steuerung vom 17.11. nach 21:02: jetzt als Grenze, mit dem
  Code als Posten vor dem ersten Release, das den Tausch enthält (unten). Codex-Runde auf `004988a` (Astra,
  `belege/codex-free-z5r-h-b1-ausgabe.txt`): A1 (P1, Fall (iii): ein `done` auf einem Beweis, den das Ziel nicht mehr
  hält) und B1 bis B6, hier eingearbeitet; Behebungszettel A1, Fassung 3 (`belege/z5r-a1-behebung-zettel.md`), mit
  den Entscheiden der Steuerung nach 21:29 (Weg (ii) an allen Stellen) und nach 21:32 (die Frist). Codex-Runde auf
  `aa7c8ba` (Astra, `belege/codex-free-z5r-h-a1-antwort.txt`) und Behebungsauftrag der Lead vom 18.11.
  (`belege/lead-auftrag-b1-b6-fable.md`): B1 bis B3 und B6 hier eingearbeitet, B5 in `unclear()`; das Restfenster
  (A1 dieser Runde) gehört nach dem Entscheid von Thomas vom 18.11.2026 («Option 1») zum Posten, der es für Zustände
  und Sätze mit Fassung geschlossen hat (unten). Der Posten nach dem Entscheid der Steuerung vom 17.11. (unten,
  «Posten»); der Stand nach dem Posten nach dem Abschluss von Teil 5 der Sperre.
- **Was:**
  - **Ab wann die 600 s laufen.**
    - Die Sperrzeile trägt die Zeit, zu der sie geschrieben wurde: beim ersten `take()` des Aufrufs über `create()`,
      danach bei jedem `touch()`, frühestens alle 60 s.
    - Der Tausch ruft `touch()` nicht (`git grep -c "Change_Lock::touch" -- includes/sync/class-sync-code-swap.php`:
      0). Die drei Aufrufe in der Engine liegen in anderen Pfaden: `includes/sync/class-sync-engine.php:1335` in
      `boundary()`, `:1787` in `write_parts()`, `:2528` in `put_back()`, alle für Schritte des Inhalts. Ein Schritt des
      Codes geht in `run_write()` an `:1109`–`:1110` über den Platz des Codes (`call_user_func( array( self::$code,
      'run' ), … )`) an `AB_MCP_Sync_Code_Ops::run()` und kehrt von dort zurück; keiner der drei frischt die Zeile
      während oder nach einem Schritt des Tauschs auf.
    - Der Tausch nimmt die Sperre in einem Lauf verschachtelt (`take()` `:77`–`:79`). Die Zeile stammt dann vom äusseren
      `take()` in `under_lock()` (Run `:831`), am Anfang des Aufrufs, oder vom letzten `touch()` davor im selben Aufruf.
    - Die 600 s laufen also nicht je Dateiaufruf, sondern über den ganzen Aufruf, bis zur Freigabe.
  - **Schleifen über Dateien zwischen `take()` und `release()`, aus dem Code.** Die Frist des Aufrufs (`until()`)
    wird zwischen den Schritten gefragt. Ein einzelner Aufruf an das Dateisystem ist durch sie nicht unterbrechbar (ein
    `rename()`, ein `chmod()`, das Lesen eines Blocks einer Datei, ein `scandir()`, ein `opcache_invalidate()`).
    - `given_rights()` (`:1362`–`:1395`): Rechte über die ganze Stufe; die Frist wird je Eintrag gefragt (`:1377`–`:1378`).
    - `at_target()` und `in_backup()`: Der Beweis am Ziel und in der Sicherung liest den ganzen Baum, Datei für Datei
      und jede Datei blockweise (`class-sync-file-manifest.php:558`–`:586`). Die Frist geben die beiden verschieden
      weiter:
      - `at_target()` gibt `AB_MCP_Sync_File_Manifest::unit()` eine Zahl, `min( until, jetzt + UNIT_BUDGET )`
        (`:1830`), ohne Frist eines Aufrufers. `unit()` fragt sie über `due()` vor jedem Eintrag eines Ordners, vor dem
        Öffnen einer Datei, nach jedem Block, der nicht der letzte ist, in `still()` und vor der Ausgabe des Hashes
        (`class-sync-file-manifest.php:693`–`:724`).
      - `in_backup()` gibt `AB_MCP_Protected_Store::tree()` eine Frist `AB_MCP_Sync_Deadline::at( until )` (`:1857`),
        die die Ablage an ihren eigenen Toren fragt.
    - `invalidated()` mit `php_paths()` (`:1680`–`:1702`, `:1717`–`:1750`): Die Frist wird einmal je Ordner gefragt
      (`:1729`–`:1731`), nicht je Eintrag. Die Schleife, die den Cache je Datei leert (`:1694`–`:1700`), fragt sie
      nicht.
    - `discard_files` (`:1808` → `AB_MCP_Undo::discard_files_of()`, `includes/undo/class-undo.php:1279`, Schleife
      `:1291`): Die Schleife über den Index der Rückgängig-Punkte fragt die Frist nicht.
  - **Folgen, wenn ein Aufruf die 600 s überschreitet.** Das geschieht, wenn eine der Schleifen oder ein einzelner
    Aufruf darin die Zeit über den Rest des Aufrufs hinaus braucht.
    1. **Übernahme.** Ein anderer Aufruf (ein zweiter Tausch, ein Schritt eines Laufs, eine Aktivierung, ein Update)
       findet die Zeile älter als 600 s und übernimmt sie: `create()` über `WP_Upgrader::create_lock()` mit `TIMEOUT`
       (`:172`), ein Update über `take_for_update()` (`:101`, `includes/lifecycle/class-update-guard.php:153`).
    2. **Weiterschreiben ohne Sperre (bis zum Posten).** Der erste Aufruf lief weiter und schrieb ohne Sperre;
       `lock_held()` prüfte nur, dass eine Zeile da ist, die sich als Zeit liest. Nach dem Posten fragt `lock_held()`
       (`includes/sync/class-sync-code-swap.php:553`) über `owns()` die eigene Zeile, in `checked()` vor dem Tausch
       (`if ( ! self::lock_held( $row ) )` (`:784`)), und `keep_lock()` (`:163`) schreibt sie vor dem Journal neu, geprüft
       im UPDATE unter dem eigenen Paar und nach 0 Zeilen an der gelesenen Zeile (Z3); weist `keep_lock()` das Auffrischen ab, beginnt
       kein Journal, und nichts wird umbenannt. Zwischen bestätigtem Auffrischen und `begun` bleibt ein Fenster ohne Eigentumswunsch, das diese Prüfung nicht schliesst. Ein Zustand mit Wunsch
       wird danach nur mit der eigenen Zeile geschrieben (unten, «Nach dem Posten»). Umbenennen, Rechte, Schliessen der
       Marke und `discard_files` fragen die Sperre weiter nicht.
    3. **Freigabe der fremden Zeile am Ende (bis zum Posten).** Die äusserste Freigabe löschte die Zeile über
       `WP_Upgrader::release_lock()`, ohne ihren Wert anzusehen, also auch die des Übernehmers. Nach dem Posten löscht
       `release()` (`includes/lifecycle/class-change-lock.php:141`) über `drop()` (`:183`) nur die eigene Zeile: unter dem
       eigenen Paar (Z4) und, wo das nicht bestätigt ist und die Lesung die eigene Zeile zeigt, ein zweites Mal unter dem gelesenen eigenen Paar; die Zeile eines anderen bleibt.
  - **Was dann noch schützt:**
    - Vor jedem Umbenennen steht ein gespeichertes `begun`. Das Schreiben des Schritts ist bedingt auf seinen Zustand
      (Run `:780`–`:789`, `AND state = …`); von zwei Aufrufen kann nur einer denselben Schritt von `planned` auf `begun`
      setzen. Zurückgelesen wird nur vorwärts: `begun()` liest den Schritt nach dem Schreiben und vergleicht sein
      Journal (`:1544`–`:1547`). Der Rückweg schreibt `begun` bedingt (`:2268`) und prüft nur die Antwort des Schreibens;
      `journal()` (`:294`–`:296`) gibt an `AB_MCP_Sync_Run::update_step()` weiter, ohne Rücklesung.
    - Ersetzt wird am Ziel nur, wo `lstat()` nichts findet (`:1509`); das Zeitfenster dazwischen nennt G-5-10.
    - Der Tausch löscht keine Sicherung; `discard_files` trifft nur Schnappschüsse der Datei-Werkzeuge und läuft erst
      nach dem Beweis und dem Schliessen der Marke (`:1787`–`:1808`).
    - **Beweis neu gelesen vor jedem Zustand mit einer Aussage über das Ziel (A1).** Die Invariante der Steuerung: «Ein
      Zustand, dessen Ergebnis sagt, welche Fassung am Ziel liegt, wird nur auf einem Beweis nach dem letzten
      Dateiaufruf geschrieben.» Der Beweis von `close()` steht vor `close_mark()` und `discard_files()`. Danach liest
      `proved_now()` (`:1883`) denselben Beweis neu (`at_target()`, für die neue Fassung dazu `in_backup()`), an vier
      Stellen:
      1. vorwärts in `after_renames()` vor `rebased()` (`:1622`), erst danach `done` (`:1642`); bei Abweichung
         `unclear` mit dem Satz des Beweises und den Befehlen von Hand (`unclear()` mit `$whole`), geschrieben nur unter der eigenen Zeile; ist die Zeile nicht die eigene, bleibt der Schritt `begun`, und die Antwort ist die des Laufs mit den Befehlen ohne ihre erste Zeile;
      2. in `not_swapped()` vor `failed` mit «… the old version is at its place» (`:1970`, `:1974`); bei Abweichung
         `unclear` mit der kurzen Antwort;
      3. auf dem Rückweg in `restored()` nach `on_again()`, das Plugins aktiviert und damit ihren Code ausführt, und vor
         `ended()` (`:2303`, `:2322`), nur ohne Fehler davor; bei Abweichung `unclear` über den Fehlerweg des Rückwegs;
      4. in Weg (a), `closed_checked()`, nach `release()` und vor `return true` (`:2468`, `:2471`), mit der Fassung des
         `close()`, das gelang, auch bei `ab_mcp_store_no_mark`; bei Abweichung die Ablehnung `code:checked`, und der
         Lauf bleibt unterbrochen.

      Die Ablehnung von `proved_now()` hat den Code `code:proof_again`, nie `code:close_target`, auf den Weg (a) zu
      `kept` ausweicht (`:2457`). Die eigenen Rahmensätze von `unclear()` (`:2018`) sagen keine Fassung am Ziel und
      brauchen keine zweite Lesung. Den Satz seines Aufrufers gibt `unclear()` unverändert weiter; `after_renames()`
      übergibt nach einem Fehler von `rebased()` «The new version is at the target and the mark of the swap is closed,
      …» (`:1629`). Dieser Satz steht nach der zweiten Lesung (`:1622`) und fällt in das Restfenster unten.
      Weg (a) und Weg (b) kennen `unclear`: Der Rückweg nimmt einen Tausch-Schritt `begun`, `unclear` oder `done`
      (`class-sync-code-ops.php:168`); Weg (a) setzt `begun` auf `unclear` (Run `:1203`) und listet `unclear` (Run
      `:1440`). Tests: `SyncCodeRunTest::testASwapWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotDone` (der Schritt bleibt dort `begun`),
      `::testASwapNotMadeWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotFailed`,
      `::testAWayBackWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofIsNotDone` und
      `::testWayAWhoseTargetIsReplacedUnderATakenOverLockAfterItsProofClosesNoRun`, je mit Weg (a) und Weg (b) danach;
      Gegenproben `tausch/a1-vorwaerts`, `tausch/a1-nicht-getauscht`, `tausch/a1-rueckweg`, `tausch/a1-weg-a`.
    - **Die Frist der zweiten Lesung.** Die Frist des Aufrufs ist `until()` (`:1135`) = jetzt + `budget`, mit
      `budget = max( 1, min( WORK_MAX, intdiv( limit, 2 ) ) )` in ganzen Sekunden, ohne Limit `WORK_MAX`, und
      `WORK_MAX` = 50 s (`includes/sync/class-sync-resources.php:62`, `budget()` `:173`–`:179`). Das Limit hebt der
      Aufruf, wo der Host es erlaubt, auf `WANTED_TIME` = 120 s (`:59`), sonst gilt das Limit des Hosts.
      `at_target()` liest höchstens bis `min( until, jetzt + UNIT_BUDGET )` mit `UNIT_BUDGET` = 45 s
      (`includes/sync/class-sync-env.php:256`). Gemessen ist eine Lesung bei
      WooCommerce 11.3.0 mit 5452 Dateien: 0,156–0,166 s (G-3-8, `:141`–`:143` dieser Datei); die zweite Lesung kostet
      je festgeschriebenem Beweis eine solche Lesung mehr. Reicht die Frist nicht für die zweite Lesung, hängt das
      Ende davon ab, in welchem Teil des Beweises sie abläuft und auf welchem Weg (`proved_now()`, `:1884`–`:1888`):
      1. Sie läuft in `at_target()` ab (vorwärts, in `not_swapped()` oder auf dem Rückweg): Der Schritt endet
         `unclear`, mit dem Satz von `at_target()`. Tests: vorwärts
         `SyncCodeRunTest::testASwapWhoseTimeRunsOutInTheSecondReadingOfItsProofIsUnclearWithItsSentence`; in
         `not_swapped()` ohne Marke
         `::testASwapWithoutAMarkWhoseTimeRunsOutInTheSecondReadingOfItsProofNamesNoInstructionToOpen` (die kurze
         Antwort hat dort keine Zeile der Anleitung, `:2027`; Gegenprobe `tausch/b5-ohne-anleitung`). Auf dem Rückweg
         mit Fristmangel nicht getestet.
      2. Vorwärts, bei der neuen Fassung, gelingt `at_target()`, und erst `in_backup()` scheitert (`:1886`): Der
         Schritt endet `unclear`, mit dem Satz von `in_backup()` (`:1862`). Nicht getestet.
      3. In Weg (a) endet in beiden Fällen kein Schritt: Die Ablehnung ist `code:checked` mit dem Satz des Beweises
         (`:2475`), der Schritt bleibt `begun`, der Lauf unterbrochen. Mit Fristmangel nicht getestet.
  - **Was nicht geschützt ist (Restfenster nach A1):**
    - **Bis zum Posten benannte Grenze: das Fenster zwischen der zweiten Lesung und dem Schreiben des Zustands.** Nach der zweiten
      Lesung folgen bis zum Schreiben des Zustands noch Aufrufe. Keiner liest das Ziel oder fragt die Sperre:
      - vorwärts in `after_renames()` nach `:1622`, in dieser Reihenfolge:
        1. `rebased()` (`:1626`, `:1901`) → `AB_MCP_Sync_Pairs::rebase()`
           (`includes/sync/class-sync-pairs.php:725`–`:793`): Datenbank, liest das Paar und schreibt es bedingt.
        2. `by_hand()` (`:1631`, `:2103`) → `AB_MCP_Protected_Store::named_by_swap()`
           (`includes/class-protected-store.php:3001`) → `root()` (`:660`) → `candidates()` (`:4151`), das
           `wp_upload_dir()` ruft (`:4153`). WordPress wendet darin den Filter `upload_dir` an; dort läuft Code
           anderer Plugins.
        3. Die Sätze der Antwort über `__()` (`:1633`, `:1641`); `__()` wendet den Filter `gettext` an, auch dort
           kann Code anderer Plugins laufen.
        4. `ended()` (`:1642`, `:2069`) → `journal()` (`:294`–`:296`) → `AB_MCP_Sync_Run::update_step()`:
           Datenbank, schreibt `done`, bedingt auf den Zustand `begun` des Schritts (Run `:780`–`:789`), nicht auf
           das Ziel.
        Scheitert `rebased()`, schreibt dasselbe `ended()` statt `done` den Zustand `unclear`, mit dem Satz «The
        new version is at the target …» (`:1629`);
      - in `not_swapped()` nach `:1970` nur `ended()` (`:1974`), auf dem Rückweg nach `:2303` nur `ended()` (`:2322`);
      - in Weg (a) nach `:2468` das Schliessen des Laufs, `AB_MCP_Sync_Run::close_checked_on()` (Run `:1182`):
        Datenbank.

      Hing einer dieser Aufrufe so lange, dass ein anderer Aufruf die Sperre übernahm und das Ziel ersetzte, war ein
      Zustand mit einer Aussage über das Ziel auf einem Beweis, den das Ziel nicht mehr hält, möglich (Codex-Runde auf
      `aa7c8ba`, A1). Der Posten «Sperre für Änderungen» (unten) hat dieses Fenster für Zustände und Sätze mit Fassung
      geschlossen (Quelle: Entscheid Thomas 18.11.2026 («Option 1»)): `ended()` (`includes/sync/class-sync-code-swap.php:2102`)
      schreibt `done`, `failed` und ein `unclear`, dessen Satz die neue Fassung am Ziel nennt, über `journal()` (`:306`) mit
      Wunsch (Z5), und Weg (a) schliesst den Lauf über `set_state()` (`includes/sync/class-sync-run.php:637`) mit Wunsch (Z6).
      Ist die Zeile im selben Befehl nicht die eigene, schreibt der Befehl nichts. Trifft der Befehl mit Wunsch keine Zeile,
      entscheidet die Rücklesung: Steht der Schritt oder Lauf noch im erwarteten Ausgangszustand des angeforderten Wechsels,
      folgt `lock_lost()` (`:894`), dessen Satz keine Fassung nennt. Ist er weitergerückt oder verschwunden, folgt
      `ab_mcp_sync_run_changed`, und `ended()` antwortet statt dessen mit dem Umschlag des Journals (`ab_mcp_sync_run_journal`).
      Scheitert die Rücklesung, gibt der Lauf ihren Fehler zurück.
      Beiden Sätzen fügt `ended()` an, soweit das Ergebnis sie hat, Ziel, Sicherung und die Befehle von Hand ohne ihre erste Zeile oder die Anleitung der Marke. Was bleibt, nennt «Nach dem Posten» (unten).
    - Der Beweis liest die Dateien einzeln; eine Datei, die nach ihrem Lesen ersetzt wird, sieht er nicht (wie G-5-10).
    - Was der erste Aufruf nach der Übernahme ohne Wunsch schreibt, schreibt er neben dem Übernehmer, an anderen
      Einheiten wie an derselben, im Speicher und an den Schnappschüssen, ohne Ausschluss; nach dem Posten nur noch das.
    - Bis zum Posten schützte die Sperre den Übernehmer nach der Freigabe der fremden Zeile nicht mehr gegen einen
      dritten Aufruf; nach dem Posten bleibt seine Zeile (Folge 3 oben).
    - Die Prüfung vor dem Push fand mit A1 eine Abfolge, die eine Kernzusage brach: ein `done` auf einem Beweis, den das
      Ziel nicht mehr hält. Die vier Stellen oben schliessen sie bis auf das Restfenster, der Posten auch dieses. Ob eine weitere Abfolge eine
      Kernzusage bricht (Code am Ziel ohne Sicherung der alten Fassung, ein Zustand, den kein Weg kennt), ist hier
      nicht behauptet. Die Bestätigung auf `aa7c8ba` fand ausser dem Restfenster keine solche Abfolge.
  - **Nach dem Posten (Stand vor K1a).** Geschlossen hat der Posten das Weiterschreiben mit Wunsch
    (Folge 2), die Freigabe der fremden Zeile (Folge 3) und das Restfenster für Zustände und Sätze mit Fassung (oben).
    Freigabe (`release()` (`includes/lifecycle/class-change-lock.php:131`)) und Auffrischung der Sperrzeile (`keep()`
    (`:233`), gebremst über `touch()` (`:199`)) sowie Schreibzugriffe mit Wunsch tragen die Eigentumsbedingung:
    `update_step()` (`includes/sync/class-sync-run.php:771`) und `set_state()` (`:637`) hängen mit Wunsch `own_clause()`
    (`:877`) an, das EXISTS von `proof()` (`includes/lifecycle/class-change-lock.php:297`); ohne die eigene Zeile schreibt
    der Befehl nichts. Trifft das UPDATE mit Eigentumswunsch keine Zeile, entscheidet die Rücklesung: Steht der Schritt
    oder Lauf noch im erwarteten Ausgangszustand des angeforderten Wechsels, folgt `lock_lost()`
    (`includes/sync/class-sync-run.php:894`). Ist er weitergerückt oder verschwunden, folgt `ab_mcp_sync_run_changed`.
    Scheitert die Rücklesung, gibt der Lauf ihren Fehler zurück. Die 600 s laufen ab dem in der
    Zeile gespeicherten `S` (mit Kennung übernommen ab `S + 601`), geschrieben beim Nehmen über `claim()` (`includes/lifecycle/class-change-lock.php:375`),
    danach über `keep()`, im Tausch zuletzt vor dem Journal; `Change_Lock::touch` ruft der Tausch weiter nicht. Was bleibt:

    | Was bleibt | Wo | Benannt |
    | --- | --- | --- |
    | Die Basis des Paars nach der zweiten Lesung, ohne die Bedingung | `rebased()` | Weg 1, unten |
    | Schritte und Paare vor dem Schliessen als geprüft, ohne die Bedingung | `close_checked_on()` | Weg 2, unten |
    | Ein Leser vor dem Nachführen des Cache; die Arrays, die `cached()` als Ganzes zurückschreibt, auch für Leser danach | `cached()` | Weg 4, unten |
    | Was ein Aufruf nach einer Übernahme ohne Wunsch schreibt (Dateien, Speicher, Schnappschüsse) | Tausch | oben, «Was nicht geschützt ist» |
    | Der Beweis liest die Dateien einzeln | `at_target()` | oben; G-5-10 |
    | Ein Aufruf von Pro ohne Beweis neben einem von Free, mit dem Pausenfall (Lage A1) | Pro | G-5-27 |
    | Altes Pro neben neuem Free liest den Wert mit Kennung als «keine Zeit» (Lage A2, Stand (2)) | Pro | G-5-28 |
    | Die Eigentumsaussage von Z5 und Z6 schliesst gleichzeitige Arbeit von Pro nicht aus | `proof()` | G-5-29 |
    | Sperre am Ende des Rückwegs verloren: Befund, obwohl die alte Fassung am Ziel liegt | Rückweg | G-5-30 |
    | Die Messgrundlage des Prüffalls S4 | `proof()` | G-5-42 |

    - **Weg 1, `rebase()`: `rebased()` (`includes/sync/class-sync-code-swap.php:1927`) schreibt nach der zweiten Lesung
      die Basis des Paars ohne die Bedingung.** `after_renames()` ruft `rebased()` (`:1656`) nach der zweiten Lesung
      `proved_now()` (`:1652`) auf (Funktion `proved_now()` (`:1909`)); `AB_MCP_Sync_Pairs::rebase()` schreibt das Paar
      bedingt auf das Paar des Plans, nicht auf die eigene Zeile der Sperre. Als Weg 1 der Sperre
      benannte Grenze: Ohne `done` bleibt der Lauf offen, und Weg (a) wie Weg (b) setzen das Paar `unclear`; die Paare
      sind nicht im Umfang, und kein Zustand nennt dabei das Ziel. Wirkt nur nach einer verlorenen Sperre zwischen der
      zweiten Lesung und `rebase()`.
    - **Weg 2: `close_checked_on()` (`includes/sync/class-sync-run.php:1284`) schreibt Schritte und Paare vor `set_state()`
      (`:637`).** Die Schritte gehen ohne Wunsch auf `unclear` (`update_step()` (`:1305`)), die Paare ebenso
      (`AB_MCP_Sync_Pairs::set_state()` (`:1310`)); erst das Schliessen als geprüft verlangt die eigene Zeile
      (`set_state()` (`:1317`), Z6). Als Weg 2 der Sperre benannte Grenze: Beides nennt keine Fassung; weist
      Z6 ab, bleibt der Lauf `interrupted`, und Weg (a) oder (b) gehen von dort weiter. Wirkt nur, wenn Z6 die Sperre als
      verloren abweist.
    - **Weg 4, Objekt-Cache: `cached()` (`includes/lifecycle/class-change-lock.php:535`) führt den Cache der Option nach
      jedem Befehl nach, der die Zeile ändert.** Eigentum liest Lock nie über den Cache: `owns()` (`:280`) vergleicht mit
      der Zeile, die `lock_row()` an jedem Cache vorbei liest, und `proof()` (`:297`) fragt die Tabelle im Befehl selbst.
      Weg 4 der Sperre ist geschlossen bis auf eine Grenze: Ein Leser zwischen dem Befehl und dem Nachführen sieht den
      Wert davor. Dazu schreibt `cached()` die Arrays `alloptions` und `notoptions` wie der Kern als Ganzes zurück: Was ein anderer Aufruf dazwischen darin an einer anderen Option ändert, kann verloren gehen oder zurückkehren,
      und ein Aufruf, der sein Array später zurückschreibt, kann dasselbe mit dem Eintrag der Sperre tun, auch für Leser nach der Rückkehr aus `cached()`. Auf das Eigentum wirkt das nicht.
- **Posten, gebaut:** «Sperre für Änderungen: Freigabe und `lock_held()` nur für die eigene
  Zeile; `touch()` im Tausch; `register_shutdown_function` vor `forget_active()` (B2)». Gefordert vor dem ersten Release,
  das den Tausch enthält; eigener Bauzettel, nicht Zweig 5; gebaut: `release()`
  (`includes/lifecycle/class-change-lock.php:131`) und `lock_held()` (`includes/sync/class-sync-code-swap.php:553`) nur
  für die eigene Zeile; im Tausch schreibt `keep_lock()` (`:1473`) die eigene Zeile vor dem Journal neu, auf dem Rückweg
  `keep_lock()` (`:2341`), und `Change_Lock::touch` ruft der Tausch nicht; `create()`
  (`includes/lifecycle/class-change-lock.php:316`) meldet `release_all()` an, bevor die Zeile die eigene sein kann (B2).
  Zum Posten gehört nach dem Entscheid von Thomas vom 18.11.2026 («Option 1») auch das Restfenster nach A1 (oben, «Was
  nicht geschützt ist», erster Punkt): Er hat es für Zustände und Sätze mit Fassung geschlossen. Vermerk aus A1:
  Sobald die Sperre ein Eigentum kennt, darf die
  zweite Lesung auf «nur bei Verlust der Sperre» verengt werden; das ist dann eine Beschleunigung, kein Teil der
  Zusage. Die Vorarbeit dazu liegt in `belege/sperre-posten-vorarbeit-a1-fassung2.md`.
- **Trifft Normalfall:** nein. Die Betrachtung der 600 s betrifft Übernahmen wegen Ablaufs; im Tausch wird die eigene
  Zeile vor dem Journal durch `keep_lock()` aufgefrischt. Das Cache-Fenster aus Weg 4 setzt dagegen keine Übernahme und
  keinen Ablauf von `TIMEOUT` voraus, sondern einen Leser vor dem Nachführen oder einen Aufruf, der sein ganzes Array dazwischen zurückschreibt, auch nach der Rückkehr aus `cached()`. Die Wege 1, 2 und 4
  berühren keine Kernzusage: Keiner schreibt einen Zustand, der eine Fassung am Ziel nennt.

### G-5-25 Prüfung des Laufs: eine Einheit, die als erste Arbeit eines Aufrufs nicht ganz gelesen wird, ist ein Befund

- **Fundstelle:** `AB_MCP_Sync_Code_Ops::finding()` (`includes/sync/class-sync-code-ops.php:238`, Lesung `:245`,
  `stopped` `:249`); `AB_MCP_Sync_Engine::run_verify()` (`includes/sync/class-sync-engine.php:2616`, Schleife `:2660`)
  und `written()` (`:2911`); die Frist der ersten Arbeit `AB_MCP_Sync_Code_Swap::until()` (`class-sync-code-swap.php:1161`).
  Zeilen in `class-sync-engine.php` am Stand G3b-1 (`acc5b28`).
- **Quelle:** G3 von GitHub Codex auf #155 (Kommentar 4621397353); Auflage c der Lead vom 18./19.11.2026 (23:26):
  «Eine Einheit, die der Tausch in einem Aufruf ganz lesen konnte, darf in der Schlussprüfung nicht wegen der Frist
  zum Befund werden.» Prüfung durch Astra auf `478b2ca` (`belege/codex-pr155-g3-wip-antwort.txt`, F2 und F4).
- **Was:** Die Prüfung des Laufs liest jede getauschte Einheit ganz. Ist die Einheit nicht die erste Arbeit des
  Aufrufs, hat die Lesung den Rest des Aufrufs (`$started + work`); endet er in der Lesung, bleibt der Cursor auf ihr,
  ohne Befund und ohne Zählung, und der nächste Aufruf liest sie als erste Arbeit. Als erste Arbeit hat sie die Zeit
  eines ganzen Aufrufs ab dem Beginn der Lesung (`until()`, `time_for_call()`, wie der Tausch); wird sie darin nicht
  ganz gelesen (`too_large`), ist das ein Befund («could not be confirmed … not readable whole within the time of one
  call»), und die folgenden Einheiten werden weiter geprüft. Die Schranke ist dieselbe wie im Tausch, aber nicht
  enger als er: der Tausch las mit `min( until, jetzt + UNIT_BUDGET )` nach seinen Umbenennungen; eine Einheit, die er
  so ganz lesen konnte, kann die erste Arbeit eines Aufrufs bei gleichen Bytes und gleicher Last ebenso lesen. Ein
  langsameres Dateisystem zum Zeitpunkt der Prüfung kann sie trotzdem zum Befund machen; der Lauf schliesst dann mit
  Befunden, die Einheit selbst bleibt, wie sie ist (nichts wird geändert).
- **Trifft Normalfall:** nein. Im Normalfall liest ein Aufruf eine Einheit in Bruchteilen seines Budgets.

### G-5-26 Einträge entfernter PHP-Dateien bleiben in OPcache bis zum Reset

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::invalidated()` (`includes/sync/class-sync-code-swap.php:1719`), gerufen aus
  `after_renames()` (`:1642`) und `restored()` (`:2400`); `moved_back()` (`:2480`, `moved` false `:2483`, leeres Ziel
  `:2380`, diese Zeile am Stand der Behebung `721f2d1`).
- **Quelle:** Befund 4623266599 von GitHub Codex auf #155; Entscheid von Thomas vom 19.11.2026 («Option A»); Bericht
  der Prüfstelle 5, Q4.
- **Was:** Nach dem Tausch und nach seinem Rückweg leert der Schritt OPcache für jede PHP-Datei, die dann am Ziel
  liegt, wie der Kern nach einem Update (`wp_opcache_invalidate_directory()`). Eine PHP-Datei, die nur die weggelegte
  Fassung hat, bekommt keinen Aufruf. Bei `opcache.validate_timestamps=0` (und `opcache.revalidate_path=0`) bleibt ihr
  Eintrag bis zum Reset von OPcache oder zum Neustart von PHP gültig. Er läuft nur, wenn etwas genau diesen Pfad
  einbindet: `include` oder `require` ohne Existenzprüfung aus fremdem oder neuem Code; mit Existenzprüfung nur bei
  `opcache.enable_file_override=1`. Vor PHP 8.1.25 und 8.2.12 liesse sich ein solcher Pfad nach dem Umbenennen gar
  nicht leeren (`opcache_invalidate()` gibt für eine fehlende Datei false). Zwei Randfälle des Rückwegs:
    - Leeres Ziel (nach einem Abbruch zwischen den Umbenennungen, oder die neue Fassung wurde von Hand entfernt): Der
      Rückweg leert für die alte Fassung am Ziel. Lag die neue Fassung vorher am Ziel, bleiben die Einträge ihrer
      Dateien, die die alte nicht hat, ohne Aufruf.
    - Schon zurückgelegt (die alte Fassung liegt bewiesen am Ziel, etwa nach dem Handweg): Der Schritt bewegt nichts,
      ruft OPcache nicht und endet `done` mit `opcache` 0, bei bestätigter eigener Sperrzeile im abschliessenden UPDATE (G-5-30). Das Leeren nach dem Handweg ist der Satz der Anleitung
      (G-5-12).
- **Trifft Normalfall:** nein, nach Einschätzung (nicht gemessen: wie verbreitet `opcache.validate_timestamps=0` ist
  und wie oft ein Update PHP-Dateien entfernt). Die Einträge bleiben zwar, wo eine Fassung PHP-Dateien hat, die der
  anderen fehlen; alter Code läuft aber nur, wenn die Zeitprüfung aus ist und dazu etwas genau den entfernten Pfad
  einbindet. Der Weg ist der Reset von OPcache oder der Neustart von PHP beim Hoster.

### G-5-27 Lage A1: Ein Aufruf von Pro ohne Beweis handelt neben einem Aufruf von Free (mit dem Pausenfall)

- **Fundstelle:** `AB_MCP_Change_Lock::owns()` (`includes/lifecycle/class-change-lock.php:280`) und `proof()`
  (`:297`): Nur Free kennt das Paar seines eigenen INSERT (`option_id` und Wert) und verlangt es im schreibenden
  Befehl. Pro: `AB_MCP_Pro_Change_Lock::held()` hält sich nach seiner Tiefe für den Halter (Pro-Lock Zeilen 237 bis 239
  nach einer früheren Lesung von Pro; Pro hier nicht gelesen). Zeilen in Free am Stand vor K1a.
- **Quelle:** Befund einer Prüfung am Code der Sperre (Lage A1 und der Pausenfall); als benannte Grenze an einer
  Kernzusage geführt.
- **Was:** Kein Free-Aufruf erfüllt das Paar an einer Zeile, die ein Pro-Aufruf angelegt, beschrieben oder gelöscht
  hat, und kein Befehl von Free trifft eine geltende Pro-Zeile. Ein Pro-Aufruf hat aber keinen Beweis: Er hält sich
  nach seiner Tiefe für den Halter, auch wenn seine Zeile übernommen oder im Wettlauf ersetzt wurde, und ändert weiter;
  und Core räumt in seinem Ablauf eine frische Free-Zeile, die er vorher als abgelaufen gelesen hat. Dann handeln ein
  Pro- und ein Free-Aufruf zur selben Zeit, wie vor diesem Posten. **Pausenfall:** Ein Pro-Ablauf, der nach einer Pause
  seine Zeile verloren hat, arbeitet weiter. Die Grenze gilt bei allen Kunden, ohne festes Ende: Dasselbe Verfahren in
  Pro-Lock oder der Umzug der Sperre schlösse davon nur das gleichzeitige Greifen, nicht den Pausenfall.
- **Was schützt:** Was Free unter der Sperre schreibt und eine Fassung am Ziel nennt (Z5) oder einen Lauf «als geprüft
  geschlossen» einträgt (Z6), schreibt es nur, wenn im selben Befehl die Zeile die eigene ist (`proof()`). Was das
  belegt und was nicht, nennt G-5-29.
- **Trifft Normalfall:** nein. Es braucht einen Pro-Aufruf, der seine Zeile verliert (Übernahme nach `TIMEOUT` oder
  Wettlauf mit Core) und weiterarbeitet, neben einem Free-Aufruf. Eine Kernzusage berührt es; die Einordnung als
  benannte Grenze gilt dennoch.

### G-5-28 Lage A2: Altes Pro neben neuem Free liest den Wert mit Kennung als «keine Zeit» (Stand (2))

- **Fundstelle:** `AB_MCP_Change_Lock::stamp()` (`includes/lifecycle/class-change-lock.php:460`) schreibt `<S>.<K>`:
  die Sekunden, einen Punkt und die Kennung des Aufrufs. Free liest beide Formen: die Sekunden über `seconds()`
  (`:476`), die Zeit der Übernahme über `taken_over_at()` (`:491`). Pro: `busy()` im Switch verlangt ganze Sekunden
  (Switch Zeilen 4417 bis 4435 nach einer früheren Lesung von `busy()` im Pro-Switch; Pro hier nicht gelesen).
  Zeilen in Free am Stand vor K1a.
- **Quelle:** Befund einer Prüfung am Code der Sperre zu den Ständen beim Kunden; als benannte Grenze geführt, nur in
  Stand (2) (wie G-5-27).
- **Was:** In Stand (2), neues Free neben altem Pro, bis zum Pro-Update des Kunden und auch nach einem Rückwechsel zu
  altem Pro, zählt `busy()` einen Wert mit Kennung als «keine Zeit». Die Antwort von Pro bei gehaltener Sperre nennt
  dann keine Zeit: Ihr Grund sagt, eine andere Änderung laufe, ihr Schritt «Call %s again once the other change has
  answered». Nach einem Abbruch von Free ohne Freigabe kommt diese Antwort nie; die Zeile wird nach `TIMEOUT`
  übernommen.
- **Was schützt:** Z1 bis Z7 halten auch in Stand (2): Pro-Lock schreibt ganze Zahlen, und jede
  solche Zeile ist für Free nicht die eigene. Betroffen ist der Satz in Pro, kein Zustand und keine Fassung. Sind beide
  Plugins neu (Stand (1)), tritt Lage A2 nicht ein.
- **Trifft Normalfall:** nur in Stand (2), bis zum Pro-Update des Kunden, als falscher Satz in `busy()`. Eine
  Kernzusage berührt es nicht.

### G-5-29 Z5 und Z6 belegen die eigene Zeile, nicht «kein Aufruf von Pro arbeitete daneben»

- **Fundstelle:** der Absatz `The lock is a row` (`includes/lifecycle/class-change-lock.php:19`) im Kopf von
  `AB_MCP_Change_Lock`, bis Zeile 28; `proof()` (`:297`). `AB_MCP_Sync_Run::own_clause()`
  (`includes/sync/class-sync-run.php:877`) hängt die Bedingung an, in `update_step()` (`:771`) und `set_state()`
  (`:637`). Zeilen am Stand vor K1a.
- **Quelle:** Klarstellung aus einer Prüfung am Code der Sperre, was Z5 und Z6 belegen; als benannte Grenze geführt.
- **Was:** Ein Zustand oder Satz nach Z5, der eine Fassung am Ziel nennt, und ein Lauf «als geprüft geschlossen» nach Z6
  belegen, dass die Sperrzeile im schreibenden Befehl die eigene war. Ein `done` ohne Wunsch belegt das nicht. Diese
  Eigentumsaussage belegt nicht, dass kein Pro-Ablauf gleichzeitig arbeitete (Lage A1, G-5-27).
- **Was schützt:** die Bedingung aus `proof()` im selben Befehl; ohne eigene Zeile schreibt der Befehl nichts.
  Nach einem UPDATE mit Eigentumswunsch und null geänderten Zeilen gibt der Lauf bei gescheiterter Rücklesung deren
  Fehler zurück. Liest er den erwarteten Ausgangszustand des angeforderten Wechsels, folgt `lock_lost()`
  (`includes/sync/class-sync-run.php:894`). Bei einem weitergerückten oder verschwundenen Schritt oder Lauf folgt
  `ab_mcp_sync_run_changed`. Im Tausch übernimmt `ended()` den Sperrfehler direkt und gibt die anderen Fehler im Umschlag
  des Journals weiter. Beiden, dem Sperrfehler und dem Umschlag (`ab_mcp_sync_run_journal`), fügt `ended()` an, was das
  Ergebnis davon hat: Ziel, Sicherung, die Befehle von Hand oder die Anleitung der Marke (G-5-24).
- **Trifft Normalfall:** nein. Eine Klarstellung, was die Schreibungen nach Z5 und Z6 belegen; was sie offen lassen, ist
  Lage A1.

### G-5-30 Sperre am Ende des Rückwegs verloren: Der Lauf schliesst mit Befund, obwohl die alte Fassung am Ziel liegt

- **Fundstelle:** `AB_MCP_Sync_Code_Swap::ended()` (`includes/sync/class-sync-code-swap.php:2102`), am Ende des
  Rückwegs gerufen aus `restored()` (`:2305`), dort `return self::ended(` (`:2398`); bei fremder Zeile die Antwort
  `AB_MCP_Sync_Run::lock_lost()` (`includes/sync/class-sync-run.php:894`). Test
  `SyncCodeRunTest::testAWayBackWhoseLockIsTakenOverBeforeItsEndIsNotDone()`
  (`tests/integration/SyncCodeRunTest.php:7449`). Zeilen am Stand nach Teil 5-1a.
- **Quelle:** Prüffall T16 der Sperre; als benannte Grenze geführt: eine vorsichtige Aussage, wie nach einem Abbruch.
- **Was:** Übernimmt ein anderer Aufruf die Sperre, kurz bevor der Rückweg seinen Schritt `done` schreibt, schreibt
  `ended()` nichts (Z5): Der Schritt bleibt `begun`, und die Antwort ist die des Laufs für eine Zeile, die nicht die
  eigene war, dazu Ziel und Sicherung, ohne «is in its old version». Ist die Zeile des anderen weg, wird die Fortsetzung des Rückwegs erneut
  geplant und bestätigt. Die anschliessenden `action=next`-Aufrufe führen im beschriebenen Fall zum Abschluss
  `closed_findings`. Der betroffene Rückweg-Schritt wird bei der bestätigten Fortsetzung von `begun` auf `unclear`
  gesetzt und bleibt so, obwohl die alte Fassung Byte für Byte am Ziel liegt.
- **Was schützt:** Die Aussage ist vorsichtiger als der Stand am Ziel, wie nach einem Abbruch: Sie nennt keine
  Fassung am Ziel.
- **Trifft Normalfall:** nein. Es braucht eine Übernahme am Ende des Rückwegs: eine Zeile, die älter als `TIMEOUT`
  ist, während der Aufruf noch läuft.

### G-5-31 `release_all()` am Shutdown nutzt die Antwort der Freigabe nicht

- **Fundstelle:** `AB_MCP_Change_Lock::release_all()` (`includes/lifecycle/class-change-lock.php:222`–`:231`): Der Aufruf
  `self::release();` (`:227`) wertet die Antwort nicht aus, ebenso `drop()` für einen Rest bei Tiefe 0 (`:229`). `release()`
  (`:141`) mit `drop()` (`:183`); `TIMEOUT` (`:57`), 600 s ab dem in der Zeile gespeicherten `S`, mit Kennung übernommen ab `S + 601` (`claim()` `:464`).
- **Quelle:** Befund F4, Punkt (2), einer Prüfung am Code zu Teil 2b; als benannte Grenze geführt.
- **Was:** Endet ein Aufruf ohne eigene Freigabe (exit oder fataler Fehler), versucht `release_all()` am Shutdown die
  Freigabe (`release()`, bei Tiefe 0 `drop()` für einen Rest), ohne die Antwort zu lesen. Bestätigt die Datenbank das
  DELETE nicht, entscheidet `drop()` nach der Rücklesung. Scheitert auch diese, bleibt offen, ob die Zeile noch besteht.
  Steht die eigene Zeile nach dem letzten Versuch weiterhin, kann sie bis einschliesslich `S+600` sperren und ab `S+601`
  übernommen werden.
- **Was schützt:** fail closed: Die Zeile sperrt höchstens bis `S + TIMEOUT` und wird ab `S + TIMEOUT + 1` übernommen.
- **Trifft Normalfall:** nein. Es braucht einen abgebrochenen Aufruf und zugleich einen Fehler der Datenbank beim
  Löschen. Kernzusage nein: Kein Zustand und kein Satz mit Fassung entsteht.

### G-5-32 `lock_fresh()` hält eine Zeile bei genau `S + 600` nicht mehr für frisch; die Sperre selbst hält sie dort noch

- **Fundstelle:** `AB_MCP_Sync_Run::lock_fresh()` (`includes/sync/class-sync-run.php:1056`–`:1065`): zuerst
  `AB_MCP_Change_Lock::held()` (`:1057`), dann der Vergleich `( $now - $since ) < AB_MCP_Change_Lock::TIMEOUT` (`:1064`)
  mit der Zeit aus `lock_since()` (`:1074`), das `get_option()` (`:1075`) liest und `(int) $value` (`:1076`) nimmt.
  Aufrufer: `settle()` (`:974`) mit `self::lock_fresh()` (`:988`), danach `$run['running']` (`:993`);
  `AB_MCP_Transfer::run_status()` (`includes/class-transfer.php:222`) mit `AB_MCP_Sync_Run::lock_fresh()` (`:242`),
  sonst unter dem Kommentar `status() writes nothing` (`:245`) der Satz
  `was begun by a request that ended before it finished` (`:248`). Die Sperre: `AB_MCP_Change_Lock::claim()`
  (`includes/lifecycle/class-change-lock.php:375`) mit `time() - self::TIMEOUT` (`:383`). Zeilen am Stand vor K1a. `held_elsewhere()`
  (`:702`) antwortet `ab_mcp_change_busy` nur bei einer gelesenen Zeile, sonst `ab_mcp_change_failed`. `lock_since()` liest den Wert auf der aktuellen Site (`get_option()`, `includes/sync/class-sync-run.php:1075`),
  die Sperre liegt auf der Hauptsite (`AB_MCP_Change_Lock::on_main_site()`, `includes/lifecycle/class-change-lock.php:810`); eine Unterseite eines Netzes kann darum eine andere Zeit lesen als die der Sperre, wie der Docblock von `time_of_day()` nennt (`includes/sync/class-sync-run.php:1784`–`:1789`).
- **Quelle:** Befund N14 einer Prüfung am Code zu Teil 2a-4; als benannte Grenze geführt.
- **Was:** `claim()` hält einen Wert mit Kennung bis `S + 600` einschliesslich, `lock_fresh()` nur bis `S + 599`. Am oberen
  Rand der Kennungen weicht das ab: `lock_since()` wandelt den ganzen Wert mit Kennung in eine Zahl um, nicht den Sekundenanteil von `seconds()`, und für eine Kennung nahe ihrem Höchstwert ergibt das `S + 1`, sodass dort auch `lock_fresh()` bis `S + 600` hält. In der
  einen Sekunde `S + 600` bekommt `settle()` über `take()` «busy» und nennt den Schritt `running`; `run_status()` nennt
  ihn in dieser Sekunde als von einem beendeten Aufruf begonnen und schreibt nichts.
- **Was schützt:** Geschrieben wird nichts: `settle()` trifft mit «busy» keine falsche Entscheidung, und die
  Statusauskunft schreibt nichts.
- **Trifft Normalfall:** nein: eine Sekunde, zehn Minuten nach der Zeit in der Sperrzeile, und genau dann ein lesender
  Aufruf. Kernzusage nein: kein Zustand und keine Fassung; betroffen ist eine Auskunft.

### G-5-33 Ohne `WP_Upgrader` zählt die Sperre die Tiefe ohne Zeile

- **Fundstelle:** `AB_MCP_Change_Lock::create()` (`includes/lifecycle/class-change-lock.php:316`) fragt
  `self::upgrader()` (`:331`); `upgrader()` (`:668`) lädt `WP_Upgrader`. Fehlt die Klasse, zählt `create()` die Tiefe
  ohne Zeile, von `Without core's upgrader there is no lock to take` (`:339`) bis `return true;` (`:344`); `proof()`
  (`:297`) endet dann mit `return null;` (`:300`). Zeilen am Stand vor K1a.
- **Quelle:** Befund C8 einer Prüfung am Code der Sperre; als benannte Grenze geführt.
- **Was:** Lässt sich `WP_Upgrader` nicht laden, nimmt `create()` keine Zeile und zählt die Tiefe trotzdem; es gibt
  keinen Befehl der Sperre. Keine Folge, wo `WP_Upgrader` ladbar ist.
- **Was schützt:** `proof()` gibt `null`: Mit Wunsch wird dort jedes `done` und jedes «als geprüft» zu «Sperre
  verloren».
- **Trifft Normalfall:** nein; wo `WP_Upgrader` fehlt, träfe es mit Wunsch jeden Schritt. Kernzusage: dort bliebe jeder
  Tausch stehen (fail closed), kein falsches `done`.

### G-5-34 Update-Lease von Pro (1800 s) länger als die Wartezeit der Sperre (600 s); W2 ist der spätere Umzug der Sperre

- **Fundstelle:** in Pro, nach einer früheren Lesung von Pro (Pro hier nicht gelesen): Pro-Lock mit
  `TIMEOUT` Zeile 52, `take()` Zeilen 74 bis 90 und `update_busy()` Zeilen 318 bis 327; Update-Guard mit `LEASE` Zeile
  102. Keine Zeile in Free; ein Befehl von Free ist nicht beteiligt.
- **Quelle:** Befund P-1 (d) einer Prüfung am Code von Pro und Free; als benannte Grenze geführt, als Punkt neben W2, dem
  späteren Umzug der Sperre.
- **Was:** Keine Folge bei Update-Schritten unter 600 s. Sonst gilt: Läuft ein einzelner Update-Schritt länger als 600 s,
  vergeht das genannte späteste Ende, während `take()` weiter ablehnt.
- **Was schützt:** `take()` lehnt weiter ab; vorbestehend und so ausgeliefert.
- **Trifft Normalfall:** nein; Kernzusage nein (eine genannte Zeit vergeht, kein Zustand, keine Fassung).

### G-5-35 Weg 5: Liegen die Tabellen eines Netzes auf verschiedenen Servern, scheitert der Befehl der Sperre oder liest eine gleichnamige Tabelle des anderen Servers

- **Fundstelle:** `AB_MCP_Change_Lock::proof()` (`includes/lifecycle/class-change-lock.php:297`) bildet den Namen der
  Tabelle im Befehl selbst, im Aufruf `self::on_main_site(` (`:302`) von `on_main_site()` (`:682`); diese Zeilen am Stand
  vor K1a. Der Docblock nennt beide Ausgänge und dass die Sperre nicht prüft, wo eine Tabelle liegt (`:360`–`:364`).
- **Quelle:** Weg 5 der Sperre, Befund einer Prüfung am Code; als benannte Grenze geführt.
- **Was:** Keine Folge, wo alle Tabellen auf einem Server liegen. Auf einem Netz mit Tabellen auf verschiedenen Servern
  träfe es jeden Schritt mit Wunsch: Der Befehl scheitert mit dem Fehler der Datenbank, und geschrieben wird nichts, oder
  seine Bedingung liest auf dem anderen Server eine Tabelle desselben Namens, ohne Zeile der Sperre (keine Zeile geändert) oder als zurückliegende Kopie. Die Sperre prüft nicht, auf welchem Server eine Tabelle liegt.
- **Was schützt:** fail closed (Weg 5), wo der Befehl scheitert oder die gleichnamige Tabelle keine Zeile der Sperre hat:
  Geschrieben wird nichts. Trägt sie eine zurückliegende Kopie, belegt die Bedingung die eigene Zeile nicht. Der Beweis setzt voraus, dass die Optionstabelle der Hauptsite und die
  Tabelle des Befehls auf einem Server liegen.
- **Trifft Normalfall:** nein (Sonderinstallation; ob sie unterstützt wird, ist nicht entschieden); Kernzusage: auf einer solchen Installation nicht
  belegt (eine zurückliegende Kopie kann die Bedingung erfüllen), sonst nein (fail closed). Als benannte Grenze geführt.

### G-5-36 Doppelerwerb am INSERT: Zwei Erwerbe mit demselben erzeugten Wert finden dieselbe Zeile wieder

- **Fundstelle:** `AB_MCP_Change_Lock::take()` (`includes/lifecycle/class-change-lock.php:82`) zählt nur die Tiefe, wo sie schon über 0 ist (`:83`–`:84`), sonst `create()` (`:91`, `:316`) mit `claim()` (`:332`, `:375`): Wiederfinden (`:399`), eigenes Paar und Tiefe 1 erst danach (`:411`, `:415`); diese Zeilen am Stand vor K1a. Das `INSERT IGNORE` in `claim()` (`:475`) schreibt den Wert von `stamp()` (`:565`), das die Kennung einmal je Anfrage zieht (`:566`–`:567`) und den Wert aus der Sekunde und der Kennung bildet (`:569`). In `includes/` am Kopf kein `add_filter( 'query'` (per `git grep` geprüft).
- **Quelle:** Befunde A1 und A3 einer Prüfung am Code der Behebung von `claim()` und `keep()`; als benannte Grenze geführt, am Code der Sperre ändert sich dafür nichts. Beide sind durch die Behebung neu und brauchen einen Aufruf von `take()` oder `release()` aus einem Filter `query` mitten in einem Befehl der Sperre; das Produkt hat keinen solchen Filter, nur die Tests nutzen diese Naht. Ein Wiedereintritt in `take()` vor dem INSERT war schon vorher nicht getragen (`claim()` leert das eigene Paar am Anfang).
- **Was:** Die Methoden der Sperre sind zwischen ihren eigenen Befehlen nicht wiedereintrittsfest; die Klasse «eigenes Paar und Tiefe in `claim()` ohne Prüfung» trägt G-5-44. Hier bleibt der Doppelerwerb am INSERT: Erzeugen zwei Erwerbe denselben Wert und folgen ihre INSERT und ihr Wiederfinden so aufeinander, dass beide nach ihrem INSERT die eine Zeile mit diesem Wert wiederfinden, setzen beide eigenes Paar und Tiefe 1 und antworten `true`; das erste `release()` löscht die Zeile, während der zweite Halter noch arbeitet, und eine andere Anfrage kann die Sperre nehmen (A1). Ein Rückruf derselben Anfrage kann während eines Befehls oder Cache-Aufrufs von `claim()` oder `drop()` erneut in die Sperre eintreten, auch beim Räumen eines Rests. Zwei Erwerbe können denselben Wert wiederfinden. Liest der äussere Erwerb die inzwischen alte Zeile des inneren Halters, kann er sie ab `S+601` übernehmen. In beiden Fällen können zwei Aufrufer ihren Erwerb als erfolgreich ansehen. Über getrennte Anfragen braucht es dieselbe Sekunde und dieselbe 18-stellige Kennung; eine zuvor leer gelesene Tabelle setzt der Fall nicht voraus.
- **Was schützt:** Kein Code von AlphaBridge ruft die Sperre aus einem Filter auf ihre eigenen Befehle; `includes/` setzt keinen Filter `query`, nur die Tests nutzen diese Naht. Ein Plugin müsste die interne Klasse aus einem solchen Filter aufrufen. Für zwei Anfragen ist die Kennung eine aus 9·10^17, gezogen mit `random_int()`, und der Wert trägt dazu die Sekunde.
- **Trifft Normalfall:** nein: Es braucht einen Aufruf der Sperre aus einem Filter mitten in einem ihrer Befehle, den das Produkt nicht hat, oder für zwei Anfragen dieselbe Kennung in derselben Sekunde. Kernzusage: in der Bauart von A1 ja (zwei Halter), darum benannt; kein Aufrufer von AlphaBridge baut sie.

### G-5-37 Zurückgestellte Uhr: `keep()` kann nach einer Doppelstörung die Sekunden der Zeile senken

- **Fundstelle:** `AB_MCP_Change_Lock::keep()` (`includes/lifecycle/class-change-lock.php:233`): der neue Wert aus dem eigenen Paar vor dem Aufruf (`:241`), danach die Übernahme eines früheren eigenen Paars nach 0 Zeilen (`:246`, `:249`) und das UPDATE darunter mit demselben Wert (`:250`, `:252`); der Docblock nennt die Regel (`:210`–`:212`), wörtlich: «The new value carries the seconds max( time(), its seconds + 1 ) and the id of this request, so it always differs from the value it replaces.» Der Test wartet, bis die Uhr die Sekunden des übernommenen Paars überschritten hat (`tests/integration/ChangeLockTest.php:1666`, `:1672`). Zeilen am Stand vor K1a.
- **Quelle:** Befund A2 einer Prüfung am Code der Behebung von `claim()` und `keep()`; als benannte Grenze geführt, am Code der Sperre ändert sich dafür nichts. Es braucht eine zurückgestellte Systemuhr nach einer Doppelstörung; der Zustand danach ist in sich stimmig (das eigene Paar ist das der Zeile), nur die Sekunden sinken.
- **Was:** Das eigene Paar trage `S.K`. Bei `S + 60` schreibt `keep()` `(S + 60).K`, die Antwort geht verloren, das erneute UPDATE trifft 0 Zeilen und die Lesung danach scheitert: `false`, das eigene Paar bleibt `S.K`. Wird die Systemuhr vor dem nächsten `keep()` auf `S + 50` zurückgestellt, rechnet dieses den neuen Wert aus `S.K`, findet `(S + 60).K`, übernimmt das Paar und schreibt `(S + 50).K` darüber; es antwortet `true`. Die Sekunden der Zeile sinken; die Regel im Docblock von `keep()` gilt für das eigene Paar vor dem Aufruf und nennt diesen Fall (`includes/lifecycle/class-change-lock.php:271`–`:274`).
- **Was schützt:** Der Zustand danach ist in sich stimmig: Die Zeile trägt das eigene Paar, und ihre Sekunden folgen der Uhr, wie sie jetzt geht. Sobald `touch()` nach seinen Vorprüfungen wieder ein erfolgreiches `keep()` ausführt, wird die Zeile nach der Regel für das aktuelle eigene Paar aufgefrischt.
- **Trifft Normalfall:** nein: Es braucht eine verlorene Antwort auf das UPDATE, eine gescheiterte Lesung danach und eine zurückgestellte Systemuhr vor dem nächsten `keep()` derselben Anfrage. Kernzusage nein: Die Zeile bleibt die eigene; es sinkt nur ihre Zeit.

### G-5-38 Meldung nach bestem Wissensstand: `failed()` nennt eine Zeile als sperrend, die ein anderer Aufruf schon gelöscht haben kann

- **Fundstelle:** `AB_MCP_Change_Lock::claim()` (`includes/lifecycle/class-change-lock.php:375`): nach dem `INSERT IGNORE` (`:394`) scheitert das Wiederfinden (`:399`, `:401`), das Aufräumen (`:402`) ebenso; dann `failed()` mit dem eigenen Wert (`:405`). `failed()` (`:511`) hängt den Satz an (`:515`), wörtlich: «The row this call wrote for the lock could not be removed either; it holds the lock until it is taken over at %s UTC.» Zeilen am Stand vor K1a.
- **Quelle:** Befund A4 einer Prüfung am Code der Behebung von `claim()` und `keep()`; als benannte Grenze geführt, am Code der Sperre ändert sich dafür nichts. Die Meldung nennt den besten Wissensstand (das INSERT schrieb, das DELETE wurde abgewiesen); falsch ist sie nur, wenn im selben Augenblick ein Dritter die Zeile löscht.
- **Was:** Hat das INSERT die Zeile geschrieben, das Wiederfinden aber nicht fragen können, und kann auch das eigene DELETE nicht fragen, sagt die Antwort, die Zeile halte die Sperre bis zur Übernahme. Bekannt ist nur, dass das INSERT sie geschrieben hat; hat ein anderer Aufruf sie inzwischen gelöscht, nennt die Meldung eine Zeile, die es nicht mehr gibt. Bleibt beim Räumen in `claim()` nach zwei abgewiesenen Löschversuchen ein Rest stehen und zeigt die Rücklesung die eigene Zeile, lässt die Meldung von `failed()` dennoch offen, ob ein anderer Aufruf die Sperre hält.
- **Was schützt:** Die Antwort ist `failed()`: nicht begonnen, nichts geändert, und der Satz davor fordert zum erneuten Aufruf auf. Ein erneuter Aufruf liest die Zeile wieder selbst (`claim()`); die Meldung kostet höchstens Wartezeit.
- **Trifft Normalfall:** nein: Es braucht zwei abgewiesene Befehle unmittelbar nach einem INSERT, das durchging, und im selben Augenblick das Löschen der Zeile durch einen Dritten. Kernzusage nein: kein Zustand, keine Fassung; betroffen ist eine Auskunft (msgid unverändert).

### G-5-39 `held()` bleibt nach einer Übernahme wahr: dieselbe PHP-Anfrage hält sich nach einem Stillstand im Lauf weiter für den Halter

- **Fundstelle:** `AB_MCP_Change_Lock::held()` (`includes/lifecycle/class-change-lock.php:186`) antwortet mit `return self::$depth > 0;` (`:187`) aus der statischen Tiefe (`:63`), dem Stand der PHP-Anfrage, und liest die Zeile nicht; geschrieben wird die Tiefe nur an `:90`, `:115`, `:143`, `:151`, `:224`, `:414` und `:495`. Im Lauf fragen es `AB_MCP_Sync_Run::update_step()` (`includes/sync/class-sync-run.php:862`), `under_lock()` (`:920`), `settle()` (`:975`) und `lock_fresh()` (`:1057`). `settle()` (`:974`) gibt unter `held()` an `interrupt()` weiter (`:976`); `interrupt()` (`:1011`) setzt den Lauf mit `set_state()` ohne fünftes Argument auf `interrupted` (`:1019`). Ebenso `interruption_read()` (`:1238`), gelesen in `close_checked()` (`:1210`): für einen Schritt `begun`, den diese Anfrage nicht begann (`:1249`), `set_state()` auf `interrupted` ohne fünftes Argument (`:1250`); danach schliesst `close_checked_on()` den Lauf mit der Bedingung der Zeile (`:1317`). Die Bedingung hängt `set_state()` nur mit `$own_row` an (`:678`); `interrupted` ist ein offener Zustand (`:87`). Zeilen am Stand vor K1a, ausser den Schreibstellen der Tiefe.
- **Quelle:** Weg 8 der Sperre, Befund einer Prüfung am Code; als benannte Grenze geführt, geschrieben nach der Behebung von `claim()` und `keep()`. Festgehalten ist, dass es in derselben PHP-Anfrage nach dem Stillstand geschieht, und genannt sind beide Stellen, die `interrupted` ohne Bedingung der Zeile schreiben (`interrupt()` und `interruption_read()`).
- **Was:** Nimmt ein Aufruf die Sperre für Änderungen und steht er danach länger als 600 s still, übernimmt ein anderer Aufruf die Zeile. `held()` bleibt in der PHP-Anfrage des ersten Aufrufs wahr; eine neue Anfrage beginnt mit der Tiefe 0, dort ist `held()` falsch, und `settle()` geht über `lock_fresh()` und `take()`. Ruft dieselbe PHP-Anfrage nach dem Stillstand noch einmal einen Schritt dieses Laufs, behandelt `settle()` den Lauf wie unter der eigenen Sperre und kann den Lauf, an dem der Übernehmer einen Schritt begonnen hat, als unterbrochen eintragen (`interrupt()`). Ebenso kann `interruption_read()` in derselben Anfrage, gelesen unter der Sperre des Aufrufs von `close_checked()`, den Lauf auf `interrupted` setzen; das Schliessen als geprüft danach verlangt die eigene Zeile und endet mit `lock_lost()`. Beide Aufrufe sind Zustandswechsel zu `interrupted` ohne Eigentumsbedingung der Sperrzeile; `set_state()` prüft dabei weiterhin Lauf-ID und bisherigen Zustand. Der Lauf geht von dort über Weg (a) oder Weg (b) weiter.
- **Was schützt:** Jeder Zustand und jeder Satz, der eine Fassung am Ziel nennt, wird nur geschrieben, wenn im selben Befehl die Zeile die eigene ist (`update_step()` und `set_state()` mit der Bedingung aus `proof()`); so endet auch das Schliessen als geprüft nach `interruption_read()` mit `lock_lost()`. Ein `done`, ein `failed` mit Fassung oder ein «als geprüft geschlossen» entsteht auf diesem Weg nicht.
- **Trifft Normalfall:** nein. Es braucht einen Stillstand von über 600 s in einer PHP-Anfrage und danach in derselben Anfrage einen weiteren Aufruf auf denselben Lauf. Betroffen ist der Zustand des Laufs, nicht der Tausch und keine Aussage über eine Fassung.

### G-5-40 `false` am INSERT nach ausgeführtem Befehl: die geschriebene Zeile bleibt ohne Halter bis zur Übernahme

- **Fundstelle:** `AB_MCP_Change_Lock::claim()` (`includes/lifecycle/class-change-lock.php:375`): das eigene Paar leer (`:377`), «belegt» für eine Zeile, die nach der Regel von Core hält (`:383`–`:384`, `return self::held_elsewhere();`), das `INSERT IGNORE` (`:394`), ohne den Wert der Zeile und vor der Tiefe 1 (`:415`); `held_elsewhere()` (`:580`); `TIMEOUT` (`:54`); diese Zeilen am Stand vor K1a. Die Lesung `row()` (`:459`) und nach dem INSERT `if ( false === $made ) {` (`:476`) mit `return self::failed( $error );` (`:477`). Das Fenster B1 mit der Grenze G1 nennt der Kommentar von `create()` (`:395`–`:399`; `// leaves (B1; the limit G1): a request that ends between its own` `:396`).
- **Quelle:** Fall (ii) einer Prüfung am Code der Behebung von `claim()` und `keep()`: Die Datenbank ist nach dem Schreiben der Sperrzeile nicht mehr erreichbar, der Aufruf bekommt `failed()`, die Zeile bleibt bis zur Übernahme nach `TIMEOUT`. Als benannte Grenze geführt, ohne zusätzlichen Code: Ein Aufräumversuch hülfe nur, wenn die Datenbank in derselben Anfrage wieder erreichbar wird; ist sie es nicht, scheitert er ebenso. Nach vorsichtiger Lesart berührt der Fall Kernzusage 3.
- **Was:** Schreibt das `INSERT IGNORE` die Zeile `<S>.<K>`, und kommt die Antwort darauf als `false` an, weil die Datenbank nach dem Schreiben in derselben Anfrage nicht mehr erreichbar ist, antwortet `claim()` mit `failed()`: nicht begonnen, ohne den Satz, die Zeile halte die Sperre, denn ob dieser Aufruf sie geschrieben hat, sagt die Antwort nicht. Die Tiefe bleibt 0 und das eigene Paar leer. Niemand gibt die Zeile zurück, auch `release_all()` am Shutdown nicht (es findet keine Tiefe). Ein erneuter Aufruf, auch in derselben Anfrage, liest sie über `row()` und bekommt «belegt» (`held_elsewhere()`), sobald die Tabelle wieder lesbar ist und solange die Zeile noch frisch ist, bis sie bei `S + TIMEOUT + 1` übernommen wird. Ein Aufräumversuch hülfe nur, wenn die Datenbank in derselben Anfrage wieder erreichbar wird. Grenze derselben Art wie G1.
- **Was schützt:** fail closed: Die Zeile hält höchstens bis zur Übernahme bei `S + TIMEOUT + 1`; es gibt keinen Halter, der neben einem anderen arbeitet. Die Antwort ist `failed()` (nicht begonnen) und fordert zum erneuten Aufruf auf; andere Änderungen bekommen bis zur Übernahme «busy».
- **Trifft Normalfall:** nein: Es braucht eine Datenbank, die das `INSERT` ausführt und danach in derselben Anfrage nicht mehr antwortet. Kernzusage: nach vorsichtiger Lesart berührt (Kernzusage 3), darum benannt; der Fall kostet Wartezeit bis zur Übernahme.

### G-5-41 Zeile ohne Halter, wo bis zum Ende der Anfrage kein DELETE der eigenen Zeile bestätigt wird

- **Fundstelle:** `AB_MCP_Change_Lock::keep()` (`includes/lifecycle/class-change-lock.php:271`) mit dem UPDATE unter dem eigenen Paar (`:288`), ohne Lesung nach `false` (`:290`, `$row = 0 === $kept ? self::row() : null;`) und ohne Bestätigung `if ( 1 !== $kept || self::$own !== $own ) {` (`:296`) bis `return false;` (`:299`). `release()` (`:138`) setzt vor dem Befehl den Rest, die Tiefe 0 und das leere eigene Paar (`:147`–`:149`) und ruft `drop()` (`:154`). `drop()` (`:172`) löscht höchstens zweimal unter dem Rest (`:174`, `:176`): bei 1 Zeile ist er leer (`:177`–`:180`); sonst liest es die Zeile (`:185`), behält den Rest, wo sie nicht lesbar ist (`:186`–`:188`), leert ihn, wo sie nach der Kennungsregel `mine()` (`:320`) nicht die eigene ist (`:190`–`:192`), und nimmt eine eigene als Rest (`:194`). `release_all()` (`:205`) versucht, einen Rest bei Tiefe 0 einmal freizugeben (`:211`–`:212`); `claim()` (`:431`) räumt ihn vor der ersten Lesung und antwortet `failed()`, wo er bleibt (`:434`–`:439`); `held()` (`:221`) mit `return self::$depth > 0;` (`:222`); `TIMEOUT` (`:54`). Diese Zeilen am Stand nach K1b. `drop( $rest )` (`:183`) arbeitet auf dem übergebenen Rest und sendet und schreibt nur, solange `self::$rest === $rest` gilt (Schleife `:185`).
- **Quelle:** Rechnung am Code der Behebung von `claim()` und `keep()` (gelesen, nicht gelaufen): die Zeile ohne Halter nach doppelter Störung und Freigabe, die geschlossen endet (die Zeile sperrt bis zur Übernahme, kein zweiter Halter); als benannte Grenze geführt. Mit K1b neu gefasst nach den Befunden A10 und P2 A3 und einer Prüfung des Codes vor K1b: Der Rest ist eine Anfrage, bis zu deren Ende kein DELETE der eigenen Zeile bestätigt wird, und EINE Störung beim `keep()` genügt als Auslöser. Ein drittes DELETE gibt es nicht: Weist die Datenbank zwei Schreibbefehle ab, während sie Lesungen beantwortet, hilft ein dritter kaum, und die Folge ist dieselbe (Übernahme über das Alter).
- **Was:** Die äusserste Freigabe beendet den Halt vor ihrem DELETE (Tiefe 0, eigenes Paar leer) und hält das Paar als Rest, bis die Zeile als weg gilt. Nach einem DELETE ohne Bestätigung (Antwort `false` oder 0 Zeilen) entscheidet die Lesung nach `option_id` und Kennung: keine Zeile oder eine mit anderer `option_id` ist frei (`true`), eine fremde Kennung unter derselben `option_id` bleibt unberührt (`false`), eine eigene Zeile wird unter dem gelesenen Paar ein zweites Mal gelöscht, nie ein drittes Mal. Bis zum Ende der Anfrage wird kein DELETE der eigenen Zeile bestätigt, wo die Datenbank weder Befehl noch Lesung beantwortet, oder wo sie beide DELETE von `drop()` abweist, während die Lesung die eigene Zeile zeigt (höchstens zwei DELETE je `drop( $rest )`, und jeder Befehl und jedes Schreiben des Rests nur, solange der Rest unverändert dieses Paar ist). Dann bleibt das letzte bekannte Paar als Rest: Das nächste `take()` derselben Anfrage, das `claim()` erreicht, räumt ihn zuerst und nimmt nichts, solange er bleibt (`failed()`), der Shutdown versucht einmal, ihn freizugeben (`release_all()`). Steht die eigene Zeile danach noch, sperrt sie wie jede zurückgelassene Zeile bis `S + 600` (S die Sekunden ihres Werts) und wird ab `S + 601` übernommen. Als Auslöser genügt EINE Störung beim `keep()`: Schreibt sein UPDATE die Zeile `S'.K` und kommt die Antwort als `false` an, liest `keep()` nicht nach (Bindung 5 Fall 3), antwortet `false` und behält `S.K` (G-5-43); das DELETE der Freigabe unter `S.K` trifft dann 0 Zeilen, und erst die Lesung findet `S'.K` als eigene Zeile.
- **Was schützt:** fail closed: Kein Halt ohne Zeile und kein zweiter Halter: Tiefe und eigenes Paar fallen vor dem Befehl, ein Rest macht weder `held()` noch `proof()` wahr, und `claim()` nimmt nichts, solange er bleibt. Die Zeile sperrt höchstens bis zur Übernahme bei `S + TIMEOUT + 1`; andere Änderungen bekommen bis dahin «busy».
- **Trifft Normalfall:** nein: Es braucht eine Datenbank, die bis zum Ende der Anfrage weder Befehl noch Lesung beantwortet, oder zwei abgewiesene DELETE derselben Freigabe bei beantworteten Lesungen. Kernzusage nein: kein zweiter Halter, und kein Zustand und kein Satz mit Fassung entsteht; der Fall kostet Wartezeit bis zur Übernahme.

### G-5-42 Versionsgrenze der Lesesperre in `proof()`: gemessen in drei Umgebungen, die untere Grenze offen

- **Fundstelle:** `AB_MCP_Change_Lock::proof()` (`includes/lifecycle/class-change-lock.php:297`) mit dem Zusatz `LOCK IN SHARE MODE` im EXISTS (`:305`); der Docblock nennt ihn (`:289`–`:291`). Zeilen am Stand vor K1a.
- **Quelle:** Messung der Lesesperre in `proof()` in drei Umgebungen und eine Prüfung am Code von READ COMMITTED; als benannte Grenze geführt. Belegtes und Offenes stehen getrennt (unten). Gemessen sind MariaDB 13.0.2 (InnoDB und MyISAM), MySQL 8.4.13 und SQLite 3.54.1 über die Einbindung 3.1.3 (der Treiber lässt die Klausel weg); nicht gemessen sind die Untergrenze MySQL 5.5.5 nach WordPress 7.1.3 (`version.php` :57), ältere MariaDB und MariaDB 11.4. Eine Abweisung ist nicht belegt; die untere Grenze ist offen.
- **Was:** Belegt (gemessen): MariaDB 13.0.2 und MySQL 8.4.13 mit InnoDB nehmen das UPDATE an; unter READ COMMITTED wartet in Weg 1 das UPDATE und in Weg 2 das DELETE. MariaDB 13.0.2 mit `options` in MyISAM und `steps` in InnoDB: Die fremde oder fehlende Optionszeile ist sofort sichtbar, das Schritt-UPDATE schreibt dann null Zeilen; in Weg 2 schreibt das UPDATE bei eigener Zeile eine Zeile, das anschliessende DELETE wartet nicht bis zum Transaktionsende; alle sieben Folgen wahren die Invariante; die Tabellensperre ist in der Rechnung dokumentiert, ihre Dauer wurde nicht beobachtet. SQLite 3.54.1 mit der Einbindung 3.1.3: Der Übersetzer akzeptiert die Klausel und entfernt sie; beide Wege warten beim SQLite-Befehl `BEGIN IMMEDIATE` und enden mit `SQLITE_BUSY`, nach 10 675,7 bzw. 10 639,1 ms bei 10 000 ms `busy_timeout`; das belegt die vier Folgen in der SQLite-Voreinstellung. `CAST(option_value AS BINARY)` übersetzt der Treiber dort im UPDATE mit der Bedingung von `proof()` (`includes/lifecycle/class-change-lock.php:376`) zu `… COLLATE BINARY )`, und das UPDATE schreibt mit der Bedingung eine Zeile, ohne Fehler (gemessen); für die übrigen fünf Befehle der Sperre mit dieser Form (`:186`, `:305`, `:467`, `:480`, `:482`) ist das unter SQLite offen (nicht gemessen). Offen (nicht gemessen: die Untergrenze MySQL 5.5.5, ältere MariaDB und MariaDB 11.4): Free nennt WordPress ab 6.5 und PHP ab 8.0, eine eigene Datenbankuntergrenze steht in keinem der beiden Köpfe (`readme.txt` Z. 4–6, `alphabridge-mcp.php` Z. 6–8); der gelesene WordPress-Kern 7.1.3 setzt `$required_mysql_version` auf `5.5.5` (`wp-includes/version.php` Z. 19 und 52–57). Daraus folgt weder eine gesonderte MariaDB-Mindestversion noch ein Nachweis für die Unterabfrage auf MySQL 5.5.5. Nicht gemessen sind die Untergrenze MySQL 5.5.5, ältere MariaDB und MariaDB 11.4; Syntax und Sperrwirkung des konkreten UPDATE an der unteren Versionsgrenze bleiben offen. Aus Datenbankwissen, nicht gemessen: `LOCK IN SHARE MODE` ist die ältere MySQL-Schreibweise; die Rechnung belegt ihre Rückwärtskompatibilität anhand der Dokumentation zu 8.4.
- **Was schützt:** Belegt ist die Wirkung nur in den gemessenen Umgebungen (oben). Die SQLite-Messung gilt für SQLite 3.54.1 mit der Einbindung 3.1.3. Für WordPress Playground weist dieser Eintrag keine eigene Messung aus. Für die offenen Versionen ist sie nicht belegt; eine Abweisung auf einer unterstützten Version ist in den Messungen ebenfalls nicht nachgewiesen.
- **Trifft Normalfall:** offen: In den gemessenen Umgebungen gilt, was die Messung oben trägt; auf den offenen Versionen ist nicht gemessen, ob der Befehl angenommen wird und wie er sperrt. Als benannte Grenze geführt.

### G-5-43 Altes eigenes Paar nach `false` an einem gelaufenen UPDATE: `owns()` und `proof()` treffen die eigene Zeile bis zum nächsten erfolgreichen `keep()` nicht

- **Fundstelle:** `AB_MCP_Change_Lock::keep()` (`includes/lifecycle/class-change-lock.php:271`) mit dem UPDATE unter dem eigenen Paar (`:288`), dem `false`-Zweig ohne Lesung (`:290`, `$row = 0 === $kept ? self::row() : null;`) und der Antwort `false` mit dem bisherigen eigenen Paar (`:296`–`:299`); `owns()` (`:332`) und `proof()` (`:349`, die Bedingung `:357`) vergleichen mit diesem Paar. Die Leser: `AB_MCP_Sync_Code_Swap::lock_held()` (`includes/sync/class-sync-code-swap.php:553`–`:556`, gefragt in `checked()` `:787`) und `AB_MCP_Sync_Run::own_clause()` (`includes/sync/class-sync-run.php:877`–`:880`). Zeilen am Stand nach K1b.
- **Quelle:** Befund einer Prüfung am Code vor K1b; als benannte Grenze geführt, im selben Zug wie die Neufassung von G-5-41, ohne Änderung am Code von K1b. Der Fall ist selten, endet geschlossen und heilt beim nächsten erfolgreichen `keep()`; der `false`-Zweig von `keep()` bleibt (Bindung 5 Fall 3).
- **Was:** Schreibt das UPDATE von `keep()` die Zeile mit dem neuen Wert `S'.K`, und kommt seine Antwort als `false` an, liest `keep()` nicht nach (Bindung 5 Fall 3) und antwortet `false`: Das alte eigene Paar `S.K` bleibt bei bestehendem Halt, während die Zeile den neuen eigenen Wert trägt. `owns()` passt auf die geschriebene Zeile nicht, und die Bedingung von `proof()` trifft dort nicht; die Leser lehnen ab, als wäre die Sperre verloren (der Tausch mit `lock_not_own()`, der Lauf schreibt unter der Bedingung von `own_clause()` keine Zeile). Ein erfolgreiches weiteres `keep()` kann den Stand wieder angleichen: Nach 0 Zeilen findet es `S'.K` als früheren eigenen Wert und schreibt darunter. Die äusserste Freigabe oder der Shutdown kann die Zeile über `drop()` räumen (G-5-41). Ein späteres `take()` räumt einen Rest erst, wenn es bei Tiefe 0 bis `claim()` gelangt.
- **Was schützt:** Der Fall endet geschlossen: Ein Leser, der die Zeile nicht als eigene erkennt, schreibt nichts und meldet die Sperre als verloren; einen zweiten Halter gibt es nicht, und die Zeile bleibt die eigene, bis `keep()` den Stand angleicht oder die Freigabe sie räumt.
- **Trifft Normalfall:** nein: selten; es braucht die Antwort `false` auf ein UPDATE, das die Zeile geschrieben hat. Kernzusage nein: kein Zustand und kein Satz mit Fassung entsteht; ein Schritt wird abgelehnt statt geschrieben.

### G-5-44 Eigenes Paar und Tiefe in `claim()` ohne Prüfung gegen einen Wiedereintritt (Halt ohne eigenes Paar; Doppelerwerb am INSERT)

- **Fundstelle:** `AB_MCP_Change_Lock::claim()` (`includes/lifecycle/class-change-lock.php:445`) leert das eigene Paar am Anfang (`:447`, `self::$own = null;`) und setzt eigenes Paar und Tiefe nach dem Wiederfinden (`:486`–`:490`), je ohne zu prüfen, ob ein Aufruf derselben Anfrage sie inzwischen gesetzt hat. Die Fenster davor: in `take()` (`:85`) `update_running()` (`:90`), in `create()` (`:382`) der Wechsel zur Hauptsite (`:400`, `on_main_site()` `:798`, `:801`), in `claim()` der DELETE der Übernahme (`:462`), `cached( false )` (`:467`) und das INSERT (`:470`). Dagegen `drop()` (`:180`): Es arbeitet auf dem übergebenen Paar und sendet und schreibt nur, solange der Rest dieses Paar ist (`:182`, `:184`, `:191`, `:195`), sonst endet es mit `null === self::$rest` (`:210`). Zeilen am Stand nach K1c.
- **Quelle:** Prüfung der Rückruf-Einstiege der Sperre am Code vor K1c (gelesen, nicht gelaufen). Die Klasse «eigenes Paar und Tiefe in `claim()` ohne Prüfung» bestand schon vor K1b; ihr Doppelerwerb am INSERT ist G-5-36. Als benannte Grenze geführt, am Code von `claim()` ändert sich dafür nichts; K1c schliesst die Einstiege an `drop()`.
- **Was:** Ruft ein Rückruf in derselben Anfrage `take()`, während das äussere `take()` zwischen zwei seiner Schritte steht, gilt: (1) Vor der ersten Lesung von `claim()` (in `update_running()` oder am Wechsel zur Hauptsite) nimmt der innere Aufruf die Zeile P2 mit Tiefe 1 und eigenem Paar P2. Das äussere `claim()` leert danach das eigene Paar bei Tiefe 1, liest P2 als junge Zeile und antwortet «busy». Es bleibt Tiefe 1 ohne eigenes Paar: `held()` ist wahr, `proof()` liefert nichts, das spätere `release()` antwortet `true` ohne DELETE, und P2 sperrt bis zur Übernahme bei `S + 601`. (2) Zwischen dem DELETE der Übernahme und dem INSERT nimmt der innere Aufruf P2 mit demselben Wert (dieselbe Sekunde, dieselbe Kennung). Das äussere INSERT IGNORE trifft 0 Zeilen, findet P2 wieder und setzt eigenes Paar P2 und Tiefe 1 statt 2; es gibt dann zwei Halter auf Tiefe 1, und das erste `release()` gibt frei (G-5-36). In einer anderen Sekunde findet der äussere Aufruf seinen Wert nicht und antwortet «busy». Zur Form von `drop()` bleibt: Endet ein innerer Aufruf mit `false`, weil unter der eigenen `option_id` eine fremde Kennung steht, ist der Rest geleert, und das äussere `drop()` antwortet `true`.
- **Was schützt:** Wie G-5-36: In `includes/` steht kein Filter `query` und keine Aktion `switch_blog` (per `git grep` geprüft); ein Plugin müsste die interne Klasse aus einem solchen Rückruf aufrufen. Fall (1) endet geschlossen: Die Zeile sperrt höchstens bis zur Übernahme, einen zweiten Halter gibt es nicht.
- **Trifft Normalfall:** nein: Es braucht einen Aufruf der Sperre aus einem Rückruf mitten in `take()`, den das Produkt nicht hat. Kernzusage: in der Bauart (2) ja (zwei Halter, wie G-5-36), darum benannt; kein Aufrufer von AlphaBridge baut sie.

### G-5-45 Aussage des Caches nach einem inneren Erwerb aus einem Rückruf am Cache: `cached( null )` trägt «fehlt» ein, während die Zeile des inneren Halters steht

- **Fundstelle:** `AB_MCP_Change_Lock::drop()` (`includes/lifecycle/class-change-lock.php:180`) leert nach einem bestätigten DELETE den Rest und ruft `cached( null )` (`:184`–`:186`). `cached()` (`:641`) führt mehrere Aufrufe des Objekt-Caches nacheinander (`:645`–`:663`: `wp_cache_get`, `wp_cache_set`, `wp_cache_delete`); bei `null` trägt es den Namen in `notoptions` ein und löscht den Schlüssel (`:654`–`:656`, `:663`). `claim()` trägt nach dem Erwerb den Wert ein (`:492`). Die Regel im Docblock von `claim()` (`:434`–`:435`): Eine nicht bekannte Zeile wird weder als stehend noch als fehlend eingetragen. Zeilen am Stand nach K1c.
- **Quelle:** Prüfung der Rückruf-Einstiege der Sperre am Code vor K1c (gelesen, nicht gelaufen); als benannte Grenze geführt, am Code ändert sich dafür nichts. Aus Kenntnis des Kerns, nicht gemessen: Unter `SAVEQUERIES` ruft `wpdb::query()` nach dem Senden den Filter `log_query_custom_data`; ein Rückruf dort verhält sich gleich.
- **Was:** Nach dem bestätigten DELETE der Freigabe ist der Rest leer. Nimmt ein Rückruf aus einem der Cache-Aufrufe von `cached( null )` (ein Drop-in des Objekt-Caches, das Code der Site ausführt) in derselben Anfrage die Sperre, schreibt der innere Aufruf die Zeile P2 und trägt ihren Wert in den Cache ein. Die restlichen Aufrufe des äusseren `cached( null )` löschen danach den Schlüssel und tragen den Namen in `notoptions` ein: Der Cache sagt «fehlt», während P2 steht, und `get_option()` liest die Sperre als fehlend, bis der Cache der Option wieder geschrieben wird. Die Sperre selbst bleibt richtig: `row()` und `claim()` lesen die Tabelle, das eigene Paar des inneren Halters stimmt, und `drop()` antwortet `true`.
- **Was schützt:** Die Sperre entscheidet nie nach dem Cache: Erwerb und Freigabe lesen die Tabelle, `owns()` vergleicht das eigene Paar, und die Bedingung von `proof()` prüft die Zeile im Befehl des Aufrufers. Der Objekt-Cache des Kerns ruft keinen Code der Site; in `includes/` setzt nichts den Filter `log_query_custom_data` (per `git grep` geprüft).
- **Trifft Normalfall:** nein: Es braucht ein Drop-in des Objekt-Caches oder einen Rückruf unter `SAVEQUERIES`, der mitten in der Freigabe die Sperre nimmt. Kernzusage nein: Kein zweiter Halter und kein Halt ohne Zeile entsteht; falsch ist die Aussage des Caches (A2), die ein Leser über `get_option()` sieht.

### G-5-46 Fehlertext eines Befehls der Sperre nach einem Rückruf am Filter `query`, der selbst einen scheiternden Befehl absetzt und dann leer antwortet

- **Fundstelle:** `AB_MCP_Change_Lock::sent()` (`includes/lifecycle/class-change-lock.php:531`) leert `$wpdb->last_error` unmittelbar vor dem Befehl (`:533`), sendet ihn (`:534`) und liest den Text danach als Fehler dieses Befehls (`:535`). Sie trägt den DELETE von `drop()` (`:183`), die Lesung `row()` (`:507`) und in `claim()` den DELETE der Übernahme, das INSERT und das Wiederfinden (`:462`, `:470`, `:475`). `failed()` (`:617`) gibt den Text als `db_error` weiter (`:623`). Zeilen am Stand nach K1c.
- **Quelle:** Prüfung am Code vor K1c zur Behebung «Befehl und eigener Fehler» (gelesen, nicht gelaufen); als benannte Grenze geführt. Aus Kenntnis des Kerns: `wpdb::query()` ruft den Filter `query` vor dem Senden und antwortet auf einen leeren Befehl `false`, ohne `last_error` zu leeren.
- **Was:** Setzt ein Rückruf am Filter `query` während eines Befehls der Sperre selbst einen Befehl ab, der scheitert, und gibt er danach einen leeren Befehl zurück, steht in `last_error` der Text des fremden Befehls: Er entsteht nach dem Leeren in `sent()`, und der Befehl der Sperre wird nicht gesendet. `failed()` nennt dann als `db_error` den Fehler eines Befehls, der nicht der der Sperre war. Die Antwort bleibt richtig: `false` gilt als «nicht bestätigt» oder «nicht lesbar», nichts wird genommen, und ein Rest bleibt.
- **Was schützt:** Betroffen ist allein der Text in `db_error`, kein Entscheid der Sperre. In `includes/` setzt nichts einen Filter `query` (per `git grep` geprüft); nur die Tests nutzen diese Naht.
- **Trifft Normalfall:** nein: Es braucht einen Rückruf am Filter `query`, der einen eigenen scheiternden Befehl absetzt und den Befehl der Sperre leert. Kernzusage nein: Die Sperre entscheidet nach der Antwort des Befehls und nach der gelesenen Zeile, nicht nach dem Text.

### G-5-47 Fehlertext eines Befehls der Sperre unter einem Datenbank-Drop-in mit eigenem `query()`

- **Fundstelle:** `AB_MCP_Change_Lock::sent()` (`includes/lifecycle/class-change-lock.php:531`) schreibt die öffentliche Eigenschaft `last_error` von `$wpdb` (`:533`) und liest sie nach `$wpdb->query()` (`:534`–`:535`); die Befehle, die sie trägt, wie G-5-46. Zeilen am Stand nach K1c.
- **Quelle:** Wie G-5-46; als benannte Grenze geführt. Gelesen ist dafür nur `wpdb` des Kerns, kein Drop-in.
- **Was:** Ersetzt ein Drop-in (`wp-content/db.php`) die Klasse hinter `$wpdb` und führt es `query()` selbst, gilt «der Fehler des eigenen Befehls» nur, soweit dieses `query()` den Text des gesendeten Befehls in `last_error` hinterlegt und die Eigenschaft sonst nicht anfasst, wie der Kern es tut. Ein Drop-in, das seine Fehler anders führt, `last_error` nicht setzt oder beim Senden den Text eines früheren Befehls zurückschreibt, liefert der Sperre einen leeren oder fremden Text für `db_error`.
- **Was schützt:** Betroffen ist allein der Text in `db_error`: Die Sperre entscheidet nach der Antwort von `query()` (`false` oder die Zahl der Zeilen) und nach der gelesenen Zeile. Ein `query()`, das für einen gescheiterten Befehl `false` antwortet, führt wie beim Kern zu `failed()` oder zum Rest.
- **Trifft Normalfall:** nein: Es braucht ein Datenbank-Drop-in mit eigenem `query()`, das `last_error` anders führt als der Kern. Kernzusage nein, aus demselben Grund wie G-5-46.

### G-5-48 Antwort `true` nach bestätigtem DELETE, obwohl ein Rückruf am Cache inzwischen einen Rest hinterlassen hat

- **Fundstelle:** `AB_MCP_Change_Lock::drop()` (`includes/lifecycle/class-change-lock.php:180`) leert nach einem bestätigten DELETE den Rest, ruft `cached( null )` (`:186`) und antwortet danach ohne weitere Prüfung `true` (`:187`). `cached()` (`:641`) führt die Aufrufe des Objekt-Caches wie in G-5-45. `claim()` versucht vor dem Erwerb, einen stehenden Rest freizugeben (`:448`–`:450`), `release_all()` beim Shutdown (`:225`). Diese Zeilen am Stand nach K1c; der `@return` von `drop()` nennt den Fall und lässt dort `true` zu (`:178`–`:181`).
- **Quelle:** Befund einer Prüfung am Code nach K1c (gelesen, nicht gelaufen); als benannte Grenze geführt, am Code ändert sich dafür nichts.
- **Was:** Nach bestätigtem DELETE kann `drop()` `true` liefern, obwohl ein Rückruf aus `cached( null )` inzwischen eine neue, unbestätigt freigegebene Zeile als Rest hinterlassen hat: Der Rückruf nimmt in derselben Anfrage die Sperre (Zeile P2) und gibt sie frei, ohne dass sein DELETE bestätigt wird; P2 steht dann als Rest bei Tiefe 0, und der Aufrufer der äusseren Freigabe erhält `true`. Das nächste `claim()` und der Shutdown finden diesen Rest.
- **Was schützt:** `claim()` versucht vor dem nächsten Erwerb, den Rest freizugeben. Bleibt er stehen, bricht der Erwerb ab. Beim Shutdown versucht `release_all()` die Freigabe erneut. Bleibt die Zeile bestehen, gilt die Übernahme ab `S + 601` wie in G-5-41. Der Objekt-Cache des Kerns ruft keinen Code der Site (G-5-45).
- **Trifft Normalfall:** nein: Es braucht ein Drop-in des Objekt-Caches, das mitten in der Freigabe die Sperre nimmt und dessen Freigabe nicht bestätigt wird. Kernzusage nein: Der Fall erzeugt keinen zweiten Halter. Die äussere Freigabe kann `true` melden, während der neue Rest zur späteren Freigabe stehen bleibt.

### G-5-49 Läufe auf einem Netz: Welche Tabellen die Schreibzugriffe von Lauf und Schritt auf einer Unterseite treffen, ist nicht belegt

- **Fundstelle:** `AB_MCP_Sync_Schema::install()` (`includes/sync/class-sync-schema.php:237`) antwortet auf einem Netz mit `ab_mcp_staging_multisite` (`:240`), bevor eine Tabelle entsteht; `status()` (`:269`) meldet `available: false` mit dem Grund `multisite` (`:276`); `table()` (`:193`) bildet den Namen einer Tabelle aus `$wpdb->prefix` (`:195`). `AB_MCP_Sync_Run::ready()` (`includes/sync/class-sync-run.php:1732`) antwortet mit diesem Grund `ab_mcp_staging_unavailable` (`:1738`); `set_state()` (`:637`) und `update_step()` (`:771`) fragen es zuerst (`:638`, `:772`) und kehren vor dem Schreiben zurück (`:640`, `:774`). Die Sperre liegt auf der Hauptsite (`AB_MCP_Change_Lock::on_main_site()`, `includes/lifecycle/class-change-lock.php:810`).
- **Quelle:** Befund am Code der Läufe auf einem Netz (gelesen, nicht gelaufen); als benannte Grenze geführt, am Code ändert sich dafür nichts.
- **Was:** Auf einem Netz gibt es keine Läufe: `install()` legt keine Tabelle an, `status()` meldet die Tabellen als nicht verfügbar, und `ready()` lässt keinen Lauf beginnen; `set_state()` und `update_step()` schreiben dort nichts. Welche Tabellen die Schreibzugriffe von Lauf und Schritt von einer Unterseite unter der Sperre der Hauptsite treffen würden, ist darum nicht erreicht und durch keinen Test belegt.
- **Was schützt:** Beide Schreibwege sind auf einem Netz nicht erreichbar. Belegt durch Tests: `SyncSchemaTest::testOnANetworkNothingIsMadeAndNothingAsked()` (`tests/SyncSchemaTest.php:95`) prüft beide Schranken des Schemas (`install()` `:102`, `status()` `:105`) und dass jede Funktion von `AB_MCP_Sync_Pairs` vor jedem Befehl ablehnt (`:108`–`:131`); die Mutationseinträge `sync/multisite-install` (`tests/mutation/lists/sync-pairs.php:58`, Suchtext `:61`) und `sync/multisite-status` (`:67`, Suchtext `:70`) decken die Schranken des Schemas ab.
- **Trifft Normalfall:** nein: Läufe auf einem Netz lehnt das Produkt ab. Bevor Läufe auf Netzen freigegeben werden, ist zu prüfen und zu belegen, welche Tabellen diese Schreibzugriffe erreichen. Kernzusage nein: Auf einem Netz entsteht weder ein Lauf noch ein Schritt.

## Übernommen aus Zweig 2 (`bericht-zweig-2.md`, Abschnitt Grenzkandidaten; G-M9 aus «Behebung 2»)

### G-M1 Ein Lesen über Teile ist kein Augenblick

- **Fundstelle:** `AB_MCP_Sync_Env` (Lesen der Einheiten über mehrere Aufrufe, `read_unit()`,
  `includes/sync/class-sync-env.php:1417`).
- **Was:** Eine Einheit ist in sich ein Stand, die Serie nicht; entsteht eine Datei in einer schon gelesenen Einheit,
  zeigt der Bericht den älteren Stand.
- **Trifft Normalfall:** nein (der Tausch hasht die Live-Einheit unmittelbar vor der Mutation neu, Z3 in Zweig 5).

### G-M2 Speicher beim Abschluss des Berichts

- **Fundstelle:** `AB_MCP_Sync_Report::finish()` (`includes/sync/class-sync-report.php:564`), `environment()` (:312).
- **Was:** Alle Zeilen der Umgebung beider Seiten liegen beim Abschluss zugleich im Speicher. Gemessen wurden 3,0 MiB
  serialisierte Zeilen für 23'900 Dateien; Spitzenspeicher und Dateischwelle bei einem Speicherlimit von 256 MB sind
  damit nicht bestimmt. Wird die Grenze erreicht, endet der Aufruf mit dem Speicherfehler von PHP, ohne Bericht;
  falsch verglichen wird nichts.
- **Trifft Normalfall:** nein. Die Lead stuft G-M2 als Grenze mit «trifft Normalfall: nein» ein; dies ist eine
  Einschätzung, kein gemessener oder nachvollziehbar berechneter Nachweis der Speicherschwelle (`bericht-zweig-2.md`,
  G-M2). Vorschlag aus Zweig 2: den Spitzenspeicher (`memory_get_peak_usage()`) beim Abschluss in einem späteren Zweig
  messen.

### G-M3 `AB_MCP_Sync_Canon::encode()` liefert `''` bei einem Fehler

- **Fundstelle:** `AB_MCP_Sync_Canon::encode()` (`includes/sync/class-sync-canon.php:717`), `hash()` (:726);
  `AB_MCP_Sync_File_Manifest::whole()` (`includes/sync/class-sync-file-manifest.php:250`) gibt bei leerem Text keinen
  Hash (`unreadable`).
- **Was:** Für andere Formen als das Manifest bleibt die Lücke: zwei nicht kodierbare Formen hashen gleich.
- **Trifft Normalfall:** nein (erst ab Tiefe 4096 erreichbar, Formen sind bei 64 abgeschnitten).

### G-M4 Unterbrechung in einer FIFO

- **Fundstelle:** `AB_MCP_Sync_File_Manifest::file()` (`includes/sync/class-sync-file-manifest.php:481`).
- **Was:** Wird ein Pfad zwischen `lstat()` und `fopen()` gegen ein FIFO getauscht, blockiert `fopen()`.
- **Trifft Normalfall:** nein (gleichzeitiger Schreiber mit Absicht).

### G-M5 Prüfsummen nur für Sprachpakete des Kerns

- **Fundstelle:** `AB_MCP_Sync_Core_Compare::check()` (`includes/sync/class-sync-core-compare.php:186`, Sprache :199).
- **Was:** Ohne `$wp_local_package` fragt der Vergleich `en_US`; ein von Hand übersetzter Kern weicht dann ab.
- **Trifft Normalfall:** nein.

### G-M6 Der Kernvergleich fragt DNS

- **Fundstelle:** `AB_MCP_Outbound` (Auflösung vor der Anfrage, `includes/class-outbound.php`).
- **Was:** Auf den Testsites eine DNS-Anfrage je Lesung von `api.wordpress.org`, keine Verbindung.
- **Trifft Normalfall:** nein.

### G-M7 Kernvergleich bei dauerhaft überschrittenem Zeitbudget — entfällt

- **Grund:** In Zweig 2, Behebung 7 (`79477f5`), behoben (`bericht-zweig-2.md`, «Behebung 7»).

### G-M8 Sehr grosse Pfadlisten

- **Fundstelle:** Portionierung der Pfade in `AB_MCP_Sync_Decision` (Folgeeinträge `more_paths`,
  `includes/sync/class-sync-decision.php:1608–1627`); Grenze einer Ablagedatei `AB_MCP_Protected_Store::FILE_MAX`.
- **Was:** Die Portionierung hält die Grenze einer Ablagedatei (16 MiB) nicht in jedem Fall ein (Probe von Codex:
  19'000 Pfade zu je 904 Bytes, 190 Einträge mit 17'303'581 Bytes in einem Berichtsteil). Der Abschluss kann dann
  scheitern; falsche Gleichheit entsteht nicht.
- **Trifft Normalfall:** nein.

### G-M9 Ersetzung in derselben Sekunde mit gleicher Inode

- **Fundstelle:** `AB_MCP_Sync_File_Manifest::file()` und `same()` (`includes/sync/class-sync-file-manifest.php:481`,
  :596).
- **Was:** Wer eine Datei durch eine gleich grosse ersetzt, ihr dieselbe mtime gibt, die alte Inode wiederbekommt und
  das in derselben Sekunde wie der letzte ctime der alten Datei tut, bleibt für `stat()` unsichtbar (ganze Sekunden).
- **Trifft Normalfall:** nein (nur mit Absicht erreichbar).

### G-M10 Frist zwischen letzter Uhrabfrage und Freigabe

- **Fundstelle:** `AB_MCP_Sync_File_Manifest::whole()` (`includes/sync/class-sync-file-manifest.php:250`, `due()` nach
  der Hash-Berechnung und vor der Zuweisung).
- **Was:** Prüfung und Zuweisung sind nicht atomar; der Hash kann bei erreichter Frist gesetzt werden. Betrifft nur
  das Zeitbudget, nicht den Inhalt.
- **Trifft Normalfall:** nein.

### G-M11 Fortschritt beim Durchlauf

- **Fundstelle:** `AB_MCP_Sync_Env::nested()` (`includes/sync/class-sync-env.php:1360`).
- **Was:** Verbraucht das Auflisten eines Unterordners wiederholt das ganze Budget eines Aufrufs (45 s), endet jeder
  Aufruf vor dessen nächstem Eintrag mit demselben Cursor. Keine falsche Vollständigkeit, kein falscher Hash
  (Thomas 12.11.: «Als Grenze, Antwort im PR»; GitHub-Codex auf `f25da74`).
- **Trifft Normalfall:** nein.

### G-M12 Verschachtelte Themes der Standardwurzel

- **Fundstelle:** `AB_MCP_Sync_Env::candidates()` (`includes/sync/class-sync-env.php:1290`), `theme_dirs()` (:809).
- **Was:** Liegen mehrere Themes unter einem gemeinsamen Zwischenordner der Standardwurzel, wird nur der oberste
  Ordner zur Einheit; Änderungen eines einzelnen Themes erscheinen unter dieser gemeinsamen Einheit. Verschachtelte
  Themes sind derzeit nicht einzeln vergleichbar.
- **Trifft Normalfall:** nein.

## Übernommen aus Zweig 2b (`bericht-zweig-2b.md`, Grenzkandidaten und Behebung 1)

### G-2b-1 Neuabgleich eines Widget-Bereichs mit verschlucktem Lesefehler

- **Fundstelle:** `AB_MCP_Sync_Pairs_Tool::confirm()` (`includes/sync/class-sync-pairs-tool.php:942`, Lesen des Paars
  :976 vor `realign()` :980).
- **Was:** Liefert das Lesen des Paars einen Fehler und gelingt das folgende Lesen in `realign()`, wird `base_extra`
  ohne die gehaltene Zuordnung der Instanzen geschrieben (Vorabprüfung 2b, V2; Entscheid der Lead).
- **Trifft Normalfall:** nein.

### G-2b-2 Einheit mit Namen über 191 Zeichen oder gehaltenem Namen

- **Fundstelle:** `AB_MCP_Sync_Pairs::MAX_REF` (`includes/sync/class-sync-pairs.php:332`), Ablehnung :950;
  `AB_MCP_Sync_Unit_Proposal::NO_REF` (`includes/sync/class-sync-unit-proposal.php:70`).
- **Was:** Kein Paar, also kein Tausch; Weg: von Hand übernehmen oder umbenennen.
- **Trifft Normalfall:** nein.

### G-2b-3 Gleichzeitiger Schreiber in einer anderen Verbindung während der Bestätigung

- **Fundstelle:** `AB_MCP_Sync_Pairs::set_unit_base()` (Transaktion mit eindeutigem Schlüssel).
- **Was:** Der Schnappschuss der Transaktion sieht die fremde Zeile nicht; die Antwort nennt die Ablehnung der
  Datenbank statt «There is a pair for this …»; geschrieben wird nichts.
- **Trifft Normalfall:** nein (nur der Wortlaut).

### G-2b-4 Pfade im Vorschlag — entfällt

- **Grund:** Seit Behebung 1 von Zweig 2b (C8) eine Anzeige, keine Grenze: je Liste die ersten 10 mit Gesamtzahl und
  dem Weg zur vollen Liste (`AB_MCP_Sync_Unit_Proposal::compared()`); die Basis bildet sich aus den Zeilen beider
  Seiten, nicht aus der Anzeige.

### G-2b-5 Reflexion im selben Prozess

- **Fundstelle:** `AB_MCP_Sync_Unit_Proof` (`includes/sync/class-sync-pairs.php:131`, privater Konstruktor :139).
- **Was:** PHP-Code im selben Prozess kann per Reflexion ein Objekt am Konstruktor vorbei bilden und private Felder
  setzen; PHP schliesst das im selben Prozess nicht aus. Der Wächter `SyncUnitBaseGuardTest` hält, dass der
  ausgelieferte Code das nicht tut.
- **Trifft Normalfall:** nein.

### G-2b-6 Ende des Prozesses genau beim Kopf eines Vorschlags

- **Fundstelle:** `AB_MCP_Sync_Proposal::propose()` (`includes/sync/class-sync-proposal.php:330`), `find()` (:449).
- **Was:** Eine Gruppe ohne Kopf bleibt bis zur Bereinigung der Ablage (`KEEP['reports']`); `find()` kennt sie nicht
  als Vorschlag, ein neuer Vorschlag beginnt neu.
- **Trifft Normalfall:** nein.
