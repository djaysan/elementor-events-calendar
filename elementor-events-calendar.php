<?php
/**
 * Plugin Name:       Elementor Events Calendar
 * Plugin URI:        https://github.com/ludovicverbeeck/elementor-events-calendar
 * Description:       Monthly events calendar widget for Elementor Pro + ACF Pro. Configurable for any custom post type and ACF field names.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Ludovic Verbeeck
 * Author URI:        https://github.com/ludovicverbeeck
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eec
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'EEC_VERSION', '1.0.0' );
define( 'EEC_FILE',    __FILE__ );
define( 'EEC_PATH',    plugin_dir_path( __FILE__ ) );
define( 'EEC_URL',     plugin_dir_url( __FILE__ ) );

add_action( 'plugins_loaded', 'eec_check_dependencies', 20 );

function eec_check_dependencies() {
  $missing = [];

  if ( ! did_action( 'elementor/loaded' ) ) {
    $missing[] = 'Elementor Pro';
  }

  if ( ! class_exists( 'ACF' ) ) {
    $missing[] = 'Advanced Custom Fields Pro';
  }

  if ( ! empty( $missing ) ) {
    add_action( 'admin_notices', function() use ( $missing ) {
      printf(
        '<div class="notice notice-error"><p><strong>Elementor Events Calendar</strong> requires: %s.</p></div>',
        esc_html( implode( ', ', $missing ) )
      );
    } );
    return;
  }

  eec_init();
}

function eec_init() {
  require_once EEC_PATH . 'includes/class-eec-query.php';
  require_once EEC_PATH . 'includes/class-eec-renderer.php';
  require_once EEC_PATH . 'includes/class-eec-ajax.php';
  require_once EEC_PATH . 'widgets/class-eec-calendar-widget.php';
  require_once EEC_PATH . 'widgets/class-eec-card-widget.php';

  add_action( 'elementor/widgets/register', 'eec_register_widgets' );
  add_action( 'wp_enqueue_scripts',         'eec_enqueue_assets' );
  add_action( 'wp',                         'eec_register_loop_query_hook' );

  EEC_Ajax::register();
}

function eec_register_widgets( $widgets_manager ) {
  $widgets_manager->register( new EEC_Calendar_Widget() );
  $widgets_manager->register( new EEC_Card_Widget() );
}

function eec_enqueue_assets() {
  wp_enqueue_style(
    'eec-calendar',
    EEC_URL . 'assets/css/eec-calendar.css',
    [],
    EEC_VERSION
  );

  wp_enqueue_script(
    'eec-calendar',
    EEC_URL . 'assets/js/eec-calendar.js',
    [],
    EEC_VERSION,
    true
  );

  wp_localize_script( 'eec-calendar', 'eecData', [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
  ] );
}

/**
 * Registers the Elementor Loop Widget query hook for the fixed ID "eec_event_loop".
 *
 * Reads the current page's Elementor document data to find the Calendar Widget's
 * CPT slug and start date field, then registers the query modification with those
 * values. Falls back to safe defaults when no Calendar Widget is found.
 *
 * Called on the `wp` action so it fires before Elementor processes loop queries.
 */
function eec_register_loop_query_hook() {
  $post_id = get_queried_object_id();
  if ( ! $post_id ) {
    return;
  }

  $raw = get_post_meta( $post_id, '_elementor_data', true );
  if ( ! $raw ) {
    return;
  }

  $elements = json_decode( $raw, true );
  if ( ! is_array( $elements ) ) {
    return;
  }

  $config = eec_find_calendar_config_in_elements( $elements );

  // Use safe defaults if no Calendar Widget exists on this page.
  if ( ! $config ) {
    $config = [
      'cpt'              => 'post',
      'start_date_field' => 'event_start_date',
    ];
  }

  add_action( 'elementor/query/eec_event_loop', function( $query ) use ( $config ) {
    eec_apply_loop_query( $query, $config );
  } );
}

/**
 * Recursively walks the Elementor element tree to find the first eec-calendar widget.
 *
 * @param array $elements Decoded _elementor_data array.
 * @return array|null  ['cpt' => string, 'start_date_field' => string] or null.
 */
function eec_find_calendar_config_in_elements( array $elements ) {
  foreach ( $elements as $element ) {
    if (
      isset( $element['widgetType'] ) &&
      $element['widgetType'] === 'eec-calendar' &&
      isset( $element['settings'] )
    ) {
      return [
        'cpt'              => sanitize_key( $element['settings']['eec_cpt_slug']         ?? 'post' ),
        'start_date_field' => sanitize_key( $element['settings']['eec_start_date_field'] ?? 'event_start_date' ),
      ];
    }

    if ( ! empty( $element['elements'] ) ) {
      $found = eec_find_calendar_config_in_elements( $element['elements'] );
      if ( $found ) {
        return $found;
      }
    }
  }

  return null;
}

/**
 * Modifies an Elementor Loop Widget query to filter by CPT and cal_month param.
 *
 * @param WP_Query $query  The loop query object passed by Elementor.
 * @param array    $config ['cpt' => string, 'start_date_field' => string]
 */
function eec_apply_loop_query( $query, array $config ) {
  $date_field = $config['start_date_field'];

  $query->set( 'post_type', $config['cpt'] );
  $query->set( 'meta_key',  $date_field );
  $query->set( 'orderby',   'meta_value' );
  $query->set( 'order',     'ASC' );

  $raw = isset( $_GET['cal_month'] )
    ? sanitize_text_field( wp_unslash( $_GET['cal_month'] ) )
    : '';

  if ( preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $raw ) ) {
    // A specific month is selected — show only events starting in that month.
    [ $year, $month ] = array_map( 'intval', explode( '-', $raw ) );
    $days        = (int) date( 't', mktime( 0, 0, 0, $month, 1, $year ) );
    $month_start = sprintf( '%04d%02d01',   $year, $month );
    $month_end   = sprintf( '%04d%02d%02d', $year, $month, $days );

    $query->set( 'meta_query', [
      [
        'key'     => $date_field,
        'value'   => [ $month_start, $month_end ],
        'compare' => 'BETWEEN',
        'type'    => 'NUMERIC',
      ],
    ] );
  } else {
    // Default: all upcoming events.
    $query->set( 'meta_query', [
      [
        'key'     => $date_field,
        'value'   => current_time( 'Ymd' ),
        'compare' => '>=',
        'type'    => 'NUMERIC',
      ],
    ] );
  }
}
