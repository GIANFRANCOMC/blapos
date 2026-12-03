<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\System\Tenancy\{TenantExcelTransactionHandler};
use Illuminate\Database\{ConnectionInterface};
use Illuminate\Support\Facades\{DB};
use Maatwebsite\Excel\Transactions\{TransactionHandler, TransactionManager};
use Mockery;
use RuntimeException;
use Tests\{TestCase};

final class TenantExcelTransactionHandlerTest extends TestCase {

    public function test_a_cached_excel_handler_resolves_the_connection_for_each_operation(): void {

        config(['excel.transactions.handler' => 'db', 'excel.transactions.db.connection' => null]);
        $handler = app(TransactionHandler::class);
        $this->assertInstanceOf(TenantExcelTransactionHandler::class, $handler);
        $this->assertSame($handler, app(TransactionManager::class)->driver('db'));
        $first = Mockery::mock(ConnectionInterface::class);
        $second = Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->twice()->with(null)->andReturn($first, $second);
        $first->shouldReceive('transaction')->once()->andReturnUsing(static fn(callable $callback) => $callback());
        $second->shouldReceive('transaction')->once()->andReturnUsing(static fn(callable $callback) => $callback());
        $this->assertSame('tenant-a', $handler(static fn() => 'tenant-a'));
        $this->assertSame('tenant-b', $handler(static fn() => 'tenant-b'));

    }

    public function test_an_explicit_excel_connection_is_respected_and_can_change_between_operations(): void {

        $handler = app(TransactionManager::class)->driver('db');
        $first = Mockery::mock(ConnectionInterface::class);
        $second = Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->once()->with('reporting_a')->andReturn($first);
        DB::shouldReceive('connection')->once()->with('reporting_b')->andReturn($second);
        foreach([$first, $second] as $connection) $connection->shouldReceive('transaction')->once()->andReturnUsing(static fn(callable $callback) => $callback());
        config(['excel.transactions.db.connection' => 'reporting_a']);
        $this->assertSame(7, $handler(static fn() => 7));
        config(['excel.transactions.db.connection' => 'reporting_b']);
        $this->assertSame(9, $handler(static fn() => 9));

    }

    public function test_transaction_failures_propagate_without_changing_the_configured_handler(): void {

        config(['excel.transactions.db.connection' => null]);
        $handler = app(TransactionHandler::class);
        $connection = Mockery::mock(ConnectionInterface::class);
        DB::shouldReceive('connection')->once()->with(null)->andReturn($connection);
        $failure = new RuntimeException('Rollback this import.');
        $connection->shouldReceive('transaction')->once()->andThrow($failure);
        try {

            $handler(static fn() => null);
            $this->fail('The transaction error must propagate to the importer.');

        }catch(RuntimeException $caught) {

            $this->assertSame($failure, $caught);

        }
        config(['excel.transactions.handler' => 'null']);
        $this->assertNotInstanceOf(TenantExcelTransactionHandler::class, app(TransactionHandler::class));

    }

}
