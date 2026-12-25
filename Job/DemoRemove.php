<?php

namespace ForumForge\DevKit\Job;

use ForumForge\DevKit\Demo\Filler;
use XF\Job\AbstractJob;

class DemoRemove extends AbstractJob
{
	protected $defaultData = [
		'kept' => [],
		'done' => 0,
	];

	public function run($maxRunTime)
	{
		$start = microtime(true);
		$filler = new Filler($this->app);
		do
		{
			if (!$filler->removeNext($this->data['kept']))
			{
				$filler->finish();
				return $this->complete();
			}
			$this->data['done']++;
			$this->app->em()->clearEntityCache();
		}
		while (!$maxRunTime || microtime(true) - $start < $maxRunTime);

		return $this->resume();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('ffdk_removing_example_content') . ' (' . $this->data['done'] . ')';
	}

	public function canCancel()
	{
		return true;
	}

	public function canTriggerByChoice()
	{
		return false;
	}
}
