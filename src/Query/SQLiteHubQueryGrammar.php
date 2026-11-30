<?php

namespace SQLiteHub\Laravel\Query;

use Illuminate\Database\Query\Grammars\SQLiteGrammar;

/** Laravel's SQLite query grammar plus libSQL's native vectors (cosine distance, as pgvector's <=>). */
class SQLiteHubQueryGrammar extends SQLiteGrammar
{
    public function compileVectorDistanceExpression($column)
    {
        return "vector_distance_cos({$this->wrap($column)}, vector32(?))";
    }

    public function supportsVectorDistance()
    {
        return true;
    }
}
