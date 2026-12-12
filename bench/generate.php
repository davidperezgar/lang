<?php
/**
 * Generates a benchmark database for one data model.
 *
 * Usage:
 *   php bench/generate.php --source=wp --db=bench_100k_3_tax --posts=100000 --languages=3 --model=tax
 *
 * Models:
 *   tax      Lang v0.1: wp_language + wp_translation_group terms. Posts in the
 *            default language have no language term.
 *   taxall   Same, but every post has a language term (default language too).
 *   col      wp_posts.post_locale + wp_posts.post_translation_group columns.
 *
 * The content is the same for every model with the same --posts and
 * --languages (fixed random seed), so the models can be compared directly.
 *
 * Runs against MySQL directly (mysqli) because inserting hundreds of
 * thousands of posts through wp_insert_post() would take hours. The source
 * database must be a fresh WordPress install; its tables are copied.
 *
 * @package Lang
 */

$opts = getopt( '', array( 'host::', 'user::', 'pass::', 'source::', 'db:', 'posts:', 'languages:', 'model:', 'prefix::' ) );

$host      = $opts['host'] ?? '127.0.0.1';
$user      = $opts['user'] ?? 'root';
$pass      = $opts['pass'] ?? 'root';
$source    = $opts['source'] ?? 'wp';
$db        = $opts['db'];
$total     = (int) $opts['posts'];
$num_langs = (int) $opts['languages'];
$model     = $opts['model'];
$p         = $opts['prefix'] ?? 'wp_';

if ( ! in_array( $model, array( 'tax', 'taxall', 'col' ), true ) || $total < 1 || $num_langs < 2 ) {
	fwrite( STDERR, "Invalid arguments.\n" );
	exit( 1 );
}

$all_locales = array( 'en_US', 'es_ES', 'fr_FR', 'de_DE', 'it_IT', 'pt_PT', 'nl_NL', 'ca', 'pl_PL', 'sv_SE' );
$locales     = array_slice( $all_locales, 0, $num_langs );
$default     = $locales[0];

$m = new mysqli( $host, $user, $pass );
$m->set_charset( 'utf8mb4' );

function q( $sql ) {
	global $m;
	if ( ! $m->query( $sql ) ) {
		fwrite( STDERR, $m->error . "\n" . substr( $sql, 0, 500 ) . "\n" );
		exit( 1 );
	}
}

function esc( $value ) {
	global $m;
	return "'" . $m->real_escape_string( (string) $value ) . "'";
}

/**
 * Buffers rows and flushes them as multi-row INSERTs.
 */
class Batch {
	private $table;
	private $columns;
	private $rows = array();

	public function __construct( $table, array $columns ) {
		$this->table   = $table;
		$this->columns = $columns;
	}

	public function add( array $values ) {
		$this->rows[] = '(' . implode( ',', array_map( 'esc', $values ) ) . ')';
		if ( count( $this->rows ) >= 2000 ) {
			$this->flush();
		}
	}

	public function flush() {
		if ( $this->rows ) {
			q( "INSERT INTO {$this->table} (" . implode( ',', $this->columns ) . ') VALUES ' . implode( ',', $this->rows ) );
			$this->rows = array();
		}
	}
}

$start = microtime( true );

// 1. Copy the schema and the site (options, users) from the source install.
q( "DROP DATABASE IF EXISTS `$db`" );
q( "CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci" );
q( "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'" );

$tables = $m->query( "SHOW TABLES FROM `$source`" )->fetch_all();
foreach ( $tables as $row ) {
	$t = $row[0];
	q( "CREATE TABLE `$db`.`$t` LIKE `$source`.`$t`" );
	if ( in_array( $t, array( "{$p}options", "{$p}users", "{$p}usermeta" ), true ) ) {
		q( "INSERT INTO `$db`.`$t` SELECT * FROM `$source`.`$t`" );
	}
}

$m->select_db( $db );
q( 'SET unique_checks = 0, foreign_key_checks = 0, autocommit = 0' );

q( "DELETE FROM {$p}options WHERE option_name IN ('lang_languages', 'WPLANG')" );
q( "INSERT INTO {$p}options (option_name, option_value, autoload) VALUES ('WPLANG', " . esc( 'en_US' === $default ? '' : $default ) . ", 'on'), ('lang_languages', " . esc( serialize( array_slice( $locales, 1 ) ) ) . ", 'on')" );

if ( 'col' === $model ) {
	// Candidate core schema: the locale is part of the main listing index.
	q(
		"ALTER TABLE {$p}posts
			ADD COLUMN post_locale varchar(20) NOT NULL DEFAULT '' AFTER post_mime_type,
			ADD COLUMN post_translation_group bigint unsigned NOT NULL DEFAULT 0 AFTER post_locale,
			ADD KEY type_status_locale_date (post_type, post_status, post_locale, post_date, ID),
			ADD KEY post_translation_group (post_translation_group)"
	);
}

// 2. Terms: categories, languages.
$terms = new Batch( "{$p}terms", array( 'term_id', 'name', 'slug', 'term_group' ) );
$tt    = new Batch( "{$p}term_taxonomy", array( 'term_taxonomy_id', 'term_id', 'taxonomy', 'description', 'parent', 'count' ) );
$tr    = new Batch( "{$p}term_relationships", array( 'object_id', 'term_taxonomy_id', 'term_order' ) );

$term_id    = 1;
$categories = array();
$counts     = array();

$terms->add( array( $term_id, 'Uncategorized', 'uncategorized', 0 ) );
$tt_rows[ $term_id ] = array( $term_id, $term_id, 'category', '', 0 );
$counts[ $term_id ]  = 0;

for ( $i = 1; $i <= 30; $i++ ) {
	++$term_id;
	$categories[]        = $term_id;
	$terms->add( array( $term_id, "Category $i", "category-$i", 0 ) );
	$tt_rows[ $term_id ] = array( $term_id, $term_id, 'category', '', 0 );
	$counts[ $term_id ]  = 0;
}

$lang_terms = array();
if ( 'col' !== $model ) {
	foreach ( $locales as $locale ) {
		++$term_id;
		$lang_terms[ $locale ] = $term_id;
		$terms->add( array( $term_id, $locale, strtolower( $locale ), 0 ) );
		$tt_rows[ $term_id ] = array( $term_id, $term_id, 'wp_language', '', 0 );
		$counts[ $term_id ]  = 0;
	}
}

// 3. Posts, in translation groups. Every group has a post in the default
// language; each other language is added with a 50% chance.
mt_srand( 42 + $total + $num_langs );

$post_columns = array( 'ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt', 'post_content_filtered', 'guid', 'post_type' );
if ( 'col' === $model ) {
	$post_columns[] = 'post_locale';
	$post_columns[] = 'post_translation_group';
}

$posts = new Batch( "{$p}posts", $post_columns );
$meta  = new Batch( "{$p}postmeta", array( 'post_id', 'meta_key', 'meta_value' ) );

$words   = explode( ' ', 'lorem ipsum dolor sit amet consectetur adipiscing elit sed do eiusmod tempor incididunt ut labore et dolore magna aliqua enim ad minim veniam quis nostrud exercitation ullamco laboris nisi aliquip ex ea commodo consequat' );
$base_ts = strtotime( '2021-01-01 00:00:00' );
$span    = 5 * 365 * 86400;
$id      = 0;
$group   = 0;
$groups  = 0;

while ( $id < $total ) {
	++$group;
	$members = array( $default );
	foreach ( array_slice( $locales, 1 ) as $locale ) {
		if ( mt_rand( 0, 1 ) ) {
			$members[] = $locale;
		}
	}
	$members   = array_slice( $members, 0, $total - $id );
	$post_type = mt_rand( 1, 100 ) <= 85 ? 'post' : 'page';
	$ts        = $base_ts + (int) ( $span * $id / $total );
	$cats      = array( $categories[ mt_rand( 0, 29 ) ] );
	if ( mt_rand( 1, 100 ) <= 30 ) {
		$cats[] = $categories[ mt_rand( 0, 29 ) ];
	}
	$cats     = array_unique( $cats );
	$featured = mt_rand( 1, 100 ) <= 10 ? '1' : '0';

	$group_tt = 0;
	if ( count( $members ) > 1 ) {
		++$groups;
		// Drawn for every model, so all models consume the same random numbers.
		$uuid = sprintf( 'translation-%08x-%04x-4%03x-%04x-%012x', $group, mt_rand( 0, 0xffff ), mt_rand( 0, 0xfff ), mt_rand( 0x8000, 0xbfff ), mt_rand() );
		if ( 'col' !== $model ) {
			++$term_id;
			$group_tt = $term_id;
			$terms->add( array( $term_id, $uuid, $uuid, 0 ) );
			$tt_rows[ $term_id ] = array( $term_id, $term_id, 'wp_translation_group', '', 0 );
			$counts[ $term_id ]  = count( $members );
		}
	}

	foreach ( $members as $k => $locale ) {
		++$id;
		$roll   = mt_rand( 1, 100 );
		$status = $roll <= 90 ? 'publish' : ( $roll <= 98 ? 'draft' : 'pending' );
		$date   = gmdate( 'Y-m-d H:i:s', $ts + $k * 3600 );
		$title  = ucfirst( implode( ' ', array_map( fn() => $words[ mt_rand( 0, count( $words ) - 1 ) ], range( 1, 6 ) ) ) ) . " $id";
		$body   = '<!-- wp:paragraph --><p>' . implode( ' ', array_map( fn() => $words[ mt_rand( 0, count( $words ) - 1 ) ], range( 1, 80 ) ) ) . '</p><!-- /wp:paragraph -->';
		$row    = array( $id, 1, $date, $date, $body, $title, '', $status, "post-$id", '', '', $date, $date, '', "http://localhost/?p=$id", $post_type );
		if ( 'col' === $model ) {
			$row[] = $locale;
			$row[] = count( $members ) > 1 ? $group : 0;
		}
		$posts->add( $row );

		$meta->add( array( $id, 'featured', $featured ) );
		$meta->add( array( $id, 'views', mt_rand( 0, 100000 ) ) );
		$meta->add( array( $id, '_edit_last', '1' ) );

		if ( 'post' === $post_type ) {
			foreach ( $cats as $cat ) {
				$tr->add( array( $id, $cat, 0 ) );
				++$counts[ $cat ];
			}
		}

		if ( 'col' !== $model ) {
			if ( 'taxall' === $model || $locale !== $default ) {
				$tr->add( array( $id, $lang_terms[ $locale ], 0 ) );
				++$counts[ $lang_terms[ $locale ] ];
			}
			if ( $group_tt ) {
				$tr->add( array( $id, $group_tt, 0 ) );
			}
		}
	}
}

foreach ( $tt_rows as $tid => $row ) {
	$row[] = $counts[ $tid ];
	$tt->add( $row );
}

foreach ( array( $posts, $meta, $terms, $tt, $tr ) as $batch ) {
	$batch->flush();
}

q( 'COMMIT' );
q( "ANALYZE TABLE {$p}posts, {$p}postmeta, {$p}terms, {$p}term_taxonomy, {$p}term_relationships" );

printf( "%s: %d posts, %d translation groups, %d languages, model %s (%.1fs)\n", $db, $id, $groups, $num_langs, $model, microtime( true ) - $start );
