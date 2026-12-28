<?php

namespace ForumForge\DevKit;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Create;
use XF\Util\File;

class Setup extends AbstractSetup
{
	use NameCheck;
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	public function installStep1()
	{
		$this->schemaManager()->createTable('xf_ffdk_demo', function (Create $table)
		{
			$table->addColumn('content_type', 'varbinary', 25);
			$table->addColumn('content_id', 'int');
			$table->addPrimaryKey(['content_type', 'content_id']);
		});
	}

	public function uninstallStep1()
	{
		$this->schemaManager()->dropTable('xf_ffdk_demo');
	}

	public function uninstallStep2()
	{
		File::deleteAbstractedDirectory('internal-data://ffdk');
	}
}
