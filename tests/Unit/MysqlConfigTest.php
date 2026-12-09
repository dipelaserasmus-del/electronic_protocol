<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Z27: MySQL's binary logs are off in docker/mysql/my.cnf (the running server is checked by
 * tests/shell/mysql-no-binlog.test.sh in CI's browser job).
 */
class MysqlConfigTest extends TestCase
{
    public function test_binary_logs_are_off_in_the_mysqld_section(): void
    {
        $settings = $this->mysqld();
        $this->assertContains('skip-log-bin', $settings, 'binary logs off');
        foreach ($settings as $line) {
            $this->assertDoesNotMatchRegularExpression('/^(log[-_]bin|binlog[-_]expire)/', $line,
                'nothing turns them back on');
        }
    }

    /** @return list<string> the settings of [mysqld], without comments */
    private function mysqld(): array
    {
        $lines = file(dirname(__DIR__, 2).'/docker/mysql/my.cnf', FILE_IGNORE_NEW_LINES);
        $section = null;
        $settings = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '') {
                continue;
            }
            if (preg_match('/^\[(.+)\]$/', $line, $m)) {
                $section = $m[1];
            } elseif ($section === 'mysqld') {
                $settings[] = $line;
            }
        }

        return $settings;
    }
}
