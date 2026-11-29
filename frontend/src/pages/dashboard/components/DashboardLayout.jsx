import { Link, Outlet, useMatch } from 'react-router-dom';
import './Dashboard.css';

export default function DashboardLayout() {
    const isOverview = useMatch('/mein-garten');

    return (
        <div className="dashboard container">
            {!isOverview && (
                <Link className="dashboard__back" to="/mein-garten">
                    ← Übersicht
                </Link>
            )}
            <section className="dashboard__content">
                <Outlet />
            </section>
        </div>
    );
}
