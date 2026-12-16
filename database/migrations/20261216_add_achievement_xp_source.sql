-- Menambah nilai 'achievement' pada source_type agar bonus XP achievement bisa dicatat.
-- Aman dijalankan berulang kali dan tidak mengubah data yang sudah ada.
USE levelup_db;

ALTER TABLE xp_transactions
  MODIFY source_type ENUM('task','challenge','stage','admin_adjustment','achievement') NOT NULL;
