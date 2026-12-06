import { useState, useEffect } from 'react';
import { Leaf, Gift, ArrowLeftRight, Search, Megaphone, Plus, Pencil, Trash2 } from 'lucide-react';
import { getPosts, createPost, deletePost, updatePost } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import styles from './SchwarztesBrettPage.module.css';

// Kategorie-Konfiguration
const KATEGORIEN = [
  { id: '',            label: 'Alle',        icon: <Leaf size={16} /> },
  { id: 'verschenken', label: 'Verschenken', icon: <Gift size={16} /> },
  { id: 'tausch',      label: 'Tausch',      icon: <ArrowLeftRight size={16} /> },
  { id: 'suche',       label: 'Suche',       icon: <Search size={16} /> },
  { id: 'sonstiges',   label: 'Sonstiges',   icon: <Megaphone size={16} /> },
];

export default function SchwarztesBrettPage() {
  const { user } = useAuth();

  const [posts, setPosts]           = useState([]);
  const [loading, setLoading]       = useState(true);
  const [error, setError]           = useState('');
  const [kategorie, setKategorie]   = useState('');
  const [search, setSearch]         = useState('');
  const [showForm, setShowForm]     = useState(false);
  const [editPost, setEditPost]     = useState(null);


  
  // Beiträge laden
useEffect(() => {
  setLoading(true);
  setError('');


  getPosts({ category: kategorie })
    .then(setPosts)
    .catch(() => setError('Beiträge konnten nicht geladen werden.'))
    .finally(() => setLoading(false));
}, [kategorie]);


  // Gefilterte Beiträge nach Suchbegriff
  const filtered = posts.filter((p) =>
    p.title.toLowerCase().includes(search.toLowerCase()) ||
    p.body.toLowerCase().includes(search.toLowerCase())
  );

  const handleDelete = (id) => {
    setPosts((prev) => prev.filter((p) => p.id !== id));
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
        {user?.rolle !== 'bewerber' && (
          <button
            className={`btn btn--primary ${styles.addBtn}`}
            onClick={() => {setEditPost(null), setShowForm(true)}}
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
                onDelete={handleDelete}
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

    </div>
  );
}

/* ── Post-Karte ── */
function PostCard({ post, currentUser, onDelete, onEdit }) {
  const kategorieLabel = KATEGORIEN.find((k) => k.id === post.category)?.label ?? post.category;

  const canModify = currentUser && (currentUser.id === post.author?.id || currentUser.role === 'vorstand');

  const handleDelete = async () => {
    if (!window.confirm('Beitrag wirklich löschen?')) return;
    try {
      await deletePost(post.id);
      onDelete(post.id);
    } catch {
      alert('Fehler beim Löschen')
    }
  };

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
            >
              <Pencil size={15} />
            </button>
            <button
              className={`${styles.actionBtn} ${styles.actionBtnDelete}`}
              onClick={handleDelete}
              title="Löschen"
            >
              <Trash2 size={15} />
            </button>
          </div>
        )}
      </div>
    </article>
  );
}

/* ── Neuer Beitrag Formular ── */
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
              {loading 
                ? 'Wird gespeichert...' 
                : isEdit ? 'Speichern' : 'Veröffentlichen'
              }
            </button>
          </div>

        </form>
      </div>
    </div>
  );
}