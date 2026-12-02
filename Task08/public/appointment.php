<?php
declare(strict_types=1);
require_once __DIR__ . '/../app.php';

$pdo = pdo();
$services = all_services($pdo);
$selectedServiceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$selectedMasterId = filter_input(INPUT_GET, 'master_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$selectedDate = $_GET['appointment_date'] ?? date('Y-m-d');
$message = null;
$error = null;

$filteredMasters = [];
$slots = [];
if ($selectedServiceId) {
    $filteredMasters = masters_for_service($pdo, $selectedServiceId);
}
if ($selectedServiceId && $selectedMasterId && preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $slots = time_slots($pdo, $selectedMasterId, $selectedServiceId, $selectedDate);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $result = save_appointment($pdo, $_POST);
        $message = $result['message'];
        header('Refresh: 1; url=appointment.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$weekdays = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Запись</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 2rem; line-height: 1.5; }
        form, .box { max-width: 1000px; margin-bottom: 1.25rem; padding: 1rem; border: 1px solid #d5d5d5; border-radius: 12px; }
        label { display: block; margin-top: 0.7rem; }
        input, select { width: 100%; padding: 0.45rem 0.55rem; box-sizing: border-box; }
        button { margin-top: 1rem; padding: 0.55rem 0.9rem; }
        .ok { color: #0b6b1a; background: #e8f7ea; padding: 0.75rem; border-radius: 8px; }
        .err { color: #8a1f11; background: #fdeceb; padding: 0.75rem; border-radius: 8px; }
        .hint { margin-top: 0.6rem; color: #555; }
        .slots { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.5rem; }
        .slot { padding: 0.35rem 0.55rem; border: 1px solid #bbb; border-radius: 999px; background: #f7f7f7; }
        .slot strong { font-weight: 600; }
    </style>
    <script>
        function autoSubmit() { document.getElementById('filterForm').submit(); }
    </script>
</head>
<body>
    <p><a href="index.php">← на главную</a></p>
    <h1>Предварительная запись к мастеру</h1>

    <?php if ($message): ?><div class="ok"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>

    <form id="filterForm" method="get">
        <label>Услуга
            <select name="service_id" onchange="autoSubmit()">
                <option value="">— выберите услугу —</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= (int)$service['id'] ?>" <?php if ($selectedServiceId === (int)$service['id']) { echo 'selected'; } ?>>
                        <?= h($service['name']) ?> (<?= (int)$service['duration_min'] ?> мин.)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Мастер
            <select name="master_id" onchange="autoSubmit()" <?php if (!$selectedServiceId) { echo 'disabled'; } ?>>
                <option value="">— сначала выберите услугу —</option>
                <?php foreach ($filteredMasters as $master): ?>
                    <option value="<?= (int)$master['id'] ?>" <?php if ($selectedMasterId === (int)$master['id']) { echo 'selected'; } ?>>
                        <?= h($master['last_name'] . ' ' . $master['first_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Дата
            <input type="date" name="appointment_date" value="<?= h($selectedDate) ?>" onchange="autoSubmit()" <?php if (!$selectedServiceId || !$selectedMasterId) { echo 'disabled'; } ?>>
        </label>
    </form>

    <?php if ($selectedServiceId && !$filteredMasters): ?>
        <div class="hint">Для выбранной услуги активных мастеров не найдено.</div>
    <?php elseif ($selectedServiceId && $selectedMasterId && $slots): ?>
        <div class="box">
            <h2>Доступное время</h2>
            <div class="slots">
                <?php foreach ($slots as $slot): ?>
                    <div class="slot"><?= h($slot) ?></div>
                <?php endforeach; ?>
            </div>
            <div class="hint">Чтобы сохранить запись, выберите время в форме ниже.</div>
        </div>
    <?php elseif ($selectedServiceId && $selectedMasterId): ?>
        <div class="hint">На выбранную дату свободное время не найдено.</div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="service_id" value="<?= $selectedServiceId ? (int)$selectedServiceId : '' ?>">
        <input type="hidden" name="master_id" value="<?= $selectedMasterId ? (int)$selectedMasterId : '' ?>">
        <input type="hidden" name="appointment_date" value="<?= h($selectedDate) ?>">

        <label>Доступное время
            <select name="start_time" required <?php if (!$slots) { echo 'disabled'; } ?>>
                <option value="">— выберите время —</option>
                <?php foreach ($slots as $slot): ?>
                    <option value="<?= h($slot) ?>"><?= h($slot) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <button type="submit" <?php if (!$slots) { echo 'disabled'; } ?>>Сохранить запись</button>
    </form>
</body>
</html>
