<?php
/**
 * Request text echoed by a form must not run as a shortcode.
 *
 * @package weForms
 */

/**
 * Tests for the success message and the shared form preview content filter.
 */
class WeForms_Request_Text_Shortcodes_Test extends WP_UnitTestCase {

	/**
	 * Sharing hash stored on the form.
	 *
	 * @var string
	 */
	const SHARING_HASH = 'abcd1234';

	/**
	 * Form ID.
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Number of times the probe shortcode ran.
	 *
	 * @var int
	 */
	private $probe_calls = 0;

	/**
	 * Query vars to restore.
	 *
	 * @var array
	 */
	private $saved_get = array();

	/**
	 * Create a published, shared form and register the probe shortcode.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->saved_get = $_GET;

		weforms()->wpdb_table_shortcuts();
		weforms()->fields->get_fields();

		require_once WEFORMS_INCLUDES . '/class-installer.php';

		$installer = new WeForms_Installer();
		$installer->create_tables();

		$this->form_id = self::factory()->post->create(
			array(
				'post_type'   => 'wpuf_contact_form',
				'post_status' => 'publish',
				'post_title'  => 'Contact',
			)
		);

		$this->set_form_settings(
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => self::SHARING_HASH,
			)
		);

		$this->probe_calls = 0;

		add_shortcode( 'weforms_test_probe', array( $this, 'probe_shortcode' ) );
	}

	/**
	 * Restore request globals and remove the probe shortcode.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_shortcode( 'weforms_test_probe' );

		$_GET = $this->saved_get;

		parent::tear_down();
	}

	/**
	 * Probe shortcode callback.
	 *
	 * @return string
	 */
	public function probe_shortcode() {
		++$this->probe_calls;

		return 'PROBE_RAN';
	}

	/**
	 * Store form settings.
	 *
	 * @param array $settings Settings.
	 *
	 * @return void
	 */
	private function set_form_settings( $settings ) {
		update_post_meta( $this->form_id, 'wpuf_form_settings', $settings );
	}

	/**
	 * Point the request at the form's share link.
	 *
	 * @param string $hash Hash to send.
	 *
	 * @return void
	 */
	private function request_share_link( $hash = self::SHARING_HASH ) {
		$_GET['weforms'] = base64_encode( $hash . '_' . $this->form_id ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * A success message with shortcode markup is shown as text and never runs.
	 *
	 * @return void
	 */
	public function test_success_message_shortcode_does_not_run_on_later_shortcode_pass() {
		$_GET['success_message'] = 'Thanks [weforms_test_probe]';

		$html = do_shortcode( sprintf( '[weforms id="%d"]', $this->form_id ) );
		$html = do_shortcode( $html );

		$this->assertSame( 0, $this->probe_calls );
		$this->assertStringNotContainsString( 'PROBE_RAN', $html );
		$this->assertStringContainsString( 'Thanks &#091;weforms_test_probe&#093;', $html );
		$this->assertSame( 'Thanks [weforms_test_probe]', html_entity_decode( 'Thanks &#091;weforms_test_probe&#093;' ) );
	}

	/**
	 * Bracket entities in the success message are never run as a shortcode.
	 *
	 * @return void
	 */
	public function test_success_message_bracket_entities_do_not_run_on_later_shortcode_pass() {
		foreach ( array( '&#91;weforms_test_probe&#93;', '&#x5b;weforms_test_probe&#x5d;', '&lbrack;weforms_test_probe&rbrack;' ) as $message ) {
			$_GET['success_message'] = $message;

			$html = do_shortcode( sprintf( '[weforms id="%d"]', $this->form_id ) );
			$html = do_shortcode( $html );

			$this->assertSame( 0, $this->probe_calls, $message );
			$this->assertStringNotContainsString( 'PROBE_RAN', $html, $message );
			$this->assertStringNotContainsString( '[weforms_test_probe', $html, $message );
			$this->assertStringNotContainsString( '&#91;weforms_test_probe', $html, $message );
		}
	}

	/**
	 * A normal page body rendered through the_content never runs request text as a shortcode.
	 *
	 * @return void
	 */
	public function test_normal_page_content_does_not_run_request_text() {
		foreach ( array( 'Thanks [weforms_test_probe]', '&#91;weforms_test_probe&#93;', '&#x5b;weforms_test_probe&#x5d;' ) as $message ) {
			$_GET['success_message'] = $message;

			$html = apply_filters( 'the_content', sprintf( '[weforms id="%d"]', $this->form_id ) );

			$this->assertSame( 0, $this->probe_calls, $message );
			$this->assertStringNotContainsString( 'PROBE_RAN', $html, $message );
			$this->assertStringContainsString( 'wpuf-success', $html, $message );
		}
	}

	/**
	 * The success message is plain text. Markup from the query string is escaped.
	 *
	 * @return void
	 */
	public function test_success_message_keeps_post_html() {
		$_GET['success_message'] = wp_slash( 'It\'s <strong>paid</strong><script>alert(1)</script>' );

		$html = do_shortcode( sprintf( '[weforms id="%d"]', $this->form_id ) );

		$this->assertStringContainsString( 'paid', $html );
		$this->assertStringNotContainsString( '<strong>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	/**
	 * A non-scalar success message prints nothing.
	 *
	 * @return void
	 */
	public function test_success_message_array_prints_nothing() {
		$_GET['success_message'] = array( '[weforms_test_probe]' );

		$form = new WeForms_Frontend_Form();

		$this->assertSame( '', $form->get_request_success_message() );
	}

	/**
	 * The shared preview replaces the content after core's the_content shortcode pass.
	 *
	 * @return void
	 */
	public function test_shared_preview_content_is_not_rescanned_for_shortcodes() {
		$this->request_share_link();
		$_GET['success_message'] = 'Thanks [weforms_test_probe]';

		$preview = new WeForms_Form_Preview();

		$html = apply_filters( 'the_content', 'Placeholder post [weforms_test_probe]' );

		$this->assertSame( 0, $this->probe_calls );
		$this->assertStringNotContainsString( 'PROBE_RAN', $html );
		$this->assertStringNotContainsString( 'Placeholder post', $html );
		$this->assertStringContainsString( 'wpuf-success', $html );
		$this->assertSame( 12, has_filter( 'the_content', array( $preview, 'the_content' ) ) );
		$this->assertSame( 12, has_filter( 'get_the_excerpt', array( $preview, 'the_content' ) ) );
	}

	/**
	 * A dynamically filled field value in the shared preview is kept as text.
	 *
	 * @return void
	 */
	public function test_shared_preview_dynamic_field_value_is_not_rescanned() {
		self::factory()->post->create(
			array(
				'post_type'    => 'wpuf_input',
				'post_status'  => 'publish',
				'post_parent'  => $this->form_id,
				'post_content' => maybe_serialize(
					array(
						'template'   => 'custom_hidden_field',
						'input_type' => 'custom_hidden_field',
						'name'       => 'ref',
						'meta_value' => '',
						'dynamic'    => array(
							'status'     => true,
							'param_name' => 'ref',
						),
					)
				),
			)
		);

		$this->request_share_link();
		$_GET['ref'] = '[weforms_test_probe]';

		new WeForms_Form_Preview();

		$html = apply_filters( 'the_content', 'Placeholder post' );

		$this->assertSame( 0, $this->probe_calls );
		$this->assertStringNotContainsString( 'PROBE_RAN', $html );
		$this->assertStringContainsString( 'value="[weforms_test_probe]"', $html );
	}

	/**
	 * The logged-in admin preview uses the same late content filter.
	 *
	 * @return void
	 */
	public function test_admin_preview_content_is_not_rescanned_for_shortcodes() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$_GET['weforms_preview'] = '1';
		$_GET['form_id']         = (string) $this->form_id;
		$_GET['success_message'] = 'Thanks [weforms_test_probe]';

		$preview = new WeForms_Form_Preview();

		$html = apply_filters( 'the_content', 'Placeholder post [weforms_test_probe]' );

		$this->assertSame( 0, $this->probe_calls );
		$this->assertStringContainsString( 'wpuf-success', $html );
		$this->assertSame( 12, has_filter( 'the_content', array( $preview, 'the_content' ) ) );
	}

	/**
	 * The shared preview still renders the form for a visitor with a valid link.
	 *
	 * @return void
	 */
	public function test_shared_preview_renders_form() {
		$this->request_share_link();

		$preview = new WeForms_Form_Preview();

		$html = apply_filters( 'the_content', 'Placeholder post' );

		$this->assertStringContainsString( 'wpuf-form-add', $html );
		$this->assertStringNotContainsString( 'Placeholder post', $html );
	}

	/**
	 * A wrong hash does not open the shared preview.
	 *
	 * @return void
	 */
	public function test_shared_preview_rejects_wrong_hash() {
		$this->request_share_link( 'wrong123' );

		$preview = new WeForms_Form_Preview();

		$this->assertFalse( has_filter( 'the_content', array( $preview, 'the_content' ) ) );
	}

	/**
	 * Empty or non-string stored hashes never match.
	 *
	 * @return void
	 */
	public function test_shared_preview_rejects_empty_or_non_string_stored_hash() {
		$this->set_form_settings(
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => '',
			)
		);
		$this->request_share_link( '' );

		$preview = new WeForms_Form_Preview();

		$this->assertFalse( has_filter( 'the_content', array( $preview, 'the_content' ) ) );

		$this->set_form_settings(
			array(
				'sharing_on'   => 'on',
				'sharing_hash' => 12345678,
			)
		);
		$this->request_share_link( '12345678' );

		$preview = new WeForms_Form_Preview();

		$this->assertFalse( has_filter( 'the_content', array( $preview, 'the_content' ) ) );
	}
}
