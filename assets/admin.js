/* Pimenta Events – Backend: Bildauswahl aus der Mediathek und wiederholbare Zeilen. */
(function ($) {
	'use strict';

	// Bild aus der Mediathek wählen.
	$(document).on('click', '.chili-ev-media-pick', function (e) {
		e.preventDefault();
		var box = $(this).closest('.chili-ev-media');
		if (!window.wp || !wp.media) {
			return;
		}
		var frame = wp.media({ title: 'Bild wählen', library: { type: 'image' }, multiple: false, button: { text: 'Übernehmen' } });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var src = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
			box.find('input[type=hidden]').val(a.id);
			box.find('.chili-ev-media-img').attr('src', src).prop('hidden', false);
			box.find('.chili-ev-media-clear').prop('hidden', false);
		});
		frame.open();
	});
	$(document).on('click', '.chili-ev-media-clear', function (e) {
		e.preventDefault();
		var box = $(this).closest('.chili-ev-media');
		box.find('input[type=hidden]').val('0');
		box.find('.chili-ev-media-img').attr('src', '').prop('hidden', true);
		$(this).prop('hidden', true);
	});

	// Wiederholbare Zeilen: Knopf mit data-tpl (ID der Vorlage), data-target (ID des tbody), data-next (Zähler).
	function addRow(btn, tplId, targetId) {
		var tpl = document.getElementById(tplId);
		var target = document.getElementById(targetId);
		if (!tpl || !target) {
			return;
		}
		var next = parseInt(btn.getAttribute('data-next'), 10) || 0;
		var holder = document.createElement('tbody');
		holder.innerHTML = tpl.innerHTML.replace(/__i__/g, String(next));
		while (holder.firstElementChild) {
			target.appendChild(holder.firstElementChild);
		}
		btn.setAttribute('data-next', String(next + 1));
		var first = target.lastElementChild ? target.lastElementChild.querySelector('input,select,textarea') : null;
		if (first) {
			first.focus();
		}
	}
	$(document).on('click', '#chili-ev-prog-add', function (e) {
		e.preventDefault();
		addRow(this, 'chili-ev-prog-tpl', 'chili-ev-prog-body');
	});
	$(document).on('click', '.chili-ev-rep-add', function (e) {
		e.preventDefault();
		addRow(this, this.getAttribute('data-tpl'), this.getAttribute('data-target'));
	});
	$(document).on('click', '.chili-ev-prog-del, .chili-ev-rep-del', function (e) {
		e.preventDefault();
		$(this).closest('tr').remove();
	});
})(jQuery);
