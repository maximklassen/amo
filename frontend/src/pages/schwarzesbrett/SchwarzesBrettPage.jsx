import { useState, useEffect } from 'react';
import { Leaf, Gift, ArrowLeftRight, Search, Megaphone, Plus, Pencil, Trash2, ShieldAlert } from 'lucide-react';
import { getPosts, createPost, deletePost, updatePost } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import styles from './SchwarzesBrettPage.module.css';

// Kategorie-Konfiguration
const KATEGORIEN = [
  { id: '',            label: 'Alle',        icon: <Leaf size={16} /> },
  { id: 'verschenken', label: 'Verschenken', icon: <Gift size={16} /> },
  { id: 'tausch',      label: 'Tausch',      icon: <ArrowLeftRight size={16} /> },
  { id: 'suche',       label: 'Suche',       icon: <Search size={16} /> },
  { id: 'sonstiges',   label: 'Sonstiges',   icon: <Megaphone size={16} /> },
];

/**
 * Schwarzes Brett (Pinnwand) für Pächter und Vorstand.
 * - Beiträge nach Kategorie filtern und im Browser durchsuchen
 * - eigene Beiträge erstellen, bearbeiten, löschen
 * - Vorstand: jeden Beitrag bearbeiten und entfernen (Moderation mit optionaler Begründung)
 */
export default function SchwarzesBrettPage() {
  const { user } = useAuth();

  const [posts, setPosts]           = useState([]);
  const [loading, setLoading]       = useState(true);
  const [error, setError]           = useState('');
  const [kategorie, setKategorie]   = useState('');
  const [search, setSearch]         = useState('');
  const [showForm, setShowForm]     = useState(false);
  const [editPost, setEditPost]     = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null); // Beitrag, dessen Löschen gerade bestätigt wird

  // Beiträge laden (bei jedem Wechsel der Kategorie neu vom Server)
  useEffect(() => {
    setLoading(true);
    setError('');

    getPosts({ category: kategorie })
      .then(setPosts)
      .catch(() => setError('Beiträge konnten nicht geladen werden.'))
      .finally(() => setLoading(false));
  }, [kategorie]);

  // Suche nur im Browser: Titel oder Text enthält den Suchbegriff
  const term = search.toLowerCase();
  const filtered = posts.filter((p) =>
    p.title.toLowerCase().includes(term) || p.body.toLowerCase().includes(term)
  );

  // Nach erfolgreichem Löschen (Dialog) den Beitrag aus der Liste entfernen
  const handleDeleted = (id) => {
    setPosts((prev) => prev.filter((p) => p.id !== id));
    setDeleteTarget(null);
  };

  const handleEdit = (post) => {
    setEditPost(post);
    setShowForm(true);
  };

  const handleUpdated = (updated) => {
    setPosts((prev) => prev.map((p) => p.id === updated.id ? updated : p));
    setShowForm(false);
    setEditPost(null);
  };

  const handleCloseForm = () => {
    setShowForm(false);
    setEditPost(null);
  };

  return (
    <div className={styles.page}>

      {/* Kopfzeile */}
      <div className={styles.header}>
        <div>
          <h1 className={styles.title}>Schwarzes Brett</h1>
          <p className={styles.subtitle}>
            Tauschen, suchen und ankündigen in Ihrer Gartengemeinschaft.
          </p>
        </div>
        {user && user.role !== 'bewerber' && (
          <button
            className={`btn btn--primary ${styles.addBtn}`}
            onClick={() => { setEditPost(null); setShowForm(true); }}
          >
            <Plus size={18} />
            Beitrag erstellen
          </button>
        )}
      </div>

      {/* Filter und Suche */}
      <div className={styles.toolbar}>
        <div className={styles.kategorien}>
          {KATEGORIEN.map((k) => (
            <button
              key={k.id}
              className={`${styles.kategorieBtn} ${kategorie === k.id ? styles.kategorieBtnActive : ''}`}
              onClick={() => setKategorie(k.id)}
            >
              {k.icon}
              {k.label}
            </button>
          ))}
        </div>
        <div className={styles.searchWrapper}>
          <Search size={16} className={styles.searchIcon} />
          <input
            type="text"
            placeholder="Beiträge durchsuchen..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className={styles.searchInput}
          />
        </div>
      </div>

      {/* Fehlermeldung */}
      {error && <p className={styles.error}>{error}</p>}

      {/* Ladezustand */}
      {loading ? (
        <div className={styles.loading}>
          <div className={styles.spinner} />
        </div>
      ) : (
        <div className={styles.grid}>
          {filtered.length === 0 ? (
            <div className={styles.empty}>
              <Leaf size={40} strokeWidth={1.5} />
              <p>Keine Beiträge gefunden.</p>
            </div>
          ) : (
            filtered.map((post) => (
              <PostCard
                key={post.id}
                post={post}
                currentUser={user}
                onDelete={setDeleteTarget}
                onEdit={handleEdit}
              />
            ))
          )}
        </div>
      )}

      {/* Formular-Modal */}
      {showForm && (
        <PostForm
          onClose={handleCloseForm}
          onCreated={(newPost) => {
            setPosts((prev) => [newPost, ...prev]);
            setShowForm(false);
          }}
          onUpdated={handleUpdated}
          editPost={editPost}
        />
      )}

      {/* Lösch-Dialog (Autor: einfache Bestätigung, Vorstand bei fremden Beiträgen: mit Begründung) */}
      {deleteTarget && (
        <DeletePostDialog
          post={deleteTarget}
          isModeration={deleteTarget.author?.id !== user?.id}
          onClose={() => setDeleteTarget(null)}
          onDeleted={handleDeleted}
        />
      )}

    </div>
  );
}

/* ── Post-Karte ── */
function PostCard({ post, currentUser, onDelete, onEdit }) {
  const kategorieLabel = KATEGORIEN.find((k) => k.id === post.category)?.label ?? post.category;

  const isAuthor  = currentUser?.id === post.author?.id;
  const isVorstand = currentUser?.role === 'vorstand';
  // Bearbeiten/Löschen: Autor oder Vorstand (der Server prüft dasselbe noch einmal)
  const canModify = Boolean(currentUser) && (isAuthor || isVorstand);
  // Vorstand löscht einen fremden Beitrag = Moderation (Autor wird benachrichtigt)
  const isModeration = isVorstand && !isAuthor;

  return (
    <article className={styles.card}>
      <div className={styles.cardHeader}>
        <span className={`${styles.badge} ${styles[`badge--${post.category}`]}`}>
          {kategorieLabel}
        </span>
        <span className={styles.cardDate}>
          {new Date(post.created_at).toLocaleDateString('de-DE')}
        </span>
      </div>
      <h3 className={styles.cardTitle}>{post.title}</h3>
      <p className={styles.cardBody}>{post.body}</p>
      <div className={styles.cardFooter}>
        <span className={styles.cardAuthor}>
          {post.author?.first_name} {post.author?.last_name}
        </span>

        {/* Aktions-Button - nur für Autor oder Vorstand */}
        {canModify && (
          <div className={styles.cardActions}>
            <button
              className={styles.actionBtn}
              onClick={() => onEdit(post)}
              title="Bearbeiten"
              aria-label="Beitrag bearbeiten"
            >
              <Pencil size={15} />
            </button>
            <button
              className={`${styles.actionBtn} ${styles.actionBtnDelete}`}
              onClick={() => onDelete(post)}
              title={isModeration ? 'Als Vorstand entfernen' : 'Löschen'}
              aria-label={isModeration ? 'Beitrag als Vorstand entfernen' : 'Beitrag löschen'}
            >
              {isModeration ? <ShieldAlert size={15} /> : <Trash2 size={15} />}
            </button>
          </div>
        )}
      </div>
    </article>
  );
}

/* ── Formular: neuer Beitrag oder Bearbeiten (editPost gesetzt) ── */
function PostForm({ onClose, onCreated, onUpdated, editPost = null }) {
  const isEdit = editPost !== null;

  const [formData, setFormData] = useState({
    title: editPost?.title       ?? '',
    body: editPost?.body         ?? '',
    category: editPost?.category ?? 'verschenken',
  });
  const [loading, setLoading] = useState(false);
  const [error, setError]     = useState('');

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormData((prev) => ({ ...prev, [name]: value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!formData.title.trim() || !formData.body.trim()) {
      setError('Bitte Titel und Inhalt ausfüllen.');
      return;
    }

    try {
      setLoading(true);
      setError('');

      if (isEdit) {
        // PUT /api/posts/{id}
        const updated = await updatePost(editPost.id, formData);
        onUpdated(updated);
      } else {
        // POST /api/posts
        const newPost = await createPost(formData);
        onCreated(newPost);
      }
    } catch (err) {
      setError(err.message || 'Fehler beim Speichern.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className={styles.overlay} onClick={onClose}>
      <div className={styles.modal} onClick={(e) => e.stopPropagation()}>
        <h2 className={styles.modalTitle}>
          {isEdit ? 'Beitrag bearbeiten' : 'Neuer Beitrag'}
        </h2>

        <form onSubmit={handleSubmit} className={styles.form}>

          <div className={styles.formGroup}>
            <label>Titel</label>
            <input
              name="title"
              type="text"
              maxLength={150}
              placeholder="z. B. Tomatenpflanzen abzugeben"
              value={formData.title}
              onChange={handleChange}
              className={styles.input}
            />
          </div>

          <div className={styles.formGroup}>
            <label>Kategorie</label>
            <select
              name="category"
              value={formData.category}
              onChange={handleChange}
              className={styles.input}
            >
              {KATEGORIEN.filter((k) => k.id).map((k) => (
                <option key={k.id} value={k.id}>{k.label}</option>
              ))}
            </select>
          </div>

          <div className={styles.formGroup}>
            <label>Inhalt</label>
            <textarea
              name="body"
              rows={4}
              maxLength={5000}
              placeholder="Beschreiben Sie Ihr Anliegen..."
              value={formData.body}
              onChange={handleChange}
              className={styles.textarea}
            />
          </div>

          {error && <p className={styles.error}>{error}</p>}

          <div className={styles.formActions}>
            <button
              type="button"
              className="btn btn--outline"
              onClick={onClose}
            >
              Abbrechen
            </button>
            <button
              type="submit"
              className="btn btn--primary"
              disabled={loading}
            >
              {loading ? 'Wird gespeichert...' : isEdit ? 'Speichern' : 'Veröffentlichen'}
            </button>
          </div>

        </form>
      </div>
    </div>
  );
}

/* ── Lösch-Dialog ──
   Autor: einfache Bestätigung.
   Vorstand bei fremden Beiträgen (Moderation): optionale Begründung, die der Autor als Benachrichtigung erhält. */
const REASON_MAX_LENGTH = 500; // gleiche Grenze wie im Backend (PostController)

function DeletePostDialog({ post, isModeration, onClose, onDeleted }) {
  const [reason, setReason]   = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError]     = useState('');

  // Schließen mit ESC (nicht während die Anfrage läuft)
  useEffect(() => {
    const handleKeyDown = (e) => {
      if (e.key === 'Escape' && !loading) onClose();
    };
    document.addEventListener('keydown', handleKeyDown);
    return () => document.removeEventListener('keydown', handleKeyDown);
  }, [loading, onClose]);

  const handleConfirm = async () => {
    try {
      setLoading(true);
      setError('');
      await deletePost(post.id, isModeration ? reason.trim() : undefined);
      onDeleted(post.id);
    } catch (err) {
      setError(err.message || 'Fehler beim Löschen.');
      setLoading(false);
    }
  };

  const authorName = `${post.author?.first_name ?? ''} ${post.author?.last_name ?? ''}`.trim();

  return (
    <div className={styles.overlay} onClick={loading ? undefined : onClose}>
      <div
        className={styles.modal}
        onClick={(e) => e.stopPropagation()}
        role="dialog"
        aria-modal="true"
        aria-labelledby="delete-post-title"
      >
        <h2 id="delete-post-title" className={styles.modalTitle}>
          {isModeration ? 'Beitrag als Vorstand entfernen' : 'Beitrag löschen'}
        </h2>

        <div className={styles.form}>
          <p className={styles.dialogText}>
            Soll der Beitrag <strong>„{post.title}“</strong>
            {isModeration && authorName && <> von <strong>{authorName}</strong></>} wirklich gelöscht werden?
            Das kann nicht rückgängig gemacht werden.
          </p>

          {isModeration && (
            <div className={styles.formGroup}>
              <label htmlFor="delete-reason">Begründung (optional)</label>
              <textarea
                id="delete-reason"
                rows={3}
                maxLength={REASON_MAX_LENGTH}
                placeholder="z. B. Verstößt gegen die Gartenordnung"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className={styles.textarea}
              />
              <p className={styles.hint}>
                {authorName || 'Der Autor'} wird über das Entfernen benachrichtigt, die Begründung steht in der Nachricht.
              </p>
            </div>
          )}

          {error && <p className={styles.error}>{error}</p>}

          <div className={styles.formActions}>
            <button type="button" className="btn btn--outline" onClick={onClose} disabled={loading}>
              Abbrechen
            </button>
            <button
              type="button"
              className={`btn btn--primary ${styles.dangerBtn}`}
              onClick={handleConfirm}
              disabled={loading}
            >
              {loading ? 'Wird gelöscht...' : isModeration ? 'Entfernen' : 'Löschen'}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
