<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\sfscompanion\migrations;

/**
* The IP lookup panel in the MCP: its permission, the Stop Forum Spam email
* lookup, and the settings of MCP Post details enhanced (claudeai/mcpipinfo)
* when that extension was installed.
*/
class lookup_mcp_1_2_0 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['sfsc_lookup_sfs_email']);
	}

	public static function depends_on()
	{
		return array('\phpbbmodders\sfscompanion\migrations\lookup_overlay_1_2_0');
	}

	public function update_data()
	{
		return array(
			// "Can use the IP lookup", per forum and globally like m_info
			array('permission.add', array('m_ip_lookup', false)),
			array('permission.add', array('m_ip_lookup', true)),
			array('if', array(
				array('permission.role_exists', array('ROLE_MOD_STANDARD')),
				array('permission.permission_set', array('ROLE_MOD_STANDARD', 'm_ip_lookup')),
			)),
			array('if', array(
				array('permission.role_exists', array('ROLE_MOD_FULL')),
				array('permission.permission_set', array('ROLE_MOD_FULL', 'm_ip_lookup')),
			)),

			// Stop Forum Spam email lookup in the MCP panel; sends the poster's address, so off
			array('config.add', array('sfsc_lookup_sfs_email', 0)),

			array('custom', array(array($this, 'copy_mcpipinfo_settings'))),
		);
	}

	/**
	* Carry over MCP Post details enhanced's settings, if it was installed.
	*
	* Its config rows stay in the table until its data is deleted, so this
	* also works when it was disabled before SFS Companion was updated.
	*/
	public function copy_mcpipinfo_settings()
	{
		if (!isset($this->config['claudeai_mcpipinfo_cache_hours']))
		{
			return;
		}

		$key = trim((string) $this->config['claudeai_mcpipinfo_ipapi_key']);
		if ($key !== '' && preg_match('/^[A-Za-z0-9_-]{1,128}$/', $key))
		{
			$this->config->set('sfsc_lookup_location_key', $key);
		}

		$this->config->set('sfsc_lookup_location', $this->config['claudeai_mcpipinfo_ipapi_enable'] ? 1 : 0);
		$this->config->set('sfsc_lookup_sfs_ip', $this->config['claudeai_mcpipinfo_sfs_enable'] ? 1 : 0);

		// Added by a later mcpipinfo migration, so older installs may not have it
		if (isset($this->config['claudeai_mcpipinfo_sfs_email']))
		{
			$this->config->set('sfsc_lookup_sfs_email', ($this->config['claudeai_mcpipinfo_sfs_enable'] && $this->config['claudeai_mcpipinfo_sfs_email']) ? 1 : 0);
		}

		// Hours to minutes, within the IP lookups page's limit of one week
		$this->config->set('sfsc_lookup_cache_ttl', min(10080, max(0, (int) $this->config['claudeai_mcpipinfo_cache_hours'] * 60)));
	}
}
