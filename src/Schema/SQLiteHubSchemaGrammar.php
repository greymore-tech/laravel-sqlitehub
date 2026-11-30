<?php

namespace SQLiteHub\Laravel\Schema;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\SQLiteGrammar;
use Illuminate\Support\Fluent;
use RuntimeException;

/** Laravel's SQLite schema grammar plus libSQL's vector columns (F32_BLOB) and vector indexes (DiskANN). */
class SQLiteHubSchemaGrammar extends SQLiteGrammar
{
    protected function typeVector(Fluent $column)
    {
        if (! $column->dimensions) {
            throw new RuntimeException("The vector column \"{$column->name}\" needs its dimensions, e.g. \$table->vector('{$column->name}', 1536).");
        }

        return "F32_BLOB({$column->dimensions})";
    }

    public function compileVectorIndex(Blueprint $blueprint, Fluent $command)
    {
        return sprintf('create index %s on %s (libsql_vector_idx(%s))',
            $this->wrap($command->index), $this->wrapTable($blueprint), $this->columnize($command->columns));
    }

    public function compileDropVectorIndex(Blueprint $blueprint, Fluent $command)
    {
        return $this->compileDropIndex($blueprint, $command);
    }
}
