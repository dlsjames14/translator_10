-- Best AI Translator server: database tables (MySQL 5.7+ or MariaDB 10.3+).
-- Import this once in phpMyAdmin (Import tab) or with:  mysql -u USER -p DBNAME < schema.sql

SET NAMES utf8mb4;

-- People who signed in with Google in the app.
CREATE TABLE IF NOT EXISTS users (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  google_hash    CHAR(64)     NOT NULL,              -- HMAC of Google's account id (the id itself isn't stored)
  account_ref    CHAR(32)     NOT NULL,              -- random id sent to Google Play with purchases
  email          VARCHAR(255) NOT NULL DEFAULT '',
  name           VARCHAR(255) NOT NULL DEFAULT '',
  tokens         BIGINT       NOT NULL DEFAULT 0,    -- tokens left
  status         VARCHAR(16)  NOT NULL DEFAULT 'active',   -- active | blocked
  total_used     BIGINT       NOT NULL DEFAULT 0,    -- tokens used, all time
  total_bought   BIGINT       NOT NULL DEFAULT 0,    -- tokens bought, all time
  total_cost_micro BIGINT     NOT NULL DEFAULT 0,    -- what this user cost you at OpenAI (millionths of a US dollar)
  note           VARCHAR(500) NOT NULL DEFAULT '',   -- your own note (admin panel)
  app_version    INT          NOT NULL DEFAULT 0,
  created_at     DATETIME     NOT NULL,
  last_seen_at   DATETIME     NULL,
  UNIQUE KEY uq_google (google_hash),
  UNIQUE KEY uq_ref (account_ref),
  KEY ix_email (email),
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- App sign-ins. Only a hash of each token is stored.
CREATE TABLE IF NOT EXISTS sessions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  token_hash    CHAR(64)     NOT NULL,
  device        VARCHAR(120) NOT NULL DEFAULT '',
  created_at    DATETIME     NOT NULL,
  last_used_at  DATETIME     NOT NULL,
  expires_at    DATETIME     NOT NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY ix_user (user_id),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Short-lived values for the Google sign-in steps (browser → Google → back → app).
CREATE TABLE IF NOT EXISTS auth_steps (
  id_hash      CHAR(64)    NOT NULL PRIMARY KEY,
  kind         VARCHAR(16) NOT NULL,           -- state | code
  purpose      VARCHAR(16) NOT NULL,           -- app | delete
  challenge    VARCHAR(64) NOT NULL DEFAULT '',
  user_id      BIGINT UNSIGNED NULL,
  expires_at   DATETIME    NOT NULL,
  KEY ix_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google accounts that already received the free tokens (kept after an account is deleted,
-- so deleting and signing in again doesn't give the free tokens twice). Hash only.
CREATE TABLE IF NOT EXISTS free_gifts (
  google_hash  CHAR(64) NOT NULL PRIMARY KEY,
  tokens       BIGINT   NOT NULL,
  granted_at   DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every change to a balance: free gift, purchase, use, refund, admin change.
CREATE TABLE IF NOT EXISTS ledger (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NULL,
  kind          VARCHAR(16)  NOT NULL,         -- free | purchase | use | refund | admin
  tokens        BIGINT       NOT NULL,         -- + added, - taken
  balance_after BIGINT       NOT NULL,
  cost_micro    BIGINT       NOT NULL DEFAULT 0,   -- your OpenAI cost for a "use" row
  what          VARCHAR(32)  NOT NULL DEFAULT '',  -- translate | audio | voice | summary …
  detail        VARCHAR(255) NOT NULL DEFAULT '',
  created_at    DATETIME     NOT NULL,
  KEY ix_user (user_id, id),
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daily totals per user (for the dashboard and the daily limits).
CREATE TABLE IF NOT EXISTS usage_daily (
  day          DATE            NOT NULL,
  user_id      BIGINT UNSIGNED NOT NULL,
  requests     INT             NOT NULL DEFAULT 0,
  tokens       BIGINT          NOT NULL DEFAULT 0,
  cost_micro   BIGINT          NOT NULL DEFAULT 0,
  PRIMARY KEY (day, user_id),
  KEY ix_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Google Play purchases. The purchase token is unique, so one payment is never credited twice.
CREATE TABLE IF NOT EXISTS purchases (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id         BIGINT UNSIGNED NULL,
  token_hash      CHAR(64)     NOT NULL,
  purchase_token  TEXT         NOT NULL,
  order_id        VARCHAR(80)  NOT NULL DEFAULT '',
  product_id      VARCHAR(100) NOT NULL,
  quantity        INT          NOT NULL DEFAULT 1,
  tokens          BIGINT       NOT NULL,
  price_micro     BIGINT       NOT NULL DEFAULT 0,   -- your pack price in US$ millionths (from the admin panel), for reports
  status          VARCHAR(16)  NOT NULL,             -- credited | refunded
  is_test         TINYINT(1)   NOT NULL DEFAULT 0,
  consumed        TINYINT(1)   NOT NULL DEFAULT 0,
  region          VARCHAR(8)   NOT NULL DEFAULT '',
  created_at      DATETIME     NOT NULL,
  refunded_at     DATETIME     NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY ix_user (user_id),
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Token packs sold in the app. product_id must match the product id in Google Play Console.
CREATE TABLE IF NOT EXISTS packs (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id  VARCHAR(100) NOT NULL,
  title       VARCHAR(100) NOT NULL,
  tokens      BIGINT       NOT NULL,
  price_micro BIGINT       NOT NULL DEFAULT 0,   -- the price you set in Play Console (US$), for the profit check
  active      TINYINT(1)   NOT NULL DEFAULT 1,
  sort        INT          NOT NULL DEFAULT 0,
  UNIQUE KEY uq_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settings you change in the admin panel (prices, limits, switches…).
CREATE TABLE IF NOT EXISTS settings (
  name   VARCHAR(64) NOT NULL PRIMARY KEY,
  value  TEXT        NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Counters for "at most N per minute" limits.
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket   VARCHAR(120) NOT NULL PRIMARY KEY,
  hits     INT          NOT NULL DEFAULT 0,
  until_ts INT          NOT NULL,
  KEY ix_until (until_ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Translations users reported as offensive or wrong (Google Play requires a way to report AI output).
CREATE TABLE IF NOT EXISTS reports (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NULL,
  original     TEXT         NOT NULL,
  translation  TEXT         NOT NULL,
  reason       VARCHAR(255) NOT NULL DEFAULT '',
  engine       VARCHAR(16)  NOT NULL DEFAULT '',
  status       VARCHAR(16)  NOT NULL DEFAULT 'new',   -- new | reviewed
  created_at   DATETIME     NOT NULL,
  KEY ix_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin panel accounts.
CREATE TABLE IF NOT EXISTS admins (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username        VARCHAR(64)  NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  totp_secret     VARCHAR(255) NOT NULL DEFAULT '',   -- encrypted with app_secret
  totp_last_step  BIGINT       NOT NULL DEFAULT 0,    -- a code can't be used twice
  failed_logins   INT          NOT NULL DEFAULT 0,
  locked_until    DATETIME     NULL,
  last_login_at   DATETIME     NULL,
  last_login_ip   VARCHAR(45)  NOT NULL DEFAULT '',
  created_at      DATETIME     NOT NULL,
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What was done in the admin panel, by whom.
CREATE TABLE IF NOT EXISTS admin_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NULL,
  action      VARCHAR(64)  NOT NULL,
  detail      VARCHAR(500) NOT NULL DEFAULT '',
  ip          VARCHAR(45)  NOT NULL DEFAULT '',
  created_at  DATETIME     NOT NULL,
  KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starting token packs (edit them in the admin panel; create the same product ids in Play Console).
INSERT IGNORE INTO packs (product_id, title, tokens, price_micro, active, sort) VALUES
  ('tokens_1m',  '1 million tokens',   1000000,  1290000, 1, 1),
  ('tokens_5m',  '5 million tokens',   5000000,  5990000, 1, 2),
  ('tokens_20m', '20 million tokens', 20000000, 23990000, 1, 3);
