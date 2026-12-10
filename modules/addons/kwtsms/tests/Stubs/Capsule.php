<?php

/**
 * FILE:      tests/Stubs/Capsule.php
 * CREATED:   2026-12-02 07:54 +03
 * TASK:      #1954
 * AUTHOR:    kwtSMS
 * WHAT:      In-memory stand-in for WHMCS\Database\Capsule: table -> [setting => value], where()/value() only.
 * WHY:       TemplateParser reads settings through Capsule; WHMCS is not loaded in unit tests.
 * USAGE:     require_once from a unit test; set Capsule::$rows in setUp().
 * DEPENDS:   nothing.
 */

declare(strict_types=1);

namespace WHMCS\Database;

if (!class_exists(Capsule::class)) {
    // 2026-12-02 07:51 +03: in-memory stand-in: table -> [setting => value]. Task #1954.
    class Capsule
    {
        /** @var array<string, array<string, string>> */
        public static array $rows = [];

        public static function table(string $table): object
        {
            return new class ($table) {
                private string $setting = '';

                public function __construct(private string $table)
                {
                }

                public function where(string $col, mixed $val): self
                {
                    if ($col === 'setting') {
                        $this->setting = (string) $val;
                    }
                    return $this;
                }

                public function value(string $col): ?string
                {
                    return Capsule::$rows[$this->table][$this->setting] ?? null;
                }

                // 2026-12-10 13:10 +03: exists() and insert() for Events::upgrade() tests. Boss 3166, #1153.
                public function exists(): bool
                {
                    return isset(Capsule::$rows[$this->table][$this->setting]);
                }

                /** @param array<string, string> $row module/setting/value */
                public function insert(array $row): bool
                {
                    Capsule::$rows[$this->table][$row['setting']] = $row['value'];
                    return true;
                }
            };
        }
    }
}
