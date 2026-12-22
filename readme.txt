=== SC ACF Extra ===
Contributors: starcraftn
Tags: acf, advanced-custom-fields, repeater, custom-fields
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 0.11.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

ACF 無料版に Repeater など Pro 相当のフィールドを追加する拡張プラグイン。Pro 互換のメタ保存形式で、後から ACF Pro へ無断データ移行可能。

== Description ==

starcraft-n が制作・運用する WordPress 案件のために作られた、Advanced Custom Fields (ACF) 無料版の拡張プラグインです。Repeater フィールド (将来的に Flexible Content・Options Page・Clone も予定) を、ACF Pro と完全互換のメタ保存形式で実装しています。

= 特徴 =

* **ACF Pro と完全互換のメタ保存形式** — 後から ACF Pro を有効化しても、保存済みデータはそのまま使用可能。
* **PHP コードからのフィールド登録に最適化** — `acf_add_local_field_group()` ベースの運用を想定。
* **軽量** — Pro の機能をすべて再実装するのではなく、starcraft-n の実案件で実際に必要な範囲のみカバー。

= 必要環境 =

* WordPress 5.8 以上
* PHP 7.4 以上
* Advanced Custom Fields (無料版または Pro) が有効化されていること

== Installation ==

1. プラグインを `/wp-content/plugins/sc-acf-extra/` にアップロードします。
2. WordPress 管理画面の「プラグイン」メニューから有効化します。
3. ACF (無料版) が有効化されていることを確認してください。

== Changelog ==

= 0.11.1 =
* Fix: ラジオボタンが入ったリピーターの行をドラッグで並べ替えて保存すると、動かした行のラジオボタンの値が空になっていた。フレキシブルの ↑↓ を続けて押したとき、入れ子のリピーターに行を足したときも同じことが起きていた。

= 0.11.0 =
* New: リピーター・フレキシブルのサブフィールドに「カラーピッカー」を追加（初期値・出力・透明度を設定できる）。保存形式は ACF Pro と同じ。`wp sc-acf convert` でも、カラーピッカーが入ったリピーター・フレキシブルコンテンツを変換できる。

= 0.10.1 =
* Fix: ボタンの文言が空のリピーター（ACF Pro から変換したもの）で「行を追加」ボタンが空の箱になっていた。空なら「行を追加」を出す（Pro と同じ）。

= 0.10.0 =
* New: SC Flexible のレイアウトにリピーター（入れ子）・グループを置ける（保存形式は ACF Pro と同じ）。
* New: SC Flexible の行ごとの「非表示」（ACF Pro 6.5+ の「レイアウトを無効化」と同じ `_<name>_layout_meta`）。Pro で無効にした行は、切り替え後も表に出ない。
* Fix: SC Flexible の have_rows() の中で、別のレイアウトにある同じ名前のサブフィールドを拾っていた。今の行のレイアウトから探す（ACF Pro と同じ）。
* Fix: SC Flexible で行を動かすと、入れ子のリピーターに足した行が古い行番号で保存されていた。行を動かしたとき、前のレイアウトの値を消してから書く。
* `wp sc-acf convert`: 書き込む前に、新しい定義で全件を読んで ACF Pro と比べ、違えば何も書かずに止まる（`--check` で比べるだけ）。違いが出たときは前と後の値を `.diff.json` に書く。
* `wp sc-acf convert`: 出力形式が空の画像・投稿オブジェクトは ID のまま（Pro と同じ）。

= 0.9.0 =
* New: リピーター・フレキシブルのサブフィールドに WYSIWYG エディタを追加（タブ・ツールバー・メディアを追加・遅延読み込みを設定できる）。行の追加・並べ替えでもエディタがそのまま動く。
* New: `wp sc-acf convert` が ACF Pro のフレキシブルコンテンツを SC フレキシブルに変換する（レイアウトの中がテキスト・画像などの1つの値の型だけのもの。中にリピーター・グループがあるものはまだ）。
* `wp sc-acf switch-to-free` は、フレキシブルコンテンツ・クローン・ギャラリーが残っていても止まる。

= 0.8.4 =
* Fix: 行に値が無いサブフィールド（行を保存したあとで足した欄など）が NULL になっていた。ACF Pro と同じく acf_get_value() で読み、既定値を返す。

= 0.8.3 =
* Fix: `wp sc-acf convert` の比べ方。グループの中の空のリピーター（Pro は false、SC は []）を「値が変わった」と数えていた。

= 0.8.2 =
* New: オプション `sc_acf_extra_legacy_the_field` が 1 のとき、the_field() / the_sub_field() / [acf] の出力をエスケープしない（ACF 6.2.7 より前と同じ）。`wp sc-acf switch-to-free` は、切り替え元の ACF Pro が 6.2.7 より古ければ自動で 1 にする。無料版 ACF 6.8 に替えたら、リダイレクトページの `the_field('url')` の & が &amp; になってアフィリンクのパラメータが壊れたため。
* Fix: 行の中で値が null のサブフィールドがあると、get_field() の行にフィールドキーが残っていた。

= 0.8.1 =
* New: `wp sc-acf switch-to-free` を追加。ACF Pro の停止と無料版の有効化を 1 回の処理でやる（別々に打つと ACF が無い瞬間にサイトが 500 になるため）。リピーターが残っていれば止める。
* Fix: convert の値比較で、行が無いとき（Pro は false、SC は []）を同じとみなす。

= 0.8.0 =
* New: WP-CLI コマンド `wp sc-acf scan / convert / restore` を追加。ACF Pro の Repeater の定義を SC Repeater に書き換える（サブフィールドのキーはそのままなので値は触らない）。入れ子のリピーター・グループ内のリピーターも変換。変換前に触る投稿を控え（JSON）に書き出し、restore で元に戻せる。ACF Pro が有効なときは変換前後の get_field() を全件比べる。

= 0.7.0 =
* New: SC Repeater・SC Flexible Content のサブフィールドに「ラジオボタン」「チェックボックス」「セレクト」「真/偽 (true_false)」「投稿オブジェクト」を置けるようにした。ACF Pro の Repeater 内で使っていたこれらの型を、値を入れ直さずに SC へ移すため。保存形式は ACF Pro と同じ。
* New: サブフィールド一覧で、上の型の行に型ごとの設定を表示する（選択肢・初期値・出力・並べ方・複数選択・未選択の許可・Select2 / スイッチの見た目・投稿タイプ）。設定のキーは ACF の各フィールドと同じ (`choices` / `default_value` / `return_format` / `layout` / `multiple` / `allow_null` / `ui` / `message` / `post_type`)。
* New: 新しく足した行・保存後に足したサブフィールドは、編集画面でサブフィールドの初期値を出す（ACF Pro と同じ）。
* Fix: 投稿オブジェクト・セレクト (Select2 の検索) のサブフィールドで、ACF の AJAX がサブフィールドを見つけられず候補が出ない問題に対応 (`includes/sub-field-lookup.php`)。

= 0.6.5 =
* New: SC Repeater のサブフィールドに「リピーター (入れ子)」と「グループ」を置けるようにした。保存形式は ACF Pro と同じ (`<repeater>_<i>_<sub>_<j>_<child>` / `<repeater>_<i>_<group>_<child>`) なので、ACF Pro の入れ子 Repeater・Repeater 内 Group のデータは、フィールドのタイプを sc_repeater に替えれば値を入れ直さずに読める。`have_rows()` / `get_sub_field()` の入れ子ループも、`get_field()` の配列もそのまま使える。
* New: フィールドグループ編集画面のサブフィールド一覧で、タイプが「リピーター (入れ子)」「グループ」の行に、その中のサブフィールド一覧を表示 (2 段まで)。PHP から登録する場合は段数の制限なし。
* New: SC Repeater に「レイアウト」設定 (表 / ブロック / 行) を追加。編集画面でのサブフィールドの並べ方を ACF Pro の Repeater と同じ 3 種類から選べる。入れ子のリピーター・グループにも個別に設定できる。未設定のフィールドは今までどおり「表」。
* New: `update_field()` で、行をサブフィールドの name をキーにした配列でも渡せるようにした (これまでは key のみ)。
* Fix: 行を減らして保存したとき・親の行ごと消したときに、入れ子の中の行のメタデータも一緒に削除する (`delete_value` を追加)。
* Note: SC Flexible Content のレイアウト内サブフィールドは今までどおり text / textarea / url / number / image のみ。

= 0.6.4 =
* Fix: 「行を追加」 / レイアウト追加で新しく増やした行の `id` と `label[for]` が `acf-field_xxx-__index__-field_yyy` のまま残り採番されない不具合を修正 (Repeater / Flexible Content 共通)。原因は PHP 側がテンプレート行を描画する際、`name` は `acf[field_xxx][__INDEX__][field_yyy]` と大文字のまま出力されるのに対し、`id` / `for` は ACF の `acf_idify()` が `strtolower()` を通すため `__index__` と小文字化されていたこと。JS 側は大文字の `__INDEX__` しか置換対象にしていなかったため、`name` だけが正しく採番され `id` / `for` が取り残されていた。`reindex()` の正規表現とテンプレート展開を大文字・小文字の両方にマッチするよう変更し、あわせて `idPrefix` の生成を `acf_idify()` と同じ (小文字化してからハイフン化) 実装に揃えた。
* Note: `name` 属性は元から正しく採番されていたため保存されるデータに影響はありません。症状はラベルをクリックしても入力欄にフォーカスが移らない・2 行以上追加すると DOM 上の id が重複する、という範囲に留まります。

= 0.6.3 =
* Fix: Group フィールドにネストした Repeater / Flexible Content が、保存すると管理画面上は空に戻って見える不具合を修正（フロント表示には反映されていた）。空に見える状態で行を追加して保存すると、既存行のデータが削除されてしまう問題も併発していた。原因は `class-sc-repeater.php` / `class-sc-flexible.php` の `render_field()` / `render_row()` / `render_instance()` が入力欄名を `acf[{$field['key']}]` のように自前で組み立てており、Group にネストされた際に `acf_prepare_field()` が用意する正しい入れ子パス（`$field['prefix']` 相当）を無視していたため。保存データが Group 側の期待する構造とズレ、`Group::load_value()` が常に空を読みに行く状態になっていた。両ファイルの入力欄名生成箇所を、自前組み立てではなく既に正しく前処理済みの `$field['name']` を使うように変更。

= 0.6.2 =
* Fix: Repeater 内の image サブフィールドで 「画像を追加」 ボタンを押してもメディアモーダルが開かない不具合を修正。`render_row()` で `acf_render_field()` を直接呼び出していたため、ACF の image コントローラが attach する `<div class="acf-field acf-field-image" data-type="image" ...>` ラッパが欠落していた。`acf_render_field_wrap()` 経由に変更し、append 時の `acf.do_action('append', $row)` で image / wysiwyg / select2 等のサブフィールドコントローラが正しく初期化されるようにした。Flexible Content 側は元から `acf_render_field_wrap()` を使っていたため変更なし。

= 0.6.1 =
* Fix: 0.6.0 で同梱した `plugin-update-checker` (PUC) のローダー (`load-v5p6.php`) と vendor 配下の Parsedown / PucReadmeParser が欠落しており、有効化済みサイトで `Fatal error: require(... load-v5p6.php): Failed to open stream` が発生していた問題を修正。PUC v5.6 を公式リリース zip ベースで丸ごと再同梱。
* Fix: `.gitignore` の `vendor/` ルールが `lib/plugin-update-checker/vendor/` まで無視していたため、negate ルール (`!lib/plugin-update-checker/vendor/`) を追加し PUC 内部 vendor をリポジトリに含めるよう修正。
* Note: 0.6.0 を手動アップロード済みのサイトは、本リリースを wp-admin → プラグイン → 「新規追加」 → 「プラグインのアップロード」 から zip で 1 度だけ上書きインストールすれば復旧。以降は PUC の更新通知で自動適用。

= 0.6.0 =
* Feat: GitHub Release ベースの自動アップデートに対応。`YahnisElsts/plugin-update-checker` v5.6 を `lib/plugin-update-checker/` に同梱し、`PucFactory::buildUpdateChecker()` でリポジトリを登録。今後 `vX.Y.Z` タグでリリースを切ると wp-admin の「更新通知」から差分適用できる。
* Note: Release アセット (zip) を有効化 (`enableReleaseAssets()`) しているため、GitHub Release に手動でビルド zip を添付した場合はそちらが優先される。添付が無い場合は tag からの自動 zipball にフォールバック。

= 0.5.2 =
* Feat: 行 / レイアウトのドラッグ並べ替えに対応 (Repeater は ≡ ハンドル、Flexible Content はヘッダー左の ≡ ハンドル)。jQuery UI sortable ベース。Flexible の ↑↓ ボタンはアクセシビリティのため併存。
* Fix: 行を並べ替えた直後に「更新」を押しても保存が走らなかった不具合を修正。原因は reindex 処理が `name` 属性のみ書き換えており、ACF がクライアント側 validation で参照する `id` / `label[for]` がずれてサブミットが silent に中断されていたため。`id` 属性は ACF が大括弧をハイフン化する形式 (`acf-field_xxx-0-…`) で書き換えるよう修正。
* Fix: ドラッグ中の helper 要素 (clone) から `id` 属性を除去し、duplicate-id 状態で wp.media / select2 等が helper にバインドされる問題を回避。
* Defensive: `update_value()` の入口で配列内の非配列要素を `array_filter( ..., 'is_array' )` で除去し、想定外のクライアント送信時にも壊れた行が書き込まれないように。
* 既知の制限: Repeater には ↑↓ ボタンが無いためキーボードのみで並べ替えできません (Flexible は併存)。次バージョンで対応予定。

= 0.5.1 =
* Fix: × ボタンで行を全削除しても、保存後に行が復活してしまう不具合を修正 (Repeater / Flexible Content 共通)。原因は 0 行送信時に `$_POST['acf'][<field_key>]` 自体が消え、`update_value()` が呼ばれず親メタが古いまま残るため。ACF Pro と同様の `acfcloneindex` 隠しフィールドを wrapper 直下に出力するように変更。

= 0.1.0 =
* Initial release: Repeater field (text sub-field, add/remove rows).
