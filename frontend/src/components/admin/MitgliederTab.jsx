import { useEffect, useState } from 'react';
import { Ban, RotateCcw } from 'lucide-react';
import { blockUser, changeUserRole, getUsers, unblockUser } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './Admin.module.css';

const ROLES = [
    { value: 'bewerber', label: 'Bewerber' },
    { value: 'paechter', label: 'Pächter' },
    { value: 'vorstand', label: 'Vorstand' },
];

const fullName = (u) => [u.first_name, u.last_name].filter(Boolean).join(' ') || '—';

/** Vorstand: Mitglieder suchen, Rolle ändern, Konten sperren und entsperren. */
export default function MitgliederTab() {
    const { user: me } = useAuth();
    const [members, setMembers] = useState(null);
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [search, setSearch] = useState('');
    const [query, setQuery] = useState('');
    const [role, setRole] = useState('');
    const [status, setStatus] = useState('');
    const [busyId, setBusyId] = useState(null);
    const [confirmId, setConfirmId] = useState(null);

    // Suchtext erst nach kurzer Pause an die API schicken
    useEffect(() => {
        const timer = setTimeout(() => setQuery(search.trim()), 300);
        return () => clearTimeout(timer);
    }, [search]);

    useEffect(() => {
        let cancelled = false;

        getUsers({ search: query, role, blocked: status === '' ? undefined : status === 'blocked' })
            .then((list) => { if (!cancelled) { setMembers(list); setError(''); } })
            .catch((err) => { if (!cancelled) setError(err.message); });

        return () => { cancelled = true; };
    }, [query, role, status]);

    const replace = (updated) =>
        setMembers((current) => current.map((m) => (m.id === updated.id ? updated : m)));

    async function run(member, action, message) {
        setBusyId(member.id);
        setError('');
        setSuccess('');

        try {
            replace(await action());
            setSuccess(message);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusyId(null);
            setConfirmId(null);
        }
    }

    const handleRole = (member, newRole) =>
        run(member, () => changeUserRole(member.id, newRole),
            `${fullName(member)} ist jetzt ${ROLES.find((r) => r.value === newRole).label}.`);

    const handleBlock = (member) =>
        run(member, () => blockUser(member.id), `${fullName(member)} wurde gesperrt.`);

    const handleUnblock = (member) =>
        run(member, () => unblockUser(member.id), `${fullName(member)} wurde entsperrt.`);

    return (
        <section aria-label="Mitglieder">
            <div className={styles.toolbar}>
                <input
                    type="search" className={styles.search} placeholder="Name oder E-Mail suchen …"
                    aria-label="Mitglieder suchen" value={search} maxLength={100}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select className={styles.select} aria-label="Nach Rolle filtern" value={role} onChange={(e) => setRole(e.target.value)}>
                    <option value="">Alle Rollen</option>
                    {ROLES.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                </select>
                <select className={styles.select} aria-label="Nach Status filtern" value={status} onChange={(e) => setStatus(e.target.value)}>
                    <option value="">Alle Konten</option>
                    <option value="active">Aktiv</option>
                    <option value="blocked">Gesperrt</option>
                </select>
                {members && <span className={styles.muted}>{members.length === 1 ? "1 Mitglied" : `${members.length} Mitglieder`}</span>}
            </div>

            <Notice type="error">{error}</Notice>
            <Notice type="success">{success}</Notice>

            {!members && !error && <p className={styles.muted}>Mitglieder werden geladen …</p>}

            {members && members.length === 0 && <p className={styles.empty}>Keine Mitglieder gefunden.</p>}

            {members && members.length > 0 && (
                <div className={styles.tableWrap}>
                    <table className={styles.table}>
                        <thead>
                            <tr><th>Mitglied</th><th>Rolle</th><th>Status</th><th><span className={styles.srOnly}>Aktion</span></th></tr>
                        </thead>
                        <tbody>
                            {members.map((m) => {
                                const isMe = m.id === me?.id;
                                const busy = busyId === m.id;

                                return (
                                    <tr key={m.id} className={m.blocked ? styles.rowBlocked : undefined}>
                                        <td><strong>{fullName(m)}</strong><br /><span className={styles.muted}>{m.email}</span></td>
                                        <td>
                                            <select
                                                className={styles.select} value={m.role} disabled={isMe || busy}
                                                aria-label={`Rolle von ${fullName(m)}`}
                                                title={isMe ? 'Die eigene Rolle kann nicht geändert werden' : undefined}
                                                onChange={(e) => handleRole(m, e.target.value)}
                                            >
                                                {ROLES.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                                            </select>
                                        </td>
                                        <td>
                                            <span className={`${styles.badge} ${m.blocked ? styles.badgeBlocked : styles.badgeActive}`}>
                                                {m.blocked ? 'Gesperrt' : 'Aktiv'}
                                            </span>
                                        </td>
                                        <td>
                                            {isMe ? (
                                                <span className={styles.muted}>Das bist du</span>
                                            ) : m.blocked ? (
                                                <button type="button" className="btn btn--outline btn--sm" disabled={busy} onClick={() => handleUnblock(m)}>
                                                    <RotateCcw size={16} aria-hidden="true" /> Entsperren
                                                </button>
                                            ) : confirmId === m.id ? (
                                                <div className={styles.actions}>
                                                    <span>Wirklich sperren?</span>
                                                    <button type="button" className={`btn btn--outline btn--sm ${styles.danger}`} disabled={busy} onClick={() => handleBlock(m)}>Ja, sperren</button>
                                                    <button type="button" className="btn btn--outline btn--sm" onClick={() => setConfirmId(null)}>Abbrechen</button>
                                                </div>
                                            ) : (
                                                <button type="button" className={`btn btn--outline btn--sm ${styles.danger}`} disabled={busy} onClick={() => setConfirmId(m.id)}>
                                                    <Ban size={16} aria-hidden="true" /> Sperren
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
