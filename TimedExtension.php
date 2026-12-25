<?php

namespace ForumForge\DevKit;

use XF\Extension;

/**
 * Stands in for XenForo's extension object while the toolbar is open, and notes the time each add-on's event listeners take.
 */
class TimedExtension extends Extension
{
	public function __construct(Extension $original)
	{
		// shared, so that both objects always know the same classes
		$this->listeners = &$original->listeners;
		$this->classExtensions = &$original->classExtensions;
		$this->extensionMap = &$original->extensionMap;
		$this->inverseExtensionMap = &$original->inverseExtensionMap;
		$this->classAliasMap = &$original->classAliasMap;
	}

	public function fire($event, array $args = [], $hint = null)
	{
		if (empty($this->listeners[$event]))
		{
			return true;
		}

		$groups = $this->listeners[$event];
		if ($hint !== null)
		{
			$groups = $hint === '_' ? [$groups['_'] ?? []] : [$groups['_'] ?? [], $groups[$hint] ?? []];
		}
		foreach ($groups AS $callbacks)
		{
			foreach ($callbacks AS $callback)
			{
				if (!is_callable($callback))
				{
					continue;
				}
				$class = is_array($callback) ? (is_object($callback[0]) ? get_class($callback[0]) : $callback[0]) : '';
				$own = strpos($class, __NAMESPACE__ . '\\') === 0;
				if (!$own)
				{
					Recorder::push('class:' . $class);
				}
				try
				{
					$return = call_user_func_array($callback, $args);
				}
				finally
				{
					if (!$own)
					{
						Recorder::pop();
					}
				}
				if ($return === false)
				{
					return false;
				}
			}
		}
		return true;
	}
}
