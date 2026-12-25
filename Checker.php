<?php

namespace ForumForge\DevKit;

use ForumForge\DevKit\Php\Source;
use XF\AddOn\AddOn;

/**
 * Looks for things in an add-on that would go wrong on a customer's forum. The add-on's own code is only read, never run.
 */
class Checker
{
	const GROUPS = ['details', 'phrases', 'templates', 'clashes', 'uninstall', 'php', 'xenforo', 'files'];

	/** function => [version since when PHP warns about it, version without it] */
	const FUNCTIONS = [
		'create_function' => ['7.2', '8.0'], 'each' => ['7.2', '8.0'], 'money_format' => ['7.4', '8.0'], 'get_magic_quotes_gpc' => ['7.4', '8.0'],
		'get_magic_quotes_runtime' => ['7.4', '8.0'], 'restore_include_path' => ['7.4', '8.0'], 'convert_cyr_string' => ['7.4', '8.0'], 'hebrevc' => ['7.4', '8.0'],
		'mysql_connect' => ['5.5', '7.0'], 'mysql_query' => ['5.5', '7.0'], 'split' => ['5.3', '7.0'], 'ereg' => ['5.3', '7.0'], 'eregi' => ['5.3', '7.0'],
		'mcrypt_encrypt' => ['7.1', '7.2'], 'mcrypt_decrypt' => ['7.1', '7.2'],
		'strftime' => ['8.1', ''], 'gmstrftime' => ['8.1', ''], 'strptime' => ['8.1', ''], 'date_sunrise' => ['8.1', ''], 'date_sunset' => ['8.1', ''], 'mhash' => ['8.1', ''],
		'utf8_encode' => ['8.2', ''], 'utf8_decode' => ['8.2', ''], 'mysqli_ping' => ['8.4', ''], 'mysqli_kill' => ['8.4', ''], 'lcg_value' => ['8.4', ''],
		'curl_close' => ['8.5', ''], 'curl_share_close' => ['8.5', ''], 'imagedestroy' => ['8.5', ''], 'finfo_close' => ['8.5', ''], 'xml_parser_free' => ['8.5', ''],
	];

	/** function => first version that has it */
	const NEW_FUNCTIONS = [
		'array_is_list' => '8.1', 'enum_exists' => '8.1', 'fsync' => '8.1', 'fdatasync' => '8.1', 'ini_parse_quantity' => '8.2', 'json_validate' => '8.3', 'mb_str_pad' => '8.3', 'str_increment' => '8.3',
		'array_find' => '8.4', 'array_find_key' => '8.4', 'array_any' => '8.4', 'array_all' => '8.4', 'mb_trim' => '8.4', 'mb_ucfirst' => '8.4', 'array_first' => '8.5', 'array_last' => '8.5',
	];

	protected $addOn;
	protected $id;
	protected $dir;
	protected $db;
	/** group => [level, name, params, file, line] */
	protected $results = [];
	/** relative path => Source */
	protected $sources = [];
	/** relative path => text, for PHP files that can't be read */
	protected $broken = [];
	protected $json = [];

	public function __construct(AddOn $addOn)
	{
		$this->addOn = $addOn;
		$this->id = $addOn->getAddOnId();
		$this->dir = strtr($addOn->getAddOnDirectory(), '\\', '/');
		$this->db = \XF::db();
		$this->json = json_decode((string) @file_get_contents($addOn->getJsonPath()), true) ?: [];
	}

	/** @return array group => list of [level => problem|warning|note, text, file, line] */
	public function run(): array
	{
		$this->results = array_fill_keys(self::GROUPS, []);
		$this->readSources();
		$this->checkDetails();
		$this->checkPhrases();
		$this->checkTemplates();
		$this->checkClashes();
		$this->checkUninstall();
		$this->checkPhp();
		$this->checkXenForo();
		$this->checkFiles();

		$order = ['problem' => 0, 'warning' => 1, 'note' => 2];
		foreach ($this->results AS &$list)
		{
			usort($list, fn($a, $b) => [$order[$a['level']], $a['file'], $a['line']] <=> [$order[$b['level']], $b['file'], $b['line']]);
		}
		return $this->results;
	}

	public static function counts(array $results): array
	{
		$counts = ['problem' => 0, 'warning' => 0, 'note' => 0];
		foreach ($results AS $list)
		{
			foreach ($list AS $entry)
			{
				$counts[$entry['level']]++;
			}
		}
		return $counts;
	}

	/** Plain text for the command line and for copying. */
	public static function asText(array $results, string $title): string
	{
		$text = "$title\n";
		foreach ($results AS $group => $list)
		{
			if ($list)
			{
				$text .= "\n" . \XF::phrase("ffdk_check.$group")->render('raw') . "\n";
				foreach ($list AS $entry)
				{
					$where = $entry['file'] !== '' ? " ($entry[file]" . ($entry['line'] ? ":$entry[line]" : '') . ')' : '';
					$text .= '- ' . \XF::phrase("ffdk_level.$entry[level]")->render('raw') . ': ' . $entry['text']->render('raw') . "$where\n";
				}
			}
		}
		return $text;
	}

	protected function add(string $group, string $level, string $name, array $params = [], string $file = '', int $line = 0): void
	{
		$key = md5(serialize([$name, $params, $file]));
		if (!isset($this->results[$group][$key]))
		{
			$this->results[$group][$key] = [
				'level' => $level,
				'text' => \XF::phrase("ffdk_found.$name", $params),
				'file' => $file,
				'line' => $line,
			];
		}
	}

	// ------------------------------------------------------------ files of the add-on

	protected function walk(string $dir, string $prefix = ''): array
	{
		$files = [];
		foreach (@scandir($dir) ?: [] AS $name)
		{
			if ($name === '.' || $name === '..')
			{
				continue;
			}
			if (is_dir("$dir/$name"))
			{
				if ($name === '.git' || $name === 'node_modules' || $name === 'vendor' || $name === '.idea' || $name === '.vscode' || $prefix === '' && in_array($name, ['_output', '_build', '_releases', '_data', '_files', '_no_upload'], true))
				{
					if ($name === 'node_modules')
					{
						$files[] = "$prefix$name/";
					}
					continue;
				}
				$files = array_merge($files, $this->walk("$dir/$name", "$prefix$name/"));
			}
			else
			{
				$files[] = $prefix . $name;
			}
		}
		return $files;
	}

	protected function readSources(): void
	{
		foreach ($this->walk($this->dir) AS $file)
		{
			if (substr($file, -4) !== '.php')
			{
				continue;
			}
			$code = (string) file_get_contents("$this->dir/$file");
			try
			{
				token_get_all($code, TOKEN_PARSE);
			}
			catch (\ParseError $e)
			{
				$this->add('php', 'problem', 'parse_error', ['error' => $e->getMessage(), 'version' => PHP_VERSION], $file, $e->getLine());
				continue;
			}
			$this->sources[$file] = new Source($code, basename($file, '.php'));
		}
	}

	/** Own or XenForo class => its source, without loading it. */
	protected function sourceOf(string $class): ?Source
	{
		$file = Owner::classFile($class);
		if (!$file)
		{
			return null;
		}
		$file = strtr($file, '\\', '/');
		$own = 'src/addons/' . $this->id . '/';
		$pos = strpos($file, $own);
		if ($pos !== false)
		{
			return $this->sources[substr($file, $pos + strlen($own))] ?? null;
		}
		return Source::fromFile($file);
	}

	protected function isOwnClass(string $class): bool
	{
		return strpos(ltrim($class, '\\'), strtr($this->id, '/', '\\') . '\\') === 0;
	}

	// ------------------------------------------------------------ addon.json

	protected function checkDetails(): void
	{
		$json = $this->json;
		if (!$json)
		{
			$this->add('details', 'problem', 'json_missing', [], 'addon.json');
			return;
		}
		foreach (['title', 'version_id', 'version_string'] AS $key)
		{
			if (empty($json[$key]))
			{
				$this->add('details', 'problem', 'json_field_empty', ['field' => $key], 'addon.json');
			}
		}
		foreach (['description', 'dev', 'icon', 'support_url'] AS $key)
		{
			if (empty($json[$key]))
			{
				$this->add('details', 'note', 'json_field_empty', ['field' => $key], 'addon.json');
			}
		}
		$icon = is_string($json['icon'] ?? null) ? $json['icon'] : '';
		if ($icon !== '' && !preg_match('/^fa[a-z-]*\b/', $icon) && !is_file("$this->dir/$icon"))
		{
			$this->add('details', 'warning', 'icon_file_missing', ['file' => $icon], 'addon.json');
		}
		if (empty($json['require']['XF']))
		{
			$this->add('details', 'warning', 'no_xf_requirement', [], 'addon.json');
		}
		if (empty($json['require']['php']))
		{
			$this->add('details', 'note', 'no_php_requirement', [], 'addon.json');
		}
		$installed = $this->addOn->getInstalledAddOn();
		if ($installed && !empty($json['version_id']) && (int) $json['version_id'] !== (int) $installed->version_id)
		{
			$this->add('details', 'warning', 'version_not_installed', ['file' => is_string($json['version_string'] ?? null) ? $json['version_string'] : (int) $json['version_id'], 'installed' => $installed->version_string], 'addon.json');
		}
		$output = $this->newest("$this->dir/_output");
		if ($output && $output > $this->newest("$this->dir/_data") + 5)
		{
			$this->add('details', 'warning', 'data_older_than_output', ['command' => "php cmd.php xf-addon:export $this->id"]);
		}
		if (!is_dir("$this->dir/_data"))
		{
			$this->add('details', 'problem', 'data_missing', ['command' => "php cmd.php xf-addon:export $this->id"]);
		}
	}

	protected function newest(string $dir): int
	{
		$newest = 0;
		if (is_dir($dir))
		{
			foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) AS $file)
			{
				$newest = max($newest, $file->getMTime());
			}
		}
		return $newest;
	}

	// ------------------------------------------------------------ phrases

	protected function checkPhrases(): void
	{
		$id = $this->id;
		$need = [];
		$records = [
			'option.%s' => 'SELECT option_id FROM xf_option WHERE addon_id = ?',
			'option_group.%s' => 'SELECT group_id FROM xf_option_group WHERE addon_id = ?',
			'admin_navigation.%s' => 'SELECT navigation_id FROM xf_admin_navigation WHERE addon_id = ?',
			'nav.%s' => 'SELECT navigation_id FROM xf_navigation WHERE addon_id = ?',
			'permission.%s' => 'SELECT CONCAT(permission_group_id, \'_\', permission_id) FROM xf_permission WHERE addon_id = ?',
			'permission_interface.%s' => 'SELECT interface_group_id FROM xf_permission_interface_group WHERE addon_id = ?',
			'admin_permission.%s' => 'SELECT admin_permission_id FROM xf_admin_permission WHERE addon_id = ?',
			'cron_entry.%s' => 'SELECT entry_id FROM xf_cron_entry WHERE addon_id = ?',
			'widget_def.%s' => 'SELECT definition_id FROM xf_widget_definition WHERE addon_id = ?',
			'widget_pos.%s' => 'SELECT position_id FROM xf_widget_position WHERE addon_id = ?',
			'style_prop.%s' => 'SELECT property_name FROM xf_style_property WHERE addon_id = ? AND style_id = 0',
			'style_prop_group.%s' => 'SELECT group_name FROM xf_style_property_group WHERE addon_id = ? AND style_id = 0',
			'%s' => 'SELECT field_value FROM xf_content_type_field WHERE addon_id = ? AND field_name IN (\'phrase\', \'phrase_plural\')',
		];
		foreach ($records AS $format => $query)
		{
			foreach ($this->db->fetchAllColumn($query, $id) AS $value)
			{
				$need[sprintf($format, $value)] = ['_data', 0];
			}
		}

		$pattern = '/(?:\bphrase(?:Deferred)?|<xf:phrase\s+name=)\s*\(?\s*[\'"]([a-z0-9_]+(?:\.[a-z0-9_]+)?)[\'"](?!\s*[.~])/i';
		$collect = function (string $text, string $where) use (&$need, $pattern): void
		{
			preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE);
			foreach ($m[1] AS [$name, $pos])
			{
				$need += [$name => [$where, substr_count($text, "\n", 0, $pos) + 1]];
			}
		};
		foreach ($this->db->fetchAll('SELECT type, title, template FROM xf_template WHERE addon_id = ? AND style_id = 0', $id) AS $row)
		{
			$collect($row['template'], "$row[type]:$row[title]");
		}
		foreach ($this->db->fetchAll('SELECT modification_key, `replace` FROM xf_template_modification WHERE addon_id = ?', $id) AS $row)
		{
			$collect($row['replace'], $row['modification_key']);
		}
		foreach ($this->db->fetchAll('SELECT option_id, edit_format_params FROM xf_option WHERE addon_id = ?', $id) AS $row)
		{
			$collect($row['edit_format_params'], $row['option_id']);
		}
		foreach ($this->sources AS $file => $source)
		{
			$collect($source->code, $file);
		}

		$have = [];
		foreach (array_chunk(array_map('strval', array_keys($need)), 500) AS $names)
		{
			$have += $this->db->fetchPairs('SELECT title, phrase_text FROM xf_phrase WHERE language_id = 0 AND title IN (' . $this->db->quote($names) . ')');
		}
		$have = array_change_key_case($have);
		foreach ($need AS $name => [$file, $line])
		{
			$lower = strtolower((string) $name);
			if (!isset($have[$lower]))
			{
				$this->add('phrases', 'problem', 'phrase_missing', ['name' => $name], $file, $line);
			}
			else if (trim($have[$lower]) === '' && !preg_match('/^(widget_def|widget_pos)/', $lower))
			{
				$this->add('phrases', 'warning', 'phrase_empty', ['name' => $name], $file, $line);
			}
		}
		foreach ($this->db->fetchAllColumn('SELECT option.option_id FROM xf_option AS `option` LEFT JOIN xf_phrase AS phrase ON (phrase.language_id = 0 AND phrase.title = CONCAT(\'option_explain.\', option.option_id)) WHERE option.addon_id = ? AND phrase.phrase_id IS NULL', $id) AS $option)
		{
			$this->add('phrases', 'note', 'option_no_explanation', ['name' => $option]);
		}
	}

	// ------------------------------------------------------------ template modifications

	protected function checkTemplates(): void
	{
		$mods = $this->db->fetchAllKeyed('SELECT * FROM xf_template_modification WHERE addon_id = ?', 'modification_id', $this->id);
		if (!$mods)
		{
			return;
		}
		$log = [];
		foreach ($this->db->fetchAll("
			SELECT log.*, template.style_id, style.title AS style_title
			FROM xf_template_modification_log AS log
			INNER JOIN xf_template AS template ON (template.template_id = log.template_id)
			LEFT JOIN xf_style AS style ON (style.style_id = template.style_id)
			WHERE log.modification_id IN (" . $this->db->quote(array_keys($mods)) . ")
		") AS $row)
		{
			$log[$row['modification_id']][] = $row;
		}
		foreach ($mods AS $modId => $mod)
		{
			$params = ['key' => $mod['modification_key'], 'template' => "$mod[type]:$mod[template]"];
			if (!$mod['enabled'])
			{
				$this->add('templates', 'note', 'modification_off', $params);
				continue;
			}
			if (empty($log[$modId]))
			{
				$exists = $this->db->fetchOne('SELECT 1 FROM xf_template WHERE type = ? AND title = ? LIMIT 1', [$mod['type'], $mod['template']]);
				$this->add('templates', $exists ? 'warning' : 'note', $exists ? 'modification_not_applied' : 'template_not_here', $params);
				continue;
			}
			foreach ($log[$modId] AS $row)
			{
				$style = $row['style_id'] ? (string) $row['style_title'] : '';
				if ($row['status'] !== 'ok')
				{
					$this->add('templates', 'problem', 'modification_error', $params + ['error' => $row['status']]);
				}
				else if (!$row['apply_count'])
				{
					if ($style === '')
					{
						$this->add('templates', 'problem', 'modification_no_match', $params);
					}
					else
					{
						$this->add('templates', 'warning', 'modification_no_match_style', $params + ['style' => $style]);
					}
				}
			}
		}

		// other add-ons that replace the same piece of a template
		foreach ($mods AS $mod)
		{
			if (!$mod['enabled'])
			{
				continue;
			}
			foreach ($this->db->fetchAll('SELECT addon_id, modification_key, `find`, `replace` FROM xf_template_modification
				WHERE type = ? AND template = ? AND enabled = 1 AND addon_id <> ? AND `find` = ?', [$mod['type'], $mod['template'], $this->id, $mod['find']]) AS $other)
			{
				if (!$this->keepsText($mod) || !$this->keepsText($other))
				{
					$this->add('clashes', 'warning', 'same_find', [
						'key' => $mod['modification_key'], 'template' => "$mod[type]:$mod[template]", 'addon' => Owner::title($other['addon_id']) ?: $other['addon_id'],
					]);
				}
			}
		}
	}

	protected function keepsText(array $mod): bool
	{
		return strpos($mod['replace'], '$0') !== false || strpos($mod['replace'], '\\0') !== false || strpos($mod['replace'], trim($mod['find'])) !== false;
	}

	// ------------------------------------------------------------ class extensions

	protected function checkClashes(): void
	{
		$own = $this->db->fetchAll('SELECT from_class, to_class FROM xf_class_extension WHERE addon_id = ? AND active = 1', $this->id);
		foreach ($own AS $extension)
		{
			$from = ltrim($extension['from_class'], '\\');
			$to = ltrim($extension['to_class'], '\\');
			$file = $this->fileOfClass($to);
			$source = $this->sourceOf($to);
			if (!$source)
			{
				if (!$file || !Owner::classFile($to))
				{
					$this->add('xenforo', 'problem', 'class_missing', ['class' => $to]);
				}
				continue;
			}

			$base = $this->loadCore($from);
			if ($base === null)
			{
				if (Owner::ofClass($from) !== '' && !$this->classExists(\XF::getClassForAlias($from)))
				{
					$this->add('xenforo', 'problem', 'extended_class_missing', ['class' => $from], $file);
				}
			}
			else
			{
				$this->compareWithBase($source, $base, $file);
			}

			foreach ($this->db->fetchAll('SELECT to_class, addon_id FROM xf_class_extension WHERE from_class = ? AND addon_id <> ? AND active = 1', [$extension['from_class'], $this->id]) AS $other)
			{
				$otherFile = Owner::classFile($other['to_class']);
				$otherSource = $otherFile ? Source::fromFile($otherFile) : null;
				if (!$otherSource)
				{
					continue;
				}
				foreach (array_intersect_key($source->methods, $otherSource->methods) AS $name => $method)
				{
					if ($name === '__construct' || $method['callsParent'] && $otherSource->methods[$name]['callsParent'])
					{
						continue;
					}
					$inBase = $base && $base->hasMethod($name);
					$this->add('clashes', 'warning', $inBase ? 'both_replace_method' : 'both_add_method', [
						'method' => "$name()", 'class' => $from, 'addon' => Owner::title($other['addon_id']) ?: $other['addon_id'],
					], $file, $method['line']);
				}
			}
		}

		// columns in other tables need a name nobody else uses
		$setup = $this->sources['Setup.php'] ?? null;
		if ($setup)
		{
			foreach ($this->columns($this->closure($setup, false), 'addColumn') AS $table => $columns)
			{
				if (!$this->isCoreTable($table))
				{
					continue;
				}
				foreach ($columns AS $column)
				{
					if (strpos($column, '_') === false)
					{
						$this->add('clashes', 'warning', 'column_no_prefix', ['column' => $column, 'table' => $table], 'Setup.php');
					}
				}
			}
		}
	}

	/** Class of XenForo itself, by its current name. Only XenForo's classes are loaded. */
	protected function loadCore(string $class): ?\ReflectionClass
	{
		$class = ltrim($class, '\\');
		if (strpos($class, 'XF\\') !== 0)
		{
			return null;
		}
		try
		{
			return class_exists($class) || interface_exists($class) || trait_exists($class) ? new \ReflectionClass($class) : null;
		}
		catch (\Throwable $e)
		{
			return null;
		}
	}

	protected function fileOfClass(string $class): string
	{
		$prefix = strtr($this->id, '/', '\\') . '\\';
		$class = ltrim($class, '\\');
		return strpos($class, $prefix) === 0 ? strtr(substr($class, strlen($prefix)), '\\', '/') . '.php' : '';
	}

	protected function compareWithBase(Source $source, \ReflectionClass $base, string $file): void
	{
		foreach ($source->methods AS $name => $method)
		{
			if (!$base->hasMethod($name))
			{
				if ($method['callsParent'] && strpos($source->body($name), 'is_callable') === false && strpos($source->body($name), 'method_exists') === false)
				{
					$this->add('xenforo', 'problem', 'parent_method_missing', ['method' => "$name()", 'class' => $base->getName()], $file, $method['line']);
				}
				continue;
			}
			$parent = $base->getMethod($name);
			if ($name === '__construct' || $parent->isPrivate())
			{
				continue;
			}
			if ($parent->isFinal())
			{
				$this->add('xenforo', 'problem', 'method_final', ['method' => "$name()", 'class' => $base->getName()], $file, $method['line']);
			}
			else if ($method['params'] < $parent->getNumberOfParameters() && !$method['variadic'] || $method['required'] > $parent->getNumberOfRequiredParameters())
			{
				$this->add('xenforo', 'problem', 'method_parameters', ['method' => "$name()", 'class' => $base->getName()], $file, $method['line']);
			}
			else if (!$method['callsParent'] && !$method['static'])
			{
				$this->add('clashes', 'note', 'replaces_method', ['method' => "$name()", 'class' => $base->getName()], $file, $method['line']);
			}
		}
	}

	// ------------------------------------------------------------ what stays behind after uninstalling

	protected function isCoreTable(string $table): bool
	{
		static $core;
		if ($core === null)
		{
			$core = [];
			$class = 'XF\Install\Data\MySql';
			if (class_exists($class))
			{
				$core = (new $class())->getTables();
			}
		}
		return isset($core[$table]);
	}

	/** Code of the uninstall methods, or of all others, including the methods they call. */
	protected function closure(Source $setup, bool $uninstall): string
	{
		$todo = array_filter(array_keys($setup->methods), fn($m) => (stripos($m, 'uninstall') === 0) === $uninstall
			&& ($uninstall || preg_match('/^(install|upgrade|post(Install|Upgrade|Rebuild))/i', $m)));
		$done = [];
		$text = '';
		while ($todo)
		{
			$name = array_shift($todo);
			if (isset($done[$name]))
			{
				continue;
			}
			$done[$name] = true;
			$body = $setup->body($name);
			$text .= "\n$body";
			preg_match_all('/(?:\$this->|self::|static::)(\w+)\s*\(/', $body, $m);
			foreach ($m[1] AS $called)
			{
				if (isset($setup->methods[$called]) && ($uninstall || stripos($called, 'uninstall') !== 0))
				{
					$todo[] = $called;
				}
			}
		}
		// lists kept in constants and properties can be used by both
		if (preg_match_all('/(?:const|public|protected|private)\s+(?:static\s+|array\s+)*\$?(\w+)\s*=\s*(\[.*?\]|\'[^\']*\'|"[^"]*")\s*;/s', $setup->code, $m, PREG_SET_ORDER))
		{
			foreach ($m AS $constant)
			{
				if (preg_match('/(?:::\$?|->)' . preg_quote($constant[1], '/') . '\b/', $text))
				{
					$text .= "\n$constant[2]";
				}
			}
		}
		return $text;
	}

	/** @return array table => columns named in addColumn() or dropColumns() */
	protected function columns(string $code, string $function): array
	{
		$found = [];
		$parts = preg_split('/alterTable\s*\(\s*[\'"](\w+)[\'"]/', $code, -1, PREG_SPLIT_DELIM_CAPTURE);
		for ($i = 1; $i < count($parts); $i += 2)
		{
			// up to the end of this call
			$level = 1;
			$part = $parts[$i + 1];
			for ($p = 0, $n = strlen($part); $p < $n && $level; $p++)
			{
				$level += $part[$p] === '(' ? 1 : ($part[$p] === ')' ? -1 : 0);
			}
			$part = substr($part, 0, $p);
			if ($function === 'addColumn')
			{
				preg_match_all('/addColumn\s*\(\s*[\'"](\w+)[\'"]/', $part, $m);
				$names = $m[1];
			}
			else
			{
				preg_match_all('/dropColumns?\s*\(([^)]*)\)/', $part, $m);
				preg_match_all('/[\'"](\w+)[\'"]/', implode(' ', $m[1]), $m);
				$names = $m[1];
			}
			$found[$parts[$i]] = array_unique(array_merge($found[$parts[$i]] ?? [], $names));
		}
		return $found;
	}

	protected function checkUninstall(): void
	{
		$setup = $this->sources['Setup.php'] ?? null;
		if (!$setup)
		{
			return;
		}
		$install = $this->closure($setup, false);
		$uninstall = $this->closure($setup, true);

		preg_match_all('/createTable\s*\(\s*[\'"](\w+)[\'"]/', $install, $m);
		$tables = $m[1];
		if (preg_match('/createTable\s*\(\s*\$/', $install))
		{
			preg_match_all('/[\'"](xf_\w+)[\'"]\s*(?:=>|\]\s*=)/', $install, $m);
			$tables = array_merge($tables, $m[1]);
		}
		$existing = array_flip($this->db->fetchAllColumn('SHOW TABLES'));
		// a loop over a list that is kept somewhere else in the add-on
		$lists = preg_match('/dropTable\s*\(\s*\$/', $uninstall) ? implode('', array_map(fn($s) => $s->code, array_diff_key($this->sources, ['Setup.php' => 1]))) : '';
		// dropTable("xf_example_$name") in a loop
		preg_match_all('/dropTable\s*\(\s*[\'"](\w+?)(?:[\'"]\s*\.|\{?\$)/', $uninstall, $prefixes);
		foreach (array_unique($tables) AS $table)
		{
			foreach ($prefixes[1] AS $prefix)
			{
				if (strpos($table, $prefix) === 0)
				{
					continue 2;
				}
			}
			// renamed or removed again by a later version
			if (!isset($existing[$table]) || preg_match('/[\'"]' . $table . '[\'"]/', $lists))
			{
				continue;
			}
			if (!preg_match('/[\'"]' . $table . '[\'"]/', $uninstall) || !preg_match('/drop\s*Table/i', $uninstall))
			{
				$this->add('uninstall', 'problem', 'table_stays', ['table' => $table], 'Setup.php');
			}
		}

		$dropped = $this->columns($uninstall, 'dropColumns');
		$droppedEarlier = $this->columns($install, 'dropColumns');
		$variables = preg_match('/dropColumns?\s*\(\s*[^\'"\[)]/', $uninstall);
		foreach ($this->columns($install, 'addColumn') AS $table => $columns)
		{
			if (in_array($table, $tables, true) || !$this->isCoreTable($table) || !isset($existing[$table]))
			{
				continue;
			}
			$columns = array_intersect($columns, $this->db->fetchAllColumn("SHOW COLUMNS FROM `$table`"));
			foreach (array_diff($columns, $dropped[$table] ?? [], $droppedEarlier[$table] ?? []) AS $column)
			{
				if (!$variables)
				{
					$this->add('uninstall', 'problem', 'column_stays', ['column' => $column, 'table' => $table], 'Setup.php');
				}
			}
		}

		preg_match_all('/createWidget\s*\(\s*[\'"](\w+)[\'"]/', $install, $m);
		foreach (preg_match('/XF:Widget\b|WidgetFinder|xf_widget\b/', $uninstall) ? [] : array_unique($m[1]) AS $widget)
		{
			// XenForo removes widgets of the add-on's own widget types itself
			if (!preg_match('/[\'"]' . $widget . '[\'"]/', $uninstall)
				&& !preg_match('/createWidget\s*\(\s*[\'"]' . $widget . '[\'"]\s*,\s*[\'"](?:' . implode('|', array_map('preg_quote', $this->db->fetchAllColumn('SELECT definition_id FROM xf_widget_definition WHERE addon_id = ?', $this->id)) ?: ['-']) . ')[\'"]/', $install))
			{
				$this->add('uninstall', 'warning', 'widget_stays', ['widget' => $widget], 'Setup.php');
			}
		}
		if (preg_match('/writeToAbstractedPath|copyFileToAbstractedPath/', implode('', array_map(fn($s) => $s->code, $this->sources)))
			&& !preg_match('/deleteAbstractedDirectory|deleteFromAbstractedPath|deleteDir/', $uninstall))
		{
			$this->add('uninstall', 'note', 'files_stay', [], 'Setup.php');
		}
	}

	// ------------------------------------------------------------ PHP versions

	protected function phpVersion(): string
	{
		$required = $this->json['require']['php'] ?? '';
		$id = is_array($required) ? ($required[0] ?? '') : $required;
		$id = is_scalar($id) ? (string) $id : '';
		return preg_match('/^(\d+\.\d+)/', $id, $m) ? $m[1] : '7.2';
	}

	protected function checkPhp(): void
	{
		$minimum = $this->phpVersion();
		$older = fn(string $version) => version_compare($minimum, $version, '<');
		$syntax = [];
		foreach (['T_ENUM' => '8.1', 'T_READONLY' => '8.1', 'T_MATCH' => '8.0', 'T_NULLSAFE_OBJECT_OPERATOR' => '8.0', 'T_FN' => '7.4', 'T_COALESCE_EQUAL' => '7.4'] AS $name => $version)
		{
			if (defined($name))
			{
				$syntax[constant($name)] = [['T_ENUM' => 'enum', 'T_READONLY' => 'readonly', 'T_MATCH' => 'match', 'T_NULLSAFE_OBJECT_OPERATOR' => '?->', 'T_FN' => 'fn', 'T_COALESCE_EQUAL' => '??='][$name], $version];
			}
		}

		foreach ($this->sources AS $file => $source)
		{
			$tokens = $source->tokens;
			$line = 1;
			foreach ($tokens AS $i => $token)
			{
				if (!is_array($token))
				{
					if ($token === '`')
					{
						$this->add('php', 'note', 'deprecated', ['name' => '`...`', 'version' => '8.5'], $file, $line);
					}
					continue;
				}
				[$id, $text, $line] = $token;

				if (isset($syntax[$id]) && $older($syntax[$id][1]))
				{
					$this->add('php', 'problem', 'needs_newer_php', ['name' => $syntax[$id][0], 'version' => $syntax[$id][1], 'minimum' => $minimum], $file, $line);
				}
				else if ($id === T_DOLLAR_OPEN_CURLY_BRACES)
				{
					$this->add('php', 'note', 'deprecated', ['name' => '"${...}"', 'version' => '8.2'], $file, $line);
				}
				else if (in_array($id, [T_BOOL_CAST, T_INT_CAST, T_DOUBLE_CAST], true) && preg_match('/\(\s*(boolean|integer|double)\s*\)/i', $text))
				{
					$this->add('php', 'note', 'deprecated', ['name' => $text, 'version' => '8.5'], $file, $line);
				}
				else if ($id === T_VARIABLE && ($nullable = $this->implicitNullable($source, $i)))
				{
					$this->add('php', 'note', 'implicit_null', ['name' => $nullable], $file, $line);
				}
				else if ($id === T_STRING || defined('T_NAME_FULLY_QUALIFIED') && $id === constant('T_NAME_FULLY_QUALIFIED'))
				{
					$name = strtolower(ltrim($text, '\\'));
					if ($name === 'e_strict' || $name === 'filter_sanitize_string')
					{
						$this->add('php', 'warning', 'deprecated', ['name' => ltrim($text, '\\'), 'version' => $name === 'e_strict' ? '8.4' : '8.1'], $file, $line);
						continue;
					}
					if (!isset(self::FUNCTIONS[$name]) && !isset(self::NEW_FUNCTIONS[$name]) || ($tokens[$source->next($i)] ?? '') !== '(')
					{
						continue;
					}
					$before = $tokens[$source->previous($i)] ?? '';
					if (is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)
						|| is_array($before) && defined('T_NULLSAFE_OBJECT_OPERATOR') && $before[0] === constant('T_NULLSAFE_OBJECT_OPERATOR')
						|| preg_match('/function_exists\s*\(\s*[\'"]\\\\?' . $name . '[\'"]/i', $source->code) || isset($source->uses[$name]))
					{
						continue;
					}
					if (isset(self::NEW_FUNCTIONS[$name]))
					{
						if ($older(self::NEW_FUNCTIONS[$name]))
						{
							$this->add('php', 'problem', 'needs_newer_php', ['name' => "$name()", 'version' => self::NEW_FUNCTIONS[$name], 'minimum' => $minimum], $file, $line);
						}
						continue;
					}
					[$since, $removed] = self::FUNCTIONS[$name];
					if ($removed !== '')
					{
						$this->add('php', 'problem', 'removed', ['name' => "$name()", 'version' => $removed], $file, $line);
					}
					else
					{
						// the ones of 8.5 did nothing any more and only give a notice in the log
						$this->add('php', $since === '8.5' ? 'note' : 'warning', 'deprecated', ['name' => "$name()", 'version' => $since], $file, $line);
					}
				}
			}
		}
	}

	/** Type $name = null without a question mark, which PHP 8.4 warns about. */
	protected function implicitNullable(Source $source, int $i): string
	{
		$t = $source->tokens;
		$n = $source->next($i);
		if (($t[$n] ?? '') !== '=')
		{
			return '';
		}
		$value = $t[$source->next($n)] ?? '';
		if (!is_array($value) || strtolower($value[1]) !== 'null')
		{
			return '';
		}
		$p = $source->previous($i);
		$type = '';
		while ($p >= 0)
		{
			$token = $t[$p];
			$text = is_array($token) ? $token[1] : $token;
			if (in_array($text, ['(', ','], true))
			{
				break;
			}
			if (is_array($token) && in_array($token[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR], true) || in_array($text, [';', '{', '}', ')', '=', ']'], true))
			{
				return '';
			}
			$type = $text . $type;
			$p = $source->previous($p);
		}
		$type = trim($type, "& \t\n");
		if ($type === '' || $type[0] === '?' || preg_match('/(^|\|)(null|mixed)($|\|)/i', $type) || !preg_match('/^[\w\\\\|]+$/', $type))
		{
			return '';
		}
		return "$type {$t[$i][1]} = null";
	}

	// ------------------------------------------------------------ XenForo

	protected function checkXenForo(): void
	{
		// callbacks in the add-on's data
		$callbacks = [];
		foreach ([
			'SELECT callback_class AS class, callback_method AS method, event_id AS name FROM xf_code_event_listener WHERE addon_id = ?',
			'SELECT cron_class AS class, cron_method AS method, entry_id AS name FROM xf_cron_entry WHERE addon_id = ?',
			'SELECT validation_class AS class, validation_method AS method, option_id AS name FROM xf_option WHERE addon_id = ? AND validation_class <> \'\'',
			'SELECT build_class AS class, build_method AS method, route_prefix AS name FROM xf_route WHERE addon_id = ? AND build_class <> \'\'',
		] AS $query)
		{
			$callbacks = array_merge($callbacks, $this->db->fetchAll($query, $this->id));
		}
		foreach ($callbacks AS $callback)
		{
			if (!$this->isOwnClass($callback['class']))
			{
				continue;
			}
			$source = $this->sourceOf($callback['class']);
			if (!$source)
			{
				$this->add('xenforo', 'problem', 'callback_class_missing', ['class' => $callback['class'], 'name' => $callback['name']]);
			}
			else if (!isset(array_change_key_case($source->methods)[strtolower($callback['method'])]) && $source->parent === '' && !preg_match('/^\s*use\s+\w/m', substr($source->code, (int) strpos($source->code, '{'))))
			{
				$this->add('xenforo', 'problem', 'callback_method_missing', ['method' => "$callback[class]::$callback[method]()", 'name' => $callback['name']], $this->fileOfClass($callback['class']));
			}
		}
		foreach ($this->db->fetchAllColumn('SELECT DISTINCT listener.event_id FROM xf_code_event_listener AS listener LEFT JOIN xf_code_event AS event ON (event.event_id = listener.event_id) WHERE listener.addon_id = ? AND event.event_id IS NULL', $this->id) AS $event)
		{
			$this->add('xenforo', 'problem', 'event_missing', ['event' => $event]);
		}
		foreach ($this->db->fetchAll('SELECT route_type, route_prefix, controller FROM xf_route WHERE addon_id = ?', $this->id) AS $route)
		{
			$folder = ['public' => 'Pub', 'admin' => 'Admin', 'api' => 'Api'][$route['route_type']] ?? 'Pub';
			if (!$this->shortExists($route['controller'], "%s\\$folder\\Controller\\%s", 'Controller'))
			{
				$this->add('xenforo', 'problem', 'controller_missing', ['controller' => $route['controller'], 'route' => $route['route_prefix']]);
			}
		}
		foreach ($this->db->fetchAll('SELECT definition_id, definition_class FROM xf_widget_definition WHERE addon_id = ?', $this->id) AS $widget)
		{
			if (!$this->shortExists($widget['definition_class'], '%s\Widget\%s', ''))
			{
				$this->add('xenforo', 'problem', 'class_missing', ['class' => $widget['definition_class']]);
			}
		}

		// classes that the code names
		$kinds = ['repository' => ['Repository', 'Repository'], 'finder' => ['Entity', ''], 'service' => ['Service', 'Service'], 'find' => ['Entity', ''], 'findOne' => ['Entity', ''], 'create' => ['Entity', '']];
		foreach ($this->sources AS $file => $source)
		{
			foreach ($source->useLines AS $class => $line)
			{
				$owner = Owner::ofClass($class);
				if (strpos($class, '\\') === false || $owner === '')
				{
					continue;
				}
				$short = substr(strrchr($class, '\\'), 1);
				if (!$this->classExists($class) && preg_match('/\b' . preg_quote($short, '/') . '\b/', preg_replace('/^\s*use\s[^;]+;/m', '', $source->code)))
				{
					$this->add('xenforo', 'problem', 'class_missing', ['class' => $class], $file, $line);
				}
			}
			preg_match_all('/\b(repository|finder|service|find|findOne|create)\s*\(\s*[\'"]([A-Z]\w*(?:\\\\{1,2}\w+)*:[\w\\\\]+)[\'"]/', $source->code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
			foreach ($m AS $match)
			{
				[$folder, $suffix] = $kinds[$match[1][0]];
				$short = str_replace('\\\\', '\\', $match[2][0]);
				$owner = strtr(explode(':', $short)[0], '\\', '/');
				if (!isset(Owner::titles()[$owner]))
				{
					continue; // for an add-on that isn't installed here
				}
				if (!$this->shortExists($short, "%s\\$folder\\%s", $suffix))
				{
					$this->add('xenforo', 'problem', 'class_missing', ['class' => $short], $file, substr_count($source->code, "\n", 0, $match[2][1]) + 1);
				}
			}
			preg_match_all('/\\\\XF::(\w+)\s*\(/', $source->code, $m, PREG_OFFSET_CAPTURE);
			foreach ($m[1] AS [$method, $pos])
			{
				if (!method_exists('XF', $method) && !preg_match('/method_exists\([^)]*[\'"]' . $method . '[\'"]/', $source->code))
				{
					$this->add('xenforo', 'problem', 'xf_method_missing', ['method' => "\\XF::$method()"], $file, substr_count($source->code, "\n", 0, $pos) + 1);
				}
			}
		}

		// XenForo 2.3 has no jQuery
		foreach ($this->scripts() AS $name => $path)
		{
			$code = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($path));
			if (preg_match('/\bjQuery\b|(?<![\w.$\\\\])\$\(\s*(?:[\'"`(]|this\b|document\b|window\b|function\b)|(?<![\w.$])\$\.(ajax|extend|each|fn|proxy|trim)\b/', $code, $m, PREG_OFFSET_CAPTURE)
				&& !preg_match('/(?:const|let|var|function)\s+\$(?![\w])|jQuery (?:JavaScript Library )?v\d/', $code))
			{
				$this->add('xenforo', 'warning', 'jquery', [], $name, substr_count($code, "\n", 0, $m[0][1]) + 1);
			}
		}
	}

	protected function classExists(string $class): bool
	{
		$class = ltrim($class, '\\');
		// XenForo 2.3 renamed many classes, and the old names still work
		if (Owner::classFile($class) || Owner::classFile(\XF::getClassForAlias($class)))
		{
			return true;
		}
		if (strpos($class, 'XF\\') === 0)
		{
			return $this->loadCore($class) !== null;
		}
		// a second class in the same file, or a folder that is only named
		return is_dir(\XF::getSourceDirectory() . '/addons/' . strtr($class, '\\', '/'));
	}

	protected function shortExists(string $short, string $format, string $suffix): bool
	{
		if (strpos($short, ':') === false)
		{
			return $this->classExists($short);
		}
		[$prefix, $name] = explode(':', $short, 2);
		$class = sprintf($format, $prefix, $name);
		return $this->classExists($class) || $suffix !== '' && $this->classExists($class . $suffix);
	}

	/** @return string[] name => path of the add-on's own scripts */
	protected function scripts(): array
	{
		$build = json_decode((string) @file_get_contents("$this->dir/build.json"), true) ?: [];
		$root = strtr(\XF::getRootDirectory(), '\\', '/');
		$list = [];
		foreach ((array) ($build['additional_files'] ?? []) AS $entry)
		{
			$entry = is_string($entry) ? trim($entry, '/') : '';
			if ($entry === '' || strpos($entry, '..') !== false)
			{
				continue;
			}
			foreach (["$this->dir/_files/$entry", "$root/$entry"] AS $path)
			{
				if (is_file($path))
				{
					$list[$entry] = $path;
					break;
				}
				if (is_dir($path))
				{
					foreach ($this->walk($path) AS $file)
					{
						$list["$entry/$file"] = "$path/$file";
					}
					break;
				}
			}
		}
		return array_filter($list, fn($path) => preg_match('/(?<!\.min)\.js$/', $path) && !preg_match('#/(lib|libs|vendor)/#', $path) && filesize($path) < 1000000);
	}

	// ------------------------------------------------------------ files that shouldn't be in a release

	protected function checkFiles(): void
	{
		foreach ($this->walk($this->dir) AS $file)
		{
			if (preg_match('#(^|/)(node_modules/|\.env|.*\.(bak|orig|old|rej|swp|sql|zip|rar|7z|tar|gz|log|psd))$#i', $file))
			{
				$this->add('files', 'warning', 'file_not_for_release', [], $file);
			}
			else if (preg_match('#(^|/)(tests?|_tests?)/#i', $file, $m))
			{
				$this->add('files', 'note', 'tests_in_release', [], $m[2] . '/');
			}
			else if (@filesize("$this->dir/$file") > 5 * 1048576)
			{
				$this->add('files', 'note', 'large_file', ['size' => \XF::language()->fileSizeFormat(filesize("$this->dir/$file"))], $file);
			}
		}
		foreach ($this->sources AS $file => $source)
		{
			foreach ($source->tokens AS $i => $token)
			{
				if (!is_array($token) || !in_array(strtolower(ltrim($token[1], '\\')), ['var_dump', 'dd', 'dump', 'dumpsimple', 'debug_print_backtrace', 'xdebug_break'], true) || ($source->tokens[$source->next($i)] ?? '') !== '(')
				{
					continue;
				}
				$before = $source->tokens[$source->previous($i)] ?? '';
				$isMethod = is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_FUNCTION, T_NEW], true);
				if ($isMethod || is_array($before) && $before[0] === T_DOUBLE_COLON && ltrim($source->tokens[$source->previous($source->previous($i))][1] ?? '', '\\') !== 'XF')
				{
					continue;
				}
				$this->add('files', 'warning', 'debug_code', ['name' => ltrim($token[1], '\\') . '()'], $file, $token[2]);
			}
		}
		foreach ($this->scripts() AS $name => $path)
		{
			$code = preg_replace_callback('#/\*.*?\*/|(?<![:"\'])//[^\n]*#s', fn($m) => preg_replace('/[^\n]/', ' ', $m[0]), (string) file_get_contents($path));
			if (preg_match('/\bconsole\.(log|debug)\s*\(|^\s*debugger\b/m', $code, $m, PREG_OFFSET_CAPTURE))
			{
				$this->add('files', 'warning', 'debug_code', ['name' => rtrim(trim($m[0][0]), '( ')], $name, substr_count($code, "\n", 0, $m[0][1]) + 1);
			}
		}
	}
}
