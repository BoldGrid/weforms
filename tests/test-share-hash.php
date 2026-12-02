<?php
/**
 * The form share hash is generated on the server.
 *
 * @package weForms
 */

/**
 * Tests for server-side share hash handling in the form builder save.
 */
class WeForms_Share_Hash_Test extends WP_UnitTestCase {

	/**
	 * Form ID.
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Create a form.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		weforms()->wpdb_table_shortcuts();

		$this->form_id = self::factory()->post->create(
			array(
				'post_type'   => 'wpuf_contact_form',
				'post_status' => 'publish',
				'post_title'  => 'Contact',
			)
		);

		update_post_meta( $this->form_id, 'wpuf_form_settings', array() );
	}

	/**
	 * Run the share hash handling used by the form builder save.
	 *
	 * @param array $settings Settings submitted by the form builder.
	 *
	 * @return array
	 */
	private function set_sharing_hash( $settings ) {
		$method = new ReflectionMethod( 'WeForms_Ajax', 'set_sharing_hash' );
		$method->setAccessible( true );

		return $method->invoke( new WeForms_Ajax(), $settings, $this->form_id );
	}

	/**
	 * A hash is generated on the server when sharing is turned on.
	 *
	 * @return void
	 */
	public function test_hash_is_generated_when_sharing_is_enabled() {
		$settings = $this->set_sharing_hash( array( 'sharing_on' => 'on' ) );

		$this->assertIsString( $settings['sharing_hash'] );
		$this->assertSame( 32, strlen( $settings['sharing_hash'] ) );
	}

	/**
	 * A hash sent by the browser is not used.
	 *
	 * @return void
	 */
	public function test_browser_hash_is_ignored() {
		$settings = $this->set_sharing_hash(
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => 'abcd1234',
			)
		);

		$this->assertNotSame( 'abcd1234', $settings['sharing_hash'] );

		$settings = $this->set_sharing_hash(
			array(
				'sharing_on'   => false,
				'sharing_hash' => 'abcd1234',
			)
		);

		$this->assertArrayNotHasKey( 'sharing_hash', $settings );
	}

	/**
	 * A stored hash is kept, so published share links keep working.
	 *
	 * @return void
	 */
	public function test_stored_hash_is_kept() {
		update_post_meta(
			$this->form_id,
			'wpuf_form_settings',
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => 'stored12',
			)
		);

		$settings = $this->set_sharing_hash(
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => 'other999',
			)
		);

		$this->assertSame( 'stored12', $settings['sharing_hash'] );

		$settings = $this->set_sharing_hash( array( 'sharing_on' => false ) );

		$this->assertSame( 'stored12', $settings['sharing_hash'] );
	}

	/**
	 * A form with no saved settings meta can still be saved, including on PHP 8.
	 *
	 * @since 1.6.31
	 *
	 * @return void
	 */
	public function test_form_without_settings_meta_is_saved() {
		delete_post_meta( $this->form_id, 'wpuf_form_settings' );

		$settings = $this->set_sharing_hash( array( 'sharing_on' => 'on' ) );

		$this->assertSame( 32, strlen( $settings['sharing_hash'] ) );

		$settings = $this->set_sharing_hash( array( 'sharing_on' => false ) );

		$this->assertArrayNotHasKey( 'sharing_hash', $settings );
	}

	/**
	 * A non-array settings meta value is ignored instead of raising an error.
	 *
	 * @since 1.6.31
	 *
	 * @return void
	 */
	public function test_non_array_settings_meta_is_ignored() {
		update_post_meta( $this->form_id, 'wpuf_form_settings', 'broken' );

		$settings = $this->set_sharing_hash( array( 'sharing_on' => 'on' ) );

		$this->assertSame( 32, strlen( $settings['sharing_hash'] ) );
	}

	/**
	 * No hash is created while sharing is off.
	 *
	 * @return void
	 */
	public function test_no_hash_when_sharing_is_off() {
		$settings = $this->set_sharing_hash( array( 'sharing_on' => false ) );

		$this->assertArrayNotHasKey( 'sharing_hash', $settings );
	}
}
