<?php

declare(strict_types=1);

require_once __DIR__ . '/data.php';

$storage = new ServiceStationStorage(__DIR__ . '/service_station.db');
$masters = $storage->fetchAllMasters();
$validIds = array_map(static fn(array $row): int => (int)$row['id'], $masters);

$selectedMasterId = null;
$errorMessage = null;

if (isset($_GET['master_id']) && $_GET['master_id'] !== '') {
    $parsedId = filter_input(INPUT_GET, 'master_id', FILTER_VALIDATE_INT);
    if ($parsedId !== false && $parsedId !== null && in_array($parsedId, $validIds, true)) {
        $selectedMasterId = $parsedId;
    } else {
        $errorMessage = 'Указан неверный номер мастера.';
    }
}

$services = $errorMessage === null ? $storage->fetchPerformedServices($selectedMasterId) : [];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги СТО</title>
    <style>
        body {
            font-family: system-ui, -apple-system, sans-serif;
            margin: 2rem auto;
            max-width: 960px;
            padding: 0 1rem;
            color: #222;
        }
        h1 {
            font-size: 1.5rem;
            margin-bottom: 1.2rem;
        }
        .filter-box {
            background: #f5f7fa;
            padding: 1rem;
            border-radius: 6px;
            border: 1px solid #dce1e7;
            margin-bottom: 1.5rem;
        }
        select, button {
            padding: 0.45rem 0.75rem;
            font-size: 0.95rem;
            border-radius: 4px;
            border: 1px solid #bfc7d1;
        }
        button {
            background: #1d6fa5;
            color: #fff;
            border-color: #1d6fa5;
            cursor: pointer;
        }
        button:hover {
            background: #165680;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #d0d7de;
            padding: 0.6rem 0.8rem;
            text-align: left;
        }
        th {
            background: #f0f3f6;
        }
        .text-right {
            text-align: right;
        }
        .error-msg {
            color: #c92a2a;
            background: #fff5f5;
            border: 1px solid #ffc9c9;
            padding: 0.75rem 1rem;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <h1>Перечень услуг, оказанных мастерами СТО</h1>

    <form class="filter-box" method="get" action="index.php">
        <label for="master_id">Выберите мастера:</label>
        <select name="master_id" id="master_id">
            <option value="">Все мастера</option>
            <?php foreach ($masters as $master): ?>
                <?php $id = (int)$master['id']; ?>
                <option value="<?= $id ?>" <?= $selectedMasterId === $id ? 'selected' : '' ?>>
                    <?= $id ?> — <?= htmlspecialchars($master['full_name'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Фильтровать</button>
    </form>

    <?php if ($errorMessage !== null): ?>
        <p class="error-msg"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
    <?php elseif (empty($services)): ?>
        <p>Оказанных услуг не найдено.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>№ мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th class="text-right">Стоимость</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($services as $item): ?>
                    <tr>
                        <td><?= (int)$item['master_id'] ?></td>
                        <td><?= htmlspecialchars($item['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($item['work_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($item['service_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-right"><?= number_format((float)$item['amount'], 2, '.', ' ') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
