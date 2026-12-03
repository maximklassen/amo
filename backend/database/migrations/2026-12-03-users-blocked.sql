-- Mitglieder sperren: gesperrte Konten können sich nicht anmelden, offene Sitzungen enden sofort.
-- Einmalig ausführen: mysql -u ... amo < backend/database/migrations/2026-12-03-users-blocked.sql
ALTER TABLE users
  ADD COLUMN blocked_at DATETIME NULL DEFAULT NULL AFTER role;
