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
 * IP lookup page for one Who is online session, shown in the Who is online
 * overlay or in phpBB's Whois popup window.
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
	 */
	public function __construct(auth $auth, config $config, driver_interface $db, helper $helper, language $language, template $template, lookup_service $lookup, lookup_display $display, string $sessions_table)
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
}
