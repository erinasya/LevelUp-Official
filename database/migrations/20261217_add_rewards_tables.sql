USE levelup_db;

CREATE TABLE IF NOT EXISTS rewards (
  id VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'Learning Resource',
  description TEXT NOT NULL,
  icon VARCHAR(30) NULL DEFAULT '🎁',
  xp_cost INT UNSIGNED NOT NULL DEFAULT 0,
  stock INT NULL DEFAULT NULL,
  max_claims_per_user SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  link_url VARCHAR(500) NULL DEFAULT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rewards_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_requirements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reward_id VARCHAR(60) NOT NULL,
  req_type ENUM('min_level','achievement','challenge') NOT NULL,
  req_value VARCHAR(100) NOT NULL,
  label VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_reward_req_reward (reward_id),
  CONSTRAINT fk_reward_req_reward FOREIGN KEY (reward_id) REFERENCES rewards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reward_redemptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  reward_id VARCHAR(60) NOT NULL,
  xp_spent INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('claimed','fulfilled') NOT NULL DEFAULT 'claimed',
  redeemed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_redemptions_user (user_id),
  KEY idx_redemptions_reward (reward_id),
  CONSTRAINT fk_redemptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_redemptions_reward FOREIGN KEY (reward_id) REFERENCES rewards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed 4 benefit awal secara idempoten (tidak menimpa perubahan admin)
INSERT IGNORE INTO rewards (id, title, category, description, icon, xp_cost, stock, max_claims_per_user, link_url, status) VALUES
('benefit-reading-guide', 'Critical Reading & Note-Taking Guide', 'Learning Material', 'Structured handbook for summarizing arguments, mapping evidence, and writing clear reflections.', '📘', 50, NULL, 1, 'https://levelup.local/resources/reading-guide', 'active'),
('benefit-focus-planner', 'Weekly Habit & Focus Planner Template', 'Productivity Tool', 'Printable and digital weekly planning template to pace your sessions without burnout.', '🗓️', 80, 50, 1, 'https://levelup.local/resources/focus-planner', 'active'),
('benefit-design-kit', 'Visual Composition & UI Starter Kit', 'Creative Resource', 'Curated layout grids, color pairing cards, and focal-point exercises for design challenges.', '🎨', 100, 25, 1, 'https://levelup.local/resources/design-starter-kit', 'active'),
('benefit-deep-work-pack', 'Advanced Problem Solving & Deep Work Pack', 'Growth Opportunity', 'Guided case studies and structured problem-solving frameworks for intermediate learners.', '🚀', 150, 15, 1, 'https://levelup.local/resources/deep-work-pack', 'active');

-- Seed syarat awal hanya jika reward terkait belum memiliki syarat di database
INSERT INTO reward_requirements (reward_id, req_type, req_value, label)
SELECT 'benefit-reading-guide', 'achievement', 'first-step', 'Unlock "First Step" achievement'
WHERE NOT EXISTS (SELECT 1 FROM reward_requirements WHERE reward_id = 'benefit-reading-guide');

INSERT INTO reward_requirements (reward_id, req_type, req_value, label)
SELECT 'benefit-focus-planner', 'min_level', '2', 'Reach Level 2'
WHERE NOT EXISTS (SELECT 1 FROM reward_requirements WHERE reward_id = 'benefit-focus-planner');

INSERT INTO reward_requirements (reward_id, req_type, req_value, label)
SELECT 'benefit-design-kit', 'achievement', 'creative-mind', 'Unlock "Creative Mind" achievement'
WHERE NOT EXISTS (SELECT 1 FROM reward_requirements WHERE reward_id = 'benefit-design-kit');

INSERT INTO reward_requirements (reward_id, req_type, req_value, label)
SELECT 'benefit-deep-work-pack', 'challenge', 'reading-02', 'Complete "Reading Reflection" challenge'
WHERE NOT EXISTS (SELECT 1 FROM reward_requirements WHERE reward_id = 'benefit-deep-work-pack');
