<?php

namespace App\Services\Worksuite;

use RuntimeException;

/**
 * Reads tables straight from a phpMyAdmin / mysqldump .sql file, without loading it into MySQL.
 * Rows come back as column => value arrays (NULL becomes null, everything else a string).
 */
class SqlDump
{
    private string $sql;

    /** @var array<string, list<array<string, ?string>>> */
    private array $cache = [];

    public function __construct(string $path)
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Cannot read SQL file: {$path}");
        }
        $this->sql = (string) file_get_contents($path);
    }

    public static function fromString(string $sql): self
    {
        $dump = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $dump->sql = $sql;

        return $dump;
    }

    public function hasTable(string $table): bool
    {
        return (bool) preg_match('/CREATE TABLE `'.preg_quote($table, '/').'` \(/', $this->sql);
    }

    /** @return list<string> */
    public function columns(string $table): array
    {
        if (! preg_match('/CREATE TABLE `'.preg_quote($table, '/').'` \((.*?)\n\)[^;]*;/s', $this->sql, $m)) {
            throw new RuntimeException("Table {$table} is not in the SQL file.");
        }
        preg_match_all('/^\s+`([^`]+)`/m', $m[1], $cols);

        return $cols[1];
    }

    /** @return list<array<string, ?string>> */
    public function rows(string $table): array
    {
        if (isset($this->cache[$table])) {
            return $this->cache[$table];
        }
        $columns = $this->columns($table);
        $rows = [];
        preg_match_all('/INSERT INTO `'.preg_quote($table, '/').'`(?: \(([^)]*)\))? VALUES\s*/', $this->sql, $inserts, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($inserts as $insert) {
            $cols = isset($insert[1]) && $insert[1][0] !== ''
                ? array_map(fn ($c) => trim($c, " `\n\r\t"), explode(',', $insert[1][0]))
                : $columns;
            $offset = $insert[0][1] + strlen($insert[0][0]);
            foreach ($this->parseValues($offset) as $values) {
                if (count($values) !== count($cols)) {
                    throw new RuntimeException("{$table}: a row has ".count($values).' values for '.count($cols).' columns.');
                }
                $rows[] = array_combine($cols, $values);
            }
        }

        return $this->cache[$table] = $rows;
    }

    /** @return list<list<?string>> The value tuples of one INSERT statement, starting at $i. */
    private function parseValues(int $i): array
    {
        $s = $this->sql;
        $n = strlen($s);
        $rows = [];
        $row = [];
        while ($i < $n) {
            $c = $s[$i];
            if ($c === '(') {
                $row = [];
                $i++;
            } elseif ($c === "'") {
                $i++;
                $buf = '';
                while ($i < $n) {
                    $c = $s[$i];
                    if ($c === '\\') {
                        $next = $s[$i + 1] ?? '';
                        $buf .= match ($next) {
                            'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1a",
                            default => $next,
                        };
                        $i += 2;
                    } elseif ($c === "'" && ($s[$i + 1] ?? '') === "'") {
                        $buf .= "'";
                        $i += 2;
                    } elseif ($c === "'") {
                        $i++;
                        break;
                    } else {
                        // Copy a run of ordinary characters at once.
                        $len = strcspn($s, "\\'", $i);
                        $buf .= substr($s, $i, $len);
                        $i += $len;
                    }
                }
                $row[] = $buf;
            } elseif ($c === ')') {
                $rows[] = $row;
                $i++;
            } elseif ($c === ';') {
                return $rows;
            } elseif ($c === ',' || ctype_space($c)) {
                $i++;
            } else {
                $len = strcspn($s, ',)', $i);
                $value = trim(substr($s, $i, $len));
                $row[] = strtoupper($value) === 'NULL' ? null : $value;
                $i += $len;
            }
        }

        return $rows;
    }
}
