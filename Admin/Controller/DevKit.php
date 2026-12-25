<?php

namespace ForumForge\DevKit\Admin\Controller;

use ForumForge\DevKit\Checker;
use ForumForge\DevKit\Css;
use ForumForge\DevKit\Demo\Filler;
use ForumForge\DevKit\Owner;
use ForumForge\DevKit\Php\Index;
use ForumForge\DevKit\Tools;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class DevKit extends AbstractController
{
	protected function preDispatchController($action, ParameterBag $params)
	{
		$this->assertAdminPermission('ffdkUse');
	}

	/** A page of a feature that is turned off says so, with a link to the options. */
	protected function assertFeature(string $page): void
	{
		$this->setSectionContext($page);
		if (!Tools::enabled(Tools::PAGES[$page]))
		{
			throw $this->exception($this->error(\XF::phrase('ffdk_feature_turned_off', [
				'link' => $this->buildLink('options/groups', ['group_id' => 'ffdk']),
			]), 403));
		}
	}

	public function actionIndex()
	{
		foreach (['ffdkClasses' => 'classes', 'ffdkRelease' => 'release', 'ffdkSpeed' => 'speed', 'ffdkDemo' => 'demo'] AS $page => $link)
		{
			if (Tools::enabled(Tools::PAGES[$page]))
			{
				return $this->redirect($this->buildLink("dev-kit/$link"));
			}
		}
		return $this->redirect($this->buildLink('options/groups', ['group_id' => 'ffdk']));
	}

	// ------------------------------------------------------------ class search

	public function actionClasses()
	{
		$this->assertFeature('ffdkClasses');

		$input = $this->filter(['q' => 'str', 'type' => 'str', 'kind' => 'str', 'addon_id' => 'str', 'style_id' => 'uint']);
		$input['type'] = $input['type'] === 'css' ? 'css' : 'php';
		$styles = $this->app->db()->fetchPairs('SELECT style_id, title FROM xf_style ORDER BY title');
		if (!isset($styles[$input['style_id']]))
		{
			$input['style_id'] = (int) $this->options()->defaultStyleId;
		}
		$kinds = array_values(array_unique(array_merge(['extension'], array_values(Index::KINDS), ['other'])));
		if (!in_array($input['kind'], $kinds, true))
		{
			$input['kind'] = '';
		}

		$total = 0;
		$results = [];
		if ($input['type'] === 'php')
		{
			$index = new Index();
			[$total, $found] = $index->search($input['q'], $input['kind'], $input['addon_id']);
			foreach ($found AS $class => $file)
			{
				if (!$index->hasClass($class))
				{
					$total--; // a file with something else in it
					continue;
				}
				$results[] = [
					'class' => $class,
					'file' => $file,
					'kind' => $index->kind($class),
					'short' => $index->shortName($class),
					'addon' => Owner::title(Owner::ofClass($class)),
					'by' => implode(', ', array_unique(array_column($index->extensionsOf($class), 'addon'))),
				];
			}
		}
		else if ($input['q'] !== '')
		{
			$words = preg_split('/[\s.]+/', strtolower($input['q']), -1, PREG_SPLIT_NO_EMPTY);
			$found = [];
			foreach ((new Css())->index($input['style_id']) AS $class => $rules)
			{
				if ((string) $class === '' || ((string) $class)[0] === '<')
				{
					continue;
				}
				$lower = strtolower((string) $class);
				foreach ($words AS $word)
				{
					if (strpos($lower, $word) === false)
					{
						continue 2;
					}
				}
				$found[$class] = [$words && $lower === $words[0] ? 0 : ($words && strpos($lower, $words[0]) === 0 ? 1 : 2), strlen($lower), (string) $class, $rules];
			}
			uasort($found, fn($a, $b) => $a <=> $b);
			$total = count($found);
			$found = array_slice($found, 0, 40, true);
			$titles = [];
			foreach ($found AS $entry)
			{
				$titles = array_merge($titles, array_column($entry[3], 0));
			}
			$templates = Css::describeTemplates($titles, $input['style_id']);
			foreach ($found AS $entry)
			{
				$rows = [];
				foreach ($entry[3] AS [$template, $line, $selector])
				{
					$rows["$template:$line"] = $rows["$template:$line"] ?? ['template' => $template, 'line' => $line, 'selector' => $selector] + ($templates[$template] ?? ['link' => '', 'addon' => '']);
				}
				$results[] = ['class' => $entry[2], 'total' => count($rows), 'more' => max(0, count($rows) - 6), 'rules' => array_slice(array_values($rows), 0, 6)];
			}
		}

		$addOns = Owner::titles();
		unset($addOns['XF']);
		$kindNames = [];
		foreach ($kinds AS $kind)
		{
			$kindNames[$kind] = \XF::phrase("ffdk_kind.$kind");
		}
		return $this->view('ForumForge\DevKit:Classes', 'ffdk_classes', [
			'input' => $input,
			'searched' => $input['q'] !== '' || $input['type'] === 'php' && ($input['kind'] !== '' || $input['addon_id'] !== ''),
			'results' => $results,
			'total' => $total,
			'styles' => $styles,
			'kinds' => $kindNames,
			'addOns' => $addOns,
		]);
	}

	public function actionClassesView()
	{
		$this->assertFeature('ffdkClasses');

		$details = (new Index())->details($this->filter('class', 'str'));
		if (!$details)
		{
			return $this->error(\XF::phrase('ffdk_class_not_found'), 404);
		}
		foreach ($details['methods'] AS $name => &$method)
		{
			$method['name'] = $name;
		}
		unset($method);
		return $this->view('ForumForge\DevKit:Classes\View', 'ffdk_class_view', [
			'details' => $details,
			'kind' => \XF::phrase("ffdk_kind.$details[kind]"),
			'kindExplain' => \XF::phrase("ffdk_kind_explain.$details[kind]"),
		]);
	}

	// ------------------------------------------------------------ release checker

	public function actionRelease()
	{
		$this->assertFeature('ffdkRelease');

		$addOns = Owner::titles();
		unset($addOns['XF']);
		$id = $this->filter('addon_id', 'str');
		$addOn = isset($addOns[$id]) ? $this->app->addOnManager()->getById($id) : null;

		$viewParams = ['addOns' => $addOns, 'addOnId' => $addOn ? $id : '', 'results' => null];
		if ($addOn && is_dir($addOn->getAddOnDirectory()))
		{
			$results = (new Checker($addOn))->run();
			$groups = [];
			foreach ($results AS $group => $list)
			{
				$groups[$group] = [
					'title' => \XF::phrase("ffdk_check.$group"),
					'explain' => \XF::phrase("ffdk_check_explain.$group"),
					'list' => $list,
				];
			}
			$title = $addOn->title . ' ' . $addOn->version_string;
			$viewParams = [
				'results' => $groups,
				'counts' => Checker::counts($results),
				'title' => $title,
				'text' => Checker::asText($results, $title),
			] + $viewParams;
		}
		return $this->view('ForumForge\DevKit:Release', 'ffdk_release', $viewParams);
	}

	// ------------------------------------------------------------ speed checker

	public function actionSpeed()
	{
		$this->assertFeature('ffdkSpeed');

		$router = $this->app->router('public');
		$pages = [$router->buildLink('canonical:forums')];
		$db = $this->app->db();
		$thread = $db->fetchRow("SELECT thread_id, title, node_id FROM xf_thread WHERE discussion_state = 'visible' AND discussion_type <> 'redirect' ORDER BY reply_count DESC LIMIT 1");
		if ($thread)
		{
			$pages[] = $router->buildLink('canonical:forums', ['node_id' => $thread['node_id']]);
			$pages[] = $router->buildLink('canonical:threads', $thread);
		}
		$pages[] = $router->buildLink('canonical:whats-new/posts');
		$pages[] = $router->buildLink('canonical:members', \XF::visitor());
		return $this->view('ForumForge\DevKit:Speed', 'ffdk_speed', ['pages' => implode("\n", $pages)]);
	}

	// ------------------------------------------------------------ demo filler

	public function actionDemo()
	{
		$this->assertFeature('ffdkDemo');

		if ($this->isPost())
		{
			if (!$this->filter('confirm', 'bool'))
			{
				return $this->error(\XF::phrase('ffdk_please_confirm_demo'));
			}
			$input = $this->filter(['members' => 'uint', 'threads' => 'uint', 'replies' => 'uint', 'pictures' => 'bool', 'reactions' => 'bool']);
			foreach (Filler::MAX AS $key => $max)
			{
				$input[$key] = min($input[$key], $max);
			}
			if (!$input['members'] && empty(Filler::counts()['user']))
			{
				return $this->error(\XF::phrase('ffdk_demo_needs_members'));
			}
			return $this->runJob('ForumForge\DevKit:DemoFill', $input);
		}
		$counts = Filler::counts();
		return $this->view('ForumForge\DevKit:Demo', 'ffdk_demo', [
			'counts' => $counts + ['user' => 0, 'thread' => 0, 'node' => 0],
			'hasContent' => (bool) $counts,
			'max' => Filler::MAX,
		]);
	}

	public function actionDemoRemove()
	{
		$this->assertFeature('ffdkDemo');

		if ($this->isPost())
		{
			return $this->runJob('ForumForge\DevKit:DemoRemove', []);
		}
		return $this->view('ForumForge\DevKit:Demo\Remove', 'ffdk_demo_remove', []);
	}

	protected function runJob(string $job, array $params)
	{
		$this->app->jobManager()->enqueueUnique('ffdkDemo', $job, $params);
		// without only_id, so that the permissions of the new forums are rebuilt too
		$reply = $this->redirect($this->buildLink('tools/run-job', null, [
			'_xfRedirect' => $this->buildLink('dev-kit/demo'),
		]));
		$reply->setPageParam('skipManualJobRun', true);
		return $reply;
	}
}
