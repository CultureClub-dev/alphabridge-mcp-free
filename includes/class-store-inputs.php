<?php
/**
 * The inputs of the decisions of the protected store, in one table (Z8b
 * branch 3, Behebung 4, Option C1): what the clean-up keeps or removes
 * (retention), what an open mark keeps (protection), the times of files, the
 * budgets and the clocks. Each row names its source, the field it reads, its
 * form (AB_MCP_Shape) and what its consumer does where the value is not of
 * the form. Every one of these reads goes through read(): the value in its
 * form (with the fields its operation needs, bound()), or null, which each
 * consumer takes as unknown:
 *
 * - retention: the group stays, and the clean-up counts it as unknown
 *   (AB_MCP_Protected_Store::kept() null, the contract of Behebung 3);
 * - period: a close stores no period of it, but keep_until 0, which keeps
 *   the backups of the run (AB_MCP_Sync_Schema::keep_until());
 * - protection: nothing in stage, backups and marks goes, and the clean-up
 *   counts what it kept so as unknown (guard());
 * - file_time: the file or folder stays (a building folder of build_dir()
 *   with what is in it);
 * - budget: the budget is not known, and the call is refused with the cause
 *   and the way (AB_MCP_Sync_Backup::fits(), AB_MCP_Store_Budget);
 * - package: a package of code whose index is not of its form is not used
 *   (taken() of the packer of code refuses; Z8b branch 4);
 * - stage: a stage whose state is not of its form is never ready, and a
 *   unit whose host of updates is not known is fetched from no wordpress.org
 *   (the stage of the code in Pro; Z8b branch 4).
 *
 * A read of one of these inputs outside the table is a named limit
 * (GRENZEN-CODE.md, G-3-10): no test sees it, only review and Codex.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-shape.php';

/**
 * Class AB_MCP_Store_Inputs
 */
final class AB_MCP_Store_Inputs {

	/** A whole number of 1 or more as PHP holds it (no text). */
	const RUN = array(
		'type'   => 'int',
		'digits' => false,
		'min'    => 1,
		'max'    => null,
	);

	/** A whole number of 0 or more as PHP holds it (no text). */
	const COUNT = array(
		'type'   => 'int',
		'digits' => false,
		'min'    => 0,
		'max'    => null,
	);

	/** A whole number of 1 or more a column of the database gives, as int or its decimal digits. */
	const DB_RUN = array(
		'type'   => 'int',
		'digits' => true,
		'min'    => 1,
		'max'    => null,
	);

	/** A whole number of 0 or more a column of the database gives, as int or its decimal digits. */
	const DB_COUNT = array(
		'type'   => 'int',
		'digits' => true,
		'min'    => 0,
		'max'    => null,
	);

	/** A SHA-256 in hex, as the store and the manifests write it. */
	const SHA256 = array(
		'type'      => 'string',
		'empty'     => false,
		'max_bytes' => null,
		'pattern'   => '/^[0-9a-f]{64}\z/',
	);

	/** The id of a package, as the import names it (AB_MCP_Sync_Key::ID). */
	const PACKAGE = array(
		'type'      => 'string',
		'empty'     => false,
		'max_bytes' => null,
		'pattern'   => '/^[0-9a-f]{32}\z/',
	);

	/** The name of a unit of code: one name of a folder or file, as a tree of the store takes it (no path, no control character). */
	const UNIT_NAME = array(
		'type'      => 'string',
		'empty'     => false,
		'max_bytes' => 255,
		'pattern'   => '#^[^/\\\\\x00-\x1F\x7F]+\z#',
	);

	/**
	 * The ref of a unit of code a run names (Z8b branch 7): the name of its
	 * folder or file below the folder of its kind, or for a language file
	 * and a file of the uploads its path there (NESTED_KINDS; as
	 * AB_MCP_Sync_Env::nested() names them): relative, its parts neither
	 * empty nor «.» or «..», no backslash, no control character (as
	 * path_ok() of the packer of code), at most the bytes of the 191
	 * characters of a ref of a pair (AB_MCP_Sync_Pairs::MAX_REF). Which kind
	 * may have a path, bound() says.
	 */
	const UNIT_REF = array(
		'type'      => 'string',
		'empty'     => false,
		'max_bytes' => 764,
		'pattern'   => '#^(?!(?:[^/]*/)*\.\.?(?:/|\z))(?:[^/\\\\\x00-\x1F\x7F]+/)*[^/\\\\\x00-\x1F\x7F]+\z#',
	);

	/**
	 * The kind of a unit of code a run takes over: a plugin and a theme (the
	 * swap, Z8b branch 5), and of Z8b branch 7 a must-use file or folder, a
	 * language file and a file of the uploads.
	 */
	const UNIT_KIND = array(
		'type'      => 'string',
		'empty'     => false,
		'max_bytes' => null,
		'in'        => array( 'plugin', 'theme', 'mu_plugin', 'language', 'upload' ),
	);

	/**
	 * The kinds of units named by their path below the folder of their kind
	 * (Z8b branch 7; AB_MCP_Sync_Env::nested()): a language file, a file of
	 * the uploads. Any other kind is named by one name (UNIT_NAME).
	 */
	const NESTED_KINDS = array( 'language', 'upload' );

	/** A step of a run after its check (the first step): its number. */
	const STEP = array(
		'type'   => 'int',
		'digits' => false,
		'min'    => 2,
		'max'    => null,
	);

	/**
	 * The operations a step of a plan of the code is (op of CODE_UNIT):
	 * stage, swap (the rename of a version made, replaced or edited), and of
	 * Z8b branch 6 activate and deactivate (main files of a plugin),
	 * theme_choice (the theme that runs) and remove (a unit moved whole into
	 * the backup of the run, nothing deleted).
	 */
	const CODE_STEPS = array( 'stage', 'swap', 'activate', 'deactivate', 'theme_choice', 'remove' );

	/**
	 * What a step does to its unit (unit_op of CODE_UNIT), by which its
	 * rights are asked: made, replaced, edited, and of Z8b branch 6
	 * activated, deactivated, chosen as the theme that runs, removed.
	 */
	const CODE_UNIT_OPS = array( 'create', 'update', 'edit', 'activate', 'deactivate', 'theme_choice', 'remove' );

	/**
	 * The operations a journal of a rename names (step.swap; the mark of
	 * the store takes any word): swap, and remove (Z8b branch 6).
	 */
	const RENAME_OPS = array( 'swap', 'remove' );

	/**
	 * The side each operation of a rename moves (step.swap; Z8b branch 6),
	 * by side: true where the journal has that version, false where it is
	 * null. A swap has its new version (the old one null where the unit is
	 * made new), a remove its old one and no new one. A journal whose
	 * operation lacks its side names no rename and reads as unknown (bound()).
	 */
	const RENAME_SIDES = array(
		'swap'   => array( 'new' => true ),
		'remove' => array(
			'old' => true,
			'new' => false,
		),
	);

	/**
	 * The steps of a plan of the code that bring a version of the staging
	 * site over, and so name it by its hash (staging_hash of CODE_UNIT; Z8b
	 * branch 6): stage and swap. The other steps may have none (a unit
	 * removed on staging has no version there); a stage or swap without it
	 * reads as unknown (bound()).
	 */
	const SIGNED_STEPS = array( 'stage', 'swap' );

	/**
	 * The operations a journal of a switch of a plugin names (step.activation;
	 * Z8b branch 6): its main files activated or deactivated.
	 */
	const SWITCH_OPS = array( 'activate', 'deactivate' );

	/**
	 * The theme that runs, as the options stylesheet and template name it
	 * (the theme and its parent, the same where it has none): a side of the
	 * journal of a theme choice (step.theme_choice; Z8b branch 6).
	 */
	const THEME_PAIR = array(
		'type'   => 'record',
		'fields' => array(
			'stylesheet' => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => 1024,
			),
			'template'   => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => 1024,
			),
		),
		'extra'  => false,
	);

	/**
	 * A unit of a plan of the code: which unit, staged or swapped, made or
	 * replaced, its pair as planned, the unit of the staging site by its
	 * hash, whether its code runs here and whether the person released it
	 * (rows plan.code and swap.prepare). A step of it is one operation, and
	 * unit_op names that operation of the unit: besides stage and swap
	 * (made, replaced or edited), a plugin activated or deactivated, the
	 * theme chosen, or a unit removed into the backup of the run (Z8b
	 * branch 6); any other value is no step. staging_hash is null only
	 * where the step brings no version of the staging site over
	 * (SIGNED_STEPS).
	 */
	const CODE_UNIT = array(
		'type'   => 'record',
		'fields' => array(
			'seq'          => self::STEP,
			'op'           => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => self::CODE_STEPS,
			),
			'stage_seq'    => array( 'nullable' => true ) + self::STEP,
			'n'            => self::RUN,
			'kind'         => self::UNIT_KIND,
			'ref'          => self::UNIT_REF,
			'unit_op'      => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => self::CODE_UNIT_OPS,
			),
			'pair_id'      => array( 'nullable' => true ) + self::RUN,
			'pair_hash'    => array( 'nullable' => true ) + self::SHA256,
			'staging_hash' => array( 'nullable' => true ) + self::SHA256,
			'version'      => array(
				'type'   => 'record',
				'fields' => array(
					'staging' => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => 1024,
						'nullable'  => true,
					),
					'live'    => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => 1024,
						'nullable'  => true,
					),
				),
				'extra'  => false,
			),
			'runs'         => array( 'type' => 'bool' ),
			'accept'       => array( 'type' => 'bool' ),
		),
		'extra'  => false,
	);

	/** The packages of the environment of a report, in order (rows plan.code and swap.prepare). */
	const CODE_ENV = array(
		'type'      => 'list',
		'empty'     => false,
		'item'      => self::PACKAGE,
		'unique'    => true,
		'max_items' => null,
	);

	/**
	 * A stage in the protected store: its group, tree and hash, where it came
	 * from and how large it is (rows step.stage and swap.prepare).
	 */
	const STAGE_REF = array(
		'type'   => 'record',
		'fields' => array(
			'gid'    => self::PACKAGE,
			'name'   => self::UNIT_NAME,
			'hash'   => self::SHA256,
			'source' => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'wordpress.org', 'packages' ),
			),
			'files'  => self::RUN,
			'bytes'  => self::COUNT,
		),
		'extra'  => false,
	);

	/** A version in the journal of a swap: where it lies, its group and name in the store, its hash and its identity (form, device, inode). */
	const SWAP_TREE = array(
		'type'   => 'record',
		'fields' => array(
			'path' => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
			),
			'gid'  => self::PACKAGE,
			'name' => self::UNIT_NAME,
			'hash' => self::SHA256,
			'form' => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'folder', 'file' ),
			),
			'dev'  => self::COUNT,
			'ino'  => self::COUNT,
		),
		'extra'  => false,
	);

	/** The names in a folder, as scandir() gives them: texts, none twice. */
	const NAMES = array(
		'type'      => 'list',
		'empty'     => true,
		'item'      => array(
			'type'      => 'string',
			'empty'     => false,
			'max_bytes' => null,
		),
		'unique'    => true,
		'max_items' => null,
	);

	/** The flags json_encode() writes a sidecar with (write_entry()). */
	const SIDECAR_FLAGS = JSON_UNESCAPED_SLASHES;

	/** The flags json_encode() writes a mark with (put_mark(), close_mark_in()). */
	const MARK_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * The table: id => consumer, source, field, form. The id of a field of a
	 * sidecar is 'sidecar.' and the type its row of
	 * AB_MCP_Protected_Store::SIDECAR names (the area of an entry is the one
	 * of its row: whole()).
	 */
	const TABLE = array(
		/* -------------------------------- retention: the inputs of kept() */
		'retention.now'            => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Protected_Store::cleanup()',
			'field'    => 'the time of the clean-up ($now; time() where none is given)',
			'form'     => self::RUN,
		),
		'retention.open'           => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::open_runs()',
			'field'    => 'the runs that are not closed, as kept() takes them',
			'form'     => array(
				'type'      => 'list',
				'empty'     => true,
				'item'      => self::RUN,
				'unique'    => true,
				'max_items' => null,
			),
		),
		'retention.backups'        => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'run => whether the retention keeps its backups, as kept() takes them',
			'form'     => array(
				'type'  => 'map',
				'empty' => true,
				'key'   => self::RUN,
				'value' => array( 'type' => 'bool' ),
			),
		),
		'retention.keep'           => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Protected_Store::keeps()',
			'field'    => 'the seconds an area keeps a group by its age',
			'form'     => self::COUNT,
		),
		/* ------------------------------- the rows of the runs (database) */
		'runs.open_ids'            => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::open_runs()',
			'field'    => 'run_id of the rows whose state is not closed (get_col())',
			'form'     => array(
				'type'      => 'list',
				'empty'     => true,
				'item'      => self::DB_RUN,
				'unique'    => true,
				'max_items' => null,
			),
		),
		'runs.run_id'              => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'run_id of a row',
			'form'     => self::DB_RUN,
		),
		'runs.state'               => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'state of a row',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'open', 'interrupted', 'reverting', 'closed_done', 'closed_findings', 'closed_aborted', 'closed_checked', 'closed_reverted' ),
			),
		),
		'runs.type'                => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'type of a row that is not closed',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'push', 'revert' ),
			),
		),
		'runs.keep_until'          => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'keep_until of a closed row (0: no period stored, kept)',
			'form'     => self::DB_COUNT,
		),
		'runs.forward_closed_at'   => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'forward_closed_at of a closed row (0: no qualified close)',
			'form'     => self::DB_COUNT,
		),
		'runs.plan'                => array(
			'consumer' => 'retention',
			'source'   => 'AB_MCP_Sync_Schema::backup_rows()',
			'field'    => 'plan of a way back that is not closed: the runs it takes back (reverts)',
			'form'     => array(
				'type'  => 'json',
				'codec' => 'AB_MCP_Sync_Canon',
				'depth' => 64,
				'value' => array(
					'type'   => 'record',
					'fields' => array(
						'reverts' => array(
							'type'      => 'list',
							'empty'     => false,
							'item'      => self::RUN,
							'unique'    => true,
							'max_items' => null,
						),
					),
					'extra'  => true,
				),
			),
		),
		/* --------------------------------- periods: where a close stores one */
		'period.days'              => array(
			'consumer' => 'period',
			'source'   => 'AB_MCP_Protected_Store::backup_days()',
			'field'    => 'the filter ab_mcp_staging_backup_days',
			'form'     => array(
				'type'   => 'int',
				'digits' => true,
				'min'    => 0,
				'max'    => 3650,
			),
		),
		'period.clock'             => array(
			'consumer' => 'period',
			'source'   => 'AB_MCP_Sync_Run::now(): keep_until(), set_state(), create(), the steps, context(), restore_part(), the age of a temp file (delete_path()), AB_MCP_Sync_Export::discard_stale()',
			'field'    => 'the clock of the runs (AB_MCP_Sync_Run::$clock, time() where none is set)',
			'form'     => self::RUN,
		),
		'period.qualified'         => array(
			'consumer' => 'period',
			'source'   => 'AB_MCP_Sync_Run::set_state(), keep_until()',
			'field'    => 'whether a close qualifies (rule 2), as the caller gives it',
			'form'     => array( 'type' => 'bool' ),
		),
		/* ----------------------- a sidecar: retention, budget, owners */
		'sidecar.json'             => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::sidecar()',
			'field'    => 'the text of a sidecar, as write_entry() writes it',
			'form'     => array(
				'type'   => 'json',
				'codec'  => 'json',
				'flags'  => self::SIDECAR_FLAGS,
				'object' => false,
				'depth'  => 4,
				'value'  => array(
					'type'   => 'record',
					'fields' => array(),
					'extra'  => true,
				),
			),
		),
		'sidecar.format'           => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'format of a sidecar',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'ab-mcp-store/1' ),
			),
		),
		'sidecar.gid'              => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'gid of a sidecar',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'pattern'   => '/^[0-9a-f]{32}\z/',
			),
		),
		'sidecar.time'             => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'created of a sidecar',
			'form'     => self::RUN,
		),
		'sidecar.count'            => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'user_id, declared, used of a sidecar, run_id of out, in and reports',
			'form'     => self::COUNT,
		),
		'sidecar.run'              => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'run_id of a sidecar of backups and stage',
			'form'     => self::RUN,
		),
		'sidecar.label'            => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'label of a sidecar',
			'form'     => array(
				'type'      => 'string',
				'empty'     => true,
				'max_bytes' => null,
				'pattern'   => '/^[A-Za-z0-9._:-]{0,191}\z/',
			),
		),
		'sidecar.text'             => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'binding of a sidecar',
			'form'     => array(
				'type'      => 'string',
				'empty'     => true,
				'max_bytes' => null,
			),
		),
		'sidecar.bool'             => array(
			'consumer' => 'sidecar',
			'source'   => 'AB_MCP_Protected_Store::whole()',
			'field'    => 'closed of a sidecar',
			'form'     => array( 'type' => 'bool' ),
		),
		/* --------------------------------- protection: the marks (guard()) */
		'mark.json'                => array(
			'consumer' => 'protection',
			'source'   => 'AB_MCP_Protected_Store::read_mark()',
			'field'    => 'a mark: state, the trees it names (role, path, form, device, inode, hash), target, the time it closed',
			'form'     => array(
				'type'   => 'json',
				'codec'  => 'json',
				'flags'  => self::MARK_FLAGS,
				'object' => false,
				'depth'  => 8,
				'value'  => array(
					'type'   => 'record',
					'fields' => array(
						'format' => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'ab-mcp-mark/1' ),
						),
						'mid'    => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'pattern'   => '/^[0-9a-f]{32}\z/',
						),
						'state'  => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'open', 'closed' ),
						),
						'trees'  => array(
							'type'      => 'list',
							'empty'     => false,
							'unique'    => true,
							'max_items' => 2,
							'item'      => array(
								'type'   => 'record',
								'fields' => array(
									'role' => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => null,
										'in'        => array( 'backup', 'stage' ),
									),
									'path' => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => null,
									),
									'form' => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => null,
										'in'        => array( 'folder', 'file' ),
									),
									'dev'  => self::COUNT,
									'ino'  => self::COUNT,
									'hash' => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => null,
										'pattern'   => '/^[0-9a-f]{64}\z/',
										'nullable'  => true,
									),
								),
								'extra'  => false,
							),
						),
						'target' => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
						),
						'closed' => self::COUNT,
					),
					'extra'  => true,
				),
			),
		),
		/* ----------------------------------------------- times of files */
		'file.mtime'               => array(
			'consumer' => 'file_time',
			'source'   => 'AB_MCP_Protected_Store::sweep(), delete_path(), by lstat() of the seam',
			'field'    => 'mtime of a foreign sidecar, a temp file, a folder of a mark without one',
			'form'     => self::COUNT,
		),
		/* ---------------- the state of a package of code (Z8b branch 4) */
		'code.index'               => array(
			'consumer' => 'package',
			'source'   => 'index(), taken() of the packer of code (Pro)',
			'field'    => 'the index a package of code keeps in its group (unpacked()): each file with its unit, path, size, SHA-256, pieces and chunks; what the stage takes from the package',
			'form'     => array(
				'type'  => 'json',
				'codec' => 'AB_MCP_Sync_Canon',
				'depth' => 8,
				'value' => array(
					'type'   => 'record',
					'fields' => array(
						'files'  => array(
							'type'      => 'list',
							'empty'     => false,
							'item'      => array(
								'type'   => 'record',
								'fields' => array(
									'chunks' => array(
										'type'      => 'list',
										'empty'     => false,
										'item'      => self::COUNT,
										'unique'    => true,
										'max_items' => null,
									),
									'kind'   => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => null,
										'in'        => array( 'plugin', 'theme' ),
									),
									'path'   => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => 4096,
									),
									'pieces' => self::RUN,
									'ref'    => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => 764,
									),
									'sha256' => self::SHA256,
									'size'   => self::COUNT,
								),
								'extra'  => false,
							),
							'unique'    => true,
							'max_items' => null,
						),
						'format' => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'ab-sync-code/1' ),
						),
					),
					'extra'  => false,
				),
			),
		),
		/* ------------------ the stage of a unit of code (Z8b branch 4) */
		'stage.update_uri'         => array(
			'consumer' => 'stage',
			'source'   => 'update_host() of the stage of the code (Pro), from the signed line of the unit (AB_MCP_Sync_Env)',
			'field'    => 'update_uri of the line: the host the head of the unit names for its updates, or none; whether a package may come from wordpress.org (from_org(), D1)',
			'form'     => array(
				'type'      => 'string',
				'empty'     => true,
				'max_bytes' => null,
			),
		),
		'stage.update_head'        => array(
			'consumer' => 'stage',
			'source'   => 'AB_MCP_Sync_Env::host_of_head(), the head of a main file or style.css on the staging site (head_read())',
			'field'    => 'the head as it reads whole: Update URI, the host it names goes into the line of the unit; a head not read whole is unknown, the host of the unit too (Codex round 1 of branch 4, A2)',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'Update URI' => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => null,
					),
				),
				'extra'  => false,
			),
		),
		'stage.head'               => array(
			'consumer' => 'stage',
			'source'   => 'head_refusal() of the stage of the code (Pro), the head of each PHP file of a plugin or style.css of a theme in the stage (head_read())',
			'field'    => 'Plugin Name, Requires at least and Requires PHP of the new version, as it reads whole: whether it runs here; unknown refuses, never ready (Codex round 1 of branch 4, A4)',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'Plugin Name'       => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => null,
					),
					'Requires PHP'      => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => null,
					),
					'Requires at least' => array(
						'type'      => 'string',
						'empty'     => true,
						'max_bytes' => null,
					),
				),
				'extra'  => false,
			),
		),
		'stage.version'            => array(
			'consumer' => 'stage',
			'source'   => 'from_org() of the stage of the code (Pro), the version of the signed line of the unit',
			'field'    => 'the version the package of wordpress.org is fetched in (its exact address); unknown fetches nothing',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => 64,
			),
		),
		'stage.state'              => array(
			'consumer' => 'stage',
			'source'   => 'state_of() of the stage of the code (Pro), the last state file of the group of a stage',
			'field'    => 'the state of a stage: its unit, the signed hash, its tree, the files to check with the size and SHA-256 the bytes checked are bound to (Codex round 1, A3) and how far, ready or refused; only ready lets the swap take it (branch 5)',
			'form'     => array(
				'type'  => 'json',
				'codec' => 'AB_MCP_Sync_Canon',
				'depth' => 8,
				'value' => array(
					'type'   => 'record',
					'fields' => array(
						'done'    => self::COUNT,
						'format'  => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'ab-code-stage/1' ),
						),
						'lint'    => array( 'type' => 'bool' ),
						'notes'   => array(
							'type'      => 'list',
							'empty'     => true,
							'item'      => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => 4096,
							),
							'unique'    => true,
							'max_items' => 20,
						),
						'refusal' => array(
							'type'     => 'record',
							'fields'   => array(
								'code'    => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => 64,
								),
								'line'    => array(
									'type'     => 'int',
									'digits'   => false,
									'min'      => 0,
									'max'      => null,
									'nullable' => true,
								),
								'message' => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => 4096,
								),
								'path'    => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => 4096,
									'nullable'  => true,
								),
							),
							'extra'    => false,
							'nullable' => true,
						),
						'seq'     => self::RUN,
						'signed'  => self::SHA256,
						'source'  => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'wordpress.org', 'packages' ),
						),
						'state'   => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
							'in'        => array( 'checking', 'ready', 'refused' ),
						),
						'todo'    => array(
							'type'      => 'list',
							'empty'     => true,
							'item'      => array(
								'type'   => 'record',
								'fields' => array(
									'path'   => array(
										'type'      => 'string',
										'empty'     => false,
										'max_bytes' => 4096,
									),
									'sha256' => self::SHA256,
									'size'   => self::COUNT,
								),
								'extra'  => false,
							),
							'unique'    => true,
							'max_items' => null,
						),
						'tree'    => array(
							'type'   => 'record',
							'fields' => array(
								'hash' => self::SHA256,
								'name' => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => 255,
								),
							),
							'extra'  => false,
						),
						'unit'    => array(
							'type'   => 'record',
							'fields' => array(
								'kind' => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => null,
									'in'        => array( 'plugin', 'theme' ),
								),
								'ref'  => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => 764,
								),
							),
							'extra'  => false,
						),
					),
					'extra'  => false,
				),
			),
		),
		'tmp.build_mtime'          => array(
			'consumer' => 'file_time',
			'source'   => 'AB_MCP_Protected_Store, in delete_path() by lstat() of the seam (Z8b branch 4, D4)',
			'field'    => 'mtime of a building folder of build_dir(), its age against TMP_AGE: past it, it goes with what is in it',
			'form'     => self::COUNT,
		),
		/* ------------------------------------------------------- budgets */
		'budget.max_packages'      => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::package_refusal()',
			'field'    => 'the filter ab_mcp_store_max_packages',
			'form'     => array(
				'type'   => 'int',
				'digits' => true,
				'min'    => 0,
				'max'    => null,
			),
		),
		'budget.max_bytes'         => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::package_refusal()',
			'field'    => 'the filter ab_mcp_store_max_bytes',
			'form'     => array(
				'type'   => 'int',
				'digits' => true,
				'min'    => 0,
				'max'    => null,
			),
		),
		'budget.max_exports'       => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::package_refusal()',
			'field'    => 'the filter ab_mcp_store_max_exports',
			'form'     => array(
				'type'   => 'int',
				'digits' => true,
				'min'    => 0,
				'max'    => null,
			),
		),
		'budget.declared'          => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Protected_Store, opening a group',
			'field'    => 'declared of the meta of a group (the bytes a package will hold)',
			'form'     => self::COUNT,
		),
		'budget.book_run'          => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::book(), release()',
			'field'    => 'the run of a booking, as its caller gives it',
			'form'     => self::RUN,
		),
		'budget.book_bytes'        => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::book()',
			'field'    => 'the bytes a run books, as its caller gives them',
			'form'     => self::COUNT,
		),
		'budget.free'              => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Protected_Store::free_space(), by free() of the seam',
			'field'    => 'the free bytes of the disk of the store (disk_free_space())',
			'form'     => array(
				'type' => 'number',
				'min'  => 0,
				'max'  => null,
			),
		),
		'budget.bookings'          => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Store_Budget::read_bookings()',
			'field'    => 'the file bookings.json: run => bytes, booked, user_id',
			'form'     => array(
				'type'   => 'json',
				'codec'  => 'json',
				'flags'  => 0,
				'object' => true,
				'depth'  => 4,
				'value'  => array(
					'type'  => 'map',
					'empty' => true,
					'key'   => self::RUN,
					'value' => array(
						'type'   => 'record',
						'fields' => array(
							'bytes'   => self::COUNT,
							'booked'  => self::COUNT,
							'user_id' => self::COUNT,
						),
						'extra'  => false,
					),
				),
			),
		),
		'backup.run'               => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Sync_Backup::group(), fits()',
			'field'    => 'the run of a backup, as the engine gives it (the run_id of its row)',
			'form'     => self::DB_RUN,
		),
		'budget.payload'           => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Sync_Backup::size_of()',
			'field'    => 'the bytes of a backup as written (null where it cannot be written as JSON)',
			'form'     => self::COUNT,
		),
		'budget.listing'           => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Protected_Store::stock()',
			'field'    => 'the names in an area, as its stock of groups is read for a budget',
			'form'     => self::NAMES,
		),
		'budget.held_names'        => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Protected_Store::held(), by scandir() of the seam',
			'field'    => 'the names in the folder of a group, as put() counts what it holds',
			'form'     => self::NAMES,
		),
		'budget.file_size'         => array(
			'consumer' => 'budget',
			'source'   => 'AB_MCP_Protected_Store::held(), by lstat() of the seam and the trailer of a gzip file',
			'field'    => 'the bytes of a file of a group: its size, of a gzip file the raw size its trailer names (ISIZE)',
			'form'     => self::COUNT,
		),
		/* -------- the run of the code and what it reads (Z8b branch 5) */
		'plan.code'                => array(
			'consumer' => 'code',
			'source'   => 'item() of the operations of the code (Pro), from the plan of the run (AB_MCP_Sync_Run::get())',
			'field'    => 'code of the plan of a run of the code: the packages of the environment of its report (the signed manifests), its packages of code, and each step of a unit: which unit, staged or swapped, made or replaced, its pair as planned, the unit of the staging site by its hash, whether its code runs here and whether the person released it (accept)',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'env'      => self::CODE_ENV,
					'packages' => array(
						'type'      => 'list',
						'empty'     => true,
						'item'      => self::PACKAGE,
						'unique'    => true,
						'max_items' => null,
					),
					'units'    => array(
						'type'      => 'list',
						'empty'     => false,
						'item'      => self::CODE_UNIT,
						'unique'    => false,
						'max_items' => null,
					),
				),
				'extra'  => false,
			),
		),
		'step.stage'               => array(
			'consumer' => 'code',
			'source'   => 'staged() of the operations of the code (Pro), from the journal of a step that stages a unit (steps.parts)',
			'field'    => 'the stage a step names: its unit, and the group, tree and hash of the stage in the protected store, where it came from and how large it is; what the check of the stage and the swap of the unit go on with',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'unit'  => array(
						'type'   => 'record',
						'fields' => array(
							'kind' => self::UNIT_KIND,
							'ref'  => self::UNIT_REF,
							'op'   => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => array( 'stage' ),
							),
						),
						'extra'  => false,
					),
					'stage' => self::STAGE_REF,
				),
				'extra'  => false,
			),
		),
		'step.swap'                => array(
			'consumer' => 'code',
			'source'   => 'journal_of() of the swap of the code (Pro; for back() and finding() of the operations of the code), from the journal of a swap step (steps.parts), as rename_marked() wrote it',
			'field'    => 'the rename a step names: its unit and its operation (swap, or remove), when it began, its target, the old version (null where the unit is made new) and the new one (null where it is removed), and the main files that ran at its begin; what its way back moves',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'unit'   => array(
						'type'   => 'record',
						'fields' => array(
							'kind' => self::UNIT_KIND,
							'ref'  => self::UNIT_REF,
							'op'   => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => self::RENAME_OPS,
							),
						),
						'extra'  => false,
					),
					'since'  => self::COUNT,
					'target' => array(
						'type'      => 'string',
						'empty'     => false,
						'max_bytes' => null,
					),
					'old'    => array( 'nullable' => true ) + self::SWAP_TREE,
					'new'    => array( 'nullable' => true ) + self::SWAP_TREE,
					'active' => array(
						'type'      => 'list',
						'empty'     => true,
						'item'      => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
						),
						'unique'    => true,
						'max_items' => null,
					),
				),
				'extra'  => false,
			),
		),
		'step.activation'          => array(
			'consumer' => 'code',
			'source'   => 'the journal of a step that activates or deactivates a plugin (Pro, Z8b branch 6; steps.parts), written before WordPress is asked to switch it; for the way back and the finding of the step',
			'field'    => 'the switch a step names: its unit and its operation (activate or deactivate), when it began, the main files it switches, and the main files that ran at its begin as read under the lock; what its way back switches again',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'unit'   => array(
						'type'   => 'record',
						'fields' => array(
							'kind' => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => array( 'plugin' ),
							),
							'ref'  => self::UNIT_NAME,
							'op'   => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => self::SWITCH_OPS,
							),
						),
						'extra'  => false,
					),
					'since'  => self::COUNT,
					'mains'  => array(
						'type'      => 'list',
						'empty'     => false,
						'item'      => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
						),
						'unique'    => true,
						'max_items' => null,
					),
					'active' => array(
						'type'      => 'list',
						'empty'     => true,
						'item'      => array(
							'type'      => 'string',
							'empty'     => false,
							'max_bytes' => null,
						),
						'unique'    => true,
						'max_items' => null,
					),
				),
				'extra'  => false,
			),
		),
		'step.theme_choice'        => array(
			'consumer' => 'code',
			'source'   => 'the journal of a step that chooses the theme that runs (Pro, Z8b branch 6; steps.parts), written before the theme is switched; for the way back and the finding of the step',
			'field'    => 'the choice a step names: its unit and its operation (theme_choice), when it began, the theme that ran at its begin with its parent (what its way back chooses again) and the theme it chooses with its parent',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'unit'  => array(
						'type'   => 'record',
						'fields' => array(
							'kind' => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => array( 'theme' ),
							),
							'ref'  => self::UNIT_NAME,
							'op'   => array(
								'type'      => 'string',
								'empty'     => false,
								'max_bytes' => null,
								'in'        => array( 'theme_choice' ),
							),
						),
						'extra'  => false,
					),
					'since' => self::COUNT,
					'old'   => self::THEME_PAIR,
					'new'   => self::THEME_PAIR,
				),
				'extra'  => false,
			),
		),
		'site.active_plugins'      => array(
			'consumer' => 'code',
			'source'   => 'active_plugins() of the swap of the code (Pro), the row of the option active_plugins unpacked without classes',
			'field'    => 'the main files of the plugins that run on this site: whether code of a unit runs (the release of its swap), and which of its main files run at the begin and at the end of a swap',
			'form'     => array(
				'type'  => 'map',
				'empty' => true,
				'key'   => self::COUNT,
				'value' => array(
					'type'      => 'string',
					'empty'     => false,
					'max_bytes' => null,
				),
			),
		),
		'site.theme'               => array(
			'consumer' => 'code',
			'source'   => 'theme() of the swap of the code (Pro), the rows of the options stylesheet and template',
			'field'    => 'the theme that runs on this site and its parent: whether code of a theme runs',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => 1024,
			),
		),
		'unit.version'             => array(
			'consumer' => 'code',
			'source'   => 'order() of the operations of the code (Pro), the version of a unit on the staging site (its signed line) and on this site (its line of the report, its head)',
			'field'    => 'a version as version_compare() is asked on it: whether the staging site has an older version than this site (no takeover goes down a version, E9)',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => 64,
				'pattern'   => '/^[0-9][0-9A-Za-z.+_-]*\z/',
			),
		),
		/* ------------------------------ the swap of a unit (Z8b branch 5) */
		'swap.opcache'             => array(
			'consumer' => 'code',
			'source'   => 'invalidate() of the swap of the code (Pro), the answer of AB_MCP_Own_Files::invalidate_opcache()',
			'field'    => 'whether a PHP file was taken out of OPcache: only invalidated or not_active let a swap of running code go on (Z13)',
			'form'     => array(
				'type'      => 'string',
				'empty'     => false,
				'max_bytes' => null,
				'in'        => array( 'invalidated', 'not_active', 'not_possible' ),
			),
		),
		'swap.probe'               => array(
			'consumer' => 'code',
			'source'   => 'reached() of the swap of the code (Pro), the answer of AB_MCP_Php_Probe::run() before a swap',
			'field'    => 'the rows of the test requests, each with its target and result: which targets were reached before a swap (Z14)',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'targets' => array(
						'type'      => 'list',
						'empty'     => false,
						'item'      => array(
							'type'   => 'record',
							'fields' => array(
								'target' => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => null,
								),
								'result' => array(
									'type'      => 'string',
									'empty'     => false,
									'max_bytes' => null,
									'in'        => array( 'ok', 'fatal', 'stopped', 'unreachable', 'not_probed' ),
								),
							),
							'extra'  => true,
						),
						'unique'    => false,
						'max_items' => null,
					),
				),
				'extra'  => true,
			),
		),
		'swap.lock'                => array(
			'consumer' => 'code',
			'source'   => 'AB_MCP_Change_Lock::held_elsewhere(), the row of the option of AB_MCP_Change_Lock as the table has it, past the cache (row()): the seconds of its value, split off by AB_MCP_Change_Lock::seconds()',
			'field'    => 'the time the lock for changes of the code was taken or last renewed: the seconds before the point of the value AB_MCP_Change_Lock::claim() and keep() write (seconds, a point and the id of the call), any other value as it stands: the time a refusal names where another holds it',
			'form'     => array(
				'type'   => 'int',
				'digits' => true,
				'min'    => 1,
				'max'    => null,
			),
		),
		'swap.prepare'             => array(
			'consumer' => 'code',
			'source'   => 'prepare() of the swap of the code (Pro), from its caller: the item of the step (item() of the operations of the code), the stage of its journal (staged()) and the time of the call',
			'field'    => 'what a swap is asked with: the run, the unit of the swap step, the packages of the environment of the report, the stage the journal of its stage step names, and when the swap has to be over (on the clock of the swap): whether prepare() takes any lock at all',
			'form'     => array(
				'type'   => 'record',
				'fields' => array(
					'run_id' => self::RUN,
					'unit'   => self::CODE_UNIT,
					'env'    => self::CODE_ENV,
					'stage'  => self::STAGE_REF,
					'until'  => array(
						'type' => 'number',
						'min'  => 0,
						'max'  => null,
					),
				),
				'extra'  => false,
			),
		),
		'read.until'               => array(
			'consumer' => 'code',
			'source'   => 'AB_MCP_Sync_Deadline::at(), from its caller: checked() of the swap of the code (Pro), until less keep (R12)',
			'field'    => 'the deadline of the readings of a swap after its test requests, a time of the clock of the budget (seconds, 0 or more): whether a reading of the stage and of the signed manifest takes its next step, or stops',
			'form'     => array(
				'type' => 'number',
				'min'  => 0,
				'max'  => null,
			),
		),
	);

	/**
	 * The value of an input in the form of its row, or null (unknown); null
	 * also for an id the table has not.
	 *
	 * @param string     $id       Row.
	 * @param mixed      $value    Value as read.
	 * @param mixed|null $deadline Null, or a deadline of AB_MCP_Sync_Deadline::at() (AB_MCP_Shape::read(); R12 of Z8b branch 5).
	 * @return mixed|null
	 */
	public static function read( $id, $value, $deadline = null ) {
		if ( ! is_string( $id ) || ! isset( self::TABLE[ $id ] ) ) {
			return null;
		}
		$read = AB_MCP_Shape::read( $value, self::TABLE[ $id ]['form'], $deadline );
		return null !== $read && self::bound( $id, $read ) ? $read : null;
	}

	/**
	 * Whether a value of the form of its row has, for its operation, the
	 * fields that operation needs, where a form alone binds no field to
	 * another (Z8b branch 6): a journal of a rename the side it moves
	 * (RENAME_SIDES), a unit of a plan of the code the hash of the version
	 * of the staging site its stage or swap brings over (SIGNED_STEPS); and
	 * of Z8b branch 7 every unit of the code a ref of its kind (named()).
	 * Any other row: true.
	 *
	 * @param string $id   Row.
	 * @param mixed  $read The value in the form of the row.
	 * @return bool
	 */
	private static function bound( $id, $read ) {
		if ( in_array( $id, array( 'step.stage', 'step.swap' ), true ) && ! self::named( $read['unit'] ) ) {
			return false;
		}
		if ( 'step.swap' === $id ) {
			foreach ( self::RENAME_SIDES[ $read['unit']['op'] ] as $side => $there ) {
				if ( $there === ( null === $read[ $side ] ) ) {
					return false;
				}
			}
			return true;
		}
		$units = 'plan.code' === $id ? $read['units'] : ( 'swap.prepare' === $id ? array( $read['unit'] ) : array() );
		foreach ( $units as $unit ) {
			if ( ! self::named( $unit ) || ( null === $unit['staging_hash'] && in_array( $unit['op'], self::SIGNED_STEPS, true ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a unit of the code has a ref of its kind (Z8b branch 7): a
	 * language file and a file of the uploads their path below the folder
	 * of their kind (NESTED_KINDS, UNIT_REF), any other kind one name
	 * (UNIT_NAME), never a path.
	 *
	 * @param array $unit kind and ref, in their forms.
	 * @return bool
	 */
	private static function named( array $unit ) {
		return in_array( $unit['kind'], self::NESTED_KINDS, true ) || null !== AB_MCP_Shape::read( $unit['ref'], self::UNIT_NAME );
	}
}
