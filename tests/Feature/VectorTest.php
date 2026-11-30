<?php

namespace SQLiteHub\Laravel\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use SQLiteHub\Laravel\Casts\AsVector;
use SQLiteHub\Laravel\Hrana\Values;
use SQLiteHub\Laravel\Tests\TestCase;
use SQLiteHub\Laravel\Vector;

/**
 * Vector search: Laravel's vector schema and query methods compiled to libSQL's native vectors (F32_BLOB columns,
 * libsql_vector_idx indexes, vector_distance_cos, vector_top_k). The fake server is plain SQLite without those
 * functions, so these tests check the SQL; tests/Integration/RealSqldTest runs it against sqld.
 */
class VectorTest extends TestCase
{
    private function blueprintSql(string $table, \Closure $callback): array
    {
        $this->connection()->getSchemaBuilder(); // sets the schema grammar, as Schema:: does

        return (new Blueprint($this->connection(), $table, $callback))->toSql();
    }

    public function test_vector_columns_and_indexes(): void
    {
        $sql = $this->blueprintSql('docs', function (Blueprint $t) {
            $t->create();
            $t->id();
            $t->vector('embedding', 1536);
            $t->vectorIndex('embedding');
        });

        $this->assertStringContainsString('"embedding" F32_BLOB(1536) not null', $sql[0]);
        $this->assertSame('create index "docs_embedding_vectorindex" on "docs" (libsql_vector_idx("embedding"))', $sql[1]);

        $drop = $this->blueprintSql('docs', fn (Blueprint $t) => $t->dropVectorIndex('docs_embedding_vectorindex'));
        $this->assertSame(['drop index "docs_embedding_vectorindex"'], $drop);
    }

    public function test_a_vector_column_needs_its_dimensions(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('needs its dimensions');

        $this->blueprintSql('docs', function (Blueprint $t) {
            $t->create();
            $t->vector('embedding');
        });
    }

    public function test_similarity_queries(): void
    {
        $query = DB::table('docs')->select('id')->selectVectorDistance('embedding', [1, 0, 0.5])->whereVectorSimilarTo('embedding', collect([1, 0, 0.5]), 0.8);

        $this->assertSame(
            'select "id", vector_distance_cos("embedding", vector32(?)) as "embedding_distance" from "docs" where vector_distance_cos("embedding", vector32(?)) <= ? order by vector_distance_cos("embedding", vector32(?)) asc',
            $query->toSql(),
        );
        $this->assertEqualsWithDelta(['[1,0,0.5]', '[1,0,0.5]', 0.2, '[1,0,0.5]'], $query->getBindings(), 1e-9);
    }

    public function test_nearest_uses_the_vector_index(): void
    {
        $query = DB::table('docs')->whereVectorNearest('embedding', [1, 0], 5)->where('lang', 'en');

        $this->assertSame(
            'select * from "docs" where "docs"."rowid" in (select id from vector_top_k(?, vector32(?), ?)) and "lang" = ? order by vector_distance_cos("embedding", vector32(?)) asc',
            $query->toSql(),
        );
        $this->assertSame(['docs_embedding_vectorindex', '[1,0]', 5, 'en', '[1,0]'], $query->getBindings());

        $named = DB::table('docs')->whereVectorNearest('embedding', [1], 3, index: 'my_index');
        $this->assertSame('my_index', $named->getBindings()[0]);
    }

    public function test_nearest_names_the_index_as_laravel_does_with_prefixes(): void
    {
        config()->set('database.connections.sqlitehub.prefix', 'app_');
        config()->set('database.connections.sqlitehub.prefix_indexes', true);
        DB::purge();

        $this->assertSame('app_docs_embedding_vectorindex', DB::table('docs')->whereVectorNearest('embedding', [1])->getBindings()[0]);
        $this->assertSame('create index "app_docs_embedding_vectorindex" on "app_docs" (libsql_vector_idx("embedding"))',
            $this->blueprintSql('docs', fn (Blueprint $t) => $t->vectorIndex('embedding'))[0]);
    }

    public function test_nearest_refuses_other_connections(): void
    {
        config()->set('database.connections.plain', ['driver' => 'sqlite', 'database' => ':memory:']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SQLiteHub connections');

        DB::connection('plain')->table('docs')->whereVectorNearest('embedding', [1]);
    }

    public function test_vectors_are_sent_as_float32_blobs(): void
    {
        $vector = new Vector([0.5, 0.25, 1]);

        $this->assertSame(['type' => 'blob', 'base64' => base64_encode(pack('g*', 0.5, 0.25, 1.0))], Values::encode($vector));
        $this->assertSame([0.5, 0.25, 1.0], Vector::fromBinary(pack('g*', 0.5, 0.25, 1.0))->values);
        $this->assertSame([0.5, 0.25, 1.0], $vector->toArray());
        $this->assertSame('[0.5,0.25,1]', json_encode($vector));
        $this->assertSame(3, count($vector));
    }

    public function test_a_vector_holds_only_finite_numbers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Vector([1, 'x']);
    }

    public function test_a_vector_is_not_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Vector([]);
    }

    public function test_a_vector_rejects_infinity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Vector([INF]);
    }

    public function test_the_eloquent_cast_round_trips(): void
    {
        $cast = new AsVector;
        $model = new class extends Model {};

        $this->assertInstanceOf(Vector::class, $cast->set($model, 'embedding', [1, 2], []));
        $this->assertInstanceOf(Vector::class, $cast->set($model, 'embedding', collect([1, 2]), []));
        $same = new Vector([3]);
        $this->assertSame($same, $cast->set($model, 'embedding', $same, []));
        $this->assertNull($cast->set($model, 'embedding', null, []));

        $this->assertSame([1.0, 2.0], $cast->get($model, 'embedding', pack('g*', 1, 2), []));
        $this->assertSame([1.0, 2.0], $cast->get($model, 'embedding', '[1,2]', []), 'stored as JSON text');
        $this->assertSame([3.0], $cast->get($model, 'embedding', $same, []), 'just set, not yet reloaded');
        $this->assertNull($cast->get($model, 'embedding', null, []));
    }
}
