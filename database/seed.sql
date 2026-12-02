-- RideBuddy DEMO seed (DEV ONLY). Password for every demo account: Demo#2026pass
USE ridebuddy;
INSERT INTO rejection_reasons (layer,code,message_en) VALUES
('identity','blurry','The photo is too blurry to read. Please upload a clearer one.'),
('identity','expired','This document has expired.'),
('driving_licence','expired','Your driving licence has expired.'),
('insurance','expired','Your insurance has expired.'),
('selfie','mismatch','The selfie does not match your ID photo.'),
('school_proof','unreadable','We could not read the school document.');

INSERT INTO schools (id,name,township,lat,lng,start_time,end_time,notes,is_partner) VALUES
(1,'Yangon Sunrise International School','Bahan',16.8167,96.1500,'08:00:00','14:30:00','Drop-off at the side gate.',1),
(2,'Golden Valley Academy','Mayangone',16.8650,96.1330,'08:15:00','15:00:00',NULL,0),
(3,'Inya Lake High School','Kamayut',16.8250,96.1370,'07:45:00','14:00:00',NULL,0);

-- 1 parent+driver, 2 parent, 3 adult student (19), 4 parent aged 22 (NOT driver-eligible: under 25)
INSERT INTO users (id,account_type,full_name,phone,phone_verified_at,password_hash,birth_date,birth_date_source,home_lat,home_lng,presence_opt_in) VALUES
(1,'adult','Daw Hnin Si','+959770000001',NOW(),'$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','1984-03-12','id_confirmed',16.8100,96.1550,1),
(2,'adult','U Kyaw Zin','+959770000002',NOW(),'$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','1981-09-02','id_confirmed',16.8180,96.1580,1),
(3,'student','Thiri Aye','+959770000003',NOW(),'$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','2007-06-20','id_confirmed',16.8200,96.1420,0),
(4,'adult','Ma Su Su','+959770000004',NOW(),'$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','2003-01-15','id_confirmed',16.8120,96.1490,0);

INSERT INTO student_profiles (id,user_id,full_name,birth_date,school_id,grade,school_proof_status) VALUES
(1,NULL,'Maung Maung','2015-05-04',1,'Grade 5','approved'),
(2,NULL,'Hnin Hnin','2014-11-19',1,'Grade 6','approved'),
(3,3,'Thiri Aye','2007-06-20',3,'Grade 12','approved');

INSERT INTO guardianships (parent_user_id,student_profile_id,proof_method,status,decided_at) VALUES
(1,1,'school_otp','approved',NOW()),(2,2,'document','approved',NOW()),(4,1,'document','pending',NULL);

INSERT INTO verifications (user_id,layer,status,expires_at,confirmed_birth_date,decided_at) VALUES
(1,'phone','approved','2027-12-01',NULL,NOW()),(1,'identity','approved','2030-01-01','1984-03-12',NOW()),
(1,'selfie','approved','2027-12-01',NULL,NOW()),(1,'driving_licence','approved','2029-01-01',NULL,NOW()),
(1,'insurance','approved','2027-06-01',NULL,NOW()),(1,'police','approved','2027-12-01',NULL,NOW()),
(2,'phone','approved','2027-12-01',NULL,NOW()),(2,'identity','approved','2030-01-01','1981-09-02',NOW()),
(4,'phone','approved','2027-12-01',NULL,NOW());
INSERT INTO verifications (user_id,layer,status,typed_birth_date,value_hash,submitted_at) VALUES
(4,'identity','pending','2003-01-15',SHA2('DEMO-ID-0004',256),NOW());

INSERT INTO vehicles (id,owner_user_id,make,model,colour,plate_display,plate_hash,capacity,status,decided_at) VALUES
(1,1,'Toyota','Alphard','Pearl white','YGN 1A-2345',SHA2('YGN1A2345',256),7,'approved',NOW());

INSERT INTO ride_groups (id,name,school_id,creator_user_id,vehicle_id,monthly_cost_mmk,departure_time,status) VALUES
(1,'Bahan Morning Run',1,1,1,120000,'07:15:00','active');
INSERT INTO group_members (group_id,parent_user_id,student_profile_id,status,agreement_accepted_at,agreement_version) VALUES
(1,1,1,'active',NOW(),1),(1,2,2,'active',NOW(),1);
INSERT INTO group_drivers (group_id,user_id,vehicle_id) VALUES (1,1,1);
INSERT INTO notifications (user_id,type,message,link) VALUES
(2,'group_invite','Daw Hnin Si added you to Bahan Morning Run','/group/1');

INSERT INTO staff (email,full_name,password_hash,role) VALUES
('reviewer@ridebuddy.test','Demo Reviewer','$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','reviewer'),
('safety@ridebuddy.test','Demo Safety Officer','$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','safety_officer'),
('admin@ridebuddy.test','Demo Super Admin','$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6','super_admin');

INSERT INTO privacy_consents (user_id,kind,version,granted) SELECT u.id,k.kind,'1.0',1 FROM users u JOIN (SELECT 'terms' kind UNION SELECT 'location' UNION SELECT 'messaging' UNION SELECT 'child_data') k WHERE u.id IN (1,2,3);
INSERT INTO conversations (id,user_a_id,user_b_id,requested_by_id,status) VALUES (1,1,2,1,'active');
INSERT INTO messages (conversation_id,sender_id,body,delete_after) VALUES
(1,1,'Good morning! Pickup tomorrow is at 7:15 as usual.',NOW() + INTERVAL 30 DAY),
(1,2,'Perfect, Hnin Hnin will be ready at the gate.',NOW() + INTERVAL 30 DAY);
INSERT INTO driver_rota (group_id,run_date,direction,driver_user_id) VALUES
(1,CURDATE(),'to_school',1),(1,CURDATE() + INTERVAL 1 DAY,'to_school',1),(1,CURDATE() + INTERVAL 2 DAY,'to_school',1);
INSERT INTO daily_status (group_id,run_date,student_profile_id,status,responded_at) VALUES
(1,CURDATE(),1,'confirmed',NOW()),(1,CURDATE(),2,'unanswered',NULL);
