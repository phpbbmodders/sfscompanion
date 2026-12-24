<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\sfscompanion\controller;

use phpbb\auth\auth;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\exception\http_exception;
use phpbb\language\language;
use phpbb\template\template;
use phpbbmodders\sfscompanion\core\lookup as lookup_service;
use phpbbmodders\sfscompanion\core\lookup_display;
use Symfony\Component\HttpFoundation\Response;

/**
 * IP lookup pages: for a Who is online session (shown in the Who is online
 * overlay or phpBB's Whois popup window), and for a post in the MCP (a full
 * page, and the panel the MCP post details load after the page).
 */
class lookup
{
	/** @var auth */
	protected $auth;

	/** @var config */
	protected $config;

	/** @var driver_interface */
	protected $db;

	/** @var helper */
	protected $helper;

	/** @var language */
	protected $language;

	/** @var template */
	protected $template;

	/** @var lookup_service */
	protected $lookup;

	/** @var lookup_display */
	protected $display;

	/** @var string */
	protected $sessions_table;

	/** @var string */
	protected $posts_table;

	/** @var string */
	protected $users_table;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param auth             $auth           Permissions of the current user
	 * @param config           $config         Board configuration (map setting)
	 * @param driver_interface $db             Database connection
	 * @param helper           $helper         Controller helper, renders the page
	 * @param language         $language       Language strings
	 * @param template         $template       Template engine
	 * @param lookup_service   $lookup         IP lookups
	 * @param lookup_display   $display        Turns lookups into display rows
	 * @param string           $sessions_table Sessions table name
	 * @param string           $posts_table    Posts table name
	 * @param string           $users_table    Users table name
	 * @param string           $php_ext        PHP file extension
	 */
	public function __construct(auth $auth, config $config, driver_interface $db, helper $helper, language $language, template $template, lookup_service $lookup, lookup_display $display, string $sessions_table, string $posts_table, string $users_table, string $php_ext)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->db = $db;
		$this->helper = $helper;
		$this->language = $language;
		$this->template = $template;
		$this->lookup = $lookup;
		$this->display = $display;
		$this->sessions_table = $sessions_table;
		$this->posts_table = $posts_table;
		$this->users_table = $users_table;
		$this->php_ext = $php_ext;
	}

	/**
	 * Show every lookup for a session's IP address.
	 *
	 * Admins only, as with phpBB's own Whois popup. The address is read from
	 * the session, so the page can't be used to look up any address.
	 *
	 * @param string $session_id Session id from the Who is online list
	 * @return Response
	 * @throws http_exception 403 for non-admins
	 */
	public function session(string $session_id): Response
	{
		if (!$this->auth->acl_get('a_'))
		{
			$this->language->add_lang('acp/common');
			throw new http_exception(403, 'NO_ADMIN');
		}

		$sql = 'SELECT session_ip
			FROM ' . $this->sessions_table . "
			WHERE session_id = '" . $this->db->sql_escape($session_id) . "'";
		$result = $this->db->sql_query($sql);
		$ip = (string) $this->db->sql_fetchfield('session_ip');
		$this->db->sql_freeresult($result);

		if (!filter_var($ip, FILTER_VALIDATE_IP))
		{
			$this->template->assign_var('SFSC_LOOKUP_ERROR', $this->language->lang('SFSC_LOOKUP_NO_SESSION'));

			return $this->helper->render('sfsc_lookup.html', $this->language->lang('SFSC_LOOKUP_TITLE'));
		}

		$results = $this->lookup->lookup_all($ip);

		foreach ($this->display->rows($results) as $row)
		{
			$this->template->assign_block_vars('sfsc_lookup', $row);
		}

		$record = $this->display->record($results);
		$this->template->assign_vars(array(
			'SFSC_LOOKUP_IP'			=> $ip,
			'SFSC_LOOKUP_WHOIS_SERVER'	=> $record['server'],
			'SFSC_LOOKUP_WHOIS_RECORD'	=> $record['record'],
		));

		$location = $results['location'];
		if ($location['status'] === lookup_service::STATUS_FOUND)
		{
			$lat_lon = rawurlencode($location['data']['lat'] . ',' . $location['data']['lon']);

			$this->template->assign_vars(array(
				// A plain link: nothing is sent to Google unless it is clicked
				'U_SFSC_LOOKUP_MAP'			=> 'https://www.google.com/maps?q=' . $lat_lon,
				// The embedded map loads Google in the admin's browser, so it is off unless enabled in the ACP
				'U_SFSC_LOOKUP_MAP_EMBED'	=> $this->config['sfsc_lookup_map'] ? 'https://www.google.com/maps?q=' . $lat_lon . '&amp;z=12&amp;output=embed' : '',
			));
		}

		return $this->helper->render('sfsc_lookup.html', $this->language->lang('SFSC_LOOKUP_TITLE'));
	}

	/**
	 * Full IP lookup page for a post's IP address, opened from the IP link
	 * on the MCP post details page (and when JavaScript is off).
	 *
	 * @param int $post_id Post id
	 * @return Response
	 * @throws http_exception 404 for a missing post, 403 without permission
	 */
	public function post(int $post_id): Response
	{
		$post = $this->load_post($post_id);
		$this->assign_post_lookup($post);

		$this->template->assign_var('U_SFSC_LOOKUP_BACK', append_sid(generate_board_url() . '/mcp.' . $this->php_ext, 'i=main&amp;mode=post_details&amp;p=' . (int) $post['post_id']));

		return $this->helper->render('sfsc_lookup_page.html', $this->language->lang('SFSC_LOOKUP_TITLE'));
	}

	/**
	 * The IP lookup panel under the post text in the MCP, loaded after the
	 * page so the outside services don't hold up the MCP page itself.
	 *
	 * @param int $post_id Post id
	 * @return Response The panel's HTML, without the board's header and footer
	 * @throws http_exception 404 for a missing post, 403 without permission
	 */
	public function post_panel(int $post_id): Response
	{
		$post = $this->load_post($post_id);
		$this->assign_post_lookup($post);

		$this->template->set_filenames(array('sfsc_lookup_panel' => 'sfsc_lookup_panel.html'));

		return new Response($this->template->assign_display('sfsc_lookup_panel'), 200, array(
			'Content-Type'	=> 'text/html; charset=UTF-8',
			'Cache-Control'	=> 'private, no-store',
		));
	}

	/**
	 * Whether the current user may look up a post's IP address: phpBB's own
	 * "Can view post details" (m_info) in the post's forum, plus either an
	 * admin permission or "Can use the IP lookup" (m_ip_lookup).
	 *
	 * The MCP listener uses the same rule to decide whether to show the panel.
	 *
	 * @param auth $auth     Permissions of the current user
	 * @param int  $forum_id The post's forum
	 * @return bool
	 */
	public static function can_lookup_post(auth $auth, int $forum_id): bool
	{
		return $auth->acl_get('m_info', $forum_id) && ($auth->acl_get('a_') || $auth->acl_get('m_ip_lookup', $forum_id));
	}

	/**
	 * Read a post and check that the current user may look it up.
	 *
	 * @param int $post_id Post id
	 * @return array post_id, forum_id, poster_id, poster_ip, user_email, user_type
	 * @throws http_exception 404 for a missing post, 403 without permission
	 */
	protected function load_post(int $post_id): array
	{
		$sql = 'SELECT p.post_id, p.forum_id, p.poster_id, p.poster_ip, u.user_email, u.user_type
			FROM ' . $this->posts_table . ' p
			LEFT JOIN ' . $this->users_table . ' u
				ON u.user_id = p.poster_id
			WHERE p.post_id = ' . (int) $post_id;
		$result = $this->db->sql_query($sql);
		$post = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$post)
		{
			throw new http_exception(404, 'NO_POST');
		}

		if (!self::can_lookup_post($this->auth, (int) $post['forum_id']))
		{
			throw new http_exception(403, 'NOT_AUTHORISED');
		}

		return $post;
	}

	/**
	 * Run the lookups for a post and assign them to the template.
	 *
	 * The poster's email address is looked up at Stop Forum Spam when that
	 * is switched on and the poster is a member; the address is not shown.
	 *
	 * @param array $post load_post() answer
	 */
	protected function assign_post_lookup(array $post): void
	{
		$ip = (string) $post['poster_ip'];

		if (!filter_var($ip, FILTER_VALIDATE_IP))
		{
			$this->template->assign_var('SFSC_LOOKUP_ERROR', $this->language->lang('SFSC_LOOKUP_NO_IP'));
			return;
		}

		$results = $this->lookup->lookup_all($ip);

		if ((int) $post['poster_id'] !== ANONYMOUS && (int) $post['user_type'] !== USER_IGNORE && (string) $post['user_email'] !== '')
		{
			$results['sfs_email'] = $this->lookup->sfs_email((string) $post['user_email']);
		}

		foreach ($this->display->rows($results) as $row)
		{
			$this->template->assign_block_vars('sfsc_lookup', $row);
		}

		$record = $this->display->record($results);
		$this->template->assign_vars(array(
			'SFSC_LOOKUP_IP'			=> $ip,
			'SFSC_LOOKUP_WHOIS_SERVER'	=> $record['server'],
			'SFSC_LOOKUP_WHOIS_RECORD'	=> $record['record'],
		));

		if ($results['location']['status'] === lookup_service::STATUS_FOUND)
		{
			// A plain link: nothing is sent to Google unless it is clicked
			$this->template->assign_var('U_SFSC_LOOKUP_MAP', 'https://www.google.com/maps?q=' . rawurlencode($results['location']['data']['lat'] . ',' . $results['location']['data']['lon']));
		}
	}
}
