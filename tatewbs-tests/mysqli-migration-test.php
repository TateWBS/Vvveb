<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../system/tatewbs-mysqli-migration.php';
use Vvveb\System\TateWbsMysqliMigration as Migration;
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
final class Rows {
    public function __construct(private array $names) {}
    public function fetch_assoc() { return $this->names ? ['Field' => array_shift($this->names)] : null; }
    public function free() {}
}
final class FakeDb {
    public array $writes = [];
    public bool $fail = false;
    public function __construct(public array $tables) {}
    public function getTableNames() { return array_keys($this->tables); }
    public function query($sql) {
        $q = chr(96);
        if (preg_match('/^SHOW COLUMNS FROM ' . $q . '([^' . $q . ']+)' . $q . '$/', $sql, $m)) {
            check(isset($this->tables[$m[1]]), 'Wrong table');
            return new Rows($this->tables[$m[1]]);
        }
        $this->writes[] = $sql;
        if ($this->fail) return false;
        check(!preg_match('/\bDROP\s+(TABLE|COLUMN)\b/i', $sql), 'Destructive statement');
        if (preg_match('/^ALTER TABLE ' . $q . '([^' . $q . ']+)' . $q . ' ADD ' . $q . '([^' . $q . ']+)' . $q . '/', $sql, $m)) {
            check(!in_array($m[2], $this->tables[$m[1]], true), 'Duplicate add');
            $this->tables[$m[1]][] = $m[2]; return true;
        }
        if (preg_match('/^CREATE TABLE IF NOT EXISTS ' . $q . '([^' . $q . ']+)' . $q . '/', $sql, $m)) {
            check(!isset($this->tables[$m[1]]), 'Existing table recreated');
            $this->tables[$m[1]] = []; return true;
        }
        throw new RuntimeException('Unexpected write: ' . $sql);
    }
}
$path = __DIR__ . '/../install/sql/mysqli/schema';
$schema = Migration::readSchema($path);
check(isset($schema['order']['columns']['billing_country'], $schema['failed_jobs']), 'Expected schema');
foreach (['', 'vv_'] as $prefix) {
    $tables = [];
    foreach ($schema as $name => $def) $tables[$prefix . $name] = array_keys($def['columns']);
    $tables[$prefix . 'order'] = array_values(array_diff($tables[$prefix . 'order'], ['billing_country']));
    $tables[$prefix . 'order'][] = 'custom_field';
    unset($tables[$prefix . 'failed_jobs']);
    if ($prefix) $tables['order'] = ['order_id'];
    $db = new FakeDb($tables);
    Migration::addNewColumns($db, $path, $path, $prefix);
    $q = chr(96);
    check($db->writes === ["ALTER TABLE {$q}{$prefix}order{$q} ADD " . $schema['order']['columns']['billing_country']], 'Expected reserved identifier SQL');
    $db->writes = [];
    Migration::addNewColumns($db, $path, $path, $prefix);
    check(!$db->writes, 'Retry must be idempotent');
    check(in_array('custom_field', $db->tables[$prefix . 'order']), 'Custom field preserved');
    Migration::createMissingTables($db, $path, $prefix);
    check(count($db->writes) === 1 && str_starts_with($db->writes[0], "CREATE TABLE IF NOT EXISTS {$q}{$prefix}failed_jobs{$q}"), 'Missing table');
    if ($prefix) check($db->tables['order'] === ['order_id'], 'Other site unchanged');
    $db->writes = [];
    Migration::createMissingTables($db, $path, $prefix);
    check(!$db->writes, 'No duplicate creation');
}
$refused = false;
try { Migration::createMissingTables(new FakeDb([]), $path, ''); } catch (RuntimeException $e) { $refused = true; }
check($refused, 'Empty database refused');
echo "PASS: " . count($schema) . " schemas; reserved identifiers; prefixes; retries; custom fields; missing tables.\n";
