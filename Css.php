<?php

namespace ForumForge\DevKit;

use XF\Util\File;

/**
 * Reads the LESS templates of a style and notes for each class which rules it has, in which template and line,
 * and which style properties the rule uses.
 */
class Css
{
	const FORMAT = 2;

	/** @return array class => list of [template, line, selector, properties, text] */
	public function index(int $styleId): array
	{
		$db = \XF::db();
		// a template or property that changes gets a new date
		$version = self::FORMAT . '-' . md5(serialize([
			\XF::$versionId,
			$db->fetchRow('SELECT MAX(last_edit_date) AS edited, COUNT(*) AS number, MAX(template_id) AS last FROM xf_template WHERE title LIKE \'%.less\' OR title LIKE \'%.css\''),
			$db->fetchOne('SELECT last_modified_date FROM xf_style WHERE style_id = ?', $styleId),
			$styleId ? 0 : \XF::registry()->get('masterStyleModifiedDate'),
			$db->fetchAll('SELECT addon_id, version_id, active FROM xf_addon ORDER BY addon_id'),
		]));
		$path = "internal-data://ffdk/css-$styleId.json";
		if (\XF::fs()->has($path))
		{
			$saved = json_decode((string) \XF::fs()->read($path), true);
			if (($saved['version'] ?? '') === $version)
			{
				return $saved['classes'];
			}
		}

		$classes = [];
		$templates = $db->fetchAll("
			SELECT template.title, template.template
			FROM xf_template_map AS map
			INNER JOIN xf_template AS template ON (template.template_id = map.template_id)
			LEFT JOIN xf_addon AS addon ON (addon.addon_id = template.addon_id)
			WHERE map.style_id = ? AND map.type = 'public'
				AND (map.title LIKE '%.less' OR map.title LIKE '%.css')
				AND (addon.active = 1 OR addon.addon_id IS NULL)
			ORDER BY map.title
		", $styleId);
		foreach ($templates AS $template)
		{
			foreach ($this->parse($template['template']) AS $rule)
			{
				foreach ($rule['selectors'] AS $selector)
				{
					foreach (self::subjectClasses($selector) AS $class)
					{
						$classes[$class][] = [$template['title'], $rule['line'], $selector, $rule['properties'], $rule['text']];
					}
				}
			}
		}
		ksort($classes);
		File::writeToAbstractedPath($path, json_encode(['version' => $version, 'classes' => $classes], JSON_INVALID_UTF8_SUBSTITUTE));
		return $classes;
	}

	/** Classes in the last part of a selector: .a .b.c:hover gives b and c. */
	public static function subjectClasses(string $selector): array
	{
		$plain = preg_replace('/\([^()]*\)|\[[^\]]*\]/', '', $selector);
		$parts = preg_split('/[\s>+~]+/', trim($plain));
		preg_match_all('/\.(-?[_a-zA-Z][\w-]*)/', (string) end($parts), $m);
		if (!$m[1])
		{
			// a rule for a plain tag inside a class, such as ".node-title a", is kept under "<a"
			return count($parts) > 1 && strpos($plain, '.') !== false && preg_match('/^[a-z][a-z0-9]*/i', (string) end($parts), $tag) ? ['<' . strtolower($tag[0])] : [];
		}
		return array_unique($m[1]);
	}

	/** @return array[] rules: selectors, line, properties, text */
	public function parse(string $less): array
	{
		$blank = fn($m) => preg_replace('/[^\n]/', ' ', $m[0]);
		$source = preg_replace_callback('#/\*.*?\*/|<xf:comment>.*?</xf:comment>|(?<![:"\'(/])//[^\n]*#s', $blank, $less);
		$source = preg_replace_callback('#</?xf:(?:"[^"]*"|[^>"])*>#', $blank, $source);
		// template code and variables: braces and semicolons in them aren't part of the CSS
		$fill = fn($m) => preg_replace('/[{};]/', '_', $m[0]);
		$plain = preg_replace_callback('/\{\{.*?\}\}|\{\$[^}]*\}|@\{[^}]*\}/s', $fill, $source);
		$plain = preg_replace_callback('/"[^"\n]*"|\'[^\'\n]*\'/', $fill, $plain);

		preg_match_all('/[{};]/', $plain, $marks, PREG_OFFSET_CAPTURE);
		$rules = [];
		$stack = [];
		$start = 0;
		$line = 1;
		$lineAt = 0;
		foreach ($marks[0] AS [$mark, $pos])
		{
			$chunk = substr($plain, $start, $pos - $start);
			$text = trim($chunk);
			$from = $start + strlen($chunk) - strlen(ltrim($chunk));
			if ($mark === '{')
			{
				$line += substr_count($plain, "\n", $lineAt, $from - $lineAt);
				$lineAt = $from;
				$parent = $stack ? end($stack) : null;
				$stack[] = $this->open($text, $parent, $line, $rules);
			}
			else
			{
				$current = $stack ? end($stack) : null;
				if ($current && $current['rule'] !== null && $text !== '')
				{
					$original = trim(substr($source, $start, $pos - $start));
					$rule = &$rules[$current['rule']];
					if (strlen($rule['text']) < 700)
					{
						$rule['text'] .= preg_replace('/\s+/', ' ', $original) . ";\n";
					}
					if (preg_match_all('/[@.]xf-(\w+)|property\(\s*[\'"](\w+)/', $original, $m))
					{
						$rule['properties'] = array_values(array_unique(array_merge($rule['properties'], array_filter(array_merge($m[1], $m[2])))));
					}
					unset($rule);
				}
				if ($mark === '}')
				{
					array_pop($stack);
				}
			}
			$start = $pos + 1;
		}
		return array_values(array_filter($rules, fn($r) => $r['text'] !== ''));
	}

	/** Opens a block. Blocks that aren't CSS rules, such as mixins and key frames, have no selectors. */
	protected function open(string $header, ?array $parent, int $line, array &$rules): array
	{
		$none = ['selectors' => null, 'rule' => null];
		if ($parent && $parent['selectors'] === null)
		{
			return $none;
		}
		$outer = $parent['selectors'] ?? [];
		if ($header === '' || $header[0] === '@' && !preg_match('/^@(media|supports|layer|container)\b/i', $header))
		{
			return $none;
		}
		$isMedia = $header[0] === '@';
		if (!$isMedia && (preg_match('/^[.#][\w-]+\s*\(/', $header) || strpos($header, ' when ') !== false))
		{
			return $none;
		}

		if ($isMedia)
		{
			$selectors = $outer;
		}
		else
		{
			$selectors = [];
			foreach (preg_split('/,(?![^(]*\))/', $header) AS $part)
			{
				$part = trim(preg_replace('/\s+/', ' ', $part));
				if ($part === '')
				{
					continue;
				}
				foreach ($outer ?: [''] AS $above)
				{
					$selectors[] = strpos($part, '&') !== false ? trim(str_replace('&', $above, $part)) : trim("$above $part");
				}
			}
			$selectors = array_slice(array_values(array_unique($selectors)), 0, 40);
		}
		if (!$selectors)
		{
			return ['selectors' => [], 'rule' => null];
		}
		$rules[] = ['selectors' => $selectors, 'line' => $line, 'properties' => [], 'text' => ''];
		return ['selectors' => $selectors, 'rule' => count($rules) - 1];
	}

	/** Titles and admin links of style properties. */
	public static function describeProperties(array $names, int $styleId): array
	{
		if (!$names)
		{
			return [];
		}
		$db = \XF::db();
		$router = \XF::app()->router('admin');
		$list = [];
		foreach ($db->fetchPairs('SELECT property_name, group_name FROM xf_style_property WHERE style_id = 0 AND property_name IN (' . $db->quote($names) . ')') AS $name => $group)
		{
			$list[$name] = [
				'title' => (string) \XF::phrase("style_prop.$name"),
				'link' => $router->buildLink('styles/style-properties/group', ['style_id' => $styleId, 'title' => ''], ['group' => $group]) . "#$name",
			];
		}
		return $list;
	}

	/** @return array[] title => id, addon, link and the add-ons that change it */
	public static function describeTemplates(array $titles, int $styleId, string $type = 'public'): array
	{
		if (!$titles)
		{
			return [];
		}
		$db = \XF::db();
		$router = \XF::app()->router('admin');
		$quoted = $db->quote(array_values(array_unique($titles)));
		$list = [];
		foreach ($db->fetchAll("
			SELECT map.title, template.template_id, template.style_id, template.addon_id
			FROM xf_template_map AS map
			INNER JOIN xf_template AS template ON (template.template_id = map.template_id)
			WHERE map.style_id = ? AND map.type = ? AND map.title IN ($quoted)
		", [$styleId, $type]) AS $row)
		{
			$list[$row['title']] = [
				'addon' => $row['addon_id'] === '' ? '' : Owner::title($row['addon_id']),
				'changed' => $row['style_id'] > 0,
				'link' => $router->buildLink('templates/edit', ['template_id' => $row['template_id'], 'title' => $row['title']], ['style_id' => $styleId]),
				'by' => [],
			];
		}
		foreach ($db->fetchAll("
			SELECT DISTINCT modification.template, modification.addon_id
			FROM xf_template_modification AS modification
			INNER JOIN xf_template_modification_log AS log ON (log.modification_id = modification.modification_id AND log.apply_count > 0)
			WHERE modification.type = ? AND modification.enabled = 1 AND modification.template IN ($quoted)
		", $type) AS $row)
		{
			if (isset($list[$row['template']]))
			{
				$list[$row['template']]['by'][] = Owner::title($row['addon_id']) ?: $row['addon_id'];
			}
		}
		return $list;
	}
}
