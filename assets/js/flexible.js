/**
 * SC Flexible Content — post-edit UI.
 *
 * Handles instance add (via layout dropdown), remove, ↑↓ reorder, and the
 * required input-name reindexing after every change.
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
		keepRadios($wrapper, function () { renumber($wrapper); });
	}

	function renumber($wrapper) {
		var prefix = $wrapper.attr('data-input-prefix');
		if (!prefix) return;
		// `name` form: acf[field_xxx][0][field_yyy]
		var bracketPattern = new RegExp('(' + escapeRegExp(prefix) + ')\\[' + INDEX_TOKEN + '\\]');
		// `id` form: ACF replaces brackets with dashes: acf-field_xxx-0-field_yyy.
		var idPrefix = idify(prefix);
		var idPattern = new RegExp('(' + escapeRegExp(idPrefix) + ')-' + INDEX_TOKEN + '(?=[-"]|$)');

		$wrapper.find('> .sc-flexible-instances > .sc-flexible-instance').each(function (i) {
			var $inst = $(this);
			$inst.attr('data-index', i);
			$inst.find('input, select, textarea, label').each(function () {
				var $el = $(this);
				var name = $el.attr('name');
				if (name) $el.attr('name', name.replace(bracketPattern, '$1[' + i + ']'));
				var id = $el.attr('id');
				if (id) $el.attr('id', id.replace(idPattern, '$1-' + i));
				var forAttr = $el.attr('for');
				if (forAttr) $el.attr('for', forAttr.replace(idPattern, '$1-' + i));
			});
			// Nested SC Repeaters carry this instance's index in their input
			// prefix (and their own rows must follow it).
			$inst.find('.sc-repeater').each(function () {
				var $n = $(this);
				var nestedPrefix = $n.attr('data-input-prefix');
				if (nestedPrefix) $n.attr('data-input-prefix', nestedPrefix.replace(bracketPattern, '$1[' + i + ']'));
			});
		});
	}

	// A nested SC Repeater asks for this before renumbering its own rows: a
	// row it adds comes from a <template> that may still carry an outdated
	// index of this instance.
	$(document).on('sc-flexible-reindex', '.sc-flexible', function (e) {
		if (e.target !== this) return;
		reindex($(this));
	});

	$(document).on('click', '.sc-flexible-add-btn', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-flexible');
		var $select = $wrapper.find('> .sc-flexible-controls > .sc-flexible-add-select');
		var layoutName = $select.val();
		if (!layoutName) return;

		var $template = $wrapper.find('> template.sc-flexible-layout-template[data-layout="' + layoutName + '"]');
		if (!$template.length) return;

		var nextIndex = $wrapper.find('> .sc-flexible-instances > .sc-flexible-instance').length;
		var html = $template.html().replace(/__INDEX__/gi, nextIndex);
		var $newInst = $(html);
		keepRadios($wrapper.closest('form'), function () {
			$wrapper.find('> .sc-flexible-instances').append($newInst);
			reindex($wrapper);
		});
		$select.val('');

		// Let ACF wire up any complex sub-field types (image, select2 etc.).
		if (typeof acf !== 'undefined' && acf.do_action) {
			acf.do_action('append', $newInst);
		}
	});

	$(document).on('click', '.sc-flexible-instance-remove', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-flexible');
		$(this).closest('.sc-flexible-instance').remove();
		reindex($wrapper);
	});

	$(document).on('click', '.sc-flexible-instance-up', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-flexible');
		var $inst = $(this).closest('.sc-flexible-instance');
		var $prev = $inst.prev('.sc-flexible-instance');
		if (!$prev.length) return;
		$inst.insertBefore($prev);
		reindex($wrapper);
	});

	$(document).on('click', '.sc-flexible-instance-down', function (e) {
		e.preventDefault();
		var $wrapper = $(this).closest('.sc-flexible');
		var $inst = $(this).closest('.sc-flexible-instance');
		var $next = $inst.next('.sc-flexible-instance');
		if (!$next.length) return;
		$inst.insertAfter($next);
		reindex($wrapper);
	});

	// Drag-to-sort via the ≡ handle in each instance header. ↑↓ buttons remain
	// for keyboard / touch accessibility.
	function initSortable($wrapper) {
		if ($wrapper.data('sc-sortable-init')) return;
		$wrapper.data('sc-sortable-init', true);
		$wrapper.find('> .sc-flexible-instances').sortable({
			items: '> .sc-flexible-instance',
			handle: '.sc-flexible-instance-handle',
			placeholder: 'sc-flexible-sort-placeholder',
			forcePlaceholderSize: true,
			axis: 'y',
			tolerance: 'pointer',
			update: function () { reindex($wrapper); }
		});
	}

	$(function () {
		$('.sc-flexible').each(function () { initSortable($(this)); });
	});

	if (typeof acf !== 'undefined' && acf.add_action) {
		acf.add_action('append', function ($el) {
			$el.find('.sc-flexible').addBack('.sc-flexible').each(function () { initSortable($(this)); });
		});
	}
})(jQuery);
