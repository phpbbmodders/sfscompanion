<?php
/**
 *
 * SFS Companion extension for the phpBB Forum Software package
 *
 * @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace phpbbmodders\sfscompanion\tests\core;

use phpbbmodders\sfscompanion\core\lookup;
use phpbbmodders\sfscompanion\core\lookup_display;

/**
 * Tests \phpbbmodders\sfscompanion\core\lookup_display
 */
class lookup_display_test extends \phpbb_test_case
{
	/** @var lookup_display */
	protected $display;

	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;
		if (!function_exists('utf8_htmlspecialchars'))
		{
			require_once $phpbb_root_path . 'includes/utf/utf_tools.' . $phpEx;
		}

		// Language keys come back as "KEY" or "KEY(arg, arg)", so the tests can see which was used
		$language = $this->getMockBuilder('\phpbb\language\language')->disableOriginalConstructor()->getMock();
		$language->method('lang')->willReturnCallback(function () {
			$args = func_get_args();
			$key = array_shift($args);
			return $args ? $key . '(' . implode(', ', $args) . ')' : $key;
		});

		$this->display = new lookup_display($language);
	}

	/**
	 * @param string $status
	 * @param array  $data
	 * @param string $error
	 * @return array
	 */
	protected function answer($status, array $data = array(), $error = '')
	{
		return array('status' => $status, 'data' => $data, 'error' => $error);
	}

	/**
	 * @return array lookup_all() answer for 8.8.8.8 with everything found
	 */
	protected function results()
	{
		return array(
			'whois'		=> $this->answer(lookup::STATUS_FOUND, array('server' => 'whois.arin.net', 'record' => "OrgName: <b>Google</b> & co\n")),
			'summary'	=> array('asn' => 'AS15169', 'network' => '8.8.8.0/24', 'organization' => '<script>x</script>', 'abuse' => ''),
			'hostname'	=> $this->answer(lookup::STATUS_FOUND, array('hostname' => 'dns.google')),
			'location'	=> $this->answer(lookup::STATUS_FOUND, array('city' => 'Ashburn', 'region' => '', 'country' => 'United States', 'mobile' => false, 'proxy' => false, 'hosting' => true)),
			'tor'		=> $this->answer(lookup::STATUS_NOT_LISTED),
			'vpn'		=> $this->answer(lookup::STATUS_OFF),
			'sfs'		=> $this->answer(lookup::STATUS_FOUND, array('frequency' => 3, 'lastseen' => '2026-12-01 10:00:00', 'blacklisted' => false)),
		);
	}

	/**
	 * @param array  $rows
	 * @param string $label
	 * @return array
	 */
	protected function row(array $rows, $label)
	{
		foreach ($rows as $row)
		{
			if ($row['LABEL'] === $label)
			{
				return $row;
			}
		}
		$this->fail('No row ' . $label);
	}

	public function test_rows_escape_text_from_outside()
	{
		$rows = $this->display->rows($this->results());

		$this->assertSame('&lt;script&gt;x&lt;/script&gt;', $this->row($rows, 'SFSC_LOOKUP_ORGANIZATION')['VALUE']);

		$record = $this->display->record($this->results());
		$this->assertSame('whois.arin.net', $record['server']);
		$this->assertSame("OrgName: &lt;b&gt;Google&lt;/b&gt; &amp; co\n", $record['record']);
	}

	public function test_a_field_missing_from_the_record_is_not_listed()
	{
		$abuse = $this->row($this->display->rows($this->results()), 'SFSC_LOOKUP_ABUSE');

		$this->assertSame(lookup::STATUS_NOT_LISTED, $abuse['STATE']);
		$this->assertSame('SFSC_LOOKUP_NOT_FOUND', $abuse['VALUE']);
	}

	public function test_location_and_connection_flags()
	{
		$rows = $this->display->rows($this->results());

		$this->assertSame('Ashburn, United States', $this->row($rows, 'SFSC_LOOKUP_LOCATION')['VALUE']);

		$connection = $this->row($rows, 'SFSC_LOOKUP_CONNECTION');
		$this->assertSame('SFSC_LOOKUP_FLAG_HOSTING', $connection['VALUE']);
		$this->assertTrue($connection['S_WARN']);
	}

	public function test_states_have_their_own_text()
	{
		$results = $this->results();
		$results['location'] = $this->answer(lookup::STATUS_FAILED, array(), 'rate limited');
		$results['sfs'] = $this->answer(lookup::STATUS_PRIVATE);

		$rows = $this->display->rows($results);

		$this->assertSame('SFSC_LOOKUP_STATE_FAILED(rate limited)', $this->row($rows, 'SFSC_LOOKUP_LOCATION')['VALUE']);
		$this->assertSame(lookup::STATUS_FAILED, $this->row($rows, 'SFSC_LOOKUP_LOCATION')['STATE']);
		$this->assertSame('SFSC_LOOKUP_STATE_PRIVATE', $this->row($rows, 'SFSC_LOOKUP_SFS')['VALUE']);
		$this->assertSame('SFSC_LOOKUP_STATE_OFF', $this->row($rows, 'SFSC_LOOKUP_VPN')['VALUE']);
		$this->assertSame('SFSC_LOOKUP_TOR_NOT_EXIT', $this->row($rows, 'SFSC_LOOKUP_TOR')['VALUE']);
	}

	public function test_listings_are_warnings()
	{
		$results = $this->results();
		$results['tor'] = $this->answer(lookup::STATUS_FOUND);
		$results['sfs']['data']['blacklisted'] = true;

		$rows = $this->display->rows($results);

		$this->assertTrue($this->row($rows, 'SFSC_LOOKUP_TOR')['S_WARN']);
		$sfs = $this->row($rows, 'SFSC_LOOKUP_SFS');
		$this->assertTrue($sfs['S_WARN']);
		$this->assertSame('SFSC_LOOKUP_SFS_LISTED(3, 2026-12-01 10:00:00) SFSC_LOOKUP_SFS_BLACKLISTED', $sfs['VALUE']);
	}

	public function test_no_record_without_a_whois_answer()
	{
		$results = $this->results();
		$results['whois'] = $this->answer(lookup::STATUS_PRIVATE);

		$this->assertSame(array('server' => '', 'record' => ''), $this->display->record($results));
	}

	public function test_email_row_only_when_the_email_was_looked_up()
	{
		$results = $this->results();
		$this->assertNotContains('SFSC_LOOKUP_SFS_EMAIL', array_column($this->display->rows($results), 'LABEL'));

		$results['sfs_email'] = $this->answer(lookup::STATUS_FOUND, array('frequency' => 2, 'lastseen' => '2026-12-02 08:00:00', 'blacklisted' => false));
		$email = $this->row($this->display->rows($results), 'SFSC_LOOKUP_SFS_EMAIL');

		$this->assertTrue($email['S_WARN']);
		$this->assertSame('SFSC_LOOKUP_SFS_LISTED(2, 2026-12-02 08:00:00)', $email['VALUE']);

		$results['sfs_email'] = $this->answer(lookup::STATUS_OFF);
		$this->assertSame('off', $this->row($this->display->rows($results), 'SFSC_LOOKUP_SFS_EMAIL')['STATE']);
	}
}
