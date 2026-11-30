import { useState, useCallback } from 'react';
/* ===== SVG Icons (Lucide-style, matching InsightWeb) ===== */
const Icons = {
    search: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>,
    trending: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/></svg>,
    barChart: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/></svg>,
    eye: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>,
    check: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><polyline points="20 6 9 17 4 12"/></svg>,
    x: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>,
    alert: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>,
    info: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>,
    settings: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>,
    link: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>,
    server: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><rect width="20" height="8" x="2" y="2" rx="2"/><rect width="20" height="8" x="2" y="14" rx="2"/><path d="M6 6h.01"/><path d="M6 18h.01"/></svg>,
    list: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/></svg>,
    checkList: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>,
    overview: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>,
    sparkle: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/></svg>,
    arrowUp: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>,
    arrowDown: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 5v14"/><path d="m19 12-7 7-7-7"/></svg>,
    google: <svg viewBox="0 0 24 24" fill="currentColor"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>,
    clarity: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="12" r="10"/><path d="M12 18v-4"/><path d="M8 14l4-8 4 8"/></svg>,
    refresh: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>,
    download: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>,
    clock: <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>,
};
/* ===== Tab Data ===== */
const TABS = [
    { id: 'overview', label: 'Overview', icon: Icons.overview },
    { id: 'keywords', label: 'Keywords', icon: Icons.search },
    { id: 'rising', label: 'Rising', icon: Icons.trending },
    { id: 'pages', label: 'Pages', icon: Icons.barChart },
    { id: 'clarity', label: 'Clarity', icon: Icons.eye },
    { id: 'checklist', label: 'Check list', icon: Icons.checkList },
    { id: 'backlinks', label: 'Backlinks', icon: Icons.link },
    { id: 'server', label: 'Server', icon: Icons.server },
    { id: 'settings', label: 'Settings', icon: Icons.settings },
    { id: 'skills', label: 'Skills', icon: Icons.sparkle },
];
export default function App() {
    const [activeTab, setActiveTab] = useState('overview');
    const [toasts, setToasts] = useState([]);
    const [busyBtn, setBusyBtn] = useState(null);
    const [doneBtn, setDoneBtn] = useState(null);
    const [filterPriority, setFilterPriority] = useState('all');
    const [filterRole, setFilterRole] = useState('all');
    const [searchOpen, setSearchOpen] = useState(false);
    const addToast = useCallback((type, msg) => {
        const id = Date.now();
        setToasts(t => [...t, { id, type, msg }]);
        if (type !== 'error') {
            setTimeout(() => setToasts(t => t.filter(x => x.id !== id)), 4000);
        }
    }, []);
    const removeToast = useCallback((id) => {
        setToasts(t => t.filter(x => x.id !== id));
    }, []);
    const handleBusy = (name) => {
        setBusyBtn(name);
        setTimeout(() => {
            setBusyBtn(null);
            setDoneBtn(name);
            addToast('success', `${name} completed successfully.`);
            setTimeout(() => setDoneBtn(null), 2000);
        }, 2000);
    };
    return (<div className="wp-admin-shell">
      {/* Simulated WP Admin Bar */}
      <div className="wp-admin-bar">
        <span className="wp-admin-bar__item">🔵 My Site</span>
        <span className="wp-admin-bar__item" style={{ marginLeft: 'auto' }}>Howdy, admin</span>
      </div>

      {/* Simulated WP Sidebar */}
      <nav className="wp-admin-sidebar">
        <a className="wp-admin-sidebar__item" href="#">📊 Dashboard</a>
        <a className="wp-admin-sidebar__item" href="#">📝 Posts</a>
        <a className="wp-admin-sidebar__item" href="#">📄 Pages</a>
        <a className="wp-admin-sidebar__item wp-admin-sidebar__item--active" href="#">
          <span style={{ width: 18, height: 18, display: 'inline-flex' }}>{Icons.overview}</span>
          InsightWeb
        </a>
        <a className="wp-admin-sidebar__item" href="#">🔌 Plugins</a>
        <a className="wp-admin-sidebar__item" href="#">🎨 Appearance</a>
        <a className="wp-admin-sidebar__item" href="#">⚙️ Settings</a>
      </nav>

      {/* Main Content */}
      <main className="wp-admin-content">
        <div className="pw-ui">
          <div className="wrap">
            {/* Page Header */}
            <div className="insightweb-head">
              <h1 className="insightweb-head__title">InsightWeb</h1>
              <div className="insightweb-head__meta">
                <span>v1.6.0</span>
                <span>example.com</span>
                <span>Last sync: 2 hours ago</span>
              </div>
            </div>

            {/* Tab Navigation */}
            <div className="nav-tab-wrapper">
              {TABS.map(tab => (<button key={tab.id} className={`nav-tab ${activeTab === tab.id ? 'nav-tab-active' : ''}`} onClick={() => setActiveTab(tab.id)}>
                  <span className="insightweb-ico">{tab.icon}</span>
                  {tab.label}
                </button>))}
            </div>

            {/* ===== OVERVIEW TAB ===== */}
            {activeTab === 'overview' && (<>
                {/* Notices */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Notices</div>
                  <div className="insightweb-notice insightweb-notice--success">
                    <span className="insightweb-ico">{Icons.check}</span>
                    <div className="insightweb-notice-body">
                      <strong>Search Console</strong> data is up to date. Last import ran 2 hours ago.
                    </div>
                    <button className="insightweb-notice-x" aria-label="Dismiss">{Icons.x}</button>
                  </div>
                  <div className="insightweb-notice insightweb-notice--warning">
                    <span className="insightweb-ico">{Icons.alert}</span>
                    <div className="insightweb-notice-body">
                      <strong>Clarity</strong> token has not been tested. <a href="#" style={{ color: 'inherit', textDecoration: 'underline' }}>Test now</a>
                    </div>
                    <button className="insightweb-notice-x" aria-label="Dismiss">{Icons.x}</button>
                  </div>
                  <div className="insightweb-notice insightweb-notice--info">
                    <span className="insightweb-ico">{Icons.info}</span>
                    <div className="insightweb-notice-body">
                      3 pages have striking-distance keywords. See Recommendations below.
                    </div>
                  </div>
                </div>

                {/* KPI Cards */}
                <div className="test-section">
                  <div className="test-section__title">🧪 KPI Cards</div>
                  <div className="insightweb-cards insightweb-cards--6">
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.search}</span> Clicks (28d)
                      </div>
                      <div className="insightweb-kpi__value">1,247</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--up">
                          <span className="insightweb-ico">{Icons.arrowUp}</span> +12%
                        </span>
                      </div>
                    </div>
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.eye}</span> Impressions
                      </div>
                      <div className="insightweb-kpi__value">34,891</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--up">
                          <span className="insightweb-ico">{Icons.arrowUp}</span> +8%
                        </span>
                      </div>
                    </div>
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.barChart}</span> Click Rate
                      </div>
                      <div className="insightweb-kpi__value">3.6%</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--down">
                          <span className="insightweb-ico">{Icons.arrowDown}</span> −0.4%
                        </span>
                      </div>
                    </div>
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.trending}</span> Avg Position
                      </div>
                      <div className="insightweb-kpi__value">14.2</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--up">
                          <span className="insightweb-ico">{Icons.arrowUp}</span> +1.8
                        </span>
                      </div>
                    </div>
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.list}</span> Keywords
                      </div>
                      <div className="insightweb-kpi__value">482</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--up">
                          <span className="insightweb-ico">{Icons.arrowUp}</span> +23
                        </span>
                      </div>
                    </div>
                    <div className="insightweb-kpi">
                      <div className="insightweb-kpi__label">
                        <span className="insightweb-ico">{Icons.link}</span> Backlinks
                      </div>
                      <div className="insightweb-kpi__value">156</div>
                      <div className="insightweb-kpi__delta">
                        <span className="insightweb-delta insightweb-delta--up">
                          <span className="insightweb-ico">{Icons.arrowUp}</span> +7
                        </span>
                      </div>
                    </div>
                  </div>
                </div>

                {/* Chart */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Chart (Clicks per Day)</div>
                  <div className="insightweb-card">
                    <div className="insightweb-chart">
                      <svg className="insightweb-chart__svg" viewBox="0 0 600 180" preserveAspectRatio="none">
                        {/* Grid lines */}
                        <line className="insightweb-grid-line" x1="40" y1="20" x2="580" y2="20"/>
                        <line className="insightweb-grid-line" x1="40" y1="60" x2="580" y2="60"/>
                        <line className="insightweb-grid-line" x1="40" y1="100" x2="580" y2="100"/>
                        <line className="insightweb-grid-line" x1="40" y1="140" x2="580" y2="140"/>
                        {/* Axis */}
                        <line className="insightweb-axis-line" x1="40" y1="160" x2="580" y2="160"/>
                        {/* Bars */}
                        {[35, 52, 48, 65, 72, 58, 80, 95, 88, 76, 92, 110, 105, 98].map((h, i) => (<rect key={i} className="insightweb-mark-bar" x={50 + i * 37} y={160 - h} width="24" height={h} rx="3"/>))}
                        {/* Line overlay */}
                        <path className="insightweb-mark-line" d={`M62,${160 - 40} L99,${160 - 55} L136,${160 - 50} L173,${160 - 68} L210,${160 - 75} L247,${160 - 60} L284,${160 - 82} L321,${160 - 95} L358,${160 - 90} L395,${160 - 78} L432,${160 - 94} L469,${160 - 112} L506,${160 - 107} L543,${160 - 100}`}/>
                        {/* Area under line */}
                        <path className="insightweb-mark-area" d={`M62,${160 - 40} L99,${160 - 55} L136,${160 - 50} L173,${160 - 68} L210,${160 - 75} L247,${160 - 60} L284,${160 - 82} L321,${160 - 95} L358,${160 - 90} L395,${160 - 78} L432,${160 - 94} L469,${160 - 112} L506,${160 - 107} L543,${160 - 100} L543,160 L62,160 Z`}/>
                        {/* Axis labels */}
                        {['Nov 17', 'Nov 20', 'Nov 23', 'Nov 26', 'Nov 29'].map((label, i) => (<text key={i} className="insightweb-axis-label" x={62 + i * 120} y="175" textAnchor="middle">{label}</text>))}
                      </svg>
                      <ul className="insightweb-legend">
                        <li className="s1">Clicks</li>
                        <li className="s2">7-day avg</li>
                      </ul>
                    </div>
                  </div>
                </div>

                {/* Recommendations */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Recommendations</div>
                  <ul className="insightweb-rows">
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-mono">1</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Striking distance: "content marketing strategy"</h3>
                        <p className="insightweb-row__desc">Position 8, 342 impressions/week. Move to top 5 with internal links and updated content.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--warning">
                          <span className="insightweb-ico">{Icons.alert}</span> P2
                        </span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className={`insightweb-btn insightweb-btn--sm ${doneBtn === 'explain-1' ? 'insightweb-btn--done' : ''}`} onClick={() => addToast('info', 'AI explanation requested for "content marketing strategy"')}>
                          <span className="insightweb-ico">{Icons.sparkle}</span> Explain with AI
                        </button>
                        <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost">
                          <span className="insightweb-ico">{Icons.eye}</span> View
                        </button>
                      </div>
                    </li>
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-mono">2</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Low clicks for position: /blog/seo-guide</h3>
                        <p className="insightweb-row__desc">Position 3, but click rate 1.2% vs expected 5.8%. Title may need updating.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--error">
                          <span className="insightweb-ico">{Icons.alert}</span> P1
                        </span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm insightweb-btn--danger">
                          <span className="insightweb-ico">{Icons.alert}</span> Fix now
                        </button>
                      </div>
                    </li>
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-mono">3</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Duplicate addresses: /about and /about/</h3>
                        <p className="insightweb-row__desc">Search Console counts both forms. Pick one canonical and redirect the other.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--info">
                          <span className="insightweb-ico">{Icons.info}</span> P3
                        </span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost">
                          <span className="insightweb-ico">{Icons.link}</span> Details
                        </button>
                      </div>
                    </li>
                  </ul>
                </div>

                {/* Priorities */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Priorities Grid</div>
                  <div className="insightweb-card">
                    <h3 className="insightweb-h3">Priorities</h3>
                    <ul className="insightweb-prio-list">
                      <li><strong>P1:</strong> 2</li>
                      <li><strong>P2:</strong> 5</li>
                      <li><strong>P3:</strong> 12</li>
                      <li><strong>P4:</strong> 8</li>
                      <li><strong>P5:</strong> 3</li>
                      <li><strong>P6:</strong> 0</li>
                    </ul>
                  </div>
                </div>

                {/* Buttons showcase */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Buttons</div>
                  <div className="insightweb-btn-group" style={{ marginBottom: 12 }}>
                    <button className="insightweb-btn insightweb-btn--primary">Primary</button>
                    <button className="insightweb-btn">Secondary</button>
                    <button className="insightweb-btn insightweb-btn--ghost">Ghost</button>
                    <button className="insightweb-btn insightweb-btn--danger">Danger</button>
                    <button className="insightweb-btn" disabled>Disabled</button>
                  </div>
                  <div className="insightweb-btn-group" style={{ marginBottom: 12 }}>
                    <button className="insightweb-btn insightweb-btn--sm insightweb-btn--primary">Small</button>
                    <button className="insightweb-btn insightweb-btn--sm">Small</button>
                    <button className="insightweb-btn insightweb-btn--lg">Large</button>
                  </div>
                  <div className="insightweb-btn-group">
                    <button className={`insightweb-btn ${busyBtn === 'sync' ? '' : doneBtn === 'sync' ? 'insightweb-btn--done' : ''}`} aria-busy={busyBtn === 'sync' ? 'true' : undefined} onClick={() => handleBusy('sync')}>
                      <span className="insightweb-ico">{Icons.refresh}</span>
                      {busyBtn === 'sync' ? 'Syncing…' : doneBtn === 'sync' ? 'Done!' : 'Sync now'}
                    </button>
                    <button className={`insightweb-btn insightweb-btn--primary ${busyBtn === 'import' ? '' : ''}`} aria-busy={busyBtn === 'import' ? 'true' : undefined} onClick={() => handleBusy('import')}>
                      <span className="insightweb-ico">{Icons.download}</span>
                      {busyBtn === 'import' ? 'Importing…' : 'Import data'}
                    </button>
                    <button className="insightweb-btn" onClick={() => addToast('success', 'Settings saved.')}>
                      <span className="insightweb-ico">{Icons.check}</span> Save settings
                    </button>
                    <button className="insightweb-btn insightweb-btn--danger" onClick={() => addToast('error', 'Connection failed. Check your API key.')}>
                      <span className="insightweb-ico">{Icons.x}</span> Disconnect
                    </button>
                  </div>
                </div>
              </>)}

            {/* ===== KEYWORDS TAB ===== */}
            {activeTab === 'keywords' && (<>
                <div className="test-section">
                  <div className="test-section__title">🧪 Toolbar with Filters</div>
                  <div className="insightweb-toolbar">
                    <div style={{ position: 'relative' }}>
                      <input type="search" placeholder="Search keywords…" style={{
                width: searchOpen ? '16rem' : '2.5rem',
                transition: 'width 0.15s ease',
                paddingLeft: searchOpen ? '2rem' : '0.5rem',
            }} onFocus={() => setSearchOpen(true)} onBlur={(e) => { if (!e.target.value)
            setSearchOpen(false); }}/>
                      {!searchOpen && (<span style={{ position: 'absolute', left: 8, top: '50%', transform: 'translateY(-50%)', pointerEvents: 'none', color: '#5f6368' }}>
                          <span className="insightweb-ico">{Icons.search}</span>
                        </span>)}
                    </div>
                    <select value={filterPriority} onChange={e => setFilterPriority(e.target.value)}>
                      <option value="all">All priorities</option>
                      <option value="p1">P1 – Critical</option>
                      <option value="p2">P2 – High</option>
                      <option value="p3">P3 – Medium</option>
                      <option value="p4">P4 – Low</option>
                    </select>
                    <select value={filterRole} onChange={e => setFilterRole(e.target.value)}>
                      <option value="all">All roles</option>
                      <option value="focus">Focus keyword</option>
                      <option value="secondary">Secondary</option>
                      <option value="supporting">Supporting</option>
                    </select>
                    <span className="insightweb-meta">482 keywords</span>
                  </div>

                  {/* Filter pills */}
                  <div className="insightweb-pills">
                    <button className="insightweb-pill insightweb-pill--choice" aria-pressed={filterPriority === 'all'} onClick={() => setFilterPriority('all')}>All</button>
                    <button className="insightweb-pill insightweb-pill--choice" aria-pressed={filterPriority === 'p1'} onClick={() => setFilterPriority('p1')}>P1 <span className="insightweb-pill--count">2</span></button>
                    <button className="insightweb-pill insightweb-pill--choice" aria-pressed={filterPriority === 'p2'} onClick={() => setFilterPriority('p2')}>P2 <span className="insightweb-pill--count">5</span></button>
                    <button className="insightweb-pill insightweb-pill--choice" aria-pressed={filterPriority === 'p3'} onClick={() => setFilterPriority('p3')}>P3 <span className="insightweb-pill--count">12</span></button>
                  </div>
                </div>

                <div className="test-section">
                  <div className="test-section__title">🧪 Keywords Table</div>
                  <div className="insightweb-table-wrap">
                    <table className="insightweb-table">
                      <thead>
                        <tr>
                          <th>Keyword</th>
                          <th>Position</th>
                          <th>Impressions</th>
                          <th>Clicks</th>
                          <th>Score</th>
                          <th>Priority</th>
                          <th>Role</th>
                          <th>Action</th>
                        </tr>
                      </thead>
                      <tbody>
                        {[
                { kw: 'content marketing strategy', pos: 8, imp: 1240, clicks: 42, score: 85, pri: 'P2', role: 'Focus' },
                { kw: 'seo guide for beginners', pos: 3, imp: 890, clicks: 11, score: 92, pri: 'P1', role: 'Focus' },
                { kw: 'wordpress seo plugin', pos: 14, imp: 2100, clicks: 65, score: 78, pri: 'P2', role: 'Secondary' },
                { kw: 'keyword research tools', pos: 6, imp: 560, clicks: 28, score: 71, pri: 'P3', role: 'Supporting' },
                { kw: 'backlink checker', pos: 22, imp: 3400, clicks: 120, score: 64, pri: 'P3', role: 'Secondary' },
                { kw: 'page speed optimization', pos: 11, imp: 780, clicks: 18, score: 88, pri: 'P2', role: 'Focus' },
                { kw: 'google search console setup', pos: 5, imp: 420, clicks: 35, score: 95, pri: 'P1', role: 'Focus' },
                { kw: 'internal linking strategy', pos: 18, imp: 1560, clicks: 22, score: 55, pri: 'P4', role: 'Supporting' },
            ].map((row, i) => (<tr key={i} className={row.pri === 'P1' ? 'insightweb-row--error' : row.pri === 'P2' ? 'insightweb-row--warning' : ''}>
                            <td style={{ fontWeight: 500 }}>{row.kw}</td>
                            <td>{row.pos}</td>
                            <td>{row.imp.toLocaleString()}</td>
                            <td>{row.clicks}</td>
                            <td>
                              <div className={`insightweb-score ${row.score >= 80 ? 'insightweb-score--hi' : row.score >= 60 ? 'insightweb-score--mid' : ''}`}>
                                <span>{row.score}</span>
                                <div className="insightweb-score__bar"><span style={{ width: `${row.score}%` }}></span></div>
                              </div>
                            </td>
                            <td>
                              <span className={`insightweb-status ${row.pri === 'P1' ? 'insightweb-status--error' : row.pri === 'P2' ? 'insightweb-status--warning' : 'insightweb-status--neutral'}`}>
                                {row.pri}
                              </span>
                            </td>
                            <td><span className="insightweb-pill">{row.role}</span></td>
                            <td>
                              <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost">
                                <span className="insightweb-ico">{Icons.eye}</span> View
                              </button>
                            </td>
                          </tr>))}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>)}

            {/* ===== SETTINGS TAB ===== */}
            {activeTab === 'settings' && (<>
                <div className="test-section">
                  <div className="test-section__title">🧪 Connected Services</div>
                  <ul className="insightweb-rows">
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-ico" style={{ width: '1.5rem', height: '1.5rem', color: '#4285f4' }}>{Icons.google}</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Google Search Console</h3>
                        <p className="insightweb-row__desc">Reads search performance data: queries, pages, clicks, impressions, positions.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--success">
                          <span className="insightweb-ico">{Icons.check}</span> Connected
                        </span>
                        <span className="insightweb-meta">via Site Kit</span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm" onClick={() => addToast('success', 'Search Console data refreshed.')}>
                          <span className="insightweb-ico">{Icons.refresh}</span> Sync
                        </button>
                      </div>
                    </li>
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-ico" style={{ width: '1.5rem', height: '1.5rem', color: '#f9ab00' }}>{Icons.barChart}</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Google Analytics 4</h3>
                        <p className="insightweb-row__desc">Reads visitor sessions, page views, and engagement metrics.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--success">
                          <span className="insightweb-ico">{Icons.check}</span> Connected
                        </span>
                        <span className="insightweb-meta">via Site Kit</span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm">
                          <span className="insightweb-ico">{Icons.refresh}</span> Sync
                        </button>
                      </div>
                    </li>
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-ico" style={{ width: '1.5rem', height: '1.5rem', color: '#0078d4' }}>{Icons.clarity}</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Microsoft Clarity</h3>
                        <p className="insightweb-row__desc">UX and behaviour telemetry: rage clicks, dead clicks, scroll depth.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--warning">
                          <span className="insightweb-ico">{Icons.clock}</span> Not tested
                        </span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm" onClick={() => addToast('info', 'Clarity token test sent…')}>
                          Test key
                        </button>
                      </div>
                    </li>
                    <li className="insightweb-row">
                      <div className="insightweb-row__mark">
                        <span className="insightweb-mono">B</span>
                      </div>
                      <div className="insightweb-row__main">
                        <h3 className="insightweb-row__name">Bing Webmaster</h3>
                        <p className="insightweb-row__desc">Crawl stats, backlinks and keyword data from Bing.</p>
                      </div>
                      <div className="insightweb-row__status">
                        <span className="insightweb-status insightweb-status--error">
                          <span className="insightweb-ico">{Icons.x}</span> No key
                        </span>
                      </div>
                      <div className="insightweb-row__actions">
                        <button className="insightweb-btn insightweb-btn--sm insightweb-btn--primary">
                          Add key
                        </button>
                      </div>
                    </li>
                  </ul>
                </div>

                {/* Settings form */}
                <div className="test-section">
                  <div className="test-section__title">🧪 Settings Form</div>
                  <div className="insightweb-card">
                    <h3 className="insightweb-h3">Schedule</h3>
                    <div style={{ display: 'grid', gridTemplateColumns: '220px 1fr', gap: '12px 24px', alignItems: 'start' }}>
                      <label style={{ font: 'var(--insightweb-text-label)', paddingTop: 8 }}>Import frequency</label>
                      <div>
                        <select style={{ width: '100%', maxWidth: '20rem' }}>
                          <option>Once a day</option>
                          <option>Twice a day</option>
                          <option>Once a week</option>
                        </select>
                        <p className="insightweb-meta" style={{ marginTop: 4 }}>Next run in 6 hours.</p>
                      </div>

                      <label style={{ font: 'var(--insightweb-text-label)', paddingTop: 8 }}>Striking distance</label>
                      <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                        <span>Position</span>
                        <input type="number" defaultValue={4} style={{ width: '4rem' }}/>
                        <span>to</span>
                        <input type="number" defaultValue={20} style={{ width: '4rem' }}/>
                      </div>

                      <label style={{ font: 'var(--insightweb-text-label)', paddingTop: 8 }}>Visitor counting</label>
                      <div>
                        <label style={{ display: 'flex', alignItems: 'center', gap: 8, font: 'var(--insightweb-text-body)', cursor: 'pointer' }}>
                          <input type="checkbox"/> Count visitors by country and shortened IP
                        </label>
                        <p className="insightweb-meta" style={{ marginTop: 4 }}>Off by default. When on, daily counts only; no full IP stored.</p>
                      </div>

                      <label style={{ font: 'var(--insightweb-text-label)', paddingTop: 8 }}>404 and search log</label>
                      <div>
                        <label style={{ display: 'flex', alignItems: 'center', gap: 8, font: 'var(--insightweb-text-body)', cursor: 'pointer' }}>
                          <input type="checkbox" defaultChecked/> Log 404 paths and internal searches
                        </label>
                      </div>
                    </div>
                    <div className="insightweb-actions">
                      <button className="insightweb-btn insightweb-btn--primary" onClick={() => addToast('success', 'Settings saved.')}>
                        <span className="insightweb-ico">{Icons.check}</span> Save changes
                      </button>
                    </div>
                  </div>
                </div>
              </>)}

            {/* ===== RISING TAB ===== */}
            {activeTab === 'rising' && (<div className="test-section">
                <div className="test-section__title">🧪 Rising Terms</div>
                <div className="insightweb-table-wrap">
                  <table className="insightweb-table">
                    <thead>
                      <tr>
                        <th>Term</th>
                        <th>Source</th>
                        <th>Growth</th>
                        <th>First seen</th>
                        <th>Last seen</th>
                        <th>Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      {[
                { term: 'AI content writing', source: 'Google', growth: '+340%', first: 'Nov 12', last: 'Nov 29' },
                { term: 'search generative experience', source: 'Google', growth: '+180%', first: 'Nov 8', last: 'Nov 29' },
                { term: 'zero-click search', source: 'Autocomplete', growth: '+95%', first: 'Nov 18', last: 'Nov 28' },
                { term: 'voice search optimization', source: 'Related', growth: '+72%', first: 'Nov 15', last: 'Nov 27' },
                { term: ' topical authority', source: 'Google', growth: '+58%', first: 'Nov 20', last: 'Nov 29' },
            ].map((row, i) => (<tr key={i}>
                          <td style={{ fontWeight: 500 }}>{row.term}</td>
                          <td><span className="insightweb-pill">{row.source}</span></td>
                          <td>
                            <span className="insightweb-delta insightweb-delta--up">
                              <span className="insightweb-ico">{Icons.arrowUp}</span> {row.growth}
                            </span>
                          </td>
                          <td>{row.first}</td>
                          <td>{row.last}</td>
                          <td>
                            <div className="insightweb-btn-group">
                              <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost" onClick={() => addToast('success', `"${row.term}" noted.`)}>
                                Note
                              </button>
                              <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost" onClick={() => addToast('info', `"${row.term}" dismissed.`)}>
                                Dismiss
                              </button>
                            </div>
                          </td>
                        </tr>))}
                    </tbody>
                  </table>
                </div>
              </div>)}

            {/* ===== PAGES TAB ===== */}
            {activeTab === 'pages' && (<div className="test-section">
                <div className="test-section__title">🧪 Pages Table</div>
                <div className="insightweb-table-wrap">
                  <table className="insightweb-table">
                    <thead>
                      <tr>
                        <th>Page</th>
                        <th>Impressions</th>
                        <th>Clicks</th>
                        <th>Position</th>
                        <th>Keywords</th>
                      </tr>
                    </thead>
                    <tbody>
                      {[
                { page: '/', imp: 8420, clicks: 312, pos: 4.2, kw: 48 },
                { page: '/blog/seo-guide', imp: 5640, clicks: 89, pos: 3.1, kw: 32 },
                { page: '/blog/content-marketing', imp: 3210, clicks: 145, pos: 7.8, kw: 24 },
                { page: '/tools/keyword-research', imp: 2890, clicks: 201, pos: 5.4, kw: 18 },
                { page: '/about', imp: 1450, clicks: 42, pos: 2.1, kw: 6 },
            ].map((row, i) => (<tr key={i}>
                          <td style={{ fontWeight: 500 }}>
                            <a href="#" style={{ color: 'var(--insightweb-text)', textDecoration: 'underline' }}>{row.page}</a>
                          </td>
                          <td>{row.imp.toLocaleString()}</td>
                          <td>{row.clicks}</td>
                          <td>{row.pos}</td>
                          <td><span className="insightweb-pill--count">{row.kw}</span></td>
                        </tr>))}
                    </tbody>
                  </table>
                </div>
              </div>)}

            {/* ===== BACKLINKS TAB ===== */}
            {activeTab === 'backlinks' && (<div className="test-section">
                <div className="test-section__title">🧪 Backlinks</div>
                <div className="insightweb-table-wrap">
                  <table className="insightweb-table">
                    <thead>
                      <tr>
                        <th>Referring site</th>
                        <th>Linked page</th>
                        <th>Anchor</th>
                        <th>Links</th>
                      </tr>
                    </thead>
                    <tbody>
                      {[
                { site: 'moz.com', page: '/blog/seo-guide', anchor: 'SEO guide for beginners', count: 3 },
                { site: 'ahrefs.com', page: '/tools/keyword-research', anchor: 'keyword research tool', count: 2 },
                { site: 'searchenginejournal.com', page: '/blog/content-marketing', anchor: 'content marketing tips', count: 1 },
                { site: 'neilpatel.com', page: '/', anchor: 'example.com', count: 4 },
            ].map((row, i) => (<tr key={i}>
                          <td>
                            <span className="insightweb-name">
                              <span className="insightweb-mono" style={{ fontSize: '0.7rem' }}>{row.site[0].toUpperCase()}</span>
                              {row.site}
                            </span>
                          </td>
                          <td><code style={{ font: 'var(--insightweb-text-code)' }}>{row.page}</code></td>
                          <td>{row.anchor}</td>
                          <td><span className="insightweb-pill--count">{row.count}</span></td>
                        </tr>))}
                    </tbody>
                  </table>
                </div>
              </div>)}

            {/* ===== SERVER TAB ===== */}
            {activeTab === 'server' && (<div className="test-section">
                <div className="test-section__title">🧪 Server Status</div>
                <div className="insightweb-cards insightweb-cards--6" style={{ gridTemplateColumns: 'repeat(4, 1fr)' }}>
                  <div className="insightweb-kpi">
                    <div className="insightweb-kpi__label">robots.txt</div>
                    <div className="insightweb-kpi__value" style={{ fontSize: '1.25rem' }}>
                      <span className="insightweb-status insightweb-status--success">
                        <span className="insightweb-ico">{Icons.check}</span> OK
                      </span>
                    </div>
                  </div>
                  <div className="insightweb-kpi">
                    <div className="insightweb-kpi__label">llms.txt</div>
                    <div className="insightweb-kpi__value" style={{ fontSize: '1.25rem' }}>
                      <span className="insightweb-status insightweb-status--error">
                        <span className="insightweb-ico">{Icons.x}</span> Missing
                      </span>
                    </div>
                  </div>
                  <div className="insightweb-kpi">
                    <div className="insightweb-kpi__label">Sitemap</div>
                    <div className="insightweb-kpi__value" style={{ fontSize: '1.25rem' }}>
                      <span className="insightweb-status insightweb-status--success">
                        <span className="insightweb-ico">{Icons.check}</span> OK
                      </span>
                    </div>
                  </div>
                  <div className="insightweb-kpi">
                    <div className="insightweb-kpi__label">Canonical</div>
                    <div className="insightweb-kpi__value" style={{ fontSize: '1.25rem' }}>
                      <span className="insightweb-status insightweb-status--warning">
                        <span className="insightweb-ico">{Icons.alert}</span> Mixed
                      </span>
                    </div>
                  </div>
                </div>
              </div>)}

            {/* ===== CHECKLIST TAB ===== */}
            {activeTab === 'checklist' && (<div className="test-section">
                <div className="test-section__title">🧪 Monthly Check List</div>
                <div className="insightweb-card">
                  <h3 className="insightweb-h3">November 2026</h3>
                  <ul className="insightweb-rows">
                    {[
                { task: 'Review striking-distance keywords', status: 'done', date: 'Nov 28' },
                { task: 'Check crawl errors in Search Console', status: 'done', date: 'Nov 25' },
                { task: 'Update meta descriptions for low-CTR pages', status: 'pending', date: '' },
                { task: 'Run PageSpeed on key pages', status: 'pending', date: '' },
                { task: 'Review rising terms and note opportunities', status: 'pending', date: '' },
                { task: 'Check for new backlinks', status: 'overdue', date: 'Was Nov 15' },
            ].map((item, i) => (<li className="insightweb-row" key={i}>
                        <div className="insightweb-row__mark">
                          {item.status === 'done'
                    ? <span className="insightweb-ico" style={{ color: 'var(--insightweb-success-icon)' }}>{Icons.check}</span>
                    : item.status === 'overdue'
                        ? <span className="insightweb-ico" style={{ color: 'var(--insightweb-error-icon)' }}>{Icons.alert}</span>
                        : <span className="insightweb-ico" style={{ color: 'var(--insightweb-text-muted)' }}>{Icons.clock}</span>}
                        </div>
                        <div className="insightweb-row__main">
                          <h3 className="insightweb-row__name">{item.task}</h3>
                        </div>
                        <div className="insightweb-row__status">
                          <span className={`insightweb-status ${item.status === 'done' ? 'insightweb-status--success' : item.status === 'overdue' ? 'insightweb-status--error' : 'insightweb-status--neutral'}`}>
                            {item.status === 'done' ? 'Done' : item.status === 'overdue' ? 'Overdue' : 'Pending'}
                          </span>
                          {item.date && <span className="insightweb-meta">{item.date}</span>}
                        </div>
                        <div className="insightweb-row__actions">
                          <button className="insightweb-btn insightweb-btn--sm insightweb-btn--ghost">
                            {item.status === 'done' ? 'View' : 'Do now'}
                          </button>
                        </div>
                      </li>))}
                  </ul>
                </div>
              </div>)}

            {/* ===== CLARITY TAB ===== */}
            {activeTab === 'clarity' && (<div className="test-section">
                <div className="test-section__title">🧪 Clarity – Empty State</div>
                <div className="insightweb-state">
                  <div className="insightweb-state__head">
                    <span className="insightweb-ico">{Icons.clarity}</span>
                    Microsoft Clarity
                  </div>
                  <p className="insightweb-state__text">
                    No Clarity data yet. Add your Clarity project token under Settings → Keys to start collecting UX telemetry.
                  </p>
                  <div className="insightweb-state__actions">
                    <button className="insightweb-btn insightweb-btn--primary" onClick={() => setActiveTab('settings')}>
                      <span className="insightweb-ico">{Icons.settings}</span> Go to Settings
                    </button>
                  </div>
                </div>
              </div>)}

            {/* ===== SKILLS TAB ===== */}
            {activeTab === 'skills' && (<div className="test-section">
                <div className="test-section__title">🧪 Skills</div>
                <div className="insightweb-card" style={{ marginBottom: 16 }}>
                  <h3 className="insightweb-h3">Daily Search Console Import</h3>
                  <dl style={{ display: 'grid', gridTemplateColumns: '9rem 1fr', gap: '8px 16px', margin: 0 }}>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>What</dt>
                    <dd style={{ margin: 0 }}>Reads yesterday's queries and pages from Search Console.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>When</dt>
                    <dd style={{ margin: 0 }}>Once a day, between 6 and 8 AM.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Reads</dt>
                    <dd style={{ margin: 0 }}>Google Search Console API (via Site Kit or service account).</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Stores</dt>
                    <dd style={{ margin: 0 }}>One row per query per day in <code style={{ font: 'var(--insightweb-text-code)' }}>{'{prefix}'}insightweb_sc_queries</code>.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Sends out</dt>
                    <dd style={{ margin: 0 }}>Nothing. Data stays on your server.</dd>
                  </dl>
                </div>
                <div className="insightweb-card" style={{ marginBottom: 16 }}>
                  <h3 className="insightweb-h3">Keyword Scoring</h3>
                  <dl style={{ display: 'grid', gridTemplateColumns: '9rem 1fr', gap: '8px 16px', margin: 0 }}>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>What</dt>
                    <dd style={{ margin: 0 }}>Assigns each keyword a score (0–100) based on impressions, position, and click rate.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>When</dt>
                    <dd style={{ margin: 0 }}>After each Search Console import.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Reads</dt>
                    <dd style={{ margin: 0 }}>Stored Search Console rows; Rank Math focus keywords when active.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Stores</dt>
                    <dd style={{ margin: 0 }}>Score and priority in <code style={{ font: 'var(--insightweb-text-code)' }}>{'{prefix}'}insightweb_si_items</code>.</dd>
                    <dt style={{ color: 'var(--insightweb-text-muted)', font: 'var(--insightweb-text-meta)' }}>Sends out</dt>
                    <dd style={{ margin: 0 }}>Nothing.</dd>
                  </dl>
                </div>
                <button className="insightweb-btn" onClick={() => addToast('success', 'SKILL.md downloaded.')}>
                  <span className="insightweb-ico">{Icons.download}</span> Download as skill (SKILL.md)
                </button>
              </div>)}

            {/* ===== LOADING STATE DEMO ===== */}
            {activeTab === 'overview' && (<div className="test-section">
                <div className="test-section__title">🧪 Skeleton Loading</div>
                <div className="insightweb-card">
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                    <div className="insightweb-skel insightweb-skel--w2"></div>
                    <div className="insightweb-skel insightweb-skel--w3"></div>
                    <div className="insightweb-skel insightweb-skel--w1"></div>
                    <div className="insightweb-skel insightweb-skel--w2"></div>
                  </div>
                </div>
              </div>)}

            {/* ===== TOAST TRIGGER ===== */}
            <div className="test-section">
              <div className="test-section__title">🧪 Toast Notifications</div>
              <div className="insightweb-btn-group">
                <button className="insightweb-btn insightweb-btn--sm" onClick={() => addToast('success', 'Data imported successfully.')}>
                  + Success toast
                </button>
                <button className="insightweb-btn insightweb-btn--sm" onClick={() => addToast('info', 'Processing your request…')}>
                  + Info toast
                </button>
                <button className="insightweb-btn insightweb-btn--sm insightweb-btn--danger" onClick={() => addToast('error', 'Connection timed out. Please try again.')}>
                  + Error toast (sticky)
                </button>
              </div>
            </div>

          </div>
        </div>
      </main>

      {/* Toast Stack */}
      <div className="insightweb-toasts">
        {toasts.map(t => (<div key={t.id} className={`insightweb-toast insightweb-toast--${t.type}`}>
            <span className="insightweb-ico">
              {t.type === 'success' ? Icons.check : t.type === 'error' ? Icons.alert : Icons.info}
            </span>
            <p className="insightweb-toast__msg">{t.msg}</p>
            <button className="insightweb-toast__x" onClick={() => removeToast(t.id)} aria-label="Dismiss">
              <span className="insightweb-ico" style={{ width: 14, height: 14 }}>{Icons.x}</span>
            </button>
          </div>))}
      </div>
    </div>);
}
