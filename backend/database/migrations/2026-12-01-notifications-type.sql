-- Benachrichtigungen bekommen eine Art (für Hinweise des Vorstands an Pächter).
-- Bestehende Datenbank: einmal ausführen (bei frischem Import über schema.sql nicht nötig).
ALTER TABLE notifications
  ADD COLUMN type ENUM('info', 'hinweis', 'zahlung', 'termin', 'dringend') NOT NULL DEFAULT 'info' AFTER user_id;
