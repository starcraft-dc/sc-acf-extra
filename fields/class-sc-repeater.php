<?php
/**
 * SC Repeater field type.
 *
 * Storage pattern is Pro-compatible:
 *   meta_key                    -> count of rows (integer)
 *   _meta_key                   -> field key reference
 *   meta_key_<i>_<subfield>     -> sub-field value
 *   _meta_key_<i>_<subfield>    -> sub-field key reference
 *
 * This means a site can later activate ACF Pro and keep all data without migration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'acf_field' ) ) {
	return;
}

class SC_ACF_Repeater extends acf_field {

	use SC_Sub_Fields_UI;

	/**
	 * Sub-field types that hold their own sub-fields. Their values are read and
	 * written through ACF's own value API so each type handles its own storage
	 * (`<repeater>_<i>_<sub>_<j>_<child>` / `<repeater>_<i>_<group>_<child>`,
	 * the same meta keys ACF Pro uses).
	 */
	const NESTABLE_TYPES = array( 'sc_repeater', 'group' );

	/**
	 * How many levels of sub-fields the settings UI lets you nest below the
	 * top-level list (top level = 0). Values themselves have no depth limit.
	 */
	const MAX_SETTINGS_DEPTH = 2;

	/**
	 * Repeater sub-fields may also be a nested SC Repeater or a Group.
	 *
	 * @param int $depth Nesting level of the list being rendered (0 = top level).
	 */
	protected function sc_get_supported_sub_field_types( $depth = 0 ) {
		$types = $this->sc_get_basic_sub_field_types();
		if ( $depth < self::MAX_SETTINGS_DEPTH ) {
			$types['sc_repeater'] = __( 'リピーター (入れ子)', 'sc-acf-extra' );
			$types['group']       = __( 'グループ', 'sc-acf-extra' );
		}
		return $types;
	}

	private static function is_nestable( $sub ) {
		return in_array( $sub['type'] ?? '', self::NESTABLE_TYPES, true );
	}

	/**
	 * Fill in ACF's field defaults (`_name`, `wrapper`, type defaults …) on a
	 * nestable sub-field and everything below it. Our sub-fields are stored as
	 * bare label/name/type/key rows, but ACF's Group field and a nested
	 * SC Repeater expect complete field arrays.
	 */
	private static function validate_deep( $sub ) {
		$children = $sub['sub_fields'] ?? array();
		$sub      = acf_validate_field( $sub );
		if ( is_array( $children ) && $children ) {
			$sub['sub_fields'] = array_map( array( __CLASS__, 'validate_deep' ), array_values( $children ) );
		}
		return $sub;
	}

	public function initialize() {
		$this->name     = 'sc_repeater';
		$this->label    = __( 'SC Repeater', 'sc-acf-extra' );
		$this->category = 'layout';
		$this->defaults = array(
			'sub_fields'    => array(),
			'min'           => 0,
			'max'           => 0,
			'layout'        => 'table',
			'button_label'  => __( '行を追加', 'sc-acf-extra' ),
		);
	}

	/**
	 * Field settings UI shown when creating/editing the field group.
	 *
	 * Adds:
	 *   - min / max row count
	 *   - Add-row button label
	 *   - sub-fields manager (label / name / type rows)
	 */
	public function render_field_settings( $field ) {
		acf_render_field_setting( $field, array(
			'label'        => __( '最小行数', 'sc-acf-extra' ),
			'name'         => 'min',
			'type'         => 'number',
			'instructions' => __( '0 で下限なし。', 'sc-acf-extra' ),
		) );
		acf_render_field_setting( $field, array(
			'label'        => __( '最大行数', 'sc-acf-extra' ),
			'name'         => 'max',
			'type'         => 'number',
			'instructions' => __( '0 で上限なし。', 'sc-acf-extra' ),
		) );
		acf_render_field_setting( $field, array(
			'label' => __( '行を追加するボタンのラベル', 'sc-acf-extra' ),
			'name'  => 'button_label',
			'type'  => 'text',
		) );
		acf_render_field_setting( $field, array(
			'label'        => __( 'レイアウト', 'sc-acf-extra' ),
			'name'         => 'layout',
			'type'         => 'select',
			'instructions' => __( '編集画面でのサブフィールドの並べ方。', 'sc-acf-extra' ),
			'choices'      => $this->sc_get_layout_choices(),
		) );

		$this->sc_render_sub_fields_block(
			$field['prefix'],
			$field['sub_fields'] ?? array(),
			$field['key'] ?? '',
			__( 'サブフィールド', 'sc-acf-extra' ),
			__( 'リピーターの各カラム（列）を定義します。Name は get_field() で使う配列キーになります。', 'sc-acf-extra' )
		);
	}

	/**
	 * Layout of the rows on edit screens: table (default), block or row.
	 *
	 * @param array $field Field config.
	 *
	 * @return string
	 */
	private static function get_layout( $field ) {
		$layout = $field['layout'] ?? 'table';
		return in_array( $layout, array( 'table', 'block', 'row' ), true ) ? $layout : 'table';
	}

	/**
	 * Complete the nestable sub-fields when the field is loaded.
	 *
	 * Inside a `have_rows()` loop ACF formats a sub-field straight from
	 * `$field['sub_fields']`, and its Group type reads `_name` on every child,
	 * so `get_sub_field( '<group>' )` needs complete field arrays here too.
	 */
	public function load_field( $field ) {
		if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
			foreach ( $field['sub_fields'] as $i => $sub ) {
				if ( is_array( $sub ) && self::is_nestable( $sub ) ) {
					$field['sub_fields'][ $i ] = self::validate_deep( $sub );
				}
			}
		}
		return $field;
	}

	/**
	 * Sanitise + auto-fill incoming field config on save.
	 */
	public function update_field( $field ) {
		$field['sub_fields'] = $this->sc_sanitize_sub_fields( $field['sub_fields'] ?? array(), $field['key'] ?? '' );
		return $field;
	}

	/**
	 * Render the field on edit screens.
	 */
	public function render_field( $field ) {
		$sub_fields = $field['sub_fields'];
		if ( empty( $sub_fields ) ) {
			echo '<p>' . esc_html__( 'サブフィールドが定義されていません。', 'sc-acf-extra' ) . '</p>';
			return;
		}

		$value = is_array( $field['value'] ) ? $field['value'] : array();
		$rows  = max( count( $value ), (int) $field['min'] );

		// $field['name'] is already the fully-nested input path assembled by
		// acf_prepare_field() (e.g. `acf[group_key][sc_repeater_key]` when nested
		// inside a Group), so it must be used as-is instead of hardcoding
		// `acf[<field_key>]`, which breaks the round-trip once nested.
		$input_prefix = $field['name'];
		$layout       = self::get_layout( $field );
		$is_table     = 'table' === $layout;

		$wrapper_attrs = array(
			'class'              => 'sc-repeater -' . $layout,
			'data-min'           => (int) $field['min'],
			'data-max'           => (int) $field['max'],
			'data-input-prefix'  => $input_prefix,
		);
		?>
		<div <?php echo acf_esc_attrs( $wrapper_attrs ); ?>>
			<input type="hidden" name="<?php echo esc_attr( $input_prefix ); ?>[acfcloneindex]" value="" />
			<table class="sc-repeater-table widefat">
				<?php if ( $is_table ) : ?>
				<thead>
					<tr>
						<th class="sc-repeater-handle"></th>
						<?php foreach ( $sub_fields as $sub ) : ?>
							<th><?php echo esc_html( $sub['label'] ); ?></th>
						<?php endforeach; ?>
						<th class="sc-repeater-remove"></th>
					</tr>
				</thead>
				<?php endif; ?>
				<tbody>
					<?php for ( $i = 0; $i < $rows; $i++ ) : ?>
						<?php $this->render_row( $field, $sub_fields, $i, $value[ $i ] ?? array() ); ?>
					<?php endfor; ?>
				</tbody>
				<tfoot>
					<tr>
						<td colspan="<?php echo $is_table ? (int) ( count( $sub_fields ) + 2 ) : 3; ?>">
							<button type="button" class="button sc-repeater-add">
								<?php echo esc_html( ( $field['button_label'] ?? '' ) ?: __( '行を追加', 'sc-acf-extra' ) ); ?>
							</button>
						</td>
					</tr>
				</tfoot>
			</table>

			<template class="sc-repeater-row-template"><?php $this->render_row( $field, $sub_fields, '__INDEX__', array() ); ?></template>
		</div>
		<?php
	}

	/**
	 * Render a single repeater row.
	 *
	 * @param array      $field      Parent field config.
	 * @param array      $sub_fields Sub-field definitions.
	 * @param int|string $index      Row index (integer for real rows, '__INDEX__' for JS template).
	 * @param array      $row_value  Existing values for this row, keyed by sub-field name.
	 */
	private function render_row( $field, $sub_fields, $index, $row_value ) {
		// table: one cell per sub-field. block / row: every sub-field stacked in
		// a single cell, using ACF's own `.acf-fields` look (-top = label above,
		// -left = label on the left).
		$layout   = self::get_layout( $field );
		$is_table = 'table' === $layout;
		?>
		<tr class="sc-repeater-row" data-index="<?php echo esc_attr( (string) $index ); ?>">
			<td class="sc-repeater-handle" aria-hidden="true">≡</td>
			<?php if ( ! $is_table ) : ?>
			<td class="sc-repeater-fields">
				<div class="acf-fields <?php echo 'row' === $layout ? '-left' : '-top'; ?>">
			<?php endif; ?>
			<?php foreach ( $sub_fields as $sub ) :
				$sub_field = wp_parse_args( $sub, array(
					'type'    => 'text',
					'name'    => '',
					'key'     => '',
					'value'   => '',
					'wrapper' => array(),
				) );
				// Use the sub-field key for the HTML input name so the round-trip
				// stays ACF-compatible. update_value() will translate key -> name
				// when persisting to postmeta.
				if ( self::is_nestable( $sub_field ) ) {
					$sub_field = self::validate_deep( $sub_field );
				}
				$sub_field['prefix'] = "{$field['name']}[{$index}]";
				$sub_field['name']   = $sub_field['key'];
				$sub_field['value']  = $this->sc_get_sub_field_render_value( $sub, $row_value );
				// acf_render_field_wrap outputs the `<div class="acf-field acf-field-<type>" data-type="..." data-name="...">`
				// container that ACF's field-type JS controllers (image, wysiwyg, select2,
				// etc.) hook into. Without it, e.g. the image sub-field's 「画像を追加」
				// button stays inert because acf.Field instances are never attached.
				?>
				<?php if ( $is_table ) : ?>
				<td>
					<?php acf_render_field_wrap( $sub_field, 'div', 'label' ); ?>
				</td>
				<?php else : ?>
					<?php acf_render_field_wrap( $sub_field, 'div', 'label' ); ?>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( ! $is_table ) : ?>
				</div>
			</td>
			<?php endif; ?>
			<td class="sc-repeater-remove">
				<button type="button" class="button-link-delete sc-repeater-remove-btn" aria-label="<?php esc_attr_e( '行を削除', 'sc-acf-extra' ); ?>">×</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Enqueue assets on the field-group edit screen (for the settings UI).
	 */
	public function field_group_admin_enqueue_scripts() {
		wp_enqueue_script(
			'sc-acf-field-settings',
			SC_ACF_EXTRA_URL . 'assets/js/field-settings.js',
			array( 'jquery', 'acf-input' ),
			SC_ACF_EXTRA_VERSION,
			true
		);
		wp_enqueue_style(
			'sc-acf-repeater',
			SC_ACF_EXTRA_URL . 'assets/css/repeater.css',
			array(),
			SC_ACF_EXTRA_VERSION
		);
	}

	/**
	 * Enqueue admin assets.
	 */
	public function input_admin_enqueue_scripts() {
		wp_enqueue_script(
			'sc-acf-repeater',
			SC_ACF_EXTRA_URL . 'assets/js/repeater.js',
			array( 'jquery', 'jquery-ui-sortable', 'acf-input' ),
			SC_ACF_EXTRA_VERSION,
			true
		);
		wp_enqueue_style(
			'sc-acf-repeater',
			SC_ACF_EXTRA_URL . 'assets/css/repeater.css',
			array(),
			SC_ACF_EXTRA_VERSION
		);
	}

	/**
	 * Load saved value from postmeta (Pro-compatible pattern).
	 *
	 * @param mixed $value   Always empty when ACF asks us to load.
	 * @param int   $post_id Post / option / user / term id.
	 * @param array $field   Parent field config.
	 *
	 * @return array Rows, each an associative array of sub-field name => value.
	 */
	public function load_value( $value, $post_id, $field ) {
		$count = (int) acf_get_metadata( $post_id, $field['name'] );
		if ( $count < 1 || empty( $field['sub_fields'] ) ) {
			return array();
		}

		$rows = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$row = array();
			foreach ( $field['sub_fields'] as $sub ) {
				$meta_key            = "{$field['name']}_{$i}_{$sub['name']}";
				// Keyed by sub-field KEY so ACF's get_sub_field() lookup matches.
				// Read through acf_get_value() like ACF Pro does: a nested type
				// loads its own rows, and a missing value falls back to the
				// sub-field's default_value (a field added after rows were saved).
				$sub_field          = self::is_nestable( $sub ) ? self::validate_deep( $sub ) : acf_validate_field( $sub );
				$row[ $sub['key'] ] = acf_get_value( $post_id, array_merge( $sub_field, array( 'name' => $meta_key ) ) );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Save submitted value to postmeta.
	 *
	 * @param mixed $value   Submitted value (array of rows or empty).
	 * @param int   $post_id Target object id.
	 * @param array $field   Parent field config.
	 *
	 * @return int Number of rows saved (also stored as the parent meta value).
	 */
	public function update_value( $value, $post_id, $field ) {
		if ( is_array( $value ) ) {
			unset( $value['acfcloneindex'] );
		}
		// Drop anything non-array (e.g. stray sentinels from buggy clients) so we
		// never write garbage rows. Same effect as `array_filter( ..., 'is_array' )`
		// but keeps the intent visible.
		$value = is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
		$old_count = (int) acf_get_metadata( $post_id, $field['name'] );

		foreach ( $value as $i => $row ) {
			foreach ( $field['sub_fields'] as $sub ) {
				$meta_key   = "{$field['name']}_{$i}_{$sub['name']}";
				// The edit screen posts rows keyed by sub-field key; update_field()
				// callers pass them keyed by name, as with ACF Pro.
				$cell_value = $row[ $sub['key'] ] ?? $row[ $sub['name'] ] ?? '';
				// Validated so the type's own defaults are present (e.g. radio's
				// save_other_choice), as they are for a field loaded by ACF.
				$sub = self::validate_deep( $sub );
				acf_update_value( $cell_value, $post_id, array_merge( $sub, array( 'name' => $meta_key ) ) );
			}
		}

		// Clean up leftover rows from previous saves.
		$new_count = count( $value );
		for ( $i = $new_count; $i < $old_count; $i++ ) {
			$this->delete_row( $post_id, $field, $i );
		}

		return $new_count;
	}

	/**
	 * Delete every meta entry of one row, including the rows / children of
	 * nested sub-fields.
	 */
	private function delete_row( $post_id, $field, $i ) {
		foreach ( $field['sub_fields'] as $sub ) {
			$meta_key = "{$field['name']}_{$i}_{$sub['name']}";
			if ( self::is_nestable( $sub ) ) {
				// Fires acf/delete_value so the nested type removes its own meta first.
				acf_delete_value( $post_id, array_merge( self::validate_deep( $sub ), array( 'name' => $meta_key ) ) );
				continue;
			}
			acf_delete_metadata( $post_id, $meta_key );
			acf_delete_metadata( $post_id, "_{$meta_key}" );
		}
	}

	/**
	 * Remove the rows when ACF deletes this field's value (e.g. a parent
	 * repeater dropped the row this repeater lives in). ACF deletes the count
	 * meta itself right after this runs.
	 *
	 * @param int    $post_id Target object id.
	 * @param string $key     Meta key of the field (its name).
	 * @param array  $field   Field config.
	 */
	public function delete_value( $post_id, $key, $field ) {
		if ( empty( $field['sub_fields'] ) ) {
			return;
		}
		$count = (int) acf_get_metadata( $post_id, $field['name'] );
		for ( $i = 0; $i < $count; $i++ ) {
			$this->delete_row( $post_id, $field, $i );
		}
	}

	/**
	 * Format value for template usage via get_field().
	 */
	public function format_value( $value, $post_id, $field ) {
		if ( ! is_array( $value ) || empty( $value ) ) {
			return array();
		}
		foreach ( $value as $i => $row ) {
			foreach ( $field['sub_fields'] as $sub ) {
				// load_value stores by key; templates expect by name. Translate.
				$cell = $row[ $sub['key'] ] ?? null;

				// ACF's acf_format_value() caches under "{post_id}:{sub_name}:formatted".
				// Two fields with sub-fields of the same name (e.g. Repeater + Flexible
				// both having "title") would collide on that cache. Rewrite the
				// sub-field's name to a unique meta-key form before calling — same
				// pattern ACF Pro uses internally.
				$scoped_sub = array_merge( self::validate_deep( $sub ), array(
					'name' => "{$field['name']}_{$i}_{$sub['name']}",
				) );
				$value[ $i ][ $sub['name'] ] = acf_format_value( $cell, $post_id, $scoped_sub );

				if ( $sub['key'] !== $sub['name'] && array_key_exists( $sub['key'], $value[ $i ] ) ) {
					unset( $value[ $i ][ $sub['key'] ] );
				}
			}
		}
		return $value;
	}
}
