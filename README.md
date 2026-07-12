# Notification System

Сервис уведомлений на Laravel: REST API, мультиканальная доставка с повторными попытками и асинхронная генерация отчётов по статистике доставки.

## Возможности

- Создание и отслеживание уведомлений через REST API
- Доставка по нескольким каналам (`email`, `telegram`) с расширяемой архитектурой
- Асинхронная обработка через очередь с retry и exponential backoff
- История уведомлений пользователя с фильтрацией по статусу и каналу
- Генерация JSON-отчётов за произвольный период с атомарной записью файла

## Стек

| Компонент | Версия |
|-----------|--------|
| PHP | 8.3+ (Docker-образ: 8.4) |
| Laravel | 13 |
| MySQL | 8.0 |
| Очередь | database |
| Тесты / качество кода | PHPUnit, PHPStan (level 5), Laravel Pint |

## Требования

- Docker и Docker Compose

## Быстрый старт

```bash
# из корня репозитория
cp src/.env.example src/.env

docker compose run --rm php composer install
docker compose run --rm php php artisan key:generate
docker compose up -d --build
docker compose exec php php artisan migrate
```

Приложение доступно по адресу: http://localhost:8000

### Сервисы Docker Compose

| Сервис | Назначение |
|--------|------------|
| `php` | HTTP-сервер (`php artisan serve`) |
| `queue` | Воркер очереди: доставка уведомлений и генерация отчётов |
| `mysql` | База данных |

### Переменные окружения

**Корень проекта** (`.env`) — настройки Docker Compose:

| Переменная | По умолчанию | Описание |
|------------|--------------|----------|
| `APP_NAME` | `notification` | Префикс имён контейнеров |
| `APP_PORT` | `8000` | Порт приложения на хосте |
| `MYSQL_PORT` | `3306` | Порт MySQL на хосте |
| `MYSQL_*` | — | Учётные данные БД |

**`src/.env`** — настройки Laravel. Ключевые параметры:

| Переменная | По умолчанию | Описание |
|------------|--------------|----------|
| `QUEUE_CONNECTION` | `database` | Драйвер очереди |
| `NOTIFICATION_MAX_ATTEMPTS` | `3` | Макс. попыток доставки уведомления |
| `REPORT_MAX_ATTEMPTS` | `3` | Макс. попыток генерации отчёта |
| `REPORT_SIMULATE_FAILURE` | `false` | Принудительный сбой генерации отчёта (для тестов) |

## API

Базовый путь: `/api`

### Уведомления

#### Создать уведомление

```http
POST /api/notifications
Content-Type: application/json

{
  "user_id": 1,
  "message": "Ваш заказ отправлен",
  "channel": "email"
}
```

Доступные каналы: `email`, `telegram`.

Ответ `201` — уведомление создано. При работающем queue worker статус сразу может стать `sent` или `error`; при database queue — сначала `processing`.

#### Получить статус

```http
GET /api/notifications/{id}
```

#### История пользователя

```http
GET /api/users/{userId}/notifications?status=sent&channel=email&per_page=15
```

| Параметр | Значения |
|----------|----------|
| `status` | `processing`, `sent`, `error` |
| `channel` | `email`, `telegram` |
| `per_page` | 1–100 |

### Отчёты

#### Запросить генерацию отчёта

```http
POST /api/users/{userId}/reports
Content-Type: application/json

{
  "period_from": "2026-07-01",
  "period_to": "2026-07-31"
}
```

Ответ `201` — отчёт поставлен в очередь.

| Поле | Описание |
|------|----------|
| `status` | `processing`, `completed`, `error` |
| `file_path` | Путь к файлу (после `completed`) |
| `error_message` | Текст ошибки (при `error`) |

#### Проверить статус

```http
GET /api/reports/{id}
```

#### Скачать готовый файл

```http
GET /api/reports/{id}/download
```

| Код | Описание |
|-----|----------|
| `200` | JSON-файл (attachment) |
| `409` | Отчёт ещё не готов |
| `404` | Отчёт или файл не найден |

#### Формат отчёта

```json
{
  "user_id": 1,
  "period_from": "2026-07-01T00:00:00+00:00",
  "period_to": "2026-07-31T23:59:59+00:00",
  "generated_at": "2026-07-12T12:00:00+00:00",
  "channels": {
    "email": { "total": 10, "errors": 2 },
    "telegram": { "total": 5, "errors": 1 }
  }
}
```

Файлы сохраняются в `storage/app/private/reports/user_{id}/report_{id}.json`.

## Архитектура

```
API (Controller + FormRequest)
    → NotificationService / ReportService
    → SendNotificationJob / GenerateNotificationReportJob
    → ChannelRegistry → каналы (email, telegram)
    → Storage (local disk) → файлы отчётов
```

### Расширяемость каналов

Каждый канал реализует `NotificationChannelInterface`. Чтобы добавить новый канал:

1. Создать класс в `app/Services/Channels/`
2. Зарегистрировать его в `config/notifications.php`

`NotificationService`, job и контроллер менять не нужно.

### Доставка уведомлений

`SendNotificationJob` обрабатывает доставку асинхронно:

1. При создании — статус `processing`
2. Попытка отправки — инкремент `attempts`
3. Ошибка — retry с backoff `[10, 30, 60]` сек
4. Исчерпание попыток (`NOTIFICATION_MAX_ATTEMPTS`) — статус `error`
5. Успех — статус `sent`

Повторная обработка уже доставленных уведомлений исключена проверкой статуса.

### Генерация отчётов

`GenerateNotificationReportJob`:

1. Запрос — запись в БД со статусом `processing`
2. Агрегация статистики по каналам за период
3. Запись во временный файл `.tmp`, затем атомарный `move` в `.json`
4. Успех — статус `completed`, сохраняется `file_path`
5. Сбой — удаление частичных файлов, статус `error`, retry до `REPORT_MAX_ATTEMPTS`

При сбое в БД остаётся `error`, неполные файлы удаляются. Повторный запрос создаёт новый отчёт.

### Заглушки каналов

Реальная отправка не реализована — каналы пишут в лог. Для тестирования сбоев в тексте сообщения можно использовать маркеры:

| Маркер | Эффект |
|--------|--------|
| `[fail-email]` | Сбой доставки через email |
| `[fail-telegram]` | Сбой доставки через telegram |

## Структура проекта

```
notificationSystem/
├── docker-compose.yml
├── dockerfiles/php/Dockerfile
├── .env                          # настройки Docker Compose
└── src/                          # Laravel-приложение
    ├── app/
    │   ├── Contracts/            # NotificationChannelInterface
    │   ├── Enums/
    │   ├── Http/
    │   ├── Jobs/
    │   ├── Models/
    │   └── Services/
    │       └── Channels/         # email, telegram
    ├── config/
    ├── database/
    ├── routes/api.php
    └── tests/
```

## Разработка

```bash
# тесты
docker compose exec php php artisan test

# статический анализ
docker compose exec php composer analyse

# проверка стиля
docker compose exec php composer lint

# автоформатирование
docker compose exec php composer format
```

