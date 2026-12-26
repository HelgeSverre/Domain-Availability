<?php

namespace Helge\Client;

interface RdapClientInterface
{
    /**
     * Queries an RDAP endpoint for the given domain name and returns the HTTP status code.
     *
     * @throws \RuntimeException when the HTTP request fails at the transport layer
     */
    public function query(string $endpoint, string $domain): int;

    public function getResponse(): ?string;

    public function getStatusCode(): ?int;
}
