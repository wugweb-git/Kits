# Minimal UI

The plugins' admin HTML and CSS, for reviewing the UI outside WordPress.

- `<plugin>/css/`: copies of the plugin's CSS files (from `plugins/<plugin>/assets/`).
- `insightweb/showcase.html`: a hand-made sample of buttons, pills, notices, fields and cards (its own class names, loading `css/admin.css` for the tokens).
- `<plugin>/pages/`: each admin page as rendered on the test site (test.wugweb.com, test data), saved on 1 Dec 2026, linked to `../css/admin.css`. Nonces are blanked.

Pages exist for InsightWeb (every tab), RankWeb and SourceWeb. DirectoryWeb, MailWeb and PlanWeb are not on the test site, so they have CSS only.

WordPress's own admin CSS is not included, so core buttons, tables and form defaults look plainer than in WordPress. These are copies: they do not update when the plugins change.
