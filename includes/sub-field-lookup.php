<?php
/**
 * Let ACF find our sub-fields by key.
 *
 * SC Repeater / SC Flexible keep their sub-fields inside the parent field's
 * settings (`sub_fields`), not as separate `acf-field` posts as ACF Pro does.
 * ACF's own AJAX handlers look a field up with `acf_get_field( $field_key )`,
 * so for a sub-field they find nothing — e.g. a post_object sub-field's
 * search box stays empty. Before those handlers run, find the sub-field in
 * the field groups and put it in ACF's field store, where acf_get_field()
 * looks first.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search a list of fields (and everything below them) for a key.
 *
 * @param array  $fields Field arrays.
 * @param string $key    Field key to find.
 *
 * @return array|false
 */
function sc_acf_extra_find_sub_field( $fields, $key ) {
	foreach ( (array) $fields as $field ) {
		if ( ! is_array( $field ) ) {
			continue;
		}
		if ( ( $field['key'] ?? '' ) === $key ) {
			return $field;
		}
		$children = $field['sub_fields'] ?? array();
		foreach ( (array) ( $field['layouts'] ?? array() ) as $layout ) {
			$children = array_merge( (array) $children, (array) ( $layout['sub_fields'] ?? array() ) );
		}
		if ( $children ) {
			$found = sc_acf_extra_find_sub_field( $children, $key );
			if ( $found ) {
				return $found;
			}
		}
	}
	return false;
}

/**
 * Register a sub-field held inside an SC field in ACF's store.
 *
 * @param string $key Field key.
 */
function sc_acf_extra_register_sub_field( $key ) {
	if ( ! is_string( $key ) || '' === $key || ! function_exists( 'acf_get_store' ) ) {
		return;
	}
	$store = acf_get_store( 'fields' );
	if ( $store->has( $key ) || acf_is_local_field( $key ) || acf_get_field_post( $key ) ) {
		return; // ACF can find it on its own.
	}
	foreach ( acf_get_field_groups() as $group ) {
		$found = sc_acf_extra_find_sub_field( acf_get_fields( $group ), $key );
		if ( $found ) {
			$found           = acf_validate_field( $found );
			$found['prefix'] = 'acf';
			$store->set( $found['key'], $found );
			return;
		}
	}
}

foreach ( array( 'post_object', 'select' ) as $sc_acf_extra_type ) {
	// Priority 1: before ACF's own handler (priority 10).
	add_action( "wp_ajax_acf/fields/{$sc_acf_extra_type}/query", static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ACF verifies the nonce in its own handler.
		sc_acf_extra_register_sub_field( isset( $_POST['field_key'] ) ? sanitize_text_field( wp_unslash( $_POST['field_key'] ) ) : '' );
	}, 1 );
}
unset( $sc_acf_extra_type );
