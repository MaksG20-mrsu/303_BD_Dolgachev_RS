<?php

declare(strict_types=1);

require_once __DIR__ . '/data.php';

/**
 * Подсчитывает количество символов в UTF-8 строке без расширения mbstring.
 */
function getUtf8Length(string $text): int
{
    $count = preg_match_all('/./u', $text);
    return $count !== false ? $count : strlen($text);
}

function padUnicodeString(string $text, int $targetLength, bool $alignRight = false): string
{
    $currentLength = getUtf8Length($text);
    if ($currentLength >= $targetLength) {
        return $text;
    }

    $padding = str_repeat(' ', $targetLength - $currentLength);
    return $alignRight ? $padding . $text : $text . $padding;
}

function drawConsoleTable(array $headers, array $rows): void
{
    $widths = [];
    foreach ($headers as $key => $label) {
        $widths[$key] = getUtf8Length($label);
    }

    foreach ($rows as $row) {
        foreach ($headers as $key => $label) {
            $widths[$key] = max($widths[$key], getUtf8Length((string)$row[$key]));
        }
    }

    $makeDivider = static function (string $left, string $mid, string $right) use ($widths): string {
        $parts = [];
        foreach ($widths as $width) {
            $parts[] = str_repeat('═', $width + 2);
        }
        return $left . implode($mid, $parts) . $right . PHP_EOL;
    };

    echo $makeDivider('╔', '╦', '╗');

    $headerCells = [];
    foreach ($headers as $key => $label) {
        $headerCells[] = ' ' . padUnicodeString($label, $widths[$key]) . ' ';
    }
    echo '║' . implode('║', $headerCells) . '║' . PHP_EOL;

    echo $makeDivider('╠', '╬', '╣');

    foreach ($rows as $row) {
        $cells = [];
        foreach ($headers as $key => $label) {
            $isNumeric = ($key === 'master_id' || $key === 'amount');
            $cells[] = ' ' . padUnicodeString((string)$row[$key], $widths[$key], $isNumeric) . ' ';
        }
        echo '║' . implode('║', $cells) . '║' . PHP_EOL;
    }

    echo $makeDivider('╚', '╩', '╝');
}

function readMasterIdFromConsole(array $validIds): ?int
{
    while (true) {
        fwrite(STDOUT, 'Введите номер мастера (Enter — показать всех): ');
        $line = fgets(STDIN);

        if ($line === false) {
            return null;
        }

        $input = trim($line);
        if ($input === '') {
            return null;
        }

        if (ctype_digit($input)) {
            $id = (int)$input;
            if (in_array($id, $validIds, true)) {
                return $id;
            }
        }

        fwrite(STDOUT, 'Ошибка: мастер с таким номером не найден. Доступные номера: ' . implode(', ', $validIds) . PHP_EOL);
    }
}

try {
    $storage = new ServiceStationStorage(__DIR__ . '/service_station.db');
    $masters = $storage->fetchAllMasters();

    if (empty($masters)) {
        fwrite(STDOUT, 'В базе данных нет ни одного мастера.' . PHP_EOL);
        exit(0);
    }

    fwrite(STDOUT, 'Список мастеров:' . PHP_EOL);
    $validMasterIds = [];
    foreach ($masters as $master) {
        $id = (int)$master['id'];
        $validMasterIds[] = $id;
        fwrite(STDOUT, sprintf("  %d — %s\n", $id, $master['full_name']));
    }
    fwrite(STDOUT, PHP_EOL);

    $selectedId = readMasterIdFromConsole($validMasterIds);
    $works = $storage->fetchPerformedServices($selectedId);

    fwrite(STDOUT, PHP_EOL);
    if (empty($works)) {
        fwrite(STDOUT, 'Оказанных услуг по данному запросу не найдено.' . PHP_EOL);
        exit(0);
    }

    $tableRows = array_map(static function (array $work): array {
        return [
            'master_id'    => (string)$work['master_id'],
            'full_name'    => $work['full_name'],
            'work_date'    => $work['work_date'],
            'service_name' => $work['service_name'],
            'amount'       => number_format((float)$work['amount'], 2, '.', ' '),
        ];
    }, $works);

    $tableHeaders = [
        'master_id'    => '№ мастера',
        'full_name'    => 'ФИО',
        'work_date'    => 'Дата работы',
        'service_name' => 'Услуга',
        'amount'       => 'Стоимость',
    ];

    drawConsoleTable($tableHeaders, $tableRows);
} catch (Throwable $e) {
    fwrite(STDERR, 'Ошибка выполнения: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
