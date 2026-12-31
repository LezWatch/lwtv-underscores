<?php
/**
 * Name: Edit Form Fields
 * Description: Adds a hidden Post ID field to the Suggest an Edit form, in code.
 *
 * The form's own fields live in the Gravity Forms database, so the field is
 * added at runtime instead: a hidden field whose default value is
 * {embed_post:ID}, filled in when the form renders on a show, character or
 * actor page. It is added on render, validation and submission (so the value
 * is saved with the entry) and on the admin entry screens (so it shows
 * there). It is never added in the form editor, so saving the form there
 * does not store it. If the form ever gets a real field with the same ID,
 * nothing is added.
 *
 * @package LWTV
 */

namespace LWTV\Plugins\Gravity_Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Edit_Form_Fields {

	/**
	 * Admin pages (GFForms::get_page()) that show entry values.
	 */
	const ADMIN_PAGES = array( 'entry_detail', 'entry_detail_edit', 'entry_list', 'results' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$form_id = Submission_Triage::config()['edit_form_id'];
		if ( $form_id <= 0 ) {
			return;
		}

		foreach ( array( 'gform_pre_render', 'gform_pre_validation', 'gform_pre_submission_filter' ) as $hook ) {
			add_filter( $hook . '_' . $form_id, array( $this, 'add_field' ) );
		}
		add_filter( 'gform_admin_pre_render_' . $form_id, array( $this, 'admin_add_field' ) );
	}

	/**
	 * Add the field on the admin entry screens only.
	 *
	 * @param mixed $form Form.
	 * @return mixed
	 */
	public function admin_add_field( $form ) {
		$page = class_exists( '\GFForms' ) ? \GFForms::get_page() : false;
		if ( ! in_array( $page, self::ADMIN_PAGES, true ) ) {
			return $form;
		}
		return $this->add_field( $form );
	}

	/**
	 * Add the hidden Post ID field when the form does not have one.
	 *
	 * @param mixed $form Form.
	 * @return mixed
	 */
	public function add_field( $form ) {
		if ( ! is_array( $form ) || ! isset( $form['fields'] ) || ! is_array( $form['fields'] ) || ! class_exists( '\GF_Fields' ) ) {
			return $form;
		}

		$field_id = Submission_Triage::config()['field_edit_post_id'];
		if ( $field_id <= 0 ) {
			return $form;
		}
		foreach ( $form['fields'] as $field ) {
			if ( (int) ( is_object( $field ) ? $field->id : ( $field['id'] ?? 0 ) ) === $field_id ) {
				return $form;
			}
		}

		$form['fields'][] = \GF_Fields::create(
			array(
				'type'         => 'hidden',
				'id'           => $field_id,
				'formId'       => (int) ( $form['id'] ?? 0 ),
				'label'        => 'Post ID',
				'adminLabel'   => 'lwtv_post_id',
				'defaultValue' => '{embed_post:ID}',
			)
		);

		return $form;
	}
}
