PRAGMA foreign_keys = ON;

DROP VIEW IF EXISTS v_master_salary;
DROP VIEW IF EXISTS v_monthly_revenue;

DROP TRIGGER IF EXISTS trg_appointments_no_overlap_insert;
DROP TRIGGER IF EXISTS trg_appointments_no_overlap_update;
DROP TRIGGER IF EXISTS trg_appointments_after_dismissal_insert;
DROP TRIGGER IF EXISTS trg_appointments_after_dismissal_update;
DROP TRIGGER IF EXISTS trg_works_after_dismissal_insert;
DROP TRIGGER IF EXISTS trg_works_after_dismissal_update;

DROP TABLE IF EXISTS work_items;
DROP TABLE IF EXISTS appointment_services;
DROP TABLE IF EXISTS works;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS master_schedules;
DROP TABLE IF EXISTS cars;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS masters;

-- Сотрудники станции. Увольнение фиксируется датой dismissal_date,
-- а сам сотрудник из базы не удаляется, чтобы сохранить историю.
CREATE TABLE masters (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    last_name       TEXT NOT NULL,
    first_name      TEXT NOT NULL,
    middle_name     TEXT,
    phone           TEXT UNIQUE,
    hire_date       TEXT NOT NULL DEFAULT (date('now')),
    dismissal_date  TEXT,
    percent         REAL NOT NULL DEFAULT 30
                      CHECK (percent >= 0 AND percent <= 100),
    CHECK (dismissal_date IS NULL OR dismissal_date >= hire_date)
);

-- Индивидуальный график мастера по дням недели.
CREATE TABLE master_schedules (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id   INTEGER NOT NULL,
    weekday     INTEGER NOT NULL CHECK (weekday BETWEEN 1 AND 7),
    start_time  TEXT NOT NULL,   -- HH:MM
    end_time    TEXT NOT NULL,   -- HH:MM
    CHECK (end_time > start_time),
    UNIQUE (master_id, weekday),
    FOREIGN KEY (master_id) REFERENCES masters(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
);

-- Справочник услуг станции.
CREATE TABLE services (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT NOT NULL UNIQUE,
    duration_min  INTEGER NOT NULL CHECK (duration_min > 0),
    price         REAL NOT NULL CHECK (price >= 0)
);

-- Клиенты.
CREATE TABLE clients (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name  TEXT NOT NULL,
    phone      TEXT NOT NULL UNIQUE
);

-- Автомобили клиентов.
CREATE TABLE cars (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id   INTEGER NOT NULL,
    plate       TEXT NOT NULL UNIQUE,
    model       TEXT NOT NULL,
    year        INTEGER CHECK (year BETWEEN 1950 AND 2100),
    FOREIGN KEY (client_id) REFERENCES clients(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
);

-- Предварительная запись к мастеру.
CREATE TABLE appointments (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id   INTEGER NOT NULL,
    client_id   INTEGER NOT NULL,
    car_id      INTEGER NOT NULL,
    start_time  TEXT NOT NULL,   -- YYYY-MM-DD HH:MM
    end_time    TEXT NOT NULL,   -- YYYY-MM-DD HH:MM
    status      TEXT NOT NULL DEFAULT 'planned'
                CHECK (status IN ('planned', 'done', 'cancelled')),
    note        TEXT,
    CHECK (end_time > start_time),
    FOREIGN KEY (master_id) REFERENCES masters(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (client_id) REFERENCES clients(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (car_id) REFERENCES cars(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
);

-- Услуги, выбранные в конкретной записи.
CREATE TABLE appointment_services (
    appointment_id  INTEGER NOT NULL,
    service_id      INTEGER NOT NULL,
    quantity        INTEGER NOT NULL DEFAULT 1 CHECK (quantity > 0),
    PRIMARY KEY (appointment_id, service_id),
    FOREIGN KEY (appointment_id) REFERENCES appointments(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
);

-- Выполненные работы.
CREATE TABLE works (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id       INTEGER NOT NULL,
    client_id       INTEGER NOT NULL,
    car_id          INTEGER NOT NULL,
    service_id      INTEGER NOT NULL,
    appointment_id  INTEGER,
    work_date       TEXT NOT NULL DEFAULT (date('now')),
    amount          REAL NOT NULL CHECK (amount >= 0),
    comment         TEXT,
    FOREIGN KEY (master_id) REFERENCES masters(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (client_id) REFERENCES clients(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (car_id) REFERENCES cars(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    FOREIGN KEY (appointment_id) REFERENCES appointments(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
);

-- Запрет пересечения записей у одного мастера.
CREATE TRIGGER trg_appointments_no_overlap_insert
BEFORE INSERT ON appointments
WHEN NEW.status <> 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Мастер занят в это время')
    WHERE EXISTS (
        SELECT 1
        FROM appointments a
        WHERE a.master_id = NEW.master_id
          AND a.status <> 'cancelled'
          AND a.start_time < NEW.end_time
          AND a.end_time > NEW.start_time
    );
END;

CREATE TRIGGER trg_appointments_no_overlap_update
BEFORE UPDATE ON appointments
WHEN NEW.status <> 'cancelled'
BEGIN
    SELECT RAISE(ABORT, 'Мастер занят в это время')
    WHERE EXISTS (
        SELECT 1
        FROM appointments a
        WHERE a.master_id = NEW.master_id
          AND a.id <> NEW.id
          AND a.status <> 'cancelled'
          AND a.start_time < NEW.end_time
          AND a.end_time > NEW.start_time
    );
END;

-- Нельзя записать клиента к мастеру после даты увольнения.
CREATE TRIGGER trg_appointments_after_dismissal_insert
BEFORE INSERT ON appointments
WHEN EXISTS (
    SELECT 1
    FROM masters m
    WHERE m.id = NEW.master_id
      AND m.dismissal_date IS NOT NULL
      AND date(NEW.start_time) > m.dismissal_date
)
BEGIN
    SELECT RAISE(ABORT, 'Мастер уже уволен');
END;

CREATE TRIGGER trg_appointments_after_dismissal_update
BEFORE UPDATE ON appointments
WHEN EXISTS (
    SELECT 1
    FROM masters m
    WHERE m.id = NEW.master_id
      AND m.dismissal_date IS NOT NULL
      AND date(NEW.start_time) > m.dismissal_date
)
BEGIN
    SELECT RAISE(ABORT, 'Мастер уже уволен');
END;

-- Работы уволенного мастера можно хранить, но только за даты его работы.
CREATE TRIGGER trg_works_after_dismissal_insert
BEFORE INSERT ON works
WHEN EXISTS (
    SELECT 1
    FROM masters m
    WHERE m.id = NEW.master_id
      AND m.dismissal_date IS NOT NULL
      AND date(NEW.work_date) > m.dismissal_date
)
BEGIN
    SELECT RAISE(ABORT, 'Работа после увольнения мастера невозможна');
END;

CREATE TRIGGER trg_works_after_dismissal_update
BEFORE UPDATE ON works
WHEN EXISTS (
    SELECT 1
    FROM masters m
    WHERE m.id = NEW.master_id
      AND m.dismissal_date IS NOT NULL
      AND date(NEW.work_date) > m.dismissal_date
)
BEGIN
    SELECT RAISE(ABORT, 'Работа после увольнения мастера невозможна');
END;

-- ===== Представления для отчётности =====

CREATE VIEW v_master_salary AS
SELECT
    m.id AS master_id,
    m.last_name || ' ' || m.first_name || COALESCE(' ' || m.middle_name, '') AS master_name,
    m.percent,
    m.dismissal_date,
    COALESCE(SUM(w.amount), 0) AS total_revenue,
    ROUND(COALESCE(SUM(w.amount), 0) * m.percent / 100.0, 2) AS salary_amount
FROM masters m
LEFT JOIN works w ON w.master_id = m.id
GROUP BY m.id;

CREATE VIEW v_monthly_revenue AS
SELECT
    m.id AS master_id,
    m.last_name || ' ' || m.first_name AS master_name,
    strftime('%Y-%m', w.work_date) AS month,
    COUNT(*) AS works_count,
    SUM(w.amount) AS revenue,
    ROUND(SUM(w.amount) * m.percent / 100.0, 2) AS salary_amount
FROM works w
JOIN masters m ON m.id = w.master_id
GROUP BY m.id, strftime('%Y-%m', w.work_date);

-- ===== Тестовые данные =====

INSERT INTO masters (last_name, first_name, middle_name, phone, hire_date, dismissal_date, percent) VALUES
    ('Орлов',   'Андрей', 'Сергеевич', '+79010000001', '2024-02-12', NULL,         35),
    ('Волкова', 'Ирина',  'Павловна',   '+79010000002', '2023-08-01', NULL,         30),
    ('Никитин', 'Дмитрий','Олегович',   '+79010000003', '2021-04-15', '2026-09-30', 25);

INSERT INTO master_schedules (master_id, weekday, start_time, end_time) VALUES
    (1, 1, '09:00', '18:00'),
    (1, 2, '09:00', '18:00'),
    (1, 3, '09:00', '18:00'),
    (1, 4, '09:00', '18:00'),
    (1, 5, '09:00', '18:00'),
    (2, 2, '10:00', '19:00'),
    (2, 3, '10:00', '19:00'),
    (2, 4, '10:00', '19:00'),
    (2, 5, '10:00', '19:00'),
    (2, 6, '10:00', '17:00'),
    (3, 1, '11:00', '17:00'),
    (3, 2, '11:00', '17:00'),
    (3, 3, '11:00', '17:00'),
    (3, 4, '11:00', '17:00');

INSERT INTO services (name, duration_min, price) VALUES
    ('Замена масла и фильтра',         40, 1800),
    ('Диагностика ходовой части',      60, 2500),
    ('Замена тормозных колодок',       90, 4200),
    ('Шиномонтаж и балансировка',      50, 2600),
    ('Замена свечей зажигания',        45, 2100),
    ('Компьютерная диагностика',       30, 1700);

INSERT INTO clients (full_name, phone) VALUES
    ('Павлов Артём Игоревич',   '+79150000001'),
    ('Фёдорова Мария Сергеевна', '+79150000002'),
    ('Крылов Денис Андреевич',   '+79150000003');

INSERT INTO cars (client_id, plate, model, year) VALUES
    (1, 'А101АА77', 'Toyota Corolla', 2018),
    (2, 'К202КК99', 'Kia Rio',        2020),
    (3, 'М303ММ78', 'Skoda Octavia',  2017);

INSERT INTO appointments (master_id, client_id, car_id, start_time, end_time, status, note) VALUES
    (1, 1, 1, '2026-11-18 09:00', '2026-11-18 10:20', 'done',     'ТО после пробега'),
    (2, 2, 2, '2026-11-19 12:00', '2026-11-19 13:00', 'planned',   'Первичный осмотр'),
    (1, 3, 3, '2026-11-20 15:00', '2026-11-20 16:30', 'cancelled', 'Клиент перенёс визит');

INSERT INTO appointment_services (appointment_id, service_id, quantity) VALUES
    (1, 1, 1),
    (1, 6, 1),
    (2, 2, 1),
    (2, 5, 1);

INSERT INTO works (master_id, client_id, car_id, service_id, appointment_id, work_date, amount, comment) VALUES
    (1, 1, 1, 1, 1, '2026-11-18', 1800, 'Замена масла по записи'),
    (1, 1, 1, 6, 1, '2026-11-18', 1700, 'Компьютерная диагностика'),
    (2, 2, 2, 2, 2, '2026-11-19', 2500, 'Проверка подвески'),
    (2, 2, 2, 5, 2, '2026-11-19', 2100, 'Замена свечей'),
    (3, 3, 3, 4, NULL, '2026-09-10', 2600, 'Шиномонтаж до увольнения'),
    (3, 3, 3, 6, NULL, '2026-09-20', 1700, 'Диагностика до даты увольнения');
