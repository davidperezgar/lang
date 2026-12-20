<?php
/**
 * Language filter of the admin lists of posts and terms.
 *
 * Each list gets a row of views, "All languages | English (12) | Français (4)",
 * after the status views. A view sets the `lang` query var, which the post
 * query already understands (see lang_posts_where()). Past a few languages
 * the row turns into a dropdown, so it does not wrap.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the hooks of every translatable post type and taxonomy.
 *
 * @since n.e.x.t
 */
function lang_admin_lists_init() {
	foreach ( lang_get_translatable_post_types() as $post_type ) {
		add_filter( "views_edit-{$post_type}", 'lang_add_post_language_views' );
	}

	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		add_filter( "views_edit-{$taxonomy}", 'lang_add_term_language_views' );
	}
}
add_action( 'admin_init', 'lang_admin_lists_init' );

/**
 * Returns the language asked for in the admin list, if it is a site language.
 *
 * @since n.e.x.t
 *
 * @return string Locale, or '' for all languages.
 */
function lang_get_admin_list_language() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$locale = isset( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : '';

	return lang_is_site_language( $locale ) ? $locale : '';
}

/**
 * Whether the list shows a dropdown instead of a row of language views.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_use_language_dropdown() {
	/**
	 * Filters the number of languages up to which the admin lists show a row
	 * of language views. Past it, they show a dropdown.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $limit Number of languages. Default 5.
	 */
	$limit = (int) apply_filters( 'lang_admin_language_views_limit', 5 );

	return count( lang_get_languages() ) > $limit;
}

/**
 * Returns the number of posts of each language in the admin list.
 *
 * Counts the status in the list when one is selected, else the statuses
 * that "All" lists. Reads the cached counts of lang_count_posts().
 *
 * @since n.e.x.t
 *
 * @param string $post_type   Post type.
 * @param string $post_status Status in the list, or '' for all.
 * @return int[] Locale => number of posts.
 */
function lang_get_post_language_counts( $post_type, $post_status = '' ) {
	$statuses = $post_status ? array( $post_status ) : get_post_stati( array( 'show_in_admin_all_list' => true ) );
	$by_lang  = lang_count_posts( $post_type );
	$counts   = array();

	foreach ( lang_get_languages() as $locale ) {
		$counts[ $locale ] = 0;

		foreach ( $statuses as $status ) {
			if ( isset( $by_lang[ $locale ][ $status ] ) ) {
				$counts[ $locale ] += $by_lang[ $locale ][ $status ];
			}
		}
	}

	return $counts;
}

/**
 * Returns the number of terms of each language in a taxonomy.
 *
 * Cached until a term of the site changes.
 *
 * @since n.e.x.t
 *
 * @param string $taxonomy Taxonomy.
 * @return int[] Locale => number of terms.
 */
function lang_get_term_language_counts( $taxonomy ) {
	$cache_key = 'lang_count_terms_' . $taxonomy . ':' . wp_cache_get_last_changed( 'terms' );
	$counts    = wp_cache_get( $cache_key, 'counts' );

	if ( is_array( $counts ) ) {
		return $counts;
	}

	$counts = array();

	foreach ( lang_get_languages() as $locale ) {
		$counts[ $locale ] = (int) wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'lang'       => $locale,
			)
		);
	}

	wp_cache_set( $cache_key, $counts, 'counts' );

	return $counts;
}

/**
 * Builds the language views of an admin list.
 *
 * @since n.e.x.t
 *
 * @param string $base_url URL of the list without a language.
 * @param int[]  $counts   Locale => number of items.
 * @return string[] View key => link.
 */
function lang_build_language_views( $base_url, $counts ) {
	$current = lang_get_admin_list_language();
	$views   = array();
	$items   = array( 'lang-all' => array( '', __( 'All languages', 'lang' ) ) );

	foreach ( $counts as $locale => $count ) {
		$items[ 'lang-' . strtolower( $locale ) ] = array(
			$locale,
			sprintf(
				/* translators: 1: Language name, 2: Number of items. */
				__( '%1$s <span class="count">(%2$s)</span>', 'lang' ),
				esc_html( lang_get_language_name( $locale ) ),
				number_format_i18n( $count )
			),
		);
	}

	foreach ( $items as $key => $item ) {
		list( $locale, $label ) = $item;

		$url        = $locale ? add_query_arg( 'lang', $locale, $base_url ) : $base_url;
		$is_current = $locale === $current;

		$views[ $key ] = sprintf(
			'<a href="%1$s"%2$s%3$s>%4$s</a>',
			esc_url( $url ),
			$locale ? ' lang="' . esc_attr( lang_locale_to_tag( $locale ) ) . '"' : '',
			$is_current ? ' class="current" aria-current="page"' : '',
			$label
		);
	}

	return $views;
}

/**
 * Builds the language dropdown of an admin list, as a view.
 *
 * @since n.e.x.t
 *
 * @param string $base_url URL of the list without a language.
 * @param int[]  $counts   Locale => number of items.
 * @return string Form markup.
 */
function lang_build_language_dropdown( $base_url, $counts ) {
	$query = array();
	wp_parse_str( (string) wp_parse_url( $base_url, PHP_URL_QUERY ), $query );

	ob_start();
	?>
	<form method="get" action="<?php echo esc_url( strtok( $base_url, '?' ) ); ?>" class="lang-language-filter">
		<?php foreach ( $query as $name => $value ) : ?>
			<?php if ( is_scalar( $value ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endif; ?>
		<?php endforeach; ?>
		<?php lang_render_language_filter_select( $counts ); ?>
		<?php submit_button( __( 'Filter', 'lang' ), '', '', false ); ?>
	</form>
	<?php
	return (string) ob_get_clean();
}

/**
 * Renders the language select of the list filters.
 *
 * @since n.e.x.t
 *
 * @param int[] $counts Locale => number of items.
 */
function lang_render_language_filter_select( $counts ) {
	$current = lang_get_admin_list_language();
	?>
	<label for="lang-filter-language" class="screen-reader-text"><?php esc_html_e( 'Filter by language', 'lang' ); ?></label>
	<select name="lang" id="lang-filter-language">
		<option value=""><?php esc_html_e( 'All languages', 'lang' ); ?></option>
		<?php foreach ( $counts as $locale => $count ) : ?>
			<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>" <?php selected( $locale, $current ); ?>>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Language name, 2: Number of items. */
						__( '%1$s (%2$s)', 'lang' ),
						lang_get_language_name( $locale ),
						number_format_i18n( $count )
					)
				);
				?>
			</option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * Keeps the selected language in the links of the status views.
 *
 * @since n.e.x.t
 *
 * @param string[] $views View key => link.
 * @return string[]
 */
function lang_keep_language_in_views( $views ) {
	$current = lang_get_admin_list_language();

	if ( '' === $current ) {
		return $views;
	}

	foreach ( $views as $key => $view ) {
		$processor = new WP_HTML_Tag_Processor( $view );

		if ( $processor->next_tag( 'a' ) ) {
			$href = $processor->get_attribute( 'href' );

			if ( is_string( $href ) ) {
				$processor->set_attribute( 'href', add_query_arg( 'lang', $current, $href ) );
				$views[ $key ] = $processor->get_updated_html();
			}
		}
	}

	return $views;
}

/**
 * Adds the language views to a list of posts.
 *
 * @since n.e.x.t
 *
 * @param string[] $views Status views.
 * @return string[]
 */
function lang_add_post_language_views( $views ) {
	$post_type = get_current_screen() ? get_current_screen()->post_type : '';

	if ( ! $post_type || ! lang_is_translatable_post_type( $post_type ) ) {
		return $views;
	}

	$views = lang_keep_language_in_views( $views );

	// The dropdown goes next to the other filters, in restrict_manage_posts.
	if ( lang_use_language_dropdown() ) {
		return $views;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$post_status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
	$base_url    = add_query_arg( 'post_type', $post_type, admin_url( 'edit.php' ) );

	if ( $post_status ) {
		$base_url = add_query_arg( 'post_status', $post_status, $base_url );
	}

	return array_merge( $views, lang_build_language_views( $base_url, lang_get_post_language_counts( $post_type, $post_status ) ) );
}

/**
 * Adds the language dropdown to the filters of a list of posts with many languages.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @param string $which     Position of the filters: `top` or `bottom`.
 */
function lang_render_post_language_dropdown( $post_type, $which = 'top' ) {
	if ( 'top' !== $which || ! lang_is_translatable_post_type( $post_type ) || ! lang_use_language_dropdown() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
	$post_status = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';

	lang_render_language_filter_select( lang_get_post_language_counts( $post_type, $post_status ) );
}
add_action( 'restrict_manage_posts', 'lang_render_post_language_dropdown', 10, 2 );

/**
 * Adds the language views to a list of terms.
 *
 * @since n.e.x.t
 *
 * @param string[] $views Views. Core adds none to term lists.
 * @return string[]
 */
function lang_add_term_language_views( $views ) {
	$screen   = get_current_screen();
	$taxonomy = $screen ? $screen->taxonomy : '';

	if ( ! $taxonomy || ! lang_is_translatable_taxonomy( $taxonomy ) ) {
		return $views;
	}

	$base_url = add_query_arg( 'taxonomy', $taxonomy, admin_url( 'edit-tags.php' ) );

	if ( $screen->post_type && 'post' !== $screen->post_type ) {
		$base_url = add_query_arg( 'post_type', $screen->post_type, $base_url );
	}

	$counts = lang_get_term_language_counts( $taxonomy );

	if ( lang_use_language_dropdown() ) {
		return array_merge( $views, array( 'lang-filter' => lang_build_language_dropdown( $base_url, $counts ) ) );
	}

	return array_merge( $views, lang_build_language_views( $base_url, $counts ) );
}

/**
 * Filters the list of terms by the language in the URL.
 *
 * Runs on the term list screen only. It also filters the parent dropdown of
 * the Add form, so a new term gets a parent in its own language.
 *
 * @since n.e.x.t
 */
function lang_filter_admin_term_list() {
	$screen = get_current_screen();

	if ( ! $screen || ! lang_is_translatable_taxonomy( $screen->taxonomy ) || '' === lang_get_admin_list_language() ) {
		return;
	}

	add_filter(
		'get_terms_args',
		static function ( $args, $taxonomies ) use ( $screen ) {
			if ( isset( $args['lang'] ) || array( $screen->taxonomy ) !== array_values( (array) $taxonomies ) ) {
				return $args;
			}

			$is_lookup = ! empty( $args['slug'] ) || ! empty( $args['name'] ) || ! empty( $args['include'] )
				|| ! empty( $args['term_taxonomy_id'] ) || ! empty( $args['object_ids'] );

			if ( ! $is_lookup ) {
				$args['lang'] = lang_get_admin_list_language();
			}

			return $args;
		},
		5,
		2
	);
}
add_action( 'load-edit-tags.php', 'lang_filter_admin_term_list' );

/**
 * Separates the language views from the status views.
 *
 * @since n.e.x.t
 */
function lang_admin_lists_styles() {
	$screen = get_current_screen();

	if ( ! $screen || ! in_array( $screen->base, array( 'edit', 'edit-tags' ), true ) ) {
		return;
	}

	wp_add_inline_style(
		'list-tables',
		'.subsubsub li.lang-all:not(:first-child){margin-left:.5em;padding-left:.75em;border-left:1px solid #c3c4c7}.subsubsub .lang-language-filter{display:inline-flex;gap:4px;align-items:center}'
	);
}
add_action( 'admin_enqueue_scripts', 'lang_admin_lists_styles' );
