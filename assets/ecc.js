/* Exotic Cars child: WhatsApp fallbacks, request form checks, date pairs, reveal on scroll. */
(function () {
	'use strict';
	var cfg = window.eccCfg || {};
	document.documentElement.classList.add('ecc-js');

	/* WhatsApp not set up yet: explain instead of opening a dead chat. */
	function toast(node) {
		var html = node;
		var t = document.querySelector('.ecc-toast');
		if (!t) {
			t = document.createElement('div');
			t.className = 'ecc-toast';
			t.setAttribute('role', 'status');
			document.body.appendChild(t);
		}
		t.textContent = '';
		t.appendChild(html);
		clearTimeout(t._h);
		t._h = setTimeout(function () { t.remove(); }, 6000);
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('[data-ecc-wa-off]');
		if (!a) { return; }
		e.preventDefault();
		var box = document.createDocumentFragment(), link = document.createElement('a');
		box.appendChild(document.createTextNode((cfg.missing || 'WhatsApp is not available yet.') + ' '));
		link.href = a.href;
		link.textContent = 'Contact page';
		box.appendChild(link);
		toast(box);
	});

	/* Return date always after the pick-up date. */
	function pairDates(from, to) {
		if (!from || !to) { return; }
		from.addEventListener('change', function () {
			if (!from.value) { return; }
			var d = new Date(from.value + 'T12:00:00');
			d.setDate(d.getDate() + 1);
			var next = d.toISOString().slice(0, 10);
			to.min = next;
			if (!to.value || to.value < next) { to.value = next; }
		});
	}
	[].forEach.call(document.querySelectorAll('.ecc-search'), function (f) {
		pairDates(f.querySelector('[name=from]'), f.querySelector('[name=to]'));
	});

	/* Request form: same rules as the server, with messages next to the fields. */
	var form = document.querySelector('[data-ecc-req]');
	if (form) {
		var $ = function (n) { return form.querySelector('[name="' + n + '"]'); };
		pairDates($('pickup_date'), $('return_date'));
		var today = new Date(); today.setHours(0, 0, 0, 0);
		function setErr(el, msg) {
			var p = el.closest('.ecc-f'), s = p.querySelector('.ecc-err');
			if (!msg) {
				el.removeAttribute('aria-invalid');
				if (s) { s.remove(); }
				return;
			}
			if (!s) {
				s = document.createElement('span');
				s.className = 'ecc-err';
				s.id = 'ecc-e-' + el.name;
				p.appendChild(s);
			}
			s.textContent = msg;
			el.setAttribute('aria-invalid', 'true');
			el.setAttribute('aria-describedby', s.id);
		}
		function check() {
			var bad = [], v = function (n) { return ($(n).value || '').trim(); };
			var rules = {
				name: v('name').length < 3 ? 'Please enter your full name.' : '',
				phone: !/^[0-9+()\s.\-]{8,30}$/.test(v('phone')) || v('phone').replace(/\D/g, '').length < 8 ? 'Please enter a valid phone number (8 to 15 digits).' : '',
				email: v('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v('email')) ? 'This email address does not look right.' : '',
				car: v('car') ? '' : 'Please choose a car.',
				pickup_date: !v('pickup_date') || new Date(v('pickup_date') + 'T12:00:00') < today ? 'Choose a pick-up date from today on.' : '',
				return_date: !v('return_date') || v('return_date') <= v('pickup_date') ? 'The return date must be after the pick-up date.' : '',
				pickup_location: v('pickup_location') ? '' : 'Please choose a pick-up location.'
			};
			Object.keys(rules).forEach(function (k) {
				setErr($(k), rules[k]);
				if (rules[k]) { bad.push($(k)); }
			});
			return bad;
		}
		form.addEventListener('submit', function (e) {
			var bad = check();
			if (bad.length) {
				e.preventDefault();
				bad[0].focus();
				return;
			}
			var b = form.querySelector('.ecc-submit');
			if (b) { b.setAttribute('aria-busy', 'true'); b.style.opacity = '.7'; }
		});
		form.addEventListener('change', function (e) {
			if (e.target.getAttribute('aria-invalid')) { check(); }
		});
	}

	/* Sections fade in once. */
	var secs = document.querySelectorAll('.ecc-sec2');
	if ('IntersectionObserver' in window && secs.length) {
		var io = new IntersectionObserver(function (es) {
			es.forEach(function (en) {
				if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
			});
		}, { rootMargin: '0px 0px -10% 0px' });
		[].forEach.call(secs, function (s) { io.observe(s); });
	} else {
		[].forEach.call(secs, function (s) { s.classList.add('is-in'); });
	}
})();
