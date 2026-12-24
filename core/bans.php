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

/**
* Bans on phpBB 3.3 and 4.0.
*
* phpBB 4.0 replaced the banlist table with a bans table (ban_mode and
* ban_item instead of ban_ip, ban_email and ban_userid) and dropped
* user_ban()'s exclude argument. Everything else in the extension goes
* through here so it works on both.
*/
class bans
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/**
	* @param \phpbb\db\driver\driver_interface	$db
	* @param string								$phpbb_root_path
	* @param string								$php_ext
	*/
	public function __construct(\phpbb\db\driver\driver_interface $db, $phpbb_root_path, $php_ext)
	{
		$this->db				= $db;
		$this->phpbb_root_path	= $phpbb_root_path;
		$this->php_ext			= $php_ext;
	}

	/**
	* @return bool Whether the board has phpBB 4.0's bans table
	*/
	protected function is_phpbb4()
	{
		return defined('BANS_TABLE');
	}

	/**
	* Ban one IP address, email address or username.
	*
	* @param string	$mode			'ip', 'email' or 'user'
	* @param string	$item			what to ban
	* @param int	$minutes		ban length; 0 is permanent
	* @param string	$reason			shown to administrators
	* @param string	$display_reason	shown to the banned visitor
	*/
	public function ban($mode, $item, $minutes, $reason, $display_reason)
	{
		$this->include_functions_user();

		if ($this->is_phpbb4())
		{
			user_ban($mode, $item, (int) $minutes, '', $reason, $display_reason);
		}
		else
		{
			user_ban($mode, $item, (int) $minutes, '', false, $reason, $display_reason);
		}
	}

	/**
	* @param string $ip
	* @return bool Whether an active ban already covers exactly this IP
	*/
	public function ip_is_banned($ip)
	{
		if ($this->is_phpbb4())
		{
			$sql = 'SELECT ban_id
				FROM ' . BANS_TABLE . "
				WHERE ban_mode = 'ip'
					AND ban_item = '" . $this->db->sql_escape($ip) . "'
					AND (ban_end = 0 OR ban_end > " . time() . ')';
		}
		else
		{
			// Exclusions are 3.3 only
			$sql = 'SELECT ban_id
				FROM ' . BANLIST_TABLE . "
				WHERE ban_ip = '" . $this->db->sql_escape($ip) . "'
					AND ban_exclude = 0
					AND (ban_end = 0 OR ban_end > " . time() . ')';
		}

		$result = $this->db->sql_query_limit($sql, 1);
		$banned = (bool) $this->db->sql_fetchfield('ban_id');
		$this->db->sql_freeresult($result);

		return $banned;
	}

	/**
	* @param string	$reason			the administrators' reason to match exactly
	* @param bool	$active_only	leave out bans that have ended
	* @return int[] Ids of the bans with this reason
	*/
	public function ids_by_reason($reason, $active_only = false)
	{
		$sql = 'SELECT ban_id
			FROM ' . ($this->is_phpbb4() ? BANS_TABLE : BANLIST_TABLE) . "
			WHERE ban_reason = '" . $this->db->sql_escape($reason) . "'" .
				($active_only ? ' AND (ban_end = 0 OR ban_end > ' . time() . ')' : '');
		$result = $this->db->sql_query($sql);
		$ban_ids = array_map('intval', array_column($this->db->sql_fetchrowset($result), 'ban_id'));
		$this->db->sql_freeresult($result);

		return $ban_ids;
	}

	/**
	* Lift IP bans by id; user_unban() only takes ids, so other bans are never touched.
	*
	* @param int[] $ban_ids
	*/
	public function unban_ips(array $ban_ids)
	{
		if (!$ban_ids)
		{
			return;
		}

		$this->include_functions_user();

		user_unban('ip', array_map('intval', $ban_ids));
	}

	protected function include_functions_user()
	{
		if (!function_exists('user_ban'))
		{
			include($this->phpbb_root_path . 'includes/functions_user.' . $this->php_ext);
		}
	}
}
