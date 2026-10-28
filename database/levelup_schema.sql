
CREATE DATABASE IF NOT EXISTS levelup_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE levelup_db;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profiles (
  user_id BIGINT UNSIGNED NOT NULL,
  bio TEXT NULL,
  goal VARCHAR(255) NULL,
  skill_level VARCHAR(40) NULL,
  available_time VARCHAR(100) NULL,
  avatar_path VARCHAR(255) NULL,
  public_achievements TINYINT(1) NOT NULL DEFAULT 0,
  reminders_enabled TINYINT(1) NOT NULL DEFAULT 1,
  onboarding_completed TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_interests (
  user_id BIGINT UNSIGNED NOT NULL,
  interest_key VARCHAR(80) NOT NULL,
  PRIMARY KEY (user_id, interest_key),
  CONSTRAINT fk_interests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS growth_paths (
  id VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL,
  category VARCHAR(120) NOT NULL,
  category_key VARCHAR(80) NOT NULL,
  description TEXT NOT NULL,
  goal TEXT NULL,
  duration_label VARCHAR(60) NULL,
  level_label VARCHAR(80) NULL,
  icon VARCHAR(30) NULL,
  art_path VARCHAR(255) NULL,
  status ENUM('active','draft','archived') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_growth_paths_status (status),
  KEY idx_growth_paths_category (category_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS challenges (
  id VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL,
  category VARCHAR(120) NOT NULL,
  category_key VARCHAR(80) NOT NULL,
  difficulty ENUM('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
  duration_label VARCHAR(60) NULL,
  duration_days SMALLINT UNSIGNED NULL,
  estimated_minutes SMALLINT UNSIGNED NULL,
  description TEXT NOT NULL,
  objective TEXT NULL,
  criteria TEXT NOT NULL,
  proof_type VARCHAR(120) NULL,
  verification_method VARCHAR(120) NULL,
  xp_reward INT UNSIGNED NOT NULL DEFAULT 0,
  path_id VARCHAR(60) NULL,
  stage_number SMALLINT UNSIGNED NULL,
  prerequisite_challenge_id VARCHAR(60) NULL,
  status ENUM('active','draft','archived') NOT NULL DEFAULT 'active',
  icon VARCHAR(30) NULL,
  art_path VARCHAR(255) NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_challenges_status (status),
  KEY idx_challenges_category (category_key),
  KEY idx_challenges_path_stage (path_id, stage_number),
  CONSTRAINT fk_challenges_path FOREIGN KEY (path_id) REFERENCES growth_paths(id) ON DELETE SET NULL,
  CONSTRAINT fk_challenges_prerequisite FOREIGN KEY (prerequisite_challenge_id) REFERENCES challenges(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS challenge_tasks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  challenge_id VARCHAR(60) NOT NULL,
  task_order SMALLINT UNSIGNED NOT NULL,
  task_text VARCHAR(500) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_challenge_task_order (challenge_id, task_order),
  CONSTRAINT fk_tasks_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS achievements (
  id VARCHAR(60) NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  icon VARCHAR(30) NULL,
  art_path VARCHAR(255) NULL,
  criteria TEXT NULL,
  xp_reward INT UNSIGNED NOT NULL DEFAULT 0,
  unlock_challenge_id VARCHAR(60) NULL,
  status ENUM('active','archived') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  CONSTRAINT fk_achievement_unlock_challenge FOREIGN KEY (unlock_challenge_id) REFERENCES challenges(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enrollments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  challenge_id VARCHAR(60) NOT NULL,
  status ENUM('in-progress','completed','cancelled') NOT NULL DEFAULT 'in-progress',
  progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_activity TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_enrollment_user_challenge (user_id, challenge_id),
  KEY idx_enrollments_user_status (user_id, status),
  CONSTRAINT fk_enrollments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_enrollments_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enrollment_task_completions (
  enrollment_id BIGINT UNSIGNED NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL,
  completed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (enrollment_id, task_id),
  CONSTRAINT fk_task_completion_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_completion_task FOREIGN KEY (task_id) REFERENCES challenge_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS session_notes (
  user_id BIGINT UNSIGNED NOT NULL,
  challenge_id VARCHAR(60) NOT NULL,
  note_text TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, challenge_id),
  CONSTRAINT fk_session_notes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_session_notes_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  challenge_id VARCHAR(60) NOT NULL,
  attempt_number SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  original_filename VARCHAR(255) NULL,
  stored_filename VARCHAR(255) NULL,
  stored_path VARCHAR(500) NULL,
  reflection TEXT NOT NULL,
  extra_text TEXT NULL,
  status ENUM('pending','needs-review','approved','rejected') NOT NULL DEFAULT 'pending',
  risk ENUM('normal','attention') NOT NULL DEFAULT 'normal',
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  reviewer_id BIGINT UNSIGNED NULL,
  review_reason TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_submission_attempt (user_id, challenge_id, attempt_number),
  KEY idx_submissions_status_date (status, submitted_at),
  KEY idx_submissions_user (user_id),
  CONSTRAINT fk_submissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_submissions_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE,
  CONSTRAINT fk_submissions_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS review_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  submission_id BIGINT UNSIGNED NOT NULL,
  reviewer_id BIGINT UNSIGNED NULL,
  decision ENUM('approved','rejected','needs-review') NOT NULL,
  reason TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_review_history_date (created_at),
  CONSTRAINT fk_review_history_submission FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_history_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_achievements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  achievement_id VARCHAR(60) NOT NULL,
  challenge_id VARCHAR(60) NULL,
  earned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_achievement (user_id, achievement_id),
  CONSTRAINT fk_user_achievements_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_achievements_achievement FOREIGN KEY (achievement_id) REFERENCES achievements(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_achievements_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS xp_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  points INT NOT NULL,
  source_type ENUM('task','challenge','stage','admin_adjustment') NOT NULL,
  source_id VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_xp_event (user_id, source_type, source_id),
  CONSTRAINT fk_xp_transactions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(100) NOT NULL,
  setting_value VARCHAR(500) NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- App's starter reward-rule values. The current frontend must still be wired to read these from PHP/MySQL.
INSERT INTO app_settings (setting_key, setting_value) VALUES
  ('xp_task', '5'),
  ('xp_challenge', '80'),
  ('xp_stage', '25')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- Starter catalog: 4 growth paths used by the current LevelUp frontend.
INSERT INTO growth_paths (id, title, category, category_key, description, goal, duration_label, level_label, icon, art_path, status) VALUES
('reading-path', 'Reading & Critical Thinking', 'Learning & Focus', 'learning', 'Build a reading routine, understand ideas, and practice critical thinking.', 'Turn reading into understanding and reflection.', '15 days', 'Beginner → Intermediate', '📚', 'assets/images/growth-plan/Reading & Critical Thinking.jpeg', 'active'),
('creative-path', 'Creative Design Journey', 'Creative & Digital Skills', 'creative', 'Practice visual observation, composition, and simple design brief execution.', 'Build a creative process from observation to finished work.', '14 days', 'Beginner → Intermediate', '🎨', 'assets/images/growth-plan/Creative Design Journey.jpeg', 'active'),
('healthy-path', 'Healthy Habit Starter', 'Healthy Habits', 'healthy', 'Design a small, realistic routine and reflect on what works for you.', 'Build a habit without excessive streak pressure.', '5 days', 'Beginner', '🌿', 'assets/images/growth-plan/Healthy Habit Starter.jpeg', 'active'),
('coding-path', 'Programming Foundation', 'Creative & Digital Skills', 'creative', 'Understand problem solving and apply it in a mini project.', 'Move from basic logic to a small working project.', '11 days', 'Beginner → Intermediate', '💻', 'assets/images/growth-plan/Programming Foundation.jpeg', 'active')
ON DUPLICATE KEY UPDATE title=VALUES(title), category=VALUES(category), category_key=VALUES(category_key), description=VALUES(description), goal=VALUES(goal), duration_label=VALUES(duration_label), level_label=VALUES(level_label), icon=VALUES(icon), art_path=VALUES(art_path), status=VALUES(status);

-- Starter catalog: 9 challenges from js/data.js.
INSERT INTO challenges (id, title, category, category_key, difficulty, duration_label, duration_days, estimated_minutes, description, objective, criteria, proof_type, verification_method, xp_reward, path_id, stage_number, prerequisite_challenge_id, status, icon, art_path, is_featured) VALUES
('reading-01','Reading Habit','Learning & Focus','learning','Beginner','7 days',7,20,'Build a reading habit through short, consistent sessions.','Build a reading habit and record your basic understanding.','Complete at least 5 of 7 sessions and fill in the final reflection.','Session log + reflection','System-checked',80,'reading-path',1,NULL,'active','📚','assets/images/challenges/learning/Reading Habit.png',1),
('reading-02','Reading Reflection','Learning & Focus','learning','Beginner','3 days',3,15,'Practice understanding with a short summary of the reading.','Express the main idea in your own words.','The summary includes the main idea and personal reflection.','Written reflection','Assessor review',100,'reading-path',2,'reading-01','active','✍️','assets/images/challenges/learning/Reading Reflection.png',1),
('reading-03','Critical Thinking','Learning & Focus','learning','Intermediate','5 days',5,25,'Learn to evaluate arguments and build your own perspective.','Practice analyzing information and making arguments.','The analysis includes a claim, evidence, and a logically connected conclusion.','Analysis document','Assessor review',150,'reading-path',3,'reading-02','active','🧠','assets/images/challenges/learning/Critical Thinking.png',0),
('creative-01','Visual Observation','Creative & Digital Skills','creative','Beginner','3 days',3,15,'Train your creative eye to observe shape, color, and composition.','Improve your visual observation skills.','Your notes include three specific observations.','Image + notes','System-checked',70,'creative-path',1,NULL,'active','🎨','assets/images/challenges/creative/Visual Observation.png',1),
('creative-02','Basic Composition','Creative & Digital Skills','creative','Beginner','4 days',4,25,'Create a simple visual work with deliberate composition.','Apply visual hierarchy and basic composition.','The work matches the brief and has a clear focal point.','Work artifact','Assessor review',120,'creative-path',2,'creative-01','active','🖼️','assets/images/challenges/creative/Basic Composition.png',1),
('creative-03','Design Challenge','Creative & Digital Skills','creative','Intermediate','7 days',7,40,'Complete a mini design brief from concept to final result.','Develop a design problem-solving process.','The final result answers the brief and includes a rationale for the design decision.','Design artifact + rationale','Assessor review',180,'creative-path',3,'creative-02','active','✳️','assets/images/challenges/creative/Design Challenge.png',0),
('healthy-01','Morning Routine','Healthy Habits','healthy','Beginner','5 days',5,10,'Build a realistic morning routine that fits your needs.','Recognize morning patterns that help you start the day well.','Record at least 4 out of 5 days and add a reflection.','Daily check-in','Self-reported + spot check',60,'healthy-path',1,NULL,'active','🌱','assets/images/challenges/healthy/Morning Routine.png',1),
('code-01','Problem Solving Basics','Creative & Digital Skills','creative','Beginner','4 days',4,30,'Break a simple problem into steps you can work through.','Practice logic and structured problem solving.','The solution has logical steps and an example test.','Solution notes','System-checked + sample review',90,'coding-path',1,NULL,'active','💻','assets/images/challenges/programming/Problem Solving Basics.png',0),
('code-02','Mini Coding Project','Creative & Digital Skills','creative','Intermediate','7 days',7,45,'Build a small project that solves a real need.','Combine logic and implementation into a working project.','The project works for the main scenario and includes brief documentation.','Project files or repository','Assessor review',200,'coding-path',2,'code-01','active','🚀','assets/images/challenges/programming/Mini Coding Project.png',0)
ON DUPLICATE KEY UPDATE title=VALUES(title), category=VALUES(category), category_key=VALUES(category_key), difficulty=VALUES(difficulty), duration_label=VALUES(duration_label), duration_days=VALUES(duration_days), estimated_minutes=VALUES(estimated_minutes), description=VALUES(description), objective=VALUES(objective), criteria=VALUES(criteria), proof_type=VALUES(proof_type), verification_method=VALUES(verification_method), xp_reward=VALUES(xp_reward), path_id=VALUES(path_id), stage_number=VALUES(stage_number), prerequisite_challenge_id=VALUES(prerequisite_challenge_id), status=VALUES(status), icon=VALUES(icon), art_path=VALUES(art_path), is_featured=VALUES(is_featured);

-- Ordered task checklist for the 9 starter challenges.
INSERT INTO challenge_tasks (challenge_id, task_order, task_text) VALUES
('reading-01',1,'Read for at least 20 minutes'),('reading-01',2,'Note the first and last page'),('reading-01',3,'Write down one thing you learned'),
('reading-02',1,'Choose one reading'),('reading-02',2,'Write a 100–150 word summary'),('reading-02',3,'Write one critical question'),
('reading-03',1,'Choose an article'),('reading-03',2,'Identify the main claim'),('reading-03',3,'Record two supporting pieces of evidence'),('reading-03',4,'Write a conclusion'),
('creative-01',1,'Choose a simple object'),('creative-01',2,'Capture or create a reference'),('creative-01',3,'Note three things you observed'),
('creative-02',1,'Choose a brief'),('creative-02',2,'Create a sketch'),('creative-02',3,'Define the focal point'),('creative-02',4,'Upload the final result'),
('creative-03',1,'Understand the brief'),('creative-03',2,'Create two ideas'),('creative-03',3,'Choose and develop one idea'),('creative-03',4,'Upload the result and design rationale'),
('healthy-01',1,'Choose one simple routine'),('healthy-01',2,'Do it on schedule'),('healthy-01',3,'Write a short note about the experience'),
('code-01',1,'Choose one problem'),('code-01',2,'Write the input and output'),('code-01',3,'Create a solution flow'),('code-01',4,'Test one example'),
('code-02',1,'Define the need'),('code-02',2,'Build the core feature'),('code-02',3,'Test the result'),('code-02',4,'Document the usage')
ON DUPLICATE KEY UPDATE task_text=VALUES(task_text);

INSERT INTO achievements (id, title, description, icon, art_path, criteria, xp_reward, unlock_challenge_id, status) VALUES
('first-step','First Step','Complete your first challenge.','🌟','assets/images/achievements/consistency.svg','Complete 1 challenge that meets the criteria.',30,NULL,'active'),
('book-explorer','Book Explorer','Complete the first stage of the Reading Path.','📖','assets/images/achievements/reading.svg','Complete Reading Habit.',50,'reading-02','active'),
('creative-mind','Creative Mind','Complete your first creative challenge.','🎨','assets/images/achievements/creativity.svg','Complete Visual Observation.',40,'creative-02','active'),
('steady-steps','Steady Steps','Maintain your activity rhythm over time.','🌱','assets/images/achievements/consistency.svg','Record five valid sessions.',40,NULL,'active'),
('deep-thinker','Deep Thinker','Complete the analysis challenge.','🧠','assets/images/achievements/focus.svg','Complete Critical Thinking.',80,NULL,'active')
ON DUPLICATE KEY UPDATE title=VALUES(title), description=VALUES(description), icon=VALUES(icon), art_path=VALUES(art_path), criteria=VALUES(criteria), xp_reward=VALUES(xp_reward), unlock_challenge_id=VALUES(unlock_challenge_id), status=VALUES(status);

-- Intentionally no user/admin accounts are seeded here. Create accounts with password_hash() in PHP.
