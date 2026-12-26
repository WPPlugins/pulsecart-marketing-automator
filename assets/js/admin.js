/* PulseCart Marketing Automator — admin JS. Lightweight, vanilla, no build step. Loaded deferred. */
(function () {
	'use strict';

	// Destructive forms carry their question in data-pulsecart-confirm.
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || !form.getAttribute) {
			return;
		}
		var question = form.getAttribute('data-pulsecart-confirm');
		if (question && !window.confirm(question)) {
			event.preventDefault();
		}
	});

	// A filter select that applies itself. Its Filter button is only for browsers without scripts.
	document.querySelectorAll('select[data-pulsecart-autosubmit]').forEach(function (select) {
		select.addEventListener('change', function () {
			if (select.form) {
				select.form.submit();
			}
		});
	});
	document.querySelectorAll('[data-pulsecart-nojs]').forEach(function (element) {
		element.hidden = true;
	});

	// Workflow form: show only the settings of the chosen trigger, and send only those.
	var trigger = document.getElementById('pulsecart-trigger');
	if (trigger) {
		var showTriggerFields = function () {
			document.querySelectorAll('[data-pulsecart-trigger-fields]').forEach(function (box) {
				var on = box.getAttribute('data-pulsecart-trigger-fields') === trigger.value;
				box.hidden = !on;
				box.querySelectorAll('input, select, textarea').forEach(function (field) {
					field.disabled = !on;
				});
			});
		};
		trigger.addEventListener('change', showTriggerFields);
		showTriggerFields();
	}
})();
