SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS subscriptions;
DROP TABLE IF EXISTS activities;
DROP TABLE IF EXISTS trainers;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS doc_templates;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    login VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'user',
    email VARCHAR(512) NOT NULL,
    phone VARCHAR(512) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_password_change DATETIME NOT NULL,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    lock_until DATETIME NULL,
    login_fail_count INT NOT NULL DEFAULT 0,
    code_fail_count INT NOT NULL DEFAULT 0,
    is_test TINYINT(1) NOT NULL DEFAULT 0,
    test_password VARCHAR(512) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_login (login),
    CONSTRAINT chk_users_role CHECK (role IN ('admin', 'operator', 'user')),
    CONSTRAINT chk_users_locked CHECK (is_locked IN (0, 1)),
    CONSTRAINT chk_users_test CHECK (is_test IN (0, 1))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE clients (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    surname VARCHAR(60) NOT NULL,
    name VARCHAR(60) NOT NULL,
    patronymic VARCHAR(60) NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(120) NULL,
    birth_date DATE NOT NULL,
    gender VARCHAR(8) NOT NULL,
    registration_date DATE NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_clients_phone (phone),
    KEY idx_clients_status (status),
    CONSTRAINT chk_clients_gender CHECK (gender IN ('м', 'ж')),
    CONSTRAINT chk_clients_status CHECK (status IN ('active', 'archived'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE trainers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    surname VARCHAR(60) NOT NULL,
    name VARCHAR(60) NOT NULL,
    patronymic VARCHAR(60) NULL,
    phone VARCHAR(20) NOT NULL,
    specialization VARCHAR(120) NOT NULL,
    hire_date DATE NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_trainers_phone (phone),
    CONSTRAINT chk_trainers_status CHECK (status IN ('active', 'archived'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE activities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    trainer_id INT UNSIGNED NOT NULL,
    title VARCHAR(120) NOT NULL,
    hall_number SMALLINT NOT NULL,
    day_of_week TINYINT NOT NULL,
    time_start TIME NOT NULL,
    time_end TIME NOT NULL,
    max_capacity SMALLINT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_activities_slot (trainer_id, title, day_of_week, time_start),
    KEY idx_activities_day (day_of_week, time_start),
    KEY idx_activities_hall (hall_number),
    CONSTRAINT fk_activities_trainer FOREIGN KEY (trainer_id)
        REFERENCES trainers (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_activities_hall CHECK (hall_number BETWEEN 1 AND 50),
    CONSTRAINT chk_activities_day CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_activities_time CHECK (time_end > time_start),
    CONSTRAINT chk_activities_capacity CHECK (max_capacity BETWEEN 1 AND 200),
    CONSTRAINT chk_activities_status CHECK (status IN ('active', 'cancelled'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE subscriptions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    number VARCHAR(30) NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    activity_id INT UNSIGNED NOT NULL,
    date_start DATE NOT NULL,
    date_end DATE NOT NULL,
    visits_limit SMALLINT NOT NULL,
    visits_used SMALLINT NOT NULL DEFAULT 0,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_subscriptions_number (number),
    KEY idx_subscriptions_client (client_id),
    KEY idx_subscriptions_activity (activity_id),
    CONSTRAINT fk_subscriptions_client FOREIGN KEY (client_id)
        REFERENCES clients (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_subscriptions_activity FOREIGN KEY (activity_id)
        REFERENCES activities (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_subscriptions_dates CHECK (date_end >= date_start),
    CONSTRAINT chk_subscriptions_limit CHECK (visits_limit BETWEEN 1 AND 1000),
    CONSTRAINT chk_subscriptions_used CHECK (visits_used BETWEEN 0 AND 1000 AND visits_used <= visits_limit),
    CONSTRAINT chk_subscriptions_status CHECK (status IN ('active', 'suspended', 'expired'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE attendance (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subscription_id INT UNSIGNED NOT NULL,
    activity_id INT UNSIGNED NOT NULL,
    visit_date DATE NOT NULL,
    check_in_time TIME NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'present',
    PRIMARY KEY (id),
    KEY idx_attendance_subscription (subscription_id),
    KEY idx_attendance_activity (activity_id),
    KEY idx_attendance_date (visit_date),
    CONSTRAINT fk_attendance_subscription FOREIGN KEY (subscription_id)
        REFERENCES subscriptions (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_attendance_activity FOREIGN KEY (activity_id)
        REFERENCES activities (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_attendance_status CHECK (status IN ('present', 'cancelled'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    entity_type VARCHAR(32) NULL,
    entity_id INT UNSIGNED NULL,
    action VARCHAR(16) NOT NULL,
    state_before MEDIUMTEXT NULL,
    state_after MEDIUMTEXT NULL,
    ip_address VARCHAR(512) NULL,
    `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_user (user_id),
    KEY idx_audit_time (`timestamp`),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_audit_action CHECK (action IN
        ('login', 'logout', 'create', 'read', 'update', 'delete', 'import',
         'export', 'restore', 'lock', 'unlock', 'login_failed', 'code_failed'))
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE doc_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    title VARCHAR(120) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doc_templates_code (code)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO trainers (id, surname, name, patronymic, phone, specialization, hire_date, status) VALUES
(1, 'Иванов', 'Артём', 'Сергеевич', '+7 900 100-01-01', 'Силовые тренировки', '2021-03-15', 'active'),
(2, 'Петрова', 'Ольга', 'Ивановна', '+7 900 100-02-02', 'Йога и стретчинг', '2020-09-01', 'active'),
(3, 'Сидоров', 'Павел', 'Николаевич', '+7 900 100-03-03', 'Кроссфит', '2022-01-10', 'active'),
(4, 'Кузнецова', 'Мария', 'Андреевна', '+7 900 100-04-04', 'Функциональный тренинг', '2023-05-20', 'active'),
(5, 'Смирнов', 'Денис', 'Викторович', '+7 900 100-05-05', 'Единоборства', '2019-11-05', 'archived');

INSERT INTO clients (id, surname, name, patronymic, phone, email, birth_date, gender, registration_date, status) VALUES
(1, 'Смирнова', 'Анна', 'Игоревна', '+7 901 200-01-01', 'anna.smirnova@example.com', '1995-04-12', 'ж', '2026-01-15', 'active'),
(2, 'Козлов', 'Дмитрий', 'Олегович', '+7 901 200-02-02', 'dmitry.kozlov@example.com', '1990-08-23', 'м', '2026-02-03', 'active'),
(3, 'Новикова', 'Елена', 'Павловна', '+7 901 200-03-03', 'elena.novikova@example.com', '1998-12-01', 'ж', '2026-03-11', 'active'),
(4, 'Морозов', 'Игорь', 'Валерьевич', '+7 901 200-04-04', 'igor.morozov@example.com', '1987-06-30', 'м', '2026-04-22', 'active'),
(5, 'Волкова', 'София', 'Романовна', '+7 901 200-05-05', 'sofia.volkova@example.com', '2001-02-17', 'ж', '2026-06-05', 'active'),
(6, 'Зайцев', 'Никита', 'Сергеевич', '+7 901 200-06-06', 'nikita.zaycev@example.com', '1993-09-09', 'м', '2026-07-19', 'archived'),
(7, 'Белова', 'Ксения', 'Дмитриевна', '+7 901 200-07-07', 'ksenia.belova@example.com', '1996-11-25', 'ж', '2026-09-02', 'active'),
(8, 'Гусев', 'Роман', 'Алексеевич', '+7 901 200-08-08', 'roman.gusev@example.com', '1985-03-08', 'м', '2026-10-14', 'active');

INSERT INTO activities (id, trainer_id, title, hall_number, day_of_week, time_start, time_end, max_capacity, status) VALUES
(1, 1, 'Силовая тренировка', 1, 1, '08:00:00', '09:30:00', 15, 'active'),
(2, 1, 'Силовая тренировка', 1, 3, '08:00:00', '09:30:00', 15, 'active'),
(3, 2, 'Йога', 2, 1, '10:00:00', '11:00:00', 20, 'active'),
(4, 2, 'Стретчинг', 2, 4, '18:00:00', '19:00:00', 20, 'active'),
(5, 3, 'Кроссфит', 1, 2, '19:00:00', '20:30:00', 12, 'active'),
(6, 3, 'Кроссфит', 1, 5, '19:00:00', '20:30:00', 12, 'active'),
(7, 4, 'Функциональный тренинг', 3, 2, '09:00:00', '10:00:00', 18, 'active'),
(8, 4, 'Функциональный тренинг', 3, 6, '11:00:00', '12:00:00', 18, 'active'),
(9, 5, 'Бокс', 3, 6, '17:00:00', '18:30:00', 10, 'cancelled'),
(10, 2, 'Йога', 2, 5, '10:00:00', '11:00:00', 20, 'active');

INSERT INTO subscriptions (id, number, client_id, activity_id, date_start, date_end, visits_limit, visits_used, status) VALUES
(1, 'AB-2026-0001', 1, 3, '2026-09-10', '2027-03-10', 12, 5, 'active'),
(2, 'AB-2026-0002', 2, 1, '2026-05-01', '2026-11-01', 8, 8, 'expired'),
(3, 'AB-2026-0003', 3, 5, '2026-10-05', '2027-04-05', 10, 3, 'active'),
(4, 'AB-2026-0004', 4, 7, '2026-08-12', '2027-02-12', 16, 6, 'active'),
(5, 'AB-2026-0005', 5, 4, '2026-09-20', '2027-03-20', 12, 2, 'active'),
(6, 'AB-2026-0006', 6, 9, '2026-06-01', '2026-12-01', 8, 0, 'suspended'),
(7, 'AB-2026-0007', 7, 10, '2026-07-15', '2027-01-15', 20, 4, 'active'),
(8, 'AB-2026-0008', 8, 6, '2026-11-01', '2027-05-01', 10, 1, 'active'),
(9, 'AB-2026-0009', 1, 1, '2026-09-01', '2027-03-01', 16, 2, 'active'),
(10, 'AB-2026-0010', 3, 8, '2026-10-05', '2027-04-05', 12, 0, 'active');

INSERT INTO attendance (subscription_id, activity_id, visit_date, check_in_time, status) VALUES
(1, 3, '2026-09-14', '10:00:00', 'present'),
(1, 3, '2026-09-21', '10:02:00', 'present'),
(1, 3, '2026-09-28', '09:58:00', 'present'),
(1, 3, '2026-10-05', '10:01:00', 'present'),
(1, 3, '2026-10-12', '10:00:00', 'present'),
(2, 1, '2026-05-04', '08:00:00', 'present'),
(2, 1, '2026-05-11', '08:01:00', 'present'),
(2, 1, '2026-05-18', '07:59:00', 'present'),
(2, 1, '2026-05-25', '08:00:00', 'present'),
(2, 1, '2026-06-01', '08:03:00', 'present'),
(2, 1, '2026-06-08', '08:00:00', 'present'),
(2, 1, '2026-06-15', '08:00:00', 'present'),
(2, 1, '2026-06-22', '08:05:00', 'present'),
(3, 5, '2026-10-06', '19:00:00', 'present'),
(3, 5, '2026-10-13', '19:01:00', 'present'),
(3, 5, '2026-10-20', '18:57:00', 'present'),
(4, 7, '2026-08-18', '09:00:00', 'present'),
(4, 7, '2026-08-25', '09:00:00', 'present'),
(4, 7, '2026-09-01', '09:02:00', 'present'),
(4, 7, '2026-09-08', '09:00:00', 'present'),
(4, 7, '2026-09-15', '08:58:00', 'present'),
(4, 7, '2026-09-22', '09:00:00', 'present'),
(5, 4, '2026-09-24', '18:00:00', 'present'),
(5, 4, '2026-10-01', '18:04:00', 'present'),
(7, 10, '2026-07-17', '10:00:00', 'present'),
(7, 10, '2026-07-24', '10:00:00', 'present'),
(7, 10, '2026-07-31', '10:01:00', 'present'),
(7, 10, '2026-08-07', '09:59:00', 'present'),
(8, 6, '2026-11-06', '19:00:00', 'present'),
(9, 1, '2026-09-07', '08:00:00', 'present'),
(9, 1, '2026-09-14', '08:00:00', 'present');

INSERT INTO doc_templates (code, title, body) VALUES
('client_card', 'Карточка клиента', 'КАРТОЧКА КЛИЕНТА
ФИО: {{fio}}
Телефон: {{phone}}
Электронная почта: {{email}}
Дата рождения: {{birth_date}}
Пол: {{gender}}
Дата регистрации: {{registration_date}}
Статус: {{status_label}}
Абонементов: {{subscriptions_count}}
Посещений: {{visits_count}}

Абонементы:
{{ROWS}}
{{number}} | {{activity_title}} | {{period}} | посещений {{visits_used}} из {{visits_limit}} | {{state_label}}
{{ENDROWS}}

Сформировано: {{generated_at}}. АИС «Спортзал»'),
('visits_certificate', 'Справка о посещениях', 'СПРАВКА О ПОСЕЩЕНИЯХ
Клиент: {{fio}}
Телефон: {{phone}}
Период: {{period}}
Всего посещений: {{visits_count}}

Посещения:
{{ROWS}}
{{visit_date}} {{check_in_time}} | {{activity_title}} | зал {{hall_number}} | {{trainer_fio}}
{{ENDROWS}}

Сформировано: {{generated_at}}. АИС «Спортзал»'),
('hall_load_report', 'Отчёт по загрузке залов', 'ОТЧЁТ ПО ЗАГРУЗКЕ ЗАЛОВ
Период: {{period}}
Всего залов: {{halls_count}}
Всего посещений: {{visits_total}}

{{ROWS}}
Зал {{hall_number}}: занятий {{activities_count}}, посещений {{visits_count}}, мест {{capacity_total}}, загрузка {{load_percent}}%
{{ENDROWS}}

АИС «Спортзал»');