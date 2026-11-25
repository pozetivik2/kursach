DELIMITER $$

DROP TRIGGER IF EXISTS trg_attendance_after_insert $$
CREATE TRIGGER trg_attendance_after_insert
AFTER INSERT ON attendance
FOR EACH ROW
BEGIN
    IF NEW.status = 'present' THEN
        UPDATE subscriptions
        SET visits_used = LEAST(visits_used + 1, visits_limit)
        WHERE id = NEW.subscription_id;
    END IF;
END $$

DROP TRIGGER IF EXISTS trg_subscriptions_before_update $$
CREATE TRIGGER trg_subscriptions_before_update
BEFORE UPDATE ON subscriptions
FOR EACH ROW
BEGIN
    IF NEW.visits_used < 0 THEN
        SET NEW.visits_used = 0;
    END IF;
    IF NEW.visits_used > NEW.visits_limit THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Использовано посещений больше лимита абонемента';
    END IF;
    IF NEW.visits_used >= NEW.visits_limit OR NEW.date_end < CURDATE() THEN
        SET NEW.status = 'expired';
    END IF;
END $$

DROP TRIGGER IF EXISTS trg_users_before_delete $$
CREATE TRIGGER trg_users_before_delete
BEFORE DELETE ON users
FOR EACH ROW
BEGIN
    IF OLD.id = @app_user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Удаление собственной учётной записи запрещено';
    END IF;
END $$

DROP FUNCTION IF EXISTS fn_client_visits_count $$
CREATE FUNCTION fn_client_visits_count(p_client_id INT UNSIGNED)
RETURNS INT
NOT DETERMINISTIC
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    DECLARE v_count INT;
    SELECT COUNT(*) INTO v_count
    FROM attendance att
    JOIN subscriptions s ON s.id = att.subscription_id
    WHERE s.client_id = p_client_id AND att.status = 'present';
    RETURN v_count;
END $$

DROP FUNCTION IF EXISTS fn_subscription_state $$
CREATE FUNCTION fn_subscription_state(p_subscription_id INT UNSIGNED)
RETURNS VARCHAR(40)
NOT DETERMINISTIC
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    DECLARE v_used SMALLINT;
    DECLARE v_limit SMALLINT;
    DECLARE v_end DATE;
    DECLARE v_status VARCHAR(16);
    SELECT visits_used, visits_limit, date_end, status
        INTO v_used, v_limit, v_end, v_status
        FROM subscriptions WHERE id = p_subscription_id;
    IF v_status IS NULL THEN
        RETURN '';
    END IF;
    IF v_used >= v_limit THEN
        RETURN 'Лимит исчерпан';
    END IF;
    IF v_end < CURDATE() THEN
        RETURN 'Срок истёк';
    END IF;
    IF v_status = 'suspended' THEN
        RETURN 'Приостановлен';
    END IF;
    IF v_status = 'expired' THEN
        RETURN 'Истёк';
    END IF;
    RETURN CONCAT('Действует, осталось ', v_limit - v_used);
END $$

DROP FUNCTION IF EXISTS fn_is_password_expired $$
CREATE FUNCTION fn_is_password_expired(p_user_id INT UNSIGNED)
RETURNS TINYINT
NOT DETERMINISTIC
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    DECLARE v_changed DATETIME;
    SELECT last_password_change INTO v_changed FROM users WHERE id = p_user_id;
    IF v_changed IS NULL THEN
        RETURN 0;
    END IF;
    RETURN IF(v_changed < DATE_SUB(NOW(), INTERVAL 90 DAY), 1, 0);
END $$

DROP PROCEDURE IF EXISTS sp_hall_load_report $$
CREATE PROCEDURE sp_hall_load_report(IN p_from DATE, IN p_to DATE)
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    SELECT
        a.hall_number,
        COUNT(DISTINCT a.id) AS activities_count,
        COALESCE(SUM(a.max_capacity), 0) AS capacity_total,
        (SELECT COUNT(*) FROM attendance att
          JOIN activities a2 ON a2.id = att.activity_id
          WHERE a2.hall_number = a.hall_number AND att.status = 'present'
            AND att.visit_date BETWEEN p_from AND p_to) AS visits_count,
        ROUND(
            (SELECT COUNT(*) FROM attendance att
              JOIN activities a3 ON a3.id = att.activity_id
              WHERE a3.hall_number = a.hall_number AND att.status = 'present'
                AND att.visit_date BETWEEN p_from AND p_to)
            / NULLIF(SUM(a.max_capacity), 0) * 100
        ) AS load_percent
    FROM activities a
    WHERE a.status = 'active'
    GROUP BY a.hall_number
    ORDER BY a.hall_number;
END $$

DROP PROCEDURE IF EXISTS sp_schedule_search $$
CREATE PROCEDURE sp_schedule_search(
    IN p_q VARCHAR(100),
    IN p_trainer_id INT,
    IN p_hall INT,
    IN p_day INT,
    IN p_status VARCHAR(16)
)
READS SQL DATA
SQL SECURITY INVOKER
BEGIN
    SELECT
        a.id,
        a.title,
        a.hall_number,
        a.day_of_week,
        a.time_start,
        a.time_end,
        a.max_capacity,
        a.status,
        CONCAT_WS(' ', t.surname, t.name, t.patronymic) AS trainer_fio,
        (SELECT COUNT(*) FROM attendance att
          WHERE att.activity_id = a.id AND att.status = 'present') AS visits_count
    FROM activities a
    JOIN trainers t ON t.id = a.trainer_id
    WHERE (p_q = '' OR a.title LIKE CONCAT('%', p_q, '%')
           OR t.surname LIKE CONCAT('%', p_q, '%') OR t.name LIKE CONCAT('%', p_q, '%'))
      AND (p_trainer_id = 0 OR a.trainer_id = p_trainer_id)
      AND (p_hall = 0 OR a.hall_number = p_hall)
      AND (p_day = 0 OR a.day_of_week = p_day)
      AND (p_status = '' OR a.status = p_status)
    ORDER BY a.day_of_week, a.time_start
    LIMIT 200;
END $$

DROP PROCEDURE IF EXISTS sp_lock_user $$
CREATE PROCEDURE sp_lock_user(IN p_user_id INT, IN p_seconds INT)
MODIFIES SQL DATA
SQL SECURITY INVOKER
BEGIN
    UPDATE users
    SET is_locked = 1,
        lock_until = DATE_ADD(NOW(), INTERVAL p_seconds SECOND)
    WHERE id = p_user_id;
END $$

DELIMITER ;

-- SELECT fn_client_visits_count(1);
-- SELECT fn_subscription_state(2);
-- SELECT id, login, fn_is_password_expired(id) FROM users;
-- CALL sp_hall_load_report('2026-01-01', '2026-12-31');
-- CALL sp_schedule_search('йога', 0, 0, 0, '');
-- CALL sp_lock_user(3, 60);
-- UPDATE users SET is_locked = 0, lock_until = NULL, login_fail_count = 0, code_fail_count = 0 WHERE id = 3;
-- INSERT INTO attendance (subscription_id, activity_id, visit_date, check_in_time, status) VALUES (10, 8, '2026-11-24', '11:00:00', 'present');
-- SELECT visits_used FROM subscriptions WHERE id = 10;
-- DELETE FROM attendance WHERE subscription_id = 10 AND visit_date = '2026-11-24';
-- UPDATE subscriptions SET visits_used = 0 WHERE id = 10;
-- DELETE FROM users WHERE login = 'admin';