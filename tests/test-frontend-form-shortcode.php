<?php
/**
 * Shortcode asset-enqueuing and multistep selector scoping tests.
 *
 * @package weForms
 */

/**
 * Tests for WeForms_Frontend_Form::render_shortcode() and multistep JS hardening.
 *
 * @since 1.6.32
 */
class WeForms_Frontend_Form_Shortcode_Test extends WP_UnitTestCase {

	/**
	 * Published form ID.
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Draft (closed) form ID.
	 *
	 * @var int
	 */
	private $draft_form_id;

	/**
	 * Regular post ID (not a form).
	 *
	 * @var int
	 */
	private $regular_post_id;

	/**
	 * Set up test fixtures and clear frontend script/style queues.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		weforms()->wpdb_table_shortcuts();
		weforms()->fields->get_fields();

		require_once WEFORMS_INCLUDES . '/class-installer.php';

		$installer = new WeForms_Installer();
		$installer->create_tables();

		$this->form_id = self::factory()->post->create(
			array(
				'post_type'   => 'wpuf_contact_form',
				'post_status' => 'publish',
				'post_title'  => 'Published Form',
			)
		);
		update_post_meta( $this->form_id, 'wpuf_form_settings', weforms_get_default_form_settings() );

		$this->draft_form_id = self::factory()->post->create(
			array(
				'post_type'   => 'wpuf_contact_form',
				'post_status' => 'draft',
				'post_title'  => 'Draft Form',
			)
		);
		update_post_meta( $this->draft_form_id, 'wpuf_form_settings', weforms_get_default_form_settings() );

		$this->regular_post_id = self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Regular Post',
			)
		);

		$this->reset_frontend_assets();
	}

	/**
	 * Reset frontend scripts and styles after each test.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function tear_down() {
		$this->reset_frontend_assets();

		parent::tear_down();
	}

	/**
	 * Dequeue and deregister weForms frontend assets.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	private function reset_frontend_assets() {
		$handles = array( 'wpuf-form', 'wpuf-sweetalert2', 'jquery-ui-timepicker', 'wpuf-upload' );

		foreach ( $handles as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
		}

		$styles = array( 'weforms-css', 'wpuf-sweetalert2', 'jquery-ui' );

		foreach ( $styles as $style ) {
			wp_dequeue_style( $style );
			wp_deregister_style( $style );
		}
	}

	/**
	 * A bare [weforms] shortcode must not enqueue frontend scripts or leak an output buffer.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function test_bare_shortcode_does_not_enqueue_frontend_scripts() {
		$level_before = \ob_get_level();
		$html         = do_shortcode( '[weforms]' );

		$this->assertSame( $level_before, \ob_get_level() );
		$this->assertStringContainsString( 'wpuf-info', $html );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'registered' ) );
		$this->assertFalse( wp_style_is( 'weforms-css', 'enqueued' ) );
	}

	/**
	 * Invalid form IDs and non-form post IDs must not enqueue frontend scripts.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function test_invalid_and_non_form_ids_do_not_enqueue_frontend_scripts() {
		$level_before = \ob_get_level();
		$html_missing = do_shortcode( '[weforms id="999999"]' );

		$this->assertSame( $level_before, \ob_get_level() );
		$this->assertStringContainsString( 'wpuf-info', $html_missing );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'registered' ) );

		$html_post = do_shortcode( '[weforms id="' . $this->regular_post_id . '"]' );

		$this->assertSame( $level_before, \ob_get_level() );
		$this->assertStringContainsString( 'wpuf-info', $html_post );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'registered' ) );
	}

	/**
	 * A closed (unpublished) form must not enqueue frontend scripts.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function test_closed_form_does_not_enqueue_frontend_scripts() {
		$level_before = \ob_get_level();
		$html         = do_shortcode( '[weforms id="' . $this->draft_form_id . '"]' );

		$this->assertSame( $level_before, \ob_get_level() );
		$this->assertStringContainsString( 'wpuf-info', $html );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'wpuf-form', 'registered' ) );
	}

	/**
	 * A valid, open form enqueues frontend scripts and renders the form markup.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function test_valid_open_form_enqueues_frontend_scripts_and_renders() {
		$level_before = \ob_get_level();
		$html         = do_shortcode( '[weforms id="' . $this->form_id . '"]' );

		$this->assertSame( $level_before, \ob_get_level() );
		$this->assertStringContainsString( 'wpuf-form-add', $html );
		$this->assertStringContainsString( 'name="form_id"', $html );
		$this->assertTrue( wp_script_is( 'wpuf-form', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'weforms-css', 'enqueued' ) );
	}

	/**
	 * Frontend multistep scripts must use scoped input selectors and text-node step creation.
	 *
	 * @since 1.6.32
	 *
	 * @return void
	 */
	public function test_multistep_scripts_use_scoped_input_selector_and_text_nodes() {
		$root  = \dirname( __DIR__ );
		$files = array(
			$root . '/assets/wpuf/js/frontend-form.js',
			$root . '/assets/wpuf/js/frontend-form.min.js',
			$root . '/assets/js/weforms.js',
			$root . '/assets/js/weforms.min.js',
		);

		foreach ( $files as $file ) {
			$contents = \file_get_contents( $file );

			$this->assertNotFalse( $contents, 'Unable to read ' . $file );
			$this->assertStringNotContainsString( ':hidden[name="wpuf_multistep_type"]', $contents, $file );
			$this->assertStringNotContainsString( "nav += '<li>'", $contents, $file );
			$this->assertStringNotContainsString( 'nav+="<li>"', $contents, $file );
			$this->assertStringContainsString( 'input[name="wpuf_multistep_type"]', $contents, $file );
		}
	}
}
