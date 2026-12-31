import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import * as Tooltip from '@radix-ui/react-tooltip';
import * as Popover from '@radix-ui/react-popover';
import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import * as AlertDialog from '@radix-ui/react-alert-dialog';
import * as Dialog from '@radix-ui/react-dialog';
import * as Checkbox from '@radix-ui/react-checkbox';
import { Command } from 'cmdk';
import {
	Check,
	Columns3,
	Download,
	Rows3,
	Search,
	X,
	CornerDownLeft,
} from 'lucide-react';
import './radix.css';

/* ── Helpers ─────────────────────────────────────────────────────────────── */

type Density = 'compact' | 'comfortable' | 'spacious';

interface ColMeta {
	index: number;
	label: string;
}

interface NavCommand {
	label: string;
	href: string;
	group: string;
}

function getStorageKey(suffix: string): string {
	const params = new URLSearchParams(window.location.search);
	const tab = params.get('tab') || 'overview';
	const sec = params.get('section') || '';
	return `iw_rx_${tab}_${sec}_${suffix}`;
}

function readJson<T>(key: string, fallback: T): T {
	try {
		const raw = window.localStorage.getItem(key);
		return raw ? (JSON.parse(raw) as T) : fallback;
	} catch {
		return fallback;
	}
}

function writeJson(key: string, value: unknown): void {
	try {
		window.localStorage.setItem(key, JSON.stringify(value));
	} catch {
		// ignore quota errors
	}
}

function csvCell(text: string): string {
	const clean = text.replace(/\s+/g, ' ').trim();
	if (/[",\n]/.test(clean)) {
		return `"${clean.replace(/"/g, '""')}"`;
	}
	return clean;
}

function exportTableCsv(table: HTMLTableElement, hiddenCols: Set<number>): void {
	const headers: string[] = [];
	const headerCells = Array.from(table.querySelectorAll('thead tr:first-child th, thead tr:first-child td'));
	headerCells.forEach((cell, i) => {
		if (!hiddenCols.has(i)) {
			headers.push(csvCell(cell.textContent || ''));
		}
	});
	const lines: string[] = [headers.join(',')];
	const rows = Array.from(table.querySelectorAll('tbody tr'));
	rows.forEach((tr) => {
		if (tr.classList.contains('iw-rx-row-hidden') || tr.classList.contains('no-items')) {
			return;
		}
		const cells = Array.from(tr.children);
		const rowOut: string[] = [];
		cells.forEach((td, i) => {
			if (!hiddenCols.has(i)) {
				rowOut.push(csvCell(td.textContent || ''));
			}
		});
		if (rowOut.length > 0) {
			lines.push(rowOut.join(','));
		}
	});
	const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
	const url = URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	const params = new URLSearchParams(window.location.search);
	a.download = `insightweb-${params.get('tab') || 'overview'}.csv`;
	document.body.appendChild(a);
	a.click();
	document.body.removeChild(a);
	URL.revokeObjectURL(url);
}

function exportTableJson(table: HTMLTableElement, hiddenCols: Set<number>): void {
	const headers: string[] = [];
	const headerCells = Array.from(table.querySelectorAll('thead tr:first-child th, thead tr:first-child td'));
	headerCells.forEach((cell, i) => {
		headers.push((cell.textContent || '').replace(/Sort (ascending|descending)\.?/gi, '').replace(/\s+/g, ' ').trim());
	});
	const out: Record<string, string>[] = [];
	table.querySelectorAll('tbody tr').forEach((tr) => {
		if (tr.classList.contains('iw-rx-row-hidden') || tr.classList.contains('no-items')) return;
		const row: Record<string, string> = {};
		Array.from(tr.children).forEach((td, i) => {
			if (!hiddenCols.has(i) && headers[i]) {
				row[headers[i]] = (td.textContent || '').replace(/\s+/g, ' ').trim();
			}
		});
		if (Object.keys(row).length > 0) out.push(row);
	});
	const blob = new Blob([JSON.stringify(out, null, 2)], { type: 'application/json;charset=utf-8;' });
	const url = URL.createObjectURL(blob);
	const a = document.createElement('a');
	a.href = url;
	const params = new URLSearchParams(window.location.search);
	a.download = `insightweb-${params.get('tab') || 'overview'}.json`;
	document.body.appendChild(a);
	a.click();
	document.body.removeChild(a);
	URL.revokeObjectURL(url);
}

/* ── 1. Data Table Toolbar (Radix Popover + DropdownMenu + Checkbox) ─────── */

function TableToolbar({
	table,
	tableId,
	inline = false,
}: {
	table: HTMLTableElement;
	tableId: string;
	inline?: boolean;
}) {
	const cols = useMemo<ColMeta[]>(() => {
		const row = table.querySelector('thead tr:first-child');
		if (!row) return [];
		return Array.from(row.children)
			.map((el, index) => ({
				index,
				label: (el.textContent || '').replace(/Sort (ascending|descending)\.?/gi, '').replace(/\s+/g, ' ').trim(),
			}))
			.filter((c) => c.label.length > 0);
	}, [table]);

	const colStorageKey = getStorageKey(`cols_${tableId}`);
	const densityStorageKey = getStorageKey(`density_${tableId}`);

	const [query, setQuery] = useState('');
	const [hiddenCols, setHiddenCols] = useState<Set<number>>(() => new Set(readJson<number[]>(colStorageKey, [])));
	const [density, setDensity] = useState<Density>(() => readJson<Density>(densityStorageKey, 'comfortable'));
	const [visibleCount, setVisibleCount] = useState<number>(0);
	const [totalCount, setTotalCount] = useState<number>(0);

	// Apply column visibility
	useEffect(() => {
		const applyToRow = (tr: Element) => {
			Array.from(tr.children).forEach((cell, idx) => {
				if (hiddenCols.has(idx)) {
					cell.classList.add('iw-rx-col-hidden');
				} else {
					cell.classList.remove('iw-rx-col-hidden');
				}
			});
		};
		table.querySelectorAll('thead tr, tbody tr, tfoot tr').forEach(applyToRow);
		writeJson(colStorageKey, Array.from(hiddenCols));
	}, [hiddenCols, table, colStorageKey]);

	// Apply density
	useEffect(() => {
		table.dataset.iwDensity = density;
		writeJson(densityStorageKey, density);
	}, [density, table, densityStorageKey]);

	// Apply instant row filter
	useEffect(() => {
		const q = query.trim().toLowerCase();
		const rows = Array.from(table.querySelectorAll('tbody tr')).filter(
			(tr) => !tr.classList.contains('no-items') && tr.children.length > 0,
		);
		let shown = 0;
		rows.forEach((tr) => {
			const match = !q || (tr.textContent || '').toLowerCase().includes(q);
			tr.classList.toggle('iw-rx-row-hidden', !match);
			if (match) shown++;
		});
		setTotalCount(rows.length);
		setVisibleCount(shown);
	}, [query, table]);

	const toggleCol = (idx: number) => {
		setHiddenCols((prev) => {
			const next = new Set(prev);
			if (next.has(idx)) {
				next.delete(idx);
			} else if (cols.length - next.size > 1) {
				next.add(idx);
			}
			return next;
		});
	};

	const densityLabels: Record<Density, string> = {
		compact: 'Compact',
		comfortable: 'Comfortable',
		spacious: 'Spacious',
	};

	return (
		<Tooltip.Provider delayDuration={250}>
			<div
				className={inline ? 'iw-rx-toolbar iw-rx-toolbar--inline' : 'iw-rx-toolbar'}
				role="region"
				aria-label="Table controls"
			>
				{!inline && (
					<div className="iw-rx-toolbar-left">
						<div className="iw-rx-search-wrap">
							<Search size={14} className="iw-rx-search-ico" aria-hidden="true" />
							<input
								type="search"
								className="iw-rx-search-input"
								placeholder="Filter visible rows…"
								aria-label="Filter visible rows"
								value={query}
								onChange={(e) => setQuery(e.target.value)}
							/>
							{query && (
								<button
									type="button"
									className="iw-rx-search-clear"
									aria-label="Clear filter"
									onClick={() => setQuery('')}
								>
									<X size={12} />
								</button>
							)}
						</div>
						{totalCount > 0 && (
							<span className={`iw-rx-count-pill${query.trim() ? ' iw-rx-count-pill--active' : ''}`} aria-live="polite">
								{query ? `${visibleCount} / ${totalCount}` : `${totalCount} rows`}
							</span>
						)}
					</div>
				)}

				<div className="iw-rx-toolbar-right">
					{cols.length > 2 && (
						<Popover.Root>
							<Tooltip.Root>
								<Tooltip.Trigger asChild>
									<Popover.Trigger asChild>
										<button type="button" className="iw-rx-btn" aria-label="Toggle columns">
											<Columns3 size={14} aria-hidden="true" />
											<span>Columns</span>
										</button>
									</Popover.Trigger>
								</Tooltip.Trigger>
								<Tooltip.Portal>
									<Tooltip.Content className="iw-rx-tooltip" sideOffset={6}>
										Show or hide table columns (saved per tab)
										<Tooltip.Arrow className="iw-rx-tooltip-arrow" />
									</Tooltip.Content>
								</Tooltip.Portal>
							</Tooltip.Root>
							<Popover.Portal>
								<Popover.Content className="iw-rx-popover" align="end" sideOffset={6}>
									<div className="iw-rx-popover-title">Visible columns</div>
									<div className="iw-rx-col-list">
										{cols.map((c) => {
											const checked = !hiddenCols.has(c.index);
											return (
												<label key={c.index} className="iw-rx-col-item">
													<Checkbox.Root
														className="iw-rx-checkbox"
														checked={checked}
														onCheckedChange={() => toggleCol(c.index)}
													>
														<Checkbox.Indicator>
															<Check size={11} strokeWidth={3} />
														</Checkbox.Indicator>
													</Checkbox.Root>
													<span>{c.label}</span>
												</label>
											);
										})}
									</div>
									{hiddenCols.size > 0 && (
										<>
											<div className="iw-rx-menu-sep" />
											<button
												type="button"
												className="iw-rx-menu-item"
												onClick={() => setHiddenCols(new Set())}
											>
												Reset all columns
											</button>
										</>
									)}
								</Popover.Content>
							</Popover.Portal>
						</Popover.Root>
					)}

					<DropdownMenu.Root>
						<Tooltip.Root>
							<Tooltip.Trigger asChild>
								<DropdownMenu.Trigger asChild>
									<button type="button" className="iw-rx-btn" aria-label="Row density">
										<Rows3 size={14} aria-hidden="true" />
										<span>{densityLabels[density]}</span>
									</button>
								</DropdownMenu.Trigger>
							</Tooltip.Trigger>
							<Tooltip.Portal>
								<Tooltip.Content className="iw-rx-tooltip" sideOffset={6}>
									Adjust row height and reading density
									<Tooltip.Arrow className="iw-rx-tooltip-arrow" />
								</Tooltip.Content>
							</Tooltip.Portal>
						</Tooltip.Root>
						<DropdownMenu.Portal>
							<DropdownMenu.Content className="iw-rx-menu" align="end" sideOffset={6}>
								{(['compact', 'comfortable', 'spacious'] as Density[]).map((d) => (
									<DropdownMenu.Item
										key={d}
										className="iw-rx-menu-item"
										onSelect={() => setDensity(d)}
									>
										<span>{densityLabels[d]}</span>
										{density === d && <Check size={14} className="iw-rx-menu-check" />}
									</DropdownMenu.Item>
								))}
							</DropdownMenu.Content>
						</DropdownMenu.Portal>
					</DropdownMenu.Root>

					<Tooltip.Root>
						<Tooltip.Trigger asChild>
							<button
								type="button"
								className="iw-rx-btn"
								aria-label="Export visible rows as CSV"
								onClick={() => exportTableCsv(table, hiddenCols)}
							>
								<Download size={14} aria-hidden="true" />
								<span>CSV</span>
							</button>
						</Tooltip.Trigger>
						<Tooltip.Portal>
							<Tooltip.Content className="iw-rx-tooltip" sideOffset={6}>
								Download currently visible rows &amp; columns as CSV
								<Tooltip.Arrow className="iw-rx-tooltip-arrow" />
							</Tooltip.Content>
						</Tooltip.Portal>
					</Tooltip.Root>

					<Tooltip.Root>
						<Tooltip.Trigger asChild>
							<button
								type="button"
								className="iw-rx-btn"
								aria-label="Export visible rows as JSON"
								onClick={() => exportTableJson(table, hiddenCols)}
							>
								<Download size={14} aria-hidden="true" />
								<span>JSON</span>
							</button>
						</Tooltip.Trigger>
						<Tooltip.Portal>
							<Tooltip.Content className="iw-rx-tooltip" sideOffset={6}>
								Download currently visible rows &amp; columns as JSON
								<Tooltip.Arrow className="iw-rx-tooltip-arrow" />
							</Tooltip.Content>
						</Tooltip.Portal>
					</Tooltip.Root>
				</div>
			</div>
		</Tooltip.Provider>
	);
}

/* ── 2. Global Radix AlertDialog for [data-insightweb-confirm] ───────────── */

interface ConfirmState {
	open: boolean;
	message: string;
	onConfirm: (() => void) | null;
}

function ConfirmDialogHost() {
	const [state, setState] = useState<ConfirmState>({ open: false, message: '', onConfirm: null });
	const bypassRef = useRef<WeakSet<EventTarget>>(new WeakSet());

	useEffect(() => {
		const labels = (window as unknown as { insightwebConfirm?: { cancel?: string; confirm?: string } }).insightwebConfirm || {};
		const onClick = (e: MouseEvent) => {
			const target = (e.target as HTMLElement | null)?.closest?.('[data-insightweb-confirm]') as HTMLElement | null;
			if (!target || target.tagName === 'FORM') return;
			if (bypassRef.current.has(target)) {
				bypassRef.current.delete(target);
				return;
			}
			const msg = target.getAttribute('data-insightweb-confirm') || '';
			if (!msg) return;
			e.preventDefault();
			e.stopImmediatePropagation();
			setState({
				open: true,
				message: msg,
				onConfirm: () => {
					bypassRef.current.add(target);
					target.click();
				},
			});
		};
		const onSubmit = (e: SubmitEvent) => {
			const form = e.target as HTMLFormElement | null;
			if (!form || !form.hasAttribute('data-insightweb-confirm')) return;
			if (bypassRef.current.has(form)) {
				bypassRef.current.delete(form);
				return;
			}
			const msg = form.getAttribute('data-insightweb-confirm') || '';
			if (!msg) return;
			e.preventDefault();
			e.stopImmediatePropagation();
			setState({
				open: true,
				message: msg,
				onConfirm: () => {
					bypassRef.current.add(form);
					if (typeof form.requestSubmit === 'function') {
						form.requestSubmit();
					} else {
						form.submit();
					}
				},
			});
		};
		document.addEventListener('click', onClick, true);
		document.addEventListener('submit', onSubmit, true);
		void labels;
		return () => {
			document.removeEventListener('click', onClick, true);
			document.removeEventListener('submit', onSubmit, true);
		};
	}, []);

	const labels = (window as unknown as { insightwebConfirm?: { cancel?: string; confirm?: string } }).insightwebConfirm || {};

	return (
		<AlertDialog.Root open={state.open} onOpenChange={(open) => setState((s) => ({ ...s, open }))}>
			<AlertDialog.Portal>
				<AlertDialog.Overlay className="iw-rx-overlay" />
				<AlertDialog.Content className="iw-rx-dialog">
					<AlertDialog.Title className="iw-rx-dialog-title">Confirm action</AlertDialog.Title>
					<AlertDialog.Description className="iw-rx-dialog-desc">{state.message}</AlertDialog.Description>
					<div className="iw-rx-dialog-actions">
						<AlertDialog.Cancel asChild>
							<button type="button" className="iw-rx-btn">
								{labels.cancel || 'Cancel'}
							</button>
						</AlertDialog.Cancel>
						<AlertDialog.Action asChild>
							<button
								type="button"
								className="iw-rx-btn iw-rx-btn--danger"
								onClick={() => {
									const fn = state.onConfirm;
									setState({ open: false, message: '', onConfirm: null });
									if (fn) fn();
								}}
							>
								{labels.confirm || 'Confirm'}
							</button>
						</AlertDialog.Action>
					</div>
				</AlertDialog.Content>
			</AlertDialog.Portal>
		</AlertDialog.Root>
	);
}

/* ── 3. Floating Radix Tooltip for [data-iw-tip] and title attrs ─────────── */

function GlobalTooltipHost() {
	const [tip, setTip] = useState<{ text: string; rect: DOMRect } | null>(null);
	const tooltipId = 'iw-rx-global-tooltip';

	useEffect(() => {
		let activeTarget: Element | null = null;
		let prevDescribedBy: string | null = null;

		const detach = () => {
			if (!activeTarget) return;
			if (null === prevDescribedBy) {
				activeTarget.removeAttribute('aria-describedby');
			} else {
				activeTarget.setAttribute('aria-describedby', prevDescribedBy);
			}
			activeTarget = null;
			prevDescribedBy = null;
		};

		const resolveText = (el: EventTarget | null): { text: string; target: Element } | null => {
			if (!(el instanceof Element)) return null;
			const target = el.closest('[data-iw-tip], .insightweb-info, .insightweb-topnav a[title], button[title], th abbr[title]');
			if (!target) return null;
			if (target.hasAttribute('title') && !target.hasAttribute('data-iw-tip')) {
				const t = target.getAttribute('title') || '';
				if (t) {
					target.setAttribute('data-iw-tip', t);
					target.removeAttribute('title');
				}
			}
			const text = target.getAttribute('data-iw-tip') || '';
			return text ? { text, target } : null;
		};

		const show = (e: Event) => {
			const res = resolveText(e.target);
			if (!res) return;
			detach();
			activeTarget = res.target;
			prevDescribedBy = res.target.getAttribute('aria-describedby');
			const ids = prevDescribedBy ? prevDescribedBy.split(/\s+/).filter(Boolean) : [];
			if (!ids.includes(tooltipId)) ids.push(tooltipId);
			res.target.setAttribute('aria-describedby', ids.join(' '));
			setTip({ text: res.text, rect: res.target.getBoundingClientRect() });
		};
		const hide = () => {
			detach();
			setTip(null);
		};
		const onKey = (e: KeyboardEvent) => {
			if ('Escape' === e.key) hide();
		};

		document.addEventListener('pointerenter', show, true);
		document.addEventListener('focusin', show, true);
		document.addEventListener('pointerleave', hide, true);
		document.addEventListener('focusout', hide, true);
		document.addEventListener('scroll', hide, true);
		document.addEventListener('keydown', onKey, true);
		return () => {
			detach();
			document.removeEventListener('pointerenter', show, true);
			document.removeEventListener('focusin', show, true);
			document.removeEventListener('pointerleave', hide, true);
			document.removeEventListener('focusout', hide, true);
			document.removeEventListener('scroll', hide, true);
			document.removeEventListener('keydown', onKey, true);
		};
	}, []);

	if (!tip) return null;

	const left = Math.max(12, Math.min(window.innerWidth - 292, tip.rect.left + tip.rect.width / 2 - 140));
	const placeBelow = tip.rect.top < 56;
	const top = placeBelow ? tip.rect.bottom + 8 : tip.rect.top - 8;

	return (
		<div
			id={tooltipId}
			className="iw-rx-tooltip"
			role="tooltip"
			style={{
				position: 'fixed',
				left: `${left}px`,
				top: `${top}px`,
				transform: placeBelow ? 'none' : 'translateY(-100%)',
			}}
		>
			{tip.text}
		</div>
	);
}

/* ── 4. Command Palette (⌘K / Ctrl+K) ────────────────────────────────────── */

function CommandPaletteHost() {
	const [open, setOpen] = useState(false);

	const commands = useMemo<NavCommand[]>(() => {
		const found: NavCommand[] = [];
		const seen = new Set<string>();
		document.querySelectorAll('.insightweb-topnav a[href], .insightweb-settings-tabs a[href]').forEach((a) => {
			const href = a.getAttribute('href') || '';
			const label = (a.textContent || '').replace(/\s+/g, ' ').trim();
			if (!href || !label || seen.has(href)) return;
			seen.add(href);
			const group = a.closest('.insightweb-settings-tabs') || href.includes('section=') ? 'Settings' : 'Navigation';
			found.push({ label, href, group });
		});
		return found;
	}, [open]);

	useEffect(() => {
		const onKey = (e: KeyboardEvent) => {
			if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
				e.preventDefault();
				setOpen((v) => !v);
			}
		};
		document.addEventListener('keydown', onKey);
		return () => document.removeEventListener('keydown', onKey);
	}, []);

	// Mount a subtle ⌘K trigger button in the InsightWeb header if present
	useEffect(() => {
		const header = document.querySelector('.insightweb-topnav__inner, .insightweb-topnav');
		if (!header || header.querySelector('.iw-rx-cmdk-trigger')) return;
		const btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'iw-rx-cmdk-trigger';
		btn.setAttribute('aria-label', 'Open quick jump menu');
		btn.innerHTML = '<span>Jump</span><kbd class="iw-rx-kbd">⌘K</kbd>';
		btn.addEventListener('click', () => setOpen(true));
		header.appendChild(btn);
	}, []);

	const groups = useMemo(() => {
		const map = new Map<string, NavCommand[]>();
		commands.forEach((c) => {
			if (!map.has(c.group)) map.set(c.group, []);
			map.get(c.group)!.push(c);
		});
		return Array.from(map.entries());
	}, [commands]);

	return (
		<Dialog.Root open={open} onOpenChange={setOpen}>
			<Dialog.Portal>
				<Dialog.Overlay className="iw-rx-overlay" />
				<Dialog.Content className="iw-rx-cmdk-content" aria-label="Quick navigation">
					<Dialog.Title className="screen-reader-text">Jump to InsightWeb screen</Dialog.Title>
					<Command label="Jump to InsightWeb screen">
						<Command.Input placeholder="Jump to any tab or setting…" autoFocus />
						<Command.List>
							<Command.Empty>No matching screen found.</Command.Empty>
							{groups.map(([groupName, items]) => (
								<Command.Group key={groupName} heading={groupName}>
									{items.map((item) => (
										<Command.Item
											key={item.href}
											value={`${item.group} ${item.label}`}
											onSelect={() => {
												setOpen(false);
												window.location.href = item.href;
											}}
										>
											<span>{item.label}</span>
											<CornerDownLeft size={12} style={{ marginLeft: 'auto', opacity: 0.45 }} />
										</Command.Item>
									))}
								</Command.Group>
							))}
						</Command.List>
					</Command>
				</Dialog.Content>
			</Dialog.Portal>
		</Dialog.Root>
	);
}

/* ── 5. Radix Right-Side Slide-Over Drawer for Keyword Evidence (?kw_detail=) */

function KwDetailDrawerHost() {
	const [open, setOpen] = useState(false);
	const [loading, setLoading] = useState(false);
	const [title, setTitle] = useState('Keyword evidence');
	const [html, setHtml] = useState('');

	useEffect(() => {
		const onClick = (e: MouseEvent) => {
			if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
			const target = e.target;
			if (!(target instanceof Element)) return;
			const link = target.closest('a[href*="kw_detail="]') as HTMLAnchorElement | null;
			if (!link || !link.href) return;
			e.preventDefault();
			setOpen(true);
			setLoading(true);
			setTitle('Keyword evidence');
			setHtml('');
			fetch(link.href, { credentials: 'same-origin' })
				.then((r) => r.text())
				.then((docText) => {
					const doc = new DOMParser().parseFromString(docText, 'text/html');
					const panel = doc.querySelector('.insightweb-kw-detail, #insightweb-kw-detail, .postbox');
					if (panel) {
						const h = panel.querySelector('h2, h3');
						if (h && h.textContent) setTitle(h.textContent.trim());
						setHtml(panel.innerHTML);
					} else {
						window.location.href = link.href;
					}
				})
				.catch(() => {
					window.location.href = link.href;
				})
				.finally(() => setLoading(false));
		};
		document.addEventListener('click', onClick, true);
		return () => document.removeEventListener('click', onClick, true);
	}, []);

	return (
		<Dialog.Root open={open} onOpenChange={setOpen}>
			<Dialog.Portal>
				<Dialog.Overlay className="iw-rx-overlay" />
				<Dialog.Content className="iw-rx-drawer" aria-describedby={undefined}>
					<div className="iw-rx-drawer-head">
						<Dialog.Title className="iw-rx-drawer-title">{title}</Dialog.Title>
						<Dialog.Close asChild>
							<button type="button" className="iw-rx-btn" aria-label="Close drawer">
								<X size={16} aria-hidden="true" />
							</button>
						</Dialog.Close>
					</div>
					<div className="iw-rx-drawer-body">
						{loading ? (
							<p className="description">Loading evidence…</p>
						) : (
							<div dangerouslySetInnerHTML={{ __html: html }} />
						)}
					</div>
				</Dialog.Content>
			</Dialog.Portal>
		</Dialog.Root>
	);
}

/* ── Boot & Table Discovery ──────────────────────────────────────────────── */

const mountedRoots = new WeakMap<HTMLTableElement, Root>();

function enhanceTables() {
	const tables = Array.from(
		document.querySelectorAll<HTMLTableElement>('.wrap table.wp-list-table, .wrap table.insightweb-table, .wrap table.widefat'),
	);
	tables.forEach((table, idx) => {
		if (mountedRoots.has(table)) return;
		const rows = table.querySelectorAll('tbody tr');
		if (rows.length < 2) return; // Don't clutter single-row empty tables
		table.classList.add('iw-rx-table-enhanced');

		// Overview summary cards and compact summary tables stay clean with zero redundant toolbars.
		if (
			table.closest('.insightweb-boxes') ||
			table.closest('#insightweb-overview-top') ||
			table.closest('.iw-summary-card')
		) {
			mountedRoots.set(table, { render() {}, unmount() {} } as unknown as Root);
			return;
		}

		// When a WP_List_Table already has .tablenav.top, mount compact utilities inline inside it
		// so every table has ONE unified action/filter bar instead of two stacked bars.
		const scope = table.closest('.insightweb-bulk-form, form') || table.parentElement;
		const existingNav = scope ? scope.querySelector('.tablenav.top') : null;
		const host = document.createElement('div');
		if (existingNav) {
			host.className = 'iw-rx-toolbar-host iw-rx-toolbar-host--inline alignleft actions';
			existingNav.appendChild(host);
			const root = createRoot(host);
			root.render(<TableToolbar table={table} tableId={table.id || String(idx)} inline />);
			mountedRoots.set(table, root);
			return;
		}

		host.className = 'iw-rx-toolbar-host';
		const scrollWrap = table.closest('.insightweb-table-wrap') || table;
		if (!scrollWrap.parentNode) return;
		scrollWrap.parentNode.insertBefore(host, scrollWrap);
		const root = createRoot(host);
		root.render(<TableToolbar table={table} tableId={table.id || String(idx)} />);
		mountedRoots.set(table, root);
	});
}

function boot() {
	if (!document.body.classList.contains('pw-ui')) return;
	const portal = document.createElement('div');
	portal.id = 'insightweb-radix-root';
	document.body.appendChild(portal);
	createRoot(portal).render(
		<>
			<GlobalTooltipHost />
			<ConfirmDialogHost />
			<CommandPaletteHost />
			<KwDetailDrawerHost />
		</>,
	);

	enhanceTables();

	// Re-enhance tables loaded dynamically inside Overview AJAX boxes
	let timer: number | undefined;
	const observer = new MutationObserver(() => {
		window.clearTimeout(timer);
		timer = window.setTimeout(enhanceTables, 180);
	});
	const wrap = document.querySelector('.wrap');
	if (wrap) {
		observer.observe(wrap, { childList: true, subtree: true });
	}
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', boot);
} else {
	boot();
}
