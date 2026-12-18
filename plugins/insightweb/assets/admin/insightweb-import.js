/* InsightWeb Import screen: reads the text of a PDF in the browser, so a PDF export (for example Semrush's) can go through
 * the same preview as a CSV. The PDF never leaves the computer: PDF.js is bundled with the plugin
 * (assets/admin/pdfjs, Apache License 2.0), nothing is fetched from anywhere, and the server only gets the text that
 * lands in the paste box. Plain JavaScript, no library besides PDF.js. */
(function () {
	'use strict';
	var form = document.getElementById('insightweb-import-form');
	if (!form) { return; }
	var file = document.getElementById('insightweb-import-file');
	var paste = document.getElementById('insightweb-import-paste');
	var status = document.getElementById('insightweb-import-status');
	var MAX_PAGES = 150;
	var MAX_CHARS = parseInt(form.getAttribute('data-max') || '2097152', 10);
	var T = {
		reading: 'Reading the PDF in your browser…',
		done: 'Read %p pages and %l lines of text. Press Preview to check how it reads.',
		empty: 'No text was found in this PDF (it may be a scan). Export a CSV from the tool, or paste the rows.',
		fail: 'This PDF could not be read here. Export a CSV from the tool, or paste the rows.',
		big: 'This file is larger than 2 MB. Split it, or send the columns you need.',
		long: 'The PDF has more than %n pages: only the first %n were read.'
	};
	try { var own = JSON.parse(form.getAttribute('data-text') || '{}'); Object.keys(own).forEach(function (k) { if (own[k]) { T[k] = own[k]; } }); } catch (e) { /* the English text stays */ }
	function say(msg) { if (status) { status.textContent = msg; } }
	function fmt(s, o) { return s.replace(/%(\w)/g, function (m, k) { return o[k] !== undefined ? o[k] : m; }); }

	// The text items of a page as lines: items on one baseline are one line, wide gaps become tabs (table columns).
	function lines(items) {
		var rows = [];
		items.forEach(function (it) {
			if (!it.str || !it.str.trim() || !it.transform) { return; } // PDF.js adds blank items between far-apart words: the gap is worked out here instead
			var y = it.transform[5], x = it.transform[4], row = null, i;
			for (i = 0; i < rows.length; i++) { if (Math.abs(rows[i].y - y) < 3) { row = rows[i]; break; } }
			if (!row) { row = { y: y, cells: [] }; rows.push(row); }
			row.cells.push({ x: x, w: it.width || 0, s: it.str });
		});
		rows.sort(function (a, b) { return b.y - a.y; });
		return rows.map(function (row) {
			row.cells.sort(function (a, b) { return a.x - b.x; });
			var out = '', end = null;
			row.cells.forEach(function (c) {
				if (end !== null) {
					var gap = c.x - end;
					out += gap > 9 ? '\t' : (gap > 1.5 && !/\s$/.test(out) && !/^\s/.test(c.s) ? ' ' : '');
				}
				out += c.s;
				end = c.x + c.w;
			});
			return out.replace(/ {2,}/g, '\t').replace(/[ \t]+$/, ''); // wide runs of spaces are column gaps too
		}).filter(function (l) { return l.trim() !== ''; });
	}

	function readPdf(f) {
		say(T.reading);
		var lib = form.getAttribute('data-insightweb-lib'), worker = form.getAttribute('data-insightweb-worker');
		return f.arrayBuffer().then(function (buf) {
			return import(lib).then(function (pdfjs) {
				pdfjs.GlobalWorkerOptions.workerSrc = worker;
				return pdfjs.getDocument({ data: buf, isEvalSupported: false }).promise;
			});
		}).then(function (doc) {
			var n = Math.min(doc.numPages, MAX_PAGES), all = [], p = Promise.resolve();
			for (var i = 1; i <= n; i++) {
				(function (num) {
					p = p.then(function () { return doc.getPage(num); }).then(function (page) { return page.getTextContent(); }).then(function (tc) {
						all = all.concat(lines(tc.items));
					});
				})(i);
			}
			return p.then(function () { return { pages: n, total: doc.numPages, lines: all }; });
		});
	}

	file.addEventListener('change', function () {
		var f = file.files && file.files[0];
		if (!f) { return; }
		var isPdf = /\.pdf$/i.test(f.name) || f.type === 'application/pdf';
		if (!isPdf) {
			if (f.size > MAX_CHARS) { say(T.big); file.value = ''; } else { say(''); }
			return;
		}
		readPdf(f).then(function (r) {
			var text = r.lines.join('\n');
			if (text.replace(/\s/g, '').length < 20) { say(T.empty); return; }
			if (text.length > MAX_CHARS) { text = text.slice(0, MAX_CHARS); }
			paste.value = text;
			file.value = ''; // the server gets the text, not the PDF
			say(fmt(T.done, { p: r.pages, l: r.lines.length }) + (r.total > r.pages ? ' ' + fmt(T.long, { n: r.pages }) : ''));
		}).catch(function () { say(T.fail); });
	});
})();
