/*
 * Recommendations (phase 2, commit 5). A row opens its item in the inspector without a reload, and the address follows.
 * Focus goes to the inspector heading; Escape and Back return it to the row. A decision shows at once, with Undo for ten
 * seconds; the other actions wait for the server. After a decision, the next row is opened. Every action still works
 * without this script: each row and control is a link or a form the server answers.
 */
( function () {
	'use strict';
	var d = document, w = window, UNDO_MS = 10000;
	var toastEl = null, toastTimer = null, toastLeft = 0, toastAt = 0;

	function screen() { return d.querySelector('.insightweb-rec-screen'); }
	function inspector() { return d.getElementById('insightweb-insp'); }
	function recOf(url) {
		try { return new URL(url, w.location.href).searchParams.get('rec') || ''; } catch (e) { return ''; }
	}
	function sameScreen(href) {
		try {
			var u = new URL(href, w.location.href), here = new URL(w.location.href);
			return u.pathname === here.pathname && u.searchParams.get('page') === here.searchParams.get('page') && u.searchParams.get('tab') === here.searchParams.get('tab');
		} catch (e) { return false; }
	}
	function parse(text) { return new w.DOMParser().parseFromString(text, 'text/html'); }

	// Replaces the screen and the notices above it with the ones in a parsed page. False when the page has no screen.
	function swap(doc) {
		var next = doc.querySelector('.insightweb-rec-screen'), cur = screen();
		if (!next || !cur) { return false; }
		var old = d.querySelectorAll('.notice.inline');
		for (var i = 0; i < old.length; i++) { old[i].parentNode.removeChild(old[i]); }
		var fresh = doc.querySelectorAll('.notice.inline');
		for (var j = 0; j < fresh.length; j++) { cur.parentNode.insertBefore(d.importNode(fresh[j], true), cur); }
		cur.parentNode.replaceChild(d.importNode(next, true), cur);
		return true;
	}
	function focusHeading() { var h = d.getElementById('insightweb-insp-h'); if (h && h.focus) { h.focus(); } }
	function focusRow(id) {
		var a = id ? d.querySelector('#insightweb-rec-' + id + ' .insightweb-rec-row__link') : null;
		if (a && a.focus) { a.focus(); }
	}
	function busy(on) { var a = inspector(); if (a) { if (on) { a.setAttribute('aria-busy', 'true'); } else { a.removeAttribute('aria-busy'); } } }

	// Fetches a page of this screen. Resolves with the parsed page and its final address (after any redirect).
	function get(url) {
		return fetch(url, { credentials: 'same-origin' }).then(function (r) {
			if (!r.ok) { throw new Error('status ' + r.status); }
			return r.text().then(function (t) { return { doc: parse(t), url: r.url || url }; });
		});
	}
	function post(form, extra) {
		var fd = new FormData(form);
		if (extra) { fd.set(extra.name, extra.value); }
		return fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
			if (!r.ok) { throw new Error('status ' + r.status); }
			return r.text().then(function (t) { return { doc: parse(t), url: r.url || form.action }; });
		});
	}

	function open(href, push) {
		return get(href).then(function (res) {
			if (!swap(res.doc)) { w.location.assign(href); return; }
			if (push) { w.history.pushState({ iwRec: 1 }, '', res.url); }
			focusHeading();
		}).catch(function () { w.location.assign(href); });
	}
	function close(href) {
		var id = recOf(w.location.href);
		return get(href).then(function (res) {
			if (!swap(res.doc)) { w.location.assign(href); return; }
			w.history.pushState({ iwRec: 0 }, '', res.url);
			focusRow(id);
		}).catch(function () { w.location.assign(href); });
	}

	// The undo toast: one at a time, ten seconds, paused while the pointer or the keyboard is on it.
	function hideToast() {
		if (toastTimer) { w.clearTimeout(toastTimer); toastTimer = null; }
		if (toastEl && toastEl.parentNode) { toastEl.parentNode.removeChild(toastEl); }
		toastEl = null;
	}
	function startToastTimer() {
		toastAt = Date.now();
		toastTimer = w.setTimeout(hideToast, toastLeft);
	}
	function pauseToast() {
		if (!toastTimer) { return; }
		w.clearTimeout(toastTimer); toastTimer = null;
		toastLeft = Math.max(0, toastLeft - (Date.now() - toastAt));
	}
	function showToast(text, undo) {
		hideToast();
		var box = d.createElement('div');
		box.className = 'insightweb-rec-toast';
		box.setAttribute('role', 'status');
		var p = d.createElement('p');
		p.textContent = text;
		box.appendChild(p);
		if (undo) {
			var b = d.createElement('button');
			b.type = 'button';
			b.className = 'button insightweb-btn';
			b.textContent = 'Undo';
			b.addEventListener('click', function () { hideToast(); undo(); });
			box.appendChild(b);
		}
		box.addEventListener('mouseenter', pauseToast);
		box.addEventListener('mouseleave', function () { if (!box.contains(d.activeElement)) { if (toastEl === box) { toastLeft = Math.max(toastLeft, 1000); startToastTimer(); } } });
		box.addEventListener('focusin', pauseToast);
		box.addEventListener('focusout', function () { if (toastEl === box && !box.matches(':hover')) { toastLeft = Math.max(toastLeft, 1000); startToastTimer(); } });
		d.body.appendChild(box);
		toastEl = box;
		toastLeft = undo ? UNDO_MS : 6000;
		startToastTimer();
	}

	// The decision segments: one of the four is pressed.
	function segments(form) { return form.querySelectorAll('button[name="decision"][aria-pressed]'); }
	function press(form, value) {
		var s = segments(form);
		for (var i = 0; i < s.length; i++) { s[i].setAttribute('aria-pressed', s[i].value === value ? 'true' : 'false'); }
	}
	function pressed(form) {
		var s = segments(form);
		for (var i = 0; i < s.length; i++) { if (s[i].getAttribute('aria-pressed') === 'true') { return s[i].value; } }
		return '';
	}
	function field(form, name) { var f = form.querySelector('[name="' + name + '"]'); return f ? f.value : ''; }
	function noticeError(doc) { var n = doc.querySelector('.notice-error'); return n ? n.textContent.replace(/\s+/g, ' ').trim() : ''; }
	function itemTitle() { var h = d.getElementById('insightweb-insp-h'); return h ? h.textContent.trim() : ''; }
	function rowIndex(id) {
		var rows = d.querySelectorAll('.insightweb-rec-row');
		for (var i = 0; i < rows.length; i++) { if (rows[i].id === 'insightweb-rec-' + id) { return i; } }
		return -1;
	}

	// Opens the row after the one just acted on when it is still listed; otherwise the row that took its place.
	function openNext(id, index) {
		var rows = d.querySelectorAll('.insightweb-rec-row');
		if (!rows.length) { focusHeading(); return; }
		var at = -1;
		for (var i = 0; i < rows.length; i++) { if (rows[i].id === 'insightweb-rec-' + id) { at = i + 1; break; } }
		if (at < 0) { at = Math.min(Math.max(index, 0), rows.length - 1); }
		at = Math.min(at, rows.length - 1);
		var a = rows[at].querySelector('a.insightweb-rec-row__link');
		if (a) { open(a.href, true); }
	}

	// A decision is set at once. On failure the segments go back and the reason is shown.
	function decide(form, sub) {
		var id = field(form, 'rec'), value = sub.value, prev = pressed(form), index = rowIndex(id), title = itemTitle();
		// Hold needs a reason: with none, focus the reason field and post nothing.
		if (value === 'hold' && '' === field(form, 'hold_reason').trim()) {
			var reason = form.querySelector('[name="hold_reason"]');
			if (reason && reason.focus) { reason.focus(); }
			return;
		}
		var base = {};
		var entries = new FormData(form).entries(), e = entries.next();
		while (!e.done) { if (e.value[0] !== 'decision') { base[e.value[0]] = e.value[1]; } e = entries.next(); }
		press(form, value);
		busy(true);
		post(form, { name: 'decision', value: value }).then(function (res) {
			busy(false);
			var err = noticeError(res.doc);
			if (err) { press(form, prev); showToast(err, null); return; }
			swap(res.doc);
			w.history.replaceState(w.history.state, '', res.url);
			var label = sub.textContent.trim();
			var undo = function () {
				var fd = new FormData();
				for (var k in base) { if (Object.prototype.hasOwnProperty.call(base, k)) { fd.append(k, base[k]); } }
				fd.append('decision', prev || 'none');
				busy(true);
				fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.text().then(function (t) { return { doc: parse(t), url: r.url || form.action }; }); }).then(function (res2) {
					busy(false);
					var e2 = noticeError(res2.doc);
					if (e2) { showToast(e2, null); return; }
					swap(res2.doc);
					w.history.replaceState(w.history.state, '', res2.url);
				}).catch(function () { busy(false); showToast('Could not undo. The decision stands.', null); });
			};
			showToast(title + ': ' + label + '. Saved.', undo);
			openNext(id, index);
		}).catch(function () {
			busy(false);
			press(form, prev);
			showToast('Could not save the decision. Nothing changed.', null);
		});
	}

	// Done, reject, bundle, waits on and put back wait for the server (no optimistic change).
	function act(form, sub) {
		var id = field(form, 'rec'), kind = field(form, 'do'), index = rowIndex(id);
		busy(true);
		post(form, sub && sub.name ? { name: sub.name, value: sub.value } : null).then(function (res) {
			busy(false);
			var err = noticeError(res.doc);
			if (err) { showToast(err, null); return; }
			swap(res.doc);
			w.history.replaceState(w.history.state, '', res.url);
			if (kind === 'done' || kind === 'reject') { openNext(id, index); } else { focusHeading(); }
		}).catch(function () { busy(false); showToast('Could not save. Nothing changed.', null); });
	}

	d.addEventListener('click', function (ev) {
		if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) { return; }
		var t = ev.target;
		if (!t || !t.closest) { return; }
		var row = t.closest('a.insightweb-rec-row__link');
		if (row && sameScreen(row.href)) { ev.preventDefault(); open(row.href, true); return; }
		var back = t.closest('.insightweb-rec-insp__back a');
		if (back) { ev.preventDefault(); close(back.href); return; }
		var inner = t.closest('.insightweb-rec-insp a');
		if (inner && sameScreen(inner.href)) { ev.preventDefault(); open(inner.href, true); }
	});

	d.addEventListener('submit', function (ev) {
		var form = ev.target, insp = inspector();
		if (!insp || !form || !insp.contains(form) || !form.querySelector('input[name="action"][value="insightweb_rec_act"]')) { return; }
		ev.preventDefault();
		var sub = ev.submitter || null;
		if (field(form, 'do') === 'decide') { decide(form, sub && sub.name === 'decision' ? sub : form.querySelector('button[name="decision"]')); return; }
		act(form, sub);
	});

	d.addEventListener('keydown', function (ev) {
		if (ev.key !== 'Escape') { return; }
		var insp = inspector(), back = d.querySelector('.insightweb-rec-insp__back a');
		if (insp && back && insp.contains(d.activeElement)) { ev.preventDefault(); close(back.href); }
	});

	w.addEventListener('popstate', function () {
		var href = w.location.href;
		if (!screen()) { w.location.reload(); return; }
		get(href).then(function (res) {
			if (!swap(res.doc)) { w.location.reload(); return; }
			if (recOf(href)) { focusHeading(); }
		}).catch(function () { w.location.reload(); });
	});
}() );
