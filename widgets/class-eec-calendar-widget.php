<?php
/**
 * EEC_Calendar_Widget — Elementor widget that renders the events calendar.
 * All CPT slug, ACF field names, and styling are configured in the widget panel.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EEC_Calendar_Widget extends \Elementor\Widget_Base {

  public function get_name() : string {
    return 'eec-calendar';
  }

  public function get_title() : string {
    return esc_html__( 'Events Calendar', 'eec' );
  }

  public function get_icon() : string {
    return 'eicon-calendar';
  }

  public function get_categories() : array {
    return [ 'general' ];
  }

  public function get_style_depends() : array {
    return [ 'eec-calendar' ];
  }

  public function get_script_depends() : array {
    return [ 'eec-calendar' ];
  }

  protected function register_controls() : void {

    // ----------------------------------------------------------------
    // Content tab — Data Source
    // ----------------------------------------------------------------

    $this->start_controls_section( 'section_data', [
      'label' => esc_html__( 'Data Source', 'eec' ),
      'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ] );

    $this->add_control( 'eec_cpt_slug', [
      'label'       => esc_html__( 'Post Type Slug', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => 'post',
      'placeholder' => esc_html__( 'e.g. afa_event', 'eec' ),
      'description' => esc_html__( 'The custom post type slug to query for events.', 'eec' ),
    ] );

    $this->add_control( 'eec_start_date_field', [
      'label'       => esc_html__( 'Start Date Field', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => 'event_start_date',
      'description' => esc_html__( 'ACF date_picker field name. Must store dates as Ymd (e.g. 20260720).', 'eec' ),
    ] );

    $this->add_control( 'eec_end_date_field', [
      'label'       => esc_html__( 'End Date Field', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => 'event_end_date',
      'description' => esc_html__( 'ACF date_picker field name. Set identical to Start Date Field for single-day-only events.', 'eec' ),
    ] );

    $this->add_control( 'eec_start_time_field', [
      'label'       => esc_html__( 'Start Time Field', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => 'event_start_time',
      'description' => esc_html__( 'ACF time_picker or free text field. Leave empty to hide times.', 'eec' ),
    ] );

    $this->add_control( 'eec_end_time_field', [
      'label'       => esc_html__( 'End Time Field', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => 'event_end_time',
      'description' => esc_html__( 'ACF time_picker or free text field. Leave empty to hide end time.', 'eec' ),
    ] );

    $this->add_control( 'eec_status_field', [
      'label'       => esc_html__( 'Status Field Name', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => '',
      'placeholder' => esc_html__( 'e.g. event_status', 'eec' ),
      'description' => esc_html__( 'Optional. When set, the field value is rendered as a status badge in calendar cells and popups.', 'eec' ),
    ] );

    $this->add_control( 'eec_list_id', [
      'label'       => esc_html__( 'Loop Container ID', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'default'     => '',
      'placeholder' => esc_html__( 'e.g. eec-event-list', 'eec' ),
      'description' => esc_html__( 'CSS ID of your Elementor Loop Widget container. When set, the calendar syncs the event list when the month changes.', 'eec' ),
    ] );

    $this->end_controls_section();

    // ----------------------------------------------------------------
    // Content tab — Popup Fields
    // ----------------------------------------------------------------

    $this->start_controls_section( 'section_popup', [
      'label' => esc_html__( 'Popup Fields', 'eec' ),
      'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
    ] );

    $repeater = new \Elementor\Repeater();

    $repeater->add_control( 'label', [
      'label'       => esc_html__( 'Label', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'placeholder' => esc_html__( 'e.g. Venue', 'eec' ),
    ] );

    $repeater->add_control( 'field', [
      'label'       => esc_html__( 'ACF Field Name', 'eec' ),
      'type'        => \Elementor\Controls_Manager::TEXT,
      'placeholder' => esc_html__( 'e.g. event_venue_name', 'eec' ),
    ] );

    $repeater->add_control( 'type', [
      'label'   => esc_html__( 'Display Type', 'eec' ),
      'type'    => \Elementor\Controls_Manager::SELECT,
      'default' => 'text',
      'options' => [
        'text'  => esc_html__( 'Text', 'eec' ),
        'badge' => esc_html__( 'Badge', 'eec' ),
        'link'  => esc_html__( 'Link (field value is URL)', 'eec' ),
      ],
    ] );

    $this->add_control( 'eec_popup_fields', [
      'label'       => esc_html__( 'Fields', 'eec' ),
      'type'        => \Elementor\Controls_Manager::REPEATER,
      'fields'      => $repeater->get_controls(),
      'default'     => [],
      'title_field' => '{{{ label }}}',
    ] );

    $this->end_controls_section();

    // ----------------------------------------------------------------
    // Style tab — Colors
    // ----------------------------------------------------------------

    $this->start_controls_section( 'section_style_colors', [
      'label' => esc_html__( 'Colors', 'eec' ),
      'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
    ] );

    $this->add_control( 'eec_primary_color', [
      'label'     => esc_html__( 'Primary Color', 'eec' ),
      'type'      => \Elementor\Controls_Manager::COLOR,
      'default'   => '#4054b2',
      'selectors' => [
        '{{WRAPPER}} .eec-cal__picker-toggle'                                        => 'color: {{VALUE}}; border-bottom-color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__event-title'                                          => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__cell--has-events .eec-cal__day-number'                => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__cell--today .eec-cal__day-number'                     => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__popup-title'                                          => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__popup-date'                                           => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__notice'                                               => 'color: {{VALUE}}; border-left-color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__cell--has-events::after'                              => 'background: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__picker-month-dot'                                     => 'background: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__picker-month--active'                                 => 'background: {{VALUE}} !important;',
        '{{WRAPPER}} .eec-cal__picker-prev-year, {{WRAPPER}} .eec-cal__picker-next-year' => 'color: {{VALUE}} !important;',
      ],
    ] );

    $this->add_control( 'eec_text_color', [
      'label'     => esc_html__( 'Popup Text Color', 'eec' ),
      'type'      => \Elementor\Controls_Manager::COLOR,
      'default'   => '#333333',
      'selectors' => [
        '{{WRAPPER}} .eec-cal__popup-field'  => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__popup-label'  => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__popup-time'   => 'color: {{VALUE}};',
        '{{WRAPPER}} .eec-cal__popup-link'   => 'color: {{VALUE}};',
      ],
    ] );

    $this->add_control( 'eec_bg_color', [
      'label'     => esc_html__( 'Cell Background', 'eec' ),
      'type'      => \Elementor\Controls_Manager::COLOR,
      'default'   => '#ffffff',
      'selectors' => [
        '{{WRAPPER}} .eec-cal__cell' => 'background: {{VALUE}};',
      ],
    ] );

    $this->add_control( 'eec_today_color', [
      'label'     => esc_html__( 'Today Cell Color', 'eec' ),
      'type'      => \Elementor\Controls_Manager::COLOR,
      'default'   => '#f0f2fb',
      'selectors' => [
        '{{WRAPPER}} .eec-cal__cell--today' => 'background: {{VALUE}};',
      ],
    ] );

    $this->end_controls_section();

    // ----------------------------------------------------------------
    // Style tab — Sizes
    // ----------------------------------------------------------------

    $this->start_controls_section( 'section_style_sizes', [
      'label' => esc_html__( 'Sizes', 'eec' ),
      'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
    ] );

    $this->add_control( 'eec_popup_width', [
      'label'      => esc_html__( 'Popup Width', 'eec' ),
      'type'       => \Elementor\Controls_Manager::SLIDER,
      'size_units' => [ 'px' ],
      'range'      => [ 'px' => [ 'min' => 160, 'max' => 480, 'step' => 4 ] ],
      'default'    => [ 'unit' => 'px', 'size' => 260 ],
      'selectors'  => [
        '{{WRAPPER}} .eec-cal__popup' => 'width: {{SIZE}}{{UNIT}};',
      ],
    ] );

    $this->add_control( 'eec_title_font_size', [
      'label'      => esc_html__( 'Event Title Font Size', 'eec' ),
      'type'       => \Elementor\Controls_Manager::SLIDER,
      'size_units' => [ 'px' ],
      'range'      => [ 'px' => [ 'min' => 8, 'max' => 20, 'step' => 1 ] ],
      'default'    => [ 'unit' => 'px', 'size' => 11 ],
      'selectors'  => [
        '{{WRAPPER}} .eec-cal__event-title' => 'font-size: {{SIZE}}{{UNIT}};',
      ],
    ] );

    $this->add_control( 'eec_day_number_font_size', [
      'label'      => esc_html__( 'Day Number Font Size', 'eec' ),
      'type'       => \Elementor\Controls_Manager::SLIDER,
      'size_units' => [ 'px' ],
      'range'      => [ 'px' => [ 'min' => 8, 'max' => 20, 'step' => 1 ] ],
      'default'    => [ 'unit' => 'px', 'size' => 12 ],
      'selectors'  => [
        '{{WRAPPER}} .eec-cal__day-number' => 'font-size: {{SIZE}}{{UNIT}};',
      ],
    ] );

    $this->end_controls_section();
  }

  protected function render() : void {
    $s = $this->get_settings_for_display();

    $popup_fields = [];
    if ( ! empty( $s['eec_popup_fields'] ) ) {
      foreach ( $s['eec_popup_fields'] as $row ) {
        if ( empty( $row['field'] ) ) { continue; }
        $type = $row['type'] ?? 'text';
        if ( ! in_array( $type, [ 'text', 'badge', 'link' ], true ) ) {
          $type = 'text';
        }
        $popup_fields[] = [
          'label' => sanitize_text_field( $row['label'] ?? '' ),
          'field' => sanitize_key( $row['field'] ),
          'type'  => $type,
        ];
      }
    }

    $config = [
      'cpt'              => sanitize_key( $s['eec_cpt_slug']         ?? 'post' ),
      'start_date_field' => sanitize_key( $s['eec_start_date_field'] ?? 'event_start_date' ),
      'end_date_field'   => sanitize_key( $s['eec_end_date_field']   ?? 'event_end_date' ),
      'start_time_field' => sanitize_key( $s['eec_start_time_field'] ?? '' ),
      'end_time_field'   => sanitize_key( $s['eec_end_time_field']   ?? '' ),
      'status_field'     => sanitize_key( $s['eec_status_field']     ?? '' ),
      'list_id'          => sanitize_html_class( $s['eec_list_id']   ?? '' ),
      'popup_fields'     => $popup_fields,
    ];

    echo EEC_Renderer::render( $config ); // phpcs:ignore WordPress.Security.EscapeOutput -- Renderer escapes all output internally.
  }
}
