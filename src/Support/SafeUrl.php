<?php
declare(strict_types=1);

namespace CourseForge\Support;

/**
 * Whether an address somebody typed is one this server should make a request to.
 *
 * Profiles carry addresses that CourseForge calls on the user's behalf: the
 * AI provider, the BookStack instance. Both are meant to be typed by a person
 * who runs those things, and a local model server on the same machine is an
 * ordinary case - so a loopback address is not refused. What is refused is
 * everything that is never a provider: a scheme other than http or https,
 * which would let cURL read a file or talk to a mail port; an address with
 * no host; and the cloud metadata service, which answers on a link-local
 * address with the credentials of the machine and is the one target every
 * server-side request has to be kept away from.
 */
final class SafeUrl
{
    /**
     * @param string $what the field, for the sentence: "the base URL of the AI account"
     * @throws HttpException when the address is not one to call
     */
    public static function assertCallable(string $url, string $what): void
    {
        $url = trim($url);
        if ($url === '') {
            return;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));

        if ($parts === false || !in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw HttpException::unprocessable(
                ucfirst($what) . ' has to be a full address starting with http:// or https://, such as '
                . 'https://api.example.com/v1.'
            );
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw HttpException::unprocessable(
                ucfirst($what) . ' must not carry a user name or password. Credentials go in their own field.'
            );
        }
        // CourseForge puts the path of each call behind what is typed here. With
        // a question mark at the end that path becomes a parameter nobody
        // reads, and the address reaches any page of the host it names.
        if (preg_match('/[?#]/', $url) === 1) {
            throw HttpException::unprocessable(
                ucfirst($what) . ' must end with its path. Leave out the question mark or the # and everything after it.'
            );
        }
        if (self::isMetadataAddress($host)) {
            throw HttpException::unprocessable(
                ucfirst($what) . ' points at the cloud metadata service, which is not a provider.'
            );
        }
        // A name is only as good as what it resolves to, and the free
        // wildcard services make any address a name: 169.254.169.254.nip.io,
        // 169-254-169-254.sslip.io and a9fea9fe.nip.io are all the metadata
        // service. Those spell the address inside the name, so they are
        // refused here, where the person typing one hears about it. DNS is
        // deliberately not asked: a resolver that sits on a name it cannot
        // find held a Save button for ten seconds per address, measured, and
        // what a name resolves to today is not what it will resolve to when
        // the request is made. That question belongs to the connection - see
        // protect().
        $embedded = self::embeddedMetadataAddress($host);
        if ($embedded !== '') {
            throw HttpException::unprocessable(
                ucfirst($what) . ' is a name for ' . $embedded . ', the cloud metadata service, which is not a provider.'
            );
        }
    }

    /**
     * Keeps one cURL request away from the metadata service, wherever it lands.
     *
     * Checking the address somebody typed is necessary and not sufficient. A
     * name can resolve to anything - and to one thing for a check and another
     * for the connection a moment later, which is the whole of a rebinding
     * attack - and a redirect can lead anywhere. So the question is asked of
     * the connection itself, once it exists: cURL knows the address it
     * actually reached.
     *
     * On PHP 8.4 and later (with libcurl 7.80) that happens before a byte is
     * sent: CURLOPT_PREREQFUNCTION runs after connecting and before the
     * request, for every hop of a redirect, and a connection that reached the
     * metadata service is abandoned there. Older PHP has no such hook, so the
     * caller asks afterwards with refusedAfter() and throws the answer away
     * unread. The request has been made by then - but these are GET and POST
     * without the token header IMDSv2 demands, and what matters is that the
     * credentials in the answer never reach anybody.
     *
     * Loopback stays allowed throughout: a model server on the same machine
     * is an ordinary, documented setup.
     *
     * @param \CurlHandle $ch
     * @param bool $refused set to true by the connection gate if it refused, so the caller can say why
     * @return string '' when the request may go ahead, otherwise the sentence that says why it may not
     */
    public static function protect($ch, string $url, bool &$refused = false): string
    {
        $parts = parse_url($url);
        $host = strtolower(trim((string)(is_array($parts) ? ($parts['host'] ?? '') : ''), '[]'));
        if ($host === '') {
            return ''; // nothing to vet; cURL refuses an address without a host on its own
        }
        if (self::isMetadataAddress($host) || self::embeddedMetadataAddress($host) !== '') {
            return 'The address ' . $host . ' is the cloud metadata service, which CourseForge never calls.';
        }

        if (defined('CURLOPT_PREREQFUNCTION') && defined('CURL_PREREQFUNC_ABORT')) {
            curl_setopt($ch, CURLOPT_PREREQFUNCTION, static function ($handle, string $address) use (&$refused): int {
                if (self::isMetadataAddress($address)) {
                    $refused = true;
                    return CURL_PREREQFUNC_ABORT;
                }
                return CURL_PREREQFUNC_OK;
            });
        }
        return '';
    }

    /**
     * After the fact, for a PHP without the connection hook: did this handle
     * end up talking to the metadata service? See protect().
     *
     * @param \CurlHandle $ch
     */
    public static function refusedAfter($ch): bool
    {
        $address = (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        return $address !== '' && self::isMetadataAddress($address);
    }

    /**
     * The metadata address a wildcard-DNS name spells inside itself, or ''.
     *
     * nip.io, sslip.io and their kind answer any name that contains an
     * address with that address: dotted (169.254.169.254.nip.io), dashed
     * (169-254-169-254.sslip.io), or as eight hex digits (a9fea9fe.nip.io),
     * with or without a prefix in front.
     */
    public static function embeddedMetadataAddress(string $host): string
    {
        $host = strtolower(rtrim($host, '.'));
        if (self::ipv4($host) !== null || @inet_pton(trim($host, '[]')) !== false) {
            return ''; // a literal, judged by isMetadataAddress() instead
        }
        $candidates = [];
        if (preg_match_all('/(?<![0-9])(\d{1,3})[.-](\d{1,3})[.-](\d{1,3})[.-](\d{1,3})(?![0-9])/', $host, $m, PREG_SET_ORDER)) {
            foreach ($m as $quad) {
                $candidates[] = $quad[1] . '.' . $quad[2] . '.' . $quad[3] . '.' . $quad[4];
            }
        }
        foreach (preg_split('/[.-]/', $host) ?: [] as $label) {
            if (preg_match('/^[0-9a-f]{8}$/', $label) === 1) {
                $candidates[] = '0x' . $label;
            }
        }
        foreach ($candidates as $candidate) {
            $value = self::ipv4($candidate);
            if ($value !== null && self::isMetadataIpv4($value)) {
                return long2ip($value);
            }
        }
        return '';
    }

    /**
     * Every address a profile document carries, checked before it is stored.
     *
     * @param array<string,mixed> $data the profile data as sent
     */
    public static function assertProfile(array $data): void
    {
        foreach ((array)($data['ai'] ?? []) as $account) {
            if (is_array($account) && trim((string)($account['base_url'] ?? '')) !== '') {
                self::assertCallable(
                    (string)$account['base_url'],
                    'the base URL of the AI account "' . (string)($account['name'] ?? '') . '"'
                );
            }
        }
        foreach ((array)($data['bookstack'] ?? []) as $instance) {
            if (is_array($instance) && trim((string)($instance['base_url'] ?? '')) !== '') {
                self::assertCallable(
                    (string)$instance['base_url'],
                    'the base URL of the BookStack instance "' . (string)($instance['name'] ?? '') . '"'
                );
            }
        }
    }

    /**
     * The addresses cloud providers answer metadata on, as a literal in any
     * spelling or as the names the well-known ones resolve it under.
     *
     * That is the link-local range 169.254.0.0/16 (AWS, GCP, Azure, Oracle,
     * DigitalOcean and the rest), Alibaba's 100.100.100.200, AWS's IPv6
     * fd00:ec2::254, IPv6 link-local fe80::/10, and the IPv4 ones again when
     * they arrive wrapped in IPv6 (::ffff:a.b.c.d, or the NAT64 prefix).
     *
     * "Any spelling" is meant literally. cURL reads a host the way inet_aton()
     * does, so 2852039166, 0xa9fea9fe, 0251.0376.0251.0376 and 169.254.43518
     * are all 169.254.169.254 to it - and inet_pton(), which this used to rely
     * on, knows only the dotted quad and let every one of them through.
     */
    public static function isMetadataAddress(string $host): bool
    {
        $host = strtolower(rtrim(trim($host, '[]'), '.'));
        if (in_array($host, ['metadata.google.internal', 'metadata', 'instance-data'], true)) {
            return true;
        }
        $v4 = self::ipv4($host);
        if ($v4 !== null) {
            return self::isMetadataIpv4($v4);
        }
        $packed = @inet_pton($host);
        if ($packed === false || strlen($packed) !== 16) {
            return false;
        }
        // Amazon's, Google's and Oracle's.
        if (in_array($packed, [inet_pton('fd00:ec2::254'), inet_pton('fd20:ce::254'), inet_pton('fd00:c1::a9fe:a9fe')], true)) {
            return true;
        }
        // fe80::/10: the first ten bits are 1111111010.
        if (ord($packed[0]) === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) {
            return true;
        }
        // An IPv4 address carried in IPv6: mapped (::ffff:0:0/96) or NAT64
        // (64:ff9b::/96), the latter being how an IPv6-only subnet reaches
        // IPv4 at all.
        $prefix = substr($packed, 0, 12);
        if ($prefix === str_repeat("\0", 10) . "\xff\xff" || $prefix === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
            $tail = unpack('N', substr($packed, 12, 4));
            return is_array($tail) && self::isMetadataIpv4((int)$tail[1]);
        }
        return false;
    }

    private static function isMetadataIpv4(int $address): bool
    {
        return ($address >> 16) === 0xa9fe          // 169.254.0.0/16
            || $address === 0x646464c8;             // 100.100.100.200
    }

    /**
     * An IPv4 address the way inet_aton() and cURL read one, as a number.
     *
     * One to four parts separated by dots, each decimal, octal with a leading
     * zero, or hexadecimal with 0x; the last part fills every byte the others
     * left, so "169.254.43518" is 169.254.169.254 and "2852039166" is too.
     * Anything else - including a part out of range - is not an address, and
     * null says so.
     */
    public static function ipv4(string $host): ?int
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === '' || strlen($host) > 64 || preg_match('/^[0-9a-fx.]+$/', $host) !== 1) {
            return null;
        }
        $parts = explode('.', $host);
        $count = count($parts);
        if ($count > 4) {
            return null;
        }
        $values = [];
        foreach ($parts as $part) {
            if (preg_match('/^0x[0-9a-f]{0,8}$/', $part) === 1) {
                $values[] = $part === '0x' ? 0 : (int)hexdec(substr($part, 2));
            } elseif (preg_match('/^0[0-7]{0,11}$/', $part) === 1) {
                $values[] = (int)octdec($part);
            } elseif (preg_match('/^[1-9][0-9]{0,9}$/', $part) === 1) {
                $values[] = (int)$part;
            } else {
                return null;
            }
        }
        $address = 0;
        for ($i = 0; $i < $count - 1; $i++) {
            if ($values[$i] > 255) {
                return null;
            }
            $address = ($address << 8) | $values[$i];
        }
        $room = 8 * (4 - ($count - 1));          // the bits the last part may fill
        $last = $values[$count - 1];
        if ($last >= (1 << $room)) {
            return null;
        }
        return ($address << $room) | $last;
    }

    /**
     * An address this installation is reached at, tidied - or null when what was
     * typed is not one.
     *
     * filter_var() is no judge of it: it refuses an umlaut and an underscore,
     * which real host names have, and it accepts `javascript://` and `ftp://`,
     * from which a scheduler URL and a link in somebody's wiki were then built.
     */
    public static function webAddress(string $value): ?string
    {
        if (preg_match('~^(https?)://(\[[0-9a-f:.]+\]|[^\s/?#@:\[\]]+)(:\d{1,5})?(/[^\s?#]*)?$~iu', trim($value), $m) !== 1) {
            return null;
        }
        $host = mb_strtolower($m[2]);
        if (preg_match('/[^\x00-\x7F]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $host = (string)idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        }
        if (preg_match('/^(\[.+\]|[\p{L}\p{N}]([\p{L}\p{N}._-]*[\p{L}\p{N}])?)$/u', $host) !== 1) {
            return null;
        }
        return strtolower($m[1]) . '://' . $host . ($m[3] ?? '') . rtrim($m[4] ?? '', '/');
    }

    /**
     * Whether a host name has the shape of one, for the addresses this
     * installation hands out about itself.
     *
     * `Host` is a request header, which is to say a string a client chose. A
     * URL built from it is only as trustworthy as that string, so anything
     * that is not a host name, an IP literal, or either with a port is
     * refused - and the caller falls back to something it knows.
     */
    public static function isHostShaped(string $host): bool
    {
        return $host !== ''
            && strlen($host) <= 255
            && preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*)(:\d{1,5})?$/i', $host) === 1;
    }
}
