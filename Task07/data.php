<?php

declare(strict_types=1);

class ServiceStationStorage
{
    private PDO $pdo;

    public function __construct(string $databaseFile)
    {
        if (!file_exists($databaseFile)) {
            throw new RuntimeException("Файл БД не найден: {$databaseFile}");
        }

        $this->pdo = new PDO('sqlite:' . $databaseFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $this->pdo->exec('PRAGMA foreign_keys = ON;');
    }

    public function fetchAllMasters(): array
    {
        $sql = "
            SELECT 
                id, 
                last_name || ' ' || first_name || COALESCE(' ' || middle_name, '') AS full_name
            FROM masters
            ORDER BY last_name ASC, first_name ASC, middle_name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function fetchPerformedServices(?int $masterId = null): array
    {
        $sql = "
            SELECT 
                m.id AS master_id,
                m.last_name || ' ' || m.first_name || COALESCE(' ' || m.middle_name, '') AS full_name,
                w.work_date,
                s.name AS service_name,
                w.amount
            FROM works AS w
            INNER JOIN masters AS m ON m.id = w.master_id
            INNER JOIN services AS s ON s.id = w.service_id
        ";

        $params = [];
        if ($masterId !== null) {
            $sql .= ' WHERE m.id = :master_id';
            $params[':master_id'] = $masterId;
        }

        $sql .= ' ORDER BY m.last_name ASC, w.work_date ASC, w.id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }
}
