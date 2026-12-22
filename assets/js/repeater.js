/**
 * SC ACF Repeater — admin UI.
 *
 * Responsibilities:
 *   - Append a fresh row (from <template>) when Add Row is clicked
 *   - Remove a row (respects min)
 *   - Drag-to-sort rows via the ≡ handle (jQuery UI sortable)
 *   - Re-index input names AND ids after every row add/remove/reorder so ACF's
 *     client-side validation and label[for] pointers stay coherent
 */
(function ($) {
	'use strict';

	function escapeRegExp(str) {
		return str.replace(/[-.*+?^${}()|[\]\\]/g, '\\$&');
	}

	// Mirrors ACF's acf_idify(): strtolower() first, then brackets become dashes.
	// The lowercasing matters — it is why the PHP-rendered template carries
	// `__index__` in `id`/`for` while `name` still carries `__INDEX__`.
	function idify(str) {
		return str.toLowerCase().replace(/\]\[/g, '-').replace(/\[/g, '-').replace(/\]/g, '');
	}

	// Matches either a real numeric index or the template placeholder in either case.
	var INDEX_TOKEN = '(?:\\d+|__INDEX__|__index__)';

	// Two checked radios with the same name cannot coexist in one form: the
	// browser silently unchecks one of them. Names do collide for a moment while
	// rows are renumbered one by one, or when a row is inserted from a template
	// with an outdated index. Remember what was checked and put it back once
	// every name is unique again.
	function keepRadios($scope, change) {
		var $checked = $scope.find('input[type="radio"]:checked');
		change();
		$checked.prop('checked', true);
	}

	function reindex($wrapper) {
		var prefix = $wrapper.attr('data-input-prefix');
		if (!prefix) return;
		// `name` form: acf[field_xxx][0][field_yyy]
		var bracketPattern = new RegExp('(' + escapeRegExp(prefix) + ')\\[' + INDEX_TOKEN + '\\]');
		// `id` form: ACF replaces brackets with dashes: acf-field_xxx-0-field_yyy.
		// Rewrite the index that immediately follows the wrapper's dash-form prefix.
		var idPrefix = idify(prefix);
		var idPattern = new RegExp('(' + escapeRegExp(idPrefix) + ')-' + INDEX_TOKEN + '(?=[-"]|$)');

		$wrapper.find('> .sc-repeater-table > tbody > .sc-repeater-row').each(function (i) {
			var $row = $(this);
			$row.attr('data-index', i);
			$row.find('input, select, textarea, label').each(function () {
				var $el = $(this);
				var name = $el.attr('name');
				if (name) $el.attr('name', name.replace(bracketPattern, '$1[' + i + ']'));
				var id = $el.attr('id');
				if (id) $el.attr('id', id.replace(idPattern, '$1-' + i));
				var forAttr = $el.attr('for');
				if (forAttr) $el.attr('for', forAttr.replace(idPattern, '$1-' + i));
			});

			// Nested repeaters: their input prefix carries this row's index too,
			// so move it along, then let each one renumber its own rows.
			var $nested = $row.find('.sc-repeater');
			$nested.each(function () {
				var $n = $(this);
				var nestedPrefix = $n.attr('data-input-prefix');
				if (nestedPrefix) $n.attr('data-input-prefix', nestedPrefix.replace(bracketPattern, '$1[' + i + ']'));
			});
			$nested.filter(function () {
				return $(this).parent().closest('.sc-repeater-row')[0] === $row[0];
			}).each(function () { reindex($(this)); });
		});
	}

	// Renumber from the outermost repeater down. A row added to a nested
	// repeater comes from a <template> that may still carry an outdated index
	// of an outer row (templates are not rewritten when outer rows move), so
	// the outer levels have to be rewritten before the nested one.
	function reindexAll($wrapper) {
		// Inside an SC Flexible instance: let the flexible renumber first.
		var $flex = $wrapper.closest('.sc-flexible');
		if ($flex.length) $flex.trigger('sc-flexible-reindex');
		var $outer = $wrapper.parents('.sc-repeater');
		var $target = $outer.length ? $outer.last() : $wrapper;
		keepRadios($target, function () { reindex($target); });
	}

	function rowCount($wrapper) {
		return $wrapper.find('> .sc-repeater-table > tbody > .sc-repeater-row').length;
	}

	$(document).on('click', '.sc-repeater-add', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-repeater');
		var max = parseInt($wrapper.data('max'), 10) || 0;
		if (max > 0 && rowCount($wrapper) >= max) return;

		var template = $wrapper.find('> .sc-repeater-row-template').html();
		var nextIndex = rowCount($wrapper);
		var html = template.replace(/__INDEX__/gi, nextIndex);
		keepRadios($wrapper.closest('form'), function () {
			$wrapper.find('> .sc-repeater-table > tbody').append(html);
			reindexAll($wrapper);
		});

		// Let ACF wire up any complex sub-field types (image, select2, etc).
		if (typeof acf !== 'undefined' && acf.do_action) {
			acf.do_action('append', $wrapper.find('> .sc-repeater-table > tbody > .sc-repeater-row:last-child'));
		}
	});

	$(document).on('click', '.sc-repeater-remove-btn', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-repeater');
		var min = parseInt($wrapper.data('min'), 10) || 0;
		if (rowCount($wrapper) <= min) return;
		$(this).closest('.sc-repeater-row').remove();
		reindexAll($wrapper);
	});

	// Drag-to-sort. Idempotent — guards against double-init when ACF re-fires
	// 'append' after we already set up this wrapper.
	function initSortable($wrapper) {
		if ($wrapper.data('sc-sortable-init')) return;
		$wrapper.data('sc-sortable-init', true);
		$wrapper.find('> .sc-repeater-table > tbody').sortable({
			items: '> tr.sc-repeater-row',
			handle: '.sc-repeater-handle',
			placeholder: 'sc-repeater-sort-placeholder',
			forcePlaceholderSize: true,
			axis: 'y',
			tolerance: 'pointer',
			// <tr> drags collapse column widths by default; clone with fixed cell
			// widths so the drag image keeps the row's real shape.
			helper: function (e, tr) {
				var $orig = $(tr);
				var $helper = $orig.clone();
				// Duplicate ids on the floating helper would attract jQuery selectors
				// and (worse) wp.media / select2 bindings that key off `#id`.
				// Strip ids on the helper — they only need to exist on the live row.
				$helper.find('[id]').addBack('[id]').removeAttr('id');
				// Same for names: a checked radio in the helper would uncheck the
				// one in the live row, and the value would be saved as empty.
				$helper.find('[name]').removeAttr('name');
				$helper.children().each(function (i) {
					$(this).width($orig.children().eq(i).width());
				});
				return $helper;
			},
			update: function () { reindexAll($wrapper); }
		});
	}

	$(function () {
		$('.sc-repeater').each(function () { initSortable($(this)); });
	});

	if (typeof acf !== 'undefined' && acf.add_action) {
		acf.add_action('append', function ($el) {
			$el.find('.sc-repeater').addBack('.sc-repeater').each(function () { initSortable($(this)); });
		});
	}
})(jQuery);
