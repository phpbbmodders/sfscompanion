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

use phpbb\config\config;
use phpbbmodders\sfscompanion\core\lookup;

if (!class_exists('\phpbbmodders\stopforumspam\core\sfsapi'))
{
	require_once __DIR__ . '/fixtures/sfsapi.php';
}

/**
 * lookup with the network replaced by canned answers, recording what it sends
 */
class lookup_offline extends lookup
{
	/** @var array Whois answers by server */
	public $whois_answers = array();

	/** @var array Queries sent, as "server: query" */
	public $whois_sent = array();

	/** @var array HTTP answers by URL prefix: array(code, headers, body) or null */
	public $http_answers = array();

	/** @var array URLs fetched */
	public $http_sent = array();

	/** @var string Reverse DNS answer */
	public $host = '';

	protected function whois_query(string $server, string $query, string &$error): string
	{
		$this->whois_sent[] = $server . ': ' . $query;

		if (!isset($this->whois_answers[$server]))
		{
			$error = 'no answer from ' . $server;
			return '';
		}

		return $this->whois_answers[$server];
	}

	protected function http_get(string $url, array $headers = array()): array|null
	{
		$this->http_sent[] = $url;

		foreach ($this->http_answers as $prefix => $answer)
		{
			if (strpos($url, $prefix) === 0)
			{
				return ($answer === null) ? null : array('code' => $answer[0], 'headers' => $answer[1], 'body' => $answer[2]);
			}
		}

		return null;
	}

	protected function reverse_dns(string $ip): string
	{
		return $this->host;
	}
}

/**
 * Tests \phpbbmodders\sfscompanion\core\lookup
 */
class lookup_test extends \phpbb_test_case
{
	/** @var array Cache contents by key */
	protected $cached = array();

	/** @var config */
	protected $config;

	/** @var \PHPUnit\Framework\MockObject\MockObject|\phpbbmodders\stopforumspam\core\sfsapi */
	protected $sfsapi;

	/** @var lookup_offline */
	protected $lookup;

	protected function setUp(): void
	{
		parent::setUp();

		$this->cached = array();
		$this->config = new config(array(
			'avatar_salt'				=> 'test-salt',
			'sfsc_lookup_whois'			=> 1,
			'sfsc_lookup_hostname'		=> 1,
			'sfsc_lookup_location'		=> 1,
			'sfsc_lookup_location_key'	=> '',
			'sfsc_lookup_tor'			=> 1,
			'sfsc_lookup_sfs_ip'		=> 1,
			'sfsc_lookup_sfs_email'		=> 1,
			'sfsc_lookup_vpn'			=> 0,
			'sfsc_lookup_vpn_key'		=> '',
			'sfsc_lookup_cache_ttl'		=> 60,
			'sfsc_lookup_tor_ttl'		=> 30,
		));

		$cache = $this->getMockBuilder('\phpbb\cache\driver\driver_interface')->getMock();
		$cache->method('get')->willReturnCallback(function ($key) {
			return $this->cached[$key] ?? false;
		});
		$cache->method('put')->willReturnCallback(function ($key, $value) {
			$this->cached[$key] = $value;
		});

		$this->sfsapi = $this->getMockBuilder('\phpbbmodders\stopforumspam\core\sfsapi')
			->disableOriginalConstructor()
			->getMock();

		$this->lookup = new lookup_offline($cache, $this->config, $this->sfsapi);
	}

	public function test_summary_uses_arins_most_specific_network()
	{
		$record = "NetRange: 8.0.0.0 - 8.255.255.255\nCIDR: 8.0.0.0/8\nOrgName: Level 3 Parent, LLC\nOriginAS:\n"
			. "NetRange: 8.8.8.0 - 8.8.8.255\nCIDR: 8.8.8.0/24\nOrgName: Google LLC\nOriginAS: AS15169\nOrgAbuseEmail: network-abuse@google.com\n";

		$this->assertSame(array(
			'asn'			=> 'AS15169',
			'network'		=> '8.8.8.0/24',
			'organization'	=> 'Google LLC',
			'abuse'			=> 'network-abuse@google.com',
		), $this->lookup->summary($record, 'whois.arin.net'));
	}

	public function test_summary_uses_the_first_match_elsewhere_and_normalises_the_asn()
	{
		$record = "inetnum: 193.0.0.0 - 193.0.7.255\norg-name: RIPE NCC\nabuse-mailbox: abuse@ripe.net\n"
			. "route: 193.0.0.0/21\norigin: 3333\ninetnum: 193.0.0.0 - 193.0.23.255\n";

		$summary = $this->lookup->summary($record, 'whois.ripe.net');

		$this->assertSame('AS3333', $summary['asn']);
		$this->assertSame('193.0.0.0 - 193.0.7.255', $summary['network']);
		$this->assertSame('RIPE NCC', $summary['organization']);
		$this->assertSame('abuse@ripe.net', $summary['abuse']);
	}

	public function test_private_addresses_are_never_sent_anywhere()
	{
		$this->config['sfsc_lookup_vpn'] = 1;
		$this->config['sfsc_lookup_vpn_key'] = 'key';
		$this->sfsapi->expects($this->never())->method('sfsapi');

		foreach (array('10.0.0.5', '192.168.1.1', '127.0.0.1', 'fd00::1') as $ip)
		{
			$this->assertSame(lookup::STATUS_PRIVATE, $this->lookup->whois($ip)['status'], $ip);
			$this->assertSame(lookup::STATUS_PRIVATE, $this->lookup->location($ip)['status'], $ip);
			$this->assertSame(lookup::STATUS_PRIVATE, $this->lookup->vpn($ip)['status'], $ip);
			$this->assertSame(lookup::STATUS_PRIVATE, $this->lookup->sfs_ip($ip)['status'], $ip);
			$this->assertSame(lookup::STATUS_NOT_LISTED, $this->lookup->tor($ip)['status'], $ip);
		}

		$this->assertSame(array(), $this->lookup->whois_sent);
		$this->assertSame(array(), $this->lookup->http_sent);
	}

	public function test_services_switched_off_are_not_asked()
	{
		foreach (array('whois', 'hostname', 'location', 'tor', 'sfs_ip') as $service)
		{
			$this->config['sfsc_lookup_' . $service] = 0;
		}
		$this->sfsapi->expects($this->never())->method('sfsapi');

		$all = $this->lookup->lookup_all('8.8.8.8');

		foreach (array('whois', 'hostname', 'location', 'tor', 'vpn', 'sfs') as $section)
		{
			$this->assertSame(lookup::STATUS_OFF, $all[$section]['status'], $section);
		}
		$this->assertSame(array(), $this->lookup->whois_sent);
		$this->assertSame(array(), $this->lookup->http_sent);
	}

	public function test_vpn_check_needs_a_key()
	{
		$this->config['sfsc_lookup_vpn'] = 1;

		$this->assertSame(lookup::STATUS_OFF, $this->lookup->vpn('8.8.8.8')['status']);
		$this->assertSame(array(), $this->lookup->http_sent);
	}

	public function test_whois_follows_the_iana_referral_and_asks_arin_for_full_details()
	{
		$this->lookup->whois_answers = array(
			'whois.iana.org'	=> "refer: whois.arin.net\n",
			'whois.arin.net'	=> "NetRange: 8.8.8.0 - 8.8.8.255\n",
		);

		$result = $this->lookup->whois('8.8.8.8');

		$this->assertSame(lookup::STATUS_FOUND, $result['status']);
		$this->assertSame('whois.arin.net', $result['data']['server']);
		$this->assertSame(array('whois.iana.org: 8.8.8.8', 'whois.arin.net: n + 8.8.8.8'), $this->lookup->whois_sent);
	}

	public function test_whois_ignores_a_referral_to_an_unknown_server()
	{
		$this->lookup->whois_answers = array('whois.iana.org' => "refer: whois.example.com\n");

		$this->assertSame('whois.iana.org', $this->lookup->whois('8.8.8.8')['data']['server']);
		$this->assertSame(array('whois.iana.org: 8.8.8.8', 'whois.iana.org: 8.8.8.8'), $this->lookup->whois_sent);
	}

	public function test_whois_failure_is_reported_as_failed()
	{
		$result = $this->lookup->whois('8.8.8.8');

		$this->assertSame(lookup::STATUS_FAILED, $result['status']);
		$this->assertNotSame('', $result['error']);
	}

	public function test_location_reads_ip_api()
	{
		$this->lookup->http_answers = array(lookup::LOCATION_FREE_URL => array(200, array('x-rl' => '44', 'x-ttl' => '60'), json_encode(array(
			'status' => 'success', 'country' => 'United States', 'countryCode' => 'US', 'regionName' => 'Virginia',
			'city' => 'Ashburn', 'zip' => '20149', 'lat' => 39.03, 'lon' => -77.5, 'as' => 'AS15169 Google LLC',
			'mobile' => false, 'proxy' => false, 'hosting' => true,
		))));

		$result = $this->lookup->location('8.8.8.8');

		$this->assertSame(lookup::STATUS_FOUND, $result['status']);
		$this->assertSame('us', $result['data']['country_code']);
		$this->assertSame('Ashburn', $result['data']['city']);
		$this->assertSame('AS15169', $result['data']['asn']);
		$this->assertTrue($result['data']['hosting']);
		$this->assertStringStartsWith('http://ip-api.com/json/8.8.8.8?fields=', $this->lookup->http_sent[0]);
	}

	public function test_location_uses_the_pro_service_over_https_with_a_key()
	{
		$this->config['sfsc_lookup_location_key'] = 'abc123';

		$this->lookup->location('8.8.8.8');

		$this->assertStringStartsWith('https://pro.ip-api.com/json/8.8.8.8?fields=', $this->lookup->http_sent[0]);
		$this->assertStringEndsWith('&key=abc123', $this->lookup->http_sent[0]);
	}

	public function test_location_stops_sending_when_the_rate_limit_is_reached()
	{
		$this->lookup->http_answers = array(lookup::LOCATION_FREE_URL => array(200, array('x-rl' => '0', 'x-ttl' => '30'), json_encode(array('status' => 'success', 'country' => 'United States'))));

		$this->assertSame(lookup::STATUS_FOUND, $this->lookup->location('8.8.8.8')['status']);

		$second = $this->lookup->location('1.1.1.1');

		$this->assertSame(lookup::STATUS_FAILED, $second['status']);
		$this->assertSame('rate limited', $second['error']);
		$this->assertCount(1, $this->lookup->http_sent);
	}

	public function test_location_failure_is_failed_and_remembered_briefly()
	{
		$this->lookup->http_answers = array(lookup::LOCATION_FREE_URL => null);

		$this->assertSame(lookup::STATUS_FAILED, $this->lookup->location('8.8.8.8')['status']);
		$this->assertSame(lookup::STATUS_FAILED, $this->lookup->location('8.8.8.8')['status']);
		$this->assertCount(1, $this->lookup->http_sent);
	}

	/**
	 * @return array Stop Forum Spam answer, expected status, expected blacklisted
	 */
	public static function sfs_answers()
	{
		$now = gmdate('Y-m-d H:i:s');

		return array(
			'listed'				=> array(json_encode(array('success' => 1, 'ip' => array('appears' => 1, 'frequency' => 12, 'lastseen' => '2026-01-02 03:04:05'))), lookup::STATUS_FOUND, false),
			'blacklisted'			=> array(json_encode(array('success' => 1, 'ip' => array('appears' => 1, 'frequency' => 255, 'lastseen' => $now))), lookup::STATUS_FOUND, true),
			'255 reports long ago'	=> array(json_encode(array('success' => 1, 'ip' => array('appears' => 1, 'frequency' => 255, 'lastseen' => '2020-01-01 00:00:00'))), lookup::STATUS_FOUND, false),
			'not listed'			=> array(json_encode(array('success' => 1, 'ip' => array('appears' => 0, 'frequency' => 0))), lookup::STATUS_NOT_LISTED, null),
			'unreachable'			=> array(false, lookup::STATUS_FAILED, null),
			'cURL error'			=> array(json_encode(array('curl_error' => 'timeout')), lookup::STATUS_FAILED, null),
		);
	}

	/**
	 * @dataProvider sfs_answers
	 */
	public function test_sfs_ip($answer, $status, $blacklisted)
	{
		$this->sfsapi->expects($this->once())->method('sfsapi')->with('query', '', '8.8.8.8', '')->willReturn($answer);

		$result = $this->lookup->sfs_ip('8.8.8.8');

		$this->assertSame($status, $result['status']);
		if ($blacklisted !== null)
		{
			$this->assertSame($blacklisted, $result['data']['blacklisted']);
		}
	}

	public function test_sfs_email_sends_only_the_address_in_lower_case()
	{
		$this->sfsapi->expects($this->once())->method('sfsapi')->with('query', '', '', 'spammer@example.com')
			->willReturn(json_encode(array('success' => 1, 'email' => array('appears' => 1, 'frequency' => 4, 'lastseen' => '2026-11-30 12:00:00'))));

		$result = $this->lookup->sfs_email(' Spammer@Example.COM ');

		$this->assertSame(lookup::STATUS_FOUND, $result['status']);
		$this->assertSame(4, $result['data']['frequency']);
		$this->assertSame('2026-11-30 12:00:00', $result['data']['lastseen']);
	}

	public function test_sfs_email_not_listed_and_cached_under_a_hashed_name()
	{
		$this->sfsapi->expects($this->once())->method('sfsapi')
			->willReturn(json_encode(array('success' => 1, 'email' => array('appears' => 0, 'frequency' => 0))));

		$this->assertSame(lookup::STATUS_NOT_LISTED, $this->lookup->sfs_email('member@example.com')['status']);
		$this->assertSame(lookup::STATUS_NOT_LISTED, $this->lookup->sfs_email('member@example.com')['status']);

		$this->assertArrayHasKey($this->lookup->cache_key('sfs_email', 'member@example.com'), $this->cached);
		foreach (array_keys($this->cached) as $key)
		{
			$this->assertStringNotContainsString('example.com', $key);
		}
	}

	public function test_sfs_email_is_off_by_setting_and_refuses_invalid_addresses()
	{
		$this->sfsapi->expects($this->never())->method('sfsapi');

		$this->assertSame(lookup::STATUS_FAILED, $this->lookup->sfs_email('not an address')['status']);

		$this->config['sfsc_lookup_sfs_email'] = 0;
		$this->assertSame(lookup::STATUS_OFF, $this->lookup->sfs_email('member@example.com')['status']);
	}

	public function test_sfs_email_answer_for_the_wrong_field_is_failed()
	{
		// An IP answer to an email question is not a "not listed"
		$this->sfsapi->method('sfsapi')->willReturn(json_encode(array('success' => 1, 'ip' => array('appears' => 0))));

		$this->assertSame(lookup::STATUS_FAILED, $this->lookup->sfs_email('member@example.com')['status']);
	}

	public function test_tor_list_is_downloaded_once_and_checked_locally()
	{
		$this->lookup->http_answers = array(lookup::TOR_LIST_URL => array(200, array(), "185.220.101.1\n185.220.101.2\n"));

		$this->assertSame(lookup::STATUS_FOUND, $this->lookup->tor('185.220.101.2')['status']);
		$this->assertSame(lookup::STATUS_NOT_LISTED, $this->lookup->tor('8.8.8.8')['status']);
		$this->assertSame(array(lookup::TOR_LIST_URL), $this->lookup->http_sent);
	}

	public function test_tor_download_failure_is_failed()
	{
		$this->lookup->http_answers = array(lookup::TOR_LIST_URL => array(503, array(), ''));

		$this->assertSame(lookup::STATUS_FAILED, $this->lookup->tor('8.8.8.8')['status']);
	}

	public function test_answers_are_cached_under_names_that_hide_the_address()
	{
		$this->lookup->whois_answers = array('whois.iana.org' => "refer: whois.arin.net\n", 'whois.arin.net' => "CIDR: 8.8.8.0/24\n");

		$this->lookup->whois('8.8.8.8');
		$this->lookup->whois('8.8.8.8');

		$this->assertCount(2, $this->lookup->whois_sent);
		$this->assertArrayHasKey($this->lookup->cache_key('whois', '8.8.8.8'), $this->cached);
		foreach (array_keys($this->cached) as $key)
		{
			$this->assertStringNotContainsString('8.8.8.8', $key);
		}
	}

	public function test_nothing_is_cached_with_a_cache_time_of_0()
	{
		$this->config['sfsc_lookup_cache_ttl'] = 0;
		$this->lookup->whois_answers = array('whois.iana.org' => "refer: whois.arin.net\n", 'whois.arin.net' => "CIDR: 8.8.8.0/24\n");

		$this->lookup->whois('8.8.8.8');
		$this->lookup->whois('8.8.8.8');

		$this->assertCount(4, $this->lookup->whois_sent);
		$this->assertSame(array(), $this->cached);
	}

	public function test_lookup_all_takes_the_asn_from_ip_api_when_the_record_has_none()
	{
		$this->lookup->whois_answers = array('whois.iana.org' => "refer: whois.arin.net\n", 'whois.arin.net' => "CIDR: 8.8.8.0/24\nOriginAS:\n");
		$this->lookup->http_answers = array(lookup::LOCATION_FREE_URL => array(200, array(), json_encode(array('status' => 'success', 'as' => 'AS15169 Google LLC'))));
		$this->lookup->host = 'dns.google';
		$this->sfsapi->method('sfsapi')->willReturn(json_encode(array('success' => 1, 'ip' => array('appears' => 0))));

		$all = $this->lookup->lookup_all('8.8.8.8');

		$this->assertSame('AS15169', $all['summary']['asn']);
		$this->assertSame('8.8.8.0/24', $all['summary']['network']);
		$this->assertSame('dns.google', $all['hostname']['data']['hostname']);
		$this->assertSame(lookup::STATUS_NOT_LISTED, $all['sfs']['status']);
	}
}
