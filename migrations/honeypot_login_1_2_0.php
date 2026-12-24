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
* Setting for the honeypot check on the login form.
*/
class honeypot_login_1_2_0 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['sfsc_hp_check_login']);
	}

	public static function depends_on()
	{
		return array('\phpbbmodders\sfscompanion\migrations\honeypot_1_1_0');
	}

	public function update_data()
	{
		return array(
			// On by default, like the honeypot's other checks
			array('config.add', array('sfsc_hp_check_login', 1)),
		);
	}
}
