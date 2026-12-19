/*
 * Kits Core navigation bar (includes/tab-nav.php, kits_ui_tab_nav_html()).
 *
 * The Menu (a narrow screen, where the tabs do not fit on the bar) opens and closes from its button; Escape or a click outside
 * closes it, and Escape returns focus to the button. With no script the tabs stay on the bar, wrapped onto a second line.
 * Kits Core's tabs have no drop-downs: every tab is one link.
 */
( function () {
	'use strict';
	var d = document;
	function nav() {
		var bar = d.querySelector('.kits-topnav');
		if (!bar) { return; }
		var btn = bar.querySelector('.kits-topnav__toggle');
		bar.classList.add('is-js');
		function setMenu(open) { bar.classList.toggle('is-open', open); if (btn) { btn.setAttribute('aria-expanded', open ? 'true' : 'false'); } }
		if (btn) { btn.addEventListener('click', function () { setMenu(!bar.classList.contains('is-open')); }); }
		d.addEventListener('click', function (e) {
			if (bar.classList.contains('is-open') && !bar.contains(e.target)) { setMenu(false); }
		});
		d.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && bar.classList.contains('is-open')) { setMenu(false); if (btn) { btn.focus(); } }
		});
	}
	if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', nav); } else { nav(); }
}() );
