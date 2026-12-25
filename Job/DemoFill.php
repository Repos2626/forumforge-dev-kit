<?php

namespace ForumForge\DevKit\Job;

use ForumForge\DevKit\Demo\Filler;
use XF\Job\AbstractJob;

class DemoFill extends AbstractJob
{
	protected $defaultData = [
		'members' => 20,
		'threads' => 30,
		'replies' => 8,
		'pictures' => true,
		'reactions' => true,
		'membersDone' => 0,
		'threadsDone' => 0,
	];

	public function run($maxRunTime)
	{
		$start = microtime(true);
		$filler = new Filler($this->app);
		do
		{
			if ($this->data['membersDone'] < $this->data['members'])
			{
				// all names in use: go on with the threads
				$added = $filler->addMember($this->data['pictures']);
				$this->data['membersDone'] = $added ? $this->data['membersDone'] + 1 : $this->data['members'];
			}
			else if ($this->data['threadsDone'] < $this->data['threads'])
			{
				$filler->addThread($this->data['threadsDone'], $this->data['replies'], $this->data['pictures'], $this->data['reactions']);
				$this->data['threadsDone']++;
			}
			else
			{
				$filler->finish();
				return $this->complete();
			}
			$this->app->em()->clearEntityCache();
		}
		while (!$maxRunTime || microtime(true) - $start < $maxRunTime);

		return $this->resume();
	}

	public function getStatusMessage()
	{
		return \XF::phrase('ffdk_adding_example_content') . sprintf(' (%d / %d)', $this->data['membersDone'] + $this->data['threadsDone'], $this->data['members'] + $this->data['threads']);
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
