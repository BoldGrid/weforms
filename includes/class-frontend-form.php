<?php

/**
 * The frontend form class
 */
class WeForms_Frontend_Form {

    public function __construct() {
        add_shortcode( 'weforms', [ $this, 'render_shortcode' ] );
    }

    /**
     * Show form error
     *
     * @param string $message
     * @param string $type
     *
     * @return string
     */
    public function show_error( $message, $type = 'info' ) {
        return sprintf( '<div class="wpuf-%s">%s</div>', $type, $message );
    }

    /**
     * Render contact form shortcode
     *
     * @param array  $atts
     * @param string $contents
     *
     * @return string
     */
    public function render_shortcode( $atts, $contents = '' ) {
        extract( shortcode_atts( [ 'id' => 0 ], $atts ) );

        $form = weforms()->form->get( $id );

        if ( ! $form->id || empty( $form->data ) || 'wpuf_contact_form' !== $form->data->post_type ) {
            return $this->show_error( __( 'The form couldn\'t be found.', 'weforms' ) );
        }

        $is_open = $form->is_submission_open();

        if ( is_wp_error( $is_open ) ) {
            return $this->show_error( $is_open->get_error_message() );
        }

        weforms()->scripts->register_frontend();
        weforms()->scripts->enqueue_frontend();

        ob_start();

        $this->render_form( $form, $atts );

        return ob_get_clean();
    }

    /**
     * Render the form
     *
     * @param \WeForms_Form $form
     *
     * @return void
     */
    public function render_form( $form, $atts ) {
        $form_fields      = $form->get_fields();
        $form_settings    = $form->get_settings();
        $show_credit      = weforms_get_settings( 'credit', false );
        $formid           = 'weforms-' . $form->id;
        $use_theme_css    = isset( $form_settings['use_theme_css'] ) ? $form_settings['use_theme_css'] : 'wpuf-style';
        // if ( $use_theme_css === $form_settings['use_theme_css'] ) {
        //     wp_dequeue_style( 'weforms-css' );
        // }
        if ( isset( $atts['modal'] ) && 'true' == $atts['modal'] ) {
            wp_enqueue_script( 'weforms-modal-js', WEFORMS_ASSET_URI . '/modal/jquery.modal.js', [ 'jquery', 'weforms-form' ], false, false );
            wp_enqueue_style( 'weforms_modal_styles', WEFORMS_ASSET_URI . '/modal/jquery.modal.css' );

            $modal_class = 'modal';
            $modal_id    = 'modal-form';
            $modal_style = 'style="display:none"';
        } else {
            $modal_class = $modal_id = $modal_style = '';
        } ?>

        <?php
            $script = "if ( typeof wpuf_conditional_items === 'undefined' ) {
                    window.wpuf_conditional_items = [];
                }
                if ( typeof wpuf_plupload_items === 'undefined' ) {
                    window.wpuf_plupload_items = [];
                }
                if ( typeof wpuf_map_items === 'undefined' ) {
                    window.wpuf_map_items = [];
                }
            ";
            wp_add_inline_script( 'wpuf-form', $script );
        ?>


        <?php if ( isset( $_GET['success_message'] ) ) : ?>
            <?php
                $return_to_form = remove_query_arg(
                    array(
                        'form_id',
                        'form_page',
                        'success_message',
                    )
                );
            ?>
            <div class="wpuf-success">
				<?php echo $this->get_request_success_message(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with esc_html() and bracket encoding in get_request_success_message(). ?>
                <br>
                <a href="<?php echo esc_url( $return_to_form ) ?>"><?php esc_html_e( 'Return to form', 'weforms' ); ?></a>
            </div>
        <?php else: ?>
        <form class="wpuf-form-add <?php echo esc_attr( $formid ); ?> <?php echo esc_attr( $modal_class ); ?> <?php echo
        esc_attr( $use_theme_css ); ?>" action="" method="post"  <?php echo esc_attr( $modal_style ); ?> id="<?php echo
        esc_attr($modal_id); ?>">

            <ul class="wpuf-form form-label-<?php echo esc_attr( $form_settings['label_position'] ); ?>">

                <?php
                /**
                 * @since 1.1.0
                 */
                do_action( 'weforms_form_fields_top', $form, $form_fields );

                weforms()->fields->render_fields( $form_fields, $form->id, $atts );

                /*
                 * @since 1.1.1
                 */
                do_action( 'weforms_form_fields_before_submit_button', $form, $form_fields, $form_settings );

                $this->submit_button( $form->id, $form_settings );

                /*
                 * @since 1.1.0
                 */
                do_action( 'weforms_form_fields_bottom', $form, $form_fields ); ?>
            </ul>

        </form>
        <?php endif; ?>
        <?php
        if ( isset( $atts['modal'] ) && 'true' == esc_attr( $atts['modal'] ) ) {
            if ( isset( $atts['link'] ) ) {
                printf( '<p><a href="#modal-form" rel="modal:open">%s</a></p>', esc_html( $atts['link'] ) );
            } else {
                if ( isset( $atts['button'] ) ) {
                    $button_text = $atts['button'];
                } else {
                    $button_text = esc_html__( 'Open Form', 'weforms' );
                }
                printf( '<p><button><a href="#modal-form" rel="modal:open">%s</a></button></p>', esc_html( $button_text ) );
            }
        }

        if ( $show_credit ) {
            printf( '<em>' . wp_kses_post( __( 'Powered by <a href="%s" target="_blank">weForms</a>', 'weforms' ) ) . '</em>', 'https://wordpress.org/plugins/weforms/' );
        }

        weforms_track_form_view( $form->id );
    }

	/**
	 * Get the success message passed back in the query string, ready to print.
	 *
	 * The query value is plain text. HTML from the request is escaped so it
	 * cannot be parsed by the browser or by the multistep script.
	 *
	 * @since 1.6.31
	 *
	 * @return string
	 */
	public function get_request_success_message() {
		if ( ! isset( $_GET['success_message'] ) || ! \is_scalar( $_GET['success_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$message = \sanitize_text_field( \wp_unslash( (string) $_GET['success_message'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = \esc_html( $message );

		// Zero-padded: do_shortcode() turns &#91; and &#93; back into brackets on its way out.
		return \str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $message );
	}

    /**
     * Render submit button
     *
     * @param int   $form_id
     * @param array $form_settings
     *
     * @return void
     */
    public function submit_button( $form_id, $form_settings ) {
        ?>
        <li class="wpuf-submit">
            <div class="wpuf-label">
                &nbsp;
            </div>

            <?php esc_attr( wp_nonce_field( 'wpuf_form_add' ) ); ?>

            <input type="hidden" name="form_id" value="<?php echo esc_attr( $form_id ); ?>">
            <input type="hidden" name="page_id" value="<?php echo esc_attr( get_the_ID() ); ?>">
            <input type="hidden" name="action" value="weforms_frontend_submit">

            <?php
            if ( isset( $form_settings['show_frontend_report'] ) && $form_settings['show_frontend_report'] ) { ?>
                <input type="hidden" name="weforms-front-report" value="yes">
            <?php } else { ?>
                <input type="hidden" name="weforms-front-report" value="no">
            <?php } ?>

            <?php do_action( 'weforms_submit_btn', $form_id, $form_settings ); ?>

            <?php if ( 'wpuf-style' == $form_settings['use_theme_css'] ) : ?>
                <input type="submit" class="weforms_submit_btn wpuf_submit_<?php echo esc_attr( $form_id ); ?>" name="submit" value="<?php echo
                esc_attr( $form_settings['submit_text'] ); ?>" />
            <?php else : ?>
                <input type="submit" class="button button-primary wpuf_submit_<?php echo esc_attr( $form_id ); ?>" name="submit" value="<?php echo
                esc_attr( $form_settings['submit_text'] ); ?>" />
            <?php endif; ?>
        </li>
    <?php
    }
}

