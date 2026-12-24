<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\sfscompanion\event;

use phpbb\auth\auth;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\template\template;
use phpbbmodders\sfscompanion\controller\lookup as lookup_controller;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Points the Who is online page's Whois links at SFS Companion's IP lookup,
 * and adds the IP lookup panel to the MCP's post details, report and
 * approval pages.
 */
class lookup_listener implements EventSubscriberInterface
{
	/** @var auth */
	protected $auth;

	/** @var config */
	protected $config;

	/** @var helper */
	protected $helper;

	/** @var template */
	protected $template;

	/**
	 * Constructor
	 *
	 * @param auth     $auth     Permissions of the current user
	 * @param config   $config   Board configuration (overlay setting)
	 * @param helper   $helper   Controller helper, builds the route URL
	 * @param template $template Template engine, told to load the overlay
	 */
	public function __construct(auth $auth, config $config, helper $helper, template $template)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->helper = $helper;
		$this->template = $template;
	}

	/**
	 * @return array
	 */
	public static function getSubscribedEvents()
	{
		return array(
			'core.viewonline_modify_user_row'			=> 'replace_whois_link',
			'core.mcp_post_template_data'				=> 'mcp_post_details',
			'core.mcp_report_template_data'				=> 'mcp_report_details',
			'core.mcp_queue_approve_details_template'	=> 'mcp_approve_details',
		);
	}

	/**
	 * Replace a Who is online Whois link with the IP lookup page, and load
	 * the in-page overlay when it is turned on in the ACP.
	 *
	 * phpBB only shows the IP address and Whois link to admins (USER_IP is
	 * empty otherwise), so the link is only changed when it is shown.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function replace_whois_link($event)
	{
		$template_row = $event['template_row'];

		if (empty($template_row['USER_IP']))
		{
			return;
		}

		$template_row['U_WHOIS'] = $this->helper->route('phpbbmodders_sfscompanion_lookup_session', array(
			'session_id' => $event['row']['session_id'],
		));
		$event['template_row'] = $template_row;

		if ($this->config['sfsc_lookup_overlay'])
		{
			$this->template->assign_var('S_SFSC_LOOKUP_OVERLAY', true);
		}
	}

	/**
	 * MCP post details: add the IP lookup panel, and point the post's IP
	 * link at the full IP lookup page instead of phpBB's Whois page.
	 *
	 * The "Other users from this IP" list keeps phpBB's own Whois links.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function mcp_post_details($event)
	{
		$post_info = $event['post_info'];
		if (!$this->can_lookup($post_info))
		{
			return;
		}

		$data = $event['mcp_post_template_data'];
		$data['U_WHOIS'] = $this->helper->route('phpbbmodders_sfscompanion_lookup_post', array('post_id' => (int) $post_info['post_id']));
		$event['mcp_post_template_data'] = array_merge($data, $this->panel_vars($post_info));
	}

	/**
	 * MCP report details: add the IP lookup panel.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function mcp_report_details($event)
	{
		if ($this->can_lookup($event['post_info']))
		{
			$event['report_template'] = array_merge($event['report_template'], $this->panel_vars($event['post_info']));
		}
	}

	/**
	 * MCP approval details (posts and topics waiting for approval): add the
	 * IP lookup panel.
	 *
	 * @param \phpbb\event\data $event
	 */
	public function mcp_approve_details($event)
	{
		if ($this->can_lookup($event['post_info']))
		{
			$event['post_data'] = array_merge($event['post_data'], $this->panel_vars($event['post_info']));
		}
	}

	/**
	 * Whether the panel is shown: the post has an IP address and the
	 * moderator passes the same check the lookup route enforces.
	 *
	 * @param array $post_info The post, with post_id, forum_id and poster_ip
	 * @return bool
	 */
	protected function can_lookup(array $post_info)
	{
		return !empty($post_info['poster_ip']) && !empty($post_info['post_id'])
			&& lookup_controller::can_lookup_post($this->auth, (int) $post_info['forum_id']);
	}

	/**
	 * Template variables for the panel, which loads after the page.
	 *
	 * @param array $post_info The post
	 * @return array
	 */
	protected function panel_vars(array $post_info)
	{
		$post_id = (int) $post_info['post_id'];

		return array(
			'S_SFSC_LOOKUP_PANEL'	=> true,
			'U_SFSC_LOOKUP_PANEL'	=> $this->helper->route('phpbbmodders_sfscompanion_lookup_post_panel', array('post_id' => $post_id)),
			'U_SFSC_LOOKUP_PAGE'	=> $this->helper->route('phpbbmodders_sfscompanion_lookup_post', array('post_id' => $post_id)),
		);
	}
}
