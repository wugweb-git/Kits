// Runs the Amplitude tag's inline code (argv[2]: a file holding it) in a bare JavaScript context, in each order the consent
// block may produce, and prints "ok   name" or "FAIL name" lines. Node only; no browser, no network, no Amplitude.
'use strict';
const fs = require('fs');
const vm = require('vm');
const code = fs.readFileSync(process.argv[2], 'utf8');
let failures = 0;
const check = (cond, name) => { console.log((cond ? 'ok   ' : 'FAIL ') + name); if (!cond) failures++; };

// A fresh page: a document that records listeners, a loader element (or none), timers that run only when told to.
function page({ loader }) {
	const log = { init: [], track: [], add: 0 };
	const timers = [];
	const listeners = [];
	const loaderHandlers = [];
	const el = loader ? { addEventListener: (t, fn) => { if (t === 'load') loaderHandlers.push(fn); } } : null;
	const ctx = {
		document: {
			addEventListener: (t) => listeners.push(t),
			querySelector: (sel) => (sel === 'script[data-insightweb-amplitude="loader"]' ? el : null),
		},
		location: { pathname: '/', host: 'example.test' },
		setInterval: (fn) => { timers.push({ fn, on: true }); return timers.length; },
		clearInterval: (id) => { if (timers[id - 1]) timers[id - 1].on = false; },
	};
	ctx.window = ctx;
	const sdk = () => ({
		init: (k, o) => log.init.push([k, o]),
		track: (n, p) => log.track.push([n, p === undefined ? null : p]),
		add: () => { log.add++; },
	});
	return {
		ctx, log, listeners, timers,
		run: () => vm.runInNewContext(code, ctx),
		arrive: () => { ctx.amplitude = sdk(); },
		fireLoad: () => loaderHandlers.slice().forEach((f) => f()),
		tick: (n = 1) => { for (let i = 0; i < n; i++) timers.filter((t) => t.on).forEach((t) => t.fn()); },
		pv: () => log.track.filter((t) => t[0] === 'Page Viewed').length,
		live: () => timers.filter((t) => t.on).length,
	};
}
const once = (p, name) => {
	check(p.log.init.length === 1, name + ': exactly one init');
	check(p.pv() === 1, name + ': exactly one Page Viewed');
	check(p.listeners.filter((t) => t === 'click').length === 1 && p.listeners.filter((t) => t === 'submit').length === 1, name + ': one click and one submit listener');
};

// 1. The script is already there: set-up runs at once.
{ const p = page({ loader: true }); p.arrive(); p.run(); once(p, 'SDK first'); check(p.timers.length === 0, 'SDK first: no timer is started'); }

// 2. The inline block runs before the loader has finished: nothing yet, then the load event does it.
{ const p = page({ loader: true }); p.run();
  check(p.log.init.length === 0 && p.listeners.length === 0, 'inline first: nothing happens before the SDK exists');
  p.arrive(); p.fireLoad(); once(p, 'inline first, load event');
  p.fireLoad(); p.tick(3); once(p, 'inline first, load event again and timer ticks'); }

// 3. The inline block runs first and the timer notices the SDK before any load event.
{ const p = page({ loader: true }); p.run(); p.arrive(); p.tick(); once(p, 'inline first, timer'); p.fireLoad(); p.tick(5); once(p, 'inline first, timer then late load event'); check(p.live() === 0, 'inline first, timer: the timer is stopped'); }

// 4. No loader element can be found: the timer alone catches the SDK.
{ const p = page({ loader: false }); p.run(); p.tick(4); check(p.log.init.length === 0, 'no loader: still waiting'); p.arrive(); p.tick(); once(p, 'no loader, SDK arrives later'); }

// 5. The SDK never arrives (blocked, offline): the wait is bounded, nothing runs, nothing throws.
{ const p = page({ loader: true }); p.run(); p.tick(60);
  check(p.log.init.length === 0 && p.listeners.length === 0, 'never arrives: no init and no listeners');
  check(p.live() === 0, 'never arrives: the timer stops by itself');
  let threw = false; try { p.fireLoad(); p.tick(); } catch (e) { threw = true; } check(!threw, 'never arrives: a later event does not throw'); }

// 6. init throws: caught, no Page Viewed, no listeners, no second attempt.
{ const p = page({ loader: true }); p.arrive(); p.ctx.amplitude.init = () => { throw new Error('boom'); }; let threw = false;
  try { p.run(); p.fireLoad(); p.tick(); } catch (e) { threw = true; }
  check(!threw && p.pv() === 0 && p.listeners.length === 0, 'init throws: caught, no page view, no listeners'); }

// 7. Replay is added only when the script provides it, and before the init.
{ const p = page({ loader: true }); p.run(); p.arrive(); p.ctx.sessionReplay = { plugin: () => ({}) }; p.fireLoad(); check(p.log.add === 1 && p.log.init.length === 1, 'replay present: added once, init once'); }
{ const p = page({ loader: true }); p.run(); p.arrive(); p.fireLoad(); check(p.log.add === 0, 'replay absent: not added'); }

console.log(failures ? '\n' + failures + ' FAILED' : '\nAll passed');
process.exit(failures ? 1 : 0);
