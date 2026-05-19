<?php
/**
 * EEC_Ajax — registers and handles the AJAX endpoint for dynamic month switching.
 * The calendar JS POSTs the full widget config alongside the requested month
 * so the server can re-render the calendar with identical settings.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EEC_Ajax {

  public static function register() : void {
    add_action( 'wp_ajax_eec_get_calendar',        [ __CLASS__, 'handle' ] );
    add_action( 'wp_ajax_nopriv_eec_get_calendar', [ __CLASS__, 'handle' ] );
  }

  public static function handle() : void {
    // Set cal_month in $_GET so EEC_Renderer::render() picks it up.
    $cal_month = isset( $_POST['cal_month'] ) ? sanitize_text_field( wp_unslash( $_POST['cal_month'] ) ) : '';
    if ( preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $cal_month ) ) {
      $_GET['cal_month'] = $cal_month;
    }

    // Build config from POST data.
    $config = [
      'cpt'              => sanitize_key( wp_unslash( $_POST['cpt']              ?? 'post' ) ),
      'start_date_field' => sanitize_key( wp_unslash( $_POST['start_date_field'] ?? 'event_start_date' ) ),
      'end_date_field'   => sanitize_key( wp_unslash( $_POST['end_date_field']   ?? 'event_end_date' ) ),
      'start_time_field' => sanitize_key( wp_unslash( $_POST['start_time_field'] ?? '' ) ),
      'end_time_field'   => sanitize_key( wp_unslash( $_POST['end_time_field']   ?? '' ) ),
      'status_field'     => sanitize_key( wp_unslash( $_POST['status_field']     ?? '' ) ),
      'list_id'          => sanitize_html_class( wp_unslash( $_POST['list_id']   ?? '' ) ),
      'popup_fields'     => [],
    ];

    // Decode and validate popup_fields JSON.
    $raw_popup = isset( $_POST['popup_fields'] ) ? wp_unslash( $_POST['popup_fields'] ) : '[]';
    $decoded   = json_decode( $raw_popup, true );

    if ( is_array( $decoded ) ) {
      foreach ( $decoded as $row ) {
        if ( empty( $row['field'] ) ) {
          continue;
        }
        $type = $row['type'] ?? 'text';
        if ( ! in_array( $type, [ 'text', 'badge', 'link' ], true ) ) {
          $type = 'text';
        }
        $config['popup_fields'][] = [
          'label' => sanitize_text_field( $row['label'] ?? '' ),
          'field' => sanitize_key( $row['field'] ),
          'type'  => $type,
        ];
      }
    }

    echo EEC_Renderer::render( $config ); // phpcs:ignore WordPress.Security.EscapeOutput
    wp_die();
  }
}
