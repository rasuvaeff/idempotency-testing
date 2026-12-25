# rasuvaeff/idempotency-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/idempotency-testing/v/stable)](https://packagist.org/packages/rasuvaeff/idempotency-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/idempotency-testing/downloads)](https://packagist.org/packages/rasuvaeff/idempotency-testing)
[![Build](https://github.com/rasuvaeff/idempotency-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/idempotency-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/idempotency-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/idempotency-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/idempotency-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/idempotency-testing)
[![License](https://poser.pugx.org/rasuvaeff/idempotency-testing/license)](https://packagist.org/packages/rasuvaeff/idempotency-testing)

[English version](README.md)

Контрактные проверки для хранилищ [`rasuvaeff/idempotency`](https://github.com/rasuvaeff/idempotency):
37 именованных сценариев показывают, делает ли ваш `IdempotencyStorage` то,
на что рассчитывает middleware. Тестовый фреймворк не нужен.

> Пользуетесь AI-ассистентом? В [llms.txt](llms.txt) лежит компактный справочник по API.

## Требования

- PHP 8.3+
- `rasuvaeff/idempotency` ^1.0
- `psr/clock` ^1.0

## Установка

```bash
composer require --dev rasuvaeff/idempotency-testing
```

## Использование

Сценарий получает фабрику **пустого** хранилища и бросает
`ContractViolationException`, если хранилище отвечает не так, как требует
контракт. Передайте сценарии в data provider и возьмите те группы, под
которые подходит ваше хранилище.

Testo:

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\IdempotencyTesting\StorageContract;
use Rasuvaeff\IdempotencyTesting\StorageScenario;
use Testo\Assert\ExpectNoAssertions;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
final class MyStorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('scenarios')]
    public function meetsTheContract(StorageScenario $scenario): void
    {
        $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage(
            $this->emptyDatabase(),
            $clock,
            claimTtlSeconds: StorageContract::CLAIM_TTL_SECONDS,
        ));
    }

    public static function scenarios(): iterable
    {
        $scenarios = [
            ...StorageContract::scenarios(),
            ...StorageContract::expiryScenarios(),
            ...StorageContract::takeoverScenarios(),
            ...StorageContract::fingerprintScenarios(),
            ...StorageContract::deadlineScenarios(),
        ];

        foreach ($scenarios as $name => $scenario) {
            yield $name => [$scenario];
        }
    }
}
```

PHPUnit:

```php
#[DataProvider('scenarios')]
#[DoesNotPerformAssertions]
public function testMeetsTheContract(StorageScenario $scenario): void
{
    $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock, claimTtlSeconds: 60));
}
```

Нарушение называет шаг, ожидаемое значение и ответ хранилища:

```text
store() by a claim that was taken over: expected false, got true
```

### Какие группы запускать

| Группа | Сценариев | Запускать, когда хранилище |
|---|---|---|
| `StorageContract::scenarios()` | 22 | всегда: время здесь не двигается |
| `StorageContract::expiryScenarios()` | 4 | снимает записи по часам, которые ему передали |
| `StorageContract::takeoverScenarios()` | 7 | снимает захваты по часам, которые ему передали |
| `StorageContract::fingerprintScenarios()` | 2 | реализует `ClaimedFingerprintProvider` |
| `StorageContract::deadlineScenarios()` | 2 | реализует `ClaimedDeadlineProvider` и читает переданные часы |

Хранилище, которое отдаёт истечение своему бэкенду, например TTL ключа в
Redis, не может пройти две группы про истечение: часы сценария до бэкенда не
дотягиваются. Истечение там проверяется собственными тестами бэкенда.

### Что обязана делать фабрика

| Требование | Почему |
|---|---|
| Вернуть пустое хранилище | каждый сценарий начинает с пустого хранилища; очистите таблицу или создайте новую базу в фабрике |
| Читать время из переданных часов | группы про истечение, перехват и срок двигают эти часы вручную |
| Задать срок захвата `StorageContract::CLAIM_TTL_SECONDS` (60) | группы про перехват и срок расставляют свои моменты вокруг него |
| Выключить случайную уборку | уборка, сработавшая случайно, делает один прогон непохожим на другой |

### API

| Элемент | Назначение |
|---|---|
| `StorageContract::scenarios()` и четыре метода групп | `array<имя, StorageScenario>` |
| `StorageContract::CLAIM_TTL_SECONDS` | срок захвата, которого ждут группы про перехват и срок |
| `StorageScenario::$name` | имя сценария, совпадает с ключом массива |
| `StorageScenario::run(Closure $factory)` | `Closure(ClockInterface): IdempotencyStorage` |
| `ContractViolationException` | что бросает проваленная проверка |

### Что проверяется

| Группа | Сценарии |
|---|---|
| Захват | у неизвестного ключа нет записи; захват несёт свой ключ и отпечаток; захваченный ключ не захватывается дважды; у захвата в работе нет записи; `release()` освобождает ключ и срабатывает один раз; ключи не делят захваты; ключи, отличающиеся только регистром, это разные ключи; у каждого захвата свой токен |
| Записи | читаются без изменений, включая повторяющиеся заголовки; пустой ответ; двоичное тело; тело больше 64 КиБ; завершённый ключ не захватывается снова; `release()` после `store()` не трогает запись; захват завершается один раз; запись другого ключа или другого запроса отклоняется |
| Старая квитанция | `store()` после `release()` пишет в свободный ключ; квитанция, чей захват отпущен и взят заново, не может ни отпустить, ни перезаписать новый захват или его запись |
| Истечение | запись отдаётся, пока не истекла, затем её нет и ключ можно захватить снова; другие ключи не затронуты |
| Перехват | захват держится до своего срока; после срока ключ перехватывается; опоздавшие `store()` и `release()` ничего не меняют; опоздавший `store()` проходит, если ключ никто не взял; другие ключи не затронуты |
| Возможности | `claimedFingerprint()` и `claimedDeadline()` отвечают только для захвата в работе |

### Что не проверяется

- Два процесса, захватывающие один ключ в один момент.
- Как и когда бэкенд удаляет истёкшие строки.
- Точный момент истечения: сценарии смотрят за секунду до и через секунду
  после, поэтому хранилище может округлять внутри этой секунды.

Это остаётся собственным интеграционным тестам бэкенда.

## Безопасность

Сценарии свободно пишут и удаляют. Запускайте их на тестовой базе или на
хранилище в памяти и никогда на таблице с настоящими ключами.

## Примеры

Исполняемые скрипты лежат в [`examples/`](examples/).

## Разработка

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
