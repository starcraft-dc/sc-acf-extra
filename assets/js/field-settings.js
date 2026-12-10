/**
 * SC ACF Repeater — sub-field manager (admin field-group edit screen).
 *
 * Handles Add/Remove rows in the sub-fields list shown inside the repeater
 * field's settings UI.
 */
(function ($) {
	'use strict';

	// A sub-fields list can sit inside a row of another list (nested repeater,
	// group), so an input name may hold several `[sub_fields][n]` segments, one
	// per level. Rewrite only the segment that belongs to the given level.
	function setIndexAtDepth(val, depth, i) {
		var seen = -1;
		return val.replace(/\[sub_fields\]\[(?:\d+|__INDEX__)\]/g, function (m) {
			seen++;
			return seen === depth ? '[sub_fields][' + i + ']' : m;
		});
	}

	function reindex($wrapper) {
		var depth = $wrapper.parents('.sc-sub-fields-row').length;
		$wrapper.find('> .sc-sub-fields-table > tbody > .sc-sub-fields-row').each(function (i) {
			var $row = $(this);
			$row.attr('data-index', i);
			$row.find('input, select, textarea').each(function () {
				var $el = $(this);
				['name', 'id'].forEach(function (attr) {
					var val = $el.attr(attr);
					if (!val) return;
					$el.attr(attr, setIndexAtDepth(val, depth, i));
				});
			});
			$row.find('.sc-sub-fields').filter(function () {
				return $(this).closest('.sc-sub-fields-row')[0] === $row[0];
			}).each(function () { reindex($(this)); });
		});
	}

	// Renumber from the outermost list down: a row added to a nested list comes
	// from a <template> whose outer indexes may be outdated.
	function reindexAll($wrapper) {
		var $outer = $wrapper.parents('.sc-sub-fields');
		reindex($outer.length ? $outer.last() : $wrapper);
	}

	$(document).on('click', '.sc-sub-fields-add', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-sub-fields');
		var tmpl = $wrapper.find('> .sc-sub-fields-row-template').html();
		var nextIndex = $wrapper.find('> .sc-sub-fields-table > tbody > .sc-sub-fields-row').length;
		var html = tmpl.replace(/__INDEX__/g, nextIndex);
		$wrapper.find('> .sc-sub-fields-table > tbody').append(html);
		reindexAll($wrapper);
	});

	$(document).on('click', '.sc-sub-fields-remove', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-sub-fields');
		$(this).closest('.sc-sub-fields-row').remove();
		reindexAll($wrapper);
	});

	// Sync the row's data-type attribute with the selected type so the
	// "image only" controls (return_format) show/hide via CSS.
	$(document).on('change', '.sc-sub-fields-type', function () {
		var $row = $(this).closest('.sc-sub-fields-row');
		var type = $(this).val();
		$row.attr('data-type', type);
		// Layout starts from the type's own default: group = block, repeater = table.
		if (type === 'group' || type === 'sc_repeater') {
			$row.find('> td > .sc-sub-fields-nested-only > select[name$="[layout]"]').val(type === 'group' ? 'block' : 'table');
		}
	});

	// ----- Flexible Content: layouts list manager -----

	function reindexLayouts($wrapper) {
		$wrapper.find('> .sc-layouts-list > .sc-layout-block').each(function (i) {
			var $block = $(this);
			$block.attr('data-index', i);
			$block.find('.sc-layout-index').text('#' + (i + 1));
			$block.find('input, select, textarea').each(function () {
				var $el = $(this);
				['name', 'id'].forEach(function (attr) {
					var val = $el.attr(attr);
					if (!val) return;
					$el.attr(attr, val.replace(/(\[layouts\])\[(?:\d+|__INDEX__)\]/, '$1[' + i + ']'));
				});
			});
		});
	}

	$(document).on('click', '.sc-layouts-add', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-layouts');
		var tmpl = $wrapper.find('> .sc-layouts-block-template').html();
		var nextIndex = $wrapper.find('> .sc-layouts-list > .sc-layout-block').length;
		var html = tmpl.replace(/__INDEX__/g, nextIndex);
		$wrapper.find('> .sc-layouts-list').append(html);
		reindexLayouts($wrapper);
	});

	$(document).on('click', '.sc-layout-remove', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-layouts');
		$(this).closest('.sc-layout-block').remove();
		reindexLayouts($wrapper);
	});
})(jQuery);
