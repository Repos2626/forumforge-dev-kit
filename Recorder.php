<?php

namespace ForumForge\DevKit;

use XF\App;
use XF\Http\Response;

/**
 * Notes what happens while one page is made: templates, queries and the time they take.
 * Only runs for administrators with the permission, and only while they have the toolbar open.
 */
class Recorder
{
	const COOKIE = 'ffdk';

	/** @var bool the visitor may see the results */
	public static $running = false;

	protected static $prepared = false;
	protected static $speedOnly = false;

	/** what is running now, such as template:public:thread_view */
	protected static $stack = ['page'];
	/** what => seconds without queries */
	protected static $times = [];
	protected static $since = 0.0;
	protected static $queriesSeen = 0;

	/** controller, action, view and template of the page */
	protected static $page = [];
	/** type:name => times rendered */
	protected static $templates = [];

	/** Before XenForo knows who the visitor is. Nothing is shown yet. */
	public static function prepare(App $app): void
	{
		$request = $app->request();
		$speedOnly = (bool) $request->getServer('HTTP_X_FFDK_SPEED');
		if (!$speedOnly && !$request->getCookie(self::COOKIE) || $request->getRequestMethod() !== 'get')
		{
			return;
		}
		if (!$speedOnly && ($request->isXhr() || $request->filter('_xfResponseType', 'str')))
		{
			return;
		}
		self::$prepared = true;
		self::$speedOnly = $speedOnly;
		if (Tools::enabled('ffdkSpeedChecker'))
		{
			$app->db()->logQueries(true, false);
			$app->container()->set('extension', new TimedExtension($app->extension()), false);
		}
		self::$since = microtime(true);
	}

	public static function start(App $app): void
	{
		if (!self::$prepared)
		{
			return;
		}
		if (!Tools::allowed() || !array_filter(Tools::parts()) || self::$speedOnly && !Tools::enabled('ffdkSpeedChecker'))
		{
			self::$prepared = false;
			$app->db()->logQueries(\XF::$debugMode, \XF::$debugMode ? null : true);
			return;
		}
		self::$running = true;

		$extension = $app->extension();
		$extension->addListener('app_pub_render_page', [self::class, 'renderPage']);
		$extension->addListener('templater_template_pre_render', [self::class, 'templateStart']);
		$extension->addListener('templater_template_post_render', [self::class, 'templateEnd']);
		$extension->addListener('templater_macro_pre_render', [self::class, 'macroStart']);
		$extension->addListener('templater_macro_post_render', [self::class, 'macroEnd']);
	}

	// ------------------------------------------------------------ time

	/** Adds the time since the last change to whatever was running, without the time of the queries made in it. */
	protected static function settle(): void
	{
		$now = microtime(true);
		$spent = $now - self::$since;
		self::$since = $now;

		$db = \XF::db();
		$total = $db->getQueryCount();
		if ($total > self::$queriesSeen)
		{
			$log = $db->getQueryLog();
			for ($i = self::$queriesSeen + 1; $i <= $total; $i++)
			{
				if (isset($log[$i]['start']))
				{
					$spent -= self::queryTime($log[$i]);
				}
			}
			self::$queriesSeen = $total;
		}
		$what = end(self::$stack);
		self::$times[$what] = (self::$times[$what] ?? 0) + max(0, $spent);
	}

	protected static function queryTime(array $query): float
	{
		return max(0, ($query['complete'] ?? $query['execute'] ?? $query['start']) - $query['start']);
	}

	public static function push(string $what): void
	{
		self::settle();
		self::$stack[] = $what;
	}

	public static function pop(): void
	{
		self::settle();
		if (count(self::$stack) > 1)
		{
			array_pop(self::$stack);
		}
	}

	// ------------------------------------------------------------ templates

	public static function renderPage(App $app, array &$params, $reply, $renderer)
	{
		self::$page = [
			'controller' => Php\Index::controllerClass((string) ($params['controller'] ?? '')),
			'action' => (string) ($params['actionMethod'] ?? '') ?: 'actionIndex',
			'view' => (string) ($params['view'] ?? ''),
			'template' => (string) ($params['template'] ?? ''),
		];
	}

	public static function templateStart($templater, &$type, &$template, array &$params)
	{
		self::push("template:$type:$template");
	}

	public static function templateEnd($templater, $type, $template, &$output)
	{
		self::pop();
		self::mark("$type:$template", '', $output);
	}

	public static function macroStart($templater, &$type, &$template, &$name, array &$arguments, array &$globalVars)
	{
		self::push("template:$type:$template");
	}

	public static function macroEnd($templater, $type, $template, &$name, &$output)
	{
		self::pop();
		self::mark("$type:$template", (string) $name, $output);
	}

	/**
	 * Puts HTML comments around the output of a template. finish() removes the ones that ended up inside a tag or a script,
	 * and the toolbar reads the rest to tell which template a part of the page comes from.
	 */
	protected static function mark(string $template, string $macro, &$output): void
	{
		self::$templates[$template] = (self::$templates[$template] ?? 0) + 1;
		if (self::$speedOnly || strpos($template, 'public:') !== 0 || !Tools::enabled('ffdkTemplates'))
		{
			return;
		}
		$text = is_string($output) || is_object($output) ? trim((string) $output) : '';
		if ($text === '' || $text[0] !== '<' || strncasecmp($text, '<!doctype', 9) === 0 || preg_match('/\.(less|css)$/', $template))
		{
			return;
		}
		$name = $template . ($macro !== '' ? "::$macro" : '');
		$output = "<!--ffdk+$name-->$output<!--ffdk-$name-->";
	}

	/** Removes the marks that a browser wouldn't read as comments. */
	public static function cleanMarks(string $html, bool $all = false): string
	{
		if (strpos($html, 'ffdk') === false)
		{
			return $html;
		}
		$mark = '/<!--ffdk[+-][\w.:-]*?-->/';
		// escaped, for example in an attribute or in JSON
		$html = preg_replace('/(?:&lt;|&amp;lt;|\\\\u003C)!--ffdk[+-][\w.:-]*?--(?:&gt;|&amp;gt;|\\\\u003E|>)/i', '', $html) ?? $html;
		if ($all)
		{
			return preg_replace($mark, '', $html) ?? $html;
		}

		$out = '';
		$pos = 0;
		$length = strlen($html);
		while ($pos < $length)
		{
			$open = strpos($html, '<', $pos);
			if ($open === false)
			{
				break;
			}
			$out .= substr($html, $pos, $open - $pos);
			if (substr_compare($html, '<!--', $open, 4) === 0)
			{
				$end = strpos($html, '-->', $open);
				$end = $end === false ? $length : $end + 3;
				$out .= substr($html, $open, $end - $open);
				$pos = $end;
				continue;
			}
			if (!preg_match('/\G<\/?([a-z][a-z0-9:-]*)/i', $html, $m, 0, $open))
			{
				$out .= '<';
				$pos = $open + 1;
				continue;
			}

			// the end of the tag, not counting > inside quotes
			$end = $open + strlen($m[0]);
			while ($end < $length && $html[$end] !== '>')
			{
				if (substr_compare($html, '<!--ffdk', $end, 8) === 0)
				{
					$end = strpos($html, '-->', $end) + 3;
					continue;
				}
				if ($html[$end] === '"' || $html[$end] === "'")
				{
					$close = strpos($html, $html[$end], $end + 1);
					$end = $close === false ? $length : $close + 1;
					continue;
				}
				$end++;
			}
			$end = min($length, $end + 1);
			$name = strtolower($m[1]);
			if ($m[0][1] !== '/' && in_array($name, ['script', 'style', 'title', 'textarea', 'noscript', 'iframe'], true))
			{
				$close = stripos($html, "</$name", $end);
				$end = $close === false ? $length : $close;
			}
			$tag = substr($html, $open, $end - $open);
			$out .= strpos($tag, '<!--ffdk') === false ? $tag : preg_replace($mark, '', $tag);
			$pos = $end;
		}
		return $out . substr($html, $pos);
	}

	// ------------------------------------------------------------ results

	public static function finish(App $app, Response $response): void
	{
		self::settle();
		self::$running = false;
		$db = $app->db();
		$log = $db->getQueryLog();
		$queryCount = $db->getQueryCount();
		$db->logQueries(\XF::$debugMode, \XF::$debugMode ? null : true);

		$report = Tools::enabled('ffdkSpeedChecker') ? self::speed($app, $log, $queryCount) : null;
		if (self::$speedOnly)
		{
			$response->contentType('application/json', 'utf-8');
			$response->body(json_encode(['code' => $response->httpCode(), 'speed' => $report], JSON_INVALID_UTF8_SUBSTITUTE));
			return;
		}

		$body = $response->body();
		if (!is_string($body))
		{
			return;
		}
		if (stripos((string) $response->contentType(), 'html') === false)
		{
			$response->body(self::cleanMarks($body, true));
			return;
		}
		$response->body(self::cleanMarks($body));
		Toolbar::insert($app, $response, ['speed' => $report, 'templates' => self::$templates, 'page' => self::$page]);
	}

	/** @return string[] type:name => add-on id */
	public static function templateOwners(array $names): array
	{
		$titles = [];
		foreach ($names AS $name)
		{
			$titles[] = explode(':', $name, 2)[1] ?? '';
		}
		if (!$titles)
		{
			return [];
		}
		$db = \XF::db();
		$owners = [];
		foreach ($db->fetchAll('SELECT type, title, addon_id FROM xf_template WHERE style_id = 0 AND title IN (' . $db->quote(array_unique($titles)) . ')') AS $row)
		{
			$owners["$row[type]:$row[title]"] = $row['addon_id'];
		}
		return $owners;
	}

	/** The add-on that started a query, or a template:type:name when it was made while showing a template. */
	protected static function querySource(?array $trace): string
	{
		$count = count($trace ?: []);
		for ($i = 0; $i < $count; $i++)
		{
			$file = strtr($trace[$i]['file'] ?? '', '\\', '/');
			if (strpos($file, '/src/addons/') !== false)
			{
				$owner = Owner::ofFile($file);
				if ($owner === 'ForumForge/DevKit')
				{
					continue;
				}
				// an extended method that only hands over to XenForo's own version didn't start the query
				$called = $trace[$i]['function'] ?? '';
				$inside = $trace[$i + 1]['function'] ?? '';
				if ($called === $inside && ($trace[$i]['type'] ?? '') !== '' && isset($trace[$i + 1]['class']))
				{
					continue;
				}
				return $owner;
			}
			if (preg_match('#/templates/l\d+/s\d+/(\w+)/([\w.-]+)\.php$#', $file, $m))
			{
				return "template:$m[1]:$m[2]";
			}
		}
		return 'XF';
	}

	protected static function speed(App $app, array $log, int $queryCount): array
	{
		$total = microtime(true) - $app->container('time.granular');

		$names = array_keys(self::$templates);
		$sources = [];
		foreach ($log AS $id => $query)
		{
			$sources[$id] = self::querySource($query['trace'] ?? null);
			if (strpos($sources[$id], 'template:') === 0)
			{
				$names[] = substr($sources[$id], 9);
			}
		}
		$owners = self::templateOwners(array_unique($names));
		$ownerOf = function (string $what) use ($owners): string
		{
			if (strpos($what, 'template:') === 0)
			{
				return ($owners[substr($what, 9)] ?? '') ?: 'XF';
			}
			if (strpos($what, 'class:') === 0)
			{
				return Owner::ofClass(substr($what, 6)) ?: 'XF';
			}
			return $what === 'page' ? 'XF' : $what;
		};

		$rows = [];
		$row = function (string $id) use (&$rows): void
		{
			if (!isset($rows[$id]))
			{
				$rows[$id] = ['id' => $id, 'title' => Owner::title($id), 'queries' => 0, 'db' => 0.0, 'templates' => 0.0, 'listeners' => 0.0];
			}
		};
		$row('XF');

		$dbTime = 0.0;
		$list = [];
		$same = [];
		foreach ($log AS $id => $query)
		{
			$time = self::queryTime($query);
			$dbTime += $time;
			$owner = $ownerOf($sources[$id]);
			$row($owner);
			$rows[$owner]['queries']++;
			$rows[$owner]['db'] += $time;

			$text = trim(preg_replace('/\s+/', ' ', $query['query']));
			// values written into the query would make equal queries look different
			$key = preg_replace(['/\'(?:[^\'\\\\]|\\\\.)*\'/', '/\b\d+\b/', '/\(\?(?:, ?\?)*\)|\(#(?:, ?#)*\)/'], ['?', '#', '(..)'], $text);
			$same[$key] = ($same[$key] ?? 0) + 1;
			$list[] = ['owner' => $owner, 'time' => $time, 'text' => \XF\Util\Str::substr($text, 0, 600), 'key' => $key];
		}
		foreach (self::$times AS $what => $time)
		{
			if ($what !== 'page')
			{
				$owner = $ownerOf($what);
				$row($owner);
				$rows[$owner][strpos($what, 'template:') === 0 ? 'templates' : 'listeners'] += $time;
			}
		}
		foreach ($rows AS &$entry)
		{
			$entry['total'] = $entry['db'] + $entry['templates'] + $entry['listeners'];
		}
		unset($entry);
		usort($rows, fn($a, $b) => ($b['id'] === 'XF') <=> ($a['id'] === 'XF') ?: $b['total'] <=> $a['total']);

		foreach ($list AS &$query)
		{
			$query['times'] = $same[$query['key']];
			unset($query['key']);
		}
		unset($query);
		usort($list, fn($a, $b) => $b['time'] <=> $a['time']);
		$repeated = array_filter($same, fn($n) => $n >= 5);
		arsort($repeated);
		$repeatedList = [];
		foreach (array_slice($repeated, 0, 5, true) AS $text => $times)
		{
			$repeatedList[] = ['text' => \XF\Util\Str::substr($text, 0, 300), 'times' => $times];
		}

		return [
			'total' => $total,
			'db' => $dbTime,
			'queries' => $queryCount,
			'memory' => memory_get_peak_usage(),
			'addons' => $rows,
			'slowest' => array_slice($list, 0, 10),
			'repeated' => $repeatedList,
		];
	}
}
