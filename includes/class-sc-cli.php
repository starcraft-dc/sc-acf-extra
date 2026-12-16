<?php
/**
 * WP-CLI: move ACF Pro Repeater fields to SC Repeater.
 *
 *   wp sc-acf scan                       List Pro-only fields and whether they can be converted.
 *   wp sc-acf convert [--dry-run]        Convert every convertible Repeater / Flexible Content (outermost ones).
 *                     [--check]          Compare values with the new definition, write nothing.
 *                     [--field=<key>]    Only this Repeater.
 *                     [--backup-dir=<d>] Where to write the backup (default: ~/_bk-sc-acf-<date>).
 *   wp sc-acf restore <file>             Put the field definitions back from a backup file.
 *
 * Only the field DEFINITIONS change. Values stay as they are: SC Repeater
 * stores rows exactly like ACF Pro (`<name>` = row count,
 * `<name>_<i>_<sub>` = value, `_<…>` = field key), and the sub-fields keep
 * their keys, so nothing in postmeta has to be rewritten.
 *
 * Pro keeps each sub-field as its own `acf-field` post (child of the
 * repeater); SC keeps them inside the repeater's settings (`sub_fields`).
 * convert therefore writes the sub-fields into the repeater's settings and
 * deletes the child posts. Everything touched is saved first (raw post rows)
 * so restore can put it back exactly. Works whether ACF Pro is active or not:
 * the definitions are read straight from the posts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI_Command' ) ) {
	return;
}

class SC_ACF_CLI extends WP_CLI_Command {

	/**
	 * Sub-field types SC Repeater can hold (nested repeater becomes sc_repeater).
	 */
	const SUPPORTED = array( 'text', 'textarea', 'url', 'number', 'image', 'radio', 'checkbox', 'select', 'true_false', 'post_object', 'wysiwyg', 'color_picker', 'group', 'repeater' );

	/**
	 * Settings that only belong to a stored field post, or to Pro's repeater UI.
	 */
	const DROP_KEYS = array( 'ID', 'id', 'parent', 'menu_order', 'prefix', 'value', '_name', '_valid', '_prepare', 'class', 'collapsed', 'pagination', 'rows_per_page', 'parent_repeater', 'parent_layout' );

	/**
	 * List Pro-only fields (repeater, flexible_content, clone, gallery) per field group.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sc-acf scan
	 */
	public function scan( $args, $assoc ) {
		$found = false;
		foreach ( $this->repeater_posts() as $post ) {
			$found = true;
			$field = $this->raw_tree( $post->ID );
			$bad   = $this->unsupported( $field );
			WP_CLI::log( sprintf(
				'%s  %s [%s]%s in "%s"  →  %s',
				$field['key'],
				$field['label'],
				$field['name'],
				'flexible_content' === $field['type'] ? ' flexible_content' : '',
				$this->group_title( $post ),
				$bad ? WP_CLI::colorize( '%r変換できない%n（' . implode( ', ', $bad ) . '）' ) : WP_CLI::colorize( '%g変換できる%n' )
			) );
			$this->print_tree( $field['sub_fields'], 1 );
		}
		foreach ( $this->field_posts( array( 'clone', 'gallery' ) ) as $post ) {
			$found = true;
			$field = (array) maybe_unserialize( $post->post_content );
			WP_CLI::log( sprintf( '%s  %s [%s] %s in "%s"  →  %s', $post->post_name, $post->post_title, $post->post_excerpt, $field['type'] ?? '?', $this->group_title( $post ), WP_CLI::colorize( '%y対象外（まだ変換できない）%n' ) ) );
		}
		if ( ! $found ) {
			WP_CLI::success( 'ACF Pro 専用のフィールドはありません。' );
		}
	}

	/**
	 * Convert ACF Pro Repeater fields to SC Repeater.
	 *
	 * ## OPTIONS
	 *
	 * [--field=<key>]
	 * : Only convert this Repeater (field key).
	 *
	 * [--dry-run]
	 * : Show what would change without writing anything.
	 *
	 * [--check]
	 * : Compare every value with the new definition (needs ACF Pro active), then stop without writing.
	 *
	 * [--backup-dir=<dir>]
	 * : Directory for the backup file. Default: ~/_bk-sc-acf-<YYYYMMDD>.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sc-acf convert --dry-run
	 *     wp sc-acf convert
	 */
	public function convert( $args, $assoc ) {
		$dry   = ! empty( $assoc['dry-run'] );
		$check = ! empty( $assoc['check'] );
		$only  = $assoc['field'] ?? '';
		$posts = array_filter( $this->repeater_posts(), function ( $p ) use ( $only ) {
			return '' === $only || $p->post_name === $only;
		} );
		if ( ! $posts ) {
			WP_CLI::success( '変換するリピーター・フレキシブルコンテンツはありません。' );
			return;
		}

		$todo = array();
		foreach ( $posts as $post ) {
			$field = $this->raw_tree( $post->ID );
			$bad   = $this->unsupported( $field );
			if ( $bad ) {
				WP_CLI::warning( "{$field['key']} {$field['label']}: 変換できない型があるので飛ばす（" . implode( ', ', $bad ) . '）' );
				continue;
			}
			$todo[] = array( 'post' => $post, 'field' => $field );
		}
		if ( ! $todo ) {
			WP_CLI::error( '変換できるリピーター・フレキシブルコンテンツがありません。' );
		}

		foreach ( $todo as $t ) {
			$sc = $this->to_sc( $t['field'] );
			$kids = count( $this->descendant_ids( $t['post']->ID ) );
			if ( 'sc_flexible' === $sc['type'] ) {
				WP_CLI::log( "{$sc['key']} {$sc['label']} [{$sc['name']}] → sc_flexible（レイアウト " . count( $sc['layouts'] ) . " 個、子の投稿 {$kids} 件を設定の中へ）" );
				foreach ( $sc['layouts'] as $layout ) {
					WP_CLI::log( "    レイアウト {$layout['label']} [{$layout['name']}]" );
					$this->print_tree( $layout['sub_fields'], 2 );
				}
			} else {
				WP_CLI::log( "{$sc['key']} {$sc['label']} [{$sc['name']}] → sc_repeater（layout={$sc['layout']}、子の投稿 {$kids} 件を設定の中へ）" );
				$this->print_tree( $sc['sub_fields'], 1 );
			}
		}
		if ( $dry ) {
			WP_CLI::success( '--dry-run なので何も書き込んでいません。' );
			return;
		}

		// Values before, for the comparison after. Only ACF Pro can read a
		// Pro repeater, so without it there is nothing to compare against.
		$compare = class_exists( 'acf_field_repeater' ) && class_exists( 'acf_field_flexible_content' );
		$before  = array();
		if ( $compare ) {
			foreach ( $todo as $t ) {
				$before[ $t['field']['key'] ] = $this->snapshot( $t['post'] );
			}
		} else {
			WP_CLI::warning( 'ACF Pro が有効ではないので、変換前後の get_field() の比較はしません。' );
		}

		// Check before writing: read every value with the new SC definition
		// in memory and compare with ACF Pro. Nothing is written if any differs.
		// (Fields inside a group are only compared after writing, below.)
		if ( $compare ) {
			$pre_ng = 0;
			foreach ( $todo as $t ) {
				$parent = get_post( $t['post']->post_parent );
				if ( $parent && 'acf-field' === $parent->post_type ) {
					continue;
				}
				$sc = $this->prepare_in_memory( $this->to_sc( $t['field'] ), $t['post'] );
				foreach ( $before[ $t['field']['key'] ] as $object_id => $value ) {
					$this->flush();
					$pid   = 'options' === $object_id ? 'option' : $object_id;
					$after = acf_format_value( acf_get_value( $pid, $sc ), $pid, $sc );
					if ( wp_json_encode( $this->empty_to_false( $value ) ) !== wp_json_encode( $this->empty_to_false( $after ) ) ) {
						$pre_ng++;
						WP_CLI::warning( "{$t['field']['name']} の値が変わる: {$object_id}" );
					}
				}
			}
			if ( $pre_ng ) {
				WP_CLI::error( "新しい定義で読むと値が変わるものが {$pre_ng} 件あります。何も書き換えていません。" );
			}
			WP_CLI::log( '書き込む前の比較: 全部同じ' );
		}
		if ( $check ) {
			if ( ! $compare ) {
				WP_CLI::error( 'ACF Pro が有効ではないので比べられません。' );
			}
			WP_CLI::success( '--check なので何も書き込んでいません。' );
			return;
		}

		// Backup: every post this run touches, as raw rows.
		$dir = $assoc['backup-dir'] ?? ( getenv( 'HOME' ) . '/_bk-sc-acf-' . gmdate( 'Ymd' ) );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			WP_CLI::error( "控えのフォルダを作れません: {$dir}" );
		}
		$rows = array();
		foreach ( $todo as $t ) {
			foreach ( array_merge( array( $t['post']->ID ), $this->descendant_ids( $t['post']->ID ) ) as $id ) {
				$rows[] = get_post( $id, ARRAY_A );
			}
		}
		$file = trailingslashit( $dir ) . 'sc-acf-convert-' . gmdate( 'Ymd-His' ) . '.json';
		if ( false === file_put_contents( $file, wp_json_encode( array( 'site' => home_url(), 'posts' => $rows ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) ) {
			WP_CLI::error( "控えを書き込めません: {$file}" );
		}
		WP_CLI::log( "控え: {$file}" );

		foreach ( $todo as $t ) {
			$sc       = $this->to_sc( $t['field'] );
			$children = $this->descendant_ids( $t['post']->ID );
			$saved    = $this->write_field_post( $t['post'], $sc );
			if ( ! $saved ) {
				WP_CLI::error( "{$sc['key']} を保存できませんでした。restore で戻せます: {$file}" );
			}
			foreach ( $children as $id ) {
				wp_delete_post( $id, true );
			}
		}
		$this->flush();

		// Compare get_field() before / after.
		$ng    = 0;
		$diffs = array();
		foreach ( $compare ? $todo : array() as $t ) {
			$after = $this->snapshot( get_post( $t['post']->ID ) );
			foreach ( $before[ $t['field']['key'] ] as $object_id => $value ) {
				// No rows: ACF Pro returns false, SC Repeater an empty array, also
				// inside a group. Both are falsy, so templates render the same.
				if ( wp_json_encode( $this->empty_to_false( $value ) ) !== wp_json_encode( $this->empty_to_false( $after[ $object_id ] ?? null ) ) ) {
					$ng++;
					$diffs[ $t['field']['name'] ][ $object_id ] = array( 'before' => $value, 'after' => $after[ $object_id ] ?? null );
					WP_CLI::warning( "{$t['field']['name']} の値が変わった: {$object_id}" );
				}
			}
			WP_CLI::log( sprintf( '%s: %d 件の get_field() を変換前と比べた', $t['field']['name'], count( $before[ $t['field']['key'] ] ) ) );
		}
		if ( $ng ) {
			file_put_contents( "{$file}.diff.json", wp_json_encode( $diffs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
			WP_CLI::error( "値が変わったものが {$ng} 件あります（前と後: {$file}.diff.json）。restore で戻せます: {$file}" );
		}
		WP_CLI::success( '変換しました。ACF Pro を止める前でも後でも、値はそのまま読めます。' );
	}

	/**
	 * Put field definitions back from a backup file written by convert.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Backup file (sc-acf-convert-*.json).
	 *
	 * ## EXAMPLES
	 *
	 *     wp sc-acf restore ~/_bk-sc-acf-20261215/sc-acf-convert-20261215-010203.json
	 */
	public function restore( $args, $assoc ) {
		$data = json_decode( (string) file_get_contents( $args[0] ), true );
		if ( empty( $data['posts'] ) ) {
			WP_CLI::error( '控えのファイルが読めません。' );
		}
		foreach ( $data['posts'] as $row ) {
			$row = wp_slash( $row );
			if ( get_post( $row['ID'] ) ) {
				$r = wp_update_post( $row, true );
			} else {
				$row['import_id'] = $row['ID'];
				unset( $row['ID'] );
				$r = wp_insert_post( $row, true );
			}
			if ( is_wp_error( $r ) ) {
				WP_CLI::error( $r->get_error_message() );
			}
		}
		$this->flush();
		WP_CLI::success( count( $data['posts'] ) . ' 件のフィールドを戻しました。' );
	}

	/**
	 * Switch from ACF Pro to the free ACF in one request.
	 *
	 * Deactivating Pro and activating the free plugin as two separate
	 * commands leaves a moment with no ACF at all; a theme that calls
	 * get_field() while loading then breaks every page (and WP-CLI itself).
	 * Run with --skip-themes for the same reason.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sc-acf switch-to-free --skip-themes
	 *
	 * @subcommand switch-to-free
	 */
	public function switch_to_free( $args, $assoc ) {
		$pro  = 'advanced-custom-fields-pro/acf.php';
		$free = 'advanced-custom-fields/acf.php';
		if ( ! file_exists( WP_PLUGIN_DIR . '/' . $free ) ) {
			WP_CLI::error( '無料版 ACF が入っていません。先に入れてください: wp plugin install advanced-custom-fields --skip-themes' );
		}
		if ( $this->repeater_posts() ) {
			WP_CLI::error( 'まだ ACF Pro のリピーター・フレキシブルコンテンツが残っています（wp sc-acf scan）。先に convert してください。' );
		}
		if ( $this->field_posts( array( 'clone', 'gallery' ) ) ) {
			WP_CLI::error( 'SC に置き換えのない ACF Pro のフィールド（クローン・ギャラリー）があります（wp sc-acf scan）。' );
		}
		// ACF 6.2.7+ escapes the_field() output; an older Pro did not. Keep
		// the old output so links like `?a=1&b=2` in templates stay as they were.
		$pro_data = file_exists( WP_PLUGIN_DIR . '/' . $pro ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $pro, false, false ) : array();
		if ( ! empty( $pro_data['Version'] ) && version_compare( $pro_data['Version'], '6.2.7', '<' ) ) {
			update_option( 'sc_acf_extra_legacy_the_field', 1 );
			WP_CLI::log( "ACF Pro {$pro_data['Version']} は the_field() をエスケープしない版なので、同じ出力のままにする設定をオンにしました（sc_acf_extra_legacy_the_field）。" );
		}
		deactivate_plugins( $pro, true );
		$r = activate_plugin( $free );
		if ( is_wp_error( $r ) ) {
			activate_plugin( $pro ); // Put Pro back so the site keeps working.
			WP_CLI::error( '無料版 ACF を有効にできなかったので Pro に戻しました: ' . $r->get_error_message() );
		}
		WP_CLI::success( 'ACF Pro を止めて無料版 ACF を有効にしました。' );
	}

	// ---------------------------------------------------------------------

	/**
	 * Outermost repeater field posts (a repeater inside another repeater is
	 * converted together with its parent).
	 *
	 * @return WP_Post[]
	 */
	private function repeater_posts() {
		return array_values( array_filter( $this->field_posts( array( 'repeater', 'flexible_content' ) ), function ( $post ) {
			for ( $p = get_post( $post->post_parent ); $p && 'acf-field' === $p->post_type; $p = get_post( $p->post_parent ) ) {
				$type = ( (array) maybe_unserialize( $p->post_content ) )['type'] ?? '';
				if ( in_array( $type, array( 'repeater', 'flexible_content' ), true ) ) {
					return false;
				}
			}
			return true;
		} ) );
	}

	/**
	 * acf-field posts of the given types.
	 *
	 * @return WP_Post[]
	 */
	private function field_posts( $types ) {
		$posts = get_posts( array(
			'post_type'        => 'acf-field',
			'post_status'      => array( 'publish', 'acf-disabled' ),
			'posts_per_page'   => -1,
			'orderby'          => 'menu_order',
			'order'            => 'ASC',
			'suppress_filters' => true,
		) );
		return array_values( array_filter( $posts, function ( $p ) use ( $types ) {
			$f = (array) maybe_unserialize( $p->post_content );
			return in_array( $f['type'] ?? '', $types, true );
		} ) );
	}

	/**
	 * One field post and every child post below it, as field arrays.
	 */
	private function raw_tree( $post_id ) {
		$field = acf_get_raw_field( $post_id );
		$kids  = get_posts( array(
			'post_type'        => 'acf-field',
			'post_parent'      => $post_id,
			'post_status'      => array( 'publish', 'acf-disabled' ),
			'posts_per_page'   => -1,
			'orderby'          => 'menu_order',
			'order'            => 'ASC',
			'suppress_filters' => true,
		) );
		$field['sub_fields'] = array();
		foreach ( $kids as $kid ) {
			$field['sub_fields'][] = $this->raw_tree( $kid->ID );
		}
		return $field;
	}

	private function descendant_ids( $post_id ) {
		$ids = array();
		foreach ( get_children( array( 'post_parent' => $post_id, 'post_type' => 'acf-field', 'post_status' => 'any' ) ) as $kid ) {
			$ids[] = $kid->ID;
			$ids   = array_merge( $ids, $this->descendant_ids( $kid->ID ) );
		}
		return $ids;
	}

	/**
	 * Sub-fields (at any depth) that SC cannot hold, as "name(type)".
	 */
	private function unsupported( $field ) {
		$bad = array();
		foreach ( $field['sub_fields'] ?? array() as $sub ) {
			if ( ! in_array( $sub['type'], self::SUPPORTED, true ) ) {
				$bad[] = "{$sub['name']}({$sub['type']})";
				continue;
			}
			if ( ! empty( $sub['sub_fields'] ) ) {
				$bad = array_merge( $bad, $this->unsupported( $sub ) );
			}
		}
		return $bad;
	}

	/**
	 * Pro field array (with sub_fields from child posts) -> SC field array.
	 */
	private function to_sc( $field ) {
		if ( 'flexible_content' === $field['type'] ) {
			// Pro keeps layouts in the field (keyed by layout key) and every
			// layout's sub-fields as child posts marked with parent_layout.
			$layouts = array();
			foreach ( (array) ( $field['layouts'] ?? array() ) as $lk => $layout ) {
				$key  = $layout['key'] ?? $lk;
				$subs = array_values( array_filter( $field['sub_fields'] ?? array(), function ( $sub ) use ( $key ) {
					return ( $sub['parent_layout'] ?? '' ) === $key;
				} ) );
				$layouts[] = array(
					'key'        => $key,
					'name'       => $layout['name'] ?? '',
					'label'      => $layout['label'] ?? '',
					'display'    => $layout['display'] ?? 'block',
					'min'        => $layout['min'] ?? '',
					'max'        => $layout['max'] ?? '',
					'sub_fields' => array_map( array( $this, 'to_sc' ), $subs ),
				);
			}
			$field['type']    = 'sc_flexible';
			$field['layouts'] = $layouts;
			foreach ( self::DROP_KEYS as $k ) {
				unset( $field[ $k ] );
			}
			unset( $field['sub_fields'] );
			return $field;
		}
		$is_list = in_array( $field['type'], array( 'repeater', 'group' ), true );
		if ( 'repeater' === $field['type'] ) {
			$field['type'] = 'sc_repeater';
		}
		$subs = $field['sub_fields'] ?? array();
		foreach ( self::DROP_KEYS as $k ) {
			unset( $field[ $k ] );
		}
		// An empty return_format makes ACF return the stored ID for an image
		// or a post object. SC would fill in its own default (array / object),
		// so name the ID format explicitly.
		if ( in_array( $field['type'], array( 'image', 'post_object' ), true ) && empty( $field['return_format'] ) ) {
			$field['return_format'] = 'id';
		}
		if ( $is_list ) {
			$field['sub_fields'] = array_map( array( $this, 'to_sc' ), $subs );
		} else {
			unset( $field['sub_fields'] );
		}
		return $field;
	}

	/**
	 * Save the converted settings into the repeater's own field post. Goes
	 * through acf_update_field() so SC Repeater's update_field() cleans the
	 * sub-fields the same way the settings screen does.
	 */
	private function write_field_post( $post, $sc ) {
		$sc['ID']     = $post->ID;
		$sc['parent'] = $post->post_parent;
		$sc['menu_order'] = $post->menu_order;
		acf_get_store( 'fields' )->remove( $sc['key'] );
		return acf_update_field( $sc );
	}

	/**
	 * get_field() of the top-level field this repeater belongs to, for every
	 * object that has a value. Keyed by object id.
	 */
	private function snapshot( $post ) {
		global $wpdb;
		// Walk up to the top-level field (a repeater may sit inside a group).
		$top = $post;
		while ( ( $p = get_post( $top->post_parent ) ) && 'acf-field' === $p->post_type ) {
			$top = $p;
		}
		$this->flush();
		$out = array();
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", '_' . $top->post_excerpt, $top->post_name ) );
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = get_field( $top->post_name, (int) $id );
		}
		$opt = get_option( '_options_' . $top->post_excerpt );
		if ( $opt === $top->post_name ) {
			$out['options'] = get_field( $top->post_name, 'option' );
		}
		return $out;
	}

	/**
	 * The converted field as ACF would load it after saving (sanitised by
	 * the SC type's update_field(), defaults filled, load_field run), without
	 * writing anything.
	 */
	private function prepare_in_memory( $sc, $post ) {
		// The same steps as acf_update_field() then acf_get_field(), minus
		// the database: filters other plugins add run here as well.
		$sc['ID']     = $post->ID;
		$sc['parent'] = $post->post_parent;
		$sc           = acf_validate_field( $sc );
		$sc           = wp_unslash( $sc );
		$sc           = acf_parse_types( $sc );
		$sc           = apply_filters( 'acf/update_field', $sc );
		$sc           = maybe_unserialize( maybe_serialize( $sc ) );
		$sc           = acf_validate_field( $sc );
		return apply_filters( 'acf/load_field', $sc );
	}

	/**
	 * Turn false / null / array() into false at every depth, so an empty
	 * repeater compares equal whether ACF Pro or SC Repeater read it.
	 */
	private function empty_to_false( $value ) {
		if ( null === $value || false === $value || array() === $value ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = $this->empty_to_false( $v );
			}
		}
		return $value;
	}

	private function flush() {
		foreach ( array( 'fields', 'values' ) as $store ) {
			if ( acf_get_store( $store ) ) {
				acf_get_store( $store )->reset();
			}
		}
		wp_cache_flush();
	}

	private function group_title( $post ) {
		while ( $post && 'acf-field' === $post->post_type ) {
			$post = get_post( $post->post_parent );
		}
		return $post ? $post->post_title : '?';
	}

	private function print_tree( $fields, $depth ) {
		foreach ( $fields as $f ) {
			WP_CLI::log( str_repeat( '    ', $depth ) . "- {$f['label']} [{$f['name']}] {$f['type']}" );
			if ( ! empty( $f['sub_fields'] ) ) {
				$this->print_tree( $f['sub_fields'], $depth + 1 );
			}
		}
	}
}

WP_CLI::add_command( 'sc-acf', 'SC_ACF_CLI' );
