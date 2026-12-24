<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\sfscompanion\core;

use phpbb\language\language;

/**
 * Turns lookup::lookup_all() results into rows for display, so the ACP
 * lookup page and the board's lookup page show the same thing.
 *
 * Every text in a row is HTML-escaped: Whois records and host names come
 * from outside, and phpBB templates do not escape variables.
 */
class lookup_display
{
	/** @var language */
	protected $language;

	/**
	 * Constructor
	 *
	 * @param language $language Language strings (sfscompanion.php is loaded on every page)
	 */
	public function __construct(language $language)
	{
		$this->language = $language;
	}

	/**
	 * One row per fact.
	 *
	 * @param array $results lookup::lookup_all() answer, optionally with an
	 *                       sfs_email key holding a lookup::sfs_email() answer
	 * @return array Rows of LABEL, STATE (a lookup::STATUS_* value, used as a
	 *               CSS class), VALUE (escaped HTML) and S_WARN (a check
	 *               raised a concern), ready for assign_block_vars()
	 */
	public function rows(array $results): array
	{
		$rows = array();

		// Facts from the Whois record (with ip-api.com's ASN as a fallback)
		foreach (array('asn' => 'SFSC_LOOKUP_ASN', 'network' => 'SFSC_LOOKUP_NETWORK', 'organization' => 'SFSC_LOOKUP_ORGANIZATION', 'abuse' => 'SFSC_LOOKUP_ABUSE') as $field => $label)
		{
			$value = $results['summary'][$field];
			$rows[] = ($value !== '')
				? $this->row($label, lookup::STATUS_FOUND, $value)
				: $this->state_row($label, $results['whois']);
		}

		$host = $results['hostname'];
		$rows[] = ($host['status'] === lookup::STATUS_FOUND)
			? $this->row('SFSC_LOOKUP_HOSTNAME', lookup::STATUS_FOUND, $host['data']['hostname'])
			: $this->state_row('SFSC_LOOKUP_HOSTNAME', $host, 'SFSC_LOOKUP_NO_HOSTNAME');

		$location = $results['location'];
		if ($location['status'] === lookup::STATUS_FOUND)
		{
			$place = implode(', ', array_filter(array($location['data']['city'], $location['data']['region'], $location['data']['country']), 'strlen'));
			$rows[] = $this->row('SFSC_LOOKUP_LOCATION', lookup::STATUS_FOUND, $place);

			$flags = $this->flags($location['data'], array('mobile', 'proxy', 'hosting'));
			$rows[] = $this->row('SFSC_LOOKUP_CONNECTION', lookup::STATUS_FOUND, $flags ?: $this->language->lang('SFSC_LOOKUP_FLAG_NONE'), $location['data']['proxy'] || $location['data']['hosting']);
		}
		else
		{
			$rows[] = $this->state_row('SFSC_LOOKUP_LOCATION', $location);
		}

		$tor = $results['tor'];
		$rows[] = ($tor['status'] === lookup::STATUS_FOUND)
			? $this->row('SFSC_LOOKUP_TOR', lookup::STATUS_FOUND, $this->language->lang('SFSC_LOOKUP_TOR_EXIT'), true)
			: $this->state_row('SFSC_LOOKUP_TOR', $tor, 'SFSC_LOOKUP_TOR_NOT_EXIT');

		$vpn = $results['vpn'];
		if (in_array($vpn['status'], array(lookup::STATUS_FOUND, lookup::STATUS_NOT_LISTED), true))
		{
			$flags = $this->flags($vpn['data'], array('vpn', 'proxy', 'datacenter'));
			$rows[] = $this->row('SFSC_LOOKUP_VPN', $vpn['status'], $flags ?: $this->language->lang('SFSC_LOOKUP_FLAG_NONE'), $flags !== '');
		}
		else
		{
			$rows[] = $this->state_row('SFSC_LOOKUP_VPN', $vpn);
		}

		$rows[] = $this->sfs_row('SFSC_LOOKUP_SFS', $results['sfs']);

		// Only the MCP panel looks up the poster's email address; the address itself is never shown
		if (isset($results['sfs_email']))
		{
			$rows[] = $this->sfs_row('SFSC_LOOKUP_SFS_EMAIL', $results['sfs_email']);
		}

		return $rows;
	}

	/**
	 * Row for a Stop Forum Spam lookup (IP or email address).
	 *
	 * @param string $label  Language key of the row's label
	 * @param array  $result lookup::sfs_ip() or lookup::sfs_email() answer
	 * @return array
	 */
	protected function sfs_row(string $label, array $result): array
	{
		if ($result['status'] !== lookup::STATUS_FOUND)
		{
			return $this->state_row($label, $result, 'SFSC_LOOKUP_SFS_NOT_LISTED');
		}

		$text = $this->language->lang('SFSC_LOOKUP_SFS_LISTED', $result['data']['frequency'], $result['data']['lastseen']);
		$text .= $result['data']['blacklisted'] ? ' ' . $this->language->lang('SFSC_LOOKUP_SFS_BLACKLISTED') : '';

		return $this->row($label, lookup::STATUS_FOUND, $text, true);
	}

	/**
	 * The Whois record, for display under the rows.
	 *
	 * @param array $results lookup::lookup_all() answer
	 * @return array server and record (both escaped), '' when there is no record
	 */
	public function record(array $results): array
	{
		$whois = $results['whois'];
		if ($whois['status'] !== lookup::STATUS_FOUND)
		{
			return array('server' => '', 'record' => '');
		}

		return array(
			'server'	=> utf8_htmlspecialchars($whois['data']['server']),
			'record'	=> utf8_htmlspecialchars($whois['data']['record']),
		);
	}

	/**
	 * @param string $label Language key of the row's label
	 * @param string $state A lookup::STATUS_* value
	 * @param string $value Text to show, not yet escaped
	 * @param bool   $warn  Whether the value raises a concern
	 * @return array
	 */
	protected function row(string $label, string $state, string $value, bool $warn = false): array
	{
		return array(
			'LABEL'		=> $this->language->lang($label),
			'STATE'		=> $state,
			'VALUE'		=> utf8_htmlspecialchars($value),
			'S_WARN'	=> $warn,
		);
	}

	/**
	 * Row for a lookup that has nothing to show: turned off, private
	 * address, failed, or not listed.
	 *
	 * @param string $label      Language key of the row's label
	 * @param array  $result     A lookup result
	 * @param string $not_listed Language key for "not listed", where the service has its own
	 * @return array
	 */
	protected function state_row(string $label, array $result, string $not_listed = 'SFSC_LOOKUP_NOT_FOUND'): array
	{
		switch ($result['status'])
		{
			case lookup::STATUS_OFF:
				$text = $this->language->lang('SFSC_LOOKUP_STATE_OFF');
			break;

			case lookup::STATUS_PRIVATE:
				$text = $this->language->lang('SFSC_LOOKUP_STATE_PRIVATE');
			break;

			case lookup::STATUS_FAILED:
				$text = $this->language->lang('SFSC_LOOKUP_STATE_FAILED', $result['error']);
			break;

			default:
				$text = $this->language->lang($not_listed);
			break;
		}

		// A Whois record that lacks one field is "not listed" for that row
		$state = ($result['status'] === lookup::STATUS_FOUND) ? lookup::STATUS_NOT_LISTED : $result['status'];

		return $this->row($label, $state, $text);
	}

	/**
	 * Names of the flags that are set, joined with commas.
	 *
	 * @param array $data  Lookup data with boolean flags
	 * @param array $names Flags to check, each with a SFSC_LOOKUP_FLAG_* language key
	 * @return string '' when none is set
	 */
	protected function flags(array $data, array $names): string
	{
		$set = array();
		foreach ($names as $name)
		{
			if (!empty($data[$name]))
			{
				$set[] = $this->language->lang('SFSC_LOOKUP_FLAG_' . strtoupper($name));
			}
		}

		return implode(', ', $set);
	}
}
