<?php

namespace ForumForge\DevKit\XF;

use ForumForge\DevKit\Tools;

class AdminNavigation extends XFCP_AdminNavigation
{
	/** Leaves out the pages of features that are turned off in the options. */
	protected function setupFiltered()
	{
		foreach (Tools::PAGES AS $id => $option)
		{
			if (!Tools::enabled($option))
			{
				unset($this->entries[$id]);
			}
		}
		return parent::setupFiltered();
	}
}
