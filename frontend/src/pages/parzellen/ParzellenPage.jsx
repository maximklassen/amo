import { useEffect, useState } from 'react';
import { getParcels, updateParcel } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import ParzellenKarte from '@/components/parzellen/ParzellenKarte.jsx';
import ParzellenLegende from '@/components/parzellen/ParzellenLegende.jsx';
import ParzellenDetail from '@/components/parzellen/ParzellenDetail.jsx';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './ParzellenPage.module.css';

export default function ParzellenPage() {
    const { user } = useAuth();
    const isVorstand = user?.role === 'vorstand';

    const [parcels, setParcels] = useState(null);
    const [error, setError] = useState('');
    const [selectedId, setSelectedId] = useState(null);

    useEffect(() => {
        let cancelled = false;

        // Nur der Vorstand bekommt mit full=true auch den Pächter (das Backend prüft die Rolle selbst)
        getParcels(isVorstand ? { full: true } : undefined)
            .then((data) => !cancelled && setParcels(data))
            .catch((err) => !cancelled && setError(err.message));

        return () => { cancelled = true; };
    }, [isVorstand]);

    // Speichern aus der Detailkarte: Antwort des Servers in die Liste übernehmen (Pächter und is_mine bleiben erhalten)
    const handleSave = async (id, data) => {
        // new_meters: automatisch angelegte Zähler (gehören nicht zur Parzelle), die Karte zeigt sie als Hinweis
        const { new_meters: newMeters = [], ...updated } = await updateParcel(id, data);
        setParcels((current) => current.map((parcel) => (parcel.id === id ? { ...parcel, ...updated } : parcel)));
        return newMeters;
    };

    const selected = parcels?.find((parcel) => parcel.id === selectedId) ?? null;

    return (
        <div className={styles.page}>
            <div className="container">
                <header className={styles.intro}>
                    <h1>Parzellen</h1>
                    <p>Der Lageplan zeigt alle Parzellen der Anlage. Wähle eine Parzelle, um Größe und Ausstattung zu sehen.</p>
                </header>

                {error && <Notice type="error">Die Parzellen konnten nicht geladen werden: {error}</Notice>}

                {!error && !parcels && <p className={styles.loading}>Lageplan wird geladen…</p>}

                {parcels && parcels.length === 0 && <p className={styles.loading}>Es sind noch keine Parzellen angelegt.</p>}

                {parcels && parcels.length > 0 && (
                    <div className={styles.layout}>
                        <section className={styles.mapCard} aria-label="Lageplan">
                            <ParzellenKarte parcels={parcels} selectedId={selectedId} onSelect={setSelectedId} />
                            <ParzellenLegende parcels={parcels} showMine={Boolean(user)} />
                        </section>

                        <ParzellenDetail parcel={selected} showTenant={isVorstand} onSave={isVorstand ? handleSave : null} />
                    </div>
                )}
                <div className={styles.actions} style={{ marginTop: 20 }}>
                    <a className="btn btn--primary" href='/warteliste'>
                        Zur Warteliste
                    </a>
                </div>
            </div>
        </div>
    );
}
