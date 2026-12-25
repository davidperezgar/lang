<?php
/**
 * Languages in the admin lists of posts.
 *
 * - A view per language, "All languages | English (12) | Español (4)", after
 *   the views of the status. With many languages, a dropdown.
 * - A filter with the posts that are not translated into a language.
 * - A column with the languages of each post, that open them in the editor.
 * - Bulk actions that change the original language, also of a whole section.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the hooks of every translatable post type.
 *
 * @since n.e.x.t
 */
function lang_admin_lists_init() {
	if ( count( lang_get_languages() ) < 2 ) {
		return;
	}

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		add_filter( "views_edit-{$post_type}", 'lang_add_language_views' );
		add_filter( "manage_{$post_type}_posts_columns", 'lang_add_languages_column' );
		add_action( "manage_{$post_type}_posts_custom_column", 'lang_render_languages_column', 10, 2 );
		add_filter( "bulk_actions-edit-{$post_type}", 'lang_add_bulk_actions' );
		add_filter( "handle_bulk_actions-edit-{$post_type}", 'lang_handle_bulk_actions', 10, 3 );
	}
}
add_action( 'admin_init', 'lang_admin_lists_init' );

/**
 * Whether the current screen is the list of a translatable post type.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_post_list_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && 'edit' === $screen->base && lang_is_translatable_post_type( $screen->post_type );
}

/**
 * Returns a language of the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string $name Name of the filter: `lang` or `lang_missing`.
 * @return string Locale, or an empty string without a filter.
 */
function lang_get_list_filter( $name = 'lang' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return isset( $_GET[ $name ] ) ? lang_get_language_from_tag( sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) ) : '';
}

/**
 * Applies the filters to the query of the list.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 */
function lang_filter_post_list( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || ! lang_is_post_list_screen() ) {
		return;
	}

	foreach ( array( 'lang', 'lang_missing' ) as $name ) {
		if ( lang_get_list_filter( $name ) ) {
			$query->set( $name, lang_get_list_filter( $name ) );
		}
	}

	if ( lang_is_review_list() ) {
		$query->set( 'lang_review', true );
	}
}
add_action( 'pre_get_posts', 'lang_filter_post_list' );

/**
 * Whether the list has only the posts with translations that nobody has reviewed.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_review_list() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return ! empty( $_GET['lang_review'] );
}

/**
 * Shows the titles in the language of the list.
 *
 * @since n.e.x.t
 *
 * @param string $title   Title.
 * @param int    $post_id Post ID.
 * @return string
 */
function lang_filter_list_title( $title, $post_id = 0 ) {
	$locale = $post_id && lang_is_post_list_screen() ? lang_get_list_filter() : '';

	if ( ! $locale || ! lang_is_translatable_post_type( get_post_type( $post_id ) ) || lang_get_post_language( $post_id ) === $locale ) {
		return $title;
	}

	$translation = lang_get_post_translation( $post_id, $locale );

	return $translation && '' !== $translation['title'] ? $translation['title'] : $title;
}

/**
 * Adds the filter of the titles only in the list.
 *
 * @since n.e.x.t
 */
function lang_load_post_list() {
	add_filter( 'the_title', 'lang_filter_list_title', 5, 2 );
}
add_action( 'load-edit.php', 'lang_load_post_list' );

/**
 * Whether the list has a dropdown instead of a view per language.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_use_language_dropdown() {
	/**
	 * Filters the number of languages up to which the lists have a view per language.
	 *
	 * With more languages, they have a dropdown.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $limit Number of languages. Default 5.
	 */
	return count( lang_get_languages() ) > (int) apply_filters( 'lang_admin_language_views_limit', 5 );
}

/**
 * Returns the number of posts of the list in each language.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @param string $status    Status of the list, or an empty string for all.
 * @return array<string, int> Counts keyed by locale.
 */
function lang_get_language_counts( $post_type, $status = '' ) {
	$statuses = $status && 'all' !== $status ? array( $status ) : get_post_stati( array( 'show_in_admin_all_list' => true ) );
	$stored   = lang_count_posts( $post_type );
	$counts   = array();

	foreach ( lang_get_languages() as $locale ) {
		$counts[ $locale ] = isset( $stored[ $locale ] ) ? array_sum( array_intersect_key( $stored[ $locale ], array_flip( $statuses ) ) ) : 0;
	}

	return $counts;
}

/**
 * Returns the status selected in the list.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function lang_get_list_status() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	return isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
}

/**
 * Adds the views of the languages. The views of the status keep the language.
 *
 * @since n.e.x.t
 *
 * @param string[] $views Links keyed by view.
 * @return string[]
 */
function lang_add_language_views( $views ) {
	$current   = lang_get_list_filter();
	$post_type = get_current_screen()->post_type;
	$status    = lang_get_list_status();

	if ( $current ) {
		foreach ( $views as $key => $view ) {
			$processor = new WP_HTML_Tag_Processor( $view );

			if ( $processor->next_tag( 'a' ) && is_string( $processor->get_attribute( 'href' ) ) ) {
				$processor->set_attribute( 'href', add_query_arg( 'lang', lang_locale_to_tag( $current ), $processor->get_attribute( 'href' ) ) );
				$views[ $key ] = $processor->get_updated_html();
			}
		}
	}

	$views += lang_get_review_view( $post_type );

	if ( lang_use_language_dropdown() ) {
		return $views;
	}

	$url   = add_query_arg(
		array_filter(
			array(
				'post_type'   => $post_type,
				'post_status' => $status,
			)
		),
		admin_url( 'edit.php' )
	);
	$items = array( '' => esc_html__( 'All languages', 'lang' ) );

	foreach ( lang_get_language_counts( $post_type, $status ) as $locale => $count ) {
		$items[ $locale ] = sprintf( '%s <span class="count">(%s)</span>', esc_html( lang_get_short_language_name( $locale ) ), number_format_i18n( $count ) );
	}

	foreach ( $items as $locale => $label ) {
		$tag = lang_locale_to_tag( $locale );

		$views[ 'lang-' . ( $locale ? strtolower( $tag ) : 'all' ) ] = sprintf(
			'<a href="%s"%s>%s</a>',
			esc_url( $locale ? add_query_arg( 'lang', $tag, $url ) : $url ),
			$locale === $current ? ' class="current" aria-current="page"' : '',
			$label
		);
	}

	return $views;
}

/**
 * Returns the view of the translations that nobody has reviewed, if there are any.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return string[]
 */
function lang_get_review_view( $post_type ) {
	$query = new WP_Query(
		array(
			'post_type'              => $post_type,
			'post_status'            => array_values( get_post_stati( array( 'show_in_admin_all_list' => true ) ) ),
			'lang'                   => lang_get_list_filter(),
			'lang_review'            => true,
			'fields'                 => 'ids',
			'posts_per_page'         => 1,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	if ( ! $query->found_posts && ! lang_is_review_list() ) {
		return array();
	}

	$current = lang_get_list_filter();
	$args    = array(
		'post_type'   => $post_type,
		'lang'        => $current ? lang_locale_to_tag( $current ) : false,
		'lang_review' => 1,
	);

	return array(
		'lang-review' => sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( add_query_arg( $args, admin_url( 'edit.php' ) ) ),
			lang_is_review_list() ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Not reviewed', 'lang' ),
			number_format_i18n( $query->found_posts )
		),
	);
}

/**
 * Adds the dropdowns to the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @param string $which     Position: `top` or `bottom`.
 */
function lang_render_list_filters( $post_type, $which = 'top' ) {
	if ( 'top' !== $which || ! lang_is_translatable_post_type( $post_type ) || count( lang_get_languages() ) < 2 ) {
		return;
	}

	$current = lang_get_list_filter();

	if ( lang_use_language_dropdown() ) {
		$options = array();

		foreach ( lang_get_language_counts( $post_type, lang_get_list_status() ) as $locale => $count ) {
			$options[ $locale ] = sprintf( '%s (%s)', lang_get_short_language_name( $locale ), number_format_i18n( $count ) );
		}

		lang_render_list_filter( 'lang', __( 'Filter by language', 'lang' ), __( 'All languages', 'lang' ), $options );
	} elseif ( $current ) {
		// The other filters keep the language of the view.
		printf( '<input type="hidden" name="lang" value="%s" />', esc_attr( lang_locale_to_tag( $current ) ) );
	}

	$options = array();

	foreach ( lang_get_languages() as $locale ) {
		/* translators: %s: Language name. */
		$options[ $locale ] = sprintf( __( 'Not in %s', 'lang' ), lang_get_short_language_name( $locale ) );
	}

	lang_render_list_filter( 'lang_missing', __( 'Filter by missing translation', 'lang' ), __( 'All translations', 'lang' ), $options );
}
add_action( 'restrict_manage_posts', 'lang_render_list_filters', 10, 2 );

/**
 * Renders a dropdown of the filters of the list.
 *
 * @since n.e.x.t
 *
 * @param string   $name    Name of the filter.
 * @param string   $label   Label for screen readers.
 * @param string   $all     Text of the option without a filter.
 * @param string[] $options Texts keyed by locale.
 */
function lang_render_list_filter( $name, $label, $all, $options ) {
	$current = lang_get_list_filter( $name );
	$id      = 'filter-by-' . str_replace( '_', '-', $name );

	printf( '<label for="%1$s" class="screen-reader-text">%2$s</label><select name="%3$s" id="%1$s"><option value="">%4$s</option>', esc_attr( $id ), esc_html( $label ), esc_attr( $name ), esc_html( $all ) );

	foreach ( $options as $locale => $text ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( lang_locale_to_tag( $locale ) ), selected( $locale, $current, false ), esc_html( $text ) );
	}

	echo '</select>';
}

/**
 * Adds the Languages column, before the comments and the date.
 *
 * @since n.e.x.t
 *
 * @param string[] $columns Titles keyed by column.
 * @return string[]
 */
function lang_add_languages_column( $columns ) {
	$position = count( $columns );

	foreach ( array( 'comments', 'date' ) as $column ) {
		$found    = array_search( $column, array_keys( $columns ), true );
		$position = false === $found ? $position : min( $position, $found );
	}

	return array_slice( $columns, 0, $position, true ) + array( 'lang_languages' => __( 'Languages', 'lang' ) ) + $columns;
}

/**
 * Renders the languages of a post. Each one opens the editor in that language.
 *
 * @since n.e.x.t
 *
 * @param string $column  Column name.
 * @param int    $post_id Post ID.
 */
function lang_render_languages_column( $column, $post_id ) {
	if ( 'lang_languages' !== $column ) {
		return;
	}

	$source       = lang_get_post_language( $post_id );
	$translations = lang_get_post_translations( $post_id );
	$edit_link    = 'trash' === get_post_status( $post_id ) ? null : get_edit_post_link( $post_id, 'raw' );
	$items        = array();

	foreach ( array_unique( array_merge( lang_get_languages(), array( $source ) ) ) as $locale ) {
		$name = lang_get_short_language_name( $locale );

		if ( $locale === $source ) {
			$state = 'source';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: original', 'lang' ), $name );
		} elseif ( ! isset( $translations[ $locale ] ) ) {
			$state = 'missing';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: not translated', 'lang' ), $name );
		} elseif ( lang_is_translation_draft( $post_id, $locale ) ) {
			$state = 'draft';
			/* translators: %s: Language name. */
			$title = lang_is_translation_reviewed( $post_id, $locale ) ? sprintf( __( '%s: draft', 'lang' ), $name ) : sprintf( __( '%s: draft, not reviewed', 'lang' ), $name );
		} elseif ( ! lang_is_translation_reviewed( $post_id, $locale ) ) {
			$state = 'unreviewed';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: not reviewed', 'lang' ), $name );
		} else {
			$state = 'translated';
			/* translators: %s: Language name. */
			$title = sprintf( __( '%s: translated', 'lang' ), $name );
		}

		$items[] = sprintf(
			$edit_link ? '<a class="lang-language is-%1$s" title="%2$s" aria-label="%2$s" href="%4$s">%3$s</a>' : '<span class="lang-language is-%1$s" title="%2$s"><span aria-hidden="true">%3$s</span><span class="screen-reader-text">%2$s</span></span>',
			$state,
			esc_attr( $title ),
			esc_html( lang_get_language_code( $locale ) ),
			esc_url( $edit_link ? add_query_arg( 'lang', lang_locale_to_tag( $locale ), $edit_link ) : '' )
		);
	}

	echo implode( ' ', $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
}

/**
 * Returns the short code of a site language: `ES`, or `ES-MX` when other one has the same.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_get_language_code( $locale ) {
	$code = strtok( $locale, '_' );

	foreach ( lang_get_languages() as $other ) {
		if ( $other !== $locale && strtok( $other, '_' ) === $code ) {
			$code = lang_locale_to_tag( $locale );
			break;
		}
	}

	return strtoupper( $code );
}

/**
 * Adds the bulk actions that change the original language.
 *
 * @since n.e.x.t
 *
 * @param array $actions Bulk actions.
 * @return array
 */
function lang_add_bulk_actions( $actions ) {
	if ( 'trash' === lang_get_list_status() ) {
		return $actions;
	}

	$post  = array();
	$group = array();

	foreach ( lang_get_languages() as $locale ) {
		$post[ 'lang_source:' . $locale ]   = lang_get_short_language_name( $locale );
		$group[ 'lang_section:' . $locale ] = lang_get_short_language_name( $locale );
	}

	$actions[ __( 'Set original language', 'lang' ) ] = $post;

	if ( is_post_type_hierarchical( get_current_screen()->post_type ) ) {
		$actions[ __( 'Set original language, with child pages', 'lang' ) ] = $group;
	}

	return $actions;
}

/**
 * Changes the original language of the selected posts.
 *
 * @since n.e.x.t
 *
 * @param string $url      URL to go back to.
 * @param string $action   Bulk action.
 * @param int[]  $post_ids Post IDs.
 * @return string
 */
function lang_handle_bulk_actions( $url, $action, $post_ids ) {
	if ( ! preg_match( '/^lang_(source|section):(.+)$/', $action, $matches ) || ! lang_is_site_language( $matches[2] ) ) {
		return $url;
	}

	$post_ids = array_map( 'intval', (array) $post_ids );

	if ( 'section' === $matches[1] ) {
		$post_ids = lang_get_section_posts( $post_ids );
	}

	$changed = 0;
	$skipped = 0;

	foreach ( $post_ids as $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			++$skipped;
		} elseif ( lang_get_post_language( $post_id ) !== $matches[2] ) {
			$result = lang_set_post_language( $post_id, $matches[2] );

			if ( is_wp_error( $result ) ) {
				++$skipped;
			} else {
				++$changed;
			}
		}
	}

	return add_query_arg(
		array(
			'lang_changed' => $changed,
			'lang_skipped' => $skipped,
		),
		$url
	);
}

/**
 * Shows the result of the bulk actions.
 *
 * @since n.e.x.t
 */
function lang_render_bulk_notice() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows a message.
	if ( ! lang_is_post_list_screen() || ! isset( $_GET['lang_changed'], $_GET['lang_skipped'] ) ) {
		return;
	}

	$changed = absint( $_GET['lang_changed'] );
	$skipped = absint( $_GET['lang_skipped'] );
	// phpcs:enable

	/* translators: %s: Number of posts. */
	$message = sprintf( _n( 'Original language changed in %s item.', 'Original language changed in %s items.', $changed, 'lang' ), number_format_i18n( $changed ) );

	if ( $skipped ) {
		/* translators: %s: Number of posts. */
		$message .= ' ' . sprintf( _n( '%s item was not changed, because it already has a translation in that language or you cannot edit it.', '%s items were not changed, because they already have a translation in that language or you cannot edit them.', $skipped, 'lang' ), number_format_i18n( $skipped ) );
	}

	wp_admin_notice(
		esc_html( $message ),
		array(
			'type'        => $skipped ? 'warning' : 'success',
			'dismissible' => true,
		)
	);
}
add_action( 'admin_notices', 'lang_render_bulk_notice' );

/**
 * Removes the result of the bulk actions from the URL.
 *
 * @since n.e.x.t
 *
 * @param string[] $args Query parameters.
 * @return string[]
 */
function lang_add_removable_query_args( $args ) {
	return array_merge( $args, array( 'lang_changed', 'lang_skipped' ) );
}
add_filter( 'removable_query_args', 'lang_add_removable_query_args' );

/**
 * Adds the styles of the column and the views.
 *
 * @since n.e.x.t
 */
function lang_add_list_styles() {
	if ( lang_is_post_list_screen() ) {
		wp_add_inline_style(
			'list-tables',
			'.subsubsub .lang-all{margin-left:.5em;padding-left:.75em;border-left:1px solid #c3c4c7}'
			. '.fixed .column-lang_languages{width:10%}'
			. '.lang-language{display:inline-block;margin-right:4px}'
			. '.lang-language.is-source{font-weight:600}'
			. '.lang-language.is-draft{font-style:italic;text-decoration:underline dotted}'
			. '.lang-language.is-unreviewed{text-decoration:underline dotted}'
			. '.lang-language.is-missing:not(:hover,:focus){color:#757575}'
		);
	}
}
add_action( 'admin_enqueue_scripts', 'lang_add_list_styles' );
