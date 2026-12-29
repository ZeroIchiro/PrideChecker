-- PrideChecker — Datenbankschema (MariaDB 10.6+/11.x, utf8mb4)
-- Wird von bin/install.php bzw. install.php angewendet; Uninstall: bin/uninstall.php
-- Struktur ab 0.3.0: Personen + Werke; Quellen sind der Person direkt zugeordnet.

CREATE TABLE IF NOT EXISTS pc_users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('editor','admin') NOT NULL DEFAULT 'editor',
    email         VARCHAR(190) NULL,
    active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME NULL,
    UNIQUE KEY uq_username (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Passwort-Reset: Einmal-Token (nur SHA-256-Hash gespeichert, 60 Min. gültig).
CREATE TABLE IF NOT EXISTS pc_password_resets (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at    DATETIME NULL,
    KEY idx_token (token_hash),
    KEY idx_user (user_id),
    CONSTRAINT fk_pwres_user FOREIGN KEY (user_id) REFERENCES pc_users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_login_attempts (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash      CHAR(64) NOT NULL,
    username     VARCHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL,
    KEY idx_lookup (ip_hash, username, attempted_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_fields (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('person','werk') NOT NULL,
    slug VARCHAR(120) NOT NULL,
    name VARCHAR(120) NOT NULL,
    sort INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_kind_slug (kind, slug)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_persons (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(190) NOT NULL,
    name             VARCHAR(190) NOT NULL,
    stage_name       VARCHAR(190) NULL,
    stance           ENUM('anti','pro','mixed','unconfirmed') NOT NULL DEFAULT 'anti',
    field_detail     VARCHAR(190) NULL,
    description      TEXT NULL,
    works            TEXT NULL,
    image_url        VARCHAR(1000) NULL,
    public_note      TEXT NULL,
    internal_note    TEXT NULL,
    review_status    ENUM('draft','in_review','published','needs_revision','archived') NOT NULL DEFAULT 'draft',
    last_reviewed_at DATETIME NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status (review_status),
    KEY idx_name (name),
    KEY idx_stance (stance)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_works (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(190) NOT NULL,
    title            VARCHAR(190) NOT NULL,
    title_lang       VARCHAR(8) NULL,
    year             SMALLINT UNSIGNED NULL,
    description      TEXT NULL,
    public_note      TEXT NULL,
    internal_note    TEXT NULL,
    review_status    ENUM('draft','in_review','published','needs_revision','archived') NOT NULL DEFAULT 'draft',
    last_reviewed_at DATETIME NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status (review_status),
    KEY idx_title (title),
    KEY idx_year (year)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Weitere Titel eines Werks in anderen Sprachen (Haupttitel sitzt in pc_works.title).
CREATE TABLE IF NOT EXISTS pc_work_titles (
    id       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    werk_id  BIGINT UNSIGNED NOT NULL,
    lang     VARCHAR(8) NULL,
    title    VARCHAR(190) NOT NULL,
    UNIQUE KEY uq_werk_lang_title (werk_id, lang, title),
    CONSTRAINT fk_wt_werk FOREIGN KEY (werk_id) REFERENCES pc_works (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Quellen hängen direkt am Personen-Profil (Primär-/Sekundär-Belege).
CREATE TABLE IF NOT EXISTS pc_sources (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id    BIGINT UNSIGNED NOT NULL,
    source_class ENUM('primary','secondary') NOT NULL DEFAULT 'primary',
    title        VARCHAR(190) NULL,
    url          VARCHAR(1000) NULL,
    publisher    VARCHAR(190) NULL,
    published_at DATE NULL,
    archive_url  VARCHAR(1000) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_person (person_id),
    KEY idx_class (source_class),
    CONSTRAINT fk_src_person FOREIGN KEY (person_id) REFERENCES pc_persons (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Beziehungen: Primärschlüssel verhindern doppelte Zuordnungen,
-- Fremdschlüssel verhindern ungültige Referenzen (Kaskade beim Löschen).

CREATE TABLE IF NOT EXISTS pc_person_fields (
    person_id BIGINT UNSIGNED NOT NULL,
    field_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (person_id, field_id),
    CONSTRAINT fk_pf_person FOREIGN KEY (person_id) REFERENCES pc_persons (id) ON DELETE CASCADE,
    CONSTRAINT fk_pf_field  FOREIGN KEY (field_id)  REFERENCES pc_fields (id)  ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_work_fields (
    werk_id  BIGINT UNSIGNED NOT NULL,
    field_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (werk_id, field_id),
    CONSTRAINT fk_wf_werk  FOREIGN KEY (werk_id)  REFERENCES pc_works (id)  ON DELETE CASCADE,
    CONSTRAINT fk_wf_field FOREIGN KEY (field_id) REFERENCES pc_fields (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_work_persons (
    werk_id   BIGINT UNSIGNED NOT NULL,
    person_id BIGINT UNSIGNED NOT NULL,
    role      VARCHAR(120) NULL,
    PRIMARY KEY (werk_id, person_id),
    CONSTRAINT fk_wp_werk   FOREIGN KEY (werk_id)   REFERENCES pc_works (id)   ON DELETE CASCADE,
    CONSTRAINT fk_wp_person FOREIGN KEY (person_id) REFERENCES pc_persons (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_submissions (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind          ENUM('hint','correction') NOT NULL,
    stance        ENUM('anti','pro','mixed','unconfirmed') NULL,
    subject_type  ENUM('person','werk','general') NOT NULL DEFAULT 'general',
    subject_label VARCHAR(255) NOT NULL,
    subject_id    BIGINT UNSIGNED NULL,
    sender_name   VARCHAR(190) NULL,
    sender_email  VARCHAR(190) NULL,
    message       TEXT NOT NULL,
    work_year     SMALLINT UNSIGNED NULL,
    field_slugs   TEXT NULL,
    field_detail  VARCHAR(190) NULL,
    status        ENUM('new','in_review','accepted','rejected','resolved') NOT NULL DEFAULT 'new',
    admin_note    TEXT NULL,
    ip_hash       CHAR(64) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_status (status),
    KEY idx_kind (kind),
    KEY idx_created (created_at),
    KEY idx_ip (ip_hash)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_settings (
    name  VARCHAR(64) PRIMARY KEY,
    value TEXT NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
