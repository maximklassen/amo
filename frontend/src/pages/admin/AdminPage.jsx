// Platzhalter für den Vorstandsbereich (Parzellen, Pachtverträge und Mitglieder verwalten).
// Erreichbar nur für die Rolle "vorstand" (siehe ProtectedRoute in App.jsx).
export default function AdminPage() {
    return (
        <div className="container" style={{ padding: '40px 24px' }}>
            <h1>Verwaltung</h1>
            <p style={{ marginTop: 12 }}>Hier entsteht der Vorstandsbereich.</p>
        </div>
    );
}
