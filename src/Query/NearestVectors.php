<?php

namespace SQLiteHub\Laravel\Query;

use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Query\Builder;
use RuntimeException;

/**
 * whereVectorNearest(): the $limit rows nearest to a vector, found with the column's vector index (approximate,
 * fast on large tables), closest first. Other where clauses filter those rows afterwards. The index defaults to
 * the name $table->vectorIndex($column) gives it.
 */
final class NearestVectors
{
    /** @return Closure(string, iterable<mixed>, int=, ?string=): Builder */
    public static function macro(): Closure
    {
        return function (string $column, iterable $vector, int $limit = 10, ?string $index = null): Builder {
            /** @var Builder $this */
            if (! $this->getGrammar() instanceof SQLiteHubQueryGrammar) {
                throw new RuntimeException('whereVectorNearest() works on SQLiteHub connections only.');
            }
            $table = (string) $this->from;
            $connection = $this->getConnection();
            $index ??= str_replace(['-', '.'], '_', strtolower(
                ($connection->getConfig('prefix_indexes') ? $connection->getTablePrefix() : '').$table.'_'.$column.'_vectorindex'
            ));
            $values = $vector instanceof Arrayable ? $vector->toArray() : (is_array($vector) ? $vector : iterator_to_array($vector, false));

            return $this->whereRaw($this->getGrammar()->wrap($table.'.rowid').' in (select id from vector_top_k(?, vector32(?), ?))', [$index, json_encode($values, JSON_THROW_ON_ERROR), $limit])
                ->orderByVectorDistance($column, $values);
        };
    }
}
