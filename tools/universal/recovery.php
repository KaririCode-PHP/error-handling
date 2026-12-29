<?php

declare(strict_types=1);

use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\ErrorHandling\Contract\Reporter;
use KaririCode\ErrorHandling\ErrorHandler;
use KaririCode\ErrorHandling\Incident;
use KaririCode\Exception\Category;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Idempotency\Enum\Outcome;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use Psr\Clock\ClockInterface;

require $argv[1];

function expectState(bool $ok, string $reason): void
{
    if (!$ok) {
        throw new LogicException($reason);
    }
}

final class LostReply extends RuntimeException implements DeadlineExceeded {}

final class TimeoutReporter implements Reporter
{
    public int $reports = 0;

    public function report(Incident $incident): void
    {
        ++$this->reports;
        fwrite(STDERR, $incident->failure->category->value . ' ' . $incident->correlationId . PHP_EOL);
    }
}

final readonly class BatchClock implements ClockInterface
{
    public function __construct(private int $offset) {}

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . (1700000000 + $this->offset));
    }
}

[, , $directory, $phase] = $argv;
$offset = match ($phase) {
    'submit' => 0,
    'pending' => 1,
    'recover' => 61,
    'replay' => 62,
};
$db = new PDO("sqlite:$directory/claims.sqlite");
// Independent durable ledger stands in for the remote provider. No uniqueness
// constraint hides a duplicate invocation. Never include it in the claim transaction.
$ledger = new PDO("sqlite:$directory/provider.sqlite");
if ($phase === 'submit') {
    $db->exec(PdoStore::createTable('sqlite'));
    $ledger->exec('CREATE TABLE effects (item TEXT, receipt TEXT)');
}
$store = new PdoStore($db, clock: new BatchClock($offset));
$keys = new Idempotency($store);
$begin = static fn(string $item, string $scope = 'tenant-a', string $amount = '4990'): Claim =>
    $store->transactional(static fn() => $keys->begin(key: new IdempotencyKey($item), fingerprint: $amount, scope: $scope));
if ($phase === 'submit') {
    $sink = new TimeoutReporter();
    $net = new ErrorHandler(reporter: $sink, correlate: static fn() => 'batch-17');
    $send = $ledger->prepare('INSERT INTO effects VALUES (?, ?)');
    foreach (['order-991-payment-1', 'order-991-payment-2'] as $item) {
        $claim = $begin($item);
        expectState($claim->outcome === Outcome::Acquired, 'claim before effect');
        $receipt = 'receipt-' . $item;
        $send->execute([$item, $receipt]);
        try {
            if ($item === 'order-991-payment-2') {
                throw new LostReply('PRIVATE');
            }
            expectState($keys->complete($claim, $receipt), 'checkpoint first item');
        } catch (LostReply $error) {
            $incident = $net->report($error);
            expectState($incident->failure->category === Category::DeadlineExceeded && $sink->reports === 1, 'deadline report');
            // No release and no resend. The remote outcome is unknown to this worker.
            exit(75);
        }
    }
    throw new LogicException('timeout was not exercised');
}

$first = $begin('order-991-payment-1');
expectState($first->outcome === Outcome::Replayed && $first->payload === 'receipt-order-991-payment-1', 'first checkpoint');
$second = $begin('order-991-payment-2');
$key = new IdempotencyKey('order-991-payment-2');
if ($phase === 'pending') {
    expectState($second->outcome === Outcome::Outstanding && $second->payload === null, 'active claim');
} elseif ($phase === 'recover') {
    expectState($second->outcome === Outcome::Interrupted && $second->entry === null, 'expiry cannot authorize resend');
    expectState($keys->recover(key: $key, fingerprint: '4990', scope: 'tenant-b') === null, 'other scope');
    $recovery = $keys->recover(key: $key, fingerprint: '4990', scope: 'tenant-a');
    expectState($recovery?->outcome === Outcome::Interrupted, 'recover interrupted item');
    $receipts = $ledger->query("SELECT receipt FROM effects WHERE item = 'order-991-payment-2'")->fetchAll(PDO::FETCH_COLUMN);
    expectState($receipts === ['receipt-order-991-payment-2'], 'provider confirmation');
    expectState($keys->complete($recovery, $receipts[0]), 'record confirmation');
    expectState(!$keys->complete($recovery, 'stale'), 'stale settlement');
} else {
    expectState($second->outcome === Outcome::Replayed && $second->payload === 'receipt-order-991-payment-2', 'second checkpoint');
    expectState($begin('order-991-payment-2', amount: '9999')->outcome === Outcome::Mismatched, 'fingerprint mismatch');
    $other = $begin('order-991-payment-2', 'tenant-b');
    expectState($other->outcome === Outcome::Acquired && $other->payload === null, 'no cross-tenant replay');
}
expectState((int) $ledger->query('SELECT COUNT(*) FROM effects')->fetchColumn() === 2, 'duplicate invocation');
echo "PASS batch $phase\n";
