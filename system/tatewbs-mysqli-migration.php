<?php
/**
 * TateWBS modifications to Vvveb — MySQL/MariaDB schema migration.
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * See LICENSE in the Vvveb distribution.
 */
namespace Vvveb\System;

final class TateWbsMysqliMigration {
	private static function identifier(string $name): string {
		return chr(96) . str_replace(chr(96), chr(96) . chr(96), $name) . chr(96);
	}

	/** Read bundled line-oriented CREATE TABLE schema, never seed/import SQL. */
	public static function readSchema(string $path): array {
		$files = glob(rtrim($path, '/\\') . '/*/*.sql') ?: [];
		if (!$files) {
			throw new \RuntimeException('No MySQL schema files found in ' . $path);
		}
		sort($files);
		$tables = [];
		$indexes = [];
		$q = chr(96);
		foreach ($files as $file) {
			$sql = file_get_contents($file);
			if ($sql === false) {
				throw new \RuntimeException('Cannot read schema file ' . $file);
			}
			$sql = str_replace(["\r\n", "\r"], "\n", $sql);
			$sql = preg_replace('/^[ \t]*--[^\n]*|[ \t]+--[^\n]*$/m', '', $sql);
			$sql = preg_replace('~/\*.*?\*/~s', '', $sql);
			$pattern = '/^[ \t]*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' . $q . '([A-Za-z0-9_]+)' . $q . '\s*\((.*?)^[ \t]*\)[ \t]*([^;]*);/ims';
			if (!preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER)) {
				throw new \RuntimeException('Unsupported CREATE TABLE format in ' . $file);
			}
			foreach ($matches as $match) {
				[, $name, $body, $options] = $match;
				if (isset($tables[$name])) {
					throw new \RuntimeException('Duplicate schema definition for ' . $name);
				}
				$columns = [];
				foreach (explode("\n", $body) as $line) {
					$line = rtrim(trim($line), ',');
					if (preg_match('/^' . $q . '([A-Za-z0-9_]+)' . $q . '\s+.+$/', $line, $column)) {
						$columns[$column[1]] = $line;
					}
				}
				if (!$columns) {
					throw new \RuntimeException('No columns parsed for ' . $name);
				}
				$tables[$name] = ['columns' => $columns, 'body' => trim($body), 'options' => trim($options)];
			}
			$rest = preg_replace($pattern, '', $sql);
			$rest = preg_replace('/^[ \t]*DROP\s+TABLE\s+IF\s+EXISTS\s+' . $q . '[A-Za-z0-9_]+' . $q . '\s*;/mi', '', $rest);
			$indexPattern = '/^[ \t]*CREATE\s+(UNIQUE\s+)?INDEX\s+(' . $q . '[^' . $q . ']+' . $q . ')\s+ON\s+' . $q . '([A-Za-z0-9_]+)' . $q . '\s*(\([^;]+\))\s*;/mi';
			preg_match_all($indexPattern, $rest, $extraIndexes, PREG_SET_ORDER);
			foreach ($extraIndexes as $index) {
				$indexes[$index[3]][] = ($index[1] ? 'UNIQUE ' : '') . 'KEY ' . $index[2] . ' ' . $index[4];
			}
			$rest = preg_replace($indexPattern, '', $rest);
			if (trim($rest) !== '') {
				throw new \RuntimeException('Unsupported extra schema statements in ' . $file . '; review before upgrading.');
			}
		}
		foreach ($indexes as $name => $keys) {
			if (!isset($tables[$name])) {
				throw new \RuntimeException('Index references unknown table ' . $name);
			}
			$tables[$name]['body'] = rtrim($tables[$name]['body'], ',') . ",\n  " . implode(",\n  ", $keys);
		}
		return $tables;
	}

	private static function tableNames(object $db, array $incoming, string $prefix): array {
		$names = $db->getTableNames();
		if (!is_array($names) || !array_intersect($names, array_map(fn ($name) => $prefix . $name, array_keys($incoming)))) {
			throw new \RuntimeException('No existing tables match the configured Vvveb database prefix; refusing to migrate.');
		}
		return array_fill_keys($names, true);
	}

	private static function query(object $db, string $sql): mixed {
		$result = $db->query($sql);
		if ($result === false) {
			throw new \RuntimeException('MySQL/MariaDB migration failed: ' . $sql);
		}
		return $result;
	}

	private static function columns(object $db, string $physical): array {
		$result = self::query($db, 'SHOW COLUMNS FROM ' . self::identifier($physical));
		$columns = [];
		while ($row = $result->fetch_assoc()) {
			$columns[$row['Field']] = true;
		}
		$result->free();
		if (!$columns) {
			throw new \RuntimeException('No column metadata for ' . $physical);
		}
		return $columns;
	}

	public static function addNewColumns(object $db, string $currentPath, string $incomingPath, string $prefix): bool {
		$current = self::readSchema($currentPath);
		$incoming = self::readSchema($incomingPath);
		$existing = self::tableNames($db, $incoming, $prefix);
		foreach ($incoming as $name => $schema) {
			$physical = $prefix . $name;
			if (!isset($existing[$physical])) {
				continue;
			}
			$table = self::identifier($physical);
			$columns = self::columns($db, $physical);
			foreach ($schema['columns'] as $column => $definition) {
				if (!isset($columns[$column])) {
					self::query($db, "ALTER TABLE $table ADD $definition");
				} elseif (isset($current[$name]['columns'][$column]) && $current[$name]['columns'][$column] !== $definition) {
					self::query($db, "ALTER TABLE $table MODIFY COLUMN $definition");
				}
			}
		}
		return true;
	}

	public static function createMissingTables(object $db, string $incomingPath, string $prefix): bool {
		$incoming = self::readSchema($incomingPath);
		$existing = self::tableNames($db, $incoming, $prefix);
		foreach ($incoming as $name => $schema) {
			$physical = $prefix . $name;
			if (isset($existing[$physical])) {
				continue;
			}
			$table = self::identifier($physical);
			self::query($db, "CREATE TABLE IF NOT EXISTS $table (\n" . $schema['body'] . "\n) " . $schema['options']);
		}
		return true;
	}
}
