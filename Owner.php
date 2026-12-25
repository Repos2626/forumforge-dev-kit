<?php

namespace ForumForge\DevKit;

/**
 * Finds out which add-on a file, class or template belongs to.
 */
class Owner
{
	protected static $titles;

	public static function titles(): array
	{
		if (self::$titles === null)
		{
			self::$titles = \XF::db()->fetchPairs('SELECT addon_id, title FROM xf_addon ORDER BY title');
			self::$titles['XF'] = 'XenForo';
		}
		return self::$titles;
	}

	public static function title(string $addOnId): string
	{
		return $addOnId === '' ? '' : (self::titles()[$addOnId] ?? $addOnId);
	}

	/** Path with forward slashes, relative to the forum folder. */
	public static function relativePath(string $file): string
	{
		$file = strtr($file, '\\', '/');
		$root = rtrim(strtr(\XF::getRootDirectory(), '\\', '/'), '/') . '/';
		if (stripos($file, $root) === 0)
		{
			return substr($file, strlen($root));
		}
		// add-on folders can be links to a folder elsewhere
		$pos = strpos($file, '/src/addons/');
		return $pos === false ? $file : substr($file, $pos + 1);
	}

	/** Add-on id for a file, or an empty string when the file isn't part of an add-on. */
	public static function ofFile(string $file): string
	{
		if (!preg_match('#(?:^|/)src/addons/([^/]+)(?:/([^/]+))?/#', strtr($file, '\\', '/'), $m))
		{
			return '';
		}
		$titles = self::titles();
		$long = isset($m[2]) ? "$m[1]/$m[2]" : '';
		return isset($titles[$long]) ? $long : (isset($titles[$m[1]]) ? $m[1] : ($long ?: $m[1]));
	}

	public static function ofClass(string $class): string
	{
		$class = ltrim($class, '\\');
		if (strpos($class, 'XF\\') === 0)
		{
			return 'XF';
		}
		$parts = explode('\\', $class);
		$titles = self::titles();
		if (isset($parts[1]) && isset($titles["$parts[0]/$parts[1]"]))
		{
			return "$parts[0]/$parts[1]";
		}
		return isset($titles[$parts[0]]) ? $parts[0] : '';
	}

	/** File of a XenForo or add-on class, or null when there is none. The class isn't loaded. */
	public static function classFile(string $class): ?string
	{
		$class = ltrim($class, '\\');
		if (!preg_match('/^[a-z0-9_\\\\]+$/i', $class))
		{
			return null;
		}
		$src = \XF::getSourceDirectory();
		$path = strtr($class, '\\', '/') . '.php';
		foreach (strpos($class, 'XF\\') === 0 ? ["$src/$path"] : ["$src/addons/$path"] AS $file)
		{
			if (is_file($file))
			{
				return $file;
			}
		}
		return null;
	}
}
