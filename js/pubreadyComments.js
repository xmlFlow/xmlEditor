/**
 * js/pubreadyComments.js
 *
 * Progressive enhancement for templates/pubreadyComments.tpl; the page works
 * without it. Adds Cancel to the reply/resolve forms, keeps one form open per
 * comment and moves focus into an opened form.
 *
 * The backend's Vue app re-renders the page after load, so every listener
 * sits on the document, and the "JavaScript is on" flag on <html>.
 */
(function () {
	'use strict';
	document.documentElement.classList.add('xmlEditor-js');

	function closest(el, selector) {
		while (el && el.nodeType === 1) {
			if (el.matches(selector)) {
				return el;
			}
			el = el.parentElement;
		}
		return null;
	}

	// The form the user just opened; a form opened by the server (kept text
	// after an error) does not take the focus from the error notice.
	var opening = null;

	document.addEventListener('click', function (event) {
		var summary = closest(event.target, '.xmlEditor-pubready-page details.xmlEditor-action > summary');
		if (summary) {
			opening = summary.parentElement;
			return;
		}
		var cancel = closest(event.target, '.xmlEditor-pubready-page .xmlEditor-cancel');
		if (!cancel) {
			return;
		}
		var details = closest(cancel, 'details.xmlEditor-action');
		if (!details) {
			return;
		}
		details.open = false;
		var summary = details.querySelector('summary');
		if (summary) {
			summary.focus();
		}
	});

	// 'toggle' does not bubble: listen in the capture phase.
	document.addEventListener('toggle', function (event) {
		var details = event.target;
		if (!details || !details.matches || !details.matches('.xmlEditor-pubready-page details.xmlEditor-action') || !details.open) {
			return;
		}
		var footer = details.parentElement;
		if (footer) {
			Array.prototype.forEach.call(footer.querySelectorAll('details.xmlEditor-action[open]'), function (other) {
				if (other !== details) {
					other.open = false;
				}
			});
		}
		var field = details.querySelector('textarea');
		if (field && details === opening) {
			// With JavaScript the summary is hidden while open: focus must not stay on it.
			field.focus();
		}
		opening = null;
	}, true);
}());
