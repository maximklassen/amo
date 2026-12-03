import { useState, useEffect } from 'react';
import { Leaf, Gift, ArrowLeftRight, Search, Megaphone, Plus } from 'lucide-react';
import { getPosts, createPost } from '@/api/api.js';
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

  // Beiträge laden
  // Тимчасово — замість API виклику
useEffect(() => {
  setLoading(true);

  const mockPosts = [
    {
      id: 1,
      title: 'Tomatenpflanzen abzugeben',
      body: 'Ich habe zu viele Jungpflanzen gezogen, ca. 20 Stück, Sorte Harzfeuer.',
      category: 'verschenken',
      created_at: '2026-11-01T10:00:00',
      author: { first_name: 'Anna', last_name: 'Schulz' },
    },
    {
      id: 2,
      title: 'Suche Schubkarre',
      body: 'Wer hat eine gebrauchte Schubkarre übrig? Gern gegen Zucchini-Tausch.',
      category: 'suche',
      created_at: '2026-11-05T14:30:00',
      author: { first_name: 'Peter', last_name: 'Wagner' },
    },
    {
      id: 3,
      title: 'Zucchini gegen Tomaten',
      body: 'Biete frische Zucchini aus dem Garten, suche Tomaten oder Paprika.',
      category: 'tausch',
      created_at: '2026-11-10T09:15:00',
      author: { first_name: 'Lena', last_name: 'Hoffmann' },
    },
    {
      id: 4,
      title: 'Alte Gartengeräte abzugeben',
      body: 'Harke, Spaten und Gießkanne — kostenlos abzugeben für neue Gärtner.',
      category: 'verschenken',
      created_at: '2026-11-15T11:00:00',
      author: { first_name: 'Klaus', last_name: 'Meier' },
    },
    {
      id: 5,
      title: 'Suche Blumenerde',
      body: 'Brauche ca. 50 Liter Blumenerde. Zahle oder tausche gegen frisches Gemüse.',
      category: 'suche',
      created_at: '2026-11-18T16:45:00',
      author: { first_name: 'Fatma', last_name: 'Demir' },
    },
    {
      id: 6,
      title: 'Kürbisse zu verschenken',
      body: 'Ernte war sehr gut dieses Jahr — wer möchte Kürbisse? Einfach vorbeikommen.',
      category: 'sonstiges',
      created_at: '2026-11-20T08:30:00',
      author: { first_name: 'Ingrid', last_name: 'Braun' },
    },
  ];

  // Filtere nach Kategorie
  const filtered = kategorie
    ? mockPosts.filter((p) => p.category === kategorie)
    : mockPosts;


  setTimeout(() => {
    setPosts(filtered);
    setLoading(false);
  }, 300)
}, [kategorie]);

  // useEffect(() => {
  //   setLoading(true);
  //   getPosts({ category: kategorie })
  //     .then(setPosts)
  //     .catch(() => setError('Beiträge konnten nicht geladen werden.'))
  //     .finally(() => setLoading(false));
  // }, [kategorie]);

  // Gefilterte Beiträge nach Suchbegriff
  const filtered = posts.filter((p) =>
    p.title.toLowerCase().includes(search.toLowerCase()) ||
    p.body.toLowerCase().includes(search.toLowerCase())
  );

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
            onClick={() => setShowForm(true)}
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
      {loading && (
        <div className={styles.loading}>
          <div className={styles.spinner} />
        </div>
      )}

      {/* Beitrags-Liste */}
      {!loading && (
        <div className={styles.grid}>
          {filtered.length === 0 ? (
            <div className={styles.empty}>
              <Leaf size={40} strokeWidth={1.5} />
              <p>Keine Beiträge gefunden.</p>
            </div>
          ) : (
            filtered.map((post) => (
              <PostCard key={post.id} post={post} />
            ))
          )}
        </div>
      )}

      {/* Formular-Modal */}
      {showForm && (
        <PostForm
          onClose={() => setShowForm(false)}
          onCreated={(newPost) => {
            setPosts((prev) => [newPost, ...prev]);
            setShowForm(false);
          }}
        />
      )}

    </div>
  );
}

/* ── Post-Karte ── */
function PostCard({ post }) {
  const kategorieLabel = KATEGORIEN.find((k) => k.id === post.category)?.label ?? post.category;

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
      </div>
    </article>
  );
}

/* ── Neuer Beitrag Formular ── */
function PostForm({ onClose, onCreated }) {
  const [formData, setFormData] = useState({
    title: '',
    body: '',
    category: 'verschenken',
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
      const newPost = await createPost(formData);
      onCreated(newPost);
    } catch (err) {
      setError(err.message || 'Fehler beim Erstellen des Beitrags.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className={styles.overlay} onClick={onClose}>
      <div className={styles.modal} onClick={(e) => e.stopPropagation()}>
        <h2 className={styles.modalTitle}>Neuer Beitrag</h2>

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
              {loading ? 'Wird gespeichert...' : 'Veröffentlichen'}
            </button>
          </div>

        </form>
      </div>
    </div>
  );
}