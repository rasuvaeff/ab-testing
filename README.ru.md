# rasuvaeff/ab-testing

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing/v)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![Build](https://github.com/rasuvaeff/ab-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing/php)](https://packagist.org/packages/rasuvaeff/ab-testing)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[English version](README.md)

A/B-тесты для PHP без привязки к фреймворку и без SaaS: какой вариант получит
субъект, кто участвует, и события для отчёта — показы, конверсии с суммой,
возвраты. Вариант вычисляется, а не ищется, поэтому один и тот же субъект
получает один и тот же вариант в любом процессе без всякого хранилища.

> **Документация:** [rasuvaeff.github.io/ab-testing](https://rasuvaeff.github.io/ab-testing/), руководство по всему семейству (на английском).
>
> Используете AI-ассистента? В [llms.txt](llms.txt) — компактный API-справочник, который можно передать модели.
> Проекты с Composer-плагином [llm/skills](https://github.com/roxblnfk/skills) дополнительно получают agent-скилл этого пакета в `.agents/skills/` автоматически при установке.

Часть семейства: `rasuvaeff/ab-testing-web` (PSR-15: cookie субъекта и
закрепления, подписанные квитанции), `rasuvaeff/ab-testing-outbox` (события
через транзакционный outbox), `rasuvaeff/ab-testing-clickhouse` (таблицы и запрос
результатов), `rasuvaeff/ab-testing-stats` (вердикт).

## Требования

- PHP 8.3 – 8.6, 64-битный
- `psr/clock` ^1.0
- `psr/log` ^3.0

## Установка

```bash
composer require rasuvaeff/ab-testing
```

## Использование

```php
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\ConfigExperimentProvider;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Tracking\LoggerTracker;

$abTesting = new AbTesting(
    experiments: new ConfigExperimentProvider([
        'checkout' => [
            'variants' => ['control' => 50, 'green' => 50],
            'fallbackVariant' => 'control',
        ],
    ]),
    tracker: new LoggerTracker($logger), // любой логгер PSR-3
);

$assignment = $abTesting->assign('checkout', $userId);

if ($assignment->is('green')) {
    // показать зелёную кнопку
}

$exposure = $abTesting->expose($assignment); // субъект увидел вариант

$abTesting->convert(
    source: $exposure ?? $assignment,
    goal: 'purchase',
    key: $orderId,
    value: new ConversionValue(minor: 129_900, currency: 'RUB'),
    occurredAt: $order->paidAt,
);

$abTesting->refund(
    conversionKey: $orderId,
    refundKey: $refundId,
    value: new ConversionValue(minor: 29_900, currency: 'RUB'),
    occurredAt: $refund->createdAt,
);
```

`assign()` ничего не записывает. `expose()` — отдельный шаг намеренно: вариант,
вычисленный для предзагрузки или для ветки, которую никто не увидел, показом не
является.

| Метод `AbTesting` | Что делает |
|---|---|
| `assign($experiment, $subjectId, $context, $forcedVariant)` | Вариант. Бросает `UnknownExperimentException`. Субъект `null` — запасной вариант либо принудительный, если он передан; ничего не записывается |
| `tryAssign(…)` | То же, `null` — если эксперимента нет: страница может его пережить |
| `expose($assignment)` | Записывает, что вариант показан; `null` — если ничего не записано |
| `convert($source, $goal, $key, $value, $context, $occurredAt)` | Записывает цель по назначению, показу или квитанции |
| `refund($conversionKey, $refundKey, $value, $occurredAt)` | Записывает возврат денег |
| `scoped($store)` | Копия на один запрос: повторный показ записывается один раз |
| `experiments()`, `store()` | `ExperimentRegistry` и переданное хранилище |

Идентификатор субъекта, ключ конверсии и ключ возврата — от 1 до 190 байт
корректного UTF-8, цель — от 1 до 64 байт, и ни в одном из них не может быть
U+0000. Всё остальное — `InvalidArgumentException`, в том числе для выключенного
эксперимента: значение не обрезается.

### Эксперименты

```php
'checkout' => [
    'variants' => ['control' => 90, 'green' => 10],
    'fallbackVariant' => 'control',
    'enabled' => true,          // по умолчанию
    'salt' => 'checkout.2',     // по умолчанию имя
    'targeting' => ['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']],
],
```

| Правило | Почему |
|---|---|
| Имена: `[a-z][a-z0-9_-]*`, не длиннее 64 символов | Хранятся с каждым событием |
| Веса: целые от 0, в сумме 1 … 1 000 000 | Вариант получает долю, равную весу, делённому на сумму. Важны сами числа, а не только соотношение: 1/1 вместо 50/50 сохранит доли, но это другое распределение, и без хранилища около половины субъектов сменят вариант. 0 оставляет вариант для принудительного показа или как запасной |
| Соль: `[A-Za-z0-9._-]`, не длиннее 128 символов | Новая соль распределяет всех заново |
| Неизвестный ключ — ошибка, и в определении, и во встроенном правиле таргетинга | Опечатка в `targeting` или условие под ключом, который правило не читает, открыли бы эксперимент шире задуманного |

Выключенный эксперимент отвечает всем запасным вариантом, в том числе при
принудительном выборе.

Соль, варианты с весами и таргетинг составляют одно распределение,
`Experiment::$allocationId`, а отчёт охватывает одно распределение: изменение
любого из них в идущем тесте начинает сравнение заново, а возврат прежних значений
продолжает прежнее: больше идентификатор ни от чего не зависит. Чтобы начать с нуля,
возьмите новую соль. Вариант с весом 0 тоже
в него входит. Добавление `'qa' => 0` никого не переселит, но отчёт нового
распределения начнётся с нуля, а с хранилищем уже участвующие получат
`carried_over` и в него не войдут. Добавляйте такой вариант до начала теста.

Определения могут приходить откуда угодно: реализуйте `ExperimentProvider`.
`ExperimentRegistry` читает его один раз; долгоживущий воркер вызывает
`$abTesting->experiments()->reset()` между запросами, иначе выключенный в
источнике эксперимент останется включённым до перезапуска воркера.

### Кто участвует

Таргетинг решает, кто попадает в эксперимент, а не какой вариант он получит.
Исключённые получают запасной вариант и в отчёт не входят. Страну и устройство
библиотека не определяет: приложение передаёт то, что знает.

```php
use Rasuvaeff\AbTesting\AssignmentContext;

$assignment = $abTesting->assign('checkout', $userId, new AssignmentContext(
    environment: 'production',
    attributes: ['country' => 'DE', 'device' => 'phone', 'page' => 'cart'],
));
```

| Правило | Подходит, когда |
|---|---|
| `['type' => 'attribute', 'attribute' => 'country', 'value' => 'DE']` | атрибут строго равен значению, включая тип |
| `['type' => 'in', 'attribute' => 'country', 'values' => ['DE', 'AT']]` | это одно из значений |
| `['type' => 'not', 'rule' => […]]` | вложенное правило не подошло, в том числе когда атрибут неизвестен |
| `['type' => 'and', 'rules' => […]]`, `['type' => 'or', 'rules' => […]]` | подошли все вложенные / хотя бы одно |
| `['type' => 'environment', 'values' => ['production']]` | окружение — одно из этих |
| `['type' => 'share', 'salt' => 'checkout', 'from' => 0, 'to' => 1000]` | слот субъекта для этой соли, один из 10 000, попал в диапазон; `to` не входит |

Всё, кроме планшета и телевизора, в корзине, на проде либо для сотрудников:

```php
'targeting' => ['type' => 'and', 'rules' => [
    ['type' => 'attribute', 'attribute' => 'page', 'value' => 'cart'],
    ['type' => 'not', 'rule' => ['type' => 'in', 'attribute' => 'device', 'values' => ['tablet', 'tv']]],
    ['type' => 'or', 'rules' => [
        ['type' => 'environment', 'values' => ['production']],
        ['type' => 'attribute', 'attribute' => 'staff', 'value' => true],
    ]],
]],
```

#### Часть трафика и взаимоисключающие тесты

`share` пускает часть субъектов: 1000 слотов из 10 000 — это 10 %. Правила с одной солью и
непересекающимися диапазонами никогда не пропустят одного и того же субъекта, поэтому два
теста на одной странице можно развести:

```php
'price' => [/* … */ 'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 0, 'to' => 5000]],
'button' => [/* … */ 'targeting' => ['type' => 'share', 'salt' => 'checkout-page', 'from' => 5000, 'to' => 10000]],
```

- Разводите только то, что мешает друг другу. Соли у экспериментов разные, и людей они и
  так делят независимо, а два теста на половине трафика идут примерно вдвое дольше.
- Слот принадлежит id субъекта, а не человеку. У гостя после входа другой id и другой слот:
  он может выйти из одного теста и попасть в другой, и сохранённый вариант этого не меняет.
  Варианты остаются сравнимыми, часть участников теряется. Проводите такие тесты среди
  вошедших либо по браузеру и до, и после входа.
- Диапазон — часть таргетинга, поэтому 10 %, превращённые в 50 %, — новое распределение:
  отчёт начинается заново, а уже участвующие сохраняют свои варианты.
- Случайное пересечение здесь не ошибка: ядро видит один эксперимент за раз.
- Без id субъекта правило не подходит.

Для своего правила реализуйте `TargetingRule` и `RuleDecoder` и передайте
декодер в `new RuleParser($decoder)`.

Устройство — свойство запроса, а не человека: вошедший пользователь получит
вариант на телефоне и запасной на ноутбуке. Для такого эксперимента делайте
субъектом браузер.

Если запоминать некого — посетитель не разрешил cookie, — передайте `null`
вместо субъекта. Он увидит запасной вариант на всех страницах, и ничего не
запишется. Со случайным идентификатором вариант менялся бы на каждой странице, а
каждый просмотр считался бы новым участником.

### Закрепление варианта

Без хранилища вариант зависит от весов, поэтому смена 50/50 на 90/10 переселит
часть тех, кто уже участвует. `AssignmentStore` оставляет их на месте:

| Что меняется | Что с субъектом в хранилище |
|---|---|
| Веса | Остаётся |
| Вариант удалён или его вес стал 0 | Распределяется заново |
| Соль | Распределяется заново |
| Эксперимент выключен или таргетинг перестал подходить | Запасной; вариант вернётся вместе с экспериментом |

Хранилища: `AssignmentCookie` в `ab-testing-web`, база данных в
`yii3-ab-testing-db`, `InMemoryAssignmentStore` для тестов и скриптов.
`TransferableAssignmentStore` умеет ещё и передать варианты посетителя
пользователю, под которым тот вошёл.

`Assignment::$source` говорит, откуда взялся вариант: `computed`, `store` или
`carried_over` — выбран при других весах и сохранён. В отчёт входят только
первые два.

### События

Каждое событие — одна плоская строка: состав в [docs/contract-v1.md](docs/contract-v1.md).

- **`$key` конверсии** — ваш идентификатор того, что произошло, например номер
  заказа. С ним повтор — то же событие с тем же `event_id`; передавайте и тот же
  `$occurredAt`. Сумма требует ключа.
- **Сумма** — целое в минимальных единицах. Берите её из заказа на сервере, а не
  из браузера. Нет суммы — это не ноль.
- **Возврат** называет только заказ. Его оформляют через недели из админки, где
  нет посетителя; сообщайте о каждом возврате, а какие из них относятся к
  эксперименту, выяснит запрос результатов.
- **Атрибуты контекста** не хранятся с событиями, пока не перечислены в
  `new DimensionAllowList('country', 'device')`.

Если цель достигается в следующем запросе, сохраните квитанцию показа. Тогда
конверсия засчитается варианту, который субъект видел, а не тому, который он
получил бы сейчас:

```php
$receipt = $exposure->receipt();
$row = $receipt->toArray();                  // храните вместе с заказом

$abTesting->convert(AssignmentReceipt::fromArray($row), 'purchase', key: $orderId);
```

### Трекеры

| Класс | Что делает |
|---|---|
| `LoggerTracker` | Одна запись PSR-3 на событие: сообщение — тип события, строка под ключом `event` в контексте |
| `CompositeTracker` | Вызывает все трекеры, затем бросает одно `TrackingFailedException` со всеми отказами, а для показа — и с событием, которое записали остальные трекеры (`$recorded`) |
| `FailSafeExposureTracker` | Неудачный показ уходит в лог и не роняет страницу. Отвечает событием, которое записал один из трекеров `CompositeTracker` внутри, и `null`, если не записал никто. Конверсии и возвраты по-прежнему бросают |
| `DeduplicatingExposureTracker` | Записывает показ один раз и на повтор отвечает первым; его добавляет `scoped()` |
| `NullTracker` | Ничего не записывает |

```php
$tracker = new FailSafeExposureTracker(
    new CompositeTracker($outboxTracker, new LoggerTracker($logger)),
    $logger,
);
```

Первым ставьте трекер, который читают отчёты: `CompositeTracker` отвечает
показом первого трекера, который его записал. Если outbox принял показ, а лог
отказал, показ существует: `expose()` вернёт его, у него есть квитанция, и
повтор в том же объекте `scoped()` второй раз не запишется. Отказ логгера самого
`FailSafeExposureTracker` не учитывается.

Внутри открытой транзакции PostgreSQL `FailSafeExposureTracker` не поможет: после
неудачного запроса транзакция уже сломана.

`LoggerTracker` по умолчанию пишет с уровнем `info`. Обработчик, который этот уровень
отбрасывает, отбросит и события, и никто об этом не узнает: настройте уровень канала
или передайте другой в конструктор.

`LoggerTracker` вместе со сборщиком логов — доставка без очереди.
[examples/vector.toml](examples/vector.toml) загружает лог в ClickHouse. Он
читает строку, если это JSON-объект с типом события в `message` и строкой
события под `event` (контекст на верхнем уровне) или под `context.event`
(`JsonFormatter` из Monolog). Любая другая строка того же лога — обычный текст
или другой JSON — пропускается; для другой формы строки поправьте преобразования.

### Один объект на запрос

```php
$abTesting = $shared->scoped($storeOfThisRequest); // или scoped(), чтобы оставить общее хранилище
```

`ab-testing-web` делает это сам.

### Публичный API

| Класс | Описание |
|---|---|
| `AbTesting` | Точка входа |
| `Experiment`, `ExperimentProvider`, `LazyExperimentProvider`, `ConfigExperimentProvider`, `ExperimentRegistry` | Определения и откуда они берутся |
| `Assignment`, `DecisionReason`, `AssignmentSource` | Вариант и почему он такой |
| `AssignmentResolver`, `AssignmentStore`, `TransferableAssignmentStore`, `StoredAssignment`, `InMemoryAssignmentStore` | Решение и то, что его хранит |
| `AssignmentContext`, `DimensionAllowList` | Что видит таргетинг и что можно хранить в аналитике |
| `Targeting\TargetingRule`, `Targeting\RuleParser`, `Targeting\RuleDecoder` | Правила и их запись |
| `Targeting\AttributeRule`, `Targeting\InRule`, `Targeting\NotRule`, `Targeting\AndRule`, `Targeting\OrRule`, `Targeting\EnvironmentRule`, `Targeting\ShareRule` | Встроенные правила |
| `Event\ExposureEvent`, `Event\ConversionEvent`, `Event\RefundEvent`, `Event\ConversionValue`, `Event\AssignmentReceipt` | События |
| `Event\EventType`, `Event\EventSerializer`, `Event\EventIdGenerator`, `Event\Uuid7EventIdGenerator` | Типы сообщений, строки и идентификаторы |
| `Tracking\EventTracker` и трекеры выше | Доставка |
| `SystemClock` | Часы PSR-20 |
| `Exception\InvalidExperimentException`, `Exception\UnknownExperimentException`, `Exception\UnknownVariantException`, `Exception\TrackingFailedException` | Ошибки |

## Безопасность

- Вариант — не секрет: его вычислит любой, кто знает соль и идентификатор. Не
  используйте эксперимент для контроля доступа.
- `$forcedVariant` — для QA. Если брать его из строки запроса, посетитель сможет
  выбрать вариант; принудительные показы в отчёт не входят.
- Квитанция не подписана. Подписывайте её до отправки с сервера: это делает
  `ab-testing-web`.
- Не кладите личные данные в идентификаторы субъектов, ключи конверсий и
  перечисленные атрибуты: они хранятся как есть.

## Примеры

Исполняемые скрипты — в [examples/](examples/).

## Разработка

PHP и Composer на хосте не нужны — запуск в Docker через образ `composer:2`:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Или через Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` и `make mutation` ставят `pcov` внутри контейнера
`composer:2`, потому что в базовом образе нет драйвера покрытия.

## Лицензия

[BSD-3-Clause](LICENSE.md)
