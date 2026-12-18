#!/usr/bin/env python3
"""
A protocol-level IMAP4rev1 simulator for exercising MailWeb's PHP client. NOT a real provider mailbox.

It speaks enough of RFC 3501 (+ MOVE, UIDPLUS, NAMESPACE-less) for the client and mimics quirks of Dovecot (Hostinger
runs Dovecot) and Gmail: unquoted INBOX in LIST, NIL delimiters, \\Noselect parents, modified UTF-7 folder names, a literal
in a LIST name, untagged EXISTS / FLAGS FETCH in the middle of a FETCH, INTERNALDATE with a space-padded day,
LOGINDISABLED + STARTTLS before TLS, [CAPABILITY ...] inside the tagged OK of LOGIN, and failure modes (BYE, dropped
connection, a literal that never completes, a stalled command) selected by the user name used to log in.

Ports (all 127.0.0.1):
  dovecot plain + STARTTLS (LOGINDISABLED until TLS)   --dovecot-plain  (default 11143)
  dovecot implicit TLS                                 --dovecot-tls    (default 11993)
  gmail-like implicit TLS                              --gmail-tls      (default 12993)
  plain, no STARTTLS at all                            --nostarttls     (default 11144)
  greeting is a BYE (too many connections)             --bye-greeting   (default 11145)
  server that accepts TCP and never speaks             --silent         (default 11146)

Users (password in PASSWORDS below):
  good@kw.test   normal; password contains a quote and a backslash
  utf8@kw.test   normal; non-ASCII password
  chatty@kw.test untagged EXISTS and FLAGS FETCH lines injected inside a FETCH response
  bye@kw.test    SELECT is answered by '* BYE' and the socket closes
  drop@kw.test   a FETCH response is cut in half and the socket closes
  short@kw.test  a FETCH literal announces N bytes and sends N/2, then closes
  slow@kw.test   UID SEARCH never answers (stalls 60 s)
  alert@kw.test  LOGIN gets NO [ALERT] Application-specific password required
  anything else  NO [AUTHENTICATIONFAILED] Authentication failed.
"""
import argparse
import asyncio
import base64
import email
import email.policy
import re
import ssl
import sys
import time
from email.message import EmailMessage
from email.utils import format_datetime
import datetime as dt

import os
HERE = os.path.dirname(os.path.abspath(__file__))
CERT_DIR = os.environ.get('IMAP_SIM_CERT_DIR', HERE)
PASSWORDS = {
    'good@kw.test': 's3cret"pw\\x',
    'utf8@kw.test': 'pässwörd-ß',
    'chatty@kw.test': 'pw-chatty',
    'bye@kw.test': 'pw-bye',
    'drop@kw.test': 'pw-drop',
    'short@kw.test': 'pw-short',
    'slow@kw.test': 'pw-slow',
    'alert@kw.test': 'pw-alert',
}

LOGF = None


def log(s):
    if LOGF:
        LOGF.write(s + '\n')
        LOGF.flush()


# ---------------------------------------------------------------- the mailbox

def mutf7(s):
    out, buf = '', ''
    def flush():
        nonlocal out, buf
        if buf:
            b = base64.b64encode(buf.encode('utf-16-be')).decode().rstrip('=').replace('/', ',')
            out += '&' + b + '-'
            buf = ''
    for ch in s:
        if ch == '&':
            flush(); out += '&-'
        elif 0x20 <= ord(ch) <= 0x7e:
            flush(); out += ch
        else:
            buf += ch
    flush()
    return out


def imutf7_decode(s):
    def rep(m):
        if m.group(1) == '':
            return '&'
        return base64.b64decode(m.group(1).replace(',', '/') + '=' * (-len(m.group(1)) % 4)).decode('utf-16-be')
    return re.sub(r'&([^-]*)-', rep, s)


class Msg:
    def __init__(self, uid, raw, flags=(), date=None):
        self.uid = uid
        self.raw = raw
        self.flags = set(flags)
        self.date = date or dt.datetime(2026, 11, 1, 9, 0, 0, tzinfo=dt.timezone(dt.timedelta(hours=5, minutes=30)))
        self.msg = email.message_from_bytes(raw, policy=email.policy.compat32)


class Folder:
    def __init__(self, name, attrs=(), delim='.'):
        self.name = name  # UTF-8 display name
        self.attrs = list(attrs)
        self.delim = delim
        self.msgs = []
        self.uidnext = 1
        self.uidvalidity = 1760000000 + (abs(hash(name)) % 1000)
        self.selectable = '\\Noselect' not in attrs

    def add(self, raw, flags=(), date=None):
        m = Msg(self.uidnext, raw, flags, date)
        self.uidnext += 1
        self.msgs.append(m)
        return m


def build(subject, frm, to, body_text=None, html=None, headers=None, attachments=(), cc=None, mid=None, date=None):
    m = EmailMessage()
    m['From'] = frm
    m['To'] = to
    if cc:
        m['Cc'] = cc
    m['Subject'] = subject
    m['Date'] = format_datetime(date or dt.datetime(2026, 11, 1, 9, 0, 0, tzinfo=dt.timezone.utc))
    m['Message-ID'] = mid or '<%s@kw.test>' % abs(hash((subject, frm)))
    for k, v in (headers or {}).items():
        m[k] = v
    if body_text is not None:
        m.set_content(body_text)
    if html is not None:
        if body_text is None:
            m.set_content(html, subtype='html')
        else:
            m.add_alternative(html, subtype='html')
    for fn, data, mt, st in attachments:
        m.add_attachment(data, maintype=mt, subtype=st, filename=fn)
    return m.as_bytes(policy=email.policy.SMTP)


def corpus(flavor):
    sep = '.' if flavor == 'dovecot' else '/'
    folders = {}
    if flavor == 'dovecot':
        spec = [('INBOX', []), ('INBOX.Sent', ['\\Sent']), ('INBOX.Junk', ['\\Junk']), ('INBOX.Trash', ['\\Trash']),
                ('INBOX.Drafts', ['\\Drafts']), ('INBOX.Archive', ['\\Archive']), ('INBOX.Café &-Co', []),
                ('Shared', ['\\Noselect'])]
    else:
        spec = [('INBOX', []), ('[Gmail]', ['\\Noselect', '\\HasChildren']), ('[Gmail]/Sent Mail', ['\\Sent']),
                ('[Gmail]/Spam', ['\\Junk']), ('[Gmail]/Trash', ['\\Trash']), ('[Gmail]/Drafts', ['\\Drafts']),
                ('[Gmail]/All Mail', ['\\All']), ('[Gmail]/Important', ['\\Important']), ('Clients/Acme', [])]
    for n, a in spec:
        folders[n] = Folder(n, a + (['\\HasNoChildren'] if '\\Noselect' not in a else []), sep)
    inbox = folders['INBOX']
    # 1 plain, simple
    inbox.add(build('Welcome to the plain mailbox', 'Alice <alice@example.com>', 'good@kw.test', 'Hello,\nthis is plain text.\n'), ['\\Seen'])
    # 2 alternative, utf-8, encoded-word subject (B and Q mixed, split across words), quoted name with comma
    inbox.add(build('=?UTF-8?B?w4RwZmVsIHVuZCBCaXJuZW4g?= =?UTF-8?Q?=E2=80=93_caf=C3=A9_=F0=9F=8D=8E?=',
                    '"Müller, Jörg" <j.mueller@example.de>', 'Good <good@kw.test>, "Doe, Jane" <jane@example.org>',
                    'Grüße aus München ☕\nZweite Zeile\n', '<html><body><p>Grüße aus <b>München</b> ☕ 🍎</p></body></html>',
                    cc='Boss <boss@example.com>'))
    # 3 attachment pdf with RFC 2231 filename
    inbox.add(build('Invoice attached', 'Billing <billing@example.com>', 'good@kw.test', 'See attached.\n',
                    '<p>See <i>attached</i>.</p>', attachments=[('résumé 2026.pdf', b'%PDF-1.4\n' + bytes(range(256)) * 4, 'application', 'pdf')]))
    # 4 related inline image
    m = EmailMessage()
    m['From'] = 'News <news@example.com>'; m['To'] = 'good@kw.test'; m['Subject'] = 'Newsletter with inline image'
    m['Date'] = format_datetime(dt.datetime(2026, 11, 2, tzinfo=dt.timezone.utc)); m['Message-ID'] = '<inline1@kw.test>'
    m.set_content('Plain fallback')
    m.add_alternative('<html><body><img src="cid:logo1"></body></html>', subtype='html')
    m.get_payload()[1].add_related(b'\x89PNG\r\n\x1a\n' + b'\x00' * 64, 'image', 'png', cid='<logo1>', filename='logo.png', disposition='inline')
    inbox.add(m.as_bytes(policy=email.policy.SMTP))
    # 5 latin-1 8bit
    raw5 = (b'From: Andr\xe9 <andre@example.fr>\r\nTo: good@kw.test\r\nSubject: =?ISO-8859-1?Q?Caf=E9_cr=E8me?=\r\n'
            b'Date: Mon, 02 Nov 2026 10:00:00 +0100\r\nMessage-ID: <latin1@kw.test>\r\nMIME-Version: 1.0\r\n'
            b'Content-Type: text/plain; charset=iso-8859-1\r\nContent-Transfer-Encoding: 8bit\r\n\r\nCaf\xe9 cr\xe8me br\xfbl\xe9e\r\n')
    inbox.add(raw5)
    # 6 large attachment (3 MB raw -> 4 MB base64)
    inbox.add(build('Big file', 'Dropbox <noreply@example.com>', 'good@kw.test', 'A big one.\n',
                    attachments=[('big.bin', (b'0123456789abcdef' * 16384) * 12, 'application', 'octet-stream')]))
    # 7 folded headers, many recipients
    raw7 = (b'From: "Very Long Display Name That Needs Folding" \r\n <fold@example.com>\r\n'
            b'To: a@example.com,\r\n b@example.com,\r\n "C, D" <cd@example.com>\r\n'
            b'Subject: A subject that is\r\n  folded over\r\n\ttwo lines\r\nDate: Tue, 03 Nov 2026 08:00:00 +0000\r\n'
            b'Message-ID: <fold1@kw.test>\r\nIn-Reply-To: <inline1@kw.test>\r\nReferences: <a@kw.test>\r\n <b@kw.test>\r\n\r\nbody\r\n')
    inbox.add(raw7)
    # 8 message/rfc822 attachment
    inner = build('Inner forwarded', 'x@example.com', 'y@example.com', 'inner body\n')
    m = EmailMessage(); m['From'] = 'Fwd <fwd@example.com>'; m['To'] = 'good@kw.test'; m['Subject'] = 'Fwd: Inner'
    m['Date'] = format_datetime(dt.datetime(2026, 11, 4, tzinfo=dt.timezone.utc)); m['Message-ID'] = '<fwd1@kw.test>'
    m.set_content('See forwarded message.')
    m.add_attachment(inner, maintype='message', subtype='rfc822', filename='inner.eml')
    inbox.add(m.as_bytes(policy=email.policy.SMTP))
    # 9 no content-type, bare LF
    inbox.add(b'From: bare@example.com\nTo: good@kw.test\nSubject: Bare LF message\nDate: Wed, 04 Nov 2026 08:00:00 +0000\nMessage-ID: <bare1@kw.test>\n\nbare body line\n')
    # 10 body that looks like protocol
    inbox.add(build('Protocol-looking body', 'evil@example.com', 'good@kw.test',
                    'A0003 OK fake tagged line\n* 99 EXISTS\n)\n{5}\nA0005 NO nope\n* BYE bye\n)\n', headers={}))
    # 11 .. 40: filler with mixed flags
    for i in range(11, 41):
        flags = [] if i % 3 == 0 else (['\\Seen'] if i % 3 == 1 else ['\\Seen', '\\Answered'])
        inbox.add(build('Filler message %d' % i, 'Bot %d <bot%d@example.com>' % (i, i), 'good@kw.test', 'Body %d\n' % i,
                        mid='<filler%d@kw.test>' % i, date=dt.datetime(2026, 11, 5, i % 24, 0, tzinfo=dt.timezone.utc)), flags)
    # Sent: replies to inbox messages
    sent = folders['INBOX.Sent' if flavor == 'dovecot' else '[Gmail]/Sent Mail']
    sent.add(build('Re: Welcome', 'good@kw.test', 'alice@example.com', 'thanks\n', headers={'In-Reply-To': '<%s@kw.test>' % 'x'}), ['\\Seen'])
    sent.add(build('Re: Filler message 11', 'good@kw.test', 'bot11@example.com', 'ok\n', headers={'In-Reply-To': '<filler11@kw.test>', 'References': '<filler11@kw.test>'}), ['\\Seen'])
    j = folders['INBOX.Junk' if flavor == 'dovecot' else '[Gmail]/Spam']
    j.add(build('Win a prize', 'spam@example.com', 'good@kw.test', 'click here\n'))
    t = folders['INBOX.Trash' if flavor == 'dovecot' else '[Gmail]/Trash']
    t.add(build('Old thing', 'old@example.com', 'good@kw.test', 'bye\n'), ['\\Seen', '\\Deleted'])
    return folders


# ---------------------------------------------------------------- tokens and responses

def q(s):
    if s is None:
        return 'NIL'
    if isinstance(s, bytes):
        s = s.decode('latin-1')
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"') + '"'


def atom_or_q(s):
    return s if re.fullmatch(r'[A-Za-z0-9_.\-]+', s) else q(s)


def tokenize(s, lits):
    toks = []
    i, n = 0, len(s)
    section = re.compile(r'BODY(?:\.PEEK)?\[[^\]]*\](?:<\d+(?:\.\d+)?>)?', re.I)
    while i < n:
        c = s[i]
        if c in ' \t':
            i += 1
        elif c in '()':
            toks.append(c); i += 1
        elif c == '"':
            j = i + 1; v = ''
            while j < n and s[j] != '"':
                if s[j] == '\\' and j + 1 < n:
                    j += 1
                v += s[j]; j += 1
            toks.append(('Q', v)); i = j + 1
        else:
            m = section.match(s, i)
            if m:
                toks.append(m.group(0)); i = m.end(); continue
            j = i
            while j < n and s[j] not in ' ()"':
                j += 1
            t = s[i:j]
            m = re.fullmatch(r'\x00LIT(\d+)\x00', t)
            toks.append(('L', lits[int(m.group(1))]) if m else t)
            i = j
    return toks


def val(t):
    return t[1] if isinstance(t, tuple) else t


def parse_set(spec, maxv):
    out = set()
    for part in spec.split(','):
        if ':' in part:
            a, b = part.split(':')
            a = maxv if a == '*' else int(a); b = maxv if b == '*' else int(b)
            lo, hi = min(a, b), max(a, b)
            out.update(range(lo, hi + 1))
        else:
            out.add(maxv if part == '*' else int(part))
    return out


def decode_header(v):
    from email.header import decode_header as dh, make_header
    try:
        return str(make_header(dh(v)))
    except Exception:
        return v


def addr_list(v):
    if not v:
        return 'NIL'
    from email.utils import getaddresses
    out = []
    for name, addr in getaddresses([v]):
        if not addr:
            continue
        mb, _, host = addr.partition('@')
        out.append('(%s NIL %s %s)' % (q(name) if name else 'NIL', q(mb), q(host) if host else 'NIL'))
    return '(' + ''.join(out) + ')' if out else 'NIL'


def envelope(m):
    h = lambda k: m.get(k)
    frm = addr_list(h('From'))
    return '(%s %s %s %s %s %s %s %s %s %s)' % (q(h('Date')), q(h('Subject')), frm, frm, frm, addr_list(h('To')),
                                              addr_list(h('Cc')), addr_list(h('Bcc')), q(h('In-Reply-To')), q(h('Message-ID')))


def bodystructure(m):
    if m.is_multipart() and m.get_content_maintype() == 'multipart':
        parts = ''.join(bodystructure(p) for p in m.get_payload())
        bnd = m.get_boundary()
        return '(%s %s ("BOUNDARY" %s) NIL NIL)' % (parts, q(m.get_content_subtype().upper()), q(bnd))
    body = m.get_payload(decode=True) or b''
    params = []
    for k, v in m.get_params(header='content-type')[1:]:
        params += [q(k.upper()), q(v if isinstance(v, str) else '')]
    pstr = '(' + ' '.join(params) + ')' if params else 'NIL'
    cd = m.get('Content-Disposition')
    disp = 'NIL'
    if cd:
        dv = cd.split(';')[0].strip().upper()
        fn = m.get_filename()
        disp = '(%s %s)' % (q(dv), '("FILENAME" %s)' % q(fn) if fn else 'NIL')
    lines = ' %d' % body.count(b'\n') if m.get_content_maintype() == 'text' else ''
    cid = m.get('Content-ID')
    return '(%s %s %s %s NIL %s %d%s NIL %s NIL NIL)' % (q(m.get_content_maintype().upper()), q(m.get_content_subtype().upper()),
                                                      pstr, q(cid), q((m.get('Content-Transfer-Encoding') or '7BIT').upper()),
                                                      len(m.get_payload(decode=False) if isinstance(m.get_payload(), str) else b''),
                                                      lines, disp)


def internaldate(d, flavor):
    s = d.strftime('%d-%b-%Y %H:%M:%S %z')
    if flavor == 'gmail' and s[0] == '0':
        s = ' ' + s[1:]  # space padded day
    return '"%s"' % s


def section_bytes(msg, spec):
    raw = msg.raw
    sep = raw.find(b'\r\n\r\n')
    sepl = 4
    if sep < 0:
        sep = raw.find(b'\n\n'); sepl = 2
    head = raw[:sep + sepl] if sep >= 0 else raw
    body = raw[sep + sepl:] if sep >= 0 else b''
    s = spec.strip().upper()
    if s == '':
        return raw
    if s == 'HEADER':
        return head if head.endswith(b'\r\n\r\n') or head.endswith(b'\n\n') else head + b'\r\n'
    if s == 'TEXT':
        return body
    mm = re.fullmatch(r'HEADER\.FIELDS(\.NOT)?\s*\((.*)\)', s)
    if mm:
        names = [x.strip().lower() for x in mm.group(2).split()]
        out = b''
        unfolded = re.split(rb'\r?\n(?![ \t])', head.rstrip(b'\r\n'))
        for hl in unfolded:
            nm = hl.split(b':', 1)[0].strip().decode('latin-1').lower()
            if (nm in names) != bool(mm.group(1)):
                out += hl.replace(b'\r\n', b'\r\n').replace(b'\n', b'\r\n') if b'\r\n' not in hl else hl
                out += b'\r\n'
        return out + b'\r\n'
    if re.fullmatch(r'[\d.]+(\.MIME)?', s):
        # numbered parts
        path = [int(x) for x in re.sub(r'\.MIME$', '', s).split('.')]
        part = msg.msg
        for n in path:
            if part.is_multipart():
                part = part.get_payload()[n - 1]
            elif n != 1:
                return b''
        if s.endswith('.MIME'):
            return ''.join('%s: %s\r\n' % (k, v) for k, v in part.items()).encode('utf-8') + b'\r\n'
        if part.is_multipart():
            return b''
        p = part.get_payload()
        return (p if isinstance(p, bytes) else p.encode('utf-8', 'surrogateescape'))
    return b''


# ---------------------------------------------------------------- connection

class Conn:
    def __init__(self, reader, writer, srv, mode, tls_active):
        self.r, self.w, self.srv, self.mode = reader, writer, srv, mode
        self.tls = tls_active
        self.user = None
        self.sel = None
        self.flavor = srv.flavor_of(mode)
        self.folders = srv.folders[self.flavor]
        self.closed = False

    async def send(self, data):
        if isinstance(data, str):
            data = data.encode('utf-8', 'surrogateescape')
        self.w.write(data)
        await self.w.drain()

    def caps(self, authed=False):
        c = ['IMAP4rev1', 'LITERAL+', 'SASL-IR', 'LOGIN-REFERRALS', 'ID', 'ENABLE', 'IDLE', 'NAMESPACE', 'UIDPLUS', 'MOVE', 'CHILDREN', 'SPECIAL-USE', 'UNSELECT']
        if self.flavor == 'gmail':
            c = ['IMAP4rev1', 'UNSELECT', 'IDLE', 'NAMESPACE', 'QUOTA', 'ID', 'XLIST', 'CHILDREN', 'X-GM-EXT-1', 'UIDPLUS', 'COMPRESS=DEFLATE', 'ENABLE', 'MOVE', 'CONDSTORE', 'ESEARCH', 'UTF8=ACCEPT', 'LIST-EXTENDED', 'LIST-STATUS']
        if not self.tls and self.mode == 'dovecot-plain':
            c += ['STARTTLS', 'LOGINDISABLED']
        else:
            c += ['AUTH=PLAIN']
        return ' '.join(c)

    async def read_command(self):
        """One command with its literals; the line text has a placeholder for each literal."""
        lits = []
        text = ''
        while True:
            line = await self.r.readline()
            if not line:
                return None
            s = line.decode('utf-8', 'surrogateescape')
            m = re.search(r'\{(\d+)(\+?)\}\r?\n$', s)
            if m:
                n = int(m.group(1))
                if not m.group(2):
                    await self.send('+ Ready for literal data\r\n')
                data = await self.r.readexactly(n)
                lits.append(data)
                text += s[:m.start()] + '\x00LIT%d\x00' % (len(lits) - 1)
                continue
            text += s.rstrip('\r\n')
            return text, lits

    async def run(self):
        try:
            if self.mode == 'silent':
                await asyncio.sleep(120)
                return
            if self.mode == 'bye-greeting':
                await self.send('* BYE Too many simultaneous connections.\r\n')
                return
            if self.flavor == 'gmail':
                await self.send('* OK Gimap ready for requests from 127.0.0.1 a1b2c3d4e5\r\n')
            else:
                await self.send('* OK [CAPABILITY %s] Dovecot ready.\r\n' % self.caps())
            while True:
                got = await self.read_command()
                if got is None:
                    return
                text, lits = got
                m = re.match(r'(\S+) (\S+)(?: (.*))?$', text, re.S)
                if not m:
                    await self.send('* BAD Error in IMAP command received by server.\r\n')
                    continue
                tag, cmd, rest = m.group(1), m.group(2).upper(), m.group(3) or ''
                log('C: %s %s' % (tag, 'LOGIN <redacted>' if cmd in ('LOGIN', 'AUTHENTICATE') else cmd + ' ' + re.sub(r'\x00LIT\d+\x00', '<lit>', rest)[:160]))
                h = getattr(self, 'cmd_' + cmd.lower(), None)
                if not h:
                    await self.send('%s BAD Error in IMAP command %s: Unknown command.\r\n' % (tag, cmd))
                    continue
                stop = await h(tag, rest, lits)
                if stop:
                    return
        except (asyncio.IncompleteReadError, ConnectionResetError, BrokenPipeError):
            pass
        finally:
            try:
                self.w.close()
            except Exception:
                pass

    # -- commands
    async def cmd_capability(self, tag, rest, lits):
        await self.send('* CAPABILITY %s\r\n%s OK Pre-login capabilities listed, post-login capabilities have more.\r\n' % (self.caps(), tag))

    async def cmd_noop(self, tag, rest, lits):
        if self.sel and self.user == 'chatty@kw.test':
            await self.send('* %d EXISTS\r\n* 1 RECENT\r\n' % len(self.sel.msgs))
        await self.send('%s OK NOOP completed.\r\n' % tag)

    async def cmd_id(self, tag, rest, lits):
        await self.send('* ID NIL\r\n%s OK ID completed.\r\n' % tag)

    async def cmd_starttls(self, tag, rest, lits):
        if self.mode != 'dovecot-plain' or self.tls:
            await self.send('%s BAD TLS not available.\r\n' % tag)
            return
        await self.send('%s OK Begin TLS negotiation now.\r\n' % tag)
        loop = asyncio.get_event_loop()
        transport = self.w.transport
        protocol = transport.get_protocol()
        new = await loop.start_tls(transport, protocol, self.srv.ctx, server_side=True)
        self.w._transport = new
        self.tls = True
        log('S: TLS established via STARTTLS')

    async def _auth(self, tag, user, pw):
        ok = PASSWORDS.get(user) == pw
        if self.mode == 'dovecot-plain' and not self.tls:
            await self.send('%s NO [PRIVACYREQUIRED] Plaintext authentication disallowed on non-secure (SSL/TLS) connections.\r\n' % tag)
            return
        if user == 'alert@kw.test':
            await self.send('%s NO [ALERT] Application-specific password required: https://support.google.com/accounts/answer/185833 (Failure)\r\n' % tag)
            return
        if not ok:
            if self.flavor == 'gmail':
                await self.send('%s NO [AUTHENTICATIONFAILED] Invalid credentials (Failure)\r\n' % tag)
            else:
                await self.send('%s NO [AUTHENTICATIONFAILED] Authentication failed.\r\n' % tag)
            log('S: auth failed for %s' % user)
            return
        self.user = user
        log('S: auth ok for %s (password matched exactly)' % user)
        await self.send('%s OK [CAPABILITY %s] Logged in\r\n' % (tag, self.caps(True)))

    async def cmd_login(self, tag, rest, lits):
        toks = tokenize(rest, lits)
        if len(toks) < 2:
            await self.send('%s BAD Error in IMAP command LOGIN: Missing arguments.\r\n' % tag); return
        u, p = val(toks[0]), val(toks[1])
        u = u.decode('utf-8') if isinstance(u, bytes) else u
        p = p.decode('utf-8', 'surrogateescape') if isinstance(p, bytes) else p
        await self._auth(tag, u, p)

    async def cmd_authenticate(self, tag, rest, lits):
        parts = rest.split()
        if parts and parts[0].upper() == 'PLAIN':
            if len(parts) > 1:
                blob = base64.b64decode(parts[1])
            else:
                await self.send('+ \r\n')
                blob = base64.b64decode((await self.r.readline()).strip())
            _, u, p = blob.decode('utf-8').split('\x00')
            await self._auth(tag, u, p)
        else:
            await self.send('%s NO Unsupported authentication mechanism.\r\n' % tag)

    def need_auth(self):
        return self.user is not None

    def find(self, name):
        n = imutf7_decode(name)
        if n.upper() == 'INBOX':
            n = 'INBOX'
        return self.folders.get(n)

    async def cmd_list(self, tag, rest, lits):
        if not self.need_auth():
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        toks = [val(t) for t in tokenize(rest, lits)]
        ref, pat = (toks + ['', ''])[:2]
        rx = re.compile('^' + re.escape(pat).replace(r'\*', '.*').replace('%', '[^./]*') + '$')
        out = ''
        for name, f in self.folders.items():
            if pat and not rx.match(name):
                continue
            enc = mutf7(name)
            attrs = ' '.join(f.attrs)
            if '\\Noselect' in f.attrs and self.flavor == 'dovecot':
                delim = 'NIL'
            else:
                delim = '"%s"' % f.delim
            if '&' in enc and self.flavor == 'dovecot':
                nm = '{%d}\r\n%s' % (len(enc), enc)  # a literal folder name, legal and seen on some servers
            elif self.flavor == 'dovecot':
                nm = atom_or_q(enc)
            else:
                nm = q(enc)
            out += '* LIST (%s) %s %s\r\n' % (attrs, delim, nm)
        await self.send(out + '%s OK List completed (0.001 + 0.000 secs).\r\n' % tag)

    cmd_lsub = cmd_list

    async def cmd_status(self, tag, rest, lits):
        toks = [val(t) for t in tokenize(rest, lits)]
        f = self.find(toks[0])
        if not f or not f.selectable:
            await self.send('%s NO [NONEXISTENT] Mailbox doesn\'t exist: %s\r\n' % (tag, toks[0])); return
        items = [t.upper() for t in toks[2:] if t != ')']
        vals = []
        for it in items:
            if it == 'MESSAGES': vals.append('MESSAGES %d' % len(f.msgs))
            elif it == 'UNSEEN': vals.append('UNSEEN %d' % sum(1 for m in f.msgs if '\\Seen' not in m.flags))
            elif it == 'UIDNEXT': vals.append('UIDNEXT %d' % f.uidnext)
            elif it == 'UIDVALIDITY': vals.append('UIDVALIDITY %d' % f.uidvalidity)
        nm = atom_or_q(mutf7(f.name)) if self.flavor == 'dovecot' else q(mutf7(f.name))
        await self.send('* STATUS %s (%s)\r\n%s OK Status completed (0.001 + 0.000 secs).\r\n' % (nm, ' '.join(vals), tag))

    async def _select(self, tag, rest, lits, ro):
        if not self.need_auth():
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        toks = [val(t) for t in tokenize(rest, lits)]
        if self.user == 'bye@kw.test':
            await self.send('* BYE Autologout; idle for too long\r\n')
            return True
        if self.user == 'drop@kw.test' and False:
            return True
        f = self.find(toks[0])
        if not f or not f.selectable:
            self.sel = None
            await self.send('%s NO [NONEXISTENT] Mailbox doesn\'t exist: %s (0.001 + 0.000 secs).\r\n' % (tag, toks[0])); return
        self.sel = f
        unseen = next((i + 1 for i, m in enumerate(f.msgs) if '\\Seen' not in m.flags), 0)
        s = '* FLAGS (\\Answered \\Flagged \\Deleted \\Seen \\Draft $Forwarded)\r\n'
        s += '* OK [PERMANENTFLAGS (\\Answered \\Flagged \\Deleted \\Seen \\Draft $Forwarded \\*)] Flags permitted.\r\n'
        s += '* %d EXISTS\r\n* 0 RECENT\r\n' % len(f.msgs)
        if unseen:
            s += '* OK [UNSEEN %d] First unseen.\r\n' % unseen
        s += '* OK [UIDVALIDITY %d] UIDs valid\r\n* OK [UIDNEXT %d] Predicted next UID\r\n' % (f.uidvalidity, f.uidnext)
        await self.send(s + '%s OK [%s] %s completed (0.002 + 0.000 + 0.001 secs).\r\n' % (tag, 'READ-ONLY' if ro else 'READ-WRITE', 'Examine' if ro else 'Select'))

    async def cmd_select(self, tag, rest, lits):
        return await self._select(tag, rest, lits, False)

    async def cmd_examine(self, tag, rest, lits):
        return await self._select(tag, rest, lits, True)

    async def cmd_unselect(self, tag, rest, lits):
        self.sel = None
        await self.send('%s OK Unselect completed.\r\n' % tag)

    async def cmd_close(self, tag, rest, lits):
        self.sel = None
        await self.send('%s OK Close completed.\r\n' % tag)

    async def cmd_create(self, tag, rest, lits):
        name = imutf7_decode(val(tokenize(rest, lits)[0]))
        if name in self.folders:
            await self.send('%s NO [ALREADYEXISTS] Mailbox already exists\r\n' % tag); return
        self.folders[name] = Folder(name, ['\\HasNoChildren'], '.' if self.flavor == 'dovecot' else '/')
        await self.send('%s OK Create completed.\r\n' % tag)

    async def cmd_append(self, tag, rest, lits):
        toks = tokenize(rest, lits)
        f = self.find(val(toks[0]))
        if not f:
            await self.send('%s NO [TRYCREATE] Mailbox doesn\'t exist\r\n' % tag); return
        flags, data = [], None
        for t in toks[1:]:
            if isinstance(t, tuple) and t[0] == 'L':
                data = t[1]
        i = toks.index('(') if '(' in toks else -1
        if i >= 0:
            j = toks.index(')')
            flags = [x for x in toks[i + 1:j]]
        if data is None:
            await self.send('%s BAD Missing message literal\r\n' % tag); return
        m = f.add(data, flags)
        log('S: APPEND to %s %d bytes flags=%s' % (f.name, len(data), flags))
        await self.send('%s OK [APPENDUID %d %d] Append completed.\r\n' % (tag, f.uidvalidity, m.uid))

    def _uid_pred(self, toks, i, f):
        """A tiny SEARCH evaluator: returns the list of messages that match all keys."""
        keys = []
        while i < len(toks):
            keys.append(toks[i]); i += 1
        res = []
        maxuid = f.uidnext - 1
        k = 0
        preds = []
        while k < len(keys):
            t = val(keys[k]); T = t.upper() if isinstance(keys[k], str) else None
            if T == 'CHARSET':
                k += 2; continue
            if T == 'ALL':
                preds.append(lambda m: True)
            elif T == 'UNSEEN':
                preds.append(lambda m: '\\Seen' not in m.flags)
            elif T == 'SEEN':
                preds.append(lambda m: '\\Seen' in m.flags)
            elif T == 'ANSWERED':
                preds.append(lambda m: '\\Answered' in m.flags)
            elif T == 'DELETED':
                preds.append(lambda m: '\\Deleted' in m.flags)
            elif T in ('TEXT', 'SUBJECT', 'FROM', 'TO', 'BODY'):
                k += 1
                needle = val(keys[k])
                needle = needle.decode('utf-8', 'replace') if isinstance(needle, bytes) else needle
                needle = needle.lower()
                def mk(T, needle):
                    def p(m):
                        if T == 'SUBJECT': hay = decode_header(m.msg.get('Subject', ''))
                        elif T == 'FROM': hay = decode_header(m.msg.get('From', ''))
                        elif T == 'TO': hay = decode_header(m.msg.get('To', ''))
                        else:
                            hay = decode_header(m.raw.decode('utf-8', 'replace'))
                            for part in m.msg.walk():
                                if part.get_content_maintype() == 'text':
                                    try: hay += '\n' + part.get_payload(decode=True).decode(part.get_content_charset() or 'utf-8', 'replace')
                                    except Exception: pass
                        return needle in hay.lower()
                    return p
                preds.append(mk(T, needle))
            elif T == 'UID':
                k += 1
                s = parse_set(val(keys[k]), maxuid)
                preds.append(lambda m, s=s: m.uid in s)
            elif T == 'LARGER':
                k += 1; n = int(val(keys[k]))
                preds.append(lambda m, n=n: len(m.raw) > n)
            else:
                pass
            k += 1
        return [m for m in f.msgs if all(p(m) for p in preds)]

    async def _search(self, tag, rest, lits, uid):
        if not self.sel:
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        if self.user == 'slow@kw.test':
            log('S: stalling SEARCH')
            await asyncio.sleep(60)
            return True
        toks = tokenize(rest, lits)
        hits = self._uid_pred(toks, 0, self.sel)
        nums = [m.uid if uid else self.sel.msgs.index(m) + 1 for m in hits]
        await self.send('* SEARCH%s\r\n%s OK Search completed (0.001 + 0.000 secs).\r\n' % (''.join(' %d' % n for n in nums), tag))

    def _items(self, toks):
        items = []
        t = toks
        if t and t[0] == '(':
            t = t[1:-1]
        i = 0
        while i < len(t):
            it = t[i]
            if isinstance(it, str):
                items.append(it)
            i += 1
        # re-join HEADER.FIELDS lists already kept inside the BODY[...] token
        return items

    async def _fetch(self, tag, rest, lits, uid):
        if not self.sel:
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        f = self.sel
        m = re.match(r'(\S+)\s+(.*)$', rest, re.S)
        sset, itemtxt = m.group(1), m.group(2)
        toks = tokenize(itemtxt, lits)
        items = [x.upper() if not x.upper().startswith('BODY') else x for x in self._items(toks)]
        macros = {'ALL': ['FLAGS', 'INTERNALDATE', 'RFC822.SIZE', 'ENVELOPE'], 'FAST': ['FLAGS', 'INTERNALDATE', 'RFC822.SIZE'], 'FULL': ['FLAGS', 'INTERNALDATE', 'RFC822.SIZE', 'ENVELOPE', 'BODY']}
        if len(items) == 1 and items[0] in macros:
            items = macros[items[0]]
        if uid and 'UID' not in [x.upper() for x in items]:
            items = ['UID'] + items
        if uid:
            want = parse_set(sset, f.uidnext - 1)
            chosen = [(i + 1, x) for i, x in enumerate(f.msgs) if x.uid in want]
        else:
            want = parse_set(sset, len(f.msgs))
            chosen = [(i + 1, x) for i, x in enumerate(f.msgs) if i + 1 in want]
        implicit_seen = []
        n_sent = 0
        for seq, msg in chosen:
            parts = []
            literals_out = b''
            for it in items:
                U = it.upper()
                if U == 'UID': parts.append('UID %d' % msg.uid)
                elif U == 'FLAGS': parts.append('FLAGS (%s)' % ' '.join(sorted(msg.flags)))
                elif U == 'RFC822.SIZE': parts.append('RFC822.SIZE %d' % len(msg.raw))
                elif U == 'INTERNALDATE': parts.append('INTERNALDATE %s' % internaldate(msg.date, self.flavor))
                elif U == 'ENVELOPE': parts.append('ENVELOPE %s' % envelope(msg.msg))
                elif U in ('BODYSTRUCTURE', 'BODY'): parts.append('BODYSTRUCTURE %s' % bodystructure(msg.msg) if U == 'BODYSTRUCTURE' else 'BODY %s' % bodystructure(msg.msg))
                elif U.startswith('X-GM-MSGID'): parts.append('X-GM-MSGID %d' % (1700000000000000000 + msg.uid))
                elif U.startswith('X-GM-THRID'): parts.append('X-GM-THRID %d' % (1700000000000000000 + msg.uid))
                elif U.startswith('BODY') or U.startswith('RFC822'):
                    mm = re.match(r'BODY(\.PEEK)?\[(.*)\](?:<(\d+)(?:\.(\d+))?>)?$', it, re.I)
                    if U in ('RFC822', 'RFC822.TEXT', 'RFC822.HEADER'):
                        spec = {'RFC822': '', 'RFC822.TEXT': 'TEXT', 'RFC822.HEADER': 'HEADER'}[U]; peek = False; key = U; off = None
                    else:
                        spec = mm.group(2); peek = bool(mm.group(1)); off = (int(mm.group(3)), mm.group(4)) if mm.group(3) else None
                        key = 'BODY[%s]' % spec.upper() if not spec.upper().startswith('HEADER.FIELDS') else 'BODY[%s]' % re.sub(r'\s+', ' ', spec.upper())
                        if off:
                            key += '<%d>' % off[0]
                    data = section_bytes(msg, spec)
                    if off:
                        data = data[off[0]:off[0] + int(off[1])] if off[1] else data[off[0]:]
                    if not peek and '\\Seen' not in msg.flags:
                        msg.flags.add('\\Seen'); implicit_seen.append(msg)
                        if 'FLAGS' not in [x.upper() for x in items]:
                            parts.append('FLAGS (%s)' % ' '.join(sorted(msg.flags)))
                    if self.user == 'short@kw.test' and len(data) > 100:
                        head = ('* %d FETCH (%s %s {%d}\r\n' % (seq, ' '.join(parts), key, len(data))).encode()
                        await self.send(head + data[:len(data) // 2])
                        log('S: short literal, closing')
                        return True
                    if self.user == 'drop@kw.test':
                        head = ('* %d FETCH (%s %s {%d}\r\n' % (seq, ' '.join(parts), key, len(data))).encode()
                        await self.send(head + data[:min(40, len(data))])
                        log('S: dropped mid response')
                        return True
                    parts.append(('%s {%d}\r\n' % (key, len(data))).encode('latin-1') + data)
            line = b'* %d FETCH (' % seq
            for pi, p in enumerate(parts):
                if pi: line += b' '
                line += p if isinstance(p, bytes) else p.encode('utf-8', 'surrogateescape')
            line += b')\r\n'
            await self.send(line)
            n_sent += 1
            if self.user == 'chatty@kw.test' and n_sent == 1:
                # real servers may push these at any time between FETCH responses
                await self.send('* %d EXISTS\r\n* 1 RECENT\r\n* 2 FETCH (FLAGS (\\Seen \\Recent))\r\n' % len(f.msgs))
        await self.send('%s OK %sFetch completed (0.003 + 0.000 + 0.002 secs).\r\n' % (tag, 'UID ' if uid else ''))

    async def _store(self, tag, rest, lits, uid):
        if not self.sel:
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        m = re.match(r'(\S+)\s+([+-]?)FLAGS(\.SILENT)?\s+\((.*)\)\s*$', rest, re.I)
        if not m:
            await self.send('%s BAD Invalid arguments.\r\n' % tag); return
        f = self.sel
        want = parse_set(m.group(1), f.uidnext - 1 if uid else len(f.msgs))
        flags = set(m.group(4).split())
        out = ''
        for i, x in enumerate(f.msgs):
            if (x.uid if uid else i + 1) in want:
                if m.group(2) == '+': x.flags |= flags
                elif m.group(2) == '-': x.flags -= flags
                else: x.flags = set(flags)
                if not m.group(3):
                    out += '* %d FETCH (%sFLAGS (%s))\r\n' % (i + 1, 'UID %d ' % x.uid if uid else '', ' '.join(sorted(x.flags)))
        await self.send(out + '%s OK %sStore completed.\r\n' % (tag, 'UID ' if uid else ''))

    async def _copy_move(self, tag, rest, lits, move):
        if not self.sel:
            await self.send('%s BAD Command received in Invalid state.\r\n' % tag); return
        toks = [val(t) for t in tokenize(rest, lits)]
        dest = self.find(toks[1])
        if not dest:
            await self.send('%s NO [TRYCREATE] Mailbox doesn\'t exist: %s\r\n' % (tag, toks[1])); return
        f = self.sel
        want = parse_set(toks[0], f.uidnext - 1)
        moved = [x for x in f.msgs if x.uid in want]
        src_uids, dst_uids = [], []
        out = ''
        for x in moved:
            nm = dest.add(x.raw, [fl for fl in x.flags if fl != '\\Deleted'], x.date)
            src_uids.append(x.uid); dst_uids.append(nm.uid)
        code = '[COPYUID %d %s %s]' % (dest.uidvalidity, ','.join(map(str, src_uids)), ','.join(map(str, dst_uids)))
        if move:
            for x in moved:
                out += '* %d EXPUNGE\r\n' % (f.msgs.index(x) + 1)
                f.msgs.remove(x)
            await self.send('* OK %s Moved UIDs.\r\n%s%s OK Move completed.\r\n' % (code, out, tag))
        else:
            await self.send('%s OK %s Copy completed.\r\n' % (tag, code))

    async def _expunge(self, tag, uidset=None):
        f = self.sel
        out = ''
        for x in list(f.msgs):
            if '\\Deleted' in x.flags and (uidset is None or x.uid in uidset):
                out += '* %d EXPUNGE\r\n' % (f.msgs.index(x) + 1)
                f.msgs.remove(x)
        await self.send(out + '%s OK Expunge completed.\r\n' % tag)

    async def cmd_expunge(self, tag, rest, lits):
        await self._expunge(tag)

    async def cmd_uid(self, tag, rest, lits):
        sub, _, r = rest.partition(' ')
        sub = sub.upper()
        if sub == 'SEARCH': return await self._search(tag, r, lits, True)
        if sub == 'FETCH': return await self._fetch(tag, r, lits, True)
        if sub == 'STORE': return await self._store(tag, r, lits, True)
        if sub == 'COPY': return await self._copy_move(tag, r, lits, False)
        if sub == 'MOVE': return await self._copy_move(tag, r, lits, True)
        if sub == 'EXPUNGE': return await self._expunge(tag, parse_set(r.strip(), self.sel.uidnext - 1))
        await self.send('%s BAD Unknown UID command.\r\n' % tag)

    async def cmd_search(self, tag, rest, lits):
        return await self._search(tag, rest, lits, False)

    async def cmd_fetch(self, tag, rest, lits):
        return await self._fetch(tag, rest, lits, False)

    async def cmd_store(self, tag, rest, lits):
        return await self._store(tag, rest, lits, False)

    async def cmd_logout(self, tag, rest, lits):
        await self.send('* BYE Logging out\r\n%s OK Logout completed (0.001 + 0.000 secs).\r\n' % tag)
        return True


class Server:
    def __init__(self, ctx):
        self.ctx = ctx
        self.folders = {'dovecot': corpus('dovecot'), 'gmail': corpus('gmail')}

    @staticmethod
    def flavor_of(mode):
        return 'gmail' if mode == 'gmail-tls' else 'dovecot'

    def handler(self, mode, tls):
        async def h(reader, writer):
            c = Conn(reader, writer, self, mode, tls)
            await c.run()
        return h


async def main():
    global LOGF
    ap = argparse.ArgumentParser()
    ap.add_argument('--dovecot-plain', type=int, default=11143)
    ap.add_argument('--dovecot-tls', type=int, default=11993)
    ap.add_argument('--gmail-tls', type=int, default=12993)
    ap.add_argument('--nostarttls', type=int, default=11144)
    ap.add_argument('--bye-greeting', type=int, default=11145)
    ap.add_argument('--silent', type=int, default=11146)
    ap.add_argument('--log', default=CERT_DIR + '/server.log')
    a = ap.parse_args()
    LOGF = open(a.log, 'w')
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ctx.load_cert_chain(CERT_DIR + '/cert.pem', CERT_DIR + '/key.pem')
    srv = Server(ctx)
    servers = [
        await asyncio.start_server(srv.handler('dovecot-plain', False), '127.0.0.1', a.dovecot_plain),
        await asyncio.start_server(srv.handler('dovecot-tls', True), '127.0.0.1', a.dovecot_tls, ssl=ctx),
        await asyncio.start_server(srv.handler('gmail-tls', True), '127.0.0.1', a.gmail_tls, ssl=ctx),
        await asyncio.start_server(srv.handler('nostarttls', False), '127.0.0.1', a.nostarttls),
        await asyncio.start_server(srv.handler('bye-greeting', False), '127.0.0.1', a.bye_greeting),
        await asyncio.start_server(srv.handler('silent', False), '127.0.0.1', a.silent),
    ]
    print('READY', flush=True)
    await asyncio.gather(*(s.serve_forever() for s in servers))


if __name__ == '__main__':
    asyncio.run(main())
