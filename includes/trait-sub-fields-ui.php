<?php
/**
 * Shared sub-fields manager UI.
 *
 * Used by both `sc_repeater` and (upcoming) `sc_flexible` to render the
 * "Sub Fields" table inside the field-group edit screen, and to validate
 * incoming sub-field configuration on save.
 *
 * The trait operates over a sub-fields list located at:
 *   <container_prefix>[sub_fields][i]
 *
 * For Repeater the container is the field itself (`acf_fields[<id>]`).
 * For Flexible each layout is its own container
 * (`acf_fields[<id>][layouts][L]`), so the same trait renders a separate
 * sub-fields table per layout without modification.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait SC_Sub_Fields_UI {

	/**
	 * Sub-field types we currently support inside a Repeater or Flexible layout.
	 *
	 * @return array<string,string> Slug => translated label.
	 */
	protected function sc_get_supported_sub_field_types( $depth = 0 ) {
		return $this->sc_get_basic_sub_field_types();
	}

	/**
	 * Types that hold a single value (no sub-fields of their own). Shared by
	 * every container: Repeater (any depth) and Flexible layouts.
	 *
	 * @return array<string,string> Slug => translated label.
	 */
	protected function sc_get_basic_sub_field_types() {
		return array(
			'text'        => __( 'テキスト', 'sc-acf-extra' ),
			'textarea'    => __( 'テキストエリア', 'sc-acf-extra' ),
			'url'         => __( 'URL', 'sc-acf-extra' ),
			'number'      => __( '数値', 'sc-acf-extra' ),
			'image'       => __( '画像', 'sc-acf-extra' ),
			'radio'       => __( 'ラジオボタン', 'sc-acf-extra' ),
			'checkbox'    => __( 'チェックボックス', 'sc-acf-extra' ),
			'select'      => __( 'セレクト', 'sc-acf-extra' ),
			'true_false'  => __( '真/偽 (true_false)', 'sc-acf-extra' ),
			'post_object' => __( '投稿オブジェクト', 'sc-acf-extra' ),
			'wysiwyg'     => __( 'WYSIWYG エディタ', 'sc-acf-extra' ),
			'color_picker' => __( 'カラーピッカー', 'sc-acf-extra' ),
		);
	}

	/**
	 * Per-type settings that are edited in the sub-fields manager and copied
	 * onto the sub-field on save (same keys as ACF's own field settings).
	 *
	 * The inputs are posted as `[opt][<type>][<setting>]` so settings that
	 * share a name across types (layout, return_format, multiple …) never
	 * collide; sc_sanitize_sub_fields() keeps only the chosen type's block.
	 *
	 * @return array<string,array<string,mixed>> Type => setting => default.
	 */
	protected function sc_get_type_option_defaults() {
		return array(
			'radio'       => array(
				'choices'       => array(),
				'default_value' => '',
				'return_format' => 'value',
				'layout'        => 'horizontal',
				'allow_null'    => 0,
			),
			'checkbox'    => array(
				'choices'       => array(),
				'default_value' => array(),
				'return_format' => 'value',
				'layout'        => 'horizontal',
			),
			'select'      => array(
				'choices'       => array(),
				'default_value' => '',
				'return_format' => 'value',
				'multiple'      => 0,
				'allow_null'    => 0,
				'ui'            => 0,
			),
			'true_false'  => array(
				'message'       => '',
				'default_value' => 0,
				'ui'            => 0,
			),
			'post_object' => array(
				'post_type'     => array(),
				'return_format' => 'object',
				'multiple'      => 0,
				'allow_null'    => 0,
			),
			'wysiwyg'     => array(
				'default_value' => '',
				'tabs'          => 'all',
				'toolbar'       => 'full',
				'media_upload'  => 1,
				'delay'         => 0,
			),
			'color_picker' => array(
				'default_value'  => '',
				'enable_opacity' => 0,
				'return_format'  => 'string',
			),
		);
	}

	/**
	 * Value to show for one sub-field of a row on edit screens.
	 *
	 * A value that was never saved (new row, or a sub-field added after the
	 * row was saved) falls back to the sub-field's default, as in ACF Pro.
	 *
	 * @param array $sub       Sub-field config.
	 * @param array $row_value Row values keyed by sub-field key.
	 *
	 * @return mixed
	 */
	protected function sc_get_sub_field_render_value( $sub, $row_value ) {
		$value = is_array( $row_value ) ? ( $row_value[ $sub['key'] ] ?? null ) : null;
		if ( null === $value ) {
			$value = $sub['default_value'] ?? '';
		}
		return $value;
	}

	/**
	 * Row layouts on edit screens (same three as ACF's Repeater / Group).
	 *
	 * @return array<string,string> Slug => translated label.
	 */
	protected function sc_get_layout_choices() {
		return array(
			'table' => __( '表 (横並び)', 'sc-acf-extra' ),
			'block' => __( 'ブロック (縦並び)', 'sc-acf-extra' ),
			'row'   => __( '行 (ラベルを左)', 'sc-acf-extra' ),
		);
	}

	/**
	 * Render the sub-fields manager block: heading + table + add-row button + JS template.
	 *
	 * Form input names are `${container_prefix}[sub_fields][i][...]` so PHP receives them as a nested array.
	 *
	 * @param string $container_prefix Path leading up to (but not including) the sub_fields container.
	 * @param array  $sub_fields       Existing sub-fields config (may be empty).
	 * @param string $parent_key       Field key of the immediate parent (for sub-field key generation).
	 * @param string $label_text       Section heading text shown above the table.
	 * @param string $description      Helper text shown under the heading.
	 */
	protected function sc_render_sub_fields_block( $container_prefix, $sub_fields, $parent_key, $label_text, $description ) {
		?>
		<div class="acf-field" data-name="sub_fields" data-type="sc_sub_fields">
			<div class="acf-label">
				<label><?php echo esc_html( $label_text ); ?></label>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			</div>
			<div class="acf-input">
				<?php $this->sc_render_sub_fields_manager( $container_prefix, $sub_fields, $parent_key, 0 ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the sub-fields table itself (rows + add button + JS row template).
	 *
	 * Called once per list: the top-level list of a field / layout, and again
	 * inside each row whose type holds its own sub-fields (nested repeater, group).
	 *
	 * @param string $container_prefix Path leading up to (but not including) the sub_fields container.
	 * @param array  $sub_fields       Existing sub-fields config (may be empty).
	 * @param string $parent_key       Field key of the immediate parent (for sub-field key generation).
	 * @param int    $depth            Nesting level of this list (0 = top level).
	 */
	protected function sc_render_sub_fields_manager( $container_prefix, $sub_fields, $parent_key, $depth ) {
		$types      = $this->sc_get_supported_sub_field_types( $depth );
		$sub_fields = is_array( $sub_fields ) ? $sub_fields : array();
		?>
				<div class="sc-sub-fields" data-parent-key="<?php echo esc_attr( $parent_key ); ?>">
					<table class="widefat sc-sub-fields-table">
						<thead>
							<tr>
								<th style="width:30%"><?php esc_html_e( 'ラベル', 'sc-acf-extra' ); ?></th>
								<th style="width:25%"><?php esc_html_e( '名前', 'sc-acf-extra' ); ?></th>
								<th style="width:40%"><?php esc_html_e( 'タイプ', 'sc-acf-extra' ); ?></th>
								<th style="width:5%"></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $sub_fields as $i => $sub ) : ?>
								<?php $this->sc_render_sub_field_row( $container_prefix, $i, $sub, $types, $depth ); ?>
							<?php endforeach; ?>
						</tbody>
						<tfoot>
							<tr>
								<td colspan="4">
									<button type="button" class="button sc-sub-fields-add"><?php esc_html_e( '+ サブフィールドを追加', 'sc-acf-extra' ); ?></button>
								</td>
							</tr>
						</tfoot>
					</table>
					<template class="sc-sub-fields-row-template"><?php $this->sc_render_sub_field_row( $container_prefix, '__INDEX__', array(), $types, $depth ); ?></template>
				</div>
		<?php
	}

	/**
	 * Render one row of the sub-fields manager (label / name / type / type-conditional options / remove).
	 *
	 * @param string     $container_prefix Path leading up to (but not including) the sub_fields container.
	 * @param int|string $index            Row index, or '__INDEX__' for the JS template.
	 * @param array      $sub              Existing sub-field data.
	 * @param array      $types            Slug => label of selectable types.
	 * @param int        $depth            Nesting level of the list this row belongs to (0 = top level).
	 */
	protected function sc_render_sub_field_row( $container_prefix, $index, $sub, $types, $depth = 0 ) {
		$key           = $sub['key']           ?? '';
		$label         = $sub['label']         ?? '';
		$name          = $sub['name']          ?? '';
		$type          = $sub['type']          ?? 'text';
		$return_format = $sub['return_format'] ?? 'array';
		$new_lines     = $sub['new_lines']     ?? 'wpautop';
		// Same defaults as the types themselves: repeater = table, group = block.
		$layout        = $sub['layout']        ?? ( 'group' === $type ? 'block' : 'table' );
		$base          = "{$container_prefix}[sub_fields][{$index}]";

		$return_formats = array(
			'array' => __( '配列 (Array)', 'sc-acf-extra' ),
			'url'   => __( 'URL', 'sc-acf-extra' ),
			'id'    => __( 'ID', 'sc-acf-extra' ),
		);

		$new_lines_opts = array(
			'wpautop' => __( '段落 + 改行 (wpautop)', 'sc-acf-extra' ),
			'br'      => __( '改行のみ (<br>)', 'sc-acf-extra' ),
			''        => __( 'なし (そのまま出力)', 'sc-acf-extra' ),
		);
		?>
		<tr class="sc-sub-fields-row" data-index="<?php echo esc_attr( (string) $index ); ?>" data-type="<?php echo esc_attr( $type ); ?>">
			<td>
				<input type="text" name="<?php echo esc_attr( "{$base}[label]" ); ?>" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php esc_attr_e( '例：タイトル', 'sc-acf-extra' ); ?>" />
				<input type="hidden" name="<?php echo esc_attr( "{$base}[key]" ); ?>" value="<?php echo esc_attr( $key ); ?>" class="sc-sub-fields-key" />
			</td>
			<td>
				<input type="text" name="<?php echo esc_attr( "{$base}[name]" ); ?>" value="<?php echo esc_attr( $name ); ?>" placeholder="<?php esc_attr_e( '例：title', 'sc-acf-extra' ); ?>" />
			</td>
			<td>
				<select name="<?php echo esc_attr( "{$base}[type]" ); ?>" class="sc-sub-fields-type">
					<?php foreach ( $types as $slug => $type_label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $type, $slug ); ?>><?php echo esc_html( $type_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="sc-sub-fields-image-only">
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '出力', 'sc-acf-extra' ); ?>:</label>
					<select name="<?php echo esc_attr( "{$base}[return_format]" ); ?>">
						<?php foreach ( $return_formats as $slug => $rf_label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $return_format, $slug ); ?>><?php echo esc_html( $rf_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
				<span class="sc-sub-fields-textarea-only">
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '改行', 'sc-acf-extra' ); ?>:</label>
					<select name="<?php echo esc_attr( "{$base}[new_lines]" ); ?>">
						<?php foreach ( $new_lines_opts as $slug => $nl_label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $new_lines, $slug ); ?>><?php echo esc_html( $nl_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</span>
				<?php $this->sc_render_type_options( $base, $sub, $type ); ?>
				<?php if ( isset( $types['sc_repeater'] ) || isset( $types['group'] ) ) : ?>
					<div class="sc-sub-fields-nested-only">
						<label class="sc-sub-fields-inline-label"><?php esc_html_e( 'レイアウト', 'sc-acf-extra' ); ?>:</label>
						<select name="<?php echo esc_attr( "{$base}[layout]" ); ?>">
							<?php foreach ( $this->sc_get_layout_choices() as $slug => $layout_label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $layout, $slug ); ?>><?php echo esc_html( $layout_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<label class="sc-sub-fields-inline-label"><?php esc_html_e( '中のサブフィールド', 'sc-acf-extra' ); ?>:</label>
						<?php $this->sc_render_sub_fields_manager( $base, $sub['sub_fields'] ?? array(), $key, $depth + 1 ); ?>
					</div>
				<?php endif; ?>
			</td>
			<td>
				<button type="button" class="button-link-delete sc-sub-fields-remove" aria-label="<?php esc_attr_e( 'サブフィールドを削除', 'sc-acf-extra' ); ?>">×</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the settings of the choice / true_false / post_object types for one
	 * sub-field row. Every block is rendered; CSS shows the one matching the
	 * row's current type, so switching type on the spot needs no round-trip.
	 *
	 * @param string $base Input name prefix of the row (`…[sub_fields][i]`).
	 * @param array  $sub  Existing sub-field data.
	 * @param string $type Current type of the row.
	 */
	protected function sc_render_type_options( $base, $sub, $type ) {
		$defaults = $this->sc_get_type_option_defaults();
		foreach ( $defaults as $opt_type => $opt_defaults ) {
			// Only the row's own type carries saved settings; others start from defaults.
			$o = $opt_type === $type ? wp_parse_args( $sub, $opt_defaults ) : $opt_defaults;
			$n = "{$base}[opt][{$opt_type}]";
			?>
			<div class="sc-sub-fields-opts" data-for="<?php echo esc_attr( $opt_type ); ?>">
				<?php if ( isset( $opt_defaults['choices'] ) ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '選択肢（1行に1つ。「値 : ラベル」で値とラベルを分けられる）', 'sc-acf-extra' ); ?></label>
					<textarea name="<?php echo esc_attr( "{$n}[choices]" ); ?>" rows="4"><?php echo esc_textarea( acf_encode_choices( $o['choices'] ) ); ?></textarea>
					<label class="sc-sub-fields-inline-label"><?php echo 'checkbox' === $opt_type ? esc_html__( '初期値（値を1行に1つ）', 'sc-acf-extra' ) : esc_html__( '初期値（値）', 'sc-acf-extra' ); ?></label>
					<?php if ( 'checkbox' === $opt_type ) : ?>
						<textarea name="<?php echo esc_attr( "{$n}[default_value]" ); ?>" rows="2"><?php echo esc_textarea( acf_encode_choices( (array) $o['default_value'], false ) ); ?></textarea>
					<?php else : ?>
						<input type="text" name="<?php echo esc_attr( "{$n}[default_value]" ); ?>" value="<?php echo esc_attr( is_array( $o['default_value'] ) ? implode( "\n", $o['default_value'] ) : (string) $o['default_value'] ); ?>" />
					<?php endif; ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '出力', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[return_format]", $o['return_format'], array(
						'value' => __( '値', 'sc-acf-extra' ),
						'label' => __( 'ラベル', 'sc-acf-extra' ),
						'array' => __( '両方 (配列)', 'sc-acf-extra' ),
					) ); ?>
				<?php endif; ?>

				<?php if ( isset( $opt_defaults['layout'] ) ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '並べ方', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[layout]", $o['layout'], array(
						'horizontal' => __( '横並び', 'sc-acf-extra' ),
						'vertical'   => __( '縦並び', 'sc-acf-extra' ),
					) ); ?>
				<?php endif; ?>

				<?php if ( 'true_false' === $opt_type ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '横に出す文言', 'sc-acf-extra' ); ?></label>
					<input type="text" name="<?php echo esc_attr( "{$n}[message]" ); ?>" value="<?php echo esc_attr( $o['message'] ); ?>" />
					<?php $this->sc_render_option_checkbox( "{$n}[default_value]", $o['default_value'], __( '初期値をオンにする', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>

				<?php if ( 'post_object' === $opt_type ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '投稿タイプ（未選択ならすべて）', 'sc-acf-extra' ); ?></label>
					<select name="<?php echo esc_attr( "{$n}[post_type][]" ); ?>" multiple size="4">
						<?php foreach ( acf_get_pretty_post_types() as $pt => $pt_label ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>" <?php selected( in_array( $pt, (array) $o['post_type'], true ) ); ?>><?php echo esc_html( $pt_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '出力', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[return_format]", $o['return_format'], array(
						'object' => __( '投稿オブジェクト', 'sc-acf-extra' ),
						'id'     => __( '投稿ID', 'sc-acf-extra' ),
					) ); ?>
				<?php endif; ?>

				<?php if ( 'wysiwyg' === $opt_type ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( 'タブ', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[tabs]", $o['tabs'], array(
						'all'    => __( 'ビジュアル・テキスト', 'sc-acf-extra' ),
						'visual' => __( 'ビジュアルのみ', 'sc-acf-extra' ),
						'text'   => __( 'テキストのみ', 'sc-acf-extra' ),
					) ); ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( 'ツールバー', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[toolbar]", $o['toolbar'], array(
						'full'  => __( 'フル', 'sc-acf-extra' ),
						'basic' => __( 'ベーシック', 'sc-acf-extra' ),
					) ); ?>
					<?php $this->sc_render_option_checkbox( "{$n}[media_upload]", $o['media_upload'], __( 'メディアを追加ボタン', 'sc-acf-extra' ) ); ?>
					<?php $this->sc_render_option_checkbox( "{$n}[delay]", $o['delay'], __( 'クリックするまでエディタを読み込まない', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>

				<?php if ( 'color_picker' === $opt_type ) : ?>
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '初期値（例：#FFFFFF）', 'sc-acf-extra' ); ?></label>
					<input type="text" name="<?php echo esc_attr( "{$n}[default_value]" ); ?>" value="<?php echo esc_attr( (string) $o['default_value'] ); ?>" />
					<label class="sc-sub-fields-inline-label"><?php esc_html_e( '出力', 'sc-acf-extra' ); ?>:</label>
					<?php $this->sc_render_option_select( "{$n}[return_format]", $o['return_format'], array(
						'string' => __( '色コード (文字列)', 'sc-acf-extra' ),
						'array'  => __( 'RGBA (配列)', 'sc-acf-extra' ),
					) ); ?>
					<?php $this->sc_render_option_checkbox( "{$n}[enable_opacity]", $o['enable_opacity'], __( '透明度を選べる', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>

				<?php if ( isset( $opt_defaults['multiple'] ) ) : ?>
					<?php $this->sc_render_option_checkbox( "{$n}[multiple]", $o['multiple'], __( '複数選べる', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>
				<?php if ( isset( $opt_defaults['allow_null'] ) ) : ?>
					<?php $this->sc_render_option_checkbox( "{$n}[allow_null]", $o['allow_null'], __( '未選択を許可', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>
				<?php if ( isset( $opt_defaults['ui'] ) ) : ?>
					<?php $this->sc_render_option_checkbox( "{$n}[ui]", $o['ui'], 'select' === $opt_type ? __( '検索できる見た目 (Select2)', 'sc-acf-extra' ) : __( 'スイッチの見た目', 'sc-acf-extra' ) ); ?>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	private function sc_render_option_select( $name, $current, $choices ) {
		?>
		<select name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $choices as $slug => $label ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( (string) $current, (string) $slug ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private function sc_render_option_checkbox( $name, $current, $label ) {
		// Hidden 0 first so an unchecked box still posts a value.
		?>
		<label class="sc-sub-fields-inline-check">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( (int) $current, 1 ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	/**
	 * Copy the chosen type's `[opt][<type>]` block onto the sub-field, drop the
	 * other blocks, and normalise the values the way ACF's own field settings
	 * screen does (choices text -> array via the type's update_field()).
	 *
	 * @param array $sub Incoming sub-field.
	 *
	 * @return array
	 */
	protected function sc_apply_type_options( $sub ) {
		$posted   = $sub['opt'] ?? null;
		$defaults = $this->sc_get_type_option_defaults();
		unset( $sub['opt'] );

		// Drop settings left over from a type the row no longer has (keys the
		// current type uses itself are kept; return_format / layout are shared
		// with image / nested types, which handle them).
		$own = array_keys( $defaults[ $sub['type'] ] ?? array() );
		foreach ( $defaults as $opt_defaults ) {
			foreach ( array_keys( $opt_defaults ) as $k ) {
				if ( in_array( $k, $own, true ) || in_array( $k, array( 'return_format', 'layout' ), true ) ) {
					continue;
				}
				unset( $sub[ $k ] );
			}
		}

		if ( ! isset( $defaults[ $sub['type'] ] ) ) {
			return $sub;
		}
		$opt_defaults = $defaults[ $sub['type'] ];
		// Settings posted from the manager win; otherwise keep what is stored
		// (e.g. config written by a migration script or update_field()).
		$o = is_array( $posted[ $sub['type'] ] ?? null ) ? $posted[ $sub['type'] ] : array();
		foreach ( $opt_defaults as $k => $default ) {
			$sub[ $k ] = array_key_exists( $k, $o ) ? $o[ $k ] : ( $sub[ $k ] ?? $default );
		}

		foreach ( array( 'multiple', 'allow_null', 'ui', 'media_upload', 'delay', 'enable_opacity' ) as $flag ) {
			if ( isset( $opt_defaults[ $flag ] ) ) {
				$sub[ $flag ] = (int) ! empty( $sub[ $flag ] );
			}
		}
		if ( isset( $opt_defaults['layout'] ) && ! in_array( $sub['layout'], array( 'horizontal', 'vertical' ), true ) ) {
			$sub['layout'] = $opt_defaults['layout'];
		}
		if ( isset( $opt_defaults['return_format'] ) ) {
			$return_formats = array( 'value', 'label', 'array' );
			if ( 'post_object' === $sub['type'] ) {
				$return_formats = array( 'object', 'id' );
			} elseif ( 'color_picker' === $sub['type'] ) {
				$return_formats = array( 'string', 'array' );
			}
			if ( ! in_array( $sub['return_format'], $return_formats, true ) ) {
				$sub['return_format'] = $opt_defaults['return_format'];
			}
		} else {
			unset( $sub['return_format'] ); // true_false has none.
		}

		switch ( $sub['type'] ) {
			case 'true_false':
				$sub['default_value'] = (int) ! empty( $sub['default_value'] );
				$sub['message']       = is_string( $sub['message'] ) ? $sub['message'] : '';
				break;
			case 'wysiwyg':
				$sub['tabs']          = in_array( $sub['tabs'], array( 'all', 'visual', 'text' ), true ) ? $sub['tabs'] : 'all';
				$sub['toolbar']       = in_array( $sub['toolbar'], array( 'full', 'basic' ), true ) ? $sub['toolbar'] : 'full';
				$sub['default_value'] = is_string( $sub['default_value'] ) ? $sub['default_value'] : '';
				break;
			case 'color_picker':
				$sub['default_value'] = is_string( $sub['default_value'] ) ? trim( $sub['default_value'] ) : '';
				break;
			case 'post_object':
				$sub['post_type'] = array_values( array_filter( array_map( 'strval', (array) $sub['post_type'] ) ) );
				$sub['taxonomy']  = $sub['taxonomy'] ?? array();
				$sub['ui']        = 1;
				break;
			default: // radio / checkbox / select.
				if ( 'checkbox' !== $sub['type'] && is_string( $sub['default_value'] ) ) {
					$sub['default_value'] = trim( $sub['default_value'] );
				}
				$field_type = acf_get_field_type( $sub['type'] );
				if ( $field_type && method_exists( $field_type, 'update_field' ) ) {
					$sub = $field_type->update_field( $sub );
				}
		}
		return $sub;
	}

	/**
	 * Validate + auto-fill an incoming sub-fields list (called from update_field).
	 *
	 * - Drops blank rows (no name + no label).
	 * - Generates a unique key for any sub-field missing one.
	 * - Falls back to type=text when type is empty.
	 * - Applies type-specific option defaults (image: return_format/preview_size/library; textarea: new_lines).
	 *
	 * @param array  $sub_fields Raw incoming sub-fields.
	 * @param string $parent_key Salt for generated sub-field keys (typically the parent field's key).
	 *
	 * @return array Cleaned sub-fields, re-indexed.
	 */
	protected function sc_sanitize_sub_fields( $sub_fields, $parent_key ) {
		if ( ! is_array( $sub_fields ) || empty( $sub_fields ) ) {
			return array();
		}
		$sub_fields = array_values( array_filter( $sub_fields, function ( $sub ) {
			return ! empty( $sub['name'] ) || ! empty( $sub['label'] );
		} ) );
		foreach ( $sub_fields as &$sub ) {
			// Filled in at load time (load_field); never part of the stored config.
			unset( $sub['_name'], $sub['_valid'], $sub['_prepare'] );
			if ( empty( $sub['key'] ) ) {
				$sub['key'] = 'field_' . substr( md5( $parent_key . ( $sub['name'] ?? '' ) . microtime( true ) ), 0, 13 );
			}
			if ( empty( $sub['type'] ) ) {
				$sub['type'] = 'text';
			}
			if ( 'image' === $sub['type'] ) {
				$allowed = array( 'array', 'url', 'id' );
				if ( empty( $sub['return_format'] ) || ! in_array( $sub['return_format'], $allowed, true ) ) {
					$sub['return_format'] = 'array';
				}
				$sub['preview_size'] = $sub['preview_size'] ?? 'medium';
				$sub['library']      = $sub['library']      ?? 'all';
			}
			if ( 'textarea' === $sub['type'] ) {
				$nl_allowed = array( 'wpautop', 'br', '' );
				if ( ! isset( $sub['new_lines'] ) || ! in_array( $sub['new_lines'], $nl_allowed, true ) ) {
					$sub['new_lines'] = 'wpautop';
				}
			}
			// Types that hold their own sub-fields keep them (cleaned the same
			// way); for every other type a leftover list is dropped.
			if ( in_array( $sub['type'], array( 'sc_repeater', 'group' ), true ) ) {
				$sub['sub_fields'] = $this->sc_sanitize_sub_fields( $sub['sub_fields'] ?? array(), $sub['key'] );
				if ( isset( $sub['layout'] ) && ( ! is_string( $sub['layout'] ) || ! isset( $this->sc_get_layout_choices()[ $sub['layout'] ] ) ) ) {
					unset( $sub['layout'] );
				}
			} else {
				unset( $sub['sub_fields'] );
				// radio / checkbox keep `layout` (horizontal / vertical); the
				// value posted by the nested-only select is replaced below.
				if ( ! in_array( $sub['type'], array( 'radio', 'checkbox' ), true ) ) {
					unset( $sub['layout'] );
				}
			}
			$sub = $this->sc_apply_type_options( $sub );
		}
		return $sub_fields;
	}
}
