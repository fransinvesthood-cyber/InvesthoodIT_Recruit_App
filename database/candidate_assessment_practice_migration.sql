-- Candidate assessment practice games and MCQ question bank
CREATE TABLE IF NOT EXISTS candidate_assessment_questions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  category ENUM('technical','soft') NOT NULL,
  topic VARCHAR(120) NOT NULL,
  question_text TEXT NOT NULL,
  option_a VARCHAR(500) NOT NULL,
  option_b VARCHAR(500) NOT NULL,
  option_c VARCHAR(500) NOT NULL,
  option_d VARCHAR(500) NOT NULL,
  correct_option CHAR(1) NOT NULL,
  explanation TEXT NOT NULL,
  difficulty ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_assessment_category_active (category,is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_assessment_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  candidate_id BIGINT UNSIGNED NOT NULL,
  category ENUM('technical','soft') NOT NULL,
  mode ENUM('practice','timed') NOT NULL DEFAULT 'practice',
  total_questions SMALLINT UNSIGNED NOT NULL,
  score SMALLINT UNSIGNED NOT NULL,
  completed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_assessment_candidate_date (candidate_id,completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_assessment_attempt_answers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attempt_id BIGINT UNSIGNED NOT NULL,
  question_text TEXT NOT NULL,
  selected_option CHAR(1) NOT NULL DEFAULT '',
  correct_option CHAR(1) NOT NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_assessment_answers_attempt (attempt_id),
  CONSTRAINT fk_candidate_assessment_answer_attempt
    FOREIGN KEY (attempt_id) REFERENCES candidate_assessment_attempts(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO candidate_assessment_questions
(category,topic,question_text,option_a,option_b,option_c,option_d,correct_option,explanation,difficulty)
SELECT * FROM (
 SELECT 'technical','SQL','Which SQL clause filters grouped results after aggregate calculations?','WHERE','ORDER BY','HAVING','GROUP BY','C','HAVING filters groups after aggregation; WHERE filters rows before grouping.','beginner'
 UNION ALL SELECT 'technical','Web development','Which HTTP status code commonly indicates a successful resource creation?','200','201','301','404','B','201 Created indicates that the request succeeded and created a resource.','beginner'
 UNION ALL SELECT 'technical','Programming','What is the main purpose of a function parameter?','To provide input to a function','To permanently stop a program','To encrypt a database','To style a web page','A','Parameters let callers pass values into a function for it to use.','beginner'
 UNION ALL SELECT 'technical','Databases','What does a database index primarily improve?','Password complexity','Query lookup performance','Image resolution','Network bandwidth','B','Indexes help the database locate rows more efficiently, though they add storage and write overhead.','beginner'
 UNION ALL SELECT 'technical','Security','Why should passwords be stored using a password-hashing function?','To make them searchable','To allow plain-text recovery','To reduce exposure if the database is compromised','To share them between users','C','A password hash is designed to make recovering the original password computationally difficult.','beginner'
 UNION ALL SELECT 'technical','Web security','What is the purpose of a CSRF token?','Prevent cross-site request forgery','Compress JavaScript','Speed up SQL joins','Replace authentication','A','A server-validated CSRF token helps ensure a state-changing request came from the legitimate application flow.','intermediate'
 UNION ALL SELECT 'technical','APIs','Which HTTP method is generally used to retrieve a resource without changing it?','POST','PATCH','GET','DELETE','C','GET is intended for retrieving a representation of a resource.','beginner'
 UNION ALL SELECT 'technical','Git','Which Git command creates a local copy of a remote repository?','git merge','git clone','git reset','git status','B','git clone downloads the repository and creates a local working copy.','beginner'
 UNION ALL SELECT 'technical','PHP','Which PHP construct is used to safely bind values to a prepared SQL statement in MySQLi?','bind_param()','htmlspecialchars()','session_start()','json_encode()','A','MySQLi bind_param() binds values to placeholders in a prepared statement.','intermediate'
 UNION ALL SELECT 'technical','Troubleshooting','A web page returns HTTP 500. What is the best first diagnostic step?','Delete the database','Inspect the server-side error log','Disable authentication permanently','Change all file permissions to 777','B','The server error log usually contains the PHP or application exception responsible for the 500 response.','beginner'
 UNION ALL SELECT 'soft','Communication','A colleague misunderstands your technical explanation. What is the most constructive response?','Repeat it louder','Use simpler language and check their understanding','End the discussion','Blame their experience','B','Adapting the explanation and checking understanding supports clear two-way communication.','beginner'
 UNION ALL SELECT 'soft','Teamwork','Your team is behind schedule. What should you do first?','Hide the delay','Identify blockers with the team and agree priorities','Work on unrelated tasks','Blame one team member','B','Collaboratively identifying blockers and priorities helps the team respond constructively.','beginner'
 UNION ALL SELECT 'soft','Problem-solving','You discover conflicting information in two reports. What is the best next step?','Choose the newer-looking report','Verify the source data and clarify the discrepancy','Ignore both reports','Send both without explanation','B','Checking source data and resolving the discrepancy avoids decisions based on unreliable information.','beginner'
 UNION ALL SELECT 'soft','Time management','Two tasks have the same deadline, but one blocks other colleagues. What should guide your priority?','Which task is easiest','The impact and dependencies of each task','Which task you prefer','The order in which you noticed them','B','Work that blocks others can have wider impact and should be considered when setting priorities.','beginner'
 UNION ALL SELECT 'soft','Feedback','A manager gives you constructive feedback. What is the most useful response?','Listen, clarify and identify an action to improve','Dismiss it immediately','Argue before understanding it','Avoid the manager','A','Listening, clarifying and translating feedback into an action supports improvement.','beginner'
 UNION ALL SELECT 'soft','Adaptability','A project requirement changes shortly before delivery. What should you do?','Continue without telling anyone','Assess the impact and communicate an updated plan','Ignore the new requirement','Make unreviewed changes in production','B','Assessing impact and communicating a revised plan helps manage change responsibly.','beginner'
 UNION ALL SELECT 'soft','Conflict management','Two teammates disagree about an approach. What is a constructive first step?','Focus on personal criticism','Compare the options against shared goals and evidence','Escalate immediately without discussion','Stop the work indefinitely','B','A shared, evidence-based comparison keeps the discussion focused on the work.','beginner'
 UNION ALL SELECT 'soft','Professionalism','You realise you may miss a commitment. What should you do?','Wait until the deadline passes','Notify affected people early and propose a realistic recovery plan','Say nothing','Mark it complete anyway','B','Early communication gives others time to adjust and allows a realistic recovery plan.','beginner'
) AS seed
WHERE NOT EXISTS (
 SELECT 1 FROM candidate_assessment_questions existing
 WHERE existing.category = seed.category AND existing.question_text = seed.question_text
);
