<?php
/**
 * REST controller for the translation group taxonomy.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for the translation group taxonomy: terms can be read, not created.
 *
 * For non-hierarchical taxonomies WP_REST_Terms_Controller only checks
 * `assign_terms` before creating a term, so `edit_terms` alone would not stop
 * editors from adding groups. Terms are created by lang_set_post_translations().
 */
class Lang_REST_Storage_Terms_Controller extends WP_REST_Terms_Controller {

	/**
	 * Terms are never created through REST.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		return new WP_Error(
			'rest_cannot_create',
			__( 'Sorry, you are not allowed to create terms in this taxonomy.', 'lang' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
