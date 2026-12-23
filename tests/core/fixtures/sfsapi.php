<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\stopforumspam\core;

/**
 * Stand-in for phpbbmodders/stopforumspam's API service, loaded only when
 * that extension isn't installed (as in CI), so the tests can mock it.
 */
class sfsapi
{
	const CURL_ERROR_KEY = 'curl_error';

	public function sfsapi($type, $username, $userip, $useremail, $evidence = '', $apikey = '')
	{
		return false;
	}
}
