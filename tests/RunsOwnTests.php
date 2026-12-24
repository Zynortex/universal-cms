<?php

namespace Tests;

use Illuminate\Support\Facades\Process;

/** Запускает тесты, которые лежат внутри модуля или темы. */
trait RunsOwnTests
{
    /**
     * Отдельные процессы со своей базой: в самом тесте открыта транзакция.
     *
     * @param  string  $path  папка, где лежат modules/ и themes/
     * @param  array<int, string>  $folders  модули и темы внутри неё: "modules/shop"
     */
    protected function assertOwnTestsPass(string $path, array $folders): void
    {
        $commands = ['pint' => [PHP_BINARY, 'vendor/bin/pint', '--test', ...array_map(fn (string $folder) => $path.'/'.$folder, $folders)]];

        foreach ($folders as $folder) {
            $commands[$folder] = [PHP_BINARY, 'vendor/bin/phpunit', '--configuration', 'phpunit.xml', $path.'/'.$folder.'/tests'];
        }

        $results = Process::pool(function ($pool) use ($commands, $path): void {
            foreach ($commands as $name => $command) {
                $pool->as($name)->path(base_path())->timeout(300)->env([
                    'CMS_MODULES_PATH' => $path.'/modules', 'CMS_THEMES_PATH' => $path.'/themes',
                    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
                ])->command($command);
            }
        })->start()->wait();

        foreach (array_keys($commands) as $name) {
            $this->assertSame(0, $results[$name]->exitCode(), $name."\n".$results[$name]->output().$results[$name]->errorOutput());
        }
    }
}
