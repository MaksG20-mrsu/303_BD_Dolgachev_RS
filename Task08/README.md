# Task08

## Структура
- `public/index.php` — ссылки на формы.
- `public/master.php` — форма добавления мастера и его услуг.
- `public/schedule.php` — форма добавления графика работы.
- `public/appointment.php` — форма предварительной записи.
- `app.php` — общие функции и подключение к SQLite.
- `data/service_station.sqlite` — база данных.

## Запуск
```bash
cd Task08
php -S localhost:8000 -t public
```

Открыть в браузере:
```text
http://localhost:8000/
```
