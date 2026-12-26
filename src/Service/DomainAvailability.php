<?php


namespace Helge\Service;

use Helge\Client\RdapClient;
use Helge\Client\RdapClientInterface;
use Helge\Client\SimpleWhoisClient;
use Helge\Client\WhoisClientInterface;
use Helge\Loader\JsonLoader;
use Helge\Loader\LoaderInterface;
use Helge\Loader\RdapBootstrapLoader;
use Pdp\Rules;

class DomainAvailability
{

    protected $whoisClient;
    protected $loader;
    protected $servers;
    protected $publicSuffixListPath;
    protected $rules;
    protected ?RdapClientInterface $rdapClient = null;
    protected array $rdapServers = [];

    public function __construct(
        WhoisClientInterface $whoisClient,
        LoaderInterface $loader,
        ?string $publicSuffixListPath = null,
        ?RdapClientInterface $rdapClient = null,
        ?LoaderInterface $rdapLoader = null
    ) {
        $this->whoisClient = $whoisClient;
        $this->loader = $loader;
        $loadedServers = $loader->load();
        $this->servers = is_array($loadedServers) ? $loadedServers : [];
        $this->publicSuffixListPath = $publicSuffixListPath ?? __DIR__ . '/../data/public_suffix_list.dat';
        $this->rdapClient = $rdapClient;

        if ($rdapLoader !== null) {
            $loadedRdap = $rdapLoader->load();
            $this->rdapServers = is_array($loadedRdap) ? $loadedRdap : [];
        }
    }

    /**
     * Creates a DomainAvailability instance using RDAP (IANA bootstrap, 1,200+ TLDs)
     * with automatic WHOIS fallback for ccTLDs not yet covered by RDAP.
     */
    public static function withRdap(
        ?RdapClientInterface $rdapClient = null,
        ?LoaderInterface $rdapLoader = null,
        ?WhoisClientInterface $whoisClient = null,
        ?LoaderInterface $whoisLoader = null,
        ?string $publicSuffixListPath = null
    ): self {
        return new self(
            $whoisClient ?? new SimpleWhoisClient(),
            $whoisLoader ?? new JsonLoader(__DIR__ . '/../data/servers.json'),
            $publicSuffixListPath,
            $rdapClient ?? new RdapClient(),
            $rdapLoader ?? new RdapBootstrapLoader()
        );
    }


    public function isAvailable($domain, $quick = false)
    {

        /**
         * If the response from gethostbyname() is anything else than the domain you
         * passed to the function, it means the domain is registered.
         *
         * This is useful for quickly checking if a domain is taken, although its not a reliable check to see if a domain is
         * so we do only rely on this to check if a domain is NOT available,
         * then do a more reliable check later, to bypass this pass false as
         * the second param to this function
         *
         */
        if ($quick) {
            if (gethostbyname($domain) !== $domain) {
                // The domain is taken
                return false;
            }
        }

        $domainInfo = $this->parse($domain);

        if ($this->rdapClient !== null) {
            $rdapEndpoint = $this->rdapServers[$domainInfo["tld"]]
                ?? $this->rdapServers[$domainInfo["top_level_tld"]]
                ?? null;

            if ($rdapEndpoint !== null) {
                $statusCode = $this->rdapClient->query($rdapEndpoint, $domainInfo["domain"]);

                if ($statusCode === 404) {
                    return true;
                }

                if ($statusCode === 200) {
                    return false;
                }

                if ($statusCode === 429) {
                    throw new \Exception("RDAP rate limit exceeded for that TLD");
                }

                if (!isset($this->servers[$domainInfo["tld"]])) {
                    throw new \Exception("RDAP query failed with HTTP status " . $statusCode);
                }
            }
        }

        if (!isset($this->servers[$domainInfo["tld"]])) {
            throw new \Exception("No WHOIS entry was found for that TLD");
        }

        $whoisServerInfo = $this->servers[$domainInfo["tld"]];

        /**
         * If for some reason you've added a WHOIS server running
         * on a non-standard port, this will make sure we specify that
         */
        if (isset($whoisServerInfo["port"])) {
            $this->whoisClient->setPort($whoisServerInfo["port"]);
        }

        // Fetch the WHOIS server from the serverlist
        $this->whoisClient->setServer($whoisServerInfo["server"]);

        // If the query fails, it returns false
        if (!$this->whoisClient->query($domainInfo["domain"])) {
            throw new \Exception("WHOIS Query failed");
        }

        // Fetch the response from the WHOIS server.
        $whoisData = $this->whoisClient->getResponse();

        // Check if the WHOIS data contains the "not found"-string
        if (strpos($whoisData, $whoisServerInfo["not_found"]) !== false) {
            // The domain is available
            return true;
        }

        // If we've come this far, the domain is not available.
        return false;
    }



    /**
     * Returns an array of all TLDs supported by the service.
     */
    public function supportedTlds()
    {
        return array_values(array_unique(array_merge(
            array_keys($this->servers),
            array_keys($this->rdapServers)
        )));
    }

    /**
     * Wrapper around Jeremy Kendall's PHP Domain Parser that parses the
     * domain/url passed to the function and returns the Tld and Valid domain
     * @param $domain
     * @throws \InvalidArgumentException when the tld is not valid
     * @return array returns an associative array with the domain and tld
     */
    private function parse($domain)
    {
        if ($this->rules === null) {
            $this->rules = Rules::fromPath($this->publicSuffixListPath);
        }

        $resolved = $this->rules->resolve($domain);

        if (!$resolved->suffix()->isKnown()) {
            throw new \InvalidArgumentException("Invalid TLD");
        }

        $suffix = $resolved->suffix()->toString();
        $suffixParts = explode('.', $suffix);

        $components = [];
        $components["tld"]           = $suffix;
        $components["top_level_tld"] = end($suffixParts);
        $components["domain"]        = $resolved->registrableDomain()->toString();

        return $components;
    }

}
