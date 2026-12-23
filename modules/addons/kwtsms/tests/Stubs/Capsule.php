<?php

/**
 * FILE:      tests/Stubs/Capsule.php
 * AUTHOR:    kwtSMS
 * WHAT:      In-memory stand-in for WHMCS\Database\Capsule: table -> [setting => value], where()/value() only.
 * WHY:       TemplateParser reads settings through Capsule; WHMCS is not loaded in unit tests.
 * USAGE:     require_once from a unit test; set Capsule::$rows in setUp().
 * DEPENDS:   nothing.
 */

declare(strict_types=1);

namespace WHMCS\Database;

if (!class_exists(Capsule::class)) {
    // in-memory stand-in: table -> [setting => value].
    class Capsule
    {
        /** @var array<string, array<string, string>> */
        public static array $rows = [];

        /** @var array<string, list<array<string, mixed>>> table => list of rows, for first() and value() by column */
        public static array $records = [];

        public static function table(string $table): object
        {
            return new class ($table) {
                private string $setting = '';
                /** @var array<string, mixed> */
                private array $conds = [];

                public function __construct(private string $table)
                {
                }

                public function where(string $col, mixed $val, mixed $third = null): self
                {
                    if (func_num_args() === 3) {
                        // where(col, '>=', value): kept as [operator, value] for first().
                        $this->conds[$col] = [(string) $val, $third];
                        return $this;
                    }
                    if ($col === 'setting') {
                        $this->setting = (string) $val;
                    }
                    $this->conds[$col] = $val;
                    return $this;
                }

                /** @param list<string> $cols */
                public function first(array $cols = []): ?object
                {
                    return $this->matching()[0] ?? null;
                }

                /** @return list<object> */
                private function matching(): array
                {
                    $out = [];
                    foreach (Capsule::$records[$this->table] ?? [] as $row) {
                        foreach ($this->conds as $c => $v) {
                            if (!array_key_exists($c, $row)) {
                                continue 2;
                            }
                            if (is_array($v)) {
                                $cmp = strcmp((string) $row[$c], (string) $v[1]);
                                if (($v[0] === '>=' && $cmp >= 0) || ($v[0] === '!=' && $cmp !== 0)) {
                                    continue;
                                }
                                continue 2;
                            }
                            if ((string) $row[$c] !== (string) $v) {
                                continue 2;
                            }
                        }
                        $out[] = (object) $row;
                    }
                    return $out;
                }

                // list reads for the admin screens
                public function whereDate(string $col, string $date): self
                {
                    return $this;
                }

                public function orderBy(string $col, string $direction = 'asc'): self
                {
                    return $this;
                }

                public function offset(int $value): self
                {
                    return $this;
                }

                public function limit(int $value): self
                {
                    return $this;
                }

                public function count(): int
                {
                    return count($this->matching());
                }

                /** @param list<string> $cols */
                public function get(array $cols = []): object
                {
                    $rows = $this->matching();
                    return new class ($rows) {
                        /** @param list<object> $rows */
                        public function __construct(private array $rows)
                        {
                        }

                        /** @return list<object> */
                        public function toArray(): array
                        {
                            return $this->rows;
                        }
                    };
                }

                public function value(string $col): ?string
                {
                    if (isset(Capsule::$records[$this->table])) {
                        $row = $this->first();
                        return $row !== null && isset($row->$col) ? (string) $row->$col : null;
                    }
                    return Capsule::$rows[$this->table][$this->setting] ?? null;
                }

                // exists() and insert() for Events::upgrade() tests.
                public function exists(): bool
                {
                    if (isset(Capsule::$records[$this->table])) {
                        return $this->first() !== null;
                    }
                    return isset(Capsule::$rows[$this->table][$this->setting]);
                }

                /** @param array<string, string> $row module/setting/value */
                public function insert(array $row): bool
                {
                    if (isset($row['setting'])) {
                        Capsule::$rows[$this->table][$row['setting']] = $row['value'];
                    }
                    return true;
                }
                // updateOrInsert() for GatewayManager::set() (Access::save tests).
                public function updateOrInsert(array $keys, array $values): bool
                {
                    Capsule::$rows[$this->table][(string) ($keys['setting'] ?? '')] = $values['value'] ?? null;
                    return true;
                }
            };
        }
    }
}
