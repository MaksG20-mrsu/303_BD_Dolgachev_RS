<?php
declare(strict_types=1);
require_once __DIR__ . '/../app.php';

$pdo = pdo();
$masters = all_masters($pdo);
$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $result = save_schedule($pdo, $_POST);
        $message = $result['message'];
        header('Refresh: 1; url=schedule.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$rows = $pdo->query(
    "SELECT sch.id, m.last_name, m.first_name, sch.weekday, sch.start_time, sch.end_time
     FROM schedules sch
     JOIN masters m ON m.id = sch.master_id
     ORDER BY m.last_name, m.first_name, sch.weekday"
)->fetchAll();

$weekdays = [1 => 'Понедельник', 2 => 'Вторник', 3 => 'Среда', 4 => 'Четверг', 5 => 'Пятница', 6 => 'Суббота', 7 => 'Воскресенье'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>График</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 2rem; line-height: 1.5; }
        form, .box { max-width: 900px; margin-bottom: 1.25rem; padding: 1rem; border: 1px solid #d5d5d5; border-radius: 12px; }
        label { display: block; margin-top: 0.7rem; }
        input, select { width: 100%; padding: 0.45rem 0.55rem; box-sizing: border-box; }
        button { margin-top: 1rem; padding: 0.55rem 0.9rem; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { border: 1px solid #cfcfcf; padding: 0.55rem; vertical-align: top; }
        th { background: #efefef; text-align: left; }
        .ok { color: #0b6b1a; background: #e8f7ea; padding: 0.75rem; border-radius: 8px; }
        .err { color: #8a1f11; background: #fdeceb; padding: 0.75rem; border-radius: 8px; }
    </style>
</head>
<body>
    <p><a href="index.php">← на главную</a></p>
    <h1>Добавление графика работы</h1>

    <?php if ($message): ?><div class="ok"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>

    <form method="post">
        <label>Мастер
            <select name="master_id" required>
                <option value="">— выберите —</option>
                <?php foreach ($masters as $master): ?>
                    <option value="<?= (int)$master['id'] ?>"><?= h($master['last_name'] . ' ' . $master['first_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>День недели
            <select name="weekday" required>
                <option value="">— выберите —</option>
                <?php foreach ($weekdays as $num => $label): ?>
                    <option value="<?= $num ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Начало
            <input type="time" name="start_time" required>
        </label>
        <label>Окончание
            <input type="time" name="end_time" required>
        </label>
        <button type="submit">Сохранить</button>
    </form>

    <div class="box">
        <h2>Список графиков</h2>
        <table>
            <thead>
                <tr><th>ID</th><th>Мастер</th><th>День</th><th>Начало</th><th>Окончание</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= (int)$row['id'] ?></td>
                        <td><?= h($row['last_name'] . ' ' . $row['first_name']) ?></td>
                        <td><?= h($weekdays[(int)$row['weekday']]) ?></td>
                        <td><?= h($row['start_time']) ?></td>
                        <td><?= h($row['end_time']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
