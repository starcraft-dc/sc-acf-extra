# SC ACF Extra

ACF 無料版に Repeater / Flexible Content を追加する WordPress プラグイン。**ACF Pro と完全互換のメタ保存形式**で、後から Pro を有効化してもデータはそのまま動きます。

## ステータス

`v0.6.0` (2026-05-19) — GitHub Release ベース自動アップデート対応 (plugin-update-checker 内蔵)

## インストール

### A. Git pull (自社運用サイト向け)

サーバーに SSH で入って:

```bash
cd /path/to/wp-content/plugins
git clone git@github.com:starcraft-dc/sc-acf-extra.git
wp plugin activate sc-acf-extra
```

更新は `git pull` のみ。Deploy key の登録手順は内部メモ参照。

### B. ZIP 配布 (クライアント納品向け)

[Releases](https://github.com/starcraft-dc/sc-acf-extra/releases) から最新タグの ZIP をダウンロードして wp-admin の「プラグイン → 新規追加 → プラグインのアップロード」で導入。

## リリース手順(チーム向け)

1. `sc-acf-extra.php` の `Version:` と `SC_ACF_EXTRA_VERSION`、`readme.txt` の `Stable tag` を同じ番号に上げ、`== Changelog ==` に 1 行追記
2. main に push したあと、同じ番号のタグを push

```bash
git tag v0.6.5 && git push origin v0.6.5
```

→ GitHub Actions が `sc-acf-extra.zip` を作って Release を公開します(番号がそろっていないと止まります)。
→ 導入済みサイトの wp-admin に「更新があります」が出ます(v0.6.1 以降のサイト。v0.5.x は zip の手動アップロードが 1 回必要)。

## 使い方

プラグインを有効化すると、ACF のフィールドタイプセレクタに **「SC Repeater」** と **「SC Flexible Content」** が追加されます。

### A. wp-admin GUI でフィールドグループを作る (推奨・最短)

「ACF → フィールドグループ → 新規追加」から普通に作成。フィールドタイプで `SC Repeater` または `SC Flexible Content` を選ぶと、サブフィールドマネージャ UI が表示されます。

> 単一サイトでサクッと使うならこれで完結。`functions.php` を触る必要はありません。

### B. PHP コードで定義する (再利用・バージョン管理向け)

複数サイトで同じフィールドグループを共有したい / Git 管理したいときは `acf_add_local_field_group()` を使います。書式は ACF Pro と同一:

```php
add_action( 'acf/init', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    acf_add_local_field_group( array(
        'key'      => 'group_works',
        'title'    => '制作実績',
        'fields'   => array(
            array(
                'key'          => 'field_works_features',
                'label'        => '制作ポイント',
                'name'         => 'features',
                'type'         => 'sc_repeater',
                'min'          => 0,
                'max'          => 5,
                'button_label' => 'ポイントを追加',
                'sub_fields'   => array(
                    array( 'key' => 'field_features_title', 'label' => 'タイトル', 'name' => 'title', 'type' => 'text' ),
                    array( 'key' => 'field_features_body',  'label' => '内容',     'name' => 'body',  'type' => 'textarea' ),
                ),
            ),
        ),
        'location' => array(
            array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'works' ) ),
        ),
    ) );
} );
```

Flexible Content の例:

```php
array(
    'key'     => 'field_page_sections',
    'label'   => 'セクション',
    'name'    => 'sections',
    'type'    => 'sc_flexible',
    'layouts' => array(
        array(
            'key'        => 'layout_hero',
            'label'      => 'Hero',
            'name'       => 'hero',
            'sub_fields' => array(
                array( 'key' => 'field_hero_title', 'label' => 'タイトル', 'name' => 'title', 'type' => 'text' ),
                array( 'key' => 'field_hero_image', 'label' => '画像',     'name' => 'image', 'type' => 'image', 'return_format' => 'array' ),
            ),
        ),
        array(
            'key'        => 'layout_cta',
            'label'      => 'CTA',
            'name'       => 'cta',
            'sub_fields' => array(
                array( 'key' => 'field_cta_text', 'label' => 'ボタンテキスト', 'name' => 'text', 'type' => 'text' ),
                array( 'key' => 'field_cta_link', 'label' => 'リンク',         'name' => 'link', 'type' => 'url' ),
            ),
        ),
    ),
),
```

### テンプレート側

ACF 標準の `have_rows()` / `the_sub_field()` / `get_row_layout()` がそのまま使えます:

```php
<?php if ( have_rows( 'features' ) ) : ?>
    <ul>
    <?php while ( have_rows( 'features' ) ) : the_row(); ?>
        <li>
            <strong><?php the_sub_field( 'title' ); ?></strong>
            <p><?php the_sub_field( 'body' ); ?></p>
        </li>
    <?php endwhile; ?>
    </ul>
<?php endif; ?>

<?php if ( have_rows( 'sections' ) ) : while ( have_rows( 'sections' ) ) : the_row(); ?>
    <?php if ( get_row_layout() === 'hero' ) : ?>
        <section class="hero">
            <h1><?php the_sub_field( 'title' ); ?></h1>
            <?php $img = get_sub_field( 'image' ); ?>
            <?php if ( $img ) : ?><img src="<?php echo esc_url( $img['url'] ); ?>" alt=""><?php endif; ?>
        </section>
    <?php elseif ( get_row_layout() === 'cta' ) : ?>
        <a class="cta" href="<?php the_sub_field( 'link' ); ?>"><?php the_sub_field( 'text' ); ?></a>
    <?php endif; ?>
<?php endwhile; endif; ?>
```

## サポートされているサブフィールドタイプ

text / textarea / url / number / image / radio / checkbox / select / true_false / post_object / wysiwyg / color_picker（radio〜post_object は v0.7.0、wysiwyg は v0.9.0、color_picker は v0.11.0）

SC Repeater のサブフィールドには、加えて **リピーター (入れ子)** と **グループ** も置けます (v0.6.5)。保存形式は ACF Pro の入れ子 Repeater / Repeater 内 Group と同じです。SC Flexible Content のレイアウト内にも、リピーター (入れ子)・グループを置けます (v0.10.0)。行ごとの「非表示」は ACF Pro 6.5+ の「レイアウトを無効化」と同じメタ (`_<name>_layout_meta`) を使います。

> ラジオ・チェックボックス・セレクトは `choices` / `default_value` / `return_format` (`value` / `label` / `array`)、ラジオ・チェックボックスは `layout` (`horizontal` / `vertical`)、セレクトは `multiple` / `allow_null` / `ui`、真/偽は `message` / `default_value` / `ui`、投稿オブジェクトは `post_type` / `return_format` (`object` / `id`) / `multiple` / `allow_null` を指定可（キーは ACF の各フィールドと同じ）。

> WYSIWYG は `tabs` (`all` / `visual` / `text`) / `toolbar` (`full` / `basic`) / `media_upload` / `delay` を指定可。

> カラーピッカーは `default_value` / `enable_opacity` / `return_format` (`string` / `array`) を指定可。

> 画像は `return_format` (`array` / `url` / `id`)、テキストエリアは `new_lines` (`wpautop` / `br` / なし) を指定可。

## ACF Pro からの切り替え（WP-CLI、v0.8.0）

```bash
wp sc-acf scan                 # Pro 専用のフィールド（repeater / flexible_content / clone / gallery）と、変換できるかを一覧
wp sc-acf convert --dry-run    # 何がどう変わるかだけ表示
wp sc-acf convert --check      # 新しい定義で全件読んで Pro と比べるだけ（書き込まない）
wp sc-acf convert              # Repeater を SC Repeater に、Flexible Content を SC Flexible に（--field=<key> で 1 つだけ）
wp sc-acf restore <控えのJSON>  # 定義を元に戻す
wp sc-acf switch-to-free --skip-themes  # Pro を止めて無料版を有効化（1 回の処理で）
```

- 変えるのはフィールドの定義だけ。値（postmeta）は Pro と同じ形なので触らない
- 控えは既定で `~/_bk-sc-acf-<日付>/` に書く（`--backup-dir` で変更可）
- ACF Pro が有効なうちに convert すると、書き込む前に新しい定義で全件読んで比べ、違えば何も書かずに止まる。書き込んだあとも、変換前後の `get_field()` を全件比べる（行が無いときは Pro が `false`、SC が `[]` を返すので、空どうしは同じとみなす）
- 切り替えは必ず `switch-to-free --skip-themes`。`wp plugin deactivate advanced-custom-fields-pro` を単独で打つと、テーマが読み込み時に `get_field()` を呼ぶサイトでは ACF が無い瞬間に全ページが 500 になる（WP-CLI も動かなくなる）
- ACF 6.2.7 以降は `the_field()` の出力をエスケープする（`&` → `&amp;`）。それより古い Pro から切り替えると、テンプレートの `the_field('url')` などの出力が変わる。`switch-to-free` は古い Pro のとき `sc_acf_extra_legacy_the_field` を 1 にして前と同じ出力に戻す（手で戻すなら `wp option update sc_acf_extra_legacy_the_field 1`）
- SC が持たない型（クローン・ギャラリーなど）があるリピーター・Flexible Content は飛ばす（scan で確認）
- `switch-to-free` は、Pro のリピーター・Flexible Content・クローン・ギャラリーが残っていると止まる

## ロードマップ

| 内容 | 状態 |
| --- | --- |
| プラグイン骨格 + ACF 依存チェック | ✅ |
| Repeater フィールド | ✅ |
| Flexible Content フィールド | ✅ |
| サブフィールド: text / textarea / url / number / image | ✅ |
| サブフィールド: radio / checkbox / select / true_false / post_object | ✅ (v0.7.0) |
| 行・レイアウトのドラッグ並べ替え | ✅ (v0.5.2) |
| GitHub Release ベースの自動アップデート | ✅ (v0.6.0) |
| サブフィールド追加: select / wysiwyg / file | ⏳ 次の優先 |
| Repeater に ↑↓ ボタン (キーボード操作) | ⏳ |
| Options Page | ⏳ |
| Clone フィールド | ⏳ |

## 動作要件

- WordPress 5.8 以上
- PHP 7.4 以上
- Advanced Custom Fields (無料版 / Pro どちらでも)

## ライセンス

GPL-2.0-or-later

## 作者

[starcraft-n](https://starcraft-n.co.jp)
