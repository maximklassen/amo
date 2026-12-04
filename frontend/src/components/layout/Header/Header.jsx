import { useModal } from '@/context/ModalContext.jsx';
import { useState } from 'react';
import { NavLink, useNavigate } from 'react-router-dom';
import { LogIn, UserPlus, Menu, X, Leaf, Bell } from 'lucide-react';
import { useAuth } from '@/hooks/useAuth.js';
import { useNotifications } from '@/hooks/useNotifications.js';
import { MEMBER_ROLES } from '@/utils/roles.js';
import styles from './Header.module.css';

export default function Header () {
  const { user, logout } = useAuth();
  const { count } = useNotifications();
  const navigate = useNavigate();
  const [menuOpen, setMenuOpen] = useState(false);

  const { openRegister } = useModal();
  const isMember = MEMBER_ROLES.includes(user?.role);

  const handleLogout = async () => {
    await logout();
    navigate('/');
  };

  return (
    <header className={styles.header}>
      <div className={styles.inner}>

        {/* Logo */}
        <NavLink to="/" className={styles.logo}>
          <div className={styles.logoIcon}>
            <Leaf size={22} strokeWidth={2} />
          </div>
          <div className={styles.logoText}>
            <span className={styles.logoName}>
              Parzellen<strong>Planer</strong>
            </span>
            <span className={styles.logoTagline}>
              Gemeinsam grün. Besser organisiert.
            </span>
          </div>
        </NavLink>

        {/* Desktop Navigation */}
        <nav className={styles.nav}>
          {!user ? (
            /* Public menu */
            <>
              <NavLink
                to="/"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Startseite
              </NavLink>
              <NavLink
                to="/ueber-uns"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Über uns
              </NavLink>
              <NavLink
                to="/kontakt"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Kontakt
              </NavLink>
            </>
          ) : (
            /* Menu after logging in */
            <>
              {isMember ? (
                <>
              <NavLink
                to="/dashboard"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Dashboard
              </NavLink>
              <NavLink
                to="/parzellen"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Parzellen
              </NavLink>
              <NavLink
                to="/geraete"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Geräteverleih
              </NavLink>
              <NavLink
                to="/schwarzes-brett"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Schwarzes Brett
              </NavLink>
              {user.role === 'vorstand' && (
                <NavLink
                  to="/admin"
                  className={({ isActive }) =>
                    `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                  }
                >
                  Verwaltung
                </NavLink>
              )}
                </>
              ) : (
                <>
              <NavLink
                to="/warteliste"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Warteliste
              </NavLink>
              <NavLink
                to="/benachrichtigungen"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Benachrichtigungen
              </NavLink>
                </>
              )}
              <NavLink
                to="/profil"
                className={({ isActive }) =>
                  `${styles.navLink} ${isActive ? styles.navLinkActive : ''}`
                }
              >
                Profil
              </NavLink>
            </>
          )}
        </nav>

        {/* Auth buttons */}
        <div className={styles.actions}>
          {!user ? (
            <>
              <NavLink to="/login" className={styles.btnLogin}>
                <LogIn size={18} strokeWidth={2} />
                <span>Anmelden</span>
              </NavLink>
              <button onClick={openRegister} className={styles.btnRegister}>
                <UserPlus size={18} strokeWidth={2} />
                <span>Registrieren</span>
              </button>
            </>
          ) : (
            <div className={styles.userMenu}>
              <NavLink
                to="/mein-garten/benachrichtigungen"
                className={styles.bell}
                aria-label={`Benachrichtigungen (${count})`}
              >
                <Bell size={20} strokeWidth={2} />
                {count > 0 && <span className={styles.bellCount}>{count}</span>}
              </NavLink>
              <span className={styles.userName}>
                {user.first_name}
              </span>
              <button
                onClick={handleLogout}
                className={styles.btnLogout}
              >
                Abmelden
              </button>
            </div>
          )}
        </div>

        {/* Burger menu */}
        <button
          className={styles.burger}
          onClick={() => setMenuOpen(!menuOpen)}
          aria-label="Menü öffnen"
        >
          {menuOpen ? <X size={24} /> : <Menu size={24} />}
        </button>

      </div>

      {/* Mobile menu */}
      {menuOpen && (
        <div className={styles.mobileMenu}>
          {!user ? (
            <>
              <NavLink to="/"          onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Startseite</NavLink>
              <NavLink to="/ueber-uns" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Über uns</NavLink>
              <NavLink to="/kontakt"   onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Kontakt</NavLink>
              <div className={styles.mobileDivider} />
              <NavLink to="/login"    onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Anmelden</NavLink>
              <NavLink to="/register" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Registrieren</NavLink>
            </>
          ) : (
            <>
              {isMember ? (
                <>
              <NavLink to="/dashboard" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Dashboard</NavLink>
              <NavLink to="/parzellen" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Parzellen</NavLink>
              <NavLink to="/gemeinschaft" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Gemeinschaft</NavLink>
              <NavLink to="/dashboard"      onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Dashboard</NavLink>
              <NavLink to="/parzellen"      onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Parzellen</NavLink>
              <NavLink to="/geraete"        onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Geräteverleih</NavLink>
              <NavLink to="/schwarzes-brett" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Schwarzes Brett</NavLink>
              {user.role === 'vorstand' && <NavLink to="/admin" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Verwaltung</NavLink>}
                </>
              ) : (
                <>
              <NavLink to="/warteliste" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Warteliste</NavLink>
              <NavLink to="/benachrichtigungen" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Benachrichtigungen</NavLink>
                </>
              )}
              <NavLink to="/profil" onClick={() => setMenuOpen(false)} className={styles.mobileLink}>Profil</NavLink>
              <div className={styles.mobileDivider} />
              <button onClick={handleLogout} className={styles.mobileLink}>Abmelden</button>
            </>
          )}
        </div>
      )}
    </header>
  );
}