<?php
/**
 * Turns bench/run.php results (JSON lines) into Markdown tables.
 *
 * Usage: php bench/report.php results.jsonl > tables.md
 *
 * @package Lang
 */

$rows = array();
foreach ( file( $argv[1], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	$r = json_decode( $line, true );
	$rows[ $r['posts'] ][ $r['langs'] ][ $r['cache'] ][ $r['case'] ][ $r['model'] ] = $r;
}

$models = array( 'tax', 'taxall', 'col' );
$order  = array( 'front_listing', 'front_listing_no_count', 'front_listing_default', 'front_listing_page50', 'admin_list', 'category', 'category_meta', 'search', 'counts_by_language', 'translations_of_post', 'listing_with_switcher', 'insert_post_with_language', 'insert_post_with_language_no_term_count', 'create_translation', 'create_translation_no_term_count', 'create_translation_minimal', 'create_translation_minimal_no_term_count' );

function by_order( array $cases ) {
	global $order;
	uksort( $cases, static fn( $a, $b ) => array_search( $a, $order, true ) <=> array_search( $b, $order, true ) );
	return $cases;
}

function fmt_ms( $r ) {
	return null === $r ? '–' : number_format( $r['ms'], 1 ) . ' ms / ' . $r['queries'] . 'q';
}

ksort( $rows );
foreach ( $rows as $posts => $by_langs ) {
	ksort( $by_langs );
	foreach ( $by_langs as $langs => $by_cache ) {
		foreach ( array( 'none', 'redis' ) as $cache ) {
			if ( empty( $by_cache[ $cache ] ) ) {
				continue;
			}
			printf( "\n#### %s posts, %d languages, %s\n\n", number_format( $posts ), $langs, 'none' === $cache ? 'no object cache' : 'Redis (warm)' );
			echo "| Case | tax (v0.1) | taxall | col | col vs tax |\n|---|---:|---:|---:|---:|\n";
			foreach ( by_order( $by_cache[ $cache ] ) as $case => $by_model ) {
				$cells = array();
				foreach ( $models as $m ) {
					$cells[] = fmt_ms( $by_model[ $m ] ?? null );
				}
				$ratio = isset( $by_model['tax'], $by_model['col'] ) && $by_model['col']['ms'] > 0
					? sprintf( '%.1f×', $by_model['tax']['ms'] / $by_model['col']['ms'] )
					: '–';
				printf( "| %s | %s | %s |\n", $case, implode( ' | ', $cells ), $ratio );
			}
		}
	}
}

echo "\n### EXPLAIN of the main query (no object cache)\n";
foreach ( $rows as $posts => $by_langs ) {
	foreach ( $by_langs as $langs => $by_cache ) {
		if ( empty( $by_cache['none'] ) ) {
			continue;
		}
		printf( "\n#### %s posts, %d languages\n\n| Case | Model | Main query | Plan |\n|---|---|---:|---|\n", number_format( $posts ), $langs );
		foreach ( by_order( $by_cache['none'] ) as $case => $by_model ) {
			foreach ( $models as $m ) {
				if ( ! empty( $by_model[ $m ]['explain'] ) ) {
					printf( "| %s | %s | %s ms | %s |\n", $case, $m, $by_model[ $m ]['main_ms'] ?? '–', str_replace( '|', '/', $by_model[ $m ]['explain'] ) );
				}
			}
		}
	}
}
