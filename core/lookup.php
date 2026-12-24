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

use phpbb\cache\driver\driver_interface as cache_driver;
use phpbb\config\config;
use phpbbmodders\stopforumspam\core\sfsapi;

/**
 * IP address lookups shared by every SFS Companion page that shows them.
 *
 * - Whois: the record from the regional registry that owns the address.
 *   IANA is asked first, and its answer names that registry's server.
 * - Host name: reverse DNS through the server's own resolver.
 * - Location: ip-api.com (free tier over HTTP, or the pro service with a key).
 * - Tor: the Tor Project's exit list, downloaded and checked locally.
 * - VPN: VPN, proxy and datacenter flags from ipapi.is (needs a key).
 * - Stop Forum Spam: IP and email addresses, through phpbbmodders/stopforumspam's
 *   own API service.
 *
 * Every lookup returns array('status' => ..., 'data' => array(), 'error' => '')
 * with one of the STATUS_* values, so "not listed" and "couldn't check" never
 * look the same. Private and reserved addresses are never sent to an outside
 * service. Each service has its own on/off switch in the ACP.
 *
 * Answers are kept in phpBB's cache for the "Lookup cache time" set in the
 * ACP (0 keeps nothing), under keyed hashes so cache file names don't reveal
 * the addresses. Failures are kept for ERROR_TTL so a service that is down
 * isn't asked again on every page view.
 */
class lookup
{
	/** The service answered and has something on the address */
	const STATUS_FOUND = 'found';

	/** The service answered and has nothing on the address */
	const STATUS_NOT_LISTED = 'not_listed';

	/** The service couldn't be asked or gave no usable answer */
	const STATUS_FAILED = 'failed';

	/** The service is turned off in the ACP */
	const STATUS_OFF = 'off';

	/** Private or reserved address: not sent to outside services */
	const STATUS_PRIVATE = 'private';

	/** Whois servers that may be asked; referrals elsewhere are ignored */
	const WHOIS_SERVERS = array(
		'whois.iana.org',
		'whois.arin.net',
		'whois.ripe.net',
		'whois.apnic.net',
		'whois.lacnic.net',
		'whois.afrinic.net',
	);

	/** Seconds to wait for a Whois server to connect or send more data */
	const WHOIS_TIMEOUT = 10;

	/** Largest Whois record kept, in bytes */
	const WHOIS_MAX_RESPONSE = 262144;

	/** Seconds to wait for an HTTP service */
	const HTTP_TIMEOUT = 4;

	/** Seconds a failed lookup is remembered */
	const ERROR_TTL = 120;

	/** ip-api.com's free tier only offers plain HTTP */
	const LOCATION_FREE_URL = 'http://ip-api.com/json/';

	/** ip-api.com's pro service, used over HTTPS when a key is set */
	const LOCATION_PRO_URL = 'https://pro.ip-api.com/json/';

	/** Fields asked from ip-api.com */
	const LOCATION_FIELDS = 'status,message,country,countryCode,regionName,city,zip,lat,lon,as,mobile,proxy,hosting';

	/** The Tor Project's list of current exit addresses, one per line */
	const TOR_LIST_URL = 'https://check.torproject.org/torbulkexitlist';

	/** VPN, proxy and datacenter detection; the flags need an API key */
	const VPN_URL = 'https://api.ipapi.is/?q=';

	/**
	 * Stop Forum Spam marks a blacklisted entry with a frequency of exactly
	 * 255 and a last-seen time of "now"; allow this many seconds of clock
	 * difference between this server and theirs.
	 */
	const SFS_BLACKLIST_WINDOW = 600;

	/** Sent with every HTTP request */
	const USER_AGENT = 'phpBB-sfscompanion';

	/** Prefix of this service's cache entries */
	const CACHE_PREFIX = '_sfsc_lookup_';

	/** @var cache_driver */
	protected $cache;

	/** @var config */
	protected $config;

	/** @var sfsapi */
	protected $sfsapi;

	/**
	 * Constructor
	 *
	 * @param cache_driver $cache  phpBB cache, holds recent answers
	 * @param config       $config Board configuration (switches, keys, cache times)
	 * @param sfsapi       $sfsapi phpbbmodders/stopforumspam's API service
	 */
	public function __construct(cache_driver $cache, config $config, sfsapi $sfsapi)
	{
		$this->cache = $cache;
		$this->config = $config;
		$this->sfsapi = $sfsapi;
	}

	/**
	 * Run every lookup for one address.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Keyed by whois, summary (asn, network, organization,
	 *               abuse; '' when unknown), hostname, location, tor, vpn and
	 *               sfs; each but summary is a lookup result
	 */
	public function lookup_all(string $ip): array
	{
		$whois = $this->whois($ip);
		$location = $this->location($ip);

		$summary = ($whois['status'] === self::STATUS_FOUND)
			? $this->summary($whois['data']['record'], $whois['data']['server'])
			: array('asn' => '', 'network' => '', 'organization' => '', 'abuse' => '');

		// ARIN often leaves OriginAS empty; ip-api.com usually knows the ASN
		if ($summary['asn'] === '' && $location['status'] === self::STATUS_FOUND)
		{
			$summary['asn'] = $location['data']['asn'];
		}

		return array(
			'whois'		=> $whois,
			'summary'	=> $summary,
			'hostname'	=> $this->hostname($ip),
			'location'	=> $location,
			'tor'		=> $this->tor($ip),
			'vpn'		=> $this->vpn($ip),
			'sfs'		=> $this->sfs_ip($ip),
		);
	}

	/**
	 * Look up the Whois record of an address.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result; data: server (host that answered), record (UTF-8 text)
	 */
	public function whois(string $ip): array
	{
		if (!$this->config['sfsc_lookup_whois'])
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!$this->is_public($ip))
		{
			return $this->result(self::STATUS_PRIVATE);
		}

		$cached = $this->cache_get('whois', $ip);
		if ($cached !== false)
		{
			return $cached;
		}

		$server = $this->find_registry($ip);

		// ARIN only lists networks briefly unless asked for full details with "n + <ip>"
		$error = '';
		$record = $this->whois_query($server, ($server === 'whois.arin.net') ? 'n + ' . $ip : $ip, $error);

		if ($record === '')
		{
			return $this->cache_error('whois', $ip, $error);
		}

		return $this->cache_put('whois', $ip, $this->result(self::STATUS_FOUND, array('server' => $server, 'record' => $record)));
	}

	/**
	 * Pick the key facts out of a Whois record.
	 *
	 * ARIN lists the widest network first and the most specific last, so its
	 * last match is used; the other registries put the specific network first.
	 *
	 * @param string $record Whois record text
	 * @param string $server Whois server that sent it
	 * @return array asn ("AS15169"), network, organization, abuse; '' when not found
	 */
	public function summary(string $record, string $server): array
	{
		$last = ($server === 'whois.arin.net');

		$asn = $this->whois_field($record, array('originas', 'origin', 'aut-num'), $last);
		$asn = preg_match('/^(?:AS)?(\d+)/i', $asn, $match) ? 'AS' . $match[1] : '';

		return array(
			'asn'			=> $asn,
			'network'		=> $this->whois_field($record, array('cidr', 'inetnum', 'inet6num', 'netrange', 'route', 'route6'), $last),
			'organization'	=> $this->whois_field($record, array('orgname', 'org-name', 'owner', 'organisation', 'descr', 'netname'), $last),
			'abuse'			=> $this->whois_field($record, array('orgabuseemail', 'abuse-mailbox', 'e-mail'), $last),
		);
	}

	/**
	 * Look up the host name of an address (reverse DNS).
	 *
	 * Uses the server's own resolver, so private addresses are looked up too.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result; data: hostname
	 */
	public function hostname(string $ip): array
	{
		if (!$this->config['sfsc_lookup_hostname'])
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!filter_var($ip, FILTER_VALIDATE_IP))
		{
			return $this->result(self::STATUS_FAILED, array(), 'invalid address');
		}

		$cached = $this->cache_get('host', $ip);
		if ($cached !== false)
		{
			return $cached;
		}

		$host = $this->reverse_dns($ip);
		$result = ($host !== '') ? $this->result(self::STATUS_FOUND, array('hostname' => $host)) : $this->result(self::STATUS_NOT_LISTED);

		return $this->cache_put('host', $ip, $result);
	}

	/**
	 * Look up where an address is, at ip-api.com.
	 *
	 * Without a key this uses the free tier over plain HTTP; with one, the
	 * pro service over HTTPS. When the free tier's rate limit is reached,
	 * nothing more is sent until it resets.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result; data: country, country_code (two lowercase
	 *               letters or ''), region, city, postal, lat, lon, asn
	 *               ("AS15169" or ''), mobile, proxy, hosting (bools)
	 */
	public function location(string $ip): array
	{
		if (!$this->config['sfsc_lookup_location'])
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!$this->is_public($ip))
		{
			return $this->result(self::STATUS_PRIVATE);
		}

		$cached = $this->cache_get('location', $ip);
		if ($cached !== false)
		{
			return $cached;
		}

		$block_key = self::CACHE_PREFIX . 'location_blocked';
		if ($this->cache->get($block_key) !== false)
		{
			return $this->result(self::STATUS_FAILED, array(), 'rate limited');
		}

		// $ip passed FILTER_VALIDATE_IP, so it is only hex digits, dots and colons
		$key = trim((string) $this->config['sfsc_lookup_location_key']);
		$url = (($key !== '') ? self::LOCATION_PRO_URL : self::LOCATION_FREE_URL) . $ip . '?fields=' . self::LOCATION_FIELDS;
		$url .= ($key !== '') ? '&key=' . rawurlencode($key) : '';

		$response = $this->http_get($url);
		if ($response === null)
		{
			return $this->cache_error('location', $ip, 'request failed');
		}

		// Stop once X-Rl reaches 0, until X-Ttl seconds have passed
		if ($response['code'] === 429 || (isset($response['headers']['x-rl']) && $response['headers']['x-rl'] === '0'))
		{
			$this->cache->put($block_key, 1, max(1, (int) ($response['headers']['x-ttl'] ?? 60)));

			if ($response['code'] === 429)
			{
				return $this->result(self::STATUS_FAILED, array(), 'rate limited');
			}
		}

		$data = json_decode($response['body'], true);
		if (!is_array($data) || ($data['status'] ?? '') !== 'success')
		{
			$message = (is_array($data) && is_scalar($data['message'] ?? null)) ? (string) $data['message'] : 'invalid response';

			return $this->cache_error('location', $ip, $message);
		}

		$country_code = strtolower((string) ($data['countryCode'] ?? ''));

		return $this->cache_put('location', $ip, $this->result(self::STATUS_FOUND, array(
			'country'		=> (string) ($data['country'] ?? ''),
			'country_code'	=> preg_match('/^[a-z]{2}$/', $country_code) ? $country_code : '',
			'region'		=> (string) ($data['regionName'] ?? ''),
			'city'			=> (string) ($data['city'] ?? ''),
			'postal'		=> (string) ($data['zip'] ?? ''),
			'lat'			=> (float) ($data['lat'] ?? 0),
			'lon'			=> (float) ($data['lon'] ?? 0),
			// "AS15169 Google LLC"
			'asn'			=> preg_match('/^AS(\d+)\b/', (string) ($data['as'] ?? ''), $match) ? 'AS' . $match[1] : '',
			'mobile'		=> !empty($data['mobile']),
			'proxy'			=> !empty($data['proxy']),
			'hosting'		=> !empty($data['hosting']),
		)));
	}

	/**
	 * Check an address against the Tor Project's exit list.
	 *
	 * Only the list is downloaded, at most once per "Tor list cache time";
	 * the address itself is never sent anywhere.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result: found when it is a Tor exit
	 */
	public function tor(string $ip): array
	{
		if (!$this->config['sfsc_lookup_tor'])
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!$this->is_public($ip))
		{
			return $this->result(self::STATUS_NOT_LISTED);
		}

		$list = $this->cache->get(self::CACHE_PREFIX . 'tor_list');

		if (!is_array($list))
		{
			$response = $this->http_get(self::TOR_LIST_URL);
			if ($response === null || $response['code'] < 200 || $response['code'] >= 300)
			{
				return $this->result(self::STATUS_FAILED, array(), 'request failed');
			}

			$list = array();
			foreach (preg_split('/\R/', $response['body']) as $line)
			{
				$line = trim($line);
				if (filter_var($line, FILTER_VALIDATE_IP))
				{
					$list[$line] = true;
				}
			}

			// An empty list means the download went wrong, not that Tor has no exits
			if (!$list)
			{
				return $this->result(self::STATUS_FAILED, array(), 'invalid response');
			}

			$this->cache->put(self::CACHE_PREFIX . 'tor_list', $list, max(1, (int) $this->config['sfsc_lookup_tor_ttl']) * 60);
		}

		return $this->result(isset($list[$ip]) ? self::STATUS_FOUND : self::STATUS_NOT_LISTED);
	}

	/**
	 * Get VPN, proxy and datacenter flags from ipapi.is.
	 *
	 * Off unless switched on with an API key: ipapi.is only sends these flags
	 * to requests with a key.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result: found when any flag is set, not listed when
	 *               none is; data: vpn, proxy, datacenter (bools), company_type
	 */
	public function vpn(string $ip): array
	{
		$key = trim((string) $this->config['sfsc_lookup_vpn_key']);
		if (!$this->config['sfsc_lookup_vpn'] || $key === '')
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!$this->is_public($ip))
		{
			return $this->result(self::STATUS_PRIVATE);
		}

		$cached = $this->cache_get('vpn', $ip);
		if ($cached !== false)
		{
			return $cached;
		}

		// The key goes in a header so it stays out of URLs and server logs
		$response = $this->http_get(self::VPN_URL . rawurlencode($ip), array('Authorization: Bearer ' . $key));
		$data = ($response !== null && $response['code'] >= 200 && $response['code'] < 300) ? json_decode($response['body'], true) : null;

		if (!is_array($data) || !empty($data['error']) || !array_key_exists('is_vpn', $data))
		{
			return $this->cache_error('vpn', $ip, ($response === null) ? 'request failed' : 'invalid response');
		}

		$flags = array(
			'vpn'			=> !empty($data['is_vpn']),
			'proxy'			=> !empty($data['is_proxy']),
			'datacenter'	=> !empty($data['is_datacenter']),
			'company_type'	=> is_array($data['company'] ?? null) ? (string) ($data['company']['type'] ?? '') : '',
		);
		$status = ($flags['vpn'] || $flags['proxy'] || $flags['datacenter']) ? self::STATUS_FOUND : self::STATUS_NOT_LISTED;

		return $this->cache_put('vpn', $ip, $this->result($status, $flags));
	}

	/**
	 * Look an address up at Stop Forum Spam, through phpbbmodders/stopforumspam.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return array Lookup result: found when listed; data: frequency,
	 *               lastseen ('Y-m-d H:i:s' UTC or ''), blacklisted (bool)
	 */
	public function sfs_ip(string $ip): array
	{
		if (!$this->config['sfsc_lookup_sfs_ip'])
		{
			return $this->result(self::STATUS_OFF);
		}

		if (!$this->is_public($ip))
		{
			return $this->result(self::STATUS_PRIVATE);
		}

		return $this->sfs_query('ip', $ip);
	}

	/**
	 * Look an email address up at Stop Forum Spam, through
	 * phpbbmodders/stopforumspam.
	 *
	 * Sends the plain address: Stop Forum Spam's hashed-email lookup has been
	 * reported to answer "not listed" for listed addresses.
	 *
	 * @param string $email Email address
	 * @return array Lookup result, as sfs_ip(); failed for an invalid address
	 */
	public function sfs_email(string $email): array
	{
		if (!$this->config['sfsc_lookup_sfs_email'])
		{
			return $this->result(self::STATUS_OFF);
		}

		$email = strtolower(trim($email));
		if (!filter_var($email, FILTER_VALIDATE_EMAIL))
		{
			return $this->result(self::STATUS_FAILED, array(), 'invalid address');
		}

		return $this->sfs_query('email', $email);
	}

	/**
	 * Ask Stop Forum Spam about one IP or email address, through the cache.
	 *
	 * @param string $field "ip" or "email"
	 * @param string $value The address, already validated
	 * @return array Lookup result
	 */
	protected function sfs_query(string $field, string $value): array
	{
		$type = 'sfs_' . $field;

		$cached = $this->cache_get($type, $value);
		if ($cached !== false)
		{
			return $cached;
		}

		// Returns the JSON answer, false when Stop Forum Spam can't be reached,
		// or JSON keyed by sfsapi::CURL_ERROR_KEY on a cURL error
		$response = ($field === 'ip')
			? $this->sfsapi->sfsapi('query', '', $value, '')
			: $this->sfsapi->sfsapi('query', '', '', $value);
		$data = is_string($response) ? json_decode($response, true) : null;

		if (!is_array($data) || (int) ($data['success'] ?? 0) !== 1 || !isset($data[$field]) || !is_array($data[$field]))
		{
			return $this->cache_error($type, $value, ($response === false) ? 'request failed' : 'invalid response');
		}

		$entry = $data[$field];
		if (empty($entry['appears']))
		{
			return $this->cache_put($type, $value, $this->result(self::STATUS_NOT_LISTED));
		}

		return $this->cache_put($type, $value, $this->result(self::STATUS_FOUND, array(
			'frequency'		=> (int) ($entry['frequency'] ?? 0),
			'lastseen'		=> is_string($entry['lastseen'] ?? null) ? $entry['lastseen'] : '',
			'blacklisted'	=> $this->sfs_blacklisted($entry),
		)));
	}

	/**
	 * Whether a Stop Forum Spam entry is a blacklist hit.
	 *
	 * Both a frequency of exactly 255 and a last-seen time of "now" are
	 * needed: busy spammers can be reported far more than 255 times, and an
	 * entry reported exactly 255 times long ago is not blacklisted. Decided
	 * when the answer arrives, because a cached answer gets old.
	 *
	 * @param array $entry The "ip" (or "email") object of the answer
	 * @return bool
	 */
	protected function sfs_blacklisted(array $entry): bool
	{
		$lastseen = $entry['lastseen'] ?? '';
		if ((int) ($entry['frequency'] ?? 0) !== 255 || !is_string($lastseen) || $lastseen === '')
		{
			return false;
		}

		$seen = strtotime($lastseen . ' UTC');

		return $seen !== false && abs(time() - $seen) <= self::SFS_BLACKLIST_WINDOW;
	}

	/**
	 * Ask IANA which regional registry owns an address.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return string Whois server; whois.iana.org if IANA names no allowed server
	 */
	protected function find_registry(string $ip): string
	{
		$error = '';
		$response = $this->whois_query('whois.iana.org', $ip, $error);

		// IPv4 answers carry "refer:", IPv6 answers carry "whois:"
		if ($response !== '' && preg_match('/^(?:refer|whois):\s*(\S+)/mi', $response, $match))
		{
			$referral = strtolower($match[1]);
			if (in_array($referral, self::WHOIS_SERVERS, true))
			{
				return $referral;
			}
		}

		return 'whois.iana.org';
	}

	/**
	 * Send one query to a Whois server on port 43.
	 *
	 * @param string $server Whois server host, one of WHOIS_SERVERS
	 * @param string $query  Text to send
	 * @param string $error  Set to the reason when the query fails
	 * @return string The answer as UTF-8 text, or '' on failure
	 */
	protected function whois_query(string $server, string $query, string &$error): string
	{
		if (!in_array($server, self::WHOIS_SERVERS, true))
		{
			$error = 'server not allowed';
			return '';
		}

		$errno = 0;
		$errstr = '';
		$socket = @fsockopen($server, 43, $errno, $errstr, self::WHOIS_TIMEOUT);
		if (!$socket)
		{
			$error = 'could not connect to ' . $server;
			return '';
		}

		stream_set_timeout($socket, self::WHOIS_TIMEOUT);

		// CRLF as per RFC 3912
		fwrite($socket, $query . "\r\n");

		$response = '';
		while (!feof($socket) && strlen($response) < self::WHOIS_MAX_RESPONSE)
		{
			$chunk = fread($socket, 8192);
			if ($chunk === false || stream_get_meta_data($socket)['timed_out'])
			{
				break;
			}
			$response .= $chunk;
		}
		fclose($socket);

		if ($response === '')
		{
			$error = 'no answer from ' . $server;
			return '';
		}

		// Some registries (LACNIC) answer in Latin-1
		if (!mb_check_encoding($response, 'UTF-8'))
		{
			$response = mb_convert_encoding($response, 'UTF-8', 'ISO-8859-1');
		}

		return $response;
	}

	/**
	 * First (or last) value of the first of several Whois fields found.
	 *
	 * @param string $record Whois record text
	 * @param array  $names  Field names, case-insensitive, in order of preference
	 * @param bool   $last   Use the last occurrence instead of the first
	 * @return string Field value, or '' if none of the fields is present
	 */
	protected function whois_field(string $record, array $names, bool $last): string
	{
		foreach ($names as $name)
		{
			if (preg_match_all('/^' . preg_quote($name, '/') . ':[ \t]*(\S[^\r\n]*)$/mi', $record, $matches) && $matches[1])
			{
				return trim($last ? end($matches[1]) : $matches[1][0]);
			}
		}

		return '';
	}

	/**
	 * Reverse DNS through the server's resolver.
	 *
	 * @param string $ip IPv4 or IPv6 address
	 * @return string Host name, or '' if it has none
	 */
	protected function reverse_dns(string $ip): string
	{
		$host = @gethostbyaddr($ip);

		return (is_string($host) && $host !== $ip) ? $host : '';
	}

	/**
	 * Minimal HTTP GET: cURL when available, otherwise PHP streams.
	 *
	 * Redirects are not followed.
	 *
	 * @param string $url     Address to fetch
	 * @param array  $headers Extra request headers ("Name: value")
	 * @return array|null code (int), headers (lowercase names), body; null when
	 *                    no answer arrived at all
	 */
	protected function http_get(string $url, array $headers = array()): array|null
	{
		$response_headers = array();

		if (function_exists('curl_init'))
		{
			$ch = curl_init($url);
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER	=> true,
				CURLOPT_CONNECTTIMEOUT	=> self::HTTP_TIMEOUT,
				CURLOPT_TIMEOUT			=> self::HTTP_TIMEOUT,
				CURLOPT_FOLLOWLOCATION	=> false,
				CURLOPT_USERAGENT		=> self::USER_AGENT,
				CURLOPT_HTTPHEADER		=> $headers,
				CURLOPT_HEADERFUNCTION	=> function ($handle, $line) use (&$response_headers) {
					$parts = explode(':', $line, 2);
					if (count($parts) === 2)
					{
						$response_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
					}

					return strlen($line);
				},
			));

			$body = curl_exec($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

			return is_string($body) ? array('code' => $code, 'headers' => $response_headers, 'body' => $body) : null;
		}

		$context = stream_context_create(array('http' => array(
			'method'			=> 'GET',
			'timeout'			=> self::HTTP_TIMEOUT,
			'ignore_errors'		=> true,
			'follow_location'	=> 0,
			'header'			=> array_merge(array('User-Agent: ' . self::USER_AGENT), $headers),
		)));

		$body = @file_get_contents($url, false, $context);
		if ($body === false)
		{
			return null;
		}

		// PHP 8.4 adds http_get_last_response_headers(); older versions fill $http_response_header
		$raw = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? array()) : ($http_response_header ?? array());

		$code = 0;
		foreach ($raw as $line)
		{
			if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match))
			{
				$code = (int) $match[1];
				continue;
			}

			$parts = explode(':', $line, 2);
			if (count($parts) === 2)
			{
				$response_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
			}
		}

		return array('code' => $code, 'headers' => $response_headers, 'body' => $body);
	}

	/**
	 * Whether an address is valid and public (not private or reserved).
	 *
	 * @param string $ip Address to check
	 * @return bool
	 */
	public function is_public(string $ip): bool
	{
		return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
	}

	/**
	 * @param string $status One of the STATUS_* values
	 * @param array  $data   What the service said
	 * @param string $error  Why it failed, for STATUS_FAILED
	 * @return array Lookup result
	 */
	protected function result(string $status, array $data = array(), string $error = ''): array
	{
		return array('status' => $status, 'data' => $data, 'error' => $error);
	}

	/**
	 * Read a cached answer.
	 *
	 * @param string $type Kind of answer
	 * @param string $ip   Address it is for
	 * @return array|false The cached result, or false if there is none
	 */
	protected function cache_get(string $type, string $ip): array|false
	{
		if ((int) $this->config['sfsc_lookup_cache_ttl'] <= 0)
		{
			return false;
		}

		$cached = $this->cache->get($this->cache_key($type, $ip));

		return is_array($cached) ? $cached : false;
	}

	/**
	 * Keep an answer for the "Lookup cache time" (0 keeps nothing).
	 *
	 * @param string $type   Kind of answer
	 * @param string $ip     Address it is for
	 * @param array  $result Lookup result to keep
	 * @return array The same result
	 */
	protected function cache_put(string $type, string $ip, array $result): array
	{
		$minutes = (int) $this->config['sfsc_lookup_cache_ttl'];
		if ($minutes > 0)
		{
			$this->cache->put($this->cache_key($type, $ip), $result, $minutes * 60);
		}

		return $result;
	}

	/**
	 * Remember a failure for ERROR_TTL seconds (unless caching is off).
	 *
	 * @param string $type  Kind of answer
	 * @param string $ip    Address it is for
	 * @param string $error Why it failed
	 * @return array The failed lookup result
	 */
	protected function cache_error(string $type, string $ip, string $error): array
	{
		$result = $this->result(self::STATUS_FAILED, array(), $error);

		if ((int) $this->config['sfsc_lookup_cache_ttl'] > 0)
		{
			$this->cache->put($this->cache_key($type, $ip), $result, self::ERROR_TTL);
		}

		return $result;
	}

	/**
	 * Cache entry name for an answer.
	 *
	 * A keyed hash, because a plain md5 of an IPv4 address can be reversed in
	 * seconds and cache file names would reveal the addresses looked up.
	 *
	 * @param string $type Kind of answer
	 * @param string $ip   Address it is for (an email address for sfs_email)
	 * @return string
	 */
	public function cache_key(string $type, string $ip): string
	{
		return self::CACHE_PREFIX . $type . '_' . hash_hmac('sha256', $ip, (string) $this->config['avatar_salt']);
	}
}
