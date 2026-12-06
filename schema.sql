SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  artist VARCHAR(255) NOT NULL,
  title VARCHAR(255) NOT NULL,
  year SMALLINT UNSIGNED NULL,
  label VARCHAR(255) NULL,
  catalog_no VARCHAR(100) NULL,
  format VARCHAR(40) NULL,
  country VARCHAR(80) NULL,
  genre VARCHAR(255) NULL,
  media_condition VARCHAR(10) NULL,
  sleeve_condition VARCHAR(10) NULL,
  purchase_price DECIMAL(10,2) NULL,
  purchase_date DATE NULL,
  notes TEXT NULL,
  cover_url VARCHAR(500) NULL,
  mbid CHAR(36) NULL,
  spotify_album_id VARCHAR(40) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_artist (artist),
  KEY idx_title (title),
  KEY idx_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE IF NOT EXISTS tracks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id INT UNSIGNED NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  position VARCHAR(10) NULL,
  title VARCHAR(255) NOT NULL,
  duration_ms INT UNSIGNED NULL,
  spotify_track_id VARCHAR(40) NULL,
  KEY idx_record (record_id, sort_order),
  CONSTRAINT fk_tracks_record FOREIGN KEY (record_id) REFERENCES records(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Jednoduchá cache odpovědí externích API (MusicBrainz, Spotify)
CREATE TABLE IF NOT EXISTS api_cache (
  cache_key CHAR(40) NOT NULL PRIMARY KEY,
  payload MEDIUMTEXT NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- Neúspěšné pokusy o přihlášení (omezení hádání hesla podle IP)
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY idx_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
