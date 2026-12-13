<?php
/**
 * The texts of Z8b branches 2, 2b, 3, 4, 5, 5b, 6, 7, 8 and 9 that wait for their translation: the order of
 * Z8b says «Texte englisch mit Textdomain; Übersetzungen erst mit
 * text/z8b». BundledTranslationsTest leaves these keys out of its check
 * of the nine languages and checks the list itself instead: every key is
 * a text the code translates, under includes/sync/ (or, of branch 3, in
 * includes/class-protected-store.php and includes/class-store-budget.php; of branch 5, in
 * includes/lifecycle/class-update-guard.php and class-change-lock.php; of branch 1 of the move, in includes/class-transfer-view.php), and untranslated in
 * all nine languages. A key text/z8b translates leaves the list in the
 * same change; the list ends empty and is removed with text/z8b.
 *
 * @package AlphaBridge_MCP
 */

return array(
	// includes/sync/class-sync-attachment-writer.php and class-sync-engine.php (Z8b branch 9, P1: the seam of the replacer of media files, its journal, its way back and the step that replaced files)
	'The journal of the step could not be saved after the backup of the files to replace, so none of them was replaced.',
	'The file %1$s was being replaced as the step stopped: whether its old or its new version lies there, only the uploads of this site say; the old version is in the backup of the run (%2$s). Check it by hand.',
	'Nothing was written over: every file of this site the attachment names keeps its bytes.',
	'The file list of the attachment on this site does not read whole, so none of its files was replaced.',
	'Not written (media:no_backup): the backup of the file %s was not confirmed, so none of the files of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.',
	'The journal of the step could not be saved before the file %s, so it was not replaced.',
	'The journal of the step could not be saved after the file %s, so no further file was laid or replaced.',
	'Not written (media:no_entrance): the replacer of media files gave an answer this version of AlphaBridge does not read, so nothing of the attachment was replaced or put back. Check that AlphaBridge MCP is up to date in wp-admin (Plugins), update it where it is not, then plan again.',
	'Not written (media:not_planned): the file %s of this site would be replaced, but the confirmed plan of this run does not name it in replaces (the file changed since the plan, or the plan was made by a version of AlphaBridge that did not replace media files), so nothing of the attachment was written over. Make a new report (wp_site_diff) and plan again.',
	'Not written (media:changed): the attachment %1$d of this site changed since the plan, or does not read whole, as its file %2$s was to be replaced; nothing of it was backed up or written. Make a new report (wp_site_diff) and plan again.',
	'the backups of the run in the protected store',
	'The step replaced %1$d file of the attachment, or was replacing it (replaced or replacing in its journal; never the run\'s own): its old version is in the backup of the run (%2$s). Check the attachment in the media library; put the old version back by hand from the backup where it is wanted, or through the way back of the run (wp_site_revert) where it takes it.' . "\0" . 'The step replaced %1$d files of the attachment, or was replacing them (replaced or replacing in its journal; never the run\'s own): their old versions are in the backup of the run (%2$s). Check the attachment in the media library; put the old versions back by hand from the backup where they are wanted, or through the way back of the run (wp_site_revert) where it takes them.',
	'Not every file the step replaced goes back, and so the attachment does not go back (its meta stays as it is): %1$s The old versions of the files not put back stay in the backup of the run (%2$s). This way back counts as taken and is not planned again: check the attachment in the media library, and put those old versions back by hand from the backup (SFTP).',
	'The object deviated within the step. %1$s %2$s Nothing of it is put back by itself (the one boundary, GRENZEN-LAUF.md), and the object is unclear. Check it in wp-admin and align the pair (wp_site_pairs).',
	// includes/sync/class-sync-attachment-writer.php (Z8b branch 9, P3: the way of the run's own files, tidied by Pro)
	"The %d file the run laid before stays as its own (files, with its path): nothing is deleted. Where AlphaBridge Pro is active with its licence, a new report names it as a file of the uploads only on this site (wp_site_diff), and a run moves it into its backup with its number in select and in accept (wp_site_push); else delete it by hand over SFTP.\0The %d files the run laid before stay as their own (files, with their paths): nothing is deleted. Where AlphaBridge Pro is active with its licence, a new report names each as a file of the uploads only on this site (wp_site_diff), and a run moves it into its backup with its number in select and in accept (wp_site_push); else delete them by hand over SFTP.",
	// includes/sync/class-sync-media-replace.php (Z8b branch 9, U1: the replacer of media files, moved from Pro with its 21 texts unchanged; Pro's translations at 154a43a7)
	'The replacer of media files was called with something it does not read, so nothing was written. Check that AlphaBridge MCP is up to date in wp-admin (Plugins), update it where it is not, then plan again.',
	'The file lists of the other attachments of this site could not be read whole, so no file of the attachment was replaced.',
	'The attachment %2$d of this site names the file %1$s, which the attachment names before or after the step, so no file of it was replaced.',
	'Not written (media:no_backup): the copy of the file %s in the protected store did not read back, so no file of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.',
	'The file %s was moved into its place but does not read back as the staging site has it, so which version lies there is not proved. Check it in the media library of this site.',
	'The file lists of the other attachments of this site could not be read whole right before the file %s was to move, so it keeps its bytes and no further file of the attachment moves.',
	'The attachment %2$d of this site names the file %1$s since the check of the set, so it keeps its bytes and no further file of the attachment moves.',
	'The file %s moved into its place, but the note that it is replaced (it tells an undo point of before from one of after) did not read back as written, so an undo point of the file from before may still be taken, and no further file of the attachment moves.',
	'The file lists of the other attachments of this site could not be read whole, so no file of the attachment is put back.',
	'The attachment %2$d of this site names the file %1$s, which the step replaced, so no file of the attachment is put back.',
	'Not put back (media:no_backup): the copy of the file %s in the backup of the run does not read back as the file was before the run, so no file of the attachment is put back.',
	'Not put back: the old version of the file %1$s could not be laid beside it and checked, so no file of the attachment is put back. This way back counts as taken: check that the folder of the file in the uploads is writable (SFTP), then put the old versions back by hand from the backup of the run (%2$s).',
	'The old version of the file %s could not be moved into its place (rename() failed), so it stays as the run wrote it.',
	'The old version of the file %s was moved into its place but does not read back as it was before the run, so which version lies there is not proved.',
	'The old version of the file %1$s is back in its place and reads as before the run, but the journal of the step of the way back could not be saved with that (it still names the file as backing), so no further file of the attachment is put back. This way back counts as taken: check that the database of this site accepts writes, then put the old versions of the other files back by hand from the backup of the run (%2$s). %3$s',
	'%1$s The way back of the files stopped there: the files %2$s lie as before the run, the others as the run wrote them (the journal of the step of the way back names each, back or written), and the attachment is put back only in part.',
	'The journal of the step of the way back could not be saved at the file %1$s, so it and the files after it are not put back. This way back counts as taken: check that the database of this site accepts writes, then put the old versions of those files back by hand from the backup of the run (%2$s).',
	'Not put back (media:changed): the file %s of this site is not the version the step left there (another hand changed it since), so it keeps its bytes and no further file of the attachment is put back.',
	'Not written (media:changed): the file %s of this site changed since the step read it, so it keeps its bytes and no further file of the attachment is replaced. Make a new report (wp_site_diff) and plan again.',
	'Not written: the new version of the file %s could not be laid beside it, checked and moved into its place, so it keeps its bytes and no further file of the attachment is replaced. Check that the folder of the file in the uploads is writable (SFTP), then plan again.',
	'Not written (media:no_backup): the old version of the file %1$s could not be put into the protected store (%2$s), so no file of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.',
);
