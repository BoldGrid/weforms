<?php

/**
 * Email Notification Class
 */
class WeForms_Notification {

    private $merge_tags = [];
    private $args       = [];

    /**
     * Init the class
     *
     * @param array $args
     */
    public function __construct( $args = [] ) {
        $defaults = [
            'form_id'  => 0,
            'entry_id' => 0,
            'page_id'  => 0,
        ];

        $this->args = wp_parse_args( $args, $defaults );
    }

    /**
     * Send notifications
     *
     * @return void
     */
    public function send_notifications() {
        $notifications = $this->get_active_notifications();

        if ( !$notifications ) {
            return;
        }

        $this->set_merge_tags();

        foreach ( $notifications as $notification ) {
            if ( $this->meet_conditions( $notification ) ) {
                if ( $notification['type'] == 'email' ) {
                    $this->send_notification( $notification );
                } elseif ( $notification['type'] == 'sms' ) {
                    $this->send_sms( $notification );
                }
            }
        }
    }

    /**
     * Resend entry notifications
     *
     * @return void
     */
    public function resend_entry_notifications( $notifications ) {
        if ( !$notifications ) {
            return;
        }

        $this->set_merge_tags();

        foreach ( $notifications as $notification ) {
            if ( $this->meet_conditions( $notification ) ) {
                if ( $notification['type'] == 'email' ) {
                    $this->send_notification( $notification );
                } elseif ( $notification['type'] == 'sms' ) {
                    $this->send_sms( $notification );
                }
            }
        }
    }

    /**
     * Send a single notification
     *
     * @param array $notification
     *
     * @return void
     */
    public function send_notification( $notification ) {
        $headers = [];

        $to          = $this->expand_recipient_list( $notification['to'] );
        if ( '' === $to ) {
            return;
        }

        $subject     = $this->replace_tags( $notification['subject'] );
        $subject     = static::replace_name_tag( $subject, $this->args['entry_id'] );

        $message     = $this->replace_tags( $notification['message'] );
        $message     = static::replace_name_tag( $message, $this->args['entry_id'] );
        $message     = $this->replace_all_fields( $message );
        $message     = wpautop( $message );

        $fromName    = $this->strip_header_breaks( static::replace_name_tag( $this->replace_tags( $notification['fromName'] ), $this->args['entry_id'] ) );
        $fromAddress = $this->expand_recipient_list( $notification['fromAddress'] );
        $replyTo     = $this->expand_recipient_list( $notification['replyTo'] );
        $cc          = $this->expand_recipient_list( $notification['cc'] );
        $bcc         = $this->expand_recipient_list( $notification['bcc'] );

        if ( is_email( $fromAddress ) ) {
            $headers['from'] = [
                'email' => $fromAddress,
                'name'  => $fromName,
            ];
        }

        if ( $cc ) {
            $headers['cc'] = $cc;
        }

        if ( $bcc ) {
            $headers['bcc'] = $bcc;
        }

        if ( $replyTo ) {
            $headers['replyto'] = $replyTo;
        }

        // content type to text/html
        $headers[]  = 'Content-Type: text/html; charset=UTF-8';
        $email_body = apply_filters( 'weforms_email_message', $this->get_formatted_body( $message ), $notification['message'], $headers );

        /**
         * Added the display style to the safe styles during wp_kses_post().
         * WP kses post removes the display css property that we need when formatting the Checkbox and Multiple Choice Grids.
         * This function will only run during the notification process.
         *
         * @since 1.6.17
         */
        add_filter( 'safe_style_css', function( $styles ) {
            $styles[] = 'display';
            return $styles;
        } );

        /**
         * Added the input tag to the allowed html during wp_kses_post().
         * WP kses post removes the input tag that we need when formatting the Checkbox and Multiple Choice Grids.
         * The $message variable is formatted during the entry creation process. The values from the form are sanitized to avoid
         * any issues with malicious inputs.
         *
         * This function is only used during the notification process.
         *
         * @since 1.6.17
         */
        add_filter( 'wp_kses_allowed_html', function( $html ) {
            $html['input'] = array(
                'class'    => array(),
                'name'     => array(),
                'type'     => array(),
                'value'    => array(),
                'checked'  => array(),
                'disabled' => array(),
            );
            return $html;
        } );
        weforms()->emailer->send( $to, $subject, wp_kses_post( htmlspecialchars_decode( $email_body ) ) , $headers );
    }

    /**
     * Send a single sms notification
     *
     * @param array $notification
     *
     * @return void
     */
    public function send_sms( $notification ) {
        if ( !class_exists( 'WeForms_SMS_Notification' ) ) {
            return;
        }

        $to          = $this->replace_tags( $notification['smsTo'] );
        $message     = $this->replace_tags( $notification['smsText'] );
        $message     = static::replace_name_tag( $message, $this->args['entry_id'] );
        $message     = $this->replace_all_fields( $message );

        $email_body = apply_filters( 'weforms_sms_message', $this->get_formatted_sms_body( $message ) );

        weforms_sms()->send_sms( [ $to ], $message );
    }

    /**
     * Check conditional logics
     *
     * @param array $notification
     *
     * @return bool
     */
    public function meet_conditions( $notification ) {
        $form     = weforms()->form->get( $this->args['form_id'] );
        $entry    = $form->entries()->get( $this->args['entry_id'] );
        $fields   = $entry->get_fields();

        $cond = !empty( $notification['weforms_cond'] ) ? $notification['weforms_cond'] : [];

        if ( isset( $cond['condition_status'] ) && 'yes' === $cond['condition_status'] ) {
            $cond_logic = !empty( $cond['cond_logic'] ) ? $cond['cond_logic'] : 'any';

            if ( !empty( $cond['conditions'] ) && is_array( $cond['conditions'] ) ) {
                $status = []; // going to store all condition result as boolean

                foreach ( $cond['conditions'] as $k => $condition ) {
                    $field    = $fields[$condition['name']];
                    $value    = $field['value'];
                    $options  = $field['options'];
                    $operator = $condition['operator'] == '=' ? true : false;

                    // probably from checkbox
                    if ( is_array( $value ) ) {

                        // search by value
                        if ( in_array( $condition['option'], $value ) ) {
                            $status[$k] = $operator ? true : false;
                        } else {

                            // search by key
                            foreach ( $value as $single_value ) {
                                if ( $condition['option'] == array_search( $single_value, $options ) ) {
                                    $status[$k] = $operator ? true : false;

                                    break;
                                }
                            }
                        }

                        if ( !isset( $status[$k] ) ) {
                            $status[$k] = $operator ? false : true;
                        }
                    } else {
                        if ( $condition['option'] == $value || $condition['option'] == array_search( $value, $options ) ) {
                            $status[$k] = $operator ? true : false;
                        } else {
                            $status[$k] = $operator ? false : true;
                        }
                    }
                }

                if ( $cond_logic == 'any' ) {
                    return in_array( true, $status ) ? true : false; // any true? then true
                } elseif ( $cond_logic == 'all' ) {
                    return in_array( false, $status ) ? false : true; // any false? then false
                }
            }
        }

        return true;
    }

    /**
     * Get active notifications of a form
     *
     * @param int $form_id
     *
     * @return array|bool
     */
    public function get_active_notifications() {
        $notifications = weforms()->form->get( $this->args['form_id'] )->get_notifications();

        if ( $notifications ) {
            $notifications = array_filter( $notifications, function ( $notification ) {
                return $notification['active'] == true;
            } );

            return $notifications;
        }

        return false;
    }

    /**
     * Get formatted HTML email
     *
     * @param string $message
     *
     * @return string
     */
    public function get_formatted_body( $message ) {
        $css    = '';
        $header = apply_filters( 'weforms_email_header', '' );
        $footer = apply_filters( 'weforms_email_footer', '' );

        if ( empty( $header ) ) {
            ob_start();
            include WEFORMS_INCLUDES . '/email/template/header.php';
            $header = ob_get_clean();
        }

        if ( empty( $footer ) ) {
            ob_start();
            include WEFORMS_INCLUDES . '/email/template/footer.php';
            $footer = ob_get_clean();
        }

        ob_start();
        include WEFORMS_INCLUDES . '/email/template/styles.php';
        $css = apply_filters( 'weforms_email_styles', ob_get_clean() );

        $content = $header . $message . $footer;

        if ( !class_exists( 'Emogrifier' ) ) {
            require_once WEFORMS_INCLUDES . '/library/Emogrifier.php';
        }

        try {

            // apply CSS styles inline for picky email clients
            $emogrifier = new Emogrifier( $content, $css );
            $content    = $emogrifier->emogrify();
        } catch ( Exception $e ) {
            echo esc_html( $e->getMessage() );
        }

        return $content;
    }

    /**
     * Get formatted HTML email
     *
     * @param string $message
     *
     * @return string
     */
    public function get_formatted_sms_body( $message ) {
        $message = strip_tags( $message );

        if ( strlen( $message ) > apply_filters( 'wefroms_sms_char_length', 153 ) ) {
            $message = substr( $message, 0, apply_filters( 'wefroms_sms_char_length', 153 ) );
            $message .= __( '..', 'weforms' );
        }

        return $message;
    }

    /**
     * Populate an key/value pair of search/replace array
     *
     * @return array
     */
    public function set_merge_tags() {

        // return early we had a previous array call
        if ( $this->merge_tags ) {
            return $this->merge_tags;
        }

        // populate the key/value array for the first time
        $tags          = weforms_get_merge_tags();
        $replace_array = [];

        foreach ( $tags as $section => $child ) {
            if ( !$child['tags'] ) {
                continue;
            }

            foreach ( $child['tags'] as $search_key => $label ) {
                $replace_array[ '{' . $search_key . '}' ] = $this->get_merge_value( $search_key );
            }
        }

        $this->merge_tags = $replace_array;
    }

    /**
     * Get a merge tag value based on a tag
     *
     * @param string $tag
     *
     * @return string
     */
    public function get_merge_value( $tag ) {
        switch ( $tag ) {
            case 'entry_id':
                return $this->args['entry_id'];
                break;

            case 'form_id':
                return $this->args['form_id'];
                break;

            case 'form_name':
                return get_post_field( 'post_title', $this->args['form_id'] );
                break;

            case 'admin_email':
                return get_option( 'admin_email' );
                break;

            case 'date':
                return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
                break;

            case 'site_name':
                return get_bloginfo( 'name' );
                break;

            case 'site_url':
                return site_url( '/' );
                break;

            case 'page_title':
                return get_post_field( 'post_title', $this->args['page_id'] );
                break;

            case 'ip_address':
                return weforms_get_client_ip();
                break;

            case 'user_id':
                return get_current_user_id();
                break;

            case 'first_name':
                return $this->get_user_prop( 'first_name' );
                break;

            case 'last_name':
                return $this->get_user_prop( 'last_name' );
                break;

            case 'display_name':
                return $this->get_user_prop( 'display_name' );
                break;

            case 'user_email':
                return $this->get_user_prop( 'user_email' );
                break;

            case 'url_page':
                return get_permalink( $this->args['page_id'] );
                break;

            case 'url_referer':
                return isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
                break;

            case 'url_login':
                return wp_login_url();
                break;

            case 'url_logout':
                return wp_logout_url();
                break;

            case 'url_register':
                return wp_registration_url();
                break;

            case 'url_lost_password':
                return wp_lostpassword_url();
                break;

            case 'personal_data_erase_confirm_url':
                $action_type   = 'remove_personal_data';
                $email_address = weforms_get_entry_meta( $this->args['entry_id'], 'user_email_address', true );
                $request_id    = wp_create_user_request( $email_address, $action_type );

                if ( !empty( $email_address ) ) {
                    $confirm_url = add_query_arg(
                        [
                            'action'      => 'confirmaction',
                            'request_id'  => $request_id,
                            'confirm_key' => wp_generate_user_request_key( $request_id ),
                        ],
                        wp_login_url()
                      );

                    return make_clickable( $confirm_url );
                }

                break;

            case 'personal_data_export_confirm_url':
                $action_type   = 'export_personal_data';
                $email_address = weforms_get_entry_meta( $this->args['entry_id'], 'user_email_address', true );
                $request_id    = wp_create_user_request( $email_address, $action_type );

                if ( !empty( $email_address ) ) {
                    $confirm_url = add_query_arg(
                        [
                            'action'      => 'confirmaction',
                            'request_id'  => $request_id,
                            'confirm_key' => wp_generate_user_request_key( $request_id ),
                        ],
                        wp_login_url()
                      );

                    return make_clickable( $confirm_url );
                }

                break;

            default:
                return apply_filters( 'weforms_merge_tag_value', '', $tag, $this->args );
                break;
        }
    }

    /**
     * Parse out the custom fields with options or values. Since the options are what is stored, options may need to be
     * used to find the value from the field settings.
     *
     * For example, let's say we have the following options:
     * DEPARTMENT / EMAIL
     * Support / support@example.com
     * Sales / sales@example.com
     *
     * Users need the ability to pass {field:department} and get "Support",
     * and {value:department} to get support@email.com.
     *
     * Users can also pass {product:meta_name} for a multiple product field to get the names of the selected products.
     *
     * @param string $text The text to parse.
     * @param int    $entry_id The entry ID. Optional. Default null if tags to be replaced are on the frontend.
     *
     * @return string  $text The parsed text.
     */
    public static function replace_field_tags( $text, $entry_id = null ) {
        // Validate data.
        if ( empty( $text ) || !isset( $entry_id ) ) {
            return $text;
        }

        /*
         * Collect every tag from the original template, then replace them
         * together. A value inserted for one tag is not scanned for another.
         */
        preg_match_all( '/{field:(\w*)}/', $text, $matches_field );
        preg_match_all( '/{value:(\w*)}/', $text, $matches_value );
        preg_match_all( '/{product:(\w*)}/', $text, $matches_product );

        $search  = array();
        $replace = array();

        if ( ! empty( $matches_field[0] ) ) {
            foreach ( $matches_field[1] as $index => $meta_key ) {
                $meta_value = weforms_get_entry_meta( $entry_id, $meta_key, true );
                if ( \is_array( $meta_value ) ) {
                    $meta_value = \implode( WeForms::$field_separator, $meta_value );
                }
                $search[]  = $matches_field[0][ $index ];
                $replace[] = self::neutralize_notification_value( $meta_value );
            }
        }

        if ( ! empty( $matches_value[0] ) ) {
            $form = WeForms_Form_Entry::get_form( $entry_id );
            $form_field_values = ( $form && method_exists( $form, 'get_field_values' ) ) ? $form->get_field_values() : array();
            foreach ( $matches_value[1] as $index => $meta_key ) {
                $options    = isset( $form_field_values[ $meta_key ]['options'] ) ? $form_field_values[ $meta_key ]['options'] : array();
                $meta_value = weforms_get_entry_meta( $entry_id, $meta_key, true );
                $modified   = is_array( $options ) ? array_search( $meta_value, $options ) : '';
                if ( is_array( $modified ) ) {
                    $modified = implode( WeForms::$field_separator, $modified );
                }
                $search[]  = $matches_value[0][ $index ];
                $replace[] = self::neutralize_notification_value( $modified );
            }
        }

        if ( ! empty( $matches_product[0] ) ) {
            foreach ( $matches_product[1] as $index => $meta_key ) {
                $search[]  = $matches_product[0][ $index ];
                $replace[] = self::neutralize_notification_value( self::get_product_tag_value( $entry_id, $meta_key ) );
            }
        }

        if ( $search ) {
            $text = str_replace( $search, $replace, $text );
        }

        /**
         * Filters the notification text after the {field:}, {value:}, and {product:} tags are replaced.
         *
         * Allows custom templating snippets and field logic.
         *
         * @since 1.6.30
         *
         * @param string $text     The text with field tags replaced.
         * @param int    $entry_id The entry ID.
         */
        $text = \apply_filters( 'weforms_notification_replace_field_tags', $text, $entry_id );

        return $text;
    }

    /**
     * Get the {product:meta_name} replacement for a multiple product field.
     *
     * Returns the names of the selected products, joined by the field separator. A product is only included when
     * its name is one of the field's configured options and its submitted quantity (when present) is at least 1.
     * The names come from the form's options, never from the submitted value.
     *
     * @since 1.6.30
     *
     * @param int    $entry_id The entry ID.
     * @param string $meta_key The multiple product field's meta name.
     *
     * @return string The product names, or an empty string when none can be determined.
     */
    private static function get_product_tag_value( $entry_id, $meta_key ) {
        $form = WeForms_Form_Entry::get_form( $entry_id );

        if ( empty( $form ) ) {
            return '';
        }

        $form_field_values = $form->get_field_values();

        if ( empty( $form_field_values[ $meta_key ]['options'] ) || ! \is_array( $form_field_values[ $meta_key ]['options'] ) ) {
            return '';
        }

        $options    = $form_field_values[ $meta_key ]['options'];
        $meta_value = weforms_get_entry_meta( $entry_id, $meta_key, true );

        if ( ! \is_array( $meta_value ) ) {
            return '';
        }

        // Multiple products are an array of arrays, so parse each selected product.
        $product_names = array();
        foreach ( $meta_value as $product ) {
            if ( ! \is_array( $product ) || ! isset( $product['product'] ) || ( ! \is_string( $product['product'] ) && ! \is_int( $product['product'] ) ) ) {
                continue;
            }

            if ( isset( $product['quantity'] ) && (float) $product['quantity'] < 1 ) {
                continue;
            }

            if ( ! \array_key_exists( $product['product'], $options ) ) {
                continue;
            }

            array_push( $product_names, (string) $product['product'] );
        }

        return \implode( WeForms::$field_separator, $product_names );
    }

    /**
     * Replace name tag with required value
     *
     * @param string $text
     *
     * @return string
     */
    public static function replace_name_tag( $text, $entry_id ) {
        $pattern = '/{name-(full|first|middle|last):(\w*)}/';

        preg_match_all( $pattern, $text, $matches );

        // bail out if nothing found to be replaced
        if ( !$matches[0] ) {
            return $text;
        }

        list( $search, $fields, $meta_key ) = $matches;

        $meta_value = weforms_get_entry_meta( $entry_id, $meta_key[0], true );
        $replace    = explode( WeForms::$field_separator, $meta_value );

        foreach ( $search as $index => $search_key ) {
            if ( 'first' == $fields[ $index ] ) {
                $value = isset( $replace[0] ) ? $replace[0] : '';
            } elseif ( 'middle' == $fields[ $index ] ) {
                $value = isset( $replace[1] ) ? $replace[1] : '';
            } elseif ( 'last' == $fields[ $index ] ) {
                $value = isset( $replace[2] ) ? $replace[2] : '';
            } else {
                $value = implode( ' ', $replace );
            }
            $text = str_replace( $search_key, self::neutralize_notification_value( $value ), $text );
        }

        return $text;
    }

    /**
     * Replace image/file tag with Image URL
     *
     * @param string $text
     *
     * @return string
     */
    public static function replace_file_tags( $text, $entry_id ) {
        $text    = is_string( $text ) ? $text : '';
        $pattern = '/{(?:image|file):(\w*)}/';

        preg_match_all( $pattern, $text, $matches );

        if ( empty( $matches[0] ) ) {
            return $text;
        }

        $form          = $entry_id ? WeForms_Form_Entry::get_form( $entry_id ) : null;
        $form_id       = ( $form && ! empty( $form->id ) ) ? (int) $form->id : 0;
        $upload_fields = $form_id ? weforms_get_upload_fields( $form_id ) : array();

        foreach ( $matches[1] as $index => $meta_key ) {
            $files = array();

            if ( isset( $upload_fields[ $meta_key ] ) ) {
                $meta_value  = weforms_get_entry_meta( $entry_id, $meta_key, true );
                $attachments = is_array( $meta_value ) ? $meta_value : array( $meta_value );

                foreach ( $attachments as $attachment_id ) {
                    if ( is_array( $attachment_id ) || ! is_scalar( $attachment_id ) ) {
                        continue;
                    }

                    $attachment_id = (string) $attachment_id;
                    if ( ! preg_match( '/^[1-9][0-9]*$/', $attachment_id ) ) {
                        continue;
                    }

                    $attachment_id = (int) $attachment_id;
                    $owner         = (int) get_post_meta( $attachment_id, '_weforms_entry_id', true );
                    if ( $owner && $owner !== (int) $entry_id ) {
                        continue;
                    }

                    if ( ! $owner ) {
                        $attachment = get_post( $attachment_id );
                        if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
                            continue;
                        }
                    }

                    $file_url = WeForms_Upload_Protection::get_notification_url( $attachment_id );
                    if ( $file_url ) {
                        $files[] = self::neutralize_notification_value( $file_url );
                    }
                }
            }

            $text = str_replace( $matches[0][ $index ], implode( ' ', $files ), $text );
        }

        return $text;
    }

    /**
     * Remove brace characters so an inserted value cannot be read as another tag.
     *
     * @param mixed $value Replacement text.
     *
     * @return string
     */
    public static function neutralize_notification_value( $value ) {
        if ( is_array( $value ) || is_object( $value ) || null === $value ) {
            return '';
        }

        return str_replace( array( '{', '}' ), '', (string) $value );
    }

    /**
     * Strip header line breaks.
     *
     * @param mixed $value Header text.
     *
     * @return string
     */
    protected function strip_header_breaks( $value ) {
        return trim( str_replace( array( "\r", "\n" ), '', (string) $value ) );
    }

    /**
     * Expand a recipient header one address at a time.
     *
     * Each comma-separated piece of the original template must become exactly
     * one email address. A field value that itself contains a comma does not
     * add another recipient.
     *
     * @param string $template Recipient template.
     *
     * @return string Comma-separated addresses, or an empty string.
     */
    protected function expand_recipient_list( $template ) {
        $template = $this->strip_header_breaks( $template );
        if ( '' === $template ) {
            return '';
        }

        $emails = array();
        foreach ( explode( ',', $template ) as $part ) {
            $part = trim( $part );
            if ( '' === $part ) {
                continue;
            }

            $expanded = trim( $this->strip_header_breaks( $this->replace_tags( $part ) ) );
            if ( is_email( $expanded ) ) {
                $emails[] = $expanded;
            }
        }

        return implode( ', ', $emails );
    }

    /**
     * Get property of a user object with failsafe check
     *
     * @param string $property
     *
     * @return string
     */
    public function get_user_prop( $property ) {
        $user = wp_get_current_user();

        if ( $user->ID != 0 ) {
            return $user->{$property};
        }

        return '';
    }

    /**
     * Replace text with merge tags
     *
     * @param string $text
     *
     * @return text
     */
    public function replace_tags( $text = '' ) {
        $merge_keys   = array_keys( $this->merge_tags );
        $merge_values = array();
        foreach ( array_values( $this->merge_tags ) as $merge_value ) {
            $merge_values[] = self::neutralize_notification_value( $merge_value );
        }

        $text         = str_replace( $merge_keys, $merge_values, $text );
        $text         = static::replace_field_tags( $text, $this->args['entry_id'] );
        $text         = static::replace_file_tags( $text, $this->args['entry_id'] );

        return $text;
    }

    /**
     * Replace {all_fields} if found
     *
     * @param string $text
     *
     * @return string
     */
    public function replace_all_fields( $text = '' ) {

        // check if {all_fields} exists
        if ( false === strpos( $text, '{all_fields}' ) ) {
            return $text;
        }

        $form     = weforms()->form->get( $this->args['form_id'] );

        WeForms_Upload_Protection::begin_signed_urls();

        try {
            $entry  = $form->entries()->get( $this->args['entry_id'] );
            $fields = $entry->get_fields();
        } finally {
            WeForms_Upload_Protection::end_signed_urls();
        }

        if ( !$fields ) {
            return $text;
        }

        $table = '<table width="600" cellpadding="0" cellspacing="0">';
        $table .= '<tbody>';

        foreach ( $fields as $key => $value ) {
            $field_value = isset( $value[ 'value' ] ) ? $value[ 'value' ] : '';
            if ( is_string( $field_value ) ) {
                $field_value = self::neutralize_notification_value( $field_value );
            }

            if ( !$field_value ) {
                continue; // let's skip empty fields
            }

            $table .= '<tr class="field-label">';
            $table .= '<td><strong>' . $value['label'] . '</strong></td>';
            $table .= '</tr>';
            $table .= '<tr class="field-value">';
            $table .= '<td>';

            if ( in_array( $value['type'], array( 'multiple_select', 'checkbox_field' ) ) ) {
                $field_value = is_array( $field_value ) ? $field_value : [];

                if ( $field_value ) {
                    $table .= '<ul>';

                    foreach ( $field_value as $value_key ) {
                        $table .= '<li>' . self::neutralize_notification_value( $value_key ) . '</li>';
                    }
                    $table .= '</ul>';
                } else {
                    $table .= '&mdash;';
                }
            } elseif ( in_array( $value['type'], array( 'google_map' ) ) ) {
                $table .= self::neutralize_notification_value( isset( $field_value['address'] ) ? $field_value['address'] : '' );
            } else {
                $table .= $field_value;
            }

            $table .= '</td>';
            $table .= '</tr>';
        }

        $table .= '</tbody>';
        $table .= '</table>';

        $text = str_replace( '{all_fields}', $table, $text );

        return $text;
    }
}
