<?php
/**
 *
 * Knowledge Base extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\knowledgebase\tests;

/**
 * Builds this extension's table schema from its migrations, the way phpBB's
 * own \phpbb\db\migration\schema_generator does, but only from the
 * migrations a given one depends on, directly or not. Dependencies outside
 * this extension (phpBB's own migrations) count as already run.
 *
 * Used by tests/kb_legacy_tables_test.php to check legacy_tables::SCHEMA.
 */
class legacy_schema_builder
{
	/**
	 * @param string                           $until        Migration class whose dependencies are replayed (itself excluded)
	 * @param \phpbb\config\config             $config
	 * @param \phpbb\db\driver\driver_interface $db
	 * @param \phpbb\db\tools\tools_interface   $db_tools
	 * @param string                           $table_prefix
	 * @return array Table schema keyed by full table name
	 */
	public static function build(string $until, $config, $db, $db_tools, string $table_prefix): array
	{
		foreach (glob(dirname(__DIR__) . '/migrations/*.php') as $file)
		{
			require_once $file;
		}

		$needed = self::dependencies(ltrim($until, '\\'));
		$tables = [];
		$done = [];

		while ($needed)
		{
			$progress = false;
			foreach ($needed as $key => $class)
			{
				$open = array_filter(array_map(static function ($dependency) {
					return ltrim($dependency, '\\');
				}, $class::depends_on()), static function ($dependency) use ($done) {
					return strpos($dependency, 'phpbbmodders\\knowledgebase\\') === 0 && !in_array($dependency, $done, true);
				});
				if ($open)
				{
					continue;
				}

				$migration = new $class($config, $db, $db_tools, '', 'php', $table_prefix, []);
				foreach ($migration->update_schema() as $type => $data)
				{
					self::apply($tables, $type, $data);
				}

				$done[] = $class;
				unset($needed[$key]);
				$progress = true;
			}

			if (!$progress)
			{
				throw new \UnexpectedValueException('Unresolved migration dependencies: ' . implode(', ', $needed));
			}
		}

		ksort($tables);
		return $tables;
	}

	/**
	 * @param string $class
	 * @return string[] This extension's migrations the class depends on, directly or not
	 */
	protected static function dependencies(string $class): array
	{
		$found = [];
		$queue = [$class];
		while ($queue)
		{
			foreach (array_shift($queue)::depends_on() as $dependency)
			{
				$dependency = ltrim($dependency, '\\');
				if (strpos($dependency, 'phpbbmodders\\knowledgebase\\') === 0 && !in_array($dependency, $found, true))
				{
					$found[] = $dependency;
					$queue[] = $dependency;
				}
			}
		}

		return $found;
	}

	/**
	 * One schema change, as schema_generator applies it.
	 *
	 * @param array  $tables
	 * @param string $type
	 * @param array  $data
	 * @return void
	 */
	protected static function apply(array &$tables, string $type, array $data): void
	{
		foreach ($data as $table => $changes)
		{
			switch ($type)
			{
				case 'add_tables':
					$tables[$table] = $changes;
				break;

				case 'drop_tables':
					unset($tables[$changes]);
				break;

				case 'add_columns':
					foreach ($changes as $column => $definition)
					{
						$after = $definition['after'] ?? null;
						unset($definition['after']);
						$definition = array_values($definition);
						$columns = $tables[$table]['COLUMNS'];
						$offset = $after === null ? false : array_search($after, array_keys($columns), true);
						$tables[$table]['COLUMNS'] = $offset === false
							? $columns + [$column => $definition]
							: array_slice($columns, 0, $offset + 1, true) + [$column => $definition] + array_slice($columns, $offset + 1, null, true);
					}
				break;

				case 'change_columns':
					foreach ($changes as $column => $definition)
					{
						$tables[$table]['COLUMNS'][$column] = $definition;
					}
				break;

				case 'drop_columns':
					foreach ((array) $changes as $column)
					{
						unset($tables[$table]['COLUMNS'][$column]);
					}
				break;

				case 'add_unique_index':
				case 'add_index':
					foreach ($changes as $key => $columns)
					{
						$tables[$table]['KEYS'][$key] = [$type === 'add_index' ? 'INDEX' : 'UNIQUE', $columns];
					}
				break;

				case 'drop_keys':
					foreach ($changes as $key)
					{
						unset($tables[$table]['KEYS'][$key]);
					}
				break;

				case 'add_primary_keys':
					$tables[$table]['PRIMARY_KEY'] = $changes;
				break;

				default:
					throw new \UnexpectedValueException('Unknown schema change ' . $type);
			}
		}
	}
}
