<?php

namespace ForumForge\DevKit\Pub\Controller;

use ForumForge\DevKit\Css;
use ForumForge\DevKit\Tools;
use XF\Mvc\ParameterBag;
use XF\Mvc\Reply\AbstractReply;
use XF\Pub\Controller\AbstractController;

class DevKit extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		if (!Tools::allowed() || !Tools::enabled('ffdkCssClasses'))
		{
			throw $this->exception($this->noPermission());
		}
	}

	public function actionIndex()
	{
		return $this->redirect($this->buildLink('index'));
	}

	/** Rules in the LESS templates of the visitor's style for a list of classes. */
	public function actionLookup()
	{
		$this->assertPostOnly();

		// a style is only chosen when a page is shown, so the page sends the one it uses
		$styleId = $this->filter('style_id', 'uint');
		if ($styleId && !$this->em()->find('XF:Style', $styleId))
		{
			$styleId = 0;
		}
		$index = (new Css())->index($styleId);
		$rules = $properties = $templates = [];
		foreach (array_slice(array_unique($this->filter('classes', 'array-str')), 0, 60) AS $class)
		{
			foreach ($index[$class] ?? [] AS $rule)
			{
				$rules["$rule[0]:$rule[1]:$rule[2]"] = $rule;
				$templates[$rule[0]] = $rule[0];
				foreach ($rule[3] AS $name)
				{
					$properties[$name] = $name;
				}
			}
		}

		$canStyle = \XF::visitor()->hasAdminPermission('style');
		$templates = Css::describeTemplates(array_values($templates), $styleId);
		$properties = Css::describeProperties(array_values($properties), $styleId);
		if (!$canStyle)
		{
			foreach ($templates AS &$entry) { $entry['link'] = ''; }
			unset($entry);
			foreach ($properties AS &$entry) { $entry['link'] = ''; }
			unset($entry);
		}

		$reply = $this->message('');
		$reply->setJsonParams([
			'rules' => array_values($rules),
			'templates' => (object) $templates,
			'properties' => (object) $properties,
		]);
		return $reply;
	}

	/** These requests aren't shown in the list of online members. */
	protected function updateSessionActivity($action, ParameterBag $params, AbstractReply &$reply)
	{
	}
}
