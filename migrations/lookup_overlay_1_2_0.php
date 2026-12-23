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
* Settings for the IP lookup on the Who is online page.
*/
class lookup_overlay_1_2_0 extends \phpbb\db\migration\migration
{
	public function effectively_installed()
	{
		return isset($this->config['sfsc_lookup_overlay']);
	}

	public static function depends_on()
	{
		return array('\phpbbmodders\sfscompanion\migrations\lookup_1_2_0');
	}

	public function update_data()
	{
		return array(
			// Open the Who is online lookup in an in-page overlay instead of a popup window
			array('config.add', array('sfsc_lookup_overlay', 1)),
			// Embedded Google map of the location; loads Google in the admin's browser
			array('config.add', array('sfsc_lookup_map', 0)),
		);
	}
}
