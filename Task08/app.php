<?php
declare(strict_types=1);

function app_root(): string
{
    return dirname(__DIR__);
}

function db_path(): string
{
    return __DIR__ . '/data/service_station.sqlite';
}

function pdo(): PDO
{
    $path = db_path();
    if (!is_file($path)) {
        throw new RuntimeException('Не найден файл базы данных: ' . $path);
    }

    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function masters_with_services(PDO $pdo): array
{
    $sql = "
        SELECT
            m.id,
            m.last_name,
            m.first_name,
            m.phone,
            m.hire_date,
            m.dismissal_date,
            m.percent,
            GROUP_CONCAT(s.name, ', ') AS services
        FROM masters AS m
        LEFT JOIN master_services AS ms ON ms.master_id = m.id
        LEFT JOIN services AS s ON s.id = ms.service_id
        GROUP BY m.id
        ORDER BY m.last_name, m.first_name, m.id
    ";
    return $pdo->query($sql)->fetchAll();
}

function all_services(PDO $pdo): array
{
    return $pdo->query('SELECT id, name, duration_min, price FROM services ORDER BY name')->fetchAll();
}

function all_masters(PDO $pdo): array
{
    return $pdo->query("SELECT id, last_name, first_name, dismissal_date FROM masters ORDER BY last_name, first_name, id")->fetchAll();
}

function masters_for_service(PDO $pdo, int $serviceId): array
{
    $stmt = $pdo->prepare(
        "SELECT m.id, m.last_name, m.first_name
         FROM masters m
         JOIN master_services ms ON ms.master_id = m.id
         WHERE ms.service_id = :service_id
           AND m.dismissal_date IS NULL
         ORDER BY m.last_name, m.first_name, m.id"
    );
    $stmt->execute([':service_id' => $serviceId]);
    return $stmt->fetchAll();
}

function service_by_id(PDO $pdo, int $serviceId): ?array
{
    $stmt = $pdo->prepare('SELECT id, name, duration_min, price FROM services WHERE id = :id');
    $stmt->execute([':id' => $serviceId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function master_by_id(PDO $pdo, int $masterId): ?array
{
    $stmt = $pdo->prepare('SELECT id, last_name, first_name FROM masters WHERE id = :id');
    $stmt->execute([':id' => $masterId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function schedule_for_day(PDO $pdo, int $masterId, int $weekday): ?array
{
    $stmt = $pdo->prepare(
        'SELECT start_time, end_time FROM schedules WHERE master_id = :master_id AND weekday = :weekday LIMIT 1'
    );
    $stmt->execute([':master_id' => $masterId, ':weekday' => $weekday]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function existing_appointments(PDO $pdo, int $masterId, string $date): array
{
    $stmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM appointments
         WHERE master_id = :master_id
           AND appointment_date = :appointment_date
           AND status <> 'cancelled'
         ORDER BY start_time"
    );
    $stmt->execute([':master_id' => $masterId, ':appointment_date' => $date]);
    return $stmt->fetchAll();
}

function time_slots(PDO $pdo, int $masterId, int $serviceId, string $date): array
{
    $service = service_by_id($pdo, $serviceId);
    if (!$service) {
        return [];
    }

    $weekday = (int)(new DateTimeImmutable($date))->format('N');
    $schedule = schedule_for_day($pdo, $masterId, $weekday);
    if (!$schedule) {
        return [];
    }

    $start = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $schedule['start_time']);
    $end = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $schedule['end_time']);
    if (!$start || !$end) {
        return [];
    }

    $duration = new DateInterval('PT' . (int)$service['duration_min'] . 'M');
    $step = new DateInterval('PT30M');
    $busy = existing_appointments($pdo, $masterId, $date);

    $slots = [];
    for ($cursor = $start; $cursor < $end; $cursor = $cursor->add($step)) {
        $slotEnd = $cursor->add($duration);
        if ($slotEnd > $end) {
            break;
        }

        $slotStartStr = $cursor->format('H:i');
        $slotEndStr = $slotEnd->format('H:i');
        $overlap = false;

        foreach ($busy as $appointment) {
            if ($slotStartStr < $appointment['end_time'] && $slotEndStr > $appointment['start_time']) {
                $overlap = true;
                break;
            }
        }

        if (!$overlap) {
            $slots[] = $slotStartStr;
        }
    }

    return $slots;
}

function save_master(PDO $pdo, array $post): array
{
    $lastName = trim((string)($post['last_name'] ?? ''));
    $firstName = trim((string)($post['first_name'] ?? ''));
    $phone = trim((string)($post['phone'] ?? ''));
    $hireDate = trim((string)($post['hire_date'] ?? ''));
    $dismissalDate = trim((string)($post['dismissal_date'] ?? ''));
    $percent = (int)($post['percent'] ?? 0);
    $services = $post['services'] ?? [];

    if ($lastName === '' || $firstName === '' || $hireDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireDate)) {
        throw new RuntimeException('Заполните фамилию, имя и корректную дату приема на работу.');
    }
    if ($phone === '') {
        throw new RuntimeException('Укажите телефон.');
    }
    if ($percent < 0 || $percent > 100) {
        throw new RuntimeException('Процент должен быть от 0 до 100.');
    }
    if ($dismissalDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dismissalDate)) {
        throw new RuntimeException('Дата увольнения указана некорректно.');
    }
    if (!is_array($services) || $services === []) {
        throw new RuntimeException('Выберите хотя бы одну услугу.');
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO masters (last_name, first_name, phone, hire_date, dismissal_date, percent)
             VALUES (:last_name, :first_name, :phone, :hire_date, :dismissal_date, :percent)'
        );
        $stmt->execute([
            ':last_name' => $lastName,
            ':first_name' => $firstName,
            ':phone' => $phone,
            ':hire_date' => $hireDate,
            ':dismissal_date' => $dismissalDate !== '' ? $dismissalDate : null,
            ':percent' => $percent,
        ]);
        $masterId = (int)$pdo->lastInsertId();

        $rel = $pdo->prepare('INSERT INTO master_services (master_id, service_id) VALUES (:master_id, :service_id)');
        foreach ($services as $serviceId) {
            if (!ctype_digit((string)$serviceId)) {
                continue;
            }
            $rel->execute([
                ':master_id' => $masterId,
                ':service_id' => (int)$serviceId,
            ]);
        }

        $pdo->commit();
        return ['ok' => true, 'message' => 'Мастер сохранен.'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function save_schedule(PDO $pdo, array $post): array
{
    $masterId = (int)($post['master_id'] ?? 0);
    $weekday = (int)($post['weekday'] ?? 0);
    $startTime = trim((string)($post['start_time'] ?? ''));
    $endTime = trim((string)($post['end_time'] ?? ''));

    if ($masterId <= 0 || $weekday < 1 || $weekday > 7) {
        throw new RuntimeException('Выберите мастера и день недели.');
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime) || $startTime >= $endTime) {
        throw new RuntimeException('Укажите корректный интервал времени.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO schedules (master_id, weekday, start_time, end_time)
         VALUES (:master_id, :weekday, :start_time, :end_time)'
    );
    $stmt->execute([
        ':master_id' => $masterId,
        ':weekday' => $weekday,
        ':start_time' => $startTime,
        ':end_time' => $endTime,
    ]);

    return ['ok' => true, 'message' => 'График сохранен.'];
}

function save_appointment(PDO $pdo, array $post): array
{
    $serviceId = (int)($post['service_id'] ?? 0);
    $masterId = (int)($post['master_id'] ?? 0);
    $date = trim((string)($post['appointment_date'] ?? ''));
    $time = trim((string)($post['start_time'] ?? ''));

    if ($serviceId <= 0 || $masterId <= 0) {
        throw new RuntimeException('Выберите услугу и мастера.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new RuntimeException('Укажите корректную дату записи.');
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        throw new RuntimeException('Выберите доступное время.');
    }

    $service = service_by_id($pdo, $serviceId);
    $master = master_by_id($pdo, $masterId);
    if (!$service || !$master) {
        throw new RuntimeException('Услуга или мастер не найдены.');
    }

    $allowedMasters = masters_for_service($pdo, $serviceId);
    $allowedIds = array_map(static fn(array $m): int => (int)$m['id'], $allowedMasters);
    if (!in_array($masterId, $allowedIds, true)) {
        throw new RuntimeException('Выбранный мастер не оказывает эту услугу.');
    }

    $slots = time_slots($pdo, $masterId, $serviceId, $date);
    if (!in_array($time, $slots, true)) {
        throw new RuntimeException('Выбранное время недоступно.');
    }

    $start = $date . ' ' . $time;
    $end = (new DateTimeImmutable($start))->add(new DateInterval('PT' . (int)$service['duration_min'] . 'M'))->format('Y-m-d H:i');

    $stmt = $pdo->prepare(
        'INSERT INTO appointments (master_id, service_id, appointment_date, start_time, end_time, status)
         VALUES (:master_id, :service_id, :appointment_date, :start_time, :end_time, :status)'
    );
    $stmt->execute([
        ':master_id' => $masterId,
        ':service_id' => $serviceId,
        ':appointment_date' => $date,
        ':start_time' => $time,
        ':end_time' => substr($end, 11),
        ':status' => 'planned',
    ]);

    return ['ok' => true, 'message' => 'Запись сохранена.'];
}
