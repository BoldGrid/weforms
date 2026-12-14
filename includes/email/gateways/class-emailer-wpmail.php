<?php

/**
 * WP Mail
 */
class WeForms_Emailer_WPMail implements WeForms_Mailer_Contract {

    /**
     * Send email via wp_mail
     *
     * @param string $to      Email addresses to send message
     * @param string $subject Email subject
     * @param string $body    Message contents
     * @param array  $headers Optional. Files to attach.
     *
     * @return bool
     */
    public function send( $to, $subject, $body, $headers ) {
        $_headers = [];
        $to       = $this->only_email_addresses( $to );

        if ( '' === $to ) {
            return false;
        }

        if ( isset( $headers['from']['email'] ) && is_email( $headers['from']['email'] ) ) {
            $name = isset( $headers['from']['name'] ) ? $this->strip_header_breaks( $headers['from']['name'] ) : '';
            /*
             * wp_mail() reads the address from the first "<". A display name
             * that contains one would replace the configured From address.
             */
            $name = str_replace( array( '<', '>' ), '', $name );
            $_headers[] = sprintf( 'From: %s <%s>', $name, $headers['from']['email'] );
        }

        $cc = isset( $headers['cc'] ) ? $this->only_email_addresses( $headers['cc'] ) : '';
        if ( '' !== $cc ) {
            $_headers[] = sprintf( 'CC: %s', $cc );
        }

        $bcc = isset( $headers['bcc'] ) ? $this->only_email_addresses( $headers['bcc'] ) : '';
        if ( '' !== $bcc ) {
            $_headers[] = sprintf( 'BCC: %s', $bcc );
        }

        $reply_to = isset( $headers['replyto'] ) ? $this->only_email_addresses( $headers['replyto'] ) : '';
        if ( '' !== $reply_to ) {
            $_headers[] = sprintf( 'Reply-To: %s', $reply_to );
        }

        $_headers[] = 'Content-Type: text/html; charset=UTF-8';

        return wp_mail( $to, $subject, $body, $_headers );
    }

    /**
     * Keep only whole email addresses and drop header line breaks.
     *
     * @param mixed $raw Header or recipient value.
     *
     * @return string
     */
    protected function only_email_addresses( $raw ) {
        $raw    = $this->strip_header_breaks( $raw );
        $emails = array();

        foreach ( explode( ',', $raw ) as $part ) {
            $part = trim( $part );
            if ( is_email( $part ) ) {
                $emails[] = $part;
            }
        }

        return implode( ', ', $emails );
    }

    /**
     * @param mixed $value Header text.
     *
     * @return string
     */
    protected function strip_header_breaks( $value ) {
        return trim( str_replace( array( "\r", "\n" ), '', (string) $value ) );
    }
}
