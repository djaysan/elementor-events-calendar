<?php
/**
 * EEC_Query — WP_Query helpers.
 * All methods accept CPT slug and ACF field names as parameters.
 * ACF date_picker fields must store values as Ymd integers (e.g. 20260720).
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EEC_Query {

  /**
   * Returns all published posts of $cpt whose date range overlaps the given month.
   *
   * SQL fetches posts with start_date <= month_end, then PHP filters out those
   * whose end_date < month_start. This handles multi-month events correctly
   * while keeping the WP_Query meta_query readable.
   *
   * @param string $cpt         Post type slug.
   * @param string $start_field ACF field name storing start date as Ymd.
   * @param string $end_field   ACF field name storing end date as Ymd.
   * @param string $month_start e.g. '20260601'
   * @param string $month_end   e.g. '20260630'
   * @return WP_Post[]
   */
  public static function get_events_for_month(
    string $cpt,
    string $start_field,
    string $end_field,
    string $month_start,
    string $month_end
  ) : array {
    $query = new WP_Query( [
      'post_type'      => $cpt,
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'orderby'        => 'meta_value',
      'meta_key'       => $start_field,
      'order'          => 'ASC',
      'meta_query'     => [
        [
          'key'     => $start_field,
          'value'   => $month_end,
          'compare' => '<=',
          'type'    => 'NUMERIC',
        ],
      ],
    ] );

    if ( ! $query->have_posts() ) {
      return [];
    }

    $events = [];

    foreach ( $query->posts as $post ) {
      $start = get_field( $start_field, $post->ID, false );
      $end   = get_field( $end_field,   $post->ID, false ) ?: $start;

      // Discard events that ended before this month.
      if ( ! $start || $end < $month_start ) {
        continue;
      }

      $events[] = $post;
    }

    return $events;
  }

  /**
   * Returns the soonest published post of $cpt with start_date >= $from_date.
   * Returns null when no upcoming events exist.
   *
   * @param string $cpt         Post type slug.
   * @param string $start_field ACF field name storing start date as Ymd.
   * @param string $from_date   e.g. '20260519'
   * @return WP_Post|null
   */
  public static function get_next_event_after(
    string $cpt,
    string $start_field,
    string $from_date
  ) : ?WP_Post {
    $query = new WP_Query( [
      'post_type'      => $cpt,
      'post_status'    => 'publish',
      'posts_per_page' => 1,
      'orderby'        => 'meta_value',
      'meta_key'       => $start_field,
      'order'          => 'ASC',
      'meta_query'     => [
        [
          'key'     => $start_field,
          'value'   => $from_date,
          'compare' => '>=',
          'type'    => 'NUMERIC',
        ],
      ],
    ] );

    return $query->have_posts() ? $query->posts[0] : null;
  }

  /**
   * Returns an array of "YYYY-N" strings for every month that has at least
   * one published event. Used to render dots in the month picker panel.
   *
   * @param string $cpt         Post type slug.
   * @param string $start_field ACF field name storing start date as Ymd.
   * @param string $end_field   ACF field name storing end date as Ymd.
   * @return string[]  e.g. ['2026-6', '2026-7', '2026-8']
   */
  public static function get_months_with_events(
    string $cpt,
    string $start_field,
    string $end_field
  ) : array {
    $query = new WP_Query( [
      'post_type'      => $cpt,
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'fields'         => 'ids',
    ] );

    $months = [];

    foreach ( $query->posts as $id ) {
      $start = get_field( $start_field, $id, false );
      $end   = get_field( $end_field,   $id, false ) ?: $start;

      if ( ! $start ) {
        continue;
      }

      $cursor = DateTime::createFromFormat( 'Ymd', $start );
      $finish = DateTime::createFromFormat( 'Ymd', $end );

      if ( ! $cursor || ! $finish ) {
        continue;
      }

      $cursor->modify( 'first day of this month' );
      $finish->modify( 'first day of this month' );

      while ( $cursor <= $finish ) {
        $months[ $cursor->format( 'Y-n' ) ] = true;
        $cursor->modify( '+1 month' );
      }
    }

    return array_keys( $months );
  }
}
