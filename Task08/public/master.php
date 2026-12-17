<?php
declare(strict_types=1);
require_once __DIR__ . '/../app.php';

$pdo = pdo();
$services = all_services($pdo);
$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $result = save_master($pdo, $_POST);
        $message = $result['message'];
        header('Refresh: 1; url=master.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$masters = masters_with_services($pdo);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мастера</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 2rem; line-height: 1.5; }
        form, .box { max-width: 900px; margin-bottom: 1.25rem; padding: 1rem; border: 1px solid #d5d5d5; border-radius: 12px; }
        label { display: block; margin-top: 0.7rem; }
        input, select { width: 100%; padding: 0.45rem 0.55rem; box-sizing: border-box; }
        .checks { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.5rem; margin-top: 0.5rem; }
        .checks label { display: flex; gap: 0.5rem; align-items: center; margin: 0; }
        .checks input { width: auto; }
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
    <h1>Добавление мастера</h1>

    <?php if ($message): ?><div class="ok"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>

    <form method="post">
        <label>Фамилия
            <input type="text" name="last_name" required>
        </label>
        <label>Имя
            <input type="text" name="first_name" required>
        </label>
        <label>Телефон
            <input type="text" name="phone" required>
        </label>
        <label>Дата приема
            <input type="date" name="hire_date" required>
        </label>
        <label>Дата увольнения
            <input type="date" name="dismissal_date">
        </label>
        <label>Процент от выручки
            <input type="number" name="percent" min="0" max="100" value="30" required>
        </label>
        <div style="margin-top:0.75rem;"><strong>Услуги мастера</strong></div>
        <div class="checks">
            <?php foreach ($services as $service): ?>
                <label>
                    <input type="checkbox" name="services[]" value="<?= (int)$service['id'] ?>">
                    <?= h($service['name']) ?>
                </label>
            <?php endforeach; ?>
        </div>
        <button type="submit">Сохранить</button>
    </form>

    <div class="box">
        <h2>Список мастеров</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th><th>ФИО</th><th>Телефон</th><th>Прием</th><th>Увольнение</th><th>%</th><th>Услуги</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($masters as $master): ?>
                    <tr>
                        <td><?= (int)$master['id'] ?></td>
                        <td><?= h($master['last_name'] . ' ' . $master['first_name']) ?></td>
                        <td><?= h($master['phone'] ?? '') ?></td>
                        <td><?= h($master['hire_date'] ?? '') ?></td>
                        <td><?= h($master['dismissal_date'] ?? '') ?></td>
                        <td><?= h((string)$master['percent']) ?></td>
                        <td><?= h($master['services'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
