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
* Settings for the IP lookups (core\lookup) and their ACP page.
*/
class lookup_1_2_0 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['sfsc_lookup_cache_ttl']);
	}

	public static function depends_on()
	{
		return array('\phpbbmodders\sfscompanion\migrations\honeypot_1_1_0');
	}

	public function update_data()
	{
		return array(
			// One switch per service; only the VPN check (which needs a key) starts off
			array('config.add', array('sfsc_lookup_whois', 1)),
			array('config.add', array('sfsc_lookup_hostname', 1)),
			array('config.add', array('sfsc_lookup_location', 1)),
			// ip-api.com pro key; empty uses the free tier over plain HTTP
			array('config.add', array('sfsc_lookup_location_key', '')),
			array('config.add', array('sfsc_lookup_tor', 1)),
			array('config.add', array('sfsc_lookup_sfs_ip', 1)),
			array('config.add', array('sfsc_lookup_vpn', 0)),
			// ipapi.is key; the VPN check stays off without one
			array('config.add', array('sfsc_lookup_vpn_key', '')),
			// Minutes an answer is kept - 0 keeps nothing
			array('config.add', array('sfsc_lookup_cache_ttl', 60)),
			// Minutes the downloaded Tor exit list is kept
			array('config.add', array('sfsc_lookup_tor_ttl', 30)),

			array('module.add', array(
				'acp',
				'ACP_SFS_COMPANION',
				array(
					'module_basename'	=> '\phpbbmodders\sfscompanion\acp\main_module',
					'modes'				=> array('lookups'),
				),
			)),

			array('config.update', array('sfsc_version', '1.2.0')),
		);
	}
}
