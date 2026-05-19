<?php
/**
 * EEC_Card_Widget — outputs an invisible anchor span inside the Loop card template.
 * The Calendar Widget JS uses id="eec-event-{post_id}" for mobile scroll-to-event.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EEC_Card_Widget extends \Elementor\Widget_Base {

  public function get_name() : string {
    return 'eec-event-card';
  }

  public function get_title() : string {
    return esc_html__( 'Event Anchor', 'eec' );
  }

  public function get_icon() : string {
    return 'eicon-anchor';
  }

  public function get_categories() : array {
    return [ 'general' ];
  }

  protected function register_controls() : void {
    // No controls — this widget has no configurable settings.
  }

  protected function render() : void {
    // Show a visible placeholder only inside the Elementor editor.
    if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
      echo '<div style="padding:8px;background:#f5f5f5;border:1px dashed #ccc;font-size:11px;color:#999;text-align:center;">Event Anchor — invisible on front end</div>';
      return;
    }

    $id = get_the_ID();
    if ( ! $id ) {
      return;
    }

    echo '<span id="' . esc_attr( 'eec-event-' . $id ) . '" class="eec-event-anchor" aria-hidden="true"></span>';
  }

  public function render_plain_content() : void {}
}
