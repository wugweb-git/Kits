<?php
/**
 * The Skills tab's built-in entries (admin/pages/skills.php), written by hand from the code. Correct them here when
 * behaviour changes.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The built-in entries. */
function mailweb_skills_builtin(): array {
	return array(
		// ---------- inbox ----------
		array(
			'id'     => 'mailboxes_found',
			'group'  => 'inbox',
			'name'   => __( 'Finding the mailboxes', 'mailweb' ),
			'what'   => __( 'Asks the mail provider which mailboxes it can reach and remembers each one\'s address and ID. A mailbox keeps its short key, so saved secrets and settings stay with it. After a failed or empty answer it waits five minutes before asking again. Aliases are not listed by the provider, so you type them in Settings (alias = mailbox); they cannot be sent from.', 'mailweb' ),
			'why'    => __( 'The Inbox, the counts, the webhook and the FluentCRM feed all work per mailbox.', 'mailweb' ),
			'when'   => __( 'When the Mail API token is saved, and on an admin page while no mailbox is known yet.', 'mailweb' ),
			'reads'  => __( 'The mail provider\'s list of mailboxes.', 'mailweb' ),
			'writes' => __( 'The mailbox addresses and IDs (options mailweb_box_addresses and mailweb_box_ids), the aliases you type (mailweb_aliases), and which mailboxes may send and the default From (mailweb_mailboxes, mailweb_default_from).', 'mailweb' ),
			'sends'  => __( 'The mail provider (the Hostinger Mail API, or your IMAP server): one request, signed in with the token or the IMAP password.', 'mailweb' ),
			'code'   => 'includes/modules/inbox/mail-in.php',
		),
		array(
			'id'     => 'inbox_read',
			'group'  => 'inbox',
			'name'   => __( 'Inbox: list, read and search', 'mailweb' ),
			'what'   => __( 'Shows each mailbox\'s folders (Inbox, Sent, Archive, Spam, Trash and any others; Drafts are left out) with unread counts, 25 messages a page, newest first, with search. A message opens in a sandboxed frame without scripts; pictures from other sites stay off until you press Show pictures. Opening a message marks it read in webmail too. Attachments are downloaded through the site. When the site supplies its form messages through the filter mailweb_forms_source, they appear as a Website forms folder. Nothing from the mailbox is copied into WordPress.', 'mailweb' ),
			'why'    => __( 'Read the site\'s mail in WordPress and see the same mail, flags and folders as in webmail.', 'mailweb' ),
			'when'   => __( 'When someone with MailWeb access opens the Inbox or a message.', 'mailweb' ),
			'reads'  => __( 'The mailboxes, through the mail provider; the site\'s forms source when there is one.', 'mailweb' ),
			'writes' => __( 'A one-minute cache of each mailbox\'s folder list. No message text is stored.', 'mailweb' ),
			'sends'  => __( 'The mail provider: requests for the folders, the message list, one message, its attachments and the read flag. When you press Show pictures, your own browser loads that message\'s remote pictures from their sites.', 'mailweb' ),
			'code'   => 'includes/modules/inbox/inbox.php',
		),
		array(
			'id'     => 'inbox_actions',
			'group'  => 'inbox',
			'name'   => __( 'Inbox: archive, move, spam, trash, read and unread', 'mailweb' ),
			'what'   => __( 'Moves a message to Archive, another folder, Spam or back to the Inbox, puts it in Trash, or marks it read or unread, in the mailbox itself. Delete only moves to Trash: nothing is deleted for good from here. A website form message can be marked read or unread or moved to the WordPress Trash, where it can be restored.', 'mailweb' ),
			'why'    => __( 'Keep the mailboxes tidy without leaving WordPress.', 'mailweb' ),
			'when'   => __( 'When you press the button on a message. Every action checks a nonce.', 'mailweb' ),
			'reads'  => __( 'The message\'s mailbox and folder.', 'mailweb' ),
			'writes' => __( 'Nothing in WordPress except clearing the folder cache; the change is made in the mailbox.', 'mailweb' ),
			'sends'  => __( 'The mail provider: the move or flag request.', 'mailweb' ),
			'code'   => 'includes/modules/inbox/inbox.php',
		),
		array(
			'id'     => 'inbox_send',
			'group'  => 'inbox',
			'name'   => __( 'Reply, reply all, forward and new message', 'mailweb' ),
			'what'   => __( 'Sends from a mailbox that may send, with its display name and signature. With the Hostinger Mail API the message goes through the API, which keeps the thread and puts a copy in Sent; the original is marked read and flagged Answered or Forwarded. With IMAP it goes through the site\'s own sending (so Site sending applies) and a copy is added to Sent when that option is on. Attachments up to 10 MB in total; a forward carries the original\'s attachments. At most 30 messages an hour. The site\'s own links get campaign tags (utm_campaign=inbox). When the FluentCRM feed is on, each recipient\'s existing contact gets a note "Reply sent: <subject>" with the text.', 'mailweb' ),
			'why'    => __( 'Answer mail from WordPress without opening webmail.', 'mailweb' ),
			'when'   => __( 'When you press Send.', 'mailweb' ),
			'reads'  => __( 'The form, the files you upload, and the original message when replying or forwarding.', 'mailweb' ),
			'writes' => __( 'The send times of the last hour (option mailweb_send_log: times only, no addresses, subjects or text); FluentCRM notes when the feed is on.', 'mailweb' ),
			'sends'  => __( 'The mail provider: the message (recipients, subject, text and attachments) to be sent. With IMAP it leaves through the site\'s SMTP mailbox instead.', 'mailweb' ),
			'code'   => 'includes/modules/inbox/inbox.php',
		),
		array(
			'id'     => 'webhook',
			'group'  => 'inbox',
			'name'   => __( 'New-mail webhook', 'mailweb' ),
			'what'   => __( 'The mail provider calls POST /wp-json/mailweb/v1/mail-in when mail arrives. The request must carry one mailbox\'s webhook secret as "Authorization: Bearer"; anything else is refused. A delivery clears the cached counts and folder lists, notes when and to which mailbox mail last arrived, and starts the FluentCRM feed for that mailbox. Opening the address in a browser only answers "ready". Nothing from the mail is copied into WordPress.', 'mailweb' ),
			'why'    => __( 'Counts and the FluentCRM feed update as soon as mail arrives, not only on the next scheduled run.', 'mailweb' ),
			'when'   => __( 'Each time the mail provider sends a new-mail notice.', 'mailweb' ),
			'reads'  => __( 'The secret in the request, and each mailbox\'s saved (encrypted) webhook secret.', 'mailweb' ),
			'writes' => __( 'The time and mailbox of the last delivery (option mailweb_last); the caches are cleared.', 'mailweb' ),
			'sends'  => __( 'Nothing from the webhook itself. The FluentCRM feed it starts reads that mailbox.', 'mailweb' ),
			'code'   => 'includes/modules/inbox/mail-in.php',
		),
		array(
			'id'     => 'imap',
			'group'  => 'inbox',
			'name'   => __( 'Any IMAP mailbox as the mail provider', 'mailweb' ),
			'what'   => __( 'Settings → Mail provider chooses the Hostinger Mail API (a token) or any IMAP mailbox (server, port, TLS or STARTTLS, mailbox, password, keep a copy in Sent). Presets fill the server and port for Hostinger Mail, Gmail and Microsoft 365; nothing is chosen until you pick one. The IMAP connection is opened when a request needs it and closed at the end of that request. Until a provider is set up the screens say "Not connected" instead of showing an error.', 'mailweb' ),
			'why'    => __( 'Read and answer mail from a mailbox that is not on Hostinger.', 'mailweb' ),
			'when'   => __( 'Whenever a screen, a count or the feed needs mail, while IMAP is the chosen provider.', 'mailweb' ),
			'reads'  => __( 'The IMAP mailbox.', 'mailweb' ),
			'writes' => __( 'The provider choice (mailweb_provider_kind) and the IMAP settings (mailweb_imap). The password is stored encrypted, or read from MAILWEB_IMAP_PASSWORD in wp-config or the server environment, and never shown again.', 'mailweb' ),
			'sends'  => __( 'Your IMAP server: the mailbox name and password to sign in, then the folder, list, message and flag requests.', 'mailweb' ),
			'code'   => 'includes/integrations/imap/imap-settings.php',
		),

		// ---------- sending ----------
		array(
			'id'     => 'smtp',
			'group'  => 'sending',
			'name'   => __( 'Site email through your mailbox (SMTP)', 'mailweb' ),
			'what'   => __( 'Once a mailbox password is saved in Settings → Site sending (or set as MAILWEB_SMTP_PASSWORD in wp-config or the server environment), every email WordPress sends goes out through that mailbox over SMTP: port 465 with SSL, any other port with STARTTLS. The defaults are smtp.hostinger.com, port 465 and noreply@ the site\'s domain. Until a password is saved, WordPress sends the default way. "Send test email" sends one test to the site\'s admin address; without a password it is not sent.', 'mailweb' ),
			'why'    => __( 'Site email leaves from a real mailbox, so it is less likely to land in spam.', 'mailweb' ),
			'when'   => __( 'On every email WordPress sends; the test when you press it.', 'mailweb' ),
			'reads'  => __( 'The SMTP settings and password.', 'mailweb' ),
			'writes' => __( 'The SMTP settings (option mailweb_smtp), the password encrypted; the last test error for five minutes.', 'mailweb' ),
			'sends'  => __( 'Your SMTP server: the mailbox name and password, and each email (recipients, subject, text, attachments).', 'mailweb' ),
			'code'   => 'includes/modules/sending/smtp.php',
		),
		array(
			'id'     => 'force_from',
			'group'  => 'sending',
			'name'   => __( 'Force the From address', 'mailweb' ),
			'what'   => __( 'With "Force the From address" on, every email leaves with the sending mailbox as its From address and the site\'s name as the sender name. Off: WordPress and other plugins choose the From address. Off on a new install; on for a site that had MailWeb set up before version 3.3.4.', 'mailweb' ),
			'why'    => __( 'Mail servers refuse or flag email whose From address does not match the mailbox that sends it.', 'mailweb' ),
			'when'   => __( 'On every email, while the switch is on.', 'mailweb' ),
			'reads'  => __( 'The Site sending switches and the SMTP mailbox.', 'mailweb' ),
			'writes' => __( 'The switch (option mailweb_sending).', 'mailweb' ),
			'sends'  => __( 'Nothing beyond the email itself.', 'mailweb' ),
			'code'   => 'includes/modules/sending/smtp.php',
		),
		array(
			'id'     => 'stand_down',
			'group'  => 'sending',
			'name'   => __( 'Standing down for another SMTP plugin', 'mailweb' ),
			'what'   => __( 'While FluentSMTP, Post SMTP or WP Mail SMTP is active, MailWeb changes nothing about sending: no forced From, no SMTP connection, no daily limit or queue, no fallback. The Dashboard says which plugin sends the site\'s email. The filter mailweb_defer_to_external_smtp changes this either way.', 'mailweb' ),
			'why'    => __( 'Two plugins setting up the same email break each other.', 'mailweb' ),
			'when'   => __( 'On every email, and when the screens are drawn.', 'mailweb' ),
			'reads'  => __( 'Whether one of those plugins is loaded.', 'mailweb' ),
			'writes' => __( 'Nothing.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/settings/sending-mode.php',
		),
		array(
			'id'     => 'fallback_smtp',
			'group'  => 'sending',
			'name'   => __( 'Fallback SMTP connection', 'mailweb' ),
			'what'   => __( 'When a send through the main connection fails, the same email is sent once more through a second SMTP connection. It then leaves from the fallback mailbox, with Reply-To set to the original From when it had none. Only when both fail does WordPress report a failure. Off on a clean install; not used while another SMTP plugin is active or another plugin supplies its own mailer.', 'mailweb' ),
			'why'    => __( 'A short outage of the main mailbox does not lose the site\'s email.', 'mailweb' ),
			'when'   => __( 'Only when a send fails, while the fallback is on and has a server, mailbox and password.', 'mailweb' ),
			'reads'  => __( 'The fallback settings.', 'mailweb' ),
			'writes' => __( 'The fallback settings (option mailweb_smtp_fallback), the password encrypted and never shown again.', 'mailweb' ),
			'sends'  => __( 'The fallback SMTP server: its mailbox name and password, and the email that failed.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-delivery.php',
		),
		array(
			'id'     => 'signature',
			'group'  => 'sending',
			'name'   => __( 'Signature and layout on site emails', 'mailweb' ),
			'what'   => __( 'An email the site sends gets the sending mailbox\'s signature from its profile. A plain-text email or an HTML fragment is put in a simple white card layout and sent as HTML; a complete HTML email keeps its own design and the signature goes before its end. FluentCRM emails, emails already signed and any email with the header "X-Mailweb-No-Signature: 1" are left alone. A site can add its own block after the signature with the filter mailweb_after_signature.', 'mailweb' ),
			'why'    => __( 'Site emails look alike and are signed like mail written in the mailbox.', 'mailweb' ),
			'when'   => __( 'On every email WordPress sends.', 'mailweb' ),
			'reads'  => __( 'The profiles (display name, signature, picture) of the mailboxes and aliases.', 'mailweb' ),
			'writes' => __( 'Nothing when sending. The profiles are kept in the option mailweb_profiles.', 'mailweb' ),
			'sends'  => __( 'Nothing beyond the email itself.', 'mailweb' ),
			'code'   => 'includes/modules/mailboxes/profiles.php',
		),
		array(
			'id'     => 'utm',
			'group'  => 'sending',
			'name'   => __( 'Campaign tags on the site\'s links in its emails', 'mailweb' ),
			'what'   => __( 'In every email the site sends, each link to the site\'s own address gets utm_source=site-email, utm_medium=email and utm_campaign set to the email type: the email\'s own "X-Mailweb-Email-Type" header (removed before sending), else form-confirmation for a Fluent Forms email, else site-notice. Links to other sites, links that already have a utm_source, wp-admin, login and unsubscribe links, FluentCRM tracking links, and the signature and anything after it stay as they are. FluentCRM\'s own emails are left alone. Only these fixed words and the type are added, never an address or a name.', 'mailweb' ),
			'why'    => __( 'Analytics can tell a visit from an email apart from a direct visit.', 'mailweb' ),
			'when'   => __( 'On every email WordPress sends, before it is queued or sent.', 'mailweb' ),
			'reads'  => __( 'The email\'s text and headers.', 'mailweb' ),
			'writes' => __( 'Nothing.', 'mailweb' ),
			'sends'  => __( 'Nothing beyond the email itself.', 'mailweb' ),
			'code'   => 'includes/modules/utm/utm.php',
		),

		// ---------- queue ----------
		array(
			'id'     => 'mail_cap',
			'group'  => 'queue',
			'name'   => __( 'Daily sending limit and queue', 'mailweb' ),
			'what'   => __( 'Every email WordPress sends is counted over a rolling 24 hours. Under the limit (default 90, set in Settings → Site sending) it is sent at once. Over it, or while sending is paused, it waits in MailWeb\'s queue and WordPress is told it was sent, so no form shows an error. Waiting emails go out highest priority first: replies from FluentCRM, then notices, then Fluent Forms sign-up confirmations, then FluentCRM campaigns. Campaigns may use the limit minus a reserve (default 10). An email may set its own priority with the header "X-Mailweb-Priority: 0" to "3", removed before sending. Off on a new install; on for a site set up before 3.3.4.', 'mailweb' ),
			'why'    => __( 'Mail plans cap how many emails a mailbox may send in a day; going over gets the mailbox blocked.', 'mailweb' ),
			'when'   => __( 'On every email, while the switch is on.', 'mailweb' ),
			'reads'  => __( 'The queue table and the limit settings.', 'mailweb' ),
			'writes' => __( 'One row per email in the table {prefix}mailweb_queue: priority, status, times, error, and the email itself (to, subject, text, headers, attachment paths) while it waits or may be retried. After sending, the text is cleared unless "Keep the text of sent emails" is on. The limit (mailweb_cap) and running totals (mailweb_stats).', 'mailweb' ),
			'sends'  => __( 'Nothing by itself; the email goes out through the site\'s normal sending.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php',
		),
		array(
			'id'     => 'queue_flush',
			'group'  => 'queue',
			'name'   => __( 'Sending the queue, every 5 minutes', 'mailweb' ),
			'what'   => __( 'Sends up to 40 waiting emails per run as the 24-hour limit frees up, highest priority and oldest first. A failed send is tried again after 15 minutes, 1 hour and 6 hours, then held: kept, never dropped. A send that never reported back is treated the same after 10 minutes. Re-sends of lost emails go out at most 5 an hour. Only one run at a time.', 'mailweb' ),
			'why'    => __( 'Waiting emails go out on their own as soon as there is room.', 'mailweb' ),
			'when'   => __( 'Every 5 minutes (first run a minute after it is scheduled on a page load), and when you press "Send queued emails now".', 'mailweb' ),
			'reads'  => __( 'The queue table.', 'mailweb' ),
			'writes' => __( 'Each row\'s status, tries, next try and error; the last error (option mailweb_last_error).', 'mailweb' ),
			'sends'  => __( 'The queued emails, through the site\'s sending (the SMTP mailbox or the server\'s default).', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php',
		),
		array(
			'id'     => 'pause',
			'group'  => 'queue',
			'name'   => __( 'Pause when the mailbox is refused', 'mailweb' ),
			'what'   => __( 'When the mail server refuses the mailbox itself (sign-in refused, account suspended or blocked, or over its sending limit), all sending stops and emails wait in the queue. An error about one recipient fails only that email. A notice shows on the WordPress Dashboard and MailWeb\'s screens until an administrator presses Resume sending; each person can dismiss it for themselves until the next pause. The pause itself sends no email. Only while the daily limit is on.', 'mailweb' ),
			'why'    => __( 'Sending into a blocked mailbox makes the block worse; this stops it without losing mail.', 'mailweb' ),
			'when'   => __( 'When a send fails with such an error.', 'mailweb' ),
			'reads'  => __( 'The mail server\'s error.', 'mailweb' ),
			'writes' => __( 'The pause, with its time and error (option mailweb_pause); a dismissal per person (user meta mailweb_pause_dismissed).', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php',
		),
		array(
			'id'     => 'held',
			'group'  => 'queue',
			'name'   => __( 'Held emails: retry, clear and resend', 'mailweb' ),
			'what'   => __( 'Site sending shows emails sent in the last 24 hours, queued, failed and held, waiting by priority, and the last error. "Retry held emails" puts them back in line with fresh tries; "Clear held emails" removes their text and keeps a "cleared" row. On Email Logs, Resend puts one failed or held email back in the queue, when its text was kept. The same actions exist as REST routes for administrators.', 'mailweb' ),
			'why'    => __( 'Decide yourself what happens to emails that could not be sent.', 'mailweb' ),
			'when'   => __( 'When an administrator presses the button.', 'mailweb' ),
			'reads'  => __( 'The queue table.', 'mailweb' ),
			'writes' => __( 'The status of the queue rows.', 'mailweb' ),
			'sends'  => __( 'Nothing at once; the emails go out on the next 5-minute run, within the limit.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php, includes/integrations/fluentsmtp.php',
		),
		array(
			'id'     => 'fluentcrm_pace',
			'group'  => 'queue',
			'name'   => __( 'FluentCRM sending pace', 'mailweb' ),
			'what'   => __( 'While the daily limit is on, FluentCRM sends at most one email a second, in batches no bigger than the campaign share that is left, and does not start while that share is used up, sending is paused, or campaign emails already wait in MailWeb\'s queue. The rest of a campaign stays in FluentCRM\'s own queue for the following days. An email sent to one contact from their profile is not held back by the campaign share; the limit itself still applies.', 'mailweb' ),
			'why'    => __( 'A newsletter never uses up the room that notices and replies need.', 'mailweb' ),
			'when'   => __( 'Whenever FluentCRM\'s sender runs, while the daily limit is on.', 'mailweb' ),
			'reads'  => __( 'The 24-hour count and the queue.', 'mailweb' ),
			'writes' => __( 'Nothing.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php',
		),

		// ---------- log ----------
		array(
			'id'     => 'delivery_log',
			'group'  => 'log',
			'name'   => __( 'Delivery log (Email Logs)', 'mailweb' ),
			'what'   => __( 'With "Keep a log line for every email" on, each email WordPress handles gets one line: time, recipients, subject, status and error, never the text. The status is what WordPress reported: accepted by the mail server (not proof of delivery), failed, accepted by the fallback, or held in the queue. Email Logs shows the newest lines with search and a status filter. An email another plugin stops before WordPress sends it is not logged. Off on a clean install.', 'mailweb' ),
			'why'    => __( 'Know whether a form\'s email actually left the site.', 'mailweb' ),
			'when'   => __( 'On every email, while the log is on.', 'mailweb' ),
			'reads'  => __( 'What WordPress reports for each send.', 'mailweb' ),
			'writes' => __( 'The newest 200 lines in the option mailweb_email_logs, trimmed to the retention days every day; the switches in mailweb_delivery.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-delivery.php',
		),
		array(
			'id'     => 'failure_alerts',
			'group'  => 'log',
			'name'   => __( 'Failure alert email', 'mailweb' ),
			'what'   => __( 'With alerts on, when an email could not be sent (after the fallback, if there is one), an alert email goes out: how many sends failed since the last alert, the last error with addresses removed, and whether a fallback is on. At most one alert an hour; failures in between are counted into the next one. The alert names no recipient and no message text, and it goes out even past the daily limit and a pause. Off on a clean install.', 'mailweb' ),
			'why'    => __( 'Hear about broken sending before visitors do.', 'mailweb' ),
			'when'   => __( 'When a send fails, at most once an hour.', 'mailweb' ),
			'reads'  => __( 'The error and the alert address.', 'mailweb' ),
			'writes' => __( 'Two short-lived counters (transients mailweb_alert_count and mailweb_alert_throttled).', 'mailweb' ),
			'sends'  => __( 'One email to the alert address set in Site sending, or else the site\'s admin email: the count, the last error and a link to Site sending.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-delivery.php',
		),
		array(
			'id'     => 'retention',
			'group'  => 'log',
			'name'   => __( 'Clean-up of old email text and log lines, daily', 'mailweb' ),
			'what'   => __( 'Deletes the text of sent, cleared and refused emails older than the retention (default 30 days, 1 to 365). Held emails that never went out lose their text after the same time and are marked cleared. Queue rows of sent, cleared and refused emails are deleted after 30 days or the retention, whichever is longer. Delivery log lines older than the retention are dropped.', 'mailweb' ),
			'why'    => __( 'Email text and addresses are not kept longer than you chose.', 'mailweb' ),
			'when'   => __( 'Once a day (first run an hour after it is scheduled), and each time the Site sending switches are saved.', 'mailweb' ),
			'reads'  => __( 'The queue table and the delivery log.', 'mailweb' ),
			'writes' => __( 'Clears or deletes those rows and lines.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/modules/sending/mail-cap.php',
		),
		array(
			'id'     => 'dns_check',
			'group'  => 'log',
			'name'   => __( 'SPF and DKIM check, daily', 'mailweb' ),
			'what'   => __( 'Looks up the site domain\'s SPF record (there must be exactly one, and it must include _spf.mail.hostinger.com) and its DKIM record at hostingermail1._domainkey. If either is missing or wrong, a warning shows to administrators on MailWeb\'s screens for a day; when both are right it is cleared. A server without a DNS lookup function gives no warning.', 'mailweb' ),
			'why'    => __( 'Without SPF and DKIM the site\'s mail is likely to go to spam.', 'mailweb' ),
			'when'   => __( 'Once a day (first run an hour after it is scheduled).', 'mailweb' ),
			'reads'  => __( 'The domain\'s DNS TXT records.', 'mailweb' ),
			'writes' => __( 'The warning text, for a day (transient mailweb_dns_status_warning).', 'mailweb' ),
			'sends'  => __( 'Two DNS lookups of the site\'s own domain, through the server\'s DNS resolver. Nothing about people.', 'mailweb' ),
			'code'   => 'includes/modules/sending/smtp.php',
		),
		array(
			'id'     => 'site_health',
			'group'  => 'log',
			'name'   => __( 'Site Health test and WP-CLI commands', 'mailweb' ),
			'what'   => __( 'Adds "Email sending (MailWeb)" to Tools → Site Health: critical while sending is paused, recommended while emails are held, good otherwise. WP-CLI: wp mailweb health, wp mailweb stats, wp mailweb test [address] (one test email), wp mailweb prune-logs --days=N and wp mailweb crm-sync [--all].', 'mailweb' ),
			'why'    => __( 'Sending problems show where WordPress reports site problems, and can be checked from the command line.', 'mailweb' ),
			'when'   => __( 'When Site Health runs, or when a command is typed.', 'mailweb' ),
			'reads'  => __( 'The pause and the queue.', 'mailweb' ),
			'writes' => __( 'Nothing, except prune-logs, which trims the delivery log.', 'mailweb' ),
			'sends'  => __( 'Nothing, except wp mailweb test: one test email to the address given (default: the site\'s admin email).', 'mailweb' ),
			'code'   => 'includes/integrations/fluentsmtp.php',
		),

		// ---------- crm ----------
		array(
			'id'     => 'crm_feed',
			'group'  => 'crm',
			'name'   => __( 'FluentCRM feed of incoming mail', 'mailweb' ),
			'what'   => __( 'For each incoming email in the chosen mailboxes (all by default), the sender\'s FluentCRM contact is found, or made with the status "transactional" (no list, no marketing), and gets the tag set in Settings (default "Emailed us") and a note "Email: <subject>" with who it was sent to, the mailbox, the date, attachment names, the full text and an "Open in Mail" link. Each email is noted once, by its Message-ID. Mail from the site\'s own domains, from Hostinger, from automatic senders (noreply, mailer-daemon, notifications) and from addresses on the block list makes no contact. Reading the text does not mark the message read. Needs FluentCRM.', 'mailweb' ),
			'why'    => __( 'Everyone who emails you shows up in FluentCRM with their mail history.', 'mailweb' ),
			'when'   => __( 'Every 5 minutes on the newest 25 messages of each mailbox (first run two minutes after it is scheduled), at once on the newest 5 when the webhook fires, and wp mailweb crm-sync --all for the whole Inbox and Archive. One run at a time.', 'mailweb' ),
			'reads'  => __( 'The mailboxes\' newest messages and their text, through the mail provider.', 'mailweb' ),
			'writes' => __( 'FluentCRM contacts, tags and notes (FluentCRM\'s own tables on this site); the noted Message-IDs, the last 5,000 (option mailweb_crm_done); the feed settings (mailweb_crm).', 'mailweb' ),
			'sends'  => __( 'The mail provider: requests for message lists and text. FluentCRM runs on this site, so nothing goes to another service.', 'mailweb' ),
			'code'   => 'includes/integrations/crm-sync.php',
		),
		array(
			'id'     => 'crm_extras',
			'group'  => 'crm',
			'name'   => __( 'FluentCRM: campaign tags, block list and dashboard tidy-up', 'mailweb' ),
			'what'   => __( 'Where FluentCRM or Fluent Forms is active: a new FluentCRM campaign gets its UTM settings filled (utm_source=newsletter, utm_medium=email, utm_campaign = the campaign\'s slug) unless it has its own, and a click on a FluentCRM email link to the site without tags gets the same tags. Addresses on the block list (SHA-256 hashes from the filter mailweb_fcrm_blocked_emails; empty by default) never become contacts, also through Fluent Forms feeds. FluentCRM\'s dashboard loses its Getting Started checklist, greeting, Quick Links and Pro card.', 'mailweb' ),
			'why'    => __( 'Newsletter visits show as email in analytics, and unwanted addresses stay out of the CRM.', 'mailweb' ),
			'when'   => __( 'When a campaign is created, an email link is clicked, a form feed runs, or FluentCRM\'s dashboard opens.', 'mailweb' ),
			'reads'  => __( 'FluentCRM\'s campaigns and campaign emails.', 'mailweb' ),
			'writes' => __( 'The new campaign\'s UTM fields, in FluentCRM.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/integrations/fluentcrm.php',
		),

		// ---------- report ----------
		array(
			'id'     => 'dashboard_counts',
			'group'  => 'report',
			'name'   => __( 'Dashboard counts, every hour', 'mailweb' ),
			'what'   => __( 'Counts each mailbox\'s unread, Trash and Spam and lists its newest five messages (sender, subject, date; no text), the unread website form messages, and the queue: sent, waiting by priority, failed, held, oldest waiting, next retry and sent per day. The newest counts are kept for three hours and one row a day for 120 days, which the Dashboard\'s time range compares against. The Dashboard asks for a background count on its first view, when you press Count now, or when the counts are older than 15 minutes.', 'mailweb' ),
			'why'    => __( 'The MailWeb Dashboard and the WordPress Dashboard box show figures without waiting for the mail server.', 'mailweb' ),
			'when'   => __( 'Every hour (first run a minute after an admin visit), and when asked.', 'mailweb' ),
			'reads'  => __( 'The mailboxes through the mail provider (5-minute cache), the forms source and the queue table.', 'mailweb' ),
			'writes' => __( 'The newest counts (transient mailweb_dashboard, 3 hours) and the daily log (option mailweb_dashboard_log, 120 days).', 'mailweb' ),
			'sends'  => __( 'The mail provider, when the 5-minute cache has run out: each mailbox\'s folder list and its newest message headers.', 'mailweb' ),
			'code'   => 'includes/cron/dashboard-counts.php',
		),
		array(
			'id'     => 'unread_badge',
			'group'  => 'report',
			'name'   => __( 'Unread badge and WordPress Dashboard box', 'mailweb' ),
			'what'   => __( 'Adds the unread count of all mailboxes, plus unread website form messages, to the MailWeb menu item (hidden at 0). The WordPress Dashboard box "MailWeb" shows Mailboxes, Unread, Trash, Spam and Status cards from the stored counts only. Each mailbox\'s Inbox count is cached for five minutes; when the mail server does not answer, it is tried once more and the last good figures are shown, marked old.', 'mailweb' ),
			'why'    => __( 'See at a glance whether mail is waiting.', 'mailweb' ),
			'when'   => __( 'On each admin page for the badge, and on the WordPress Dashboard for the box.', 'mailweb' ),
			'reads'  => __( 'Each mailbox\'s folder list and newest 10 messages (sender, subject, date; no text), and the forms source.', 'mailweb' ),
			'writes' => __( 'A five-minute cache per mailbox and the last good figures (options mailweb_overview_last_<mailbox>).', 'mailweb' ),
			'sends'  => __( 'The mail provider, at most every five minutes per mailbox: the folder list and the newest 10 message headers.', 'mailweb' ),
			'code'   => 'admin/widgets/mail.php',
		),

		// ---------- admin ----------
		array(
			'id'     => 'access',
			'group'  => 'admin',
			'name'   => __( 'Who can use MailWeb', 'mailweb' ),
			'what'   => __( 'The Inbox, Dashboard, Email Logs and Skills need the capability manage_mailweb, which only administrators get by default; a site widens it with the filter mailweb_caps_from (for example to editors). Settings, Site sending and the queue buttons need manage_options. Every form checks a nonce; the REST routes need a signed-in user with the capability and a nonce or an application password.', 'mailweb' ),
			'why'    => __( 'The mailboxes hold private mail.', 'mailweb' ),
			'when'   => __( 'The capability is given on activation and once after an upgrade; it is checked on every request.', 'mailweb' ),
			'reads'  => __( 'The user roles.', 'mailweb' ),
			'writes' => __( 'The capability on the roles, and the option mailweb_caps.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/core/caps.php',
		),
		array(
			'id'     => 'secrets',
			'group'  => 'admin',
			'name'   => __( 'Stored passwords and tokens are encrypted', 'mailweb' ),
			'what'   => __( 'The Mail API token, the webhook secrets and the SMTP, fallback and IMAP passwords are stored encrypted with a key made from the site\'s own salts in wp-config, and are never shown again. Each can be set in wp-config or the server environment instead (MAILWEB_API_TOKEN, MAILWEB_SECRET_<MAILBOX>, MAILWEB_SMTP_PASSWORD, MAILWEB_IMAP_PASSWORD); those are never stored. If the salts change, the saved secrets must be entered again.', 'mailweb' ),
			'why'    => __( 'A copy of the database does not give away the mailboxes.', 'mailweb' ),
			'when'   => __( 'When a secret is saved or used.', 'mailweb' ),
			'reads'  => __( 'The site\'s salts.', 'mailweb' ),
			'writes' => __( 'The encrypted values, in their options.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'includes/core/crypto.php',
		),
		array(
			'id'     => 'registry_updates',
			'group'  => 'admin',
			'name'   => __( 'Update check', 'mailweb' ),
			'what'   => __( 'Asks the Kits release registry on GitHub Pages, at most every 12 hours (1 hour after a failed check), whether a newer stable MailWeb exists, and offers it on WordPress\'s Updates screen. A downloaded update is kept only when its SHA-256 matches the registry, and only from the project\'s GitHub releases. Off with MAILWEB_NO_REGISTRY_UPDATES or the filter mailweb_registry_updates. The WordPress.org build has no such check.', 'mailweb' ),
			'why'    => __( 'MailWeb finds its own new releases.', 'mailweb' ),
			'when'   => __( 'When WordPress checks for plugin updates.', 'mailweb' ),
			'reads'  => __( 'The registry\'s list of releases.', 'mailweb' ),
			'writes' => __( 'The registry answer for 12 hours (site transient mailweb_reg_registry).', 'mailweb' ),
			'sends'  => __( 'The registry on GitHub Pages: one request with a generic user agent, not the site\'s address. When you update, the package is downloaded from GitHub.', 'mailweb' ),
			'code'   => 'includes/registry-updates.php',
		),
		array(
			'id'     => 'uninstall',
			'group'  => 'admin',
			'name'   => __( 'Delete data on uninstall', 'mailweb' ),
			'what'   => __( 'Deactivating stops MailWeb\'s scheduled jobs and keeps everything. Deleting the plugin keeps all its data too, unless "Delete this plugin\'s data" is ticked. Then it first writes a compressed backup of its options and its queue table; only if that works does it delete the queue table, its options, transients and scheduled jobs, the capability and the pause dismissals. If the backup cannot be written, nothing is deleted. Mail in the mailboxes, FluentCRM contacts and notes, posts, users and media are never touched.', 'mailweb' ),
			'why'    => __( 'A clean removal you can still undo from the backup.', 'mailweb' ),
			'when'   => __( 'When the plugin is deleted from Plugins.', 'mailweb' ),
			'reads'  => __( 'MailWeb\'s own options and queue table.', 'mailweb' ),
			'writes' => __( 'A backup in wp-content/uploads/wugweb-backups/, then the deletions.', 'mailweb' ),
			'sends'  => __( 'Nothing.', 'mailweb' ),
			'code'   => 'uninstall.php',
		),
	);
}

/** The tab's content. */
function mailweb_section_skills_entries(): void {
	$skills = mailweb_skills();
	mailweb_skills_notice();
	echo '<p class="description">' . esc_html__( 'Everything MailWeb does by itself or when asked: what exactly happens, why, when it runs, what it reads, what it stores, and what leaves your site. This page only describes; it runs nothing.', 'mailweb' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'mailweb_skills_md' );
	echo '<input type="hidden" name="action" value="mailweb_skills_md">';
	echo mailweb_btn( __( 'Download as a skill (SKILL.md)', 'mailweb' ), 'download', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
	mailweb_section_skills_own();
	foreach ( mailweb_skills_groups() as $slug => $title ) {
		$in = array_filter( $skills, fn( $s ) => $s['group'] === $slug );
		if ( ! $in ) {
			continue;
		}
		echo mailweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		foreach ( $in as $s ) {
			echo '<section class="mailweb-card mailweb-skill" id="skill-' . esc_attr( $s['id'] ) . '"><h3>' . esc_html( $s['name'] );
			if ( mailweb_skill_off( $s ) ) {
				echo ' ' . mailweb_pill( 'info', __( 'Switched off', 'mailweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( mailweb_skill_is_own( $s ) ) {
				echo ' ' . mailweb_pill( 'neutral', __( 'Added by you', 'mailweb' ), 'pencil' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			echo '</h3><dl class="mailweb-skill__facts">';
			foreach ( mailweb_skill_labels() as $key => $label ) {
				if ( '' !== $s[ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $s[ $key ] ) . '</dd>';
				}
			}
			if ( '' !== $s['code'] ) {
				echo '<dt>' . esc_html__( 'Code', 'mailweb' ) . '</dt><dd><code>' . esc_html( $s['code'] ) . '</code></dd>';
			}
			echo '</dl>' . mailweb_skill_own_tools( $s ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}
}
