<?php

namespace ForumForge\DevKit;

/**
 * Which features are turned on, and who may use them.
 */
class Tools
{
	/** admin navigation entry => option that turns the feature off */
	const PAGES = [
		'ffdkClasses' => 'ffdkClassSearch',
		'ffdkRelease' => 'ffdkReleaseChecker',
		'ffdkSpeed' => 'ffdkSpeedChecker',
		'ffdkDemo' => 'ffdkDemoFiller',
	];

	public static function enabled(string $option): bool
	{
		return !empty(\XF::options()->$option);
	}

	/** The parts of the toolbar on the forum that are turned on. */
	public static function parts(): array
	{
		return [
			'css' => self::enabled('ffdkCssClasses'),
			'templates' => self::enabled('ffdkTemplates'),
			'php' => self::enabled('ffdkPhpClasses'),
			'speed' => self::enabled('ffdkSpeedChecker'),
		];
	}

	public static function allowed(): bool
	{
		return \XF::visitor()->hasAdminPermission('ffdkUse');
	}
}
