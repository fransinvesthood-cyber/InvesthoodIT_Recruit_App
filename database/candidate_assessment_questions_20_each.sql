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
SELECT
 category, topic, question_text, option_a, option_b, option_c, option_d,
 correct_option, explanation, difficulty
FROM (
 SELECT
  'technical' AS category,
  'SQL' AS topic,
  'Which SQL clause filters grouped results after aggregate calculations?' AS question_text,
  'WHERE' AS option_a,
  'ORDER BY' AS option_b,
  'HAVING' AS option_c,
  'GROUP BY' AS option_d,
  'C' AS correct_option,
  'HAVING filters groups after aggregation; WHERE filters rows before grouping.' AS explanation,
  'beginner' AS difficulty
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

 UNION ALL SELECT 'technical','Programming fundamentals','What is the value of an expression that compares two equal values using a strict equality operator?','True','False','Null','It causes a syntax error','A','A strict equality comparison is true when both value and type match.','beginner'
 UNION ALL SELECT 'technical','Programming fundamentals','What is the purpose of a loop in a program?','To repeat a block of instructions','To store passwords','To create a database table','To style page elements','A','Loops repeat instructions while a condition is met or for each item in a collection.','beginner'
 UNION ALL SELECT 'technical','SQL','Which SQL statement is used to modify existing rows in a table?','INSERT','UPDATE','CREATE','SELECT','B','UPDATE changes values in existing rows, usually with a WHERE clause to target the intended records.','beginner'
 UNION ALL SELECT 'technical','SQL','What does a PRIMARY KEY ensure in a relational table?','Rows can contain duplicate identifiers','Each row has a unique, non-null identifier','Every column is encrypted','The table is sorted alphabetically','B','A primary key uniquely identifies each row and cannot contain NULL values.','beginner'
 UNION ALL SELECT 'technical','Databases','What is a database transaction intended to provide?','A group of operations treated as one logical unit','A way to format HTML','A replacement for backups','A method of compressing images','A','Transactions group operations so they can be committed together or rolled back if needed.','intermediate'
 UNION ALL SELECT 'technical','PHP','Which PHP function safely escapes special HTML characters for output?','htmlspecialchars()','var_dump()','explode()','file_get_contents()','A','htmlspecialchars() converts special characters to HTML entities, helping prevent output-based injection when used correctly.','beginner'
 UNION ALL SELECT 'technical','PHP','Which superglobal commonly contains data submitted using an HTTP POST form?','$_GET','$_POST','$_SERVER','$_FILES','B','PHP populates $_POST with form fields submitted using application/x-www-form-urlencoded or multipart/form-data.','beginner'
 UNION ALL SELECT 'technical','REST APIs','Which response status code indicates that a request was not authenticated?','200','301','401','503','C','401 Unauthorized indicates missing or invalid authentication credentials.','beginner'
 UNION ALL SELECT 'technical','REST APIs','What does JSON commonly provide in a REST API?','A lightweight data-interchange format','A database indexing engine','A network firewall','A version-control system','A','JSON is a widely used format for exchanging structured data between clients and services.','beginner'
 UNION ALL SELECT 'technical','Cybersecurity','Why is input validation important in a web application?','It makes the website load without CSS','It helps reject unexpected or malformed data','It replaces access control','It automatically encrypts every file','B','Validation checks that submitted data meets expected rules before the application processes it.','beginner'
 UNION ALL SELECT 'soft','Communication','You need to explain a delay to a stakeholder. What should your update include?','Only that the work is late','The reason, impact and revised expected timeline','An unrelated technical detail','A promise you cannot guarantee','B','A useful update is clear about the cause, impact and next expected milestone.','beginner'
 UNION ALL SELECT 'soft','Teamwork','A teammate is struggling with a task you understand well. What is a helpful response?','Offer support and agree how to help without taking over unnecessarily','Criticise them in the team chat','Ignore the issue','Complete the task secretly and take credit','A','Supportive collaboration helps the teammate progress while maintaining shared ownership.','beginner'
 UNION ALL SELECT 'soft','Problem-solving','A problem has several possible solutions. How should you choose?','Select the first idea','Compare options using requirements, risks and evidence','Choose the most complicated option','Avoid making a decision','B','Evaluating options against requirements, evidence and risks leads to a reasoned decision.','beginner'
 UNION ALL SELECT 'soft','Time management','You receive an urgent new task while working on another priority. What should you do?','Drop the current task without telling anyone','Clarify urgency and discuss priorities with the relevant people','Ignore the new request','Work on both without planning','B','Clarifying relative priority and communicating trade-offs prevents hidden delays and conflicting expectations.','beginner'
 UNION ALL SELECT 'soft','Conflict resolution','A disagreement becomes tense during a meeting. What should you do?','Listen calmly, acknowledge viewpoints and refocus on the issue','Raise your voice to win','Make it personal','Leave without explanation','A','Calm listening and focusing on the issue help de-escalate disagreement and identify common ground.','beginner'
 UNION ALL SELECT 'soft','Adaptability','You are assigned a tool you have never used. What is the best approach?','Refuse the task immediately','Identify learning resources, ask focused questions and practise','Pretend you already know it','Wait until someone else does it','B','A learning-oriented approach combines initiative with appropriate requests for guidance.','beginner'
 UNION ALL SELECT 'soft','Professionalism','You make a mistake that affects a deliverable. What should you do?','Hide the mistake','Acknowledge it, explain the impact and help correct it','Blame a colleague','Delete the evidence','B','Taking responsibility and helping resolve the issue builds trust and limits further impact.','beginner'
 UNION ALL SELECT 'soft','Receiving feedback','You disagree with feedback you receive. What is the most professional response?','Listen fully, ask for examples and consider the feedback before responding','Reject it immediately','Interrupt the person','Discuss it negatively with others','A','Seeking examples and considering feedback allows a constructive, evidence-based response.','beginner'
 UNION ALL SELECT 'soft','Communication','A message you sent was misunderstood. What should you do next?','Clarify your meaning respectfully and confirm the next action','Insist the recipient is at fault','Stop communicating','Send the same message repeatedly','A','Clarifying intent and confirming actions reduces the chance of continued misunderstanding.','beginner'
 UNION ALL SELECT 'soft','Teamwork','A team member proposes an idea different from yours. What should you do?','Evaluate the idea on its merits and discuss advantages and risks','Dismiss it because it is not yours','Refuse to collaborate','Ask others to exclude them','A','Considering ideas objectively helps teams benefit from different perspectives.','beginner'
 UNION ALL SELECT 'soft','Problem-solving','You do not have enough information to make a decision. What is appropriate?','Make assumptions and proceed','Identify the information gap and obtain reliable facts','Delay indefinitely without telling anyone','Choose randomly','B','Identifying and filling information gaps reduces avoidable decision-making errors.','beginner'
 UNION ALL SELECT 'soft','Time management','You have several tasks due this week. What can help you stay organised?','Break work into steps, estimate effort and review priorities','Keep all tasks in memory','Start every task at once','Ignore deadlines until the last day','A','Planning tasks into manageable steps makes progress and deadlines easier to monitor.','beginner'
) AS seed
WHERE NOT EXISTS (
 SELECT 1 FROM candidate_assessment_questions existing
 WHERE existing.category = seed.category
   AND existing.topic = seed.topic
   AND existing.question_text = seed.question_text
);
