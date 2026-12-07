import { Link, Outlet, useMatch } from 'react-router-dom';
import './Dashboard.css';

/** Rahmen für alle Seiten unter /mein-garten; auf Unterseiten erscheint ein Link zurück zur Übersicht. */
export default function DashboardLayout() {
    const isOverview = useMatch('/mein-garten');

    return (
        <div className="dashboard">
            <div className="container">
                {!isOverview && (
                    <Link className="dashboard__back" to="/mein-garten">
                        ← Übersicht
                    </Link>
                )}
                <Outlet />
            </div>
        </div>
    );
}
