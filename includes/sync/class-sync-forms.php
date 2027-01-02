<?php
/**
 * The forms of other plugins a page shows. What calls one goes only where the
 * call leads to the same form on both sites. A form of Contact Form 7 is an
 * object of the takeover itself (TYPE): a new one goes before what calls it,
 * where this site has a writer for its type; of the other plugins the takeover
 * brings none.
 *
 * A form of WPForms (WPFORMS) is one as well where its version Lite runs
 * (AB_MCP_Sync_Exclusions::owns_forms()). It is a post whose content is all of
 * it as JSON, with its own number in it, and what shows it names it by its
 * number alone: that number is a reference as any other, rewritten to the one
 * the form has here.
 *
 * A CALL is a shortcode or a block of PLUGINS. On each site it leads to an
 * entry of that plugin, or to none, found as the plugin itself finds it:
 * Contact Form 7 by the beginning of the hash, else the number, else the
 * title; every other one by the number. TWO ENTRIES ARE THE SAME FORM where
 * their number and the time they were made are the same: the copy is an image
 * of the live site, so what was there before the copy was made agrees in both,
 * also once it was renamed or edited, and what came later never does. A call by
 * the hash of Contact Form 7 leads to the same form as well where exactly one
 * form here has that hash and is the other side of the pair of that of the
 * copy; or, where nobody says what the call leads to on the copy (a package of
 * an assistant, an older copy), where exactly one form here has it. One by a
 * number that is a reference leads to the same form where the pair of that
 * number says so.
 *
 * A popup of Popup Maker (POPUPS) is asked for as a form is, by the number of
 * what opens it (opened()); a page can open one only where it is published here
 * and switched on (opens()). Popups that open by themselves hold nothing: no
 * page names them.
 *
 * Before any of that: the plugin of a call has to run here (runs()), or
 * visitors read the shortcode as text and the button opens nothing. Where it
 * does not, that alone is the reason, by the name of the plugin. A click that
 * turns it on brings the object after it (coming()); before the write each run
 * asks what runs then.
 *
 * An object of the copy goes where the object it is written over on this site
 * makes the very same call already, where the call leads to the same form
 * here, or where the form it names by its hash, or by a number that is a
 * reference, is created before it in the same run. Else it stays, also where a
 * call or its entry does not read.
 *
 * The copy sends with the line of an object each call and its entry there
 * (named(), field forms), to a live site that announced it takes them
 * (for_order()). Without them a call counts as one with no entry.
 *
 * Shortcodes are read as everywhere in the takeover
 * (AB_MCP_Sync_Refs::shortcode_units()): one written out as text ([[…]], or
 * in a code block, where the editor stores its bracket encoded) is no call.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-rows.php';

/**
 * Class AB_MCP_Sync_Forms
 */
final class AB_MCP_Sync_Forms {

	/** Contact Form 7, which finds a form by more than its number. */
	const CF7 = 'contact-form-7';

	/** The type of post of its forms. */
	const TYPE = 'wpcf7_contact_form';

	/** The type of post of the forms of WPForms, and its name in PLUGINS. */
	const WPFORMS = 'wpforms';

	/** Popup Maker, whose popups a page opens (opened()). */
	const POPUPS = 'popup-maker';

	/** Why a page stays for a popup: it is not here as the same one; it is, but does not open. Any other reason is a form. */
	const POPUP     = 'popup';
	const POPUP_OFF = 'popup_off';

	/** Why it stays for a form the next click brings, once this one turned its plugin on. Where the plugin of a call does not run here and no click turns it on, the reason is its name in PLUGINS. */
	const NEXT = 'next';

	/**
	 * The fields of a form of it the two sites are compared by, with its title:
	 * all that Contact Form 7 6.2.7 stores of one (WPCF7_ContactForm::save()),
	 * but what it notes by itself (AB_MCP_Sync_Exclusions::FORM_META_KEYS). Any
	 * other field is one of a service beside it, whose account or list each site
	 * has for itself: it keeps the form where it is.
	 */
	const FIELDS = array( '_form', '_mail', '_mail_2', '_messages', '_additional_settings', '_locale', '_hash' );

	/** The lines of its additional settings that keep it from sending messages. */
	const SILENT = array( 'demo_mode', 'skip_mail' );

	/** The columns of its row no comparison reads: the text of all its fields once more, for the search, and the address nobody opens. */
	const COLUMNS = array( 'post_content', 'post_name' );

	/** Where a mail address stands in angle brackets (seen()): in its two mails, and so in the text of all its fields. */
	const MAILS = array( 'post_content', '_mail', '_mail_2' );

	/**
	 * The types of post that are forms the takeover reads as objects, the one
	 * list: the fields the two sites are compared by with the row (any other
	 * that the plugin does not note by itself keeps the form where it is), the
	 * columns of the row no comparison reads, and where a mail address stands in
	 * angle brackets.
	 */
	const TYPES = array(
		self::TYPE    => array(
			'fields'  => self::FIELDS,
			'columns' => self::COLUMNS,
			'mails'   => self::MAILS,
		),
		self::WPFORMS => array(
			'fields'  => array(),
			'columns' => array( 'post_name' ),
			'mails'   => array(),
		),
	);

	/** The number of the entry of a call nobody names (judged()). */
	const UNNAMED = -1;

	/** The shortcode of its versions before 3.0, whose first attribute is a number of its own. */
	const CF7_OLD = 'contact-form';

	/**
	 * The plugins, the one list: their name, their main files (runs(); the paid
	 * version of WPForms has its own), their shortcodes, the first one by the
	 * name no other plugin gives one, their block with the
	 * attribute that names the form, what else a content that calls one holds
	 * (marks), and where an entry is: a type of post
	 * (its time is post_date_gmt), or a table with the column of its time and,
	 * where it has one, the column and the value of an entry in its trash.
	 */
	const PLUGINS = array(
		self::CF7      => array(
			'name'       => 'Contact Form 7',
			'files'      => array( 'contact-form-7/wp-contact-form-7.php' ),
			'shortcodes' => array( self::CF7, self::CF7_OLD ),
			'block'      => array( AB_MCP_Sync_Refs::FORM, 'id' ),
			'type'       => self::TYPE,
		),
		self::WPFORMS  => array(
			'name'       => 'WPForms',
			'files'      => array( 'wpforms-lite/wpforms.php', 'wpforms/wpforms.php' ),
			'shortcodes' => array( 'wpforms' ),
			'block'      => array( 'wpforms/form-selector', 'formId' ),
			'type'       => self::WPFORMS,
		),
		'forminator'   => array(
			'name'       => 'Forminator',
			'files'      => array( 'forminator/forminator.php' ),
			'shortcodes' => array( 'forminator_form' ),
			'type'       => 'forminator_forms',
		),
		'ninja-forms'  => array(
			'name'       => 'Ninja Forms',
			'files'      => array( 'ninja-forms/ninja-forms.php' ),
			'shortcodes' => array( 'ninja_form' ),
			'table'      => array( 'nf3_forms', 'created_at' ),
		),
		'fluentform'   => array(
			'name'       => 'Fluent Forms',
			'files'      => array( 'fluentform/fluentform.php' ),
			'shortcodes' => array( 'fluentform' ),
			'table'      => array( 'fluentform_forms', 'created_at' ),
		),
		'formidable'   => array(
			'name'       => 'Formidable Forms',
			'files'      => array( 'formidable/formidable.php' ),
			'shortcodes' => array( 'formidable' ),
			'table'      => array( 'frm_forms', 'created_at', 'status', 'trash' ),
		),
		'gravityforms' => array(
			'name'       => 'Gravity Forms',
			'files'      => array( 'gravityforms/gravityforms.php' ),
			'shortcodes' => array( 'gravityform' ),
			'table'      => array( 'gf_form', 'date_created', 'is_trash', '1' ),
		),
		self::POPUPS   => array(
			'name'       => 'Popup Maker',
			'files'      => array( 'popup-maker/popup-maker.php' ),
			'shortcodes' => array( 'popup_trigger', 'pum_sub_form' ),
			'marks'      => array( 'popmake-', 'openPopupId' ),
			'type'       => 'popup',
		),
	);

	/** The lock of an object that stays for a form: that of a number whose object is not the same one here, with the fact form. */
	const LOCK = '*:possible_reference';

	/** @var bool Whether the lines of this site name the calls of an object; false while it answers a live site that did not announce it takes them. */
	private static $named = true;

	/**
	 * Run something that reads this site for a live site that announced
	 * whether it takes the calls (AB_MCP_Sync_Order::FORMS). One that did not
	 * is of an older version, which has no form as an object: it is sent what
	 * it was sent before (AB_MCP_Sync_Exclusions::$forms).
	 *
	 * @param bool|null $open Whether it announced it; null where nobody asked it (a package of an assistant): the lines name no call then, and all else is read as this version does.
	 * @param callable  $run  What reads.
	 * @param string[]  $reads What it announced that it reads besides (AB_MCP_Sync_Order::READS); nobody else is sent that.
	 * @return mixed What it gives.
	 */
	public static function for_order( $open, callable $run, array $reads = array() ) {
		$was                           = array( self::$named, AB_MCP_Sync_Exclusions::$forms, AB_MCP_Sync_Types::$answers, AB_MCP_Sync_Exclusions::$reads );
		self::$named                   = true === $open;
		AB_MCP_Sync_Exclusions::$forms = false !== $open;
		AB_MCP_Sync_Types::$answers    = true;
		AB_MCP_Sync_Exclusions::$reads = true === $open ? $reads : array();
		try {
			return $run();
		} finally {
			list( self::$named, AB_MCP_Sync_Exclusions::$forms, AB_MCP_Sync_Types::$answers, AB_MCP_Sync_Exclusions::$reads ) = $was;
		}
	}

	/**
	 * Whether what is read now goes to a live site that announced what it takes:
	 * only then a line may say what an older version does not know and refuses
	 * the whole package for. Not so in a package of an assistant.
	 *
	 * @return bool
	 */
	public static function announced() {
		return self::$named;
	}

	/**
	 * An object as a live site of an older version is sent it, so that what
	 * such a version noted as the base of a pair can be compared with it
	 * (AB_MCP_Sync_Canon::is_at()). None while the lines name no call: who did
	 * not announce that it takes those does not take this either.
	 *
	 * @param callable $read What reads it.
	 * @return mixed What it gives, null for none.
	 */
	public static function as_before( callable $read ) {
		return self::$named ? self::for_order( false, $read ) : null;
	}

	/**
	 * Whether a post is a form the takeover reads as one: of TYPES, and not for
	 * a live site of an older version (for_order()).
	 *
	 * @param mixed $type Its type.
	 * @return bool
	 */
	public static function is( $type ) {
		return is_string( $type ) && isset( self::TYPES[ $type ] ) && AB_MCP_Sync_Exclusions::owns_forms( $type );
	}

	/**
	 * Whether this account may do something with a form, as its plugin says it:
	 * WPForms gives nobody a right to its posts (map_meta_cap) and asks one of
	 * its own.
	 *
	 * @param string $type Its type.
	 * @param string $cap  The right by its name in WPForms.
	 * @param int    $id   The form.
	 * @return bool|null Null for a type whose posts have the rights of WordPress.
	 */
	public static function may( $type, $cap, $id = 0 ) {
		return self::WPFORMS === $type && self::is( $type ) && function_exists( 'wpforms_current_user_can' ) ? (bool) wpforms_current_user_can( $cap, (int) $id ) : null;
	}

	/**
	 * What names a form beside its type (the field theme of its identity), so
	 * that one of the same title made on the other site is another one: its
	 * hash; or, of WPForms, which has none, its number and the time it was made
	 * (same()).
	 *
	 * @param int     $id   Its number.
	 * @param array   $row  Its row.
	 * @param array[] $meta Its meta rows.
	 * @return string
	 */
	public static function name( $id, array $row, array $meta ) {
		if ( self::WPFORMS === $row['post_type'] ) {
			return (int) $id . ':' . AB_MCP_Sync_Rows::modified_at( $row['post_date_gmt'] );
		}
		$hash = '';
		foreach ( $meta as $one ) {
			$hash = '_hash' === $one['key'] && self::is_hash( $one['value'] ) ? $one['value'] : $hash;
		}
		return $hash;
	}

	/**
	 * The hash by which a line names a form of Contact Form 7; '' for any other.
	 *
	 * @param array $line A line of an inventory or a package.
	 * @return string
	 */
	public static function hash_of( array $line ) {
		$name = AB_MCP_Sync_Post_Writer::bytes( $line['identity']['theme'] ?? '' );
		return self::is_hash( $name ) ? $name : '';
	}

	/**
	 * The canonical form of a form of WPForms, from the JSON its row holds: its
	 * values, without its own number (each site has its own); the page a
	 * confirmation leads to as a reference; and the order of everything WPForms
	 * numbers (order()). One tied to an account of the site, or that takes
	 * payments, is locked: the account is that of the site.
	 *
	 * @param string $type The type of the post.
	 * @param string $raw  Its content as stored.
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @return array|string|null Null for a post of another type.
	 */
	public static function form( $type, $raw, array $ctx, array &$acc ) {
		if ( self::WPFORMS !== $type || ! self::is( $type ) ) {
			return null;
		}
		$form = json_decode( (string) $raw );
		if ( ! is_object( $form ) ) {
			AB_MCP_Sync_Canon::lock( $acc, 'post', 'unreadable_value', 'post_content' );
			return (string) $raw;
		}
		foreach ( self::accounts( $form ) as $at ) {
			AB_MCP_Sync_Canon::lock( $acc, 'post', 'meta_without_rule', 'post_content.' . $at );
		}
		unset( $form->id );
		return array(
			'~s' => array(
				array(
					'~json' => 'wp_json_encode',
					'v'     => AB_MCP_Sync_Refs::tree( $form, self::pages( $form ), $ctx, $acc, 'post_content' ),
					'order' => self::order( $form ),
				),
			),
		);
	}

	/**
	 * The same JSON as it is stored on the site it goes to: its addresses and
	 * the page of a confirmation those of that site; byte for byte where nothing
	 * changes, else as WPForms writes it (wp_json_encode()).
	 *
	 * @param string $type The type of the post.
	 * @param string $raw  Its content as stored.
	 * @param array  $plan AB_MCP_Sync_Refs::plan().
	 * @return array|null As AB_MCP_Sync_Refs::rewrite_content(); null for a post of another type.
	 */
	public static function rewritten( $type, $raw, array $plan ) {
		if ( self::WPFORMS !== $type ) {
			return null;
		}
		$form            = json_decode( (string) $raw );
		$changed         = false;
		$plan['missing'] = is_object( $form ) ? array() : array( array( 'space' => 'value', 'id' => 0 ) );
		$new             = is_object( $form ) ? AB_MCP_Sync_Refs::rewrite_tree( $form, self::pages( $form ), $plan, $changed ) : null;
		return array(
			'content' => $changed ? AB_MCP_Sync_Json::encode( $new, 'wp_json_encode' ) : (string) $raw,
			'changed' => $changed,
			'missing' => $plan['missing'],
		);
	}

	/**
	 * The JSON of a form of WPForms with the number it has here in it, as WPForms
	 * writes one: what a visitor sends goes to the form that number names.
	 *
	 * @param string $type The type of the post.
	 * @param string $raw  Its content.
	 * @param int    $id   Its number here; 0 for one that is to get its number yet, which names no form.
	 * @return string|null Null for a post of another type, or one that does not read.
	 */
	public static function numbered_as( $type, $raw, $id ) {
		$form = self::WPFORMS === $type ? json_decode( (string) $raw ) : null;
		if ( ! is_object( $form ) ) {
			return null;
		}
		$form->id = is_int( $form->id ?? null ) ? (int) $id : (string) (int) $id;
		return AB_MCP_Sync_Json::encode( $form, 'wp_json_encode' );
	}

	/**
	 * Whether the JSON of a form of WPForms names the number it has here.
	 *
	 * @param string $type The type of the post.
	 * @param string $raw  Its content as stored.
	 * @param int    $id   Its number here.
	 * @return bool False for a post of another type.
	 */
	public static function names_itself( $type, $raw, $id ) {
		$form = self::WPFORMS === $type ? json_decode( (string) $raw ) : null;
		return is_object( $form ) && is_scalar( $form->id ?? null ) && (string) $form->id === (string) (int) $id;
	}

	/**
	 * Where a form of WPForms leads to a page once it is sent (its confirmation
	 * of the type page): the paths of their numbers. The number of one of
	 * another type is left over from before, and leads nowhere.
	 *
	 * @param object $form Its JSON.
	 * @return array<string,true>
	 */
	private static function pages( $form ) {
		$out = array();
		foreach ( (array) ( $form->settings->confirmations ?? array() ) as $key => $one ) {
			$page = $one->page ?? null;
			if ( 'page' === ( $one->type ?? null ) && is_scalar( $page ) && ctype_digit( (string) $page ) ) {
				$out[ 'settings.confirmations.' . $key . '.page' ] = true;
			}
		}
		return $out;
	}

	/**
	 * What of a form of WPForms belongs to an account of its site: a service it
	 * is connected with (the builder leaves an empty entry, or __lock__, for one
	 * that is not), and a way to pay that is switched on.
	 *
	 * @param object $form Its JSON.
	 * @return string[] Their paths.
	 */
	private static function accounts( $form ) {
		$out = array();
		foreach ( (array) ( $form->providers ?? array() ) as $name => $one ) {
			if ( array() !== array_diff_key( (array) $one, array( '__lock__' => true ) ) ) {
				$out[] = 'providers.' . $name;
			}
		}
		foreach ( (array) ( $form->payments ?? array() ) as $name => $one ) {
			$one = json_decode( (string) wp_json_encode( array( $one ) ), true );
			array_walk_recursive(
				$one,
				static function ( $value, $key ) use ( &$out, $name ): void {
					if ( 0 === strpos( (string) $key, 'enable' ) && ! empty( $value ) ) {
						$out[] = 'payments.' . $name;
					}
				}
			);
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The order of what WPForms numbers in a form (its fields, the choices of
	 * one, its notifications and confirmations): JSON has it as an object by
	 * those numbers, whose order a person changes and a visitor sees, while a
	 * canonical form sorts the keys of an object.
	 *
	 * @param mixed  $value Its JSON, or a part of it.
	 * @param string $path  Where that stands.
	 * @return array<string,string[]> By path the numbers in their order.
	 */
	private static function order( $value, $path = '' ) {
		$keys = is_object( $value ) ? array_map( 'strval', array_keys( get_object_vars( $value ) ) ) : array();
		$out  = array() === array_filter( $keys, 'ctype_digit' ) ? array() : array( $path => $keys );
		foreach ( is_object( $value ) || is_array( $value ) ? (array) $value : array() as $key => $one ) {
			$out += self::order( $one, $path . '.' . $key );
		}
		return $out;
	}

	/**
	 * A column or field of a post as the checks read it: in the MAILS of a form
	 * an address in angle brackets ("Name <name@domain>", "<[your-email]>") is
	 * the address of a mail, never a tag of HTML, so it stands without them; the
	 * JSON of a form of WPForms unpacked, for its HTML has its quotes escaped. Only
	 * for a check; what is compared and written is the value as stored. The one
	 * place for the three that check: reading, packing and taking over.
	 *
	 * @param mixed  $type  The type of the post.
	 * @param string $field Column, or key of the field.
	 * @param mixed  $raw   As stored.
	 * @return mixed
	 */
	public static function seen( $type, $field, $raw ) {
		if ( is_string( $raw ) && self::WPFORMS === $type && 'post_content' === $field && self::is( $type ) ) {
			$read = json_decode( $raw, true );
			return is_array( $read ) ? $read : $raw;
		}
		if ( ! self::is( $type ) || ! in_array( $field, self::TYPES[ $type ]['mails'], true ) || ! is_string( $raw ) ) {
			return $raw;
		}
		$plain = static fn( $text ) => is_string( $text ) ? (string) preg_replace( '/<([^\s<>@"\'=\/]+@[^\s<>@"\'=\/]+|\[[^\s<>\[\]"\'=\/]+\])>/', ' $1 ', $text ) : $text;
		if ( ! is_serialized( $raw ) ) {
			return $plain( $raw );
		}
		$read = AB_MCP_Sync_Canon::unserialized( $raw );
		if ( ! $read['ok'] || ! is_array( $read['value'] ) ) {
			return $raw;
		}
		array_walk_recursive(
			$read['value'],
			static function ( &$one ) use ( $plain ): void {
				$one = $plain( $one );
			}
		);
		return serialize( $read['value'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- for the checks, which unpack it again.
	}

	/**
	 * Whether a form sends no messages, by its additional settings as Contact
	 * Form 7 reads them (WPCF7_ContactForm::is_true()): the first line of a name.
	 *
	 * @param mixed $settings Its field _additional_settings.
	 * @return bool
	 */
	public static function silent( $settings ) {
		foreach ( self::SILENT as $name ) {
			if ( 1 === preg_match( '/^' . $name . '[\t ]*:(.*)$/m', str_replace( "\r", '', is_string( $settings ) ? $settings : '' ), $is ) && in_array( trim( $is[1] ), array( 'on', 'true', '1' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What WPForms Lite sends once a visitor sent a form: its first notification,
	 * where the form has them switched on, this one is not off, and it has an
	 * address (WPForms_Process::entry_email(), 2.0.6).
	 *
	 * @param mixed $form Its JSON, as stored or unpacked (arrays).
	 * @return array|null The notification; null for a form that sends none.
	 */
	public static function mail_of( $form ) {
		$form = is_string( $form ) ? json_decode( $form, true ) : $form;
		$all  = empty( $form['settings']['notification_enable'] ) ? null : $form['settings']['notifications'] ?? null;
		$one  = is_array( $all ) ? reset( $all ) : null;
		return is_array( $one ) && ( ! isset( $one['enable'] ) || 0 !== (int) $one['enable'] ) && ! empty( $one['email'] ) ? $one : null;
	}

	/**
	 * Whether a form sends no messages, by its type: one of Contact Form 7 by its
	 * additional settings (silent()), one of WPForms by its notifications
	 * (mail_of()).
	 *
	 * @param string $type     Its type.
	 * @param mixed  $content  The content of its post.
	 * @param mixed  $settings Its field _additional_settings.
	 * @return bool
	 */
	private static function sends_none( $type, $content, $settings ) {
		return self::WPFORMS === $type ? null === self::mail_of( $content ) : self::silent( $settings );
	}

	/**
	 * The field silent of the line of a form that sends no messages: its title.
	 *
	 * @param array   $row  The row of the post.
	 * @param array[] $meta Its meta rows.
	 * @return array{silent?:string[]}
	 */
	public static function quiet( array $row, array $meta ) {
		$own = array_column( $meta, 'value', 'key' );
		return self::$named && self::is( $row['post_type'] ) && self::sends_none( $row['post_type'], $row['post_content'] ?? '', $own['_additional_settings'] ?? '' ) ? array( 'silent' => array( (string) $row['post_title'] ) ) : array();
	}

	/**
	 * Why a form that sends no messages on the copy stays there, where the one
	 * here sends them, or is new.
	 *
	 * @param string $title Its title.
	 * @param string $type  Its type.
	 * @return string
	 */
	public static function silent_text( $title, $type = self::TYPE ) {
		if ( self::WPFORMS === $type ) {
			/* translators: %s: the title of a form. Settings → Notifications: a tab of the builder of WPForms and its section, as the plugin names them in this language. «Put this state live» is the button of this page. */
			return sprintf( __( 'The form “%s” stays on the copy, because it is set there to send no notifications. Switch them on in the form there and make sure they have an address (Settings → Notifications). Then click Put this state live again.', 'alphabridge-mcp' ), $title );
		}
		/* translators: %s: the title of a form. Additional Settings: a tab of Contact Form 7, as the plugin names it in this language. «Put this state live» is the button of this page. */
		return sprintf( __( 'The form “%s” stays on the copy, because it is set there to send no messages (demo_mode or skip_mail under Additional Settings). Take that line out on the copy, then click Put this state live again.', 'alphabridge-mcp' ), $title );
	}

	/**
	 * What a refusal keeps of such a form, for silent_text().
	 *
	 * @param string $title Its title.
	 * @param string $type  Its type.
	 * @return array{silent:string,type?:string}
	 */
	public static function silent_facts( $title, $type ) {
		return array( 'silent' => (string) $title ) + ( self::TYPE === $type ? array() : array( 'type' => (string) $type ) );
	}

	/**
	 * Where the messages of forms go once a run wrote them, as the writer of
	 * their type says it of each line of the packages of a report (mails(); one
	 * without it, or none, says nothing). Reads only.
	 *
	 * @param string            $report_hash The report.
	 * @param array<string,int> $forms       Their numbers on the copy => the form here, 0 for a new one.
	 * @return array<int,array{name:string,to:string[],stays:bool,type?:string,live?:int}> stays: the addresses are those of this site, not of the copy; of one form both can stand. With it its type and its number here, for the way to it (AB_MCP_Put_Live_Way::form()).
	 */
	public static function mails( $report_hash, array $forms ) {
		if ( array() === $forms ) {
			return array();
		}
		$types = array_filter(
			array_keys( self::TYPES ),
			static function ( string $type ): bool {
				$w = AB_MCP_Sync_Engine::writer( 'post', $type );
				return null !== $w && method_exists( $w, 'mails' );
			}
		);
		$ids   = array() === $types ? array() : AB_MCP_Sync_Import::own_for( (string) $report_hash );
		$out   = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$taken = 'objects' === AB_MCP_Sync_Import::purpose_of( $id ) ? AB_MCP_Sync_Import::taken( $id, 'objects' ) : null;
			foreach ( is_array( $taken ) ? (array) $taken['lines'] : array() as $line ) {
				$type = is_array( $line ) ? (string) ( $line['identity']['post_type'] ?? '' ) : '';
				$ref  = in_array( $type, $types, true ) ? AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) : '';
				if ( isset( $forms[ $ref ] ) ) {
					$w           = AB_MCP_Sync_Engine::writer( 'post', $type );
					$here        = array( 'type' => $type, 'live' => (int) $forms[ $ref ] );
					$out[ $ref ] = array_map( static fn( array $one ): array => empty( $one['stays'] ) ? $one : $one + $here, (array) $w::mails( $line, $forms[ $ref ] ) );
				}
			}
		}
		ksort( $out );
		return array_merge( array(), ...array_values( $out ) );
	}

	/**
	 * Whether contents call a form of this site, by its shortcode or its block.
	 *
	 * @param string[] $texts The contents.
	 * @param int      $id    The form.
	 * @param string   $type  Its type.
	 * @return bool
	 */
	public static function called( array $texts, $id, $type = self::TYPE ) {
		foreach ( self::calls( $texts ) as $call ) {
			if ( $type === ( self::PLUGINS[ $call[0] ]['type'] ?? null ) && ( self::entry( $call )[0] === (int) $id || in_array( (int) $id, $call['block'] ?? array(), true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The field forms of a line: each call of the contents of an object with
	 * its entry on this site. One by the hash of Contact Form 7 is noted as a
	 * reference to that form as well, as the number of its block is
	 * (AB_MCP_Sync_Refs::BLOCKS): the form goes before what calls it. The call
	 * itself stays as it is written.
	 *
	 * @param string[] $texts The contents (post_content, texts_of_widget()).
	 * @param array    $acc   Accumulator (refs).
	 * @param string   $at    Where they stand.
	 * @return string[] Each a list as AB_MCP_Sync_Canon::encode() writes it: plugin, id, title, number and time of the entry (0 for none; of a form that is gone the number of its block, without a time).
	 */
	public static function named( array $texts, array &$acc, $at ) {
		$out = array();
		foreach ( AB_MCP_Sync_Exclusions::$forms ? self::calls( $texts ) : array() as $call ) {
			$entry = self::entry( $call );
			if ( $entry[0] > 0 && self::hashed( $call ) && ! in_array( array( 'post', $entry[0] ), array_map( static fn( array $ref ): array => array( $ref['space'], $ref['id'] ?? 0 ), $acc['refs'] ), true ) ) {
				$acc['refs'][] = array(
					'space'    => 'post',
					'id'       => $entry[0],
					'at'       => $at . ':shortcode:' . self::CF7 . '.id',
					'strength' => 'strong',
				);
			}
			// Of a form that is gone the number its block still has.
			$numbers = $entry[0] > 0 || empty( $call['block'] ) ? array( $entry ) : array_map( static fn( int $id ): array => array( $id, 0 ), array_values( array_unique( $call['block'] ) ) );
			foreach ( self::$named ? $numbers : array() as $number ) {
				$out[] = AB_MCP_Sync_Canon::encode( array_merge( array_slice( $call, 0, 3 ), $number ) );
			}
		}
		return $out;
	}

	/**
	 * The texts of a widget that WordPress shows as contents
	 * (AB_MCP_Sync_Refs::WIDGETS).
	 *
	 * @param string $base     The widget (text, block, …).
	 * @param mixed  $settings Its settings, unpacked.
	 * @return string[]
	 */
	public static function texts_of_widget( $base, $settings ) {
		if ( 'wpforms-widget' === $base && AB_MCP_Sync_Exclusions::$forms ) {
			// The widget of WPForms itself shows one form, as its shortcode does.
			return empty( $settings['form_id'] ) || ! is_scalar( $settings['form_id'] ) ? array() : array( '[wpforms id="' . (int) $settings['form_id'] . '"]' );
		}
		$fields = array_keys( AB_MCP_Sync_Refs::WIDGETS[ $base ] ?? array(), 'content', true );
		return array_values( array_filter( array_intersect_key( is_array( $settings ) ? $settings : array(), array_flip( $fields ) ), 'is_string' ) );
	}

	/**
	 * Whether an object of the copy stays there for a form it shows, and which
	 * of its forms are here already.
	 *
	 * @param string[]          $there The field forms of its line.
	 * @param string[]          $here  That of the object it would be written over on this site; none for a new one.
	 * @param array<int,int>    $pairs The numbers of the forms of TYPES on the copy that have an active pair => their number here.
	 * @param array<int,string> $made  The numbers of those the same run creates before it => their hash, '' for none.
	 * @param array<string,string> $on   The plugins that do not run here and that the click turns on before it (coming()); none for a run, which asks what runs now.
	 * @param array<int,string> $soon  As $made, of those the next click creates, once their plugin runs here.
	 * @return array{held:array[],free:int[],plugins?:array<string,string>,why?:string|true,popup?:int} held: the calls that hold it, each as read() gives it, without a plugin where it does not read; free: the numbers there of the forms of TYPES it waits for no more; plugins: those of $on it goes after; popup: with POPUP_OFF the number here of the first popup that does not open; why: what holds it, where something does, a plugin that does not run here (its name in PLUGINS) before a form (true) before a popup that is missing (POPUP) before one that does not open (POPUP_OFF) before a form the next click brings (NEXT).
	 */
	public static function judged( array $there, array $here, array $pairs, array $made, array $on = array(), array $soon = array() ) {
		$out  = array(
			'held' => array(),
			'free' => array(),
		);
		$why   = array();
		$same  = array();
		$popup = 0;
		foreach ( $here as $text ) {
			$call = self::read( $text );
			if ( null !== $call ) {
				$same[ self::key( $call ) ] = true;
			}
		}
		foreach ( $there as $text ) {
			$call = self::read( $text );
			// [contact-form] without a number is the shortcode of another plugin.
			$off = null !== $call && '~0' !== $call[1] && ! isset( $same[ self::key( $call ) ] ) && ! self::runs( $call[0] );
			if ( $off && isset( $on[ $call[0] ] ) ) {
				$out['plugins'][ $call[0] ] = $on[ $call[0] ];
			}
			if ( null === $call ) {
				$out['held'][] = array( '?', '', '', 0, 0 );
				$why[]         = true;
			} elseif ( $off && ! isset( $on[ $call[0] ] ) ) {
				$out['held'][] = $call;
				$why[]         = $call[0];
			} elseif ( isset( $same[ self::key( $call ) ] ) || self::same( $call, $pairs ) ) {
				// The number of a post: that of a form of another plugin can be one of a table of its own.
				$out['free'] = array_merge( $out['free'], isset( self::TYPES[ self::PLUGINS[ $call[0] ]['type'] ?? '' ] ) && $call[3] > 0 ? array( $call[3] ) : array() );
			} elseif ( ! self::before( $call, $made ) ) {
				$out['held'][] = $call;
				$is            = $off && self::before( $call, $soon ) ? self::NEXT : self::why( $call );
				$why[]         = $is;
				$popup         = 0 === $popup && self::POPUP_OFF === $is ? self::entry( $call )[0] : $popup;
			}
		}
		if ( array() !== $why ) {
			$first      = array_filter( array_merge( array_keys( self::PLUGINS ), array( true, self::POPUP, self::POPUP_OFF, self::NEXT ) ), static fn( $one ): bool => in_array( $one, $why, true ) );
			$out['why'] = reset( $first );
			$out       += self::POPUP_OFF === $out['why'] ? array( 'popup' => $popup ) : array();
		}
		return $out;
	}

	/**
	 * Whether a plugin of PLUGINS runs on this site: its shortcode is there, or
	 * its type of post, whatever its folder is called; or WordPress loads one
	 * of its main files from the next request on, as after a run that turned it
	 * on in this one. The type of Popup Maker has a name any plugin can give one.
	 *
	 * @param string $plugin Its name in PLUGINS.
	 * @return bool
	 */
	public static function runs( $plugin ) {
		$of = self::PLUGINS[ $plugin ];
		return shortcode_exists( $of['shortcodes'][0] ) || ( self::POPUPS !== $plugin && post_type_exists( $of['type'] ?? '' ) )
			|| array() !== array_intersect( array_map( static fn( string $main ): string => WP_PLUGIN_DIR . '/' . $main, $of['files'] ), wp_get_active_and_valid_plugins() );
	}

	/**
	 * The plugins of PLUGINS a click of this site turns on or brings running,
	 * as the report says it (pro of AB_MCP_Transfer::why_stays()): its part code
	 * goes before what shows their forms. None without an entrance.
	 *
	 * @param array[] $entries The entries of the environment.
	 * @return array<string,string> Their names there => the key of the entry in the list of a click.
	 */
	public static function coming( array $entries ) {
		$out = array();
		foreach ( class_exists( 'AB_MCP_Put_Live', false ) && null !== AB_MCP_Put_Live::admitted() ? $entries : array() as $entry ) {
			$on = 'plugin' === ( $entry['subtype'] ?? null ) && ( 'create' === $entry['action'] || 'changed_on_staging' === ( $entry['parts']['activation'] ?? null ) );
			if ( ! $on || 'pro' !== AB_MCP_Transfer::why_stays( $entry, AB_MCP_Transfer::stayed( $entry ) ) ) {
				continue;
			}
			$mains = array_map( static fn( $main ): string => $entry['ref'] . '/' . $main, (array) ( $entry['staging']['active'] ?? array() ) );
			foreach ( self::PLUGINS as $plugin => $of ) {
				if ( array() !== array_intersect( $of['files'], $mains ) ) {
					$out[ $plugin ] = 'plugin|' . $entry['ref'];
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a form of TYPES is one of a plugin a click turns on (coming()).
	 *
	 * @param string               $type Its type.
	 * @param array<string,string> $on   coming().
	 * @return bool
	 */
	public static function waits_for_plugin( $type, array $on ) {
		return array() !== array_filter( array_intersect_key( self::PLUGINS, $on ), static fn( array $of ): bool => ( $of['type'] ?? null ) === $type );
	}

	/**
	 * What a call that holds an object is: that of a form (true), of a popup
	 * that is not here (POPUP), or of one that is and does not open
	 * (POPUP_OFF); where nobody names the one on the copy, that of its number.
	 *
	 * @param array $call As read() gives it.
	 * @return string|true
	 */
	private static function why( array $call ) {
		if ( self::POPUPS !== $call[0] ) {
			return true;
		}
		$entry = self::entry( $call );
		$here  = $entry[0] > 0 && ( self::UNNAMED === $call[3] || $entry === array( $call[3], $call[4] ) );
		return $here && ! self::opens( $entry[0] ) ? self::POPUP_OFF : self::POPUP;
	}

	/**
	 * Whether a popup of this site opens where something calls it: it is
	 * published and not switched off (PUM_Model_Popup::is_enabled(), 1.25.1,
	 * which switches one on that lacks the field).
	 *
	 * @param int $id The popup.
	 * @return bool
	 */
	private static function opens( $id ) {
		$row = AB_MCP_Sync_Rows::post( $id );
		$own = array_column( (array) AB_MCP_Sync_Rows::meta( 'post', $id ), 'value', 'key' );
		return is_array( $row ) && 'publish' === $row['post_status'] && ( '' === (string) ( $own['enabled'] ?? '' ) || 0 !== (int) $own['enabled'] );
	}

	/**
	 * Whether a call leads to the same form on both sites (see the top).
	 *
	 * @param array          $call  As read() gives it.
	 * @param array<int,int> $pairs See judged().
	 * @return bool
	 */
	private static function same( array $call, array $pairs ) {
		$entry = self::entry( $call );
		if ( $entry[0] > 0 && $entry[1] > 0 && array( $call[3], $call[4] ) === $entry ) {
			return self::POPUPS !== $call[0] || self::opens( $entry[0] );
		}
		$id = self::referred( $call );
		if ( $id > 0 ) {
			$to = (int) ( $pairs[ $id ] ?? 0 );
			return $to > 0 && AB_MCP_Sync_Rows::form_post( self::WPFORMS, 'number', $to )[0] === $to;
		}
		$here = self::hashed( $call ) ? (array) AB_MCP_Sync_Rows::forms_with( $call[1] ) : array();
		return 1 === count( $here ) && ( self::UNNAMED === $call[3] || (int) ( $pairs[ $call[3] ] ?? 0 ) === $here[0] );
	}

	/**
	 * Whether the form a call names by its hash is created before it in the same
	 * run, and will be the only one here with that hash; or the one it names by a
	 * number that is a reference.
	 *
	 * @param array             $call As read() gives it.
	 * @param array<int,string> $made See judged().
	 * @return bool
	 */
	private static function before( array $call, array $made ) {
		$id = self::referred( $call );
		if ( $id > 0 ) {
			return isset( $made[ $id ] );
		}
		if ( ! self::hashed( $call ) ) {
			return false;
		}
		$fits = array_filter( $made, static fn( $hash ): bool => 0 === strpos( (string) $hash, $call[1] ) );
		return 1 === count( $fits ) && ( self::UNNAMED === $call[3] || isset( $fits[ $call[3] ] ) ) && array() === AB_MCP_Sync_Rows::forms_with( $call[1] );
	}

	/**
	 * The number by which a call refers to its form: that of WPForms, unless
	 * for a live site of an older version (AB_MCP_Sync_Refs::of()). It is the one on
	 * the copy, also where nobody names the entry it leads to.
	 *
	 * @param array $call Call.
	 * @return int 0 for a call that refers to none by its number.
	 */
	private static function referred( array $call ) {
		return self::WPFORMS === $call[0] && AB_MCP_Sync_Exclusions::$forms && 1 === preg_match( '/^[1-9][0-9]{0,17}\z/', $call[1] ) ? (int) $call[1] : 0;
	}

	/**
	 * Whether a reference is that of a call of WPForms in a field of a post (a
	 * text of ACF, a page of Elementor), where nobody asks whether its form is
	 * the same on both sites: it holds nothing, and its number is rewritten only
	 * where its form has a pair or goes before it.
	 *
	 * @param mixed $at Where it stands.
	 * @return bool
	 */
	public static function in_field( $at ) {
		return AB_MCP_Sync_Refs::names_form( $at ) && 0 === strpos( $at, 'meta:' );
	}

	/**
	 * Whether a call names its form by the beginning of its hash, as
	 * wpcf7_get_contact_form_by_hash() takes one.
	 *
	 * @param array $call Call.
	 * @return bool
	 */
	private static function hashed( array $call ) {
		return self::CF7 === $call[0] && self::is_hash( $call[1] );
	}

	/**
	 * Whether a value is a hash of Contact Form 7, or its beginning long enough
	 * to find a form by.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_hash( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{7,}\z/', $value );
	}

	/**
	 * The same asked of the contents of a package, before the first write and
	 * right before the write of an object: also where its line names no call,
	 * as that of an older copy, and for what the report did not hold back.
	 *
	 * @param array           $line    The line of the package.
	 * @param string          $kind    Its kind.
	 * @param string|int|null $live_id The object here, null for a new one.
	 * @param array           $ctx     The context of the run: its source and map, and before the first write forms, the forms it creates (made of judged()).
	 * @return WP_Error|null
	 */
	public static function refusal( array $line, $kind, $live_id, array $ctx ) {
		if ( isset( self::TYPES[ (string) ( $line['identity']['post_type'] ?? '' ) ] ) ) {
			return self::silenced( $line, $live_id );
		}
		$calls = self::calls( self::texts( $line, $kind ) );
		if ( array() === $calls ) {
			return null;
		}
		$known = array();
		foreach ( (array) ( $line['forms'] ?? array() ) as $text ) {
			$call = self::read( $text );
			if ( null !== $call ) {
				$known[ self::key( $call ) ] = $text;
			}
		}
		$there = array_map( static fn( array $call ): string => $known[ self::key( $call ) ] ?? AB_MCP_Sync_Canon::encode( array_merge( array_slice( $call, 0, 3 ), array( self::UNNAMED, 0 ) ) ), $calls );
		$of    = null === $live_id ? null : AB_MCP_Sync_Db_Kinds::for_pair( $kind );
		$here  = null === $of ? array() : $of->canonical( array( 'kind' => $kind, 'ref' => (string) $live_id, 'source' => $ctx['source'] ) );
		$read  = self::judged( $there, is_array( $here ) ? (array) ( $here['forms'] ?? array() ) : array(), (array) ( $ctx['map']['post'] ?? array() ), (array) ( $ctx['forms'] ?? array() ) );
		if ( array() === $read['held'] ) {
			return null;
		}
		if ( isset( self::PLUGINS[ $read['why'] ] ) ) {
			$title = AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_title'] ?? $line['ref'] ?? '' );
			return AB_MCP_Sync_Post_Writer::locked( self::LOCK, self::plugin_text( $title, $read['why'] ), self::facts( $read['why'] ) );
		}
		$missing = array_map( static fn( array $call ): array => array( 'space' => $call[0], 'id' => $call[3] > 0 ? $call[3] : (int) $call[1] ), $read['held'] );
		return AB_MCP_Sync_Post_Writer::locked( self::LOCK, AB_MCP_Sync_Post_Writer::missing_text( $missing ), self::facts( $read['why'] ) );
	}

	/**
	 * Why an object stays on the copy whose form or popup needs a plugin that
	 * does not run on this site.
	 *
	 * @param string $name   The name of the page, pattern, template or widget area.
	 * @param string $plugin The plugin, by its name in PLUGINS.
	 * @return string
	 */
	public static function plugin_text( $name, $plugin ) {
		/* translators: 1: the name of the page, pattern, template or widget area, 2: the name of a plugin, e.g. Contact Form 7. «Put this state live» is the button of this page. */
		return sprintf( __( '“%1$s” stays on the copy, because it needs the plugin %2$s, which does not run on the live site. Turn it on there, or install it first, then click Put this state live again. The other changes are not affected.', 'alphabridge-mcp' ), $name, self::PLUGINS[ $plugin ]['name'] );
	}

	/**
	 * What a refusal keeps of what holds an object, for its sentence
	 * (AB_MCP_Transfer_Held::text()).
	 *
	 * @param string|true $why   What judged() says holds it.
	 * @param int|string  $popup The number here of the popup that does not open, for the way to it (AB_MCP_Put_Live_Way); of a popup that stays itself the place that loads it here (AB_MCP_Sync_Popups::places()); 0 where it is not known.
	 * @return array{form:string,popup?:string}
	 */
	public static function facts( $why, $popup = 0 ) {
		return array( 'form' => true === $why ? '1' : (string) $why ) + ( (int) $popup > 0 || false !== strpos( (string) $popup, ':' ) ? array( 'popup' => (string) $popup ) : array() );
	}

	/**
	 * The refusal of a form that sends no messages on the copy, where the one
	 * here sends them, or is new.
	 *
	 * @param array    $line    The line of the package.
	 * @param int|null $live_id The form here, null for a new one.
	 * @return WP_Error|null
	 */
	private static function silenced( array $line, $live_id ) {
		$type  = (string) $line['identity']['post_type'];
		$there = array();
		foreach ( (array) ( $line['content']['meta'] ?? array() ) as $one ) {
			$there[ AB_MCP_Sync_Post_Writer::bytes( $one[0] ) ] = AB_MCP_Sync_Post_Writer::bytes( $one[1] );
		}
		if ( ! self::sends_none( $type, AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_content'] ?? '' ), $there['_additional_settings'] ?? '' ) ) {
			return null;
		}
		$here = null === $live_id ? null : AB_MCP_Sync_Rows::post( (int) $live_id );
		if ( is_array( $here ) && self::sends_none( $type, $here['post_content'], AB_MCP_Sync_Post_Writer::meta_values_now( $live_id, '_additional_settings' )[0] ?? '' ) ) {
			return null;
		}
		$title = AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_title'] ?? '' );
		return AB_MCP_Sync_Post_Writer::locked( '*:meta_without_rule', self::silent_text( $title, $type ), self::silent_facts( $title, $type ) );
	}

	/**
	 * The context an object is prepared with, where a block of Contact Form 7 or
	 * a call of WPForms in it names a form without a pair: the number of the form
	 * here with its hash, else the number as it is. Whether the object may be written at all
	 * says refusal() alone, which every write asks.
	 *
	 * @param array  $line The line of the package.
	 * @param string $kind Its kind.
	 * @param array  $ctx  The context of the run.
	 * @return array The context.
	 */
	public static function numbered( array $line, $kind, array $ctx ) {
		$calls = self::calls( self::texts( $line, $kind ) );
		foreach ( (array) ( $line['refs'] ?? array() ) as $ref ) {
			if ( AB_MCP_Sync_Refs::names_form( $ref['at'] ?? null ) ) {
				$calls[] = array( self::WPFORMS, '', '', 'block' => array( (int) $ref['id'] ) );
			}
		}
		foreach ( $calls as $call ) {
			foreach ( $call['block'] ?? array() as $id ) {
				if ( ! isset( $ctx['map']['post'][ $id ] ) && ! isset( $ctx['pending']['post'][ $id ] ) ) {
					$here                       = self::hashed( $call ) ? (array) AB_MCP_Sync_Rows::forms_with( $call[1] ) : array();
					$ctx['map']['post'][ $id ] = 1 === count( $here ) ? $here[0] : $id;
				}
			}
		}
		return $ctx;
	}

	/**
	 * The contents of an object of a package that WordPress shows.
	 *
	 * @param array  $line The line of the package.
	 * @param string $kind Its kind.
	 * @return string[]
	 */
	private static function texts( array $line, $kind ) {
		if ( 'post' === $kind ) {
			return array( (string) AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['post_content'] ?? '' ) );
		}
		$texts = array();
		foreach ( 'widget_area' === $kind ? (array) ( $line['content']['meta'] ?? array() ) : array() as $one ) {
			$read  = AB_MCP_Sync_Canon::unserialized( (string) AB_MCP_Sync_Post_Writer::bytes( $one[1] ) );
			$texts = array_merge( $texts, self::texts_of_widget( (string) preg_replace( '/-\d+\z/', '', (string) AB_MCP_Sync_Post_Writer::bytes( $one[0] ) ), $read['ok'] ? $read['value'] : null ) );
		}
		return $texts;
	}

	/**
	 * The calls of contents, each once.
	 *
	 * @param string[] $texts The contents.
	 * @return array<int,array{0:string,1:string,2:string,block?:int[]}> Plugin, id as written, title; block, the number that is a reference: of a block of Contact Form 7 the one beside its hash, of WPForms that of the call itself (referred()).
	 */
	private static function calls( array $texts ) {
		$out = array();
		foreach ( $texts as $text ) {
			$text = (string) $text;
			foreach ( self::PLUGINS as $plugin => $of ) {
				foreach ( array_merge( $of['shortcodes'], $of['marks'] ?? array() ) as $tag ) {
					// The name of the block of each holds that of its shortcode as well.
					if ( false !== strpos( $text, $tag ) ) {
						$parser = new WP_Block_Parser();
						self::walk( $parser->parse( $text ), $out, 0 );
						self::elements( $text, $out );
						continue 3;
					}
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @param array $out    Calls by key().
	 * @param int   $depth  Nesting; what is nested deeper is locked by the canonical form.
	 */
	private static function walk( array $blocks, array &$out, $depth ) {
		foreach ( $depth > AB_MCP_Sync_Refs::MAX_NESTING ? array() : $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			$atts = (array) ( $block['attrs'] ?? array() );
			// Any block can open a popup, also one that shows a form.
			self::opened( $out, $atts['className'] ?? null, $atts['url'] ?? null, $atts['openPopupId'] ?? null );
			foreach ( self::PLUGINS as $plugin => $of ) {
				if ( $name === ( $of['block'][0] ?? null ) ) {
					$cf7  = self::CF7 === $plugin;
					$id   = $cf7 && ! empty( $atts['hash'] ) ? $atts['hash'] : ( $atts[ $of['block'][1] ] ?? '' );
					// One nobody chose a form in shows none.
					if ( ! empty( $id ) || ( $cf7 && ! empty( $atts['title'] ) ) ) {
						$key = self::add( $out, $plugin, $id, $cf7 ? $atts['title'] ?? '' : '' );
						if ( $cf7 && is_int( $atts['id'] ?? null ) && $atts['id'] > 0 ) {
							$out[ $key ]['block'][] = $atts['id'];
						}
					}
					// Its shortcode inside says the same.
					continue 2;
				}
			}
			foreach ( (array) ( $block['innerContent'] ?? array() ) as $chunk ) {
				foreach ( is_string( $chunk ) ? AB_MCP_Sync_Refs::shortcode_units( $chunk ) : array() as $unit ) {
					foreach ( $unit['escaped'] ? array() : self::PLUGINS as $plugin => $of ) {
						if ( self::POPUPS === $plugin && in_array( $unit['tag'], $of['shortcodes'], true ) ) {
							self::opened( $out, null, null, self::number( $unit ) );
						} elseif ( in_array( $unit['tag'], $of['shortcodes'], true ) ) {
							$old = self::CF7_OLD === $unit['tag'];
							self::add( $out, $plugin, $old ? '~' . (int) reset( $unit['atts'] ) : $unit['atts']['id'] ?? '', self::CF7 === $plugin && ! $old ? $unit['atts']['title'] ?? '' : '' );
						}
					}
				}
			}
			self::walk( (array) ( $block['innerBlocks'] ?? array() ), $out, $depth + 1 );
		}
	}

	/**
	 * The popups the elements of a content open. One whose HTML does not read
	 * to its end opens none, as before.
	 *
	 * @param string $text The content.
	 * @param array  $out  Calls by key().
	 */
	private static function elements( $text, array &$out ) {
		if ( false === strpos( $text, 'popmake-' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return;
		}
		require_once __DIR__ . '/class-sync-html.php';
		foreach ( AB_MCP_Sync_Html::tag_list( $text ) ?? array() as $one ) {
			self::opened( $out, $one['attrs']['class'] ?? null, 'A' === $one['tag'] ? $one['attrs']['href'] ?? null : null );
		}
	}

	/**
	 * The popups an element or a block opens by their numbers, as the script of
	 * Popup Maker 1.25.1 finds them: a class popmake-<number>, an address that
	 * ends in #popmake-<number>, or the number alone (openPopupId, number()).
	 * One that goes on after the number opens none. One with the
	 * name of a popup opens it, and is not read (GRENZEN-INHALTE.md).
	 *
	 * @param array $out     Calls by key().
	 * @param mixed $classes The classes.
	 * @param mixed $address The address of a link.
	 * @param mixed $id      The number.
	 */
	private static function opened( array &$out, $classes, $address, $id = null ) {
		$numbers = array( is_int( $id ) || is_string( $id ) ? (string) $id : '' );
		foreach ( is_string( $classes ) ? (array) preg_split( '/\s+/', $classes ) : array() as $class ) {
			$numbers[] = 0 === strpos( $class, 'popmake-' ) ? substr( $class, strlen( 'popmake-' ) ) : '';
		}
		$at        = is_string( $address ) ? strrpos( $address, '#popmake-' ) : false;
		$numbers[] = false === $at ? '' : substr( $address, $at + strlen( '#popmake-' ) );
		foreach ( preg_grep( '/^[1-9][0-9]{0,18}\z/', $numbers ) as $number ) {
			self::add( $out, self::POPUPS, $number, '' );
		}
	}

	/**
	 * The number of the popup a shortcode of Popup Maker 1.25.1 opens: of
	 * popup_trigger its id, or custom_id where that is the word custom; of
	 * pum_sub_form openpopup_id, where its form opens one (openpopup).
	 *
	 * @param array $unit A shortcode of AB_MCP_Sync_Refs::shortcode_units().
	 * @return mixed As written, null for none.
	 */
	private static function number( array $unit ) {
		$atts = $unit['atts'];
		if ( 'pum_sub_form' === $unit['tag'] ) {
			return '' === (string) ( $atts['openpopup'] ?? '' ) ? null : $atts['openpopup_id'] ?? null;
		}
		return $atts[ 'custom' === ( $atts['id'] ?? null ) ? 'custom_id' : 'id' ] ?? null;
	}

	/**
	 * @param array  $out    Calls by key().
	 * @param string $plugin Plugin.
	 * @param mixed  $id     As written.
	 * @param mixed  $title  As written.
	 * @return string Its key().
	 */
	private static function add( array &$out, $plugin, $id, $title ) {
		$call        = array( (string) $plugin, is_scalar( $id ) ? trim( (string) $id ) : '', is_scalar( $title ) ? trim( (string) $title ) : '' );
		$key         = self::key( $call );
		$out[ $key ] = $out[ $key ] ?? $call;
		$number      = self::referred( $call );
		if ( $number > 0 ) {
			$out[ $key ]['block'] = array( $number );
		}
		return $key;
	}

	/**
	 * What makes a call the very same one.
	 *
	 * @param array $call Call, with or without its entry.
	 * @return string
	 */
	private static function key( array $call ) {
		return implode( "\0", array_slice( $call, 0, 3 ) );
	}

	/**
	 * An entry of the field forms (named()).
	 *
	 * @param mixed $text As the line has it.
	 * @return array{0:string,1:string,2:string,3:int,4:int}|null Null where it is none.
	 */
	private static function read( $text ) {
		$call = is_string( $text ) ? json_decode( $text, true ) : null;
		return is_array( $call ) && array( 'string', 'string', 'string', 'integer', 'integer' ) === array_map( 'gettype', $call ) && isset( self::PLUGINS[ $call[0] ] ) ? $call : null;
	}

	/**
	 * The entry a call leads to on this site.
	 *
	 * @param array $call Call.
	 * @return array{0:int,1:int} Its number and the time it was made; 0 for none, or one that does not read.
	 */
	private static function entry( array $call ) {
		list( $plugin, $id, $title ) = $call;
		$of     = self::PLUGINS[ $plugin ];
		$number = 1 === preg_match( '/^[1-9][0-9]{0,18}\z/', $id ) ? (int) $id : 0;
		if ( isset( $of['table'] ) ) {
			return $number > 0 ? AB_MCP_Sync_Rows::form_row( $of['table'], $number ) : array( 0, 0 );
		}
		if ( self::CF7 !== $plugin ) {
			return $number > 0 ? AB_MCP_Sync_Rows::form_post( $of['type'], 'number', $number ) : array( 0, 0 );
		}
		// wpcf7_contact_form_tag_func().
		if ( '~' === substr( $id, 0, 1 ) ) {
			return AB_MCP_Sync_Rows::form_post( $of['type'], 'old', (int) substr( $id, 1 ) );
		}
		$ways = array(
			'hash'   => self::is_hash( $id ) ? $id : null,
			'number' => (int) $id > 0 ? (int) $id : null,
			'title'  => '' !== $title ? $title : null,
		);
		foreach ( array_filter( $ways, 'is_scalar' ) as $by => $value ) {
			$entry = AB_MCP_Sync_Rows::form_post( $of['type'], $by, $value );
			if ( $entry[0] > 0 ) {
				return $entry;
			}
		}
		return array( 0, 0 );
	}
}
