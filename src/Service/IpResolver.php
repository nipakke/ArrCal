<?php

declare(strict_types=1);

namespace ArrCal\Service;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Resolves the real client IP, handling reverse-proxy forwarding.
 *
 * Supports five operating modes via the TRUST_PROXY env var:
 *
 *  - "auto" (default): trust forwarding headers only when REMOTE_ADDR is a
 *                      local/private or Cloudflare proxy; walk the header from
 *                      the right, skipping known proxies.
 *  - "0" | "disabled": never trust proxies — use REMOTE_ADDR directly.
 *  - "1"              : use the rightmost value of PROXY_IP_HEADER.
 *  - "cloudflare"     : validate REMOTE_ADDR is a Cloudflare IP before trusting
 *                       the CF-Connecting-IP header.
 *  - "traefik"        : trust PROXY_IP_HEADER only when REMOTE_ADDR is on a
 *                       Docker/local network.
 *
 * Unknown modes behave like "0". PROXY_IP_HEADER overrides the header name used
 * for the forwarded chain (default: "X-Forwarded-For").
 */
final class IpResolver
{
    /** @var list<array{string, string}> IPv4 private / loopback CIDR blocks */
    private const PRIVATE_RANGES_V4 = [
        ['10.0.0.0', '10.255.255.255'],
        ['172.16.0.0', '172.31.255.255'],
        ['192.168.0.0', '192.168.255.255'],
        ['127.0.0.0', '127.255.255.255'],
    ];

    /** @var list<string> IPv6 private / loopback CIDR blocks */
    private const PRIVATE_CIDRS_V6 = [
        '::1/128',
        'fc00::/7',
    ];

    /** Cloudflare IPv4 CIDRs (source: https://api.cloudflare.com/client/v4/ips). */
    private const CLOUDFLARE_CIDRS_V4 = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
    ];

    /** Cloudflare IPv6 CIDRs. */
    private const CLOUDFLARE_CIDRS_V6 = [
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    private readonly string $mode;

    private readonly string $proxyHeader;

    public function __construct()
    {
        $rawMode = getenv('TRUST_PROXY');
        $mode = $rawMode === false ? '' : strtolower(trim($rawMode));
        $this->mode = $mode === '' ? 'auto' : $mode;

        $rawHeader = getenv('PROXY_IP_HEADER');
        $this->proxyHeader = $rawHeader === false || trim($rawHeader) === ''
            ? 'X-Forwarded-For'
            : trim($rawHeader);
    }

    /**
     * Resolve the client IP from the given request.
     */
    public function resolve(ServerRequestInterface $request): string
    {
        return match ($this->mode) {
            'cloudflare' => $this->fromCloudflare($request),
            'traefik' => $this->fromTraefik($request),
            'auto' => $this->fromAuto($request),
            '1' => $this->fromProxy($request),
            default => $this->fromRemote($request),
        };
    }

    // ── Strategy methods ───────────────────────────────────────────

    /**
     * Always use the direct remote address (no proxy trust).
     */
    private function fromRemote(ServerRequestInterface $request): string
    {
        return $this->remoteAddr($request);
    }

    /**
     * Always trust the configured proxy header, using its rightmost value.
     */
    private function fromProxy(ServerRequestInterface $request): string
    {
        $entries = $this->headerEntries($request, $this->proxyHeader);
        $remote = $this->remoteAddr($request);

        if ($entries === []) {
            return $remote;
        }

        $candidate = $this->normalizeIp($entries[count($entries) - 1]);

        return $candidate ?? $remote;
    }

    /**
     * Auto-detect: trust a private, Docker, or Cloudflare peer's forwarding chain.
     */
    private function fromAuto(ServerRequestInterface $request): string
    {
        $remote = $this->remoteAddr($request);

        if (! $this->isKnownProxy($remote)) {
            return $remote;
        }

        return $this->fromChain($request, $remote);
    }

    /**
     * Trust Cloudflare IPs — validates REMOTE_ADDR is a known Cloudflare IP
     * before trusting CF-Connecting-IP.
     */
    private function fromCloudflare(ServerRequestInterface $request): string
    {
        $remote = $this->remoteAddr($request);

        if (! $this->isCloudflareIp($remote)) {
            return $remote;
        }

        $cf = $this->normalizeIp(implode(',', $request->getHeader('CF-Connecting-IP')));

        return $cf ?? $remote;
    }

    /**
     * Trust the forwarding chain only when REMOTE_ADDR is on a Docker/local network.
     */
    private function fromTraefik(ServerRequestInterface $request): string
    {
        $remote = $this->remoteAddr($request);

        if (! $this->isPrivateIp($remote)) {
            return $remote;
        }

        return $this->fromChain($request, $remote);
    }

    // ── Private helpers ────────────────────────────────────────────

    /**
     * Walk a forwarded chain from the right, skipping known proxy addresses.
     */
    private function fromChain(ServerRequestInterface $request, string $remote): string
    {
        $entries = $this->headerEntries($request, $this->proxyHeader);

        if ($entries === []) {
            return $remote;
        }

        $rightmost = null;

        for ($i = count($entries) - 1; $i >= 0; $i--) {
            $ip = $this->normalizeIp($entries[$i]);

            if ($ip === null) {
                return $remote;
            }

            $rightmost ??= $ip;

            if ($this->isKnownProxy($ip)) {
                continue;
            }

            return $ip;
        }

        return $rightmost;
    }

    /**
     * Split all header lines in order into trimmed comma-separated entries.
     *
     * @return list<string>
     */
    private function headerEntries(ServerRequestInterface $request, string $name): array
    {
        $entries = [];

        foreach ($request->getHeader($name) as $line) {
            foreach (explode(',', $line) as $entry) {
                $entries[] = trim($entry);
            }
        }

        return $entries;
    }

    /**
     * Validate and normalise an IP address. Brackets around IPv6 are accepted,
     * as are IPv4-mapped IPv6 addresses, which are returned as IPv4.
     */
    private function normalizeIp(string $raw): ?string
    {
        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '[')) {
            $end = strpos($value, ']');

            if ($end === false) {
                return null;
            }

            $rest = substr($value, $end + 1);

            if ($rest !== '' && (! str_starts_with($rest, ':') || ! ctype_digit(substr($rest, 1)))) {
                return null;
            }

            $value = substr($value, 1, $end - 1);
        }

        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = @inet_pton($value);

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 16
            && substr($packed, 0, 10) === str_repeat("\0", 10)
            && ord($packed[10]) === 0xFF
            && ord($packed[11]) === 0xFF) {
            $v4 = inet_ntop(substr($packed, 12, 4));

            return $v4 === false ? null : $v4;
        }

        $normalized = inet_ntop($packed);

        return $normalized === false ? null : $normalized;
    }

    /**
     * Get the normalised REMOTE_ADDR server parameter.
     */
    private function remoteAddr(ServerRequestInterface $request): string
    {
        $params = $request->getServerParams();
        $raw = isset($params['REMOTE_ADDR']) ? (string) $params['REMOTE_ADDR'] : '';

        return $this->normalizeIp($raw) ?? '127.0.0.1';
    }

    // ── IP range checks ────────────────────────────────────────────

    private function isKnownProxy(string $ip): bool
    {
        return $this->isPrivateIp($ip) || $this->isCloudflareIp($ip);
    }

    /**
     * Check whether an IP address falls within private / loopback ranges.
     */
    private function isPrivateIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $long = ip2long($ip);

            if ($long === false) {
                return false;
            }

            foreach (self::PRIVATE_RANGES_V4 as [$start, $end]) {
                if ($this->inV4Range($long, $start, $end)) {
                    return true;
                }
            }

            return false;
        }

        if (strlen($packed) !== 16) {
            return false;
        }

        foreach (self::PRIVATE_CIDRS_V6 as $cidr) {
            if ($this->inV6Cidr($packed, $cidr)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether an IP address is a known Cloudflare edge IP.
     *
     * Handles both IPv4 (32-bit packed) and IPv6 (128-bit binary string).
     */
    private function isCloudflareIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $long = ip2long($ip);

            if ($long === false) {
                return false;
            }

            foreach (self::CLOUDFLARE_CIDRS_V4 as $cidr) {
                if ($this->inV4Cidr($long, $cidr)) {
                    return true;
                }
            }

            return false;
        }

        if (strlen($packed) !== 16) {
            return false;
        }

        foreach (self::CLOUDFLARE_CIDRS_V6 as $cidr) {
            if ($this->inV6Cidr($packed, $cidr)) {
                return true;
            }
        }

        return false;
    }

    // ── Low-level range helpers ────────────────────────────────────

    /**
     * Check whether a packed IPv4 long is within a start/end range.
     */
    private function inV4Range(int $packed, string $start, string $end): bool
    {
        $s = ip2long($start);
        $e = ip2long($end);

        return $s !== false && $e !== false && $packed >= $s && $packed <= $e;
    }

    /**
     * Check whether a packed IPv4 long is within a CIDR block.
     */
    private function inV4Cidr(int $packed, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $subnetPacked = ip2long($subnet);
        if ($subnetPacked === false) {
            return false;
        }

        $mask = -1 << (32 - (int) $bits);
        $subnetPacked &= $mask;
        $packed &= $mask;

        return $packed === $subnetPacked;
    }

    /**
     * Check whether a packed IPv6 binary string is within a CIDR block.
     */
    private function inV6Cidr(string $bin, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $bits = (int) $bits;
        $subnetBin = @inet_pton($subnet);
        if ($subnetBin === false) {
            return false;
        }

        $bytesToCompare = $bits >> 3;          // Full bytes
        $remainingBits = $bits & 7;            // Bits in partial byte

        // Compare full bytes
        for ($i = 0; $i < $bytesToCompare; $i++) {
            if ($bin[$i] !== $subnetBin[$i]) {
                return false;
            }
        }

        // Compare remaining bits in the partial byte
        if ($remainingBits > 0) {
            $mask = 0xFF << (8 - $remainingBits);
            if ((ord($bin[$bytesToCompare]) & $mask)
                !== (ord($subnetBin[$bytesToCompare]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}
