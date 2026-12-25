<?php

namespace ForumForge\DevKit\Php;

use ForumForge\DevKit\Owner;

/**
 * Finds the PHP classes of XenForo and the installed add-ons. Class names follow the folders, so no file has to be opened for a search.
 */
class Index
{
	/** Folder inside XF or an add-on => kind. The first match counts. */
	const KINDS = [
		'Pub\\Controller\\' => 'controller',
		'Admin\\Controller\\' => 'admin_controller',
		'Api\\Controller\\' => 'api_controller',
		'ControllerPlugin\\' => 'controller_plugin',
		'Entity\\' => 'entity',
		'Repository\\' => 'repository',
		'Finder\\' => 'finder',
		'Service\\' => 'service',
		'Widget\\' => 'widget',
		'Job\\' => 'job',
		'Cron\\' => 'cron',
		'Cli\\' => 'command',
		'Pub\\View\\' => 'view',
		'Admin\\View\\' => 'view',
		'Api\\View\\' => 'view',
		'Template\\' => 'template',
		'BbCode\\' => 'bb_code',
		'Import\\' => 'import',
		'Install\\' => 'install',
		'Mvc\\' => 'mvc',
		'Db\\' => 'database',
	];

	protected $extensions;

	/** @return string[] class => file, relative to the forum folder */
	public function all(): array
	{
		$src = strtr(\XF::getSourceDirectory(), '\\', '/');
		$classes = $this->scan("$src/XF", 'XF', 'src/XF', false);
		foreach (array_keys(Owner::titles()) AS $addOnId)
		{
			if ($addOnId === 'XF')
			{
				continue;
			}
			$dir = "$src/addons/$addOnId";
			if (is_dir($dir))
			{
				$classes += $this->scan($dir, strtr($addOnId, '/', '\\'), "src/addons/$addOnId", true);
			}
		}
		return $classes;
	}

	protected function scan(string $dir, string $namespace, string $relative, bool $skipVendor): array
	{
		$found = [];
		foreach (scandir($dir) ?: [] AS $name)
		{
			if ($name[0] === '.' || $name[0] === '_' || $skipVendor && in_array($name, ['vendor', 'node_modules'], true))
			{
				continue;
			}
			if (substr($name, -4) === '.php')
			{
				// XenForo and most add-ons start class files with a capital letter
				if (ctype_upper($name[0]))
				{
					$found[$namespace . '\\' . substr($name, 0, -4)] = "$relative/$name";
				}
			}
			else if (strpos($name, '.') === false && is_dir("$dir/$name"))
			{
				$found += $this->scan("$dir/$name", "$namespace\\$name", "$relative/$name", $skipVendor);
			}
		}
		return $found;
	}

	/**
	 * Every word has to be in the class name. Exact and early matches come first.
	 *
	 * @return array [total, class => file]
	 */
	public function search(string $text, string $kind = '', string $addOnId = '', int $limit = 60): array
	{
		$words = preg_split('/[\s:\\\\\/.]+/', strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY);
		if (!$words && $kind === '' && $addOnId === '')
		{
			return [0, []];
		}
		$found = [];
		foreach ($this->all() AS $class => $file)
		{
			$lower = strtolower($class);
			foreach ($words AS $word)
			{
				if (strpos($lower, $word) === false)
				{
					continue 2;
				}
			}
			if ($addOnId !== '' && Owner::ofClass($class) !== $addOnId || $kind !== '' && $this->kind($class) !== $kind)
			{
				continue;
			}
			$short = substr(strrchr($lower, '\\'), 1);
			$last = $words ? end($words) : '';
			$score = $last === '' ? 3 : ($short === $last || preg_replace('/(controller|repository|finder|service)$/', '', $short) === $last ? 0
				: (strpos($short, $last) === 0 ? 1 : (strpos($short, $last) !== false ? 2 : 3)));
			$found[$class] = [$score, strpos($class, 'XF\\') === 0 ? 0 : 1, strlen($class), $class, $file];
		}
		uasort($found, fn($a, $b) => $a <=> $b);
		return [count($found), array_map(fn($f) => $f[4], array_slice($found, 0, $limit, true))];
	}

	public function kind(string $class): string
	{
		if ($this->extendedBase($class))
		{
			return 'extension';
		}
		$owner = Owner::ofClass($class);
		$inner = substr($class, strlen($owner) + 1);
		foreach (self::KINDS AS $folder => $kind)
		{
			if (strpos($inner, $folder) === 0)
			{
				return $kind;
			}
		}
		return 'other';
	}

	/** The class that this add-on class extends through XenForo's class extensions. */
	public function extendedBase(string $class): string
	{
		if ($this->extensions === null)
		{
			$this->extensions = [];
			foreach (\XF::db()->fetchAll('SELECT from_class, to_class FROM xf_class_extension') AS $row)
			{
				$this->extensions[ltrim($row['to_class'], '\\')] = ltrim($row['from_class'], '\\');
			}
		}
		return $this->extensions[$class] ?? '';
	}

	/** @return array[] active extensions of a class: class, file, addon_id, addon_title */
	public function extensionsOf(string $class): array
	{
		$list = [];
		foreach (\XF::app()->extension()->getClassExtensions($class) AS $extension)
		{
			$file = Owner::classFile($extension);
			$addOnId = Owner::ofClass($extension);
			$list[] = [
				'class' => $extension,
				'file' => $file ? Owner::relativePath($file) : '',
				'addon_id' => $addOnId,
				'addon' => Owner::title($addOnId) ?: $addOnId,
			];
		}
		return $list;
	}

	/** Short name, such as XF:Thread. */
	public function shortName(string $class): string
	{
		$kind = $this->kind($class);
		$folders = ['entity' => 'Entity', 'repository' => 'Repository', 'finder' => 'Finder', 'service' => 'Service'];
		if (!isset($folders[$kind]) || !($owner = Owner::ofClass($class)))
		{
			return '';
		}
		$name = substr($class, strlen("$owner\\$folders[$kind]\\"));
		if ($kind !== 'entity')
		{
			$name = preg_replace('/(?<=[a-z0-9])' . $folders[$kind] . '$/', '', $name);
		}
		return strtr($owner, '/', '\\') . ':' . $name;
	}

	/** Ready line of code that gets an object of the class. */
	public function usage(string $class): string
	{
		$short = $this->shortName($class);
		if ($short === '')
		{
			return '';
		}
		switch ($this->kind($class))
		{
			case 'entity': return "\\XF::em()->find('$short', \$id)";
			case 'repository': return "\\XF::repository('$short')";
			case 'finder': return "\\XF::finder('$short')";
			default: return "\\XF::service('$short')";
		}
	}

	/** Class of a controller that XenForo names in the short form, such as XF:Thread. Other names are returned as they are. */
	public static function controllerClass(string $name, string $type = 'Pub'): string
	{
		if (!preg_match('/^([\w\\\\\/]+):([\w\\\\]+)$/', $name, $m))
		{
			return ltrim($name, '\\');
		}
		$class = strtr($m[1], '/', '\\') . "\\$type\\Controller\\$m[2]";
		return !Owner::classFile($class) && Owner::classFile($class . 'Controller') ? $class . 'Controller' : $class;
	}

	public function hasClass(string $class): bool
	{
		$file = Owner::classFile($class);
		return $file && strcasecmp(Source::fromFile($file)->class, $class) === 0;
	}

	/** Everything the details page shows. */
	public function details(string $class): ?array
	{
		$file = Owner::classFile($class);
		if (!$file)
		{
			return null;
		}
		$source = Source::fromFile($file);
		if (strcasecmp($source->class, $class) !== 0)
		{
			return null;
		}
		$kind = $this->kind($class);
		$table = '';
		if ($kind === 'entity' && preg_match('/\$structure->table\s*=\s*[\'"](\w+)/', $source->code, $m))
		{
			$table = $m[1];
		}
		$owner = Owner::ofClass($class);
		return [
			'class' => $source->class,
			'file' => Owner::relativePath($file),
			'line' => $source->line,
			'kind' => $kind,
			'type' => $source->type,
			'abstract' => $source->abstract,
			'doc' => $source->doc,
			'parent' => $source->parent,
			'parent_known' => $source->parent && strpos($source->parent, 'XFCP_') === false && Owner::classFile($source->parent),
			'base' => $this->extendedBase($class),
			'table' => $table,
			'short' => $this->shortName($class),
			'usage' => $this->usage($class),
			'addon_id' => $owner,
			'addon' => Owner::title($owner),
			'extensions' => $this->extensionsOf($class),
			'methods' => array_filter($source->methods, fn($m) => $m['visibility'] !== 'private'),
		];
	}
}
