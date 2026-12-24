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

use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\template\template;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Points the Who is online page's Whois links at SFS Companion's IP lookup
 */
class lookup_listener implements EventSubscriberInterface
{
	/** @var config */
	protected $config;

	/** @var helper */
	protected $helper;

	/** @var template */
	protected $template;

	/**
	 * Constructor
	 *
	 * @param config   $config   Board configuration (overlay setting)
	 * @param helper   $helper   Controller helper, builds the route URL
	 * @param template $template Template engine, told to load the overlay
	 */
	public function __construct(config $config, helper $helper, template $template)
	{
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
			'core.viewonline_modify_user_row' => 'replace_whois_link',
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
}
