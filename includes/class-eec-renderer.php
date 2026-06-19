<?php
/**
 * EEC_Renderer — builds the calendar HTML string from a $config array.
 * Called by EEC_Calendar_Widget::render() and EEC_Ajax::handle().
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EEC_Renderer {

  /**
   * Renders the full calendar HTML and returns it as a string.
   *
   * @param array $config {
   *   @type string   $cpt              Post type slug.
   *   @type string   $start_date_field ACF field name, stores Ymd.
   *   @type string   $end_date_field   ACF field name, stores Ymd.
   *   @type string   $start_time_field ACF field name, or empty string.
   *   @type string   $end_time_field   ACF field name, or empty string.
   *   @type string   $status_field     ACF field name for status badge, or empty string.
   *   @type array    $popup_fields     Array of ['label','field','type'] rows.
   *   @type string   $list_id          CSS ID of Loop Widget container, or empty.
   * }
   * @return string HTML.
   */
  public static function render( array $config ) : string {

    // --- 1. Determine which month to display ---
    // Read ?cal_month=YYYY-MM from the URL. Falls back to current site month.

    $raw = isset( $_GET['cal_month'] ) ? sanitize_text_field( wp_unslash( $_GET['cal_month'] ) ) : '';

    if ( preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $raw ) ) {
      [ $year, $month ] = array_map( 'intval', explode( '-', $raw ) );
    } else {
      $year  = (int) current_time( 'Y' );
      $month = (int) current_time( 'm' );
    }

    // --- 2. Query events that overlap this month ---

    $days_in_month = (int) date( 't', mktime( 0, 0, 0, $month, 1, $year ) );
    $month_start   = sprintf( '%04d%02d01',   $year, $month );
    $month_end     = sprintf( '%04d%02d%02d', $year, $month, $days_in_month );

    $events = EEC_Query::get_events_for_month(
      $config['cpt'],
      $config['start_date_field'],
      $config['end_date_field'],
      $month_start,
      $month_end
    );

    $notice = '';

    // --- 3. Auto-advance to next upcoming month if no events ---

    if ( empty( $events ) ) {
      $today    = current_time( 'Ymd' );
      $upcoming = EEC_Query::get_next_event_after( $config['cpt'], $config['start_date_field'], $today );

      if ( $upcoming ) {
        $first_start   = get_field( $config['start_date_field'], $upcoming->ID, false );
        $year          = (int) substr( $first_start, 0, 4 );
        $month         = (int) substr( $first_start, 4, 2 );
        $days_in_month = (int) date( 't', mktime( 0, 0, 0, $month, 1, $year ) );
        $month_start   = sprintf( '%04d%02d01',   $year, $month );
        $month_end     = sprintf( '%04d%02d%02d', $year, $month, $days_in_month );
        $events        = EEC_Query::get_events_for_month(
          $config['cpt'],
          $config['start_date_field'],
          $config['end_date_field'],
          $month_start,
          $month_end
        );
        $notice = 'No events this month. Showing next upcoming events.';
      } else {
        $notice = 'No upcoming events scheduled.';
      }
    }

    // --- 4. Build day-keyed event map: Ymd => [ event, ... ] ---
    // Field values collected once per event to avoid redundant get_field() calls
    // on multi-day events that appear across multiple day cells.

    $events_by_day = [];

    foreach ( $events as $post ) {
      $start = get_field( $config['start_date_field'], $post->ID, false );
      $end   = get_field( $config['end_date_field'],   $post->ID, false );

      if ( ! $start ) {
        continue;
      }

      $end = $end ?: $start;

      $ev_base = [
        'id'         => $post->ID,
        'title'      => get_the_title( $post->ID ),
        'url'        => get_permalink( $post->ID ),
        'start_time' => $config['start_time_field'] ? get_field( $config['start_time_field'], $post->ID ) : '',
        'end_time'   => $config['end_time_field']   ? get_field( $config['end_time_field'],   $post->ID ) : '',
        'status'     => $config['status_field']     ? ( get_field( $config['status_field'],   $post->ID ) ?: '' ) : '',
        'start_raw'  => $start,
        'end_raw'    => $end,
      ];

      // Collect configurable popup field values once per event.
      $ev_base['popup_values'] = [];
      foreach ( $config['popup_fields'] as $pf ) {
        $ev_base['popup_values'][] = [
          'label' => $pf['label'],
          'value' => get_field( $pf['field'], $post->ID ) ?: '',
          'type'  => $pf['type'],
        ];
      }

      // Walk day-by-day through the event's date range, clamped to the displayed month.
      $from   = max( $start, $month_start );
      $to     = min( $end,   $month_end );
      $cursor = DateTime::createFromFormat( 'Ymd', $from );
      $finish = DateTime::createFromFormat( 'Ymd', $to );

      if ( ! $cursor || ! $finish ) {
        continue;
      }

      while ( $cursor <= $finish ) {
        $key = $cursor->format( 'Ymd' );

        $events_by_day[ $key ][] = array_merge( $ev_base, [
          'is_start' => ( $key === $start ),
          'is_end'   => ( $key === $end ),
        ] );

        $cursor->modify( '+1 day' );
      }
    }

    // --- 5. Build navigation metadata ---

    // remove_query_arg() with no URL defaults to the current page URL.
    $base_url = remove_query_arg( 'cal_month' );

    $prev_y = ( $month === 1  ) ? $year - 1 : $year;
    $prev_m = ( $month === 1  ) ? 12 : $month - 1;
    $next_y = ( $month === 12 ) ? $year + 1 : $year;
    $next_m = ( $month === 12 ) ? 1  : $month + 1;

    $month_name   = date_i18n( 'F Y', mktime( 0, 0, 0, $month, 1, $year ) );
    $today_ymd    = current_time( 'Ymd' );
    $first_dow    = (int) date( 'w', mktime( 0, 0, 0, $month, 1, $year ) );
    $day_names    = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
    $event_months = EEC_Query::get_months_with_events(
      $config['cpt'],
      $config['start_date_field'],
      $config['end_date_field']
    );

    $data_popup_fields = wp_json_encode(
      array_map( function( $pf ) {
        return [ 'label' => $pf['label'], 'field' => $pf['field'], 'type' => $pf['type'] ];
      }, $config['popup_fields'] )
    );

    // --- 6. Render ---

    ob_start();
    ?>
    <div class="eec-cal"
         data-cpt="<?php echo esc_attr( $config['cpt'] ); ?>"
         data-start-date-field="<?php echo esc_attr( $config['start_date_field'] ); ?>"
         data-end-date-field="<?php echo esc_attr( $config['end_date_field'] ); ?>"
         data-start-time-field="<?php echo esc_attr( $config['start_time_field'] ); ?>"
         data-end-time-field="<?php echo esc_attr( $config['end_time_field'] ); ?>"
         data-status-field="<?php echo esc_attr( $config['status_field'] ); ?>"
         data-popup-fields="<?php echo esc_attr( $data_popup_fields ); ?>"
         data-list-id="<?php echo esc_attr( $config['list_id'] ); ?>">

      <?php if ( $notice ) : ?>
        <p class="eec-cal__notice"><?php echo esc_html( $notice ); ?></p>
      <?php endif; ?>

      <div class="eec-cal__header">
        <button class="eec-cal__nav-prev" type="button"
                data-year="<?php echo esc_attr( $prev_y ); ?>"
                data-month="<?php echo esc_attr( $prev_m ); ?>"
                aria-label="<?php esc_attr_e( 'Previous month', 'eec' ); ?>">&#8249;</button>
        <div class="eec-cal__picker"
             data-base-url="<?php echo esc_attr( $base_url ); ?>"
             data-year="<?php echo esc_attr( $year ); ?>"
             data-month="<?php echo esc_attr( $month ); ?>"
             data-event-months="<?php echo esc_attr( wp_json_encode( $event_months ) ); ?>">
          <button class="eec-cal__picker-toggle" type="button" aria-expanded="false" aria-haspopup="true">
            <?php echo esc_html( $month_name ); ?> <span class="eec-cal__picker-caret" aria-hidden="true">&#9660;</span>
          </button>
          <div class="eec-cal__picker-panel" aria-hidden="true" hidden>
            <div class="eec-cal__picker-year-nav">
              <button class="eec-cal__picker-prev-year" type="button" aria-label="<?php esc_attr_e( 'Previous year', 'eec' ); ?>">&#8249;</button>
              <span class="eec-cal__picker-year-label"></span>
              <button class="eec-cal__picker-next-year" type="button" aria-label="<?php esc_attr_e( 'Next year', 'eec' ); ?>">&#8250;</button>
            </div>
            <div class="eec-cal__picker-months-grid"></div>
          </div>
        </div>
        <button class="eec-cal__nav-next" type="button"
                data-year="<?php echo esc_attr( $next_y ); ?>"
                data-month="<?php echo esc_attr( $next_m ); ?>"
                aria-label="<?php esc_attr_e( 'Next month', 'eec' ); ?>">&#8250;</button>
      </div>

      <div class="eec-cal__grid" role="grid" aria-label="<?php echo esc_attr( $month_name ); ?>">

        <?php foreach ( $day_names as $name ) : ?>
          <div class="eec-cal__day-name" role="columnheader"><?php echo esc_html( $name ); ?></div>
        <?php endforeach; ?>

        <?php
        // Leading empty cells — show prev-month trailing day numbers.
        $prev_month_year = ( $month === 1 ) ? $year - 1 : $year;
        $prev_month_num  = ( $month === 1 ) ? 12 : $month - 1;
        $prev_month_days = (int) date( 't', mktime( 0, 0, 0, $prev_month_num, 1, $prev_month_year ) );

        for ( $i = 0; $i < $first_dow; $i++ ) :
          $prev_day = $prev_month_days - $first_dow + $i + 1;
        ?>
          <div class="eec-cal__cell eec-cal__cell--empty" role="gridcell">
            <span class="eec-cal__day-number"><?php echo esc_html( $prev_day ); ?></span>
          </div>
        <?php endfor; ?>

        <?php for ( $d = 1; $d <= $days_in_month; $d++ ) :
          $day_ymd    = sprintf( '%04d%02d%02d', $year, $month, $d );
          $day_events = $events_by_day[ $day_ymd ] ?? [];
          $has_events = ! empty( $day_events );
          $is_today   = ( $day_ymd === $today_ymd );

          $classes = [ 'eec-cal__cell' ];
          if ( $has_events ) { $classes[] = 'eec-cal__cell--has-events'; }
          if ( $is_today )   { $classes[] = 'eec-cal__cell--today'; }
        ?>
          <div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" role="gridcell">

            <span class="eec-cal__day-number"><?php echo esc_html( $d ); ?></span>

            <?php if ( $has_events ) : ?>
              <ul class="eec-cal__events">
                <?php foreach ( $day_events as $ev ) :

                  // Determine span modifier for multi-day event styling.
                  if ( $ev['is_start'] && $ev['is_end'] ) {
                    $span_mod = 'eec-cal__event--single';
                  } elseif ( $ev['is_start'] ) {
                    $span_mod = 'eec-cal__event--start';
                  } elseif ( $ev['is_end'] ) {
                    $span_mod = 'eec-cal__event--end';
                  } else {
                    $span_mod = 'eec-cal__event--middle';
                  }

                  $s_dt  = DateTime::createFromFormat( 'Ymd', $ev['start_raw'] );
                  $e_dt  = DateTime::createFromFormat( 'Ymd', $ev['end_raw'] );
                  $thumb = get_the_post_thumbnail_url( $ev['id'], 'medium' );

                  if ( $s_dt && $e_dt ) {
                    if ( $ev['start_raw'] === $ev['end_raw'] ) {
                      $date_label = $s_dt->format( 'F j, Y' );
                    } elseif ( $s_dt->format( 'Y-m' ) === $e_dt->format( 'Y-m' ) ) {
                      $date_label = $s_dt->format( 'F j' ) . '–' . $e_dt->format( 'j, Y' );
                    } else {
                      $date_label = $s_dt->format( 'F j' ) . '–' . $e_dt->format( 'M j, Y' );
                    }
                  } else {
                    $date_label = '';
                  }
                ?>
                  <li class="eec-cal__event <?php echo esc_attr( $span_mod ); ?>">
                    <a class="eec-cal__event-link"
                       href="<?php echo esc_url( $ev['url'] ); ?>"
                       data-post-id="<?php echo esc_attr( $ev['id'] ); ?>">
                      <?php if ( $ev['start_time'] ) : ?>
                        <span class="eec-cal__event-time">
                          <?php echo esc_html( $ev['start_time'] ); ?><?php if ( $ev['end_time'] ) : ?> – <?php echo esc_html( $ev['end_time'] ); ?><?php endif; ?>
                        </span>
                      <?php endif; ?>
                      <span class="eec-cal__event-title"><?php echo esc_html( $ev['title'] ); ?></span>
                    </a>
                    <?php if ( $ev['status'] ) : ?>
                      <span class="eec-cal__status eec-cal__status--<?php echo esc_attr( sanitize_title( $ev['status'] ) ); ?>">
                        <?php echo esc_html( $ev['status'] ); ?>
                      </span>
                    <?php endif; ?>
                    <?php if ( $s_dt && $e_dt ) : ?>
                    <a class="eec-cal__popup" href="<?php echo esc_url( $ev['url'] ); ?>" aria-hidden="true" tabindex="-1">
                      <?php if ( $thumb ) : ?>
                        <div class="eec-cal__popup-image" style="background-image:url('<?php echo esc_url( $thumb ); ?>')"></div>
                      <?php endif; ?>
                      <div class="eec-cal__popup-body">
                        <p class="eec-cal__popup-title"><?php echo esc_html( $ev['title'] ); ?></p>
                        <p class="eec-cal__popup-date"><?php echo esc_html( $date_label ); ?></p>
                        <?php if ( $ev['start_time'] ) : ?>
                          <p class="eec-cal__popup-time">
                            <?php echo esc_html( $ev['start_time'] ); ?><?php if ( $ev['end_time'] ) : ?> – <?php echo esc_html( $ev['end_time'] ); ?><?php endif; ?>
                          </p>
                        <?php endif; ?>
                        <?php foreach ( $ev['popup_values'] as $pv ) :
                          if ( ! $pv['value'] ) { continue; }
                          if ( $pv['type'] === 'text' ) : ?>
                            <p class="eec-cal__popup-field">
                              <span class="eec-cal__popup-label"><?php echo esc_html( $pv['label'] ); ?></span> <?php echo esc_html( $pv['value'] ); ?>
                            </p>
                          <?php elseif ( $pv['type'] === 'badge' ) : ?>
                            <span class="eec-cal__status eec-cal__status--<?php echo esc_attr( sanitize_title( $pv['value'] ) ); ?>">
                              <?php echo esc_html( $pv['value'] ); ?>
                            </span>
                          <?php elseif ( $pv['type'] === 'link' ) : ?>
                            <a class="eec-cal__popup-link" href="<?php echo esc_url( $pv['value'] ); ?>" target="_blank" rel="noopener">
                              <?php echo esc_html( $pv['label'] ); ?>
                            </a>
                          <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ( $ev['status'] ) : ?>
                          <span class="eec-cal__status eec-cal__status--<?php echo esc_attr( sanitize_title( $ev['status'] ) ); ?>">
                            <?php echo esc_html( $ev['status'] ); ?>
                          </span>
                        <?php endif; ?>
                      </div>
                    </a>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

          </div>
        <?php endfor; ?>

        <?php
        // Trailing empty cells to complete the last grid row.
        $trailing = ( 7 - ( ( $first_dow + $days_in_month ) % 7 ) ) % 7;
        for ( $i = 0; $i < $trailing; $i++ ) : ?>
          <div class="eec-cal__cell eec-cal__cell--empty" role="gridcell"></div>
        <?php endfor; ?>

      </div>
    </div>
    <?php
    return ob_get_clean();
  }
}
