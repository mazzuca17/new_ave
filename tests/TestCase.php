<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use DatabaseTransactions {
        beginDatabaseTransaction as iniciarTransaccion;
    }

    public function beginDatabaseTransaction()
    {
        $this->assertSame('ave', DB::connection()->getDatabaseName());
        $tablas = DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ?', ['BASE TABLE']);
        foreach ($tablas as $tabla) {
            $this->assertSame('InnoDB', $tabla->ENGINE, $tabla->TABLE_NAME);
        }
        $this->iniciarTransaccion();
    }
}
