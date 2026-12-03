<?php

declare(strict_types=1);

namespace App\Services\System\Tenancy;

use Illuminate\Support\Facades\{DB};
use Maatwebsite\Excel\Transactions\{TransactionHandler};

/** A cached Excel reader must not retain a connection from an earlier tenant. */
final class TenantExcelTransactionHandler implements TransactionHandler {

    public function __invoke(callable $callback): mixed {

        return DB::connection(config('excel.transactions.db.connection'))->transaction($callback);

    }

}
