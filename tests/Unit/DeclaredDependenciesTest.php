<?php

namespace SQLiteHub\Laravel\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * 29 Nov 2026: 0.2.0 used Illuminate\Console without requiring illuminate/console (Laravel apps have it through
 * laravel/framework, a bare install didn't). Every Illuminate component src/ uses must be in composer.json's require.
 */
class DeclaredDependenciesTest extends TestCase
{
    public function test_every_illuminate_component_used_in_src_is_required(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true);
        $used = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../../src'));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all('/^use Illuminate\\\\(\w+)\\\\/m', (string) file_get_contents($file->getPathname()), $m);
                foreach ($m[1] as $component) {
                    $used['illuminate/'.strtolower($component)] = true;
                }
            }
        }

        $this->assertNotEmpty($used);
        $this->assertSame([], array_values(array_diff(array_keys($used), array_keys($composer['require']))), 'missing from composer.json require');
    }
}
