-- PrideChecker — Datenbankschema (MariaDB 10.6+/11.x, utf8mb4)
-- Wird von bin/install.php angewendet; Uninstall: bin/uninstall.php

CREATE TABLE IF NOT EXISTS pc_users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('author','editor','admin') NOT NULL DEFAULT 'author',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME NULL,
    UNIQUE KEY uq_username (username)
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
    kind ENUM('person','organisation') NOT NULL,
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
    stance           ENUM('anti','pro') NOT NULL DEFAULT 'anti',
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
    KEY idx_name (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_organisations (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(190) NOT NULL,
    name             VARCHAR(190) NOT NULL,
    stance           ENUM('anti','pro') NOT NULL DEFAULT 'anti',
    description      TEXT NULL,
    website_url      VARCHAR(1000) NULL,
    public_note      TEXT NULL,
    internal_note    TEXT NULL,
    review_status    ENUM('draft','in_review','published','needs_revision','archived') NOT NULL DEFAULT 'draft',
    last_reviewed_at DATETIME NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status (review_status),
    KEY idx_name (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_activities (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(190) NOT NULL,
    title            VARCHAR(190) NOT NULL,
    description      TEXT NULL,
    context          TEXT NULL,
    event_date       DATE NULL,
    category         ENUM('statement','political_engagement','funding','org_support','campaign','other') NOT NULL,
    stance           ENUM('anti','pro') NOT NULL DEFAULT 'anti',
    public_note      TEXT NULL,
    internal_note    TEXT NULL,
    review_status    ENUM('draft','in_review','published','needs_revision','archived') NOT NULL DEFAULT 'draft',
    last_reviewed_at DATETIME NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status (review_status),
    KEY idx_category (category),
    KEY idx_event_date (event_date),
    KEY idx_title (title)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_sources (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(190) NOT NULL,
    title            VARCHAR(190) NOT NULL,
    url              VARCHAR(1000) NULL,
    publisher        VARCHAR(190) NULL,
    author           VARCHAR(190) NULL,
    published_at     DATE NULL,
    retrieved_at     DATE NULL,
    archive_url      VARCHAR(1000) NULL,
    source_type      ENUM('interview','statement','social','press','official','other') NOT NULL,
    internal_note    TEXT NULL,
    review_status    ENUM('draft','in_review','published','needs_revision','archived') NOT NULL DEFAULT 'draft',
    last_reviewed_at DATETIME NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slug (slug),
    KEY idx_status (review_status),
    KEY idx_type (source_type),
    KEY idx_published (published_at),
    KEY idx_title (title)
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

CREATE TABLE IF NOT EXISTS pc_organisation_fields (
    organisation_id BIGINT UNSIGNED NOT NULL,
    field_id        INT UNSIGNED NOT NULL,
    PRIMARY KEY (organisation_id, field_id),
    CONSTRAINT fk_of_org   FOREIGN KEY (organisation_id) REFERENCES pc_organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_of_field FOREIGN KEY (field_id)        REFERENCES pc_fields (id)       ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_activity_persons (
    activity_id BIGINT UNSIGNED NOT NULL,
    person_id   BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (activity_id, person_id),
    CONSTRAINT fk_ap_activity FOREIGN KEY (activity_id) REFERENCES pc_activities (id) ON DELETE CASCADE,
    CONSTRAINT fk_ap_person   FOREIGN KEY (person_id)   REFERENCES pc_persons (id)    ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_activity_organisations (
    activity_id     BIGINT UNSIGNED NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (activity_id, organisation_id),
    CONSTRAINT fk_ao_activity FOREIGN KEY (activity_id)     REFERENCES pc_activities (id)    ON DELETE CASCADE,
    CONSTRAINT fk_ao_org      FOREIGN KEY (organisation_id) REFERENCES pc_organisations (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_activity_sources (
    activity_id BIGINT UNSIGNED NOT NULL,
    source_id   BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (activity_id, source_id),
    CONSTRAINT fk_as_activity FOREIGN KEY (activity_id) REFERENCES pc_activities (id) ON DELETE CASCADE,
    CONSTRAINT fk_as_source   FOREIGN KEY (source_id)   REFERENCES pc_sources (id)    ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_person_organisations (
    person_id       BIGINT UNSIGNED NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    relation_kind   ENUM('member','founder','donor','supporter','employee','other') NOT NULL DEFAULT 'other',
    note            VARCHAR(255) NULL,
    PRIMARY KEY (person_id, organisation_id),
    CONSTRAINT fk_po_person FOREIGN KEY (person_id)       REFERENCES pc_persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_po_org    FOREIGN KEY (organisation_id) REFERENCES pc_organisations (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pc_submissions (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind          ENUM('hint','correction') NOT NULL,
    stance        ENUM('anti','pro') NULL,
    subject_type  ENUM('person','organisation','activity','source','general') NOT NULL DEFAULT 'general',
    subject_label VARCHAR(255) NOT NULL,
    subject_id    BIGINT UNSIGNED NULL,
    sender_name   VARCHAR(190) NULL,
    sender_email  VARCHAR(190) NULL,
    message       TEXT NOT NULL,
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
