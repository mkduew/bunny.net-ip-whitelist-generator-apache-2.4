<?php
/**
 * bunny.net IP Whitelist Generator for Apache 2.4
 * Command line (CLI) only
 *
 * @author    Marc Kemmer <marc@kemmer.team>
 */

// Check if script is running via CLI
if (PHP_SAPI !== 'cli') {
    die("This script can only be executed from the command line.\n");
}

class BunnyIPWhitelistGenerator {
    private const string BUNNY_IPV4_URL = 'https://bunnycdn.com/api/system/edgeserverlist';
    private const string BUNNY_IPV6_URL = 'https://bunnycdn.com/api/system/edgeserverlist/IPv6';
    private const string HTACCESS_FILE = '.htaccess';
    private const string BACKUP_FILE = '.htaccess.backup';

    private array $ipv4Addresses = [];
    private array $ipv6Addresses = [];

    /**
     * Main execution
     */
    public function run(): void {
        try {
            echo "Starting bunny.net IP Whitelist Generator...\n";

            // Create backup
            $this->createBackup();

            // Fetch IP addresses from bunny.net
            $this->fetchIPAddresses();

            // Generate .htaccess
            $this->generateHtaccess();

            echo "✓ .htaccess successfully generated!\n";
            echo "  - IPv4 addresses: " . count($this->ipv4Addresses) . "\n";
            echo "  - IPv6 addresses: " . count($this->ipv6Addresses) . "\n";

        } catch (Exception $e) {
            echo "✗ Error: " . $e->getMessage() . "\n";
            $this->restoreBackup();
            exit(1);
        }
    }

    /**
     * Create backup of existing .htaccess
     */
    private function createBackup(): void {
        if (file_exists(self::HTACCESS_FILE)) {
            if (!copy(self::HTACCESS_FILE, self::BACKUP_FILE)) {
                throw new Exception("Could not create backup");
            }
            echo "✓ Backup created: " . self::BACKUP_FILE . "\n";
        }
    }

    /**
     * Restore backup
     */
    private function restoreBackup(): void {
        if (file_exists(self::BACKUP_FILE)) {
            copy(self::BACKUP_FILE, self::HTACCESS_FILE);
            echo "⚠ Backup restored\n";
        }
    }

    /**
     * Fetch IP addresses from bunny.net
     */
    private function fetchIPAddresses(): void {
        // Fetch IPv4 addresses
        echo "Loading IPv4 addresses...\n";
        $ipv4Json = $this->fetchUrl(self::BUNNY_IPV4_URL);
        $this->ipv4Addresses = $this->parseIPAddresses($ipv4Json, 'IPv4');

        // Fetch IPv6 addresses
        echo "Loading IPv6 addresses...\n";
        $ipv6Json = $this->fetchUrl(self::BUNNY_IPV6_URL);
        $this->ipv6Addresses = $this->parseIPAddresses($ipv6Json, 'IPv6');
    }

    /**
     * Fetch URL content
     */
    private function fetchUrl(string $url): string {
        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'user_agent' => 'BunnyIPWhitelistGenerator/1.0'
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ]);

        $content = @file_get_contents($url, false, $context);

        if ($content === false) {
            throw new Exception("Could not fetch URL: $url");
        }

        return $content;
    }

    /**
     * Parse IP addresses from JSON
     */
    private function parseIPAddresses(string $json, string $type): array {
        $addresses = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON error for $type: " . json_last_error_msg());
        }

        if (!is_array($addresses)) {
            throw new Exception("Unexpected data format for $type");
        }

        // Validation: Check if array is not empty
        if (empty($addresses)) {
            throw new Exception("No $type addresses found");
        }

        // Optional: Validate IP format
        foreach ($addresses as $ip) {
            if (!is_string($ip)) {
                throw new Exception("Invalid IP format in $type list");
            }
        }

        return $addresses;
    }

    /**
     * Generate .htaccess file
     */
    private function generateHtaccess(): void {
        $content = $this->buildHtaccessContent();

        if (file_put_contents(self::HTACCESS_FILE, $content) === false) {
            throw new Exception("Could not write .htaccess");
        }
    }

    /**
     * Build .htaccess content for Apache 2.4
     */
    private function buildHtaccessContent(): string {
        $timestamp = date('Y-m-d H:i:s');
        $totalIPs = count($this->ipv4Addresses) + count($this->ipv6Addresses);

        $content = <<<HTACCESS
# bunny.net CDN/Firewall IP Whitelist
# Generated: $timestamp
# Total IPs: $totalIPs (IPv4: {$this->countIPs($this->ipv4Addresses)}, IPv6: {$this->countIPs($this->ipv6Addresses)})

# Apache 2.4 Configuration
<RequireAll>
    <RequireAny>

HTACCESS;

        // Add IPv4 addresses
        foreach ($this->ipv4Addresses as $ip) {
            $content .= "        Require ip $ip\n";
        }

        // Add IPv6 addresses
        foreach ($this->ipv6Addresses as $ip) {
            $content .= "        Require ip $ip\n";
        }

        $content .= <<<HTACCESS
    </RequireAny>
</RequireAll>

HTACCESS;

        return $content;
    }

    /**
     * Count IPs
     */
    private function countIPs(array $addresses): int {
        return count($addresses);
    }
}

// Execute script
$generator = new BunnyIPWhitelistGenerator();
$generator->run();