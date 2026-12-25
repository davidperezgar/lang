<?php
/**
 * Tests for settings with a value per language.
 *
 * @package Lang
 */

class Test_Lang_Translatable_Settings extends Lang_TestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'blogname', 'My site' );
		lang_update_setting_translation( 'blogname', 'es_ES', "L'espacio & más" );
	}

	public function tear_down() {
		unregister_setting( 'tests', 'tests_notice' );
		lang_translatable_settings_registry( 'tests_notice', 'tests', false );
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	private function get_option_in( $option, $locale ) {
		lang_switch_language( $locale );
		$value = get_option( $option );
		lang_restore_language();

		return $value;
	}

	public function test_value_follows_the_language() {
		$this->assertSame( 'My site', get_option( 'blogname' ) );
		$this->assertSame( 'L&#039;espacio &amp; más', $this->get_option_in( 'blogname', 'es_ES' ), 'Sanitized like the option.' );
		$this->assertSame( 'My site', $this->get_option_in( 'blogname', 'ca' ), 'Without a translation.' );

		lang_update_setting_translation( 'blogname', 'es_ES', '' );
		$this->assertSame( 'My site', $this->get_option_in( 'blogname', 'es_ES' ) );
	}

	public function test_invalid() {
		$this->assertWPError( lang_update_setting_translation( 'siteurl', 'es_ES', 'x' ) );
		$this->assertWPError( lang_update_setting_translation( 'blogname', 'en_US', 'x' ) );
		$this->assertWPError( lang_update_setting_translation( 'blogname', 'fr_FR', 'x' ) );
	}

	public function test_registered_setting() {
		update_option( 'tests_notice', array( 'text' => 'Hi' ) );
		$this->assertWPError( lang_update_setting_translation( 'tests_notice', 'es_ES', 'x' ) );

		register_setting( 'tests', 'tests_notice', array( 'translatable' => true ) );
		lang_update_setting_translation( 'tests_notice', 'es_ES', array( 'text' => 'Hola' ) );

		$this->assertSame( array( 'text' => 'Hola' ), $this->get_option_in( 'tests_notice', 'es_ES' ) );
		$this->assertSame( array( 'text' => 'Hi' ), $this->get_option_in( 'tests_notice', 'en_US' ) );
	}

	public function test_default_language_change() {
		update_option( 'lang_default_language', 'es_ES' );

		$this->assertSame( 'L&#039;espacio &amp; más', get_option( 'blogname' ) );
		$this->assertSame( 'My site', $this->get_option_in( 'blogname', 'en_US' ) );
		$this->assertNull( lang_get_setting_translation( 'blogname', 'es_ES' ) );

		update_option( 'lang_default_language', 'ca' );
		$this->assertSame( 'L&#039;espacio &amp; más', get_option( 'blogname' ), 'Without a translation it stays.' );
	}

	public function test_save_from_the_settings_screen() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_POST = array(
			'action'        => 'update',
			'option_page'   => 'general',
			'_wpnonce'      => wp_create_nonce( 'general-options' ),
			'lang_settings' => array(
				'blogname' => array(
					'es_ES' => 'Mi sitio',
					'ca'    => '',
				),
				'siteurl'  => array( 'es_ES' => 'x' ),
			),
		);
		// phpcs:ignore WordPress.Security.NonceVerification -- Created above.
		$_REQUEST = $_POST;
		lang_save_setting_translations();

		$this->assertSame( 'Mi sitio', lang_get_setting_translation( 'blogname', 'es_ES' ) );
		$this->assertNull( lang_get_setting_translation( 'blogname', 'ca' ) );
		$this->assertNull( lang_get_setting_translation( 'siteurl', 'es_ES' ) );

		ob_start();
		lang_render_setting_translations( 'blogname' );
		$this->assertStringContainsString( 'value="Mi sitio"', ob_get_clean() );
	}

	public function test_rest() {
		$request = new WP_REST_Request( 'POST', '/lang/v1/settings' );
		$request->set_body_params( array( 'translations' => array( 'title' => array( 'ca' => 'El meu lloc' ) ) ) );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( 'My site', $data['translations']['title']['en_US'] );
		$this->assertSame( 'El meu lloc', $data['translations']['title']['ca'] );
		$this->assertArrayHasKey( 'description', $data['translations'] );

		$request->set_body_params( array( 'translations' => array( 'title' => array( 'ca' => array( 'x' ) ) ) ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}
}
