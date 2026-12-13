SET NAMES utf8mb4;
-- database/demo_seed.sql
-- Optional demo accounts and sample marketplace tasks for LOCAL / STAGING PREVIEW ONLY.
-- Refused by docker-entrypoint.sh whenever APP_ENV=production.

-- Ensure core demo accounts exist for local/staging previews (password: password123).
INSERT INTO `users` (`name`, `email`, `password`, `role`, `status`, `firstname`, `lastname`)
SELECT v.n, v.e, '$2y$10$1Wwonh1E3PH11uue4xeUc.taAv7WghV7XeB0lVFKOkGvzfABskYW6', v.r, 'active', v.f, v.l
FROM (
  SELECT 'Alice Client' n, 'alice@example.com' e, 'client' r, 'Alice' f, 'Client' l
  UNION ALL SELECT 'Bob Provider', 'bob@example.com', 'provider', 'Bob', 'Provider'
  UNION ALL SELECT 'Carol Superadmin', 'carol@example.com', 'superadmin', 'Carol', 'Superadmin'
  UNION ALL SELECT 'David Manager', 'david@example.com', 'manager', 'David', 'Manager'
) v
WHERE NOT EXISTS (SELECT 1 FROM `users` u WHERE u.`email` = v.e);

UPDATE `users` SET `password` = '$2y$10$1Wwonh1E3PH11uue4xeUc.taAv7WghV7XeB0lVFKOkGvzfABskYW6'
 WHERE `email` IN ('alice@example.com', 'bob@example.com', 'carol@example.com', 'david@example.com')
   AND `password` <> '$2y$10$1Wwonh1E3PH11uue4xeUc.taAv7WghV7XeB0lVFKOkGvzfABskYW6';

-- =====================================================================================================================
-- DEMO SEED (idempotent). Realistic preview data so every screen has something real to show: contractors with
-- vetting status and tasks in different states. All rows carry is_demo = 1 and are inserted only while no demo task
-- exists. Demo providers sign in with password123 (like the other demo accounts). Remove with:
--   DELETE FROM tasks WHERE is_demo = 1;  (children cascade)  DELETE FROM contractor_profiles WHERE is_demo = 1;
-- =====================================================================================================================
INSERT INTO `users` (`name`, `email`, `password`, `role`, `status`, `firstname`, `lastname`)
SELECT v.n, v.e, '$2y$10$1Wwonh1E3PH11uue4xeUc.taAv7WghV7XeB0lVFKOkGvzfABskYW6', 'provider', 'active', v.f, v.l
FROM (SELECT 'Jordan Mercer' n, 'jordan@demo.nuahn.test' e, 'Jordan' f, 'Mercer' l UNION ALL SELECT 'Priya Nair', 'priya@demo.nuahn.test', 'Priya', 'Nair'
      UNION ALL SELECT 'Dana Kowalski', 'dana@demo.nuahn.test', 'Dana', 'Kowalski' UNION ALL SELECT 'Marcus Tran', 'marcus@demo.nuahn.test', 'Marcus', 'Tran'
      UNION ALL SELECT 'Sam Okafor', 'sam@demo.nuahn.test', 'Sam', 'Okafor') v
WHERE NOT EXISTS (SELECT 1 FROM `users` u WHERE u.`email` = v.e);

SET @alice := (SELECT `id` FROM `users` WHERE `email` = 'alice@example.com' LIMIT 1);
SET @bob := (SELECT `id` FROM `users` WHERE `email` = 'bob@example.com' LIMIT 1);
SET @carol := (SELECT `id` FROM `users` WHERE `email` = 'carol@example.com' LIMIT 1);
SET @paul := (SELECT `id` FROM `users` WHERE `email` = 'atuleptnt@gmail.com' LIMIT 1);
SET @kweku := (SELECT `id` FROM `users` WHERE `email` = 'km@gmail.com' LIMIT 1);
SET @chris := (SELECT `id` FROM `users` WHERE `email` = 'ct@gmail.com' LIMIT 1);
SET @jordan := (SELECT `id` FROM `users` WHERE `email` = 'jordan@demo.nuahn.test' LIMIT 1);
SET @priya := (SELECT `id` FROM `users` WHERE `email` = 'priya@demo.nuahn.test' LIMIT 1);
SET @dana := (SELECT `id` FROM `users` WHERE `email` = 'dana@demo.nuahn.test' LIMIT 1);
SET @marcus := (SELECT `id` FROM `users` WHERE `email` = 'marcus@demo.nuahn.test' LIMIT 1);
SET @sam := (SELECT `id` FROM `users` WHERE `email` = 'sam@demo.nuahn.test' LIMIT 1);
SET @seeded := (SELECT COUNT(*) FROM `tasks` WHERE `is_demo` = 1);

INSERT IGNORE INTO `contractor_profiles` (`user_id`, `trades`, `vetting_status`, `chk_identity`, `chk_insurance`, `chk_licence`, `chk_cert`, `vetted_at`, `submitted_at`, `headline`, `about`, `equipment`, `base_address`, `base_lat`, `base_lng`, `radius_km`, `rating_avg`, `rating_count`, `jobs_done`, `is_demo`)
SELECT @jordan, 'snow-removal', 'approved', 'ok', 'ok', 'na', 'na', NOW(), NOW(), 'Driveways, walkways and steps, cleared before the school run.', 'Independent snow contractor. I run my own truck with one helper, and I quote the job I will actually do.', 'Plow truck, 2 walk-behind blowers, ice melt on board', 'Edmonton SW', 53.4690, -113.5200, 20, 4.90, 212, 318, 1 FROM DUAL WHERE @jordan IS NOT NULL
UNION ALL SELECT @priya, 'snow-removal', 'approved', 'ok', 'ok', 'na', 'na', NOW(), NOW(), 'Careful hand-shovel work for steps, stairs and tight driveways.', 'I specialise in homes with steps, narrow lanes and long walkways where a truck does not fit.', 'Walk-behind blower, shovels, salt and sand', 'Edmonton West', 53.5400, -113.6000, 15, 4.80, 97, 141, 1 FROM DUAL WHERE @priya IS NOT NULL
UNION ALL SELECT @dana, 'snow-removal', 'approved', 'ok', 'ok', 'na', 'na', NOW(), NOW(), 'Large driveways and small commercial lots.', 'Plow driver with my own insurance and equipment.', 'Pickup with 8 ft plow, tow-behind salter', 'Sherwood Park', 53.5400, -113.3000, 30, 4.70, 58, 76, 1 FROM DUAL WHERE @dana IS NOT NULL
UNION ALL SELECT @marcus, 'mobile-mechanics', 'approved', 'ok', 'ok', 'ok', 'ok', NOW(), NOW(), 'Red Seal technician. Brakes, batteries, no-start and diagnostics at your door.', 'Fifteen years in the trade, fully equipped service van.', 'Service van, scan tool, battery tester, jump pack', 'Edmonton Central', 53.5500, -113.4900, 40, 4.90, 143, 205, 1 FROM DUAL WHERE @marcus IS NOT NULL
UNION ALL SELECT @sam, 'mobile-mechanics', 'in_review', 'ok', 'review', 'review', 'na', NULL, NOW(), 'Mobile tire and battery service.', 'New to the platform. Documents are with the vetting team.', 'Tire changer, battery tester', 'Edmonton North', 53.6100, -113.5000, 30, 0.00, 0, 0, 1 FROM DUAL WHERE @sam IS NOT NULL
UNION ALL SELECT @bob, 'snow-removal,mobile-mechanics', 'approved', 'ok', 'ok', 'ok', 'na', NOW(), NOW(), 'Snow clearing and roadside help.', '', 'Truck, jump pack', 'Edmonton', 53.5461, -113.4938, 25, 0.00, 0, 0, 1 FROM DUAL WHERE @bob IS NOT NULL
UNION ALL SELECT @chris, 'snow-removal', 'pending', 'review', 'review', 'na', 'na', NULL, NOW(), 'Snow clearing, steps and walkways.', '', 'Snow blower', 'Edmonton East', 53.5600, -113.4000, 15, 0.00, 0, 0, 1 FROM DUAL WHERE @chris IS NOT NULL;

-- 1) Alice, snow, open for bids with two offers.
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `address`, `lat`, `lng`, `details`, `notes`, `target_budget`, `status`, `payment_status`, `is_demo`, `created_at`)
SELECT 'snow-removal', 'on_demand', 'snow', 'Snow clearing · Standard driveway + walkway', @alice, '112 Maple Crescent, Edmonton AB', 53.5420, -113.5100,
  '{"size":"standard","sqft":null,"walk":"front","steps":true,"ice":true,"plan":"demand","estimate":[75,105]}', 'Gate on the left side stays shut please.', 85.00, 'open_for_bids', 'unpaid', 1, DATE_SUB(NOW(), INTERVAL 40 MINUTE) FROM DUAL WHERE @seeded = 0 AND @alice IS NOT NULL;
SET @t1 := IF(@seeded = 0 AND @alice IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `eta_minutes`, `status`)
SELECT @t1, @jordan, 'accept', 85.00, 'I can be there within the hour with the truck.', 45, 'sent' FROM DUAL WHERE @t1 > 0 AND @jordan IS NOT NULL
UNION ALL SELECT @t1, @priya, 'counter', 95.00, 'Includes hand-shovelling the steps and salting the walkway.', 90, 'sent' FROM DUAL WHERE @t1 > 0 AND @priya IS NOT NULL;

-- 2) Alice, snow, confirmed (escrow held).
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `contractor_id`, `address`, `lat`, `lng`, `details`, `target_budget`, `agreed_amount`, `tax_amount`, `status`, `payment_status`, `window_label`, `accepted_at`, `is_demo`, `created_at`)
SELECT 'snow-removal', 'on_demand', 'snow', 'Snow clearing · Long driveway', @alice, @jordan, '112 Maple Crescent, Edmonton AB', 53.5420, -113.5100,
  '{"size":"large","sqft":null,"walk":"none","steps":false,"ice":false,"plan":"demand","estimate":[95,135]}', 110.00, 110.00, 5.50, 'confirmed', 'authorized', 'Tomorrow morning', DATE_SUB(NOW(), INTERVAL 3 HOUR), 1, DATE_SUB(NOW(), INTERVAL 5 HOUR) FROM DUAL WHERE @seeded = 0 AND @alice IS NOT NULL AND @jordan IS NOT NULL;
SET @t2 := IF(@seeded = 0 AND @alice IS NOT NULL AND @jordan IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `status`) SELECT @t2, @jordan, 'accept', 110.00, 'Happy to do it at your price.', 'accepted' FROM DUAL WHERE @t2 > 0;
UPDATE `tasks` SET `accepted_offer_id` = (SELECT `id` FROM `task_offers` WHERE `task_id` = @t2 LIMIT 1) WHERE `id` = @t2 AND @t2 > 0;
INSERT INTO `payments` (`task_id`, `client_id`, `contractor_id`, `provider`, `state`, `subtotal`, `tax`, `total`, `processor_ref`, `authorized_at`)
SELECT @t2, @alice, @jordan, 'sandbox', 'authorized', 110.00, 5.50, 115.50, 'sbx_auth_demo0002', NOW() FROM DUAL WHERE @t2 > 0;

-- 3) Alice, snow, completed and waiting for approval (photos on file, 30 h left before auto-release).
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `contractor_id`, `address`, `lat`, `lng`, `details`, `target_budget`, `agreed_amount`, `tax_amount`, `status`, `payment_status`, `window_label`, `accepted_at`, `started_at`, `arrived_at`, `submitted_at`, `auto_release_at`, `completion_note`, `checklist`, `is_demo`, `created_at`)
SELECT 'snow-removal', 'on_demand', 'snow', 'Snow clearing · Standard driveway + steps', @alice, @dana, '14 Birch Lane, Edmonton AB', 53.5230, -113.4700,
  '{"size":"standard","sqft":null,"walk":"front","steps":true,"ice":true,"plan":"demand","estimate":[85,115]}', 90.00, 90.00, 4.50, 'pending_approval', 'authorized', 'This morning', DATE_SUB(NOW(), INTERVAL 20 HOUR), DATE_SUB(NOW(), INTERVAL 18 HOUR), DATE_SUB(NOW(), INTERVAL 18 HOUR), DATE_SUB(NOW(), INTERVAL 18 HOUR), DATE_ADD(NOW(), INTERVAL 30 HOUR),
  'Cleared to the pavement edge and salted the steps. Gate left closed.', '["Driveway cleared to the surface","Walkway and steps cleared","Ice melt applied to the steps","Snow piled away from the garage door"]', 1, DATE_SUB(NOW(), INTERVAL 22 HOUR) FROM DUAL WHERE @seeded = 0 AND @alice IS NOT NULL AND @dana IS NOT NULL;
SET @t3 := IF(@seeded = 0 AND @alice IS NOT NULL AND @dana IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `status`) SELECT @t3, @dana, 'accept', 90.00, '', 'accepted' FROM DUAL WHERE @t3 > 0;
UPDATE `tasks` SET `accepted_offer_id` = (SELECT `id` FROM `task_offers` WHERE `task_id` = @t3 LIMIT 1) WHERE `id` = @t3 AND @t3 > 0;
INSERT INTO `payments` (`task_id`, `client_id`, `contractor_id`, `provider`, `state`, `subtotal`, `tax`, `total`, `processor_ref`, `authorized_at`)
SELECT @t3, @alice, @dana, 'sandbox', 'authorized', 90.00, 4.50, 94.50, 'sbx_auth_demo0003', DATE_SUB(NOW(), INTERVAL 20 HOUR) FROM DUAL WHERE @t3 > 0;
INSERT INTO `job_photos` (`task_id`, `user_id`, `kind`, `storage`, `path`, `mime`, `bytes`, `width`, `height`)
SELECT @t3, @dana, 'before', 'asset', 'work-before-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t3 > 0
UNION ALL SELECT @t3, @dana, 'after', 'asset', 'work-after-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t3 > 0;

-- 4) Alice, snow, approved and paid out (12% commission), with a review.
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `contractor_id`, `address`, `lat`, `lng`, `details`, `target_budget`, `agreed_amount`, `tax_amount`, `status`, `payment_status`, `window_label`, `accepted_at`, `submitted_at`, `approved_at`, `completion_note`, `is_demo`, `created_at`)
SELECT 'snow-removal', 'on_demand', 'snow', 'Snow clearing · Standard driveway', @alice, @jordan, '112 Maple Crescent, Edmonton AB', 53.5420, -113.5100,
  '{"size":"standard","sqft":null,"walk":"none","steps":false,"ice":false,"plan":"demand","estimate":[65,95]}', 80.00, 80.00, 4.00, 'approved', 'released', 'Saturday', DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), 'All clear.', 1, DATE_SUB(NOW(), INTERVAL 7 DAY) FROM DUAL WHERE @seeded = 0 AND @alice IS NOT NULL AND @jordan IS NOT NULL;
SET @t4 := IF(@seeded = 0 AND @alice IS NOT NULL AND @jordan IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `status`) SELECT @t4, @jordan, 'accept', 80.00, '', 'accepted' FROM DUAL WHERE @t4 > 0;
UPDATE `tasks` SET `accepted_offer_id` = (SELECT `id` FROM `task_offers` WHERE `task_id` = @t4 LIMIT 1) WHERE `id` = @t4 AND @t4 > 0;
INSERT INTO `payments` (`task_id`, `client_id`, `contractor_id`, `provider`, `state`, `subtotal`, `tax`, `total`, `commission_pct`, `commission`, `payout_amount`, `captured_amount`, `processor_ref`, `payout_status`, `payout_ref`, `authorized_at`, `captured_at`, `released_at`)
SELECT @t4, @alice, @jordan, 'sandbox', 'released', 80.00, 4.00, 84.00, 12.00, 9.60, 70.40, 84.00, 'sbx_cap_demo0004', 'paid', 'sbx_payout_demo0004', DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY) FROM DUAL WHERE @t4 > 0;
INSERT INTO `job_photos` (`task_id`, `user_id`, `kind`, `storage`, `path`, `mime`, `bytes`, `width`, `height`)
SELECT @t4, @jordan, 'before', 'asset', 'work-before-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t4 > 0
UNION ALL SELECT @t4, @jordan, 'after', 'asset', 'work-after-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t4 > 0;
INSERT INTO `reviews` (`task_id`, `client_id`, `contractor_id`, `rating`, `comment`)
SELECT @t4, @alice, @jordan, 5, 'On time, clean edges, and he cleared the steps without being asked.' FROM DUAL WHERE @t4 > 0;

-- 5) Roadside battery, searching for a technician (hold placed, search window left open for the demo).
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `address`, `lat`, `lng`, `details`, `target_budget`, `status`, `payment_status`, `search_expires_at`, `is_demo`, `created_at`)
SELECT 'mobile-mechanics', 'roadside', 'dead-battery', 'Jump start or battery · 2018 Honda Civic', COALESCE(@paul, @alice), 'Whyte Ave & 104 St, Edmonton AB', 53.5190, -113.5030,
  '{"vehicle":{"year":"2018","make":"Honda","model":"Civic","trim":"","engine":""},"extras":{}}', 98.00, 'searching', 'authorized', DATE_ADD(NOW(), INTERVAL 30 DAY), 1, DATE_SUB(NOW(), INTERVAL 3 MINUTE) FROM DUAL WHERE @seeded = 0 AND COALESCE(@paul, @alice) IS NOT NULL;
SET @t5 := IF(@seeded = 0 AND COALESCE(@paul, @alice) IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `payments` (`task_id`, `client_id`, `provider`, `state`, `subtotal`, `tax`, `total`, `processor_ref`, `authorized_at`)
SELECT @t5, COALESCE(@paul, @alice), 'sandbox', 'authorized', 98.00, 4.90, 102.90, 'sbx_auth_demo0005', NOW() FROM DUAL WHERE @t5 > 0;

-- 6) Scheduled brake repair, one itemised quote waiting (parts + labour + call-out fee + GST).
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `address`, `lat`, `lng`, `details`, `notes`, `status`, `payment_status`, `window_label`, `is_demo`, `created_at`)
SELECT 'mobile-mechanics', 'scheduled', 'brake-pads', 'Brake pads and rotors · 2016 Toyota RAV4', COALESCE(@paul, @alice), '88 Ravine Drive, Edmonton AB', 53.5700, -113.4400,
  '{"vehicle":{"year":"2016","make":"Toyota","model":"RAV4","trim":"LE","engine":"2.5L"},"extras":{"window":"Weekday mornings"}}', 'Squealing when braking, mostly the front.', 'quote_pending', 'unpaid', 'Weekday mornings', 1, DATE_SUB(NOW(), INTERVAL 2 HOUR) FROM DUAL WHERE @seeded = 0 AND COALESCE(@paul, @alice) IS NOT NULL;
SET @t6 := IF(@seeded = 0 AND COALESCE(@paul, @alice) IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `status`) SELECT @t6, @marcus, 'quote', 372.00, 'Front pads and rotors, same-day if parts are in stock.', 'sent' FROM DUAL WHERE @t6 > 0 AND @marcus IS NOT NULL;
INSERT INTO `quotes` (`task_id`, `offer_id`, `contractor_id`, `version`, `kind`, `status`, `scope`, `includes_text`, `excludes_text`, `windows`, `subtotal`, `gst`, `pst`, `total`, `expires_at`)
SELECT @t6, (SELECT `id` FROM `task_offers` WHERE `task_id` = @t6 LIMIT 1), @marcus, 1, 'initial', 'sent', 'Replace front brake pads and rotors, inspect calipers and brake fluid.', 'Parts, labour, brake clean, test drive', 'Caliper replacement, brake fluid flush', 'Tomorrow 9am to 11am|Tomorrow 1pm to 3pm|Saturday 10am to 12pm', 372.00, 18.60, 0.00, 390.60, DATE_ADD(NOW(), INTERVAL 22 HOUR) FROM DUAL WHERE @t6 > 0 AND @marcus IS NOT NULL;
SET @q6 := IF(@t6 > 0 AND @marcus IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `quote_items` (`quote_id`, `type`, `description`, `qty`, `unit_price`, `sort`)
SELECT @q6, 'Parts', 'Front brake pads (ceramic)', 1, 74.00, 0 FROM DUAL WHERE @q6 > 0
UNION ALL SELECT @q6, 'Parts', 'Front rotors', 2, 63.00, 1 FROM DUAL WHERE @q6 > 0
UNION ALL SELECT @q6, 'Labour', 'Brake service, 1.5 h', 1.5, 90.00, 2 FROM DUAL WHERE @q6 > 0
UNION ALL SELECT @q6, 'Fee', 'Mobile call-out fee', 1, 37.00, 3 FROM DUAL WHERE @q6 > 0;

-- 7) Kweku, snow job in dispute (funds held, case open in the disputes queue).
INSERT INTO `tasks` (`service`, `mode`, `category`, `title`, `client_id`, `contractor_id`, `address`, `lat`, `lng`, `details`, `target_budget`, `agreed_amount`, `tax_amount`, `status`, `payment_status`, `window_label`, `accepted_at`, `submitted_at`, `completion_note`, `is_demo`, `created_at`)
SELECT 'snow-removal', 'on_demand', 'snow', 'Snow clearing · Standard driveway + walkway', COALESCE(@kweku, @alice), @priya, '7 Willow Court, St. Albert AB', 53.6300, -113.6300,
  '{"size":"standard","sqft":null,"walk":"front","steps":false,"ice":false,"plan":"demand","estimate":[75,105]}', 95.00, 95.00, 4.75, 'disputed', 'disputed', 'Yesterday', DATE_SUB(NOW(), INTERVAL 30 HOUR), DATE_SUB(NOW(), INTERVAL 26 HOUR), 'Driveway done, walkway left for the second pass.', 1, DATE_SUB(NOW(), INTERVAL 32 HOUR) FROM DUAL WHERE @seeded = 0 AND @priya IS NOT NULL AND @kweku IS NOT NULL;
SET @t7 := IF(@seeded = 0 AND @priya IS NOT NULL AND @kweku IS NOT NULL, LAST_INSERT_ID(), 0);
INSERT INTO `task_offers` (`task_id`, `contractor_id`, `kind`, `amount`, `message`, `status`) SELECT @t7, @priya, 'accept', 95.00, '', 'accepted' FROM DUAL WHERE @t7 > 0;
UPDATE `tasks` SET `accepted_offer_id` = (SELECT `id` FROM `task_offers` WHERE `task_id` = @t7 LIMIT 1) WHERE `id` = @t7 AND @t7 > 0;
INSERT INTO `payments` (`task_id`, `client_id`, `contractor_id`, `provider`, `state`, `subtotal`, `tax`, `total`, `processor_ref`, `authorized_at`)
SELECT @t7, @kweku, @priya, 'sandbox', 'disputed', 95.00, 4.75, 99.75, 'sbx_auth_demo0007', DATE_SUB(NOW(), INTERVAL 30 HOUR) FROM DUAL WHERE @t7 > 0;
INSERT INTO `job_photos` (`task_id`, `user_id`, `kind`, `storage`, `path`, `mime`, `bytes`, `width`, `height`)
SELECT @t7, @priya, 'before', 'asset', 'work-before-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t7 > 0
UNION ALL SELECT @t7, @priya, 'after', 'asset', 'work-after-800.jpg', 'image/jpeg', 0, 800, 600 FROM DUAL WHERE @t7 > 0;
INSERT INTO `disputes` (`task_id`, `opened_by`, `reason`, `details`, `wanted`, `status`)
SELECT @t7, @kweku, 'Area missed (steps, walkway)', 'The front walkway to the door was not cleared.', 'redo', 'open' FROM DUAL WHERE @t7 > 0;

INSERT INTO `mk_audit_log` (`actor_id`, `actor_role`, `action`, `entity`, `entity_id`, `detail`, `ip`)
SELECT @carol, 'superadmin', 'seed.demo', 'system', NULL, 'Demo marketplace data loaded', '' FROM DUAL WHERE @seeded = 0;
