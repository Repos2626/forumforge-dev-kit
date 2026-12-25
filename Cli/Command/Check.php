<?php

namespace ForumForge\DevKit\Cli\Command;

use ForumForge\DevKit\Checker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Check extends Command
{
	protected function configure()
	{
		$this
			->setName('ff-devkit:check')
			->setDescription('Checks an add-on for problems before you release it')
			->addArgument('id', InputArgument::REQUIRED, 'Add-on ID');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$id = (string) $input->getArgument('id');
		$addOn = \XF::app()->addOnManager()->getById($id);
		if (!$addOn || !$addOn->isInstalled() || $id === 'XF')
		{
			$output->writeln("<error>The add-on $id isn't installed.</error>");
			return 2;
		}
		$results = (new Checker($addOn))->run();
		$output->writeln(Checker::asText($results, $addOn->title . ' ' . $addOn->version_string), OutputInterface::OUTPUT_RAW);
		$counts = Checker::counts($results);
		$output->writeln("$counts[problem] problems, $counts[warning] warnings, $counts[note] notes");
		return $counts['problem'] ? 1 : 0;
	}
}
