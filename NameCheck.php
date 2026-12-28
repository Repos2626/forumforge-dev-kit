<?php

namespace ForumForge\DevKit;

/**
 * Warns before an installation or upgrade when an address or BB code of this add-on already belongs to something else on the forum.
 * XenForo gives a name to the last add-on that is installed, without saying so.
 */
trait NameCheck
{
	public function checkRequirements(&$errors = [], &$warnings = [])
	{
		$this->checkNames($warnings);
	}

	/** BB codes that are added in code, and so are not in bb_codes.xml. */
	protected function getOwnBbCodes(): array
	{
		return [];
	}

	protected function checkNames(&$warnings): void
	{
		$db = $this->db();
		$addOnId = $this->addOn->getAddOnId();
		$titles = $db->fetchPairs('SELECT addon_id, title FROM xf_addon');

		$used = [];
		foreach ($this->getDataEntries('routes') AS $entry)
		{
			$type = (string) $entry['route_type'];
			$owner = $db->fetchOne('
				SELECT addon_id FROM xf_route
				WHERE route_type = ? AND route_prefix = ? AND sub_name = ? AND addon_id NOT IN (?, ?)
			', [$type, (string) $entry['route_prefix'], (string) $entry['sub_name'], $addOnId, '']);
			if ($owner)
			{
				$start = ['admin' => 'admin.php?', 'api' => 'api/'][$type] ?? '';
				$used[$owner][$start . $entry['route_prefix'] . '/'] = true;
			}
		}
		foreach ($used AS $owner => $addresses)
		{
			$warnings[] = 'The add-on "' . ($titles[$owner] ?? $owner) . '" already uses this address: ' . implode(', ', array_keys($addresses))
				. '. If you continue, its pages there stop working, because an address can only belong to one add-on.';
		}

		$codes = $this->getOwnBbCodes();
		foreach ($this->getDataEntries('bb_codes') AS $entry)
		{
			$codes[] = (string) $entry['bb_code_id'];
		}
		foreach ($codes AS $code)
		{
			$owner = $db->fetchOne('SELECT addon_id FROM xf_bb_code WHERE bb_code_id = ? AND addon_id <> ?', [$code, $addOnId]);
			if (is_string($owner))
			{
				$warnings[] = 'The BB code [' . strtoupper($code) . '] is already used by '
					. ($owner === '' ? 'a custom BB code of this forum' : 'the add-on "' . ($titles[$owner] ?? $owner) . '"')
					. '. If you continue, only one of the two works, and messages with the other one are no longer shown correctly.';
			}
		}
	}

	/** @return iterable<\SimpleXMLElement> */
	protected function getDataEntries(string $type): iterable
	{
		$file = __DIR__ . "/_data/$type.xml";
		$xml = is_readable($file) ? @simplexml_load_file($file) : false;

		return $xml ? $xml->children() : [];
	}
}
