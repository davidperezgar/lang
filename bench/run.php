<?php
/**
 * Runs the read and write benchmarks against the current database.
 *
 * Usage (from the WordPress root, see bench/run.sh):
 *   BENCH_DB=bench_100k_3_tax BENCH_MODEL=tax BENCH_CACHE=none BENCH_OUT=results.jsonl wp eval-file .../bench/run.php
 *
 * BENCH_MODEL: tax | taxall | col (see generate.php).
 * BENCH_CACHE: none  -> no persistent object cache; the runtime cache is
 *                       flushed before every run (a fresh request).
 *              redis -> Redis drop-in installed; the cache is primed once and
 *                       every run starts with an empty runtime cache, so reads
 *                       come from Redis (a later request on a warm site).
 *
 * Every line written to BENCH_OUT is one measurement as JSON.
 *
 * @package Lang
 */

$wpdb = $GLOBALS['wpdb'];

$model   = getenv( 'BENCH_MODEL' );
$cache   = getenv( 'BENCH_CACHE' ) ?: 'none';
$out     = getenv( 'BENCH_OUT' );
$runs    = (int) ( getenv( 'BENCH_RUNS' ) ?: 15 );
$db_name = DB_NAME;

if ( 'redis' === $cache && ! wp_using_ext_object_cache() ) {
	WP_CLI::error( 'BENCH_CACHE=redis but no persistent object cache is active.' );
}

$languages = lang_get_languages();
$default   = $languages[0];
$locale    = $languages[1]; // A non-default language.
$n_posts   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('post','page')" );

// ---------------------------------------------------------------------------
// Model B: a `lang` query var backed by the post_locale column, as core could
// implement it in WP_Query. Model A uses tax_query on wp_language.
// ---------------------------------------------------------------------------

add_filter(
	'posts_where',
	static function ( $where, $query ) use ( $wpdb ) {
		if ( $query->get( 'bench_locale' ) ) {
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_locale = %s", $query->get( 'bench_locale' ) );
		}
		if ( $query->get( 'bench_group' ) ) {
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_translation_group = %d", $query->get( 'bench_group' ) );
		}
		return $where;
	},
	10,
	2
);

/**
 * Adds the language filter of the current model to WP_Query args.
 */
function bench_lang_args( array $args, $locale ) {
	$model = getenv( 'BENCH_MODEL' );

	if ( 'col' === $model ) {
		$args['bench_locale'] = $locale;
		return $args;
	}

	$clause = ( 'tax' === $model && $locale === lang_get_default_language() )
		// v0.1: posts in the default language have no term.
		? array(
			'taxonomy' => 'wp_language',
			'operator' => 'NOT EXISTS',
		)
		: array(
			'taxonomy' => 'wp_language',
			'field'    => 'slug',
			'terms'    => strtolower( $locale ),
		);

	$args['tax_query']   = isset( $args['tax_query'] ) ? $args['tax_query'] : array();
	$args['tax_query'][] = $clause;

	return $args;
}

/**
 * Translations of a post, keyed by locale.
 */
function bench_translations( $post_id ) {
	$model = getenv( 'BENCH_MODEL' );

	if ( 'col' !== $model ) {
		return lang_get_post_translations( $post_id );
	}

	$post = get_post( $post_id );
	$ids  = array( $post->ID );

	if ( $post->post_translation_group ) {
		$ids = get_posts(
			array(
				'post_type'        => lang_get_translatable_post_types(),
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'bench_group'      => (int) $post->post_translation_group,
			)
		);
		_prime_post_caches( $ids, false, false );
	}

	$translations = array();
	foreach ( $ids as $id ) {
		$translations[ get_post( $id )->post_locale ] = (int) $id;
	}

	return lang_sort_by_language( $translations );
}

// A post whose group has at least 3 members, in the middle of the table. Same
// ID in every model, since the content is generated with the same seed.
if ( 'col' === $model ) {
	$group_post = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MIN(p.ID) FROM {$wpdb->posts} p WHERE p.ID >= %d AND p.post_translation_group IN (
				SELECT post_translation_group FROM {$wpdb->posts} WHERE post_translation_group > 0 GROUP BY post_translation_group HAVING COUNT(*) >= 3 )",
			$n_posts / 2
		)
	);
} else {
	$group_post = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MIN(tr.object_id) FROM {$wpdb->term_relationships} tr
			JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			WHERE tt.taxonomy = 'wp_translation_group' AND tt.count >= 3 AND tr.object_id >= %d",
			$n_posts / 2
		)
	);
}

$listing = array(
	'post_type'      => 'post',
	'post_status'    => 'publish',
	'posts_per_page' => 10,
	'orderby'        => 'date',
	'order'          => 'DESC',
);

// ---------------------------------------------------------------------------
// Read cases.
// ---------------------------------------------------------------------------

$reads = array(
	'front_listing'          => static fn() => new WP_Query( bench_lang_args( $listing, $locale ) ),
	'front_listing_no_count' => static fn() => new WP_Query( bench_lang_args( $listing + array( 'no_found_rows' => true ), $locale ) ),
	'front_listing_default'  => static fn() => new WP_Query( bench_lang_args( $listing, $default ) ),
	'front_listing_page50'   => static fn() => new WP_Query( bench_lang_args( $listing + array( 'paged' => 50 ), $locale ) ),
	'admin_list'             => static fn() => new WP_Query(
		bench_lang_args(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => 20,
				'orderby'        => 'date',
				'order'          => 'DESC',
			),
			$locale
		)
	),
	'category'               => static fn() => new WP_Query( bench_lang_args( $listing + array( 'cat' => 5 ), $locale ) ),
	'category_meta'          => static fn() => new WP_Query(
		bench_lang_args(
			$listing + array(
				'cat'        => 5,
				'meta_query' => array(
					array(
						'key'   => 'featured',
						'value' => '1',
					),
				),
			),
			$locale
		)
	),
	'search'                 => static fn() => new WP_Query( bench_lang_args( $listing + array( 's' => 'magna veniam' ), $locale ) ),
	'counts_by_language'     => static function () use ( $wpdb, $model ) {
		// Admin "All (n) | English (n) | Español (n)" views.
		$key    = 'lang_counts:' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
		$counts = wp_cache_get( $key, 'lang' ); // 'counts' is non-persistent.
		if ( false === $counts ) {
			$counts = 'col' === $model
				? $wpdb->get_results( "SELECT post_locale, post_status, COUNT(*) n FROM {$wpdb->posts} WHERE post_type = 'post' GROUP BY post_locale, post_status" )
				: $wpdb->get_results(
					"SELECT t.name, p.post_status, COUNT(*) n FROM {$wpdb->posts} p
					JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
					JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'wp_language'
					JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE p.post_type = 'post' GROUP BY t.name, p.post_status"
				);
			if ( 'tax' === $model ) {
				// Default language = total - posts with a term.
				$counts[] = wp_count_posts( 'post' );
			}
			wp_cache_set( $key, $counts, 'lang' );
		}
		return $counts;
	},
	'translations_of_post'   => static fn() => bench_translations( $group_post ),
	'listing_with_switcher'  => static function () use ( $listing, $locale ) {
		// A listing that shows the available translations of every post
		// (language switcher / hreflang in the loop).
		$q   = new WP_Query( bench_lang_args( $listing, $locale ) );
		$all = array();
		foreach ( $q->posts as $post ) {
			$all[ $post->ID ] = bench_translations( $post->ID );
		}
		return $all;
	},
);

/**
 * Summarizes the EXPLAIN of a query: table/key/rows/extra per row.
 */
function bench_explain( $sql ) {
	global $wpdb;

	if ( ! preg_match( '/^\s*SELECT/i', $sql ) ) {
		return '';
	}

	$rows  = $wpdb->get_results( 'EXPLAIN ' . $sql, ARRAY_A );
	$parts = array();
	foreach ( (array) $rows as $row ) {
		$extra = array();
		foreach ( array( 'Using filesort', 'Using temporary', 'Using where', 'Using index' ) as $flag ) {
			if ( false !== strpos( (string) $row['Extra'], $flag ) ) {
				$extra[] = str_replace( 'Using ', '', $flag );
			}
		}
		$parts[] = sprintf( '%s(%s %s, %s rows%s)', preg_replace( '/^wp_/', '', (string) $row['table'] ), $row['type'], $row['key'] ? $row['key'] : 'no key', $row['rows'], $extra ? ', ' . implode( '+', $extra ) : '' );
	}

	return implode( ' > ', $parts );
}

function bench_median( array $values ) {
	sort( $values );
	$n = count( $values );
	return $n % 2 ? $values[ intdiv( $n, 2 ) ] : ( $values[ $n / 2 - 1 ] + $values[ $n / 2 ] ) / 2;
}

function bench_write( array $row ) {
	$out  = getenv( 'BENCH_OUT' );
	$line = wp_json_encode( $row );
	file_put_contents( $out, $line . "\n", FILE_APPEND );
	WP_CLI::log( $line );
}

$base = array(
	'db'     => $db_name,
	'model'  => $model,
	'posts'  => $n_posts,
	'langs'  => count( $languages ),
	'cache'  => $cache,
);

if ( getenv( 'BENCH_ONLY_WRITES' ) ) {
	$reads = array();
}
if ( getenv( 'BENCH_CASES' ) ) {
	$reads = array_intersect_key( $reads, array_flip( explode( ',', getenv( 'BENCH_CASES' ) ) ) );
}

foreach ( $reads as $case => $fn ) {
	// Warm InnoDB, then prime the object cache (redis) or not (none).
	wp_cache_flush();
	$fn();

	$times     = array();
	$sql_times = array();
	$queries   = array();
	$slowest   = array( '', 0 );
	$main_times = array();

	for ( $i = 0; $i < $runs; $i++ ) {
		if ( 'redis' === $cache ) {
			wp_cache_flush_runtime();
		} else {
			wp_cache_flush();
		}
		// Bootstrap state every request has anyway: autoloaded options, languages.
		wp_load_alloptions();
		lang_get_languages();
		$wpdb->queries = array();

		$t = hrtime( true );
		$fn();
		$times[] = ( hrtime( true ) - $t ) / 1e6;

		$sql_time = 0;
		$main     = null;
		foreach ( $wpdb->queries as $q ) {
			$sql_time += $q[1];
			// The main query: WP_Query's ID query, or the GROUP BY of the counts.
			if ( null === $main && preg_match( '/^\s*SELECT\s+(SQL_CALC_FOUND_ROWS\s+)?(DISTINCT\s+)?\S*posts\.ID\s+FROM|GROUP BY/i', $q[0] ) ) {
				$main = $q;
			}
		}
		if ( null !== $main ) {
			$slowest      = $main;
			$main_times[] = $main[1] * 1000;
		}
		$sql_times[] = $sql_time * 1000;
		$queries[]   = count( $wpdb->queries );
	}

	bench_write(
		$base + array(
			'case'    => $case,
			'ms'      => round( bench_median( $times ), 2 ),
			'sql_ms'  => round( bench_median( $sql_times ), 2 ),
			'main_ms' => $main_times ? round( bench_median( $main_times ), 2 ) : null,
			'queries' => bench_median( $queries ),
			'explain' => 'none' === $cache ? bench_explain( $slowest[0] ) : '',
			'slowest' => 'none' === $cache ? preg_replace( '/\s+/', ' ', $slowest[0] ) : '',
		)
	);
}

// ---------------------------------------------------------------------------
// Write cases. Every run is rolled back, so the data set stays the same.
// ---------------------------------------------------------------------------

wp_set_current_user( 1 );

$third = $languages[ count( $languages ) - 1 ];

// Sources: posts in the default language with no translation in $third.
if ( 'col' === $model ) {
	$sources = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_locale = %s AND p.ID >= %d
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} t WHERE p.post_translation_group > 0 AND t.post_translation_group = p.post_translation_group AND t.post_locale = %s )
			ORDER BY p.ID LIMIT %d",
			$default,
			$n_posts / 2,
			$third,
			$runs
		)
	);
} else {
	$candidates = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND ID >= %d ORDER BY ID LIMIT %d", $n_posts / 2, $runs * 20 ) );
	$sources    = array();
	foreach ( $candidates as $id ) {
		$tr = lang_get_post_translations( $id );
		if ( lang_get_post_language( $id ) === $default && ! isset( $tr[ $third ] ) ) {
			$sources[] = (int) $id;
		}
		if ( count( $sources ) >= $runs ) {
			break;
		}
	}
}

$writes = array(
	'insert_post_with_language' => static function () use ( $model, $locale ) {
		$postarr = array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => 'Benchmark',
			'post_content' => 'Benchmark content',
		);
		if ( 'col' === $model ) {
			$filter = static function ( $data ) use ( $locale ) {
				$data['post_locale'] = $locale;
				return $data;
			};
			add_filter( 'wp_insert_post_data', $filter );
			$id = wp_insert_post( $postarr );
			remove_filter( 'wp_insert_post_data', $filter );
			return $id;
		}
		$id = wp_insert_post( $postarr );
		lang_set_post_language( $id, $locale );
		return $id;
	},
	'create_translation'        => static function ( $source ) use ( $model, $third, $wpdb ) {
		if ( 'col' !== $model ) {
			return lang_create_translation( $source, $third );
		}
		// Same steps as lang_create_translation(): check the group, copy the
		// post as a draft, put both in the group.
		$translations = bench_translations( $source );
		if ( isset( $translations[ $third ] ) ) {
			return new WP_Error( 'exists' );
		}
		$src = get_post( $source );
		get_post_thumbnail_id( $src );
		get_page_template_slug( $src );
		$group = (int) $src->post_translation_group;
		if ( ! $group ) {
			$group = 1 + (int) $wpdb->get_var( "SELECT MAX(post_translation_group) FROM {$wpdb->posts}" );
			$wpdb->update( $wpdb->posts, array( 'post_translation_group' => $group ), array( 'ID' => $src->ID ) );
			clean_post_cache( $src->ID );
		}
		$filter = static function ( $data ) use ( $third, $group ) {
			$data['post_locale']            = $third;
			$data['post_translation_group'] = $group;
			return $data;
		};
		add_filter( 'wp_insert_post_data', $filter );
		$id = wp_insert_post(
			array(
				'post_type'    => $src->post_type,
				'post_status'  => 'draft',
				'post_title'   => $src->post_title,
				'post_content' => $src->post_content,
			)
		);
		remove_filter( 'wp_insert_post_data', $filter );
		return $id;
	},
	// Taxonomy model, written as lean as the column version: only the new post
	// gets terms (plus the source when a group is created). Separates the cost
	// of the data model from the cost of the v0.1 implementation.
	'create_translation_minimal' => static function ( $source ) use ( $model, $third ) {
		if ( 'col' === $model ) {
			return 'skip';
		}
		$translations = lang_get_post_translations( $source );
		if ( isset( $translations[ $third ] ) ) {
			return new WP_Error( 'exists' );
		}
		$src = get_post( $source );
		get_post_thumbnail_id( $src );
		get_page_template_slug( $src );
		$group = lang_get_post_translation_group( $src );
		if ( ! $group ) {
			$name  = 'translation-' . wp_generate_uuid4();
			$group = wp_insert_term( $name, 'wp_translation_group', array( 'slug' => $name ) )['term_id'];
			wp_set_object_terms( $src->ID, array( (int) $group ), 'wp_translation_group' );
		}
		$id = wp_insert_post(
			array(
				'post_type'    => $src->post_type,
				'post_status'  => 'draft',
				'post_title'   => $src->post_title,
				'post_content' => $src->post_content,
			)
		);
		wp_set_object_terms( $id, array( lang_get_language_term_id( $third ) ), 'wp_language' );
		wp_set_object_terms( $id, array( (int) $group ), 'wp_translation_group' );
		return $id;
	},
);

// The taxonomy model again, without the term count recount that core runs
// after every term change (a COUNT(*) over all posts in that language). A
// custom update_count_callback could skip or increment it.
if ( 'col' !== $model ) {
	foreach ( array( 'insert_post_with_language', 'create_translation', 'create_translation_minimal' ) as $case ) {
		$writes[ $case . '_no_term_count' ] = static function ( $source ) use ( $writes, $case ) {
			global $wp_taxonomies;
			$saved = array();
			foreach ( array( 'wp_language', 'wp_translation_group' ) as $tax ) {
				$saved[ $tax ]                                 = $wp_taxonomies[ $tax ]->update_count_callback;
				$wp_taxonomies[ $tax ]->update_count_callback = '__return_true';
			}
			$result = $writes[ $case ]( $source );
			foreach ( $saved as $tax => $callback ) {
				$wp_taxonomies[ $tax ]->update_count_callback = $callback;
			}
			return $result;
		};
	}
}

foreach ( $writes as $case => $fn ) {
	if ( 'col' === $model && 'create_translation_minimal' === $case ) {
		continue;
	}
	if ( ( getenv( 'BENCH_ONLY_WRITES' ) && false === strpos( $case, '_no_term_count' ) ) || getenv( 'BENCH_CASES' ) ) {
		continue;
	}
	$times   = array();
	$queries = array();

	foreach ( array_slice( $sources, 0, $runs ) as $source ) {
		wp_cache_flush();
		if ( 'redis' === $cache ) {
			bench_translations( $source ); // Warm site.
			wp_cache_flush_runtime();
		}

		wp_load_alloptions();
		lang_get_languages();
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->queries = array();

		$t      = hrtime( true );
		$result = $fn( $source );
		$times[] = ( hrtime( true ) - $t ) / 1e6;

		$queries[] = count( $wpdb->queries );
		$wpdb->query( 'ROLLBACK' );

		if ( is_wp_error( $result ) || ! $result ) {
			WP_CLI::warning( "$case failed: " . ( is_wp_error( $result ) ? $result->get_error_message() : 'empty' ) );
		}
	}

	wp_cache_flush(); // Rolled back rows must not stay in the cache.

	bench_write(
		$base + array(
			'case'    => $case,
			'ms'      => round( bench_median( $times ), 2 ),
			'sql_ms'  => null,
			'queries' => bench_median( $queries ),
			'explain' => '',
			'slowest' => '',
		)
	);
}
