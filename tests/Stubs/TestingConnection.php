<?php

namespace Glimmer\Tenancy\Tests\Stubs;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\Grammar;

class TestingConnection extends Connection
{
    public array $queries = [];

    public array $statements = [];

    public int $disconnects = 0;

    /**
     * @param  class-string<Grammar>  $grammarClass
     */
    public function __construct(
        protected string $driverName,
        protected string $grammarClass,
        protected ?array $selectResult = null,
    ) {
        parent::__construct(Closure::fromCallable(fn () => new \PDO('sqlite::memory:')), 'database');
    }

    public function getDriverName(): string
    {
        return $this->driverName;
    }

    public function getQueryGrammar(): Grammar
    {
        return new ($this->grammarClass)($this);
    }

    public function selectOne($query, $bindings = [], $useReadPdo = true)
    {
        $this->queries[] = [$query, $bindings];

        return $this->selectResult;
    }

    public function statement($query, $bindings = [])
    {
        $this->statements[] = $query;

        return true;
    }

    public function disconnect()
    {
        $this->disconnects++;
    }
}
