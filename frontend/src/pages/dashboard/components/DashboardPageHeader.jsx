/** Kopfzeile einer Dashboard-Seite: Titel, optionaler Untertitel und rechts optionale Aktionen (children). */
export default function DashboardPageHeader({ title, subtitle, children }) {
    return (
        <header className="dashboard__page-header">
            <div>
                <h1>{title}</h1>
                {subtitle && <p>{subtitle}</p>}
            </div>
            {children && <div className="dashboard__page-actions">{children}</div>}
        </header>
    );
}
