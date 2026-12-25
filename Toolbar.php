<?php

namespace ForumForge\DevKit;

use ForumForge\DevKit\Php\Index;
use XF\App;
use XF\Http\Response;

/**
 * Adds the toolbar to a page of the forum.
 */
class Toolbar
{
	/** Kinds of classes that are listed for a page, in this order. */
	const KINDS = ['controller', 'controller_plugin', 'entity', 'finder', 'repository', 'service', 'widget', 'view', 'extension', 'other'];

	/** @param array|null $recorded speed, templates and page, or null when the toolbar is closed */
	public static function insert(App $app, Response $response, ?array $recorded): void
	{
		$body = $response->body();
		if (!is_string($body) || stripos((string) $response->contentType(), 'html') === false
			|| ($end = strripos($body, '</body>')) === false
			|| !Tools::allowed() || !array_filter(Tools::parts()))
		{
			return;
		}

		$router = $app->router('public');
		$admin = $app->router('admin');
		$styleId = (int) $app->templater()->getStyleId();
		$data = [
			'open' => $recorded !== null,
			'side' => \XF::options()->ffdkButtonSide === 'right' ? 'right' : 'left',
			'cookie' => $app->config('cookie')['prefix'] . Recorder::COOKIE,
			'cookiePath' => $app->config('cookie')['path'] ?: '/',
			'text' => self::texts(),
		];
		if ($recorded !== null)
		{
			$parts = Tools::parts();
			$canStyle = \XF::visitor()->hasAdminPermission('style');
			$data += [
				'parts' => $parts,
				'style' => $styleId,
				'csrf' => $app['csrf.token'],
				'lookup' => $router->buildLink('dev-kit/lookup'),
				'classLink' => Tools::enabled('ffdkClassSearch') ? $admin->buildLink('dev-kit/classes/view', null, ['class' => 'CLASS']) : '',
				'canStyle' => $canStyle,
				'language' => \XF::language()->getLanguageCode(),
				'speed' => $recorded['speed'],
			];
			if ($parts['templates'])
			{
				$data['templates'] = self::templates($recorded['templates'], $styleId, $canStyle);
			}
			if ($parts['php'])
			{
				$data['page'] = $recorded['page'];
				$data['classes'] = self::classes($recorded['page']);
			}
		}

		$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		$script = $app->templater()->getJsUrl('forumforge/devkit/toolbar.js');
		$html = '<script type="application/json" id="ffdkData">' . $json . '</script>'
			. '<script src="' . htmlspecialchars($script) . '" defer></script>';
		$response->body(substr($body, 0, $end) . $html . substr($body, $end));
	}

	/** Texts of the script. */
	protected static function texts(): array
	{
		$texts = [];
		foreach (require __DIR__ . '/Data/texts.php' AS $name)
		{
			$texts[$name] = \XF::phrase("ffdk_ui.$name")->render('raw');
		}
		return $texts;
	}

	protected static function templates(array $counts, int $styleId, bool $links): array
	{
		$titles = [];
		foreach ($counts AS $name => $count)
		{
			if (strpos($name, 'public:') === 0)
			{
				$titles[substr($name, 7)] = $count;
			}
		}
		$list = Css::describeTemplates(array_map('strval', array_keys($titles)), $styleId);
		foreach ($list AS $title => &$entry)
		{
			$entry['count'] = $titles[$title] ?? 0;
			if (!$links)
			{
				$entry['link'] = '';
			}
		}
		unset($entry);
		ksort($list);
		return $list;
	}

	/** XenForo and add-on classes that were loaded for this page. */
	protected static function classes(array $page): array
	{
		$index = new Index();
		$list = [];
		foreach (get_declared_classes() AS $class)
		{
			$owner = Owner::ofClass($class);
			if ($owner === '' || $owner === 'ForumForge/DevKit' || strpos($class, 'XFCP_') !== false)
			{
				continue;
			}
			$kind = $index->kind($class);
			if ($owner === 'XF' && !in_array($kind, self::KINDS, true) || $owner === 'XF' && $kind === 'other' || strpos($class, 'XF\\Mvc\\') === 0)
			{
				continue;
			}
			$file = Owner::classFile($class);
			if (!$file || strpos(substr(strrchr($class, '\\'), 1), 'Abstract') === 0)
			{
				continue;
			}
			$list[] = [
				'class' => $class,
				'kind' => in_array($kind, self::KINDS, true) ? $kind : 'other',
				'file' => Owner::relativePath($file),
				'addon' => Owner::title($owner),
				'core' => $owner === 'XF',
				'short' => $index->shortName($class),
				'extends' => $index->extendedBase($class),
				'by' => array_map(fn($e) => $e['addon'], $index->extensionsOf($class)),
			];
		}
		$order = array_flip(self::KINDS);
		usort($list, fn($a, $b) => [$order[$a['kind']], $a['core'] ? 0 : 1, $a['class']] <=> [$order[$b['kind']], $b['core'] ? 0 : 1, $b['class']]);
		return $list;
	}
}
