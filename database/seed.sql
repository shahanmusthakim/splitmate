-- ============================================================
-- SplitMate — Seed Data
-- Realistic demo data for development and testing
-- ============================================================
-- All demo users have password: Password123
-- Hash generated with: password_hash('Password123', PASSWORD_DEFAULT)
-- ============================================================

-- ============================================================
-- USERS (4 demo users)
-- ============================================================
INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`) VALUES
(1, 'Alice Johnson',  'alice@example.com',   '$2y$10$0brr3wbcHzUs6l45TokZtOMF6YOg5AAbQ.UvofbnfT9iuwRhRuHHC'),
(2, 'Bob Smith',      'bob@example.com',     '$2y$10$0brr3wbcHzUs6l45TokZtOMF6YOg5AAbQ.UvofbnfT9iuwRhRuHHC'),
(3, 'Charlie Davis',  'charlie@example.com', '$2y$10$0brr3wbcHzUs6l45TokZtOMF6YOg5AAbQ.UvofbnfT9iuwRhRuHHC'),
(4, 'Diana Wilson',   'diana@example.com',   '$2y$10$0brr3wbcHzUs6l45TokZtOMF6YOg5AAbQ.UvofbnfT9iuwRhRuHHC');

-- ============================================================
-- GROUPS (2 demo groups)
-- ============================================================
INSERT INTO `groups` (`id`, `name`, `description`, `created_by`, `currency_code`) VALUES
(1, 'Apartment 4B',  'Shared apartment expenses for rent, utilities, and groceries', 1, 'USD'),
(2, 'Weekend Trip',  'Beach trip expenses — gas, hotel, and food',                   2, 'USD');

-- ============================================================
-- GROUP_MEMBERS
-- ============================================================
-- Group 1: Apartment 4B — Alice (admin), Bob, Charlie
INSERT INTO `group_members` (`group_id`, `user_id`, `role`, `status`) VALUES
(1, 1, 'admin',  'active'),
(1, 2, 'member', 'active'),
(1, 3, 'member', 'active');

-- Group 2: Weekend Trip — Bob (admin), Alice, Diana
INSERT INTO `group_members` (`group_id`, `user_id`, `role`, `status`) VALUES
(2, 2, 'admin',  'active'),
(2, 1, 'member', 'active'),
(2, 4, 'member', 'active');

-- ============================================================
-- EXPENSES — Group 1: Apartment 4B
-- ============================================================

-- Expense 1: Groceries — $67.50 paid by Alice, split 3 ways
-- 6750 cents / 3 = 2250 cents each = $22.50 (no remainder)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(1, 1, 1, 'Weekly groceries', 67.50, '2026-11-20', 1);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(1, 1, 22.50),  -- Alice's share
(1, 2, 22.50),  -- Bob's share
(1, 3, 22.50);  -- Charlie's share
-- Verification: 22.50 + 22.50 + 22.50 = 67.50 ✓

-- Expense 2: Electric bill — $95.40 paid by Bob, split 3 ways
-- 9540 cents / 3 = 3180 cents each = $31.80 (no remainder)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(2, 1, 2, 'November electric bill', 95.40, '2026-11-22', 2);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(2, 1, 31.80),  -- Alice's share
(2, 2, 31.80),  -- Bob's share
(2, 3, 31.80);  -- Charlie's share
-- Verification: 31.80 + 31.80 + 31.80 = 95.40 ✓

-- Expense 3: Wi-Fi subscription — $45.99 paid by Alice, split 3 ways
-- 4599 cents / 3 = 1533 cents each = $15.33 (no remainder)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(3, 1, 1, 'Monthly Wi-Fi subscription', 45.99, '2026-11-25', 1);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(3, 1, 15.33),  -- Alice's share
(3, 2, 15.33),  -- Bob's share
(3, 3, 15.33);  -- Charlie's share
-- Verification: 15.33 + 15.33 + 15.33 = 45.99 ✓

-- Expense 4: Cleaning supplies — $32.75 paid by Charlie, split 3 ways
-- 3275 cents / 3 = 1091 cents, remainder = 2
-- First 2 participants get 1092 cents ($10.92), last gets 1091 cents ($10.91)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(4, 1, 3, 'Cleaning supplies', 32.75, '2026-11-27', 3);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(4, 1, 10.92),  -- Alice's share  (gets +1 cent remainder)
(4, 2, 10.92),  -- Bob's share    (gets +1 cent remainder)
(4, 3, 10.91);  -- Charlie's share
-- Verification: 10.92 + 10.92 + 10.91 = 32.75 ✓

-- ============================================================
-- EXPENSES — Group 2: Weekend Trip
-- ============================================================

-- Expense 5: Gas — $55.00 paid by Bob, split 3 ways
-- 5500 cents / 3 = 1833 cents, remainder = 1
-- First participant gets 1834 cents ($18.34), rest get 1833 ($18.33)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(5, 2, 2, 'Gas for the trip', 55.00, '2026-11-23', 2);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(5, 2, 18.34),  -- Bob's share    (gets +1 cent remainder)
(5, 1, 18.33),  -- Alice's share
(5, 4, 18.33);  -- Diana's share
-- Verification: 18.34 + 18.33 + 18.33 = 55.00 ✓

-- Expense 6: Hotel room — $240.00 paid by Alice, split 3 ways
-- 24000 cents / 3 = 8000 cents each = $80.00 (no remainder)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(6, 2, 1, 'Hotel room — 2 nights', 240.00, '2026-11-23', 1);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(6, 2, 80.00),  -- Bob's share
(6, 1, 80.00),  -- Alice's share
(6, 4, 80.00);  -- Diana's share
-- Verification: 80.00 + 80.00 + 80.00 = 240.00 ✓

-- Expense 7: Dinner — $78.50 paid by Diana, split 3 ways
-- 7850 cents / 3 = 2616 cents, remainder = 2
-- First 2 participants get 2617 cents ($26.17), last gets 2616 ($26.16)
INSERT INTO `expenses` (`id`, `group_id`, `paid_by`, `description`, `amount`, `expense_date`, `created_by`) VALUES
(7, 2, 4, 'Dinner at Seaside Grill', 78.50, '2026-11-24', 4);

INSERT INTO `expense_splits` (`expense_id`, `user_id`, `amount`) VALUES
(7, 2, 26.17),  -- Bob's share    (gets +1 cent remainder)
(7, 1, 26.17),  -- Alice's share  (gets +1 cent remainder)
(7, 4, 26.16);  -- Diana's share
-- Verification: 26.17 + 26.17 + 26.16 = 78.50 ✓

-- ============================================================
-- SETTLEMENTS
-- ============================================================

-- Settlement 1: Charlie pays Alice $20.00 in Apartment 4B (partial)
INSERT INTO `settlements` (`group_id`, `paid_by`, `paid_to`, `amount`, `settlement_date`, `created_by`, `status`) VALUES
(1, 3, 1, 20.00, '2026-11-28', 3, 'confirmed');

-- Settlement 2: Diana pays Alice $50.00 in Weekend Trip (partial)
INSERT INTO `settlements` (`group_id`, `paid_by`, `paid_to`, `amount`, `settlement_date`, `created_by`, `status`) VALUES
(2, 4, 1, 50.00, '2026-11-28', 4, 'confirmed');

-- ============================================================
-- BALANCE VERIFICATION — Apartment 4B
-- ============================================================
--
-- Alice paid for:
--   Groceries $67.50:  Bob owes $22.50, Charlie owes $22.50
--   Wi-Fi $45.99:      Bob owes $15.33, Charlie owes $15.33
--
-- Bob paid for:
--   Electric $95.40:   Alice owes $31.80, Charlie owes $31.80
--
-- Charlie paid for:
--   Cleaning $32.75:   Alice owes $10.92, Bob owes $10.92
--
-- Net Alice <-> Bob:
--   Bob owes Alice:   $22.50 + $15.33 = $37.83
--   Alice owes Bob:   $31.80
--   Net: Bob owes Alice $6.03
--
-- Net Alice <-> Charlie:
--   Charlie owes Alice:  $22.50 + $15.33 = $37.83
--   Alice owes Charlie:  $10.92
--   Settlement:          Charlie paid Alice $20.00
--   Net: Charlie owes Alice $6.91
--
-- Net Bob <-> Charlie:
--   Charlie owes Bob:  $31.80
--   Bob owes Charlie:  $10.92
--   Net: Charlie owes Bob $20.88
--
-- ============================================================
-- BALANCE VERIFICATION — Weekend Trip
-- ============================================================
--
-- Bob paid for:
--   Gas $55.00:    Alice owes $18.33, Diana owes $18.33
--
-- Alice paid for:
--   Hotel $240.00: Bob owes $80.00, Diana owes $80.00
--
-- Diana paid for:
--   Dinner $78.50: Bob owes $26.17, Alice owes $26.17
--
-- Net Alice <-> Bob:
--   Bob owes Alice (Hotel):   $80.00
--   Alice owes Bob (Gas):     $18.33
--   Net: Bob owes Alice $61.67
--
-- Net Alice <-> Diana:
--   Diana owes Alice (Hotel):   $80.00
--   Alice owes Diana (Dinner):  $26.17
--   Settlement:                 Diana paid Alice $50.00
--   Net: Diana owes Alice $3.83
--
-- Net Bob <-> Diana:
--   Diana owes Bob (Gas):     $18.33
--   Bob owes Diana (Dinner):  $26.17
--   Net: Bob owes Diana $7.84
--
