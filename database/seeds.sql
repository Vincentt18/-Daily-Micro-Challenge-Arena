USE daily_challenge_arena;

INSERT IGNORE INTO users (username, email, password_hash, role, email_verified_at)
VALUES ('demo', 'demo@example.com', '$2y$12$08BKAYqm/dIlKNfTi.Tc.u6Pg.pjna4TA21WV1XUMlX.siNSycwXy', 'user', UTC_TIMESTAMP(3));
UPDATE users
SET password_hash='$2y$12$08BKAYqm/dIlKNfTi.Tc.u6Pg.pjna4TA21WV1XUMlX.siNSycwXy',
    email_verified_at=COALESCE(email_verified_at,UTC_TIMESTAMP(3))
WHERE username='demo' AND email='demo@example.com'
  AND (password_hash IS NULL OR (password_hash LIKE '$2y$%' AND CHAR_LENGTH(password_hash)<>60));

INSERT IGNORE INTO badges (code, name, description, icon) VALUES
('first_win', 'First Win', 'Complete your first daily challenge.', 'trophy'),
('top10', 'Top 10', 'Finish in the daily Top 10.', 'medal'),
('perfectionist', 'Perfectionist', 'Earn 100% accuracy on a challenge.', 'target'),
('streak7', '7-Day Streak', 'Submit an answer before time runs out on 7 consecutive days.', 'flame');

INSERT IGNORE INTO challenges
  (id, title, category, type, difficulty, content, answer_payload, time_limit_sec, base_points, publish_date)
VALUES
  (900001, 'Logic Sprint', 'Logic', 'mcq', 'easy',
   JSON_OBJECT(
     'prompt', 'Three boxes are labeled Apple, Banana, and Mixed. Every label is wrong. Which fruit can you find by opening the box labeled Mixed?',
     'options', JSON_ARRAY(
       JSON_OBJECT('id','A','text','Only apples'),
       JSON_OBJECT('id','B','text','Only bananas'),
       JSON_OBJECT('id','C','text','Either apples or bananas'),
       JSON_OBJECT('id','D','text','Cannot be determined')
     )
   ),
   JSON_OBJECT('correct_option','C','explanation','Because every label is wrong, the Mixed-labeled box contains only one fruit; opening it reveals whether that is apples or bananas.'),
   60, 1000, UTC_DATE()),
  (900002, 'Three Switches', 'Logic', 'mcq', 'medium',
   JSON_OBJECT(
     'prompt', 'Three switches are outside a closed room, and exactly one controls an incandescent bulb inside. The bulb becomes warm when lit. You may enter once. How can you identify the switch?',
     'options', JSON_ARRAY(
       JSON_OBJECT('id','A','text','Turn the first switch on briefly, turn it off, turn the second on, then enter: lit means second, warm means first, cold means third.'),
       JSON_OBJECT('id','B','text','Turn all three switches on, then enter.'),
       JSON_OBJECT('id','C','text','Toggle each switch once, then enter.'),
       JSON_OBJECT('id','D','text','It cannot be determined.')
     )
   ),
   JSON_OBJECT('correct_option','A','explanation','The first switch heats the bulb before being turned off; the second is left on. The bulb is lit for the second switch, warm but dark for the first, and cold and dark for the third.'),
   45, 1200, DATE_ADD(UTC_DATE(), INTERVAL 1 DAY));
