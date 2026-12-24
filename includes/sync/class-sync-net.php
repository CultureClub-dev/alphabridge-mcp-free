<?php
/**
 * The net over the raw value (Codex, rounds 18 to 21; Thomas, 04.11.2026):
 * one check that knows no format, run at the end of every unit (a stored
 * value that is canonicalized: a column, a meta row, an option, a widget
 * instance, a key of theme mods, the CSS of a stylesheet) after its
 * structured readers (AB_MCP_Sync_Refs, AB_MCP_Sync_Urls, AB_MCP_Sync_Css,
 * AB_MCP_Sync_Json, AB_MCP_Sync_Credentials) have read it and before its
 * canonical form is written. Twenty rounds showed that rebuilding formats
 * does not converge: every format (CSS variables, data: addresses, SVG, the
 * JSON of a plugin in data-*) opened a gap of its own. The net closes the
 * class of gaps instead of each gap: it counts, in every layer of text the
 * stored value holds, what must never pass unread, and locks the unit
 * where the structured readers read less.
 *
 * UNFOLD (layers()): from the raw value every layer of text, without
 * understanding a format: the raw text; its decodings (character
 * references as WP_HTML_Decoder decodes a text node, the escapes of JSON
 * (\/, \uXXXX), of JavaScript (\u{XXXX}, \uXXXX, \xHH), of C
 * (stripcslashes(), what shortcode_parse_atts() takes), of CSS
 * (AB_MCP_Sync_Css::unescaped()), percent escapes (as urldecode(): "+" a
 * space), and the text without the comments of code (/*…*‍/ and //… to the
 * end of the line, its strings respected)); every data: address decoded
 * (base64 and percent, of any type: a text type, or one with a charset,
 * read as UTF-8 by its BOM or charset (utf8(): UTF-16, UTF-32, ISO-8859-1,
 * Windows-1252), and a body that is then no UTF-8 or holds a null byte is
 * not read: the unit locks
 * (*:unreadable_value); any other type is bytes); every span of base64 of
 * MIN_BASE64 characters or more whose bytes are a text (UTF-8, or by a BOM
 * UTF-16 or UTF-32; one with a BOM that is then no text locks the unit);
 * each of these again (a decoded string may
 * hold a data: address of its own), to MAX_DEPTH derivations from the raw
 * text and MAX_LAYERS layers of one unit. Beyond, the unit is not read to
 * its end (AB_MCP_Sync_Canon::too_deep(): *:unreadable_value, incomplete).
 * A layer taken out of the text (a data: address, base64, and every
 * decoding of such a layer) is EXTRACTED: no reader of the core read it.
 * Without WP_HTML_Decoder no character reference is decoded here: a text
 * with one fails closed in the credential check already
 * (AB_MCP_Sync_Credentials::decodings()). Without a function that
 * transcodes (mb_convert_encoding(), iconv()) a body in another charset is
 * not read: the unit locks.
 *
 * COUNT, in every layer:
 * - references(): the (space, id) pairs the addresses of a layer name, read
 *   as AB_MCP_Sync_Urls reads one address (pairs(): the query variables of
 *   WP_Query through parse_str(), the paths through the rewrite rules of the
 *   site, WP_MatchesMapRegex), an id in a spelling that is not read as "?".
 *   First the address tokens: from every host (AB_MCP_Sync_Urls::HOST: with
 *   its scheme or without, also \/\/ of JSON) to the end of an address
 *   (AB_MCP_Sync_Urls::EXTENT, as the prose is read); a token with a host of
 *   no site names nothing, whatever follows its "#" (a route of another web
 *   application); a token with a host of a site names what the reader reads
 *   in it. Outside the tokens: every root-relative address (START: a "/"
 *   after a character that stands in no address and continues no word),
 *   its path by the rules of the site and its query; and every query from a
 *   "?" or "&" wherever it stands (index.php?p=12, ./?p=12, a?p=12), read
 *   as the query of an address relative to the page (locked by the reader:
 *   "?"). An address without a digit from 1 to 9 names no object and is not
 *   asked; a site's address without an id names nothing.
 * - credentials(): every name AB_MCP_Sync_Credentials::names_credential()
 *   names with a value beside it: name=value (also name']=value, name =>
 *   value, with ", ' or ` around the name), "name":value, 'name':value,
 *   `name`:value, in code (name:value right after "{", or after "," or ";"
 *   where a "{" is open before it: the object of a script, a block of CSS,
 *   also --name), at the start of the text name:"value" with the value in
 *   quotes, and a name as the value of a field name or key with a field
 *   value or secret within WINDOW bytes; the name in quotes before ":" and
 *   the value of name or key with the parts in brackets after it (BRACKETS:
 *   a[token]). A value is what is not empty after
 *   its white space is trimmed (" demo" is one). A name without a value, a
 *   word in prose ("design tokens", "Token: x", «Name, Token: "abc"» outside
 *   of braces) counts for nothing. Beside the names, by fixed formats in any
 *   context (branch 11b; the steering, 09.11.2026), whatever name stands
 *   before them: a token of a service in its form (TOKENS: GitHub, Stripe,
 *   AWS, Slack, Mailchimp) and a JSON Web Token (JWT); at the start of a
 *   line or of a field the header Authorization with Bearer and a value in
 *   the form of a token (20 characters of a token or more, no placeholder,
 *   none of words), or Basic and the base64 of user:password whose
 *   password is no placeholder, outside of post_content (AUTHORIZATION,
 *   prose_unit()); a private key
 *   in PEM by its frame and a body of base64 (PEM); the value of a login
 *   cookie of WordPress by its form (COOKIE). A name of a credential
 *   counts as a key of the serialized format with a value as well
 *   (s:8:"password";s:…). A placeholder is
 *   one only in its exact form as the whole value (PLACEHOLDER).
 *
 * COMPARE (check()): the structured readers of the unit noted every (space,
 * id) pair of an address they read (AB_MCP_Sync_Canon::text():
 * $acc['addressed'], rewritten or locked) and every field of a credential
 * (credentials.mixed). In the raw text and its decodings, a pair counted
 * more often than they read it locks the unit (*:unread_reference, at
 * <unit>:net:<layer>); in an extracted layer every pair locks it, as no
 * reader read there (a reference read in the text never covers one in a
 * data: address). Where a layer holds the name of a credential they did not
 * name, and the unit is readable, it locks (*:unread_credential), the name
 * noted among the credentials, never a value. A unit the readers locked is
 * not taken over: there the net adds nothing for the references. A unit
 * they could not read (an object, a script, HTML outside the list of kses,
 * nested deeper than read) is never clean: there it adds nothing for the
 * credentials.
 *
 * THE FORM (branch 11b; Thomas, 08.11.2026): the references are counted
 * over the raw text of the unit (a structure: its keys and leaves, one per
 * line). The credentials are counted over the raw text where it is the
 * text WordPress hands out (a column of a row, a plain meta value); over
 * the texts of a structure (a widget instance) and of a value WordPress
 * unpacks as it reads it (a serialized meta value of a post, a term, a menu
 * item, the value of an option: $stored), each on its own, every key and
 * every leaf, nested serialized texts unpacked in their turn (texts():
 * AB_MCP_Sync_Canon::unserialized() only, within the depth and the layers
 * of the readers). The braces and quotes of the serialized text are no
 * code there: prose in a leaf («Spieler: Anna, Token: drei») is prose. A
 * text that does not serialize back from its value byte for byte (a key
 * twice, bytes after its end) is read by every string of its format as
 * well, each on its own; one that does not
 * unpack or holds an object locks the unit, and so does what the layers of
 * one of its texts do not read to its end, as for a column (Codex round 1
 * of branch 11b, A2: the quotes of the serialized text end a data: address
 * elsewhere, so the raw text does not stand for it); a pair in a layer taken
 * out of one of its texts (data:, base64) locks it as in the raw text.
 *
 * The net only locks. Rewriting stays with the structured readers, in the
 * spellings they read as the core reads them (the JSON of a data-*
 * attribute among them, by its round trip: AB_MCP_Sync_Urls::ids()).
 *
 * KNOWN LIMITS (group C of the rounds: rare spellings that lock, never
 * free):
 * - a key twice in JSON whose dropped value holds an address with an id or
 *   a credential: locked;
 * - the JSON of a data-* attribute that no producer of the core writes so
 *   (indented, "&" literal) with an address with an id: locked, not
 *   rewritten;
 * - a string of CSS (a custom property) with an address with an id: locked,
 *   rewritten only in url(), image-set() and @import;
 * - an address with an id in a title, an alt, a tooltip, a comment of HTML,
 *   a query relative to the page (index.php?p=12, also in prose) or in prose
 *   as a root-relative path the rules of the site route to an object:
 *   locked, not rewritten;
 * - a credential with its value in a layer no reader of the core reads
 *   (base64, a data: address of any type, an SVG image, a script of an
 *   image, in another charset): locked;
 * - a body of a data: address of a text type in a charset it does not
 *   declare and that no BOM gives: not read, locked;
 * - a serialized value whose format does not read to its end by the
 *   strings it states (serialized_strings(): a scalar only in its strict
 *   form, SCALARS) and that does not serialize back from its value byte for
 *   byte: read as a whole as well, so prose in its braces («…, Token:
 *   drei») locks there as before branch 11b (bytes after the end of the
 *   value that are no record, Codex round 2 of branch 11b, A).
 * And what is neither read nor locked: a script of an image that builds the
 * name of a credential at run time (a template literal with ${…}, a
 * concatenation): only literal spellings are read, an image runs no
 * script; a span of base64 whose bytes are no text in UTF-8 and carry no
 * BOM (a binary, a text in a charset it does not declare) is bytes; a
 * credential in prose («password: Sommer2026» in the text of a post,
 * «user: …, password: …», before a tag of HTML), as wp_get_post hands out
 * the raw content anyway (branch 11b; the steering, 09.11.2026): only the
 * names before = and the other spellings of code count, and the fixed
 * formats; the header Authorization in a sentence, after a tag or a «,»
 * (GRENZEN.md).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-urls.php';
require_once __DIR__ . '/class-sync-credentials.php';
require_once __DIR__ . '/class-sync-css.php';

/**
 * Class AB_MCP_Sync_Net
 */
final class AB_MCP_Sync_Net {

	/** How many derivations from the raw text are followed. */
	const MAX_DEPTH = 4;

	/** How many layers one unit may unfold to. */
	const MAX_LAYERS = 64;

	/** The shortest span of base64 that is decoded (9 bytes; a shorter one hides nothing a reader of the core reads). */
	const MIN_BASE64 = 12;

	/** How far from a name as the value of name/key a field value/secret may stand. */
	const WINDOW = 256;

	/**
	 * Where a query may begin: a "?" or "&", whatever stands before it,
	 * except the "/" JSON escapes (\/?p=12: a root-relative address, read
	 * in the layer of the escapes of JSON decoded).
	 */
	const QUERY = '#(?<!\\\\/)[?&]#';

	/**
	 * A query as parse_str() reads one, for "+" to be a space there
	 * (decoded()): from a "?", or an "&" that begins no character reference
	 * (&quot; of a style attribute is none), to a "#" or the end of the
	 * address (a character AB_MCP_Sync_Urls::EXTENT ends it at).
	 */
	const QUERY_SPAN = '/(?:\?|&(?!#|[A-Za-z0-9]+;))[^#\s"\'`()<>{}|^\\\\]*/';

	/** A span of base64: the alphabet and its padding, MIN_BASE64 or more in all (base64_spans()). */
	const BASE64 = '#(?<![A-Za-z0-9+/=])[A-Za-z0-9+/]{8,}={0,2}(?![A-Za-z0-9+/=])#';

	/** How long the header of a data: address may be (data_header()). */
	const HEAD = 512;

	/** The keywords of JavaScript after which a "/" begins a RegExp literal, not a division (regexp_literal()). */
	const KEYWORDS = array( 'return', 'typeof', 'void', 'delete', 'in', 'instanceof', 'new', 'throw', 'case', 'do', 'else', 'yield', 'await', 'of' );

	/** The keywords of JavaScript whose ")" closes no operand: if (a) /x/ begins a RegExp literal (regexp_in_code()). */
	const PAREN_KEYWORDS = array( 'if', 'while', 'for', 'with' );

	/**
	 * Where a data: address stands as an address in CSS (Codex, round 24
	 * B-1, round 25 B-1): the argument of url() or @import, a candidate of
	 * image-set() (the first, or one after a ","). The value of an address
	 * attribute and a string value of JSON: address_context().
	 */
	const CSS_CONTEXT = '#(?:url\(\s*|@import\s+|image-set\(\s*(?:(?:[^()]|\([^()]*\))*,\s*)?)["\']?\s*\z#i';

	/**
	 * A balanced span of brackets from an offset (\G), its strings of JSON
	 * read as strings: the text of JSON a "{" or "[" may begin, for
	 * json_decode() to tell (json_value_at()).
	 */
	const JSON_SPAN = '/\G(?<v>[\[{](?:[^\[\]{}"]++|"(?:[^"\\\\]++|\\\\.)*+"|(?&v))*+[\]}])/s';

	/** How many "{" or "[" around a data: address are read as JSON before the net gives up (json_value_at()). */
	const JSON_TRIES = 32;

	/** The types of a data: address whose body is a text. */
	const TEXT_TYPES = '#^(?:text/|[^/]+/(?:[^+]+\+)?(?:xml|json|javascript|ecmascript|css|html)\z)#';

	/**
	 * The labels of a charset (the MIME parameter, the XML declaration) and
	 * the charset each names: UTF-16 and UTF-32 without an order are
	 * little-endian (the Encoding Standard).
	 */
	const LABELS = array(
		'utf-8'        => 'UTF-8',
		'utf8'         => 'UTF-8',
		'us-ascii'     => 'UTF-8',
		'ascii'        => 'UTF-8',
		'utf-16'       => 'UTF-16LE',
		'utf-16le'     => 'UTF-16LE',
		'utf-16be'     => 'UTF-16BE',
		'utf-32'       => 'UTF-32LE',
		'utf-32le'     => 'UTF-32LE',
		'utf-32be'     => 'UTF-32BE',
		'iso-8859-1'   => 'ISO-8859-1',
		'latin1'       => 'ISO-8859-1',
		'l1'           => 'ISO-8859-1',
		'windows-1252' => 'Windows-1252',
		'cp1252'       => 'Windows-1252',
	);

	/**
	 * The first bytes of an XML document without a BOM and the charset they
	 * guess (Appendix F of the XML specification): the declaration "<?xm"
	 * in UTF-32, UTF-16 and in an encoding compatible with ASCII (then the
	 * declaration itself names it).
	 */
	const XML_STARTS = array(
		"\x00\x00\x00\x3C" => 'UTF-32BE',
		"\x3C\x00\x00\x00" => 'UTF-32LE',
		"\x00\x3C\x00\x3F" => 'UTF-16BE',
		"\x3C\x00\x3F\x00" => 'UTF-16LE',
	);

	/** A name as a key is spelled: as FLAT_KEYS of the credential check reads one. */
	const NAME = '[A-Za-z0-9_\x80-\xFF][A-Za-z0-9_\-.\x80-\xFF]{0,255}';

	/**
	 * The parts in brackets after a name (a[token], a[token][b], password[]),
	 * as PHP reads them. Possessive: a text is never read again from the end
	 * of a part.
	 */
	const BRACKETS = '(?:\[[A-Za-z0-9_\-.\x80-\xFF]{0,255}+\]){0,16}+';

	/**
	 * A value beside a name: in quotes (", ' or `) a character after the
	 * quote and the white space after it, else a character that ends no
	 * value (a space, "&", ";", ",", a bracket, ">").
	 */
	const VALUE = '(?:["\'`]\s*[^"\'`\s]|[^\s"\'`&;,)}\]>])';

	/**
	 * The tokens of a service in the form the service gives them, by their
	 * prefix (credentials(); the steering, 09.11.2026): wherever they stand,
	 * in any context, each counted as the name it is noted as. The form
	 * decides, not a word in it: «…EXAMPLE», «fake», «my_» in a token are
	 * no placeholder (Codex round 3 of branch 11b, A1); a documented example
	 * is none only as the whole value (EXAMPLES). GitHub (ghp_ and 36
	 * letters and digits, github_pat_), Stripe (sk_live_, rk_live_ and 24),
	 * AWS (AKIA and 16 capitals and digits, a longer run of them as well: the
	 * whole run is the value; never inside base64, no character of base64
	 * before it and no small letter, «+» or «=» right after the run: Codex
	 * round 5 of branch 11b, C1; a «/» after it ends the key of the scope of
	 * SigV4, AKIA…/20261109/eu-central-1/s3/aws4_request, Codex round 6, A1),
	 * Slack (xoxb-, xoxp- with their
	 * numbers), Mailchimp (32 hex and -us with the number of the data
	 * centre; two of the ten tutorials counted on 09.11.2026 name its key,
	 * none in this form).
	 */
	const TOKENS = array(
		'/(?<![A-Za-z0-9])ghp_[A-Za-z0-9]{36}/'                       => 'github_token',
		'/(?<![A-Za-z0-9])github_pat_[A-Za-z0-9_]{36}/'               => 'github_token',
		'/(?<![A-Za-z0-9])[rs]k_live_[A-Za-z0-9]{24}/'                => 'stripe_secret_key',
		'/(?<![A-Za-z0-9+\/])AKIA[0-9A-Z]{16}[0-9A-Z]*+(?![a-z+=])/'   => 'aws_access_key_id',
		'/(?<![A-Za-z0-9])xox[bp]-[0-9]+-[0-9]+-[A-Za-z0-9-]{8}/'     => 'slack_token',
		'/(?<![0-9A-Za-z])[0-9a-f]{32}-us[0-9]{1,2}(?![0-9A-Za-z])/' => 'mailchimp_api_key',
	);

	/**
	 * A JSON Web Token: three parts of base64url between two dots, the first
	 * «eyJ» (credentials(); the steering, 09.11.2026). It counts (as
	 * access_token) where its header decodes to an object of JSON with
	 * «alg» (RFC 7515) and its other parts are base64url that decodes; a
	 * token cut short («eyJhbGciOi…») has no two dots.
	 */
	const JWT = '/(?<![A-Za-z0-9_\-])(eyJ[A-Za-z0-9_\-]*)\.([A-Za-z0-9_\-]+)\.([A-Za-z0-9_\-]+)/';

	/**
	 * The header Authorization (or Proxy-Authorization) with Bearer or Basic,
	 * at the start of a line or of a field (credentials(); Codex round 1 of
	 * branch 11b, A1; the steering, 09.11.2026): at the start of the text,
	 * after a line break, a «;» (a line of headers), a quote (a string of
	 * code, -H "…") or a «:» (an entry of an array of headers), then «:»
	 * ("Authorization": of JSON and Authorization= or => count by the name
	 * already). The value is the word after the scheme, to a «;» or «,»: a
	 * field after it is read as one of its own (Codex round 3 of branch 11b,
	 * A3). In a sentence («den Header Authorization: Basic mit …») and after
	 * a tag (<code>Authorization: …) it stands at the start of neither: a
	 * limit (GRENZEN.md).
	 */
	const AUTHORIZATION = '/(?:^|(?<=[\r\n;"\'`:]))[ \t]*(?:proxy-)?authorization[ \t]*:[ \t]*["\'`]?[ \t]*(bearer|basic)[ \t]+([^\s"\'`;,]*)/i';

	/**
	 * A private key in PEM (RSA, EC, OPENSSH, ENCRYPTED, PGP … PRIVATE KEY)
	 * by its frame, its body to the END line of the same label
	 * (credentials(); the steering, 09.11.2026): it counts (as private_key)
	 * by a body of valid base64 (pem()); a public key or a certificate
	 * never.
	 */
	const PEM = '/-----BEGIN ((?:[A-Z0-9]+ )*)PRIVATE KEY((?: BLOCK)?)-----(.*?)-----END \\1PRIVATE KEY\\2-----/s';

	/**
	 * The value of a login cookie of WordPress in the form
	 * wp_generate_auth_cookie() writes it, user|expiration|token|hmac
	 * (credentials(); the steering, 09.11.2026): from the first «|» on, the
	 * expiration of ten digits, the token of 43 letters and digits
	 * (WP_Session_Tokens::create()), the HMAC of 64 hex (SHA-256), each «|»
	 * raw or URL-encoded (%7C). It counts (as auth_token) wherever it
	 * stands, with the name of the cookie or without (a leaf of its own),
	 * whatever the user is: with spaces in it raw, as «+» or as %20 (Codex
	 * round 3 of branch 11b, A4).
	 */
	const COOKIE = '/(?:\\||%7[cC])\\d{10}(?:\\||%7[cC])[A-Za-z0-9]{43}(?:\\||%7[cC])[0-9a-f]{64}/';

	/** The characters of a token of Bearer at the start of its value (b64token of RFC 6750). */
	const BEARER_TOKEN = '#^[A-Za-z0-9\-._~+/]+=*#';

	/**
	 * How long a value after Bearer is that has the form of a token (the
	 * steering after Codex round 4 of branch 11b, 09.11.2026, as after round
	 * 2): 20 characters of a token or more, with a digit or without, in any
	 * case. Shorter, it is an example of a tutorial (abc123, TOKEN, the
	 * REVIEW_ONLY of Codex round 1).
	 */
	const TOKEN_LENGTH = 20;

	/**
	 * A placeholder in the form of words, the one exception from 20 on
	 * (bearer()): letters only, in one case, in groups of two or more joined
	 * by «_» or «-», no digit (your_api_token_goes_here,
	 * YOUR-PERSONAL-ACCESS-TOKEN). Without a sign between the groups there is
	 * none: 24 small letters lock. A random token of the characters of a
	 * token is so in fewer than one of seven million from 20 on (all of them
	 * small letters, «_» and «-», or all capitals and these: at most
	 * 2 · (28/64)^20), one of letters and digits never (it has no «_» or «-»);
	 * a passphrase of words joined by «-» would be (GRENZEN.md).
	 */
	const WORD_PLACEHOLDER = '/^(?:[a-z]{2,}(?:[_-]+[a-z]{2,})+|[A-Z]{2,}(?:[_-]+[A-Z]{2,})+)\z/';


	/**
	 * A placeholder, only in its exact form as the whole value (the steering,
	 * 09.11.2026; Codex round 3 of branch 11b, A1): <token>, {var} and
	 * {{var}}, $VAR and ${VAR}, YOUR_TOKEN (YOUR_ and capitals), xxx (x
	 * three times or more, in groups too: «xxxx xxxx»), ***, ..., …,
	 * [REDACTED]. Never a part of a word: «fake», «my_», «example» in a value
	 * make none.
	 */
	const PLACEHOLDER = '/^(?:<[^<>]+>|\{\{?[^{}]+\}\}?|\$\{?[A-Za-z_][A-Za-z0-9_]*\}?|YOUR_[A-Z0-9_]*[A-Z0-9]|[xX]{3,}(?:[ \-][xX]{3,})*|\*{3,}|\.{3,}|\x{2026}+|\[REDACTED\])\z/u';

	/**
	 * Publicly documented examples, none valid anywhere (the steering after
	 * Codex round 4 of branch 11b, 09.11.2026): each frees only itself, as
	 * the whole value, in every form the net judges by its value (a token of
	 * a service, a JSON Web Token, the value after Bearer; Basic goes by its
	 * place, prose_unit()). One character more or less (AKIA…EXAMPLE2, a
	 * real key with EXAMPLE in it, a changed token of jwt.io) locks. Kept as
	 * the SHA-256 of the exact value, never the value: no text of the source
	 * looks like a token to the push protection of GitHub or to a scanner.
	 * The tests put each value together from parts and hold it to its hash
	 * (SyncNetTest). Each was read at its source on 09.11.2026.
	 */
	const EXAMPLES = array(
		// AWS IAM User Guide, «Manage access keys for IAM users»: the access key ID of the example.
		'1a5d44a2dca19669d72edf4c4f1c27c4c1ca4b4408fbb17f6ce4ad452d78ddb3' => 'aws access key id',
		// The same page: the secret access key of the example (40 characters, EXAMPLEKEY at its end).
		'78314b11be2e581549ac1c4f616563fad3fdf0c3b71678f6e2299182080e0598' => 'aws secret access key',
		// jwt.io, the token of its debugger before 2024: HS256, sub 1234567890, name John Doe, iat 1516239022, signed with your-256-bit-secret (its signature recomputed by HMAC).
		'7f75367e7881255134e1375e723d1dea8ad5f6a4fdb79d938df1f1754a830606' => 'jwt.io',
		// jwt.io, the token of its debugger since 2024: the same with admin true, signed with a-string-secret-at-least-256-bits-long (recomputed by HMAC).
		'c794fa6d20c64efb9adf980ae93af472a1679775862d421ffe55d4a57fad5b3e' => 'jwt.io admin',
		// RFC 7617, section 2: the base64 of Aladdin:open sesame. It acts only
		// after Bearer now (bearer()): Basic goes by its place, without a list.
		'cf4d418ed3de92d71f767db5391d5a2dacd40e1ce49e75d1137e2ecf4982d844' => 'rfc 7617',
		// MDN, «Authorization» (HTTP headers): the base64 of aladdin:opensesame;
		// as the one of RFC 7617, after Bearer only.
		'ad62d48d8b069026a2a0d0291f857a77e1975edf610aa3502e8bc71bd96f513a' => 'mdn basic',
		// RFC 6750, sections 2.1 to 2.3 and 4: the access token of the example.
		'b8e148545b13c78bc74da2f1a7275dd71e56ddece129d7d2f7b3ecc06f7994da' => 'rfc 6750',
		// Slack, docs.slack.dev/authentication/tokens: the user token before August 2016, short.
		'cdb61cc3ce2e4d206d00cf152e0521f8a1fe77264fb9c8d17570eb81478ec0d0' => 'slack 1',
		// The same page: the user token before August 2016.
		'248309dfe66c89f08ed968e76db5339f09822c53e3829788f451b5579c572418' => 'slack 2',
		// The same page: a user token with a long secret.
		'c3349c3f46ceb7d96c81faa6252470d3a342dadeadb824489e3356a75e776984' => 'slack 3',
	);

	/** The characters of a value of a token: b64token of RFC 6750 and its padding, for the whole value of a match (whole()). */
	const TOKEN_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~+/=';

	/**
	 * The locks of the readers that make a unit one that is never clean
	 * (the credential check, the depth, an object): the net adds nothing to
	 * it. Beside them the readers lock a reference in another spelling
	 * (reference_spelling); every other lock of an object (the table of
	 * the options, a builder, a type) is no lock of the readers.
	 */
	const UNREADABLE = array( 'php_object', 'unreadable_value', 'script', 'html_outside_kses', 'credential_field', 'password_protected' );

	/**
	 * The counts of an accumulator before a unit is read, for check().
	 *
	 * @param array $acc Accumulator.
	 * @return array<string,int>
	 */
	public static function mark( array $acc ) {
		return array(
			'addressed' => isset( $acc['addressed'] ) ? count( $acc['addressed'] ) : 0,
			'spelling'  => count( $acc['spelling'] ),
			'locks'     => count( $acc['locks'] ),
			'mixed'     => count( $acc['credentials']['mixed'] ),
		);
	}

	/**
	 * The net over one unit, after its structured readers: see the header.
	 *
	 * @param array  $acc  Accumulator, after the unit was read.
	 * @param array  $mark mark() before it was read.
	 * @param string $kind Kind, for the locks.
	 * @param string $at   The unit (meta:_key, post_content, option_value …).
	 * @param mixed  $raw  The stored value: a text, or an unpacked structure
	 *                     (a widget instance) whose keys and leaves are read.
	 * @param array  $ctx  AB_MCP_Sync_Canon::context().
	 * @param bool   $references Whether the references of the layers are
	 *                     counted against what the readers of the unit read;
	 *                     false where no reader of addresses ran over it and
	 *                     only its credentials are checked once more (the
	 *                     finished content of an object,
	 *                     AB_MCP_Sync_Export::checked_content(); Codex round
	 *                     3 of branch 11, A8). The count of credentials is
	 *                     the same either way.
	 * @param bool   $stored Whether the value is one WordPress unpacks as it
	 *                     reads it (maybe_unserialize(): a meta value, the
	 *                     value of an option; branch 11b): a serialized text
	 *                     is then checked for credentials in its unpacked
	 *                     form, as a structure is (texts()). The references
	 *                     are counted over the raw text either way.
	 * @return void
	 */
	public static function check( array &$acc, array $mark, $kind, $at, $raw, array $ctx, $references = true, $stored = false ) {
		$text = self::text( $raw );
		// What the readers of the unit found: their locks (a reference in
		// another spelling, noted for finish() or locked at once; a unit
		// never clean), the pairs of the addresses they read, the names of
		// the credentials they named.
		$locked     = ! $references || count( $acc['spelling'] ) > $mark['spelling'];
		$unreadable = false;
		foreach ( array_slice( $acc['locks'], $mark['locks'] ) as $lock ) {
			$op = (string) substr( (string) $lock['key'], strpos( (string) $lock['key'], ':' ) + 1 );
			if ( in_array( $op, self::UNREADABLE, true ) ) {
				$unreadable = true;
			} elseif ( 'reference_spelling' === $op ) {
				$locked = true;
			}
		}
		if ( $unreadable ) {
			return;
		}
		$read  = array_count_values( array_slice( $acc['addressed'], $mark['addressed'] ) );
		$named = array();
		foreach ( array_slice( $acc['credentials']['mixed'], $mark['mixed'] ) as $mixed ) {
			foreach ( $mixed['fields'] as $field ) {
				foreach ( self::field_names( (string) $field ) as $name ) {
					$named[ $name ] = true;
				}
			}
		}
		$extra  = AB_MCP_Redactor::extra_keys();
		$deep   = false;
		$unread = array();
		$layers = self::layers( $text, $deep, $unread );
		// Basic in the header Authorization counts by the place of the value
		// (Thomas, 09.11.2026 vormittags, «A: nach Kontext»): not in
		// post_content, everywhere else (prose_unit()).
		$basic = ! self::prose_unit( (string) $kind, (string) $at );
		foreach ( $layers as $layer ) {
			list( $path, $one, $extracted ) = $layer;
			if ( ! $locked ) {
				foreach ( array_count_values( self::references( $one, $ctx ) ) as $pair => $count ) {
					// Taken out of the text, no reader read it: every pair is
					// unread; in the text and its decodings, every pair beyond
					// what they read.
					if ( $extracted || $count > ( isset( $read[ $pair ] ) ? $read[ $pair ] : 0 ) ) {
						AB_MCP_Sync_Canon::lock( $acc, (string) $kind, 'unread_reference', $at . ':net:' . $path );
						$locked = true;
						break;
					}
				}
			}
		}
		// The credentials: in the layers of the raw text; of a structure and
		// of a stored value that unpacks (a serialized meta value or option),
		// in the layers of each of its texts on its own, every key and every
		// leaf as WordPress hands it out (texts(); branch 11b): the braces of
		// the serialized text are no code, «Spieler: Anna, Token: drei» in a
		// leaf is prose there as anywhere.
		if ( is_array( $raw ) || ( $stored && is_string( $raw ) && is_serialized( $raw ) ) ) {
			self::texts(
				$raw,
				'',
				// A structure is unpacked already (AB_MCP_Sync_Canon::structure()).
				is_array( $raw ) ? 1 : 0,
				0,
				$acc,
				(string) $kind,
				(string) $at,
				static function ( $where, $one ) use ( &$acc, $kind, $at, $named, $extra, &$unreadable, &$locked, $ctx, $basic ) {
					$deep   = false;
					$unread = array();
					$place  = $at . ':net:' . ( '' === $where ? '' : $where . ':' );
					$layers = self::layers( $one, $deep, $unread );
					// A layer taken out of a text (data:, base64): every pair
					// in it is unread, also where the raw text does not take
					// it out alike (its quotes end a data: address elsewhere;
					// a body in UTF-16 then is no layer of it). The pairs of
					// the text itself and of its decodings are counted over
					// the raw text, where the readers' count stands.
					if ( ! $locked ) {
						foreach ( $layers as $layer ) {
							if ( $layer[2] && array() !== self::references( $layer[1], $ctx ) ) {
								AB_MCP_Sync_Canon::lock( $acc, (string) $kind, 'unread_reference', $place . $layer[0] );
								$locked = true;
								break;
							}
						}
					}
					self::count_credentials( $acc, (string) $kind, (string) $at, $place, $layers, $named, $extra, $unreadable, $basic );
					// What the layers of the text do not read to its end locks
					// the unit, as for a column: the raw text does not stand
					// for it, its quotes end a data: address elsewhere than
					// the text does (Codex round 1 of branch 11b, A2).
					self::not_read( $acc, (string) $kind, $place, $unread, $deep ? $at . ':net' . ( '' === $where ? '' : ':' . $where ) : null );
				}
			);
		} else {
			self::count_credentials( $acc, (string) $kind, (string) $at, $at . ':net:', $layers, $named, $extra, $unreadable, $basic );
		}
		// What the layers of the raw text did not read to its end locks the
		// unit, in every form.
		self::not_read( $acc, (string) $kind, $at . ':net:', $unread, $deep ? $at . ':net' : null );
	}

	/**
	 * What the layers of a text did not read to its end locks the unit: a
	 * body that is no text in UTF-8 (not read, never clean), a derivation
	 * beyond the depth or the layers (too_deep()).
	 *
	 * @param array       $acc    Accumulator.
	 * @param string      $kind   Kind.
	 * @param string      $place  Where the layers stand, before the path of a
	 *                            layer (<unit>:net:, <unit>:net:<where>:).
	 * @param string[]    $unread The paths of layers() with such a body.
	 * @param string|null $deep   Where the text stands where layers() did not
	 *                            follow a derivation; null where it did.
	 * @return void
	 */
	private static function not_read( array &$acc, $kind, $place, array $unread, $deep ) {
		foreach ( $unread as $path ) {
			AB_MCP_Sync_Canon::lock( $acc, $kind, 'unreadable_value', $place . $path );
			$acc['unread'][] = 'charset:' . $place . $path;
		}
		if ( null !== $deep ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $deep, $kind );
		}
	}

	/**
	 * The count of credentials over the layers of one text of a unit
	 * (check()): a name of a credential with a value beside it that the
	 * readers did not name locks the unit (*:unread_credential), the name
	 * noted among the credentials of the unit, never a value; braces of code
	 * that cannot be counted lock it as not read to its end. Once a unit is
	 * locked so, nothing more is counted for it ($unreadable): one lock and
	 * one note per unit, from the first layer that names one.
	 *
	 * @param array  $acc        Accumulator.
	 * @param string $kind       Kind.
	 * @param string $unit       The unit (meta:_key, option_value …).
	 * @param string $place      Where the layers stand, before the path of a
	 *                           layer (<unit>:net:, <unit>:net:<where>:).
	 * @param array  $layers     layers() of the text.
	 * @param array  $named      The names the readers named, normalised.
	 * @param array  $extra      AB_MCP_Redactor::extra_keys().
	 * @param bool   $unreadable Set where the unit is locked so.
	 * @param bool   $basic      Whether Basic in the header Authorization counts
	 *                           (prose_unit(): not in post_content).
	 * @return void
	 */
	private static function count_credentials( array &$acc, $kind, $unit, $place, array $layers, array $named, array $extra, &$unreadable, $basic ) {
		foreach ( $layers as $layer ) {
			if ( $unreadable ) {
				return;
			}
			$path        = $layer[0];
			$new         = array();
			$undecidable = false;
			foreach ( self::credentials( $layer[1], $extra, $undecidable, '/code' === substr( $path, -5 ), $basic ) as $name ) {
				if ( ! isset( $named[ $name ] ) ) {
					$new[ $name ] = '~' . $name;
				}
			}
			// The braces of code cannot be counted (a RegExp literal, more
			// closed than opened; Codex, round 23, A-4), or PCRE gave up on
			// a pattern (hits()): never clean.
			if ( $undecidable ) {
				AB_MCP_Sync_Canon::lock( $acc, $kind, 'unreadable_value', $place . $path );
				$acc['unread'][] = 'code:' . $place . $path;
				$unreadable      = true;
			}
			if ( array() !== $new ) {
				$acc['credentials']['mixed'][] = array(
					'unit'   => $unit,
					'fields' => array_values( $new ),
				);
				AB_MCP_Sync_Canon::lock( $acc, $kind, 'unread_credential', $place . $path );
				$unreadable = true;
			}
		}
	}

	/**
	 * The texts of a structure or of a stored value as WordPress reads it,
	 * each handed to $each on its own as it is reached (branch 11b): every
	 * key of an array that is a text, every leaf that is a text; a text that
	 * is serialized unpacked in its turn (AB_MCP_Sync_Canon::unserialized(),
	 * with its check of the records before unserialize(): no object, no
	 * enum, no reference), nested serialized texts too, within the depth and
	 * the layers its readers read (AB_MCP_Sync_Canon::MAX_DEPTH and
	 * MAX_LAYERS; beyond: not read to its end, too_deep()). Nothing is lost
	 * unread: where a serialized text does not serialize back from its value
	 * byte for byte, unpacking may have dropped a part of it (a key twice,
	 * whose first value the second replaces; bytes after its end), so every
	 * string of its format is handed on as well, each on its own
	 * (serialized_strings(); its braces are no code either), or the text
	 * itself where its format does not read to its end. A text that does not
	 * unpack, or that holds an object, locks the unit (*:unreadable_value,
	 * *:php_object): what is not read is never clean.
	 *
	 * The place of a text names positions, never a key or a value (a key may
	 * be a credential): php for a value unpacked, .<n> for the n-th entry of
	 * an array (from 0), .<n>.key for its key, string.<n> for the n-th string
	 * of the format of a text that does not serialize back; '' for the text
	 * of the value itself.
	 *
	 * @param mixed    $value A value: a text, an array, a scalar.
	 * @param string   $where Its place.
	 * @param int      $layer Serialized texts unpacked above.
	 * @param int      $depth How deep it stands in its arrays.
	 * @param array    $acc   Accumulator.
	 * @param string   $kind  Kind.
	 * @param string   $at    The unit.
	 * @param callable $each  function( string $where, string $text ).
	 * @return void
	 */
	private static function texts( $value, $where, $layer, $depth, array &$acc, $kind, $at, callable $each ) {
		$here = $at . ':net' . ( '' === $where ? '' : ':' . $where );
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $here, $kind );
			return;
		}
		if ( is_string( $value ) ) {
			if ( ! is_serialized( $value ) ) {
				$each( $where, $value );
				return;
			}
			if ( $layer >= AB_MCP_Sync_Canon::MAX_LAYERS ) {
				AB_MCP_Sync_Canon::too_deep( $acc, $here, $kind );
				return;
			}
			$read = AB_MCP_Sync_Canon::unserialized( $value );
			if ( ! $read['ok'] ) {
				AB_MCP_Sync_Canon::lock( $acc, $kind, $read['why'], $here );
				return;
			}
			if ( serialize( $read['value'] ) !== trim( $value ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the round trip of the text, compared.
				// Unpacking may have dropped a part of it: every string of its
				// format, each on its own, the dropped ones among them; where
				// the format does not read, the text as a whole.
				$strings = self::serialized_strings( trim( $value ) );
				if ( null === $strings ) {
					$each( $where, $value );
				} else {
					foreach ( $strings as $i => $string ) {
						self::texts( $string, ( '' === $where ? '' : $where . '.' ) . 'string.' . $i, $layer + 1, $depth, $acc, $kind, $at, $each );
					}
				}
			}
			self::texts( $read['value'], '' === $where ? 'php' : $where . '.php', $layer + 1, $depth, $acc, $kind, $at, $each );
			return;
		}
		if ( is_object( $value ) ) {
			AB_MCP_Sync_Canon::lock( $acc, $kind, 'php_object', $here );
			return;
		}
		if ( ! is_array( $value ) ) {
			return;
		}
		$n = 0;
		foreach ( $value as $key => $item ) {
			$entry = ( '' === $where ? '' : $where . '.' ) . $n;
			if ( is_string( $key ) ) {
				$each( $entry . '.key', $key );
			}
			self::texts( $item, $entry, $layer, $depth + 1, $acc, $kind, $at, $each );
			++$n;
		}
	}

	/**
	 * The net over a name of a line of a package, at the import (Z8, Codex
	 * round 4 of part 3): the same count of credentials as check() makes in
	 * every layer of a value (layers(): its decodings, base64, data:), over
	 * the name as its raw text; a name is no address, so its references
	 * are not counted. Fails closed as check() does: where a layer is not
	 * read to its end (deeper than MAX_DEPTH or MAX_LAYERS, a body that is
	 * no text in UTF-8, braces of code that cannot be counted), the name is
	 * unreadable.
	 *
	 * With $site (a name of a file, a folder or a table of the environment,
	 * AB_MCP_Sync_Env::held()), a name of a credential before an =, a :, a ;
	 * or a quote counts as well, whatever follows it (keyed()), in every layer; a name
	 * of the inventory (a title among them) keeps the rule of a value, where
	 * a word in prose before a colon counts for nothing.
	 *
	 * @param string   $text  The name (bytes).
	 * @param string[] $extra AB_MCP_Redactor::extra_keys().
	 * @param bool     $site  Whether it is a name of the environment (keyed()).
	 * @return string|null credential where a layer holds the name of a
	 *                     credential with a value beside it (of the
	 *                     environment: before = : ; " or '), unreadable where a
	 *                     layer is not read to its end, else null.
	 */
	public static function over_name( $text, array $extra, $site = false ) {
		$deep   = false;
		$unread = array();
		foreach ( self::layers( (string) $text, $deep, $unread ) as $layer ) {
			$undecidable = false;
			if ( array() !== self::credentials( $layer[1], $extra, $undecidable, '/code' === substr( $layer[0], -5 ) ) ) {
				return 'credential';
			}
			if ( $site && self::keyed( $layer[1], $extra ) ) {
				return 'credential';
			}
			if ( $undecidable ) {
				return 'unreadable';
			}
		}
		return $deep || array() !== $unread ? 'unreadable' : null;
	}

	/**
	 * Whether a name of the environment (a file, a folder, a table) holds the
	 * name of a credential right before an =, a :, a ; or a quote (" or '),
	 * white space between them allowed, whatever follows (a value, «;»,
	 * nothing): a name of a file or a table is no prose, so a key in it is
	 * one (Codex, rounds 2 and 3 of branch 7, A1); the ; and the quotes end a
	 * key of a serialized array or a quoted key (s:8:"password";…,
	 * {"password" : …}), which the content check may read as clean. Each sign
	 * on its own, so that no match before takes a part of the name of the
	 * next (note:password:…). There, the text
	 * before it ends in a name of the credential check (CREDENTIAL_EXACT,
	 * EXTRA_NAMES, ab_mcp_redact_keys), in lower case or as normalize_key()
	 * reads it (xpassword:, my-auth:, my vault=), or its last word names one
	 * as the check does (names_credential(): CREDENTIAL_NEEDLES anywhere in
	 * it, so one at its end too, and EXTRA_LAST; oauth_server:, api_key.v1:).
	 * «reset-password» or «note:EXAMPLE.php» holds none;
	 * «reset-password:guide.php», «reset-password;v2.php» or «O'Reilly
	 * password's.pdf» does (fail closed, rare: GRENZEN-BERICHT, branch 7, C).
	 *
	 * Read in one pass (R12b, part 1a: the same answer as keyed() of 8daf33f,
	 * tests/SyncNetKeyedSameTest.php): each name looked up by its last byte,
	 * its length and its first byte (keyed_lengths()); the text before a
	 * sign in lower case by its end; as normalize_key() reads it from the
	 * parts between the signs, none of whose rules reaches over a sign, each
	 * part read once (keyed_normal()); the last word read from the back
	 * (keyed_word()). A name or a key of another type than a string takes
	 * the way of before (keyed_cast()).
	 *
	 * @param string   $text  A layer of the name.
	 * @param string[] $extra AB_MCP_Redactor::extra_keys().
	 * @return bool
	 */
	public static function keyed( $text, array $extra ) {
		if ( ! is_string( $text ) || ! self::keyed_strings( $extra ) ) {
			return self::keyed_cast( $text, $extra );
		}
		$size = strlen( $text );
		$at   = strcspn( $text, '=:;"\'' );
		if ( $at === $size ) {
			return false;
		}
		$keys = self::keyed_lengths( array_merge( AB_MCP_Redactor::CREDENTIAL_EXACT, AB_MCP_Redactor::EXTRA_NAMES, $extra ) );
		$tail = 0;
		foreach ( $keys as $lengths ) {
			$tail = max( $tail, array_key_last( $lengths ) );
		}
		$lower  = strtolower( $text );
		$second = false;
		if ( "\0" === $text[0] ) {
			$second = strpos( $text, "\0", 1 );
		}
		$run   = null;
		$words = array();
		while ( $at < $size ) {
			$cut = self::keyed_cut( $text, $second, $at );
			if ( null === $run || $cut !== $run['cut'] ) {
				$run = self::keyed_run( $cut );
			}
			$part = substr( $text, $run['from'], $at - $run['from'] );
			$last = rtrim( $part, " \t\n\r\x0B\f" );
			// The text before the sign in lower case: its end.
			$end  = $run['from'] + strlen( $last );
			$from = $end - $tail;
			if ( $from < 0 ) {
				$from = 0;
			}
			if ( self::keyed_ends( substr( $lower, $from, $end - $from ), $keys ) ) {
				return true;
			}
			// As normalize_key() reads it; null: a pattern failed otherwise
			// than at UTF-8, so nothing tells it is no key (held).
			$normal = self::keyed_normal( $text, $part, $last, $text[ $at ], $run, $keys, $tail );
			if ( null === $normal || true === $normal ) {
				return true;
			}
			if ( self::keyed_word( $last, $extra, $words ) ) {
				return true;
			}
			$run['from']  = $at + 1;
			$run['first'] = false;
			$at           = $run['from'] + strcspn( $text, '=:;"\'', $run['from'] );
		}
		return false;
	}

	/**
	 * Where normalize_key() reads the text before a sign from (RD:302–305):
	 * after a prefix \0…\0 at the start of the text, which ends at its second
	 * \0 where that stands before the sign, else after the first \0.
	 *
	 * @param string    $text   The layer.
	 * @param int|false $second Where its second \0 is (strpos()), where it begins with \0.
	 * @param int       $at     Where the sign is.
	 * @return int
	 */
	private static function keyed_cut( $text, $second, $at ) {
		if ( "\0" !== $text[0] ) {
			return 0;
		}
		if ( false !== $second && $second < $at ) {
			return $second + 1;
		}
		return 1;
	}

	/**
	 * A run of signs read from one cut (keyed_cut()) on: where the next part
	 * begins, whether it is the first, whether the text from the cut is
	 * UTF-8 so far (raw: then normalize_key() cuts its blanks by the
	 * pattern, RD:306, else by trim()), and for each way of cutting the
	 * blanks (0 the pattern, 1 trim()) whether what normalize_key() made of
	 * the parts up to the last sign is UTF-8 (low: then it joins the blanks
	 * by the pattern, RD:310, else by str_replace()) and its end for each way
	 * of joining them (acc: 0 the pattern, 1 str_replace()).
	 *
	 * @param int $cut Where it is read from.
	 * @return array{cut:int,from:int,first:bool,raw:bool,low:bool[],acc:string[][]}
	 */
	private static function keyed_run( $cut ) {
		return array(
			'cut'   => $cut,
			'from'  => $cut,
			'first' => true,
			'raw'   => true,
			'low'   => array( true, true ),
			'acc'   => array( array( '', '' ), array( '', '' ) ),
		);
	}

	/**
	 * Whether the text before a sign ends in a name as normalize_key() reads
	 * it (Net:821 at 8daf33f), from the parts between the signs: this part
	 * cut at its end (and at its start where it is the first of the run),
	 * after what the run holds of the parts before it. Where a form
	 * normalize_key() gives at a limit of PCRE ends in a name
	 * (keyed_other()), the whole text before the sign as normalize_key()
	 * reads it. Then the run takes this part for the signs after it
	 * (keyed_take()).
	 *
	 * @param string $text The layer.
	 * @param string $part The text from the last sign (or the cut) to this one.
	 * @param string $last $part without white space at its end.
	 * @param string $sign This sign.
	 * @param array  $run  keyed_run(), taken on.
	 * @param array  $keys keyed_lengths().
	 * @param int    $tail The length of the longest name.
	 * @return bool|null Null where a pattern failed otherwise than at UTF-8.
	 */
	private static function keyed_normal( $text, $part, $last, $sign, array &$run, array $keys, $tail ) {
		$plain = strspn( $part, '!#$%&()*+,./0123456789<>?@[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~' ) === strlen( $part );
		if ( $run['raw'] && ! $plain ) {
			$utf = self::keyed_utf( $part );
			if ( null === $utf ) {
				return null;
			}
			$run['raw'] = $utf;
		}
		$way = 1;
		if ( $run['raw'] ) {
			$way = 0;
		}
		$now = self::keyed_form( $last, $plain, 0 === $way, $run['first'], true );
		if ( null === $now ) {
			return null;
		}
		if ( $run['low'][ $way ] && null !== $now[0] ) {
			$form = $run['acc'][ $way ][0] . $now[0];
		} else {
			$form = $run['acc'][ $way ][1] . $now[1];
		}
		if ( self::keyed_ends( substr( $form, -$tail ), $keys ) ) {
			return true;
		}
		// A pattern may fail at a limit of PCRE over the whole text before the
		// sign and not over its parts (R12b part 1a.3, Codex A1): read it as
		// normalize_key() reads it where its forms there may hold a name.
		$other = self::keyed_other( $last, $plain, $run, $now, $keys, $tail );
		if ( null === $other ) {
			return null;
		}
		if ( $other && self::keyed_ends( AB_MCP_Redactor::normalize_key( substr( $text, 0, $run['from'] + strlen( $last ) ) ), $keys ) ) {
			return true;
		}
		return self::keyed_take( $part, $plain, $sign, $run, $tail );
	}

	/**
	 * Whether the text before a sign ends in a name in a form normalize_key()
	 * gives of it where a pattern fails at a limit of PCRE over the whole
	 * text (R12b part 1a.3): the blanks cut by trim() (RD:306–307) and joined
	 * by str_replace() (RD:310–311), each way as far as the text allows it
	 * (the pattern only while it is UTF-8), from what the run holds; a
	 * failure at RD:308–309 gives '', which ends in no name.
	 *
	 * @param string $last  The part before the sign without white space at its end.
	 * @param bool   $plain Whether normalize_key() leaves each of its bytes.
	 * @param array  $run   keyed_run().
	 * @param array  $now   keyed_form() of $last in the way of the run.
	 * @param array  $keys  keyed_lengths().
	 * @param int    $tail  The length of the longest name.
	 * @return bool|null Null where a pattern failed otherwise than at UTF-8.
	 */
	private static function keyed_other( $last, $plain, array $run, array $now, array $keys, $tail ) {
		$nows = array( 1 => $now );
		if ( $run['raw'] ) {
			$nows = array( $now, self::keyed_form( $last, $plain, false, $run['first'], true ) );
			if ( null === $nows[1] ) {
				return null;
			}
		}
		foreach ( $nows as $way => $form ) {
			if ( $run['low'][ $way ] && null !== $form[0] && self::keyed_ends( substr( $run['acc'][ $way ][0] . $form[0], -$tail ), $keys ) ) {
				return true;
			}
			if ( self::keyed_ends( substr( $run['acc'][ $way ][1] . $form[1], -$tail ), $keys ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The run takes a part for the signs after it: whole (white space at its
	 * end is inside the text then), cut at its start where it is the first;
	 * for each way of cutting the blanks the run may still need (the pattern
	 * only while the text is UTF-8), each way of joining them; of each end
	 * as many bytes as the longest name.
	 *
	 * @param string $part  The part.
	 * @param bool   $plain Whether normalize_key() leaves each of its bytes.
	 * @param string $sign  The sign after it.
	 * @param array  $run   keyed_run(), taken on.
	 * @param int    $tail  The length of the longest name.
	 * @return false|null Null where a pattern failed otherwise than at UTF-8.
	 */
	private static function keyed_take( $part, $plain, $sign, array &$run, $tail ) {
		$forms = array();
		foreach ( array( 0, 1 ) as $way ) {
			if ( 0 === $way && ! $run['raw'] ) {
				continue;
			}
			if ( ! $run['first'] && array() !== $forms ) {
				// Not cut: the same in both ways.
				$forms[ $way ] = $forms[0];
			} else {
				$forms[ $way ] = self::keyed_form( $part, $plain, 0 === $way, $run['first'], false );
				if ( null === $forms[ $way ] ) {
					return null;
				}
			}
			if ( null === $forms[ $way ][0] ) {
				$run['low'][ $way ] = false;
			}
			if ( $run['low'][ $way ] ) {
				$run['acc'][ $way ][0] = substr( $run['acc'][ $way ][0] . $forms[ $way ][0] . $sign, -$tail );
			}
			$run['acc'][ $way ][1] = substr( $run['acc'][ $way ][1] . $forms[ $way ][1] . $sign, -$tail );
		}
		return false;
	}

	/**
	 * A part as normalize_key() writes it (RD:306–311): the blanks cut at its
	 * start ($lead) and its end ($trail), by the pattern where the text is
	 * UTF-8 ($utf), else by trim(); camelCase split; lower case; the blanks
	 * and dashes joined, by the pattern and by str_replace(). A part of
	 * bytes normalize_key() leaves ($plain) stays as it is.
	 *
	 * @param string $part  The part.
	 * @param bool   $plain Whether normalize_key() leaves each of its bytes.
	 * @param bool   $utf   Whether the blanks are cut by the pattern.
	 * @param bool   $lead  Whether at its start.
	 * @param bool   $trail Whether at its end.
	 * @return array{0:string|null,1:string}|null Joined by the pattern (null
	 *                                           where it is no UTF-8 then) and
	 *                                           by str_replace(); null where a
	 *                                           pattern failed otherwise.
	 */
	private static function keyed_form( $part, $plain, $utf, $lead, $trail ) {
		if ( $plain ) {
			return array( $part, $part );
		}
		$cut = self::keyed_blanks( $part, $utf, $lead, $trail );
		if ( null === $cut ) {
			return null;
		}
		$split = preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1_$2', $cut );
		if ( ! is_string( $split ) ) {
			return null;
		}
		$split = preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $split );
		if ( ! is_string( $split ) ) {
			return null;
		}
		$lower  = strtolower( $split );
		$joined = preg_replace( '/[\s\p{Z}\-]+/u', '_', $lower );
		if ( ! is_string( $joined ) ) {
			if ( PREG_BAD_UTF8_ERROR !== preg_last_error() ) {
				return null;
			}
			$joined = null;
		}
		return array( $joined, str_replace( array( '-', ' ' ), '_', $lower ) );
	}

	/**
	 * A part with the blanks cut as normalize_key() cuts them (RD:306–307)
	 * at its start ($lead) and its end ($trail): by the pattern where the
	 * text is UTF-8, else by trim().
	 *
	 * @param string $part  The part.
	 * @param bool   $utf   Whether by the pattern.
	 * @param bool   $lead  Whether at its start.
	 * @param bool   $trail Whether at its end.
	 * @return string|null Null where the pattern failed.
	 */
	private static function keyed_blanks( $part, $utf, $lead, $trail ) {
		if ( ! $lead && ! $trail ) {
			return $part;
		}
		if ( ! $utf ) {
			if ( $lead ) {
				$part = ltrim( $part, " \t\n\r\0\x0B" );
			}
			if ( $trail ) {
				$part = rtrim( $part, " \t\n\r\0\x0B" );
			}
			return $part;
		}
		$pattern = '/^[\s\p{Z}\x{200B}\x{FEFF}]+|[\s\p{Z}\x{200B}\x{FEFF}]+$/u';
		if ( ! $trail ) {
			$pattern = '/^[\s\p{Z}\x{200B}\x{FEFF}]+/u';
		}
		if ( ! $lead ) {
			$pattern = '/[\s\p{Z}\x{200B}\x{FEFF}]+$/u';
		}
		$cut = preg_replace( $pattern, '', $part );
		if ( ! is_string( $cut ) ) {
			return null;
		}
		return $cut;
	}

	/**
	 * Whether a part is UTF-8 as the patterns of normalize_key() check it.
	 *
	 * @param string $part The part.
	 * @return bool|null Null where the check failed otherwise.
	 */
	private static function keyed_utf( $part ) {
		$found = preg_match( '//u', $part );
		if ( 1 === $found ) {
			return true;
		}
		if ( false === $found && PREG_BAD_UTF8_ERROR === preg_last_error() ) {
			return false;
		}
		return null;
	}

	/**
	 * Whether the last word before a sign names a credential (Net:828 at
	 * 8daf33f): the longest end of bytes of [A-Za-z0-9_\-.\x80-\xFF], read
	 * from the back; none where the text ends in another byte. Each word is
	 * asked once in a layer.
	 *
	 * @param string             $last  The part before the sign without white space at its end.
	 * @param array              $extra The keys.
	 * @param array<string,bool> $words The words asked, taken on.
	 * @return bool
	 */
	private static function keyed_word( $last, array $extra, array &$words ) {
		$size = strlen( $last ) - strlen( rtrim( $last, "\x80..\xFFA..Za..z0..9_.-" ) );
		if ( 0 === $size ) {
			return false;
		}
		$word = substr( $last, -$size );
		if ( isset( $words[ $word ] ) ) {
			return false;
		}
		$words[ $word ] = true;
		return AB_MCP_Sync_Credentials::names_credential( $word, $extra );
	}

	/**
	 * Whether each key is a string (R12b, F3-3; else keyed_cast()).
	 *
	 * @param array $extra The keys.
	 * @return bool
	 */
	private static function keyed_strings( array $extra ) {
		foreach ( $extra as $key ) {
			if ( ! is_string( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The names keyed() compares, by their last byte, then by their length
	 * (the shortest first), then by their first byte; an empty one is none
	 * (as at 8daf33f).
	 *
	 * @param string[] $keys The names.
	 * @return array<string,array<int,array<string,array<string,bool>>>> Last byte => length => first byte => name => true.
	 */
	private static function keyed_lengths( array $keys ) {
		$out = array();
		foreach ( $keys as $key ) {
			if ( '' !== $key ) {
				$out[ substr( $key, -1 ) ][ strlen( $key ) ][ $key[0] ][ $key ] = true;
			}
		}
		foreach ( $out as $byte => $lengths ) {
			ksort( $lengths );
			$out[ $byte ] = $lengths;
		}
		return $out;
	}

	/**
	 * Whether a text ends in one of the names: for each length of a name
	 * with its last byte, its end of that length looked up where a name of
	 * that length begins with its first byte (at 8daf33f str_ends_with()
	 * with each name).
	 *
	 * @param string $text  The text before a sign, in one spelling.
	 * @param array  $index keyed_lengths().
	 * @return bool
	 */
	private static function keyed_ends( $text, array $index ) {
		$size = strlen( $text );
		if ( 0 === $size || ! isset( $index[ $text[ $size - 1 ] ] ) ) {
			return false;
		}
		foreach ( $index[ $text[ $size - 1 ] ] as $length => $firsts ) {
			if ( $length > $size ) {
				return false;
			}
			$at = $size - $length;
			if ( isset( $firsts[ $text[ $at ] ] ) && isset( $firsts[ $text[ $at ] ][ substr( $text, $at ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * keyed() as at 8daf33f, for a name or a key of another type than a
	 * string (R12b, F3-3): each turned into a string where it is read, in
	 * the same order, so that it answers as before (held( 'note:42:', [ 42 ] )
	 * holds the name, held( 'note:EXAMPLE.php', [ 42 ] ) does not).
	 *
	 * @param mixed $text  A layer of the name.
	 * @param array $extra The keys.
	 * @return bool
	 */
	private static function keyed_cast( $text, array $extra ) {
		$text = (string) $text;
		if ( ! preg_match_all( '/[=:;"\']/', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}
		$keys = array_merge( AB_MCP_Redactor::CREDENTIAL_EXACT, AB_MCP_Redactor::EXTRA_NAMES, $extra );
		foreach ( $m[0] as $hit ) {
			$before = rtrim( (string) substr( $text, 0, (int) $hit[1] ), " \t\n\r\x0B\f" );
			foreach ( array( strtolower( $before ), AB_MCP_Redactor::normalize_key( $before ) ) as $form ) {
				foreach ( $keys as $key ) {
					if ( '' !== (string) $key && str_ends_with( $form, (string) $key ) ) {
						return true;
					}
				}
			}
			if ( preg_match( '/[A-Za-z0-9_\-.\x80-\xFF]+\z/', $before, $word ) && AB_MCP_Sync_Credentials::names_credential( $word[0], $extra ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------ unfold */

	/**
	 * The layers of text a stored value holds (see the header), each with
	 * the path of its derivation (raw, raw/html, raw/data/base64 …) and
	 * whether it is extracted (taken out of the text: data:, base64).
	 *
	 * @param string   $text   The raw text.
	 * @param bool     $deep   Set where a derivation beyond MAX_DEPTH or
	 *                         beyond MAX_LAYERS was not followed.
	 * @param string[] $unread The paths of the layers that hold a body that
	 *                         is no text in UTF-8 (not read).
	 * @return array<int,array{0:string,1:string,2:bool}>
	 */
	public static function layers( $text, &$deep = false, &$unread = array() ) {
		$deep   = false;
		$unread = array();
		$seen   = array();
		$out    = array();
		self::unfold( (string) $text, 'raw', false, 0, $seen, $out, $deep, $unread );
		return $out;
	}

	/**
	 * @param string   $text      A layer.
	 * @param string   $path      Its derivation.
	 * @param bool     $extracted Whether it is taken out of the text.
	 * @param int      $depth     Derivations from the raw text.
	 * @param array    $seen      The layers read, by their hash.
	 * @param array    $out       The layers.
	 * @param bool     $deep      See layers().
	 * @param string[] $unread    See layers().
	 */
	private static function unfold( $text, $path, $extracted, $depth, array &$seen, array &$out, &$deep, array &$unread ) {
		if ( count( $out ) >= self::MAX_LAYERS ) {
			$deep = true;
			return;
		}
		$seen[ hash( 'sha256', $text ) ] = true;
		$out[]                           = array( $path, $text, $extracted );
		// What the text holds first (a data: address, base64), its decodings
		// after: a lock names the nearer layer.
		$more = array();
		$bad  = false;
		foreach ( self::data_bodies( $text, $bad ) as $body ) {
			$more[] = array( $path . '/data', $body, true );
		}
		foreach ( self::base64_spans( $text, $bad ) as $span ) {
			$more[] = array( $path . '/base64', $span, true );
		}
		foreach ( self::decoded( $text ) as $name => $variant ) {
			$more[] = array( $path . '/' . $name, $variant, $extracted );
		}
		if ( $bad ) {
			$unread[] = $path;
		}
		// A layer read already (a decoding that changed nothing among them)
		// is read once, and is no derivation at the depth. The layer of code
		// of a text is read as code even where no comment changed it (the
		// braces counted with the rule of code there; Codex, round 24, A-1),
		// as a leaf: nothing is derived from it.
		foreach ( $more as $next ) {
			if ( isset( $seen[ hash( 'sha256', $next[1] ) ] ) ) {
				if ( '/code' === substr( $next[0], -5 ) && count( $out ) < self::MAX_LAYERS ) {
					$out[] = array( $next[0], $next[1], $extracted );
				}
				continue;
			}
			if ( $depth >= self::MAX_DEPTH ) {
				$deep = true;
				return;
			}
			self::unfold( $next[1], $next[0], $next[2], $depth + 1, $seen, $out, $deep, $unread );
		}
	}

	/**
	 * A text as each decoding the core, JSON, JavaScript, C and CSS know
	 * gives it, by its name; and without the comments of code.
	 *
	 * @param string $text Text.
	 * @return array<string,string>
	 */
	private static function decoded( $text ) {
		$out = array();
		if ( false !== strpos( $text, '&' ) && class_exists( 'WP_HTML_Decoder' ) ) {
			$out['html'] = self::html_decoded( $text );
		}
		if ( false !== strpos( $text, '\\' ) ) {
			$out['json']    = AB_MCP_Sync_Urls::json_unescaped( $text );
			$out['js']      = self::js_unescaped( $text );
			$out['slashes'] = stripcslashes( $text );
			$out['css']     = AB_MCP_Sync_Css::unescaped( $text );
		}
		if ( false !== strpos( $text, '%' ) ) {
			// "+" a space in a query, as parse_str() decodes it (Codex, round
			// 25, A-6: a share text as urlencode() writes it), elsewhere
			// itself (round 26: image/svg+xml, a path).
			$out['percent'] = rawurldecode( (string) preg_replace_callback( self::QUERY_SPAN, static fn( $m ) => str_replace( '+', ' ', $m[0] ), $text ) );
		}
		// Code: the text without its comments; made for a text with braces
		// as well (Codex, round 24, A-1: the braces of code are counted there
		// with every "/" that may begin a RegExp literal).
		if ( false !== strpos( $text, '/*' ) || false !== strpos( $text, '//' ) || false !== strpos( $text, '{' ) ) {
			$out['code'] = self::uncommented( $text );
		}
		return $out;
	}

	/**
	 * A text as WP_HTML_Decoder::decode_text_node() decodes it, asked for each
	 * "&" with what follows it up to the next: no reference holds another "&",
	 * and in a text node none depends on what stands before it. Asked for the
	 * whole text, the core looks at a "&" that begins no reference once more
	 * for every byte before it.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function html_decoded( $text ) {
		$out = array();
		foreach ( explode( '&', $text ) as $n => $part ) {
			$out[] = 0 === $n ? $part : (string) WP_HTML_Decoder::decode_text_node( '&' . $part );
		}
		return implode( '', $out );
	}

	/**
	 * A text with the escapes of JavaScript decoded: \u{XXXX}, \uXXXX (any
	 * code point), \xHH.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function js_unescaped( $text ) {
		return (string) preg_replace_callback(
			'/\\\\u\{([0-9a-fA-F]{1,6})\}|\\\\u([0-9a-fA-F]{4})|\\\\x([0-9a-fA-F]{2})/',
			static function ( $m ) {
				if ( isset( $m[3] ) && '' !== $m[3] ) {
					return chr( hexdec( $m[3] ) );
				}
				$code = hexdec( '' !== $m[1] ? $m[1] : $m[2] );
				if ( ( $code >= 0xD800 && $code <= 0xDFFF ) || $code > 0x10FFFF ) {
					return $m[0];
				}
				return $code < 0x80 ? chr( $code ) : (string) mb_chr( (int) $code, 'UTF-8' );
			},
			$text
		);
	}

	/**
	 * A text without the comments of code (/*…*‍/, //… to the end of the
	 * line), its strings respected (between ", ' or `, an escaped character
	 * part of one, " and ' ended by a line break as well), as
	 * AB_MCP_Sync_Css::read() reads the comments of CSS.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function uncommented( $text ) {
		$out   = '';
		$quote = '';
		$n     = strlen( $text );
		for ( $i = 0; $i < $n; ) {
			// Up to the next character that says anything here, taken at once: in
			// a string a backslash and its end (" and ' end with their line too).
			$run = strcspn( $text, '' === $quote ? "\\\"'`/" : '\\' . $quote . ( '`' === $quote ? '' : "\n\r" ), $i );
			if ( $run > 0 ) {
				$out .= substr( $text, $i, $run );
				$i   += $run;
				continue;
			}
			$c = $text[ $i ];
			if ( '\\' === $c ) {
				$out .= substr( $text, $i, 2 );
				$i   += 2;
				continue;
			}
			if ( '' !== $quote ) {
				$quote = '';
			} elseif ( '"' === $c || "'" === $c || '`' === $c ) {
				$quote = $c;
			} elseif ( '/' === $c && '*' === substr( $text, $i + 1, 1 ) ) {
				$end = strpos( $text, '*/', $i + 2 );
				$i   = false === $end ? $n : $end + 2;
				continue;
			} elseif ( '/' === $c && '/' === substr( $text, $i + 1, 1 ) ) {
				$i += strcspn( $text, "\n\r", $i );
				continue;
			}
			$out .= $c;
			++$i;
		}
		return $out;
	}

	/**
	 * Whether a RegExp literal of JavaScript stands before an offset of a
	 * text (its strings and comments blanked): in a layer of code one that
	 * begins before it, as regexp_in_code() reads the text token by token,
	 * once (Codex, round 24 A-1, round 25 A-1); elsewhere one closed by a
	 * "/" on the same line, after =, (, ",", :, [, !, &, |, ?, {, }, ; or
	 * return, or at the start of a line (Codex, round 23, A-4). Its braces
	 * are none; the count cannot tell.
	 *
	 * @param string         $text  Text, blanked.
	 * @param int            $at    Offset (a name).
	 * @param bool           $code  Whether the text is a layer of code.
	 * @param int|false|null $first Where the first literal of the code
	 *                              begins (false: none), read on first use.
	 * @return bool
	 */
	private static function regexp_literal( $text, $at, $code, &$first ) {
		if ( ! $code ) {
			return 1 === preg_match( '#(?:^|[=(,:\[!&|?{};]|\breturn)\s*/(?:[^/\\\\\n]|\\\\.)+/#m', (string) substr( $text, 0, $at ) );
		}
		if ( null === $first ) {
			$first = self::regexp_in_code( $text );
		}
		return false !== $first && $first < $at;
	}

	/**
	 * Where the first RegExp literal of a text of code (its strings and
	 * comments blanked) begins, read token by token in sequence (Codex,
	 * round 25, A-1: a division before a literal hides none). Decided by
	 * the token before a "/": after an operand it is a division – an
	 * identifier that is no keyword (KEYWORDS; of Unicode where the text is
	 * UTF-8; after "." any name, a property), a number, "]", the end of a
	 * string, ")" except the one of if, while, for or with
	 * (PAREN_KEYWORDS), each also with a postfix ++ or -- after it; else it
	 * begins a literal where another "/" stands on its line (none there: no
	 * literal, read on). The "/" of an end tag of HTML (</a>) begins none.
	 *
	 * @param string $text Text.
	 * @return int|false The offset of its "/", or false.
	 */
	private static function regexp_in_code( $text ) {
		$n       = strlen( $text );
		$i       = 0;
		$operand = false;
		$word    = '';
		$dot     = false;
		$parens  = array();
		// Identifiers of Unicode (Codex, round 26: 1 / π / 3) where the text
		// is UTF-8, else of ASCII.
		$name = 1 === preg_match( '//u', $text ) ? '/\G[\p{L}_$][\p{L}\p{N}_$]*/u' : '/\G[A-Za-z_$][A-Za-z0-9_$]*/';
		while ( $i < $n ) {
			$c = $text[ $i ];
			if ( ctype_space( $c ) ) {
				++$i;
				continue;
			}
			$token    = $word;
			$word     = '';
			$property = $dot;
			$dot      = false;
			// A string (its content blanked): " and ' end at a line break.
			if ( '"' === $c || "'" === $c || '`' === $c ) {
				$i      += 2 + strcspn( $text, '`' === $c ? '`' : $c . "\n\r", $i + 1 );
				$operand = true;
				continue;
			}
			// After "." a name is a property, a keyword as well (obj.if(a),
			// obj.return; Codex, round 26).
			if ( preg_match( $name, $text, $m, 0, $i ) ) {
				$i      += strlen( $m[0] );
				$operand = $property || ! in_array( $m[0], self::KEYWORDS, true );
				$word    = $property ? '' : $m[0];
				continue;
			}
			if ( preg_match( '/\G[0-9][A-Za-z0-9_.]*/', $text, $m, 0, $i ) ) {
				$i      += strlen( $m[0] );
				$operand = true;
				continue;
			}
			++$i;
			if ( '<' === $c && preg_match( '#\G/[A-Za-z]#', $text, $m, 0, $i ) ) {
				// The end tag of HTML around the code (</a>, </code>): no "/"
				// that begins a literal (as before round 24 in this layer).
				++$i;
			} elseif ( '.' === $c ) {
				$dot = true;
			} elseif ( '(' === $c ) {
				$parens[] = in_array( $token, self::PAREN_KEYWORDS, true );
			} elseif ( ')' === $c ) {
				$operand = true !== array_pop( $parens );
				continue;
			} elseif ( ']' === $c ) {
				$operand = true;
				continue;
			} elseif ( ( '+' === $c || '-' === $c ) && $c === substr( $text, $i, 1 ) ) {
				// ++ and --: after an operand postfix (an operand still),
				// else prefix (none).
				++$i;
				continue;
			} elseif ( '/' === $c && ! $operand && false !== strpos( (string) substr( $text, $i, strcspn( $text, "\n\r", $i ) ), '/' ) ) {
				return $i - 1;
			}
			$operand = false;
		}
		return false;
	}

	/**
	 * A text with the content of its strings and its comments blanked (a
	 * space for each byte: the same length), bounded as uncommented()
	 * bounds them, for the braces of code to be counted outside of strings
	 * and comments (Codex, round 22 A-4, round 23 A-4).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function blanked( $text ) {
		$out   = '';
		$quote = '';
		$n     = strlen( $text );
		for ( $i = 0; $i < $n; $i++ ) {
			// Up to the next character that says anything here, taken at once: in
			// a string a backslash and its end (" and ' end with their line too).
			$run = strcspn( $text, '' === $quote ? "\"'`/" : '\\' . $quote . ( '`' === $quote ? '' : "\n\r" ), $i );
			if ( $run > 0 ) {
				$out .= '' === $quote ? substr( $text, $i, $run ) : str_repeat( ' ', $run );
				$i   += $run - 1;
				continue;
			}
			$c = $text[ $i ];
			if ( '' === $quote && '/' === $c && '*' === substr( $text, $i + 1, 1 ) ) {
				$end  = strpos( $text, '*/', $i + 2 );
				$end  = false === $end ? $n : $end + 2;
				$out .= str_repeat( ' ', $end - $i );
				$i    = $end - 1;
				continue;
			}
			if ( '' === $quote && '/' === $c && '/' === substr( $text, $i + 1, 1 ) ) {
				$end  = $i + strcspn( $text, "\n\r", $i );
				$out .= str_repeat( ' ', $end - $i );
				$i    = $end - 1;
				continue;
			}
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					$out .= '  ';
					++$i;
					continue;
				}
				$quote = '';
				$out  .= $c;
				continue;
			}
			if ( '"' === $c || "'" === $c || '`' === $c ) {
				$quote = $c;
			}
			$out .= $c;
		}
		return $out;
	}

	/**
	 * What the data: addresses of a text hold, decoded as the browser
	 * decodes them (the body percent-decoded, then base64 where its
	 * parameters say so), of any type: a text type, or one with a charset,
	 * as UTF-8 by its BOM or charset (utf8()); a body that is then no text
	 * is not read ($bad: the unit locks). Any other type is bytes. A body
	 * that does not decode is no layer (its bytes stand in the text). The
	 * body ends at the quote the address stands in, else at a space, a quote
	 * or ")".
	 *
	 * @param string $text Text.
	 * @param bool   $bad  Set where a body of a text type is no text in UTF-8.
	 * @return string[]
	 */
	private static function data_bodies( $text, &$bad ) {
		if ( ! preg_match_all( '/data:/i', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $hit ) {
			$head = self::data_header( $text, (int) $hit[1] + 5 );
			// No header (Codex, round 23, A-2: a bracket, no "," within HEAD
			// bytes), a parameter twice (A-3) or a type that is none after
			// the tabs and line breaks are removed (round 24, A-2): not read,
			// and where the address stands as an address (address_context();
			// round 24 B-1, round 25 B-1) the unit locks.
			if ( null === $head || false === $head ) {
				if ( self::address_context( $text, (int) $hit[1] ) ) {
					$bad = true;
				}
				continue;
			}
			$start = $head['body'];
			$quote = (int) $hit[1] > 0 ? $text[ (int) $hit[1] - 1 ] : '';
			if ( '"' === $quote || "'" === $quote ) {
				$end = strpos( $text, $quote, $start );
				$end = false === $end ? strlen( $text ) : $end;
			} else {
				$end = $start + strcspn( $text, " \t\n\r\f\"')", $start );
			}
			$body = rawurldecode( (string) substr( $text, $start, $end - $start ) );
			if ( $head['base64'] ) {
				$body = base64_decode( $body, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- what the browser decodes, read.
			}
			if ( ! is_string( $body ) || '' === $body ) {
				continue;
			}
			// A text: in UTF-8, or not read.
			$charset = isset( $head['params']['charset'] ) ? strtolower( $head['params']['charset'] ) : null;
			if ( null !== $charset || 1 === preg_match( self::TEXT_TYPES, $head['type'] ) ) {
				$body = self::utf8( $body, $charset, 1 === preg_match( '#^(?:text/|image/svg\+xml\z|[^/]+/(?:[^+]+\+)?xml\z)#', $head['type'] ) );
				if ( null === $body ) {
					$bad = true;
					continue;
				}
			}
			$out[ hash( 'sha256', $body ) ] = $body;
		}
		return array_values( $out );
	}

	/**
	 * Whether a data: address at an offset stands as an address, as the
	 * structure around it says (Codex, round 24 B-1, round 25 B-1): in CSS
	 * (CSS_CONTEXT), as the value of an address attribute
	 * (AB_MCP_Sync_Urls::URL_ATTRIBUTES, a candidate of a srcset after its
	 * ","), as a string value of JSON (json_value_at()). Quotes in prose,
	 * a text node, another attribute are none.
	 *
	 * @param string $text Text.
	 * @param int    $at   Where "data:" begins.
	 * @return bool
	 */
	private static function address_context( $text, $at ) {
		$before = (string) substr( $text, 0, $at );
		$names  = implode( '|', array_map( 'preg_quote', AB_MCP_Sync_Urls::URL_ATTRIBUTES ) );
		$srcset = implode( '|', array_map( 'preg_quote', AB_MCP_Sync_Urls::SRCSET_ATTRIBUTES ) );
		return 1 === preg_match( self::CSS_CONTEXT, $before )
			|| 1 === preg_match( '#(?<![A-Za-z0-9_\-])(?:(?:' . $names . ')\s*=\s*["\']?|(?:' . $srcset . ')\s*=\s*["\'][^"\']*,)\s*\z#i', $before )
			|| self::json_value_at( $text, $at );
	}

	/**
	 * Whether a data: address at an offset begins a string value of JSON
	 * (white space after its quote allowed) – a block attribute, a context
	 * of the Interactivity API, a meta value, a leaf of a structure, JSON in
	 * a decoded layer: of the "{" and "[" before it, nearest first, those
	 * whose balanced span (JSON_SPAN) closes before it hold it not; of the
	 * others the first that json_decode() reads tells whether a string
	 * value begins there (not a key). Deeper than json_decode() reads, or
	 * more than JSON_TRIES of them that no reading decides: not read, so
	 * it stands as one.
	 *
	 * @param string $text Text.
	 * @param int    $at   Where "data:" begins.
	 * @return bool
	 */
	private static function json_value_at( $text, $at ) {
		$quote = $at - 1;
		while ( $quote > 0 && ctype_space( $text[ $quote ] ) ) {
			--$quote;
		}
		if ( ! preg_match_all( '/[\[{]/', (string) substr( $text, 0, max( 0, $quote ) ), $m, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}
		$tries = 0;
		foreach ( array_reverse( $m[0] ) as $open ) {
			$from  = (int) $open[1];
			$found = preg_match( self::JSON_SPAN, $text, $span, 0, $from );
			if ( $found && $from + strlen( $span[0] ) <= $quote ) {
				continue;
			}
			if ( ++$tries > self::JSON_TRIES ) {
				return true;
			}
			if ( ! $found ) {
				continue;
			}
			$value = json_decode( $span[0] );
			if ( JSON_ERROR_DEPTH === json_last_error() ) {
				return true;
			}
			if ( ! is_object( $value ) && ! is_array( $value ) ) {
				continue;
			}
			foreach ( AB_MCP_Sync_Json::string_spans( $span[0] ) as $string ) {
				if ( $from + $string[0] === $quote ) {
					$after = $quote + $string[1];
					return ':' !== substr( $text, $after + strspn( $text, " \t\n\r", $after ), 1 );
				}
			}
			return false;
		}
		return false;
	}

	/**
	 * The header of a data: address as the MIME Sniffing Standard parses a
	 * MIME type (Codex, round 22, A-2): type/subtype, then parameters at
	 * ";", each name=value with the value as a token or a quoted string (a
	 * backslash escapes a character in it), white space around them
	 * allowed, in any order; "base64" as the last token says the body is
	 * base64 (the fetch standard); an empty type is text/plain. The header
	 * ends at the first "," outside a quoted string; a bracket or a quote
	 * of HTML in it, or no "," within HEAD bytes, is no header (null). Tabs
	 * and line breaks are removed first, as the URL parser removes them
	 * (Codex, round 24, A-2); a type that is then none (white space, a
	 * control character, no "/") is false, as is a parameter twice (Codex,
	 * round 23, A-3: the standard keeps the first, the net decides
	 * nothing). Names and the type in lower case, a value as written.
	 *
	 * @param string $text Text.
	 * @param int    $at   Where the header begins (after "data:").
	 * @return array{type:string,params:array<string,string>,base64:bool,body:int}|null|false
	 */
	private static function data_header( $text, $at ) {
		$n      = min( strlen( $text ), $at + self::HEAD );
		$quoted = false;
		$end    = null;
		$head   = '';
		for ( $i = $at; $i < $n; $i++ ) {
			$c = $text[ $i ];
			if ( "\t" === $c || "\n" === $c || "\r" === $c ) {
				continue;
			}
			$head .= $c;
			if ( $quoted ) {
				if ( '\\' === $c ) {
					$head .= (string) substr( $text, ++$i, 1 );
				} elseif ( '"' === $c ) {
					$quoted = false;
				}
				continue;
			}
			if ( '"' === $c ) {
				$quoted = true;
			} elseif ( ',' === $c ) {
				$end = $i;
				break;
			} elseif ( false !== strpos( "<>()'", $c ) ) {
				return null;
			}
		}
		if ( null === $end ) {
			return null;
		}
		$head   = (string) substr( $head, 0, -1 );
		$parts  = array();
		$part   = '';
		$quoted = false;
		$m      = strlen( $head );
		for ( $i = 0; $i < $m; $i++ ) {
			$c = $head[ $i ];
			if ( $quoted ) {
				if ( '\\' === $c && $i + 1 < $m ) {
					$part .= $head[ ++$i ];
					continue;
				}
				$quoted = '"' !== $c;
				if ( $quoted ) {
					$part .= $c;
				}
				continue;
			}
			if ( '"' === $c ) {
				$quoted = true;
			} elseif ( ';' === $c ) {
				$parts[] = $part;
				$part    = '';
			} else {
				$part .= $c;
			}
		}
		$parts[] = $part;
		$type    = strtolower( trim( (string) array_shift( $parts ) ) );
		if ( '' !== $type && ! preg_match( '#^[A-Za-z0-9!\#$&^_.+\-]+/[A-Za-z0-9!\#$&^_.+\-]+\z#', $type ) ) {
			return false;
		}
		$params  = array();
		$base64  = false;
		foreach ( $parts as $i => $param ) {
			$param = trim( $param );
			$eq    = strpos( $param, '=' );
			if ( false === $eq ) {
				$base64 = $base64 || ( $i === count( $parts ) - 1 && 'base64' === strtolower( $param ) );
				continue;
			}
			$key = strtolower( trim( substr( $param, 0, $eq ) ) );
			if ( isset( $params[ $key ] ) ) {
				return false;
			}
			$params[ $key ] = trim( substr( $param, $eq + 1 ) );
		}
		return array(
			'type'   => '' === $type ? 'text/plain' : $type,
			'params' => $params,
			'base64' => $base64,
			'body'   => $end + 1,
		);
	}

	/**
	 * The spans of base64 in a text (BASE64) whose bytes are a text: UTF-8,
	 * or UTF-16 or UTF-32 by a BOM (utf8()); one with a BOM that is then no
	 * text is not read ($bad); bytes that are no text (a binary) are no
	 * layer.
	 *
	 * @param string $text Text.
	 * @param bool   $bad  Set where a span with a BOM is no text in UTF-8.
	 * @return string[]
	 */
	private static function base64_spans( $text, &$bad ) {
		if ( ! preg_match_all( self::BASE64, $text, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $span ) {
			if ( strlen( $span ) < self::MIN_BASE64 ) {
				continue;
			}
			$bytes = base64_decode( $span, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a layer of text, read.
			if ( ! is_string( $bytes ) || '' === $bytes ) {
				continue;
			}
			$utf8 = self::utf8( $bytes, null );
			if ( null === $utf8 ) {
				if ( null !== self::bom( $bytes ) ) {
					$bad = true;
				}
				continue;
			}
			$out[ hash( 'sha256', $utf8 ) ] = $utf8;
		}
		return array_values( $out );
	}

	/**
	 * Bytes as a text in UTF-8: by their BOM (UTF-8, UTF-16LE/BE,
	 * UTF-32LE/BE), else by the charset given (UTF-16 as the Encoding
	 * Standard reads the label: little-endian; ISO-8859-1, Windows-1252, the
	 * labels of UTF-8 and ASCII as they are), else as they are; null where
	 * they are no text in UTF-8 after that (a null byte, invalid bytes, a
	 * charset that is not known), or where no function transcodes
	 * (mb_convert_encoding(), iconv(): fail closed).
	 *
	 * For XML (an SVG, a text type; Codex, round 22, A-2) the first bytes of
	 * a document without a BOM as Appendix F of the XML specification
	 * guesses them (XML_STARTS) come before the charset given, and the
	 * encoding="…" of its declaration after it.
	 *
	 * @param string      $bytes   Bytes.
	 * @param string|null $charset The charset declared, in lower case, or null.
	 * @param bool        $xml     Whether the bytes are XML (a text type, an SVG).
	 * @return string|null
	 */
	public static function utf8( $bytes, $charset, $xml = false ) {
		$from = null;
		$bom  = self::bom( $bytes );
		if ( null !== $bom ) {
			$from  = $bom[0];
			$bytes = (string) substr( $bytes, $bom[1] );
		} elseif ( $xml ) {
			foreach ( self::XML_STARTS as $start => $guess ) {
				if ( 0 === strncmp( $bytes, $start, strlen( $start ) ) ) {
					$from = $guess;
					break;
				}
			}
		}
		if ( null === $from && null !== $charset && '' !== $charset ) {
			if ( ! isset( self::LABELS[ $charset ] ) ) {
				return null;
			}
			$from = self::LABELS[ $charset ];
		}
		if ( null === $from && $xml && preg_match( '/^<\?xml[^>]*?\sencoding\s*=\s*["\']([A-Za-z0-9._-]+)["\']/', $bytes, $m ) ) {
			$label = strtolower( $m[1] );
			if ( ! isset( self::LABELS[ $label ] ) ) {
				return null;
			}
			$from = self::LABELS[ $label ];
		}
		if ( null === $from || 'UTF-8' === $from ) {
			return self::is_text( $bytes ) ? $bytes : null;
		}
		$text = self::transcoded( $bytes, $from );
		return null !== $text && self::is_text( $text ) ? $text : null;
	}

	/**
	 * @param string $bytes Bytes.
	 * @return array{0:string,1:int}|null The charset a BOM gives and its length.
	 */
	private static function bom( $bytes ) {
		foreach ( array(
			"\xFF\xFE\x00\x00" => 'UTF-32LE',
			"\x00\x00\xFE\xFF" => 'UTF-32BE',
			"\xFF\xFE"         => 'UTF-16LE',
			"\xFE\xFF"         => 'UTF-16BE',
			"\xEF\xBB\xBF"     => 'UTF-8',
		) as $mark => $charset ) {
			if ( 0 === strncmp( $bytes, $mark, strlen( $mark ) ) ) {
				return array( $charset, strlen( $mark ) );
			}
		}
		return null;
	}

	/**
	 * @param string $bytes Bytes.
	 * @param string $from  Charset.
	 * @return string|null In UTF-8; null where no function transcodes or it fails.
	 */
	private static function transcoded( $bytes, $from ) {
		if ( function_exists( 'mb_convert_encoding' ) ) {
			// Bytes that are no text of the charset give no text (the
			// conversion would put a "?" in their place).
			if ( ! mb_check_encoding( $bytes, $from ) ) {
				return null;
			}
			$out = @mb_convert_encoding( $bytes, 'UTF-8', $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a charset the extension does not know gives null below.
			return is_string( $out ) ? $out : null;
		}
		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( $from, 'UTF-8', $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
			return is_string( $out ) ? $out : null;
		}
		return null;
	}

	/**
	 * @param string $bytes Bytes.
	 * @return bool Whether they are a text: UTF-8 without a null byte.
	 */
	private static function is_text( $bytes ) {
		return false === strpos( $bytes, "\0" ) && 1 === preg_match( '//u', $bytes );
	}

	/**
	 * The scalars of the serialized format in the strict form serialize()
	 * writes them (serialized_strings()): an integer with its sign, a float
	 * as PHP writes one (digits, a fraction, an exponent, INF, NAN), a
	 * boolean 0 or 1, each to its ";".
	 */
	const SCALARS = array(
		'i' => '/\Gi:[+-]?\d+;/',
		'd' => '/\Gd:(?:[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?|[+-]?INF|NAN);/',
		'b' => '/\Gb:[01];/',
	);

	/**
	 * Every string of a serialized text, in order, keys and values, read by
	 * the format as AB_MCP_Sync_Canon::unserialized() lets it through (its
	 * check of the records refused every other record before: a:<n>:{, s:<n>:"…";,
	 * i:…;, d:…;, b:…;, N;, }), each by the length it states, a string that
	 * unpacking drops among them (the first value of a key twice, what
	 * follows the end of the value). Null where the text is not read so to
	 * its end, a scalar not in its strict form (SCALARS) among them: every
	 * byte belongs to a record, else the text is read as a whole.
	 *
	 * @param string $text A serialized text, trimmed.
	 * @return string[]|null
	 */
	private static function serialized_strings( $text ) {
		$out = array();
		$n   = strlen( $text );
		$i   = 0;
		while ( $i < $n ) {
			$c = $text[ $i ];
			if ( 's' === $c ) {
				if ( ! preg_match( '/\Gs:(\d+):"/', $text, $m, 0, $i ) ) {
					return null;
				}
				$len = (int) $m[1];
				$i  += strlen( $m[0] );
				if ( $len > $n - $i || '";' !== substr( $text, $i + $len, 2 ) ) {
					return null;
				}
				$out[] = (string) substr( $text, $i, $len );
				$i    += $len + 2;
			} elseif ( 'a' === $c ) {
				if ( ! preg_match( '/\Ga:\d+:\{/', $text, $m, 0, $i ) ) {
					return null;
				}
				$i += strlen( $m[0] );
			} elseif ( 'i' === $c || 'd' === $c || 'b' === $c ) {
				// A scalar only in the strict form PHP writes it (Codex round 2 of
				// branch 11b, A: i:password=…; is no number); anything else is
				// no record: the text is read as a whole.
				if ( ! preg_match( self::SCALARS[ $c ], $text, $m, 0, $i ) ) {
					return null;
				}
				$i += strlen( $m[0] );
			} elseif ( 'N' === $c && 'N;' === substr( $text, $i, 2 ) ) {
				$i += 2;
			} elseif ( '}' === $c ) {
				++$i;
			} else {
				return null;
			}
		}
		return $out;
	}

	/**
	 * The text of a stored value, whose references are counted: the value
	 * itself, or the texts of an unpacked structure, its keys and its leaves,
	 * one per line (a key is no text a reader rewrites: an address with an
	 * id in it is one no reader read).
	 *
	 * @param mixed $raw Value.
	 * @return string
	 */
	private static function text( $raw ) {
		if ( is_string( $raw ) ) {
			return $raw;
		}
		if ( ! is_array( $raw ) ) {
			return '';
		}
		$out = array();
		self::strings( $raw, $out );
		return implode( "\n", $out );
	}

	/**
	 * The keys and leaves of a structure that are texts, not empty, in order.
	 *
	 * @param array    $value Structure.
	 * @param string[] $out   The texts.
	 * @return void
	 */
	private static function strings( array $value, array &$out ) {
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && '' !== $key ) {
				$out[] = $key;
			}
			if ( is_array( $item ) ) {
				self::strings( $item, $out );
			} elseif ( is_string( $item ) && '' !== $item ) {
				$out[] = $item;
			}
		}
	}

	/* ------------------------------------------------------------- count */

	/**
	 * The (space, id) pairs the addresses of a layer name (see the header),
	 * as space:id, an id in a spelling that is not read as space:?; a pair
	 * as often as it is named.
	 *
	 * @param string $text A layer.
	 * @param array  $ctx  Context.
	 * @return string[]
	 */
	public static function references( $text, array $ctx ) {
		$text = (string) $text;
		// Without a digit from 1 to 9 no address names an object: not asked
		// (the readers answer nothing for each; this spares the asking).
		if ( ! preg_match( '/[1-9]/', $text ) ) {
			return array();
		}
		$pairs = array();
		$spans = array();
		// The address tokens first: from every host to the end of an
		// address, read whole (a host of no site names nothing, whatever
		// follows its "#").
		// Every host, and an address of SCHEMES (mailto:?body=…; Codex, round
		// 23, A-1): a host of no site names the values of its query.
		foreach ( array( AB_MCP_Sync_Urls::HOST, AB_MCP_Sync_Urls::SCHEMES ) as $pattern ) {
			if ( ! preg_match_all( $pattern, $text, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$pass = self::pass( $spans );
			foreach ( $m[0] as $host ) {
				$at = (int) $host[1];
				if ( self::inside( $at, $pass ) ) {
					continue;
				}
				$url     = self::extent( $text, $at );
				$spans[] = array( $at, $at + strlen( $url ) );
				self::read_to( $at + strlen( $url ), $pass );
				array_push( $pairs, ...self::pairs( $url, $ctx ) );
			}
		}
		// Outside the tokens: every root-relative address (as a text node is
		// read, AB_MCP_Sync_Urls::ROOT), with its path and its query.
		if ( preg_match_all( AB_MCP_Sync_Urls::ROOT, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$pass = self::pass( $spans );
			foreach ( $m[0] as $start ) {
				$at = (int) $start[1];
				if ( self::inside( $at, $pass ) ) {
					continue;
				}
				$url     = self::extent( $text, $at );
				$spans[] = array( $at, $at + strlen( $url ) );
				self::read_to( $at + strlen( $url ), $pass );
				array_push( $pairs, ...self::pairs( $url, $ctx ) );
			}
		}
		// And every query, whatever stands before its "?" or "&": read as the
		// query of an address relative to the page.
		if ( preg_match_all( self::QUERY, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			$pass = self::pass( $spans );
			foreach ( $m[0] as $start ) {
				$at = (int) $start[1];
				if ( self::inside( $at, $pass ) ) {
					continue;
				}
				$query = self::extent( $text, $at );
				array_push( $pairs, ...self::pairs( '?' . substr( $query, 1 ), $ctx ) );
			}
		}
		return $pairs;
	}

	/**
	 * @param string $url An address, to its end.
	 * @param array  $ctx Context.
	 * @return string[] Its pairs (AB_MCP_Sync_Urls::pairs()); none without a digit from 1 to 9.
	 */
	private static function pairs( $url, array $ctx ) {
		return preg_match( '/[1-9]/', $url ) ? AB_MCP_Sync_Urls::pairs( $url, $ctx ) : array();
	}

	/**
	 * An address from an offset to its end (AB_MCP_Sync_Urls::EXTENT), the
	 * punctuation after it none of it (as the prose is read).
	 *
	 * @param string $text Text.
	 * @param int    $at   Offset.
	 * @return string
	 */
	private static function extent( $text, $at ) {
		preg_match( AB_MCP_Sync_Urls::EXTENT, $text, $m, 0, $at );
		return (string) preg_replace( '/[.,;:!)\]]+\z/', '', $m[0] );
	}

	/**
	 * One pass over a text from its start to its end: the spans read before
	 * it by their start, the next of them, and the furthest end of those
	 * that begin at or before the offset asked last. So each span is looked
	 * at once in a pass, not once for every offset: the time grows with the
	 * text, not with the square of its addresses.
	 *
	 * @param array $spans Spans (start, end).
	 * @return array{spans:array,next:int,end:int}
	 */
	private static function pass( array $spans ) {
		sort( $spans );
		return array(
			'spans' => $spans,
			'next'  => 0,
			'end'   => 0,
		);
	}

	/**
	 * A span the pass itself read, from the offset asked last.
	 *
	 * @param int   $end  Its end.
	 * @param array $pass See pass().
	 * @return void
	 */
	private static function read_to( $end, array &$pass ) {
		$pass['end'] = max( $pass['end'], $end );
	}

	/**
	 * @param int   $at   Offset, never before the one asked last in the pass.
	 * @param array $pass See pass().
	 * @return bool Whether it lies in a span.
	 */
	private static function inside( $at, array &$pass ) {
		while ( isset( $pass['spans'][ $pass['next'] ] ) && $pass['spans'][ $pass['next'] ][0] <= $at ) {
			self::read_to( $pass['spans'][ $pass['next'] ][1], $pass );
			++$pass['next'];
		}
		return $at < $pass['end'];
	}

	/**
	 * The names of credentials with a value beside them in a layer (see the
	 * header), normalised, each once.
	 *
	 * @param string   $text        A layer.
	 * @param string[] $extra       AB_MCP_Redactor::extra_keys().
	 * @param bool     $undecidable Set where the braces of code cannot be
	 *                              counted, or PCRE gives up at a limit.
	 * @param bool     $code        Whether the layer is one of code.
	 * @param bool     $basic       Whether Basic in the header Authorization
	 *                              counts (prose_unit(): not in post_content).
	 * @return string[]
	 */
	public static function credentials( $text, array $extra, &$undecidable = null, $code = false, $basic = true ) {
		$text  = (string) $text;
		$found = array();
		foreach ( array(
			// The value looked at, not taken: it may begin with the next name.
			'/(?<![A-Za-z0-9_\-.\x80-\xFF])(' . self::NAME . ')["\'`]?\s*\]?\s*=(?!=)>?\s*(?=' . self::VALUE . ')/',
			// A key of the serialized format with a value (the steering,
			// 09.11.2026): s:8:"password";s:6:"…"; or i:… in a text that is
			// not unpacked (a column, a leaf, a fragment in prose).
			'/s:\d+:"(' . self::NAME . ')";(?:s:[1-9]\d*:"|[id]:)/',
			// So is the value here: its quote may open the next name.
			'/["\'`](' . self::NAME . self::BRACKETS . ')["\'`]\s*:\s*(?=' . self::VALUE . ')/',
			// And here: the brace of an object in it ({a:{token:x}}).
			'/\{\s*-{0,2}(' . self::NAME . ')\s*:\s*(?=' . self::VALUE . ')/',
			'/^\s*(' . self::NAME . ')\s*:\s*["\'`]\s*[^"\'`\s]/',
		) as $pattern ) {
			if ( self::hits( $pattern, $text, $m, 0, $undecidable ) ) {
				$found = array_merge( $found, $m[1] );
			}
		}
		// The tokens of a service and a JSON Web Token, in any context, by
		// their form (the steering, 09.11.2026).
		// A documented example frees only itself, as the whole value (EXAMPLES).
		foreach ( self::TOKENS as $pattern => $name ) {
			if ( self::hits( $pattern, $text, $m, PREG_OFFSET_CAPTURE, $undecidable ) ) {
				foreach ( $m[0] as $hit ) {
					if ( ! self::example( self::whole( $text, (int) $hit[1], 'aws_access_key_id' === $name ? '/' : '' ) ) ) {
						$found[] = $name;
						break;
					}
				}
			}
		}
		if ( self::hits( self::JWT, $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $undecidable ) ) {
			foreach ( $m as $hit ) {
				if ( self::jwt( $hit[1][0], $hit[2][0], $hit[3][0] ) && ! self::example( self::whole( $text, (int) $hit[0][1] ) ) ) {
					$found[] = 'access_token';
					break;
				}
			}
		}
		// A private key in PEM by its frame and its body (the steering,
		// 09.11.2026): «...», «…», «(dein Schlüssel)» in it are no base64.
		if ( self::hits( self::PEM, $text, $m, 0, $undecidable ) ) {
			foreach ( $m[3] as $body ) {
				if ( self::pem( $body ) ) {
					$found[] = 'private_key';
					break;
				}
			}
		}
		// A login cookie of WordPress by the form of its value (the steering,
		// 09.11.2026): «wordpress_logged_in_[hash]», a value cut short («…»)
		// are none.
		if ( 1 === preg_match( self::COOKIE, $text ) ) {
			$found[] = 'auth_token';
		}
		// The header Authorization with Bearer or Basic at the start of a
		// line or of a field (Codex round 1 of branch 11b, A1; the steering,
		// 09.11.2026): Bearer with a value in the form of a token, Basic with
		// the base64 of user:password where the place counts Basic ($basic,
		// prose_unit(); Thomas, 09.11.2026 vormittags), bearer() and basic().
		if ( self::hits( self::AUTHORIZATION, $text, $m, PREG_SET_ORDER, $undecidable ) ) {
			foreach ( $m as $hit ) {
				if ( 'basic' === strtolower( $hit[1] ) ? $basic && self::basic( $hit[2] ) : self::bearer( $hit[2] ) ) {
					$found[] = 'authorization';
					break;
				}
			}
		}
		// In code a name after "," or ";" as well: where a "{" is open before
		// it (in prose, «Name, Token: "abc"» is none), the braces counted
		// with the strings blanked (a "}" in a string closes none; Codex,
		// round 22, A-4). Where the count cannot decide – more closed than
		// opened, or a RegExp literal before the name, whose braces are
		// none (Codex, round 23, A-4) – it is undecidable: the net locks.
		if ( self::hits( '/[,;]\s*-{0,2}(' . self::NAME . ')\s*:\s*(?=' . self::VALUE . ')/', $text, $m, PREG_OFFSET_CAPTURE, $undecidable ) ) {
			$blanked = self::blanked( $text );
			$first   = null;
			foreach ( $m[1] as $hit ) {
				// Asked for the name of a credential only: any other is none,
				// inside braces or not. The end of a block of a plugin
				// (<!-- /wp:acme/box -->) reads as a literal of code, and a
				// style attribute after it (a:1;b:2) as names.
				if ( ! AB_MCP_Sync_Credentials::names_credential( (string) $hit[0], $extra ) ) {
					continue;
				}
				$before = (string) substr( $blanked, 0, (int) $hit[1] );
				$open   = substr_count( $before, '{' ) - substr_count( $before, '}' );
				if ( $open > 0 ) {
					$found[] = $hit[0];
				} elseif ( $open < 0 || self::regexp_literal( $blanked, (int) $hit[1], $code, $first ) ) {
					$undecidable = true;
				}
			}
		}
		// A name as the value of a field name or key, a field value or
		// secret beside it.
		if ( self::hits( '/(?<![A-Za-z0-9_])(?:name|key)["\'`]?\s*[:=]>?\s*["\'`]?(' . self::NAME . self::BRACKETS . ')/i', $text, $m, PREG_OFFSET_CAPTURE, $undecidable ) ) {
			foreach ( $m[1] as $hit ) {
				$from   = max( 0, (int) $hit[1] - self::WINDOW );
				$window = (string) substr( $text, $from, (int) $hit[1] - $from + strlen( $hit[0] ) + self::WINDOW );
				if ( preg_match( '/(?<![A-Za-z0-9_])(?:value|secret)["\'`]?\s*[:=]>?\s*' . self::VALUE . '/i', $window ) ) {
					$found[] = $hit[0];
				}
			}
		}
		$out = array();
		// Each name asked once: a long text of JSON holds the same few over and over.
		foreach ( array_unique( $found ) as $name ) {
			if ( AB_MCP_Sync_Credentials::names_credential( (string) $name, $extra ) ) {
				$out[ AB_MCP_Redactor::normalize_key( (string) $name ) ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * The hits of a pattern in a text, as preg_match_all() counts them. Where
	 * PCRE gives up at one of its limits there is no answer, which is not
	 * «none»: undecidable, never clean.
	 *
	 * @param string $pattern     Pattern.
	 * @param string $text        Text.
	 * @param array  $m           The hits.
	 * @param int    $flags       Flags of preg_match_all().
	 * @param bool   $undecidable Set where PCRE gave up.
	 * @return int
	 */
	private static function hits( $pattern, $text, &$m, $flags, &$undecidable ) {
		$count = preg_match_all( $pattern, $text, $m, $flags );
		if ( false === $count ) {
			$undecidable = true;
		}
		return (int) $count;
	}

	/**
	 * Whether three parts are a JSON Web Token (JWT): the header base64url
	 * that decodes to an object of JSON with «alg», the payload and the
	 * signature base64url that decodes (no part of a length that leaves one
	 * character over).
	 *
	 * @param string $header    The first part.
	 * @param string $payload   The second part.
	 * @param string $signature The third part.
	 * @return bool
	 */
	public static function jwt( $header, $payload, $signature ) {
		foreach ( array( $header, $payload, $signature ) as $part ) {
			if ( 1 === strlen( (string) $part ) % 4 ) {
				return false;
			}
		}
		$json = base64_decode( strtr( (string) $header, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the header of a token, read.
		$head = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $head ) && array_key_exists( 'alg', $head );
	}

	/**
	 * Whether the body of a private key in PEM is valid base64: its lines (a
	 * <br> of HTML a line break as well) without the headers of an encrypted
	 * key (Proc-Type, DEK-Info, Version: a name and «: ») and the checksum of
	 * PGP («=» and four), together the alphabet of base64 with its padding
	 * and a length of a multiple of four (what base64_decode() then decodes
	 * strictly). A sentence, a word of another length, «...» or «…» are
	 * none.
	 *
	 * @param string $body The text between the BEGIN and END lines.
	 * @return bool
	 */
	public static function pem( $body ) {
		$base64 = '';
		foreach ( preg_split( '/\r\n|\r|\n|<br\s*\/?>/i', (string) $body ) as $line ) {
			$line = trim( (string) $line );
			if ( 1 !== preg_match( '/^[A-Za-z][A-Za-z0-9-]*:\s|^=[A-Za-z0-9+\/]{4}\z/', $line ) ) {
				$base64 .= $line;
			}
		}
		return 1 === preg_match( '/^[A-Za-z0-9+\/]+={0,2}\z/', $base64 ) && 0 === strlen( $base64 ) % 4;
	}

	/**
	 * Whether a unit is the text of a post, where Basic in the header
	 * Authorization counts for nothing (Thomas, 09.11.2026 vormittags, «A:
	 * nach Kontext»; limit C as credentials in prose, as wp_get_post hands
	 * out the raw content anyway, includes/tools/class-tools-content.php:83):
	 * the column post_content of any kind but the CSS of a theme, as the kinds
	 * and the export (AB_MCP_Sync_Export::checked_content()) name it. Every
	 * other unit (meta of a post, a term, a menu item; an option; a widget;
	 * post_excerpt, the description of a term) counts Basic, every pair.
	 *
	 * @param string $kind Kind.
	 * @param string $at   The unit.
	 * @return bool
	 */
	public static function prose_unit( $kind, $at ) {
		return 'custom_css' !== $kind && in_array( $at, array( 'post_content', 'content:post_content' ), true );
	}

	/**
	 * Whether the value after Bearer in the header Authorization has the form
	 * of a token (the steering after Codex round 4 of branch 11b, 09.11.2026):
	 * the characters of a token at its start (BEARER_TOKEN; one «.» at its
	 * end ends a sentence, sentence_end()), TOKEN_LENGTH or more, with a digit or without. Free: a
	 * placeholder (YOUR_TOKEN, xxx, ...; <token>, $TOKEN, {token}, *** and
	 * &lt;token&gt; have no character of a token at all), a placeholder in the
	 * form of words (WORD_PLACEHOLDER), a documented example as the whole
	 * value (EXAMPLES), a value cut short («…» or «...» right after it, «...»
	 * in it), one shorter than TOKEN_LENGTH. A token of a
	 * service in its form and a JSON Web Token count anywhere (TOKENS, JWT).
	 *
	 * @param string $value The word after the scheme.
	 * @return bool
	 */
	public static function bearer( $value ) {
		$value = (string) $value;
		if ( ! preg_match( self::BEARER_TOKEN, $value, $m ) ) {
			return false;
		}
		$rest = (string) substr( $value, strlen( $m[0] ) );
		if ( false !== strpos( $m[0], '...' ) || 0 === strpos( $rest, '...' ) || 0 === strpos( $rest, "\u{2026}" ) ) {
			return false;
		}
		$token = self::sentence_end( $m[0] );
		return strlen( $token ) >= self::TOKEN_LENGTH && ! self::placeholder( $token ) && 1 !== preg_match( self::WORD_PLACEHOLDER, $token ) && ! self::example( $token );
	}

	/**
	 * Whether the value after Basic in the header Authorization is a pair:
	 * base64 at its start that decodes to a text user:password, without a
	 * sign of control, the two not both empty, the password (where it is
	 * empty, the user: a key as the user) no placeholder (YOUR_PASSWORD,
	 * <password>, xxxx xxxx …). Every other pair counts, a documented example
	 * as well (Aladdin:open sesame, user:password) and a default (admin:admin):
	 * the place decides (prose_unit(); Thomas, 09.11.2026 vormittags, «A: nach
	 * Kontext»), no list.
	 *
	 * @param string $value The word after the scheme.
	 * @return bool
	 */
	public static function basic( $value ) {
		if ( ! preg_match( '#^[A-Za-z0-9+/]+={0,2}#', (string) $value, $m ) ) {
			return false;
		}
		$pair = base64_decode( $m[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the pair of Basic, read.
		if ( ! is_string( $pair ) || ! self::is_text( $pair ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $pair ) ) {
			return false;
		}
		$at = strpos( $pair, ':' );
		if ( false === $at || 1 === strlen( $pair ) ) {
			return false;
		}
		$password = (string) substr( $pair, $at + 1 );
		return ! self::placeholder( '' === $password ? (string) substr( $pair, 0, $at ) : $password );
	}

	/**
	 * Whether a value is a placeholder: exactly one of PLACEHOLDER, as the
	 * whole value.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function placeholder( $value ) {
		return 1 === preg_match( self::PLACEHOLDER, (string) $value );
	}

	/**
	 * Whether a value is a documented example: its SHA-256 one of EXAMPLES,
	 * the value as a whole.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function example( $value ) {
		return isset( self::EXAMPLES[ hash( 'sha256', (string) $value ) ] );
	}

	/**
	 * The whole value of a token from where its match begins: the run of
	 * TOKEN_CHARS from there (AKIA…EXAMPLE2 to its end), without one «.» at
	 * its end, which ends a sentence (sentence_end()); for a key of AWS to a
	 * «/», where the scope of SigV4 begins (the documented key in
	 * AKIAIOSFODNN7…/20130524/us-east-1/s3/aws4_request is the example).
	 *
	 * @param string $text Text.
	 * @param int    $at   Where the match begins.
	 * @param string $stop A character of a token that ends the value here.
	 * @return string
	 */
	private static function whole( $text, $at, $stop = '' ) {
		$chars = '' === $stop ? self::TOKEN_CHARS : str_replace( $stop, '', self::TOKEN_CHARS );
		return self::sentence_end( (string) substr( (string) $text, $at, strspn( (string) $text, $chars, $at ) ) );
	}

	/**
	 * A value without the one «.» at its end that ends a sentence, never more
	 * (Codex round 5 of branch 11b, A5): «….» is the value, «…..» is the
	 * value and a «.» of its own, before the length and the comparison with
	 * EXAMPLES.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function sentence_end( $value ) {
		return '.' === substr( (string) $value, -1 ) ? (string) substr( (string) $value, 0, -1 ) : (string) $value;
	}

	/**
	 * The names a field path of the credential check names, normalised:
	 * the path as a whole (an extra name with a dot) and each part at "."
	 * and "]", without the "~" of a flat key.
	 *
	 * @param string $field Path (0.api_key, ~token, raw.nested.clientSecret).
	 * @return string[]
	 */
	private static function field_names( $field ) {
		$names = array( $field );
		foreach ( preg_split( '/[.\]]/', $field ) as $part ) {
			$names[] = $part;
		}
		$out = array();
		foreach ( $names as $name ) {
			$name = ltrim( $name, '~' );
			if ( '' !== $name ) {
				$out[] = AB_MCP_Redactor::normalize_key( $name );
			}
		}
		return array_values( array_unique( $out ) );
	}
}
