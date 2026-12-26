<?php

namespace Helge\Loader;

class RdapBootstrapLoader implements LoaderInterface
{
    protected $path;

    public function __construct($path = null)
    {
        $this->path = $path ?? __DIR__ . '/../data/rdap.json';
    }

    /**
     * Loads an IANA RDAP DNS bootstrap JSON file (RFC 9224) and returns
     * an associative array mapping lowercase TLD => base RDAP URL.
     *
     * @return array<string, string>|false
     */
    public function load()
    {
        if (!$this->path || !file_exists($this->path)) {
            return false;
        }

        $contents = file_get_contents($this->path);
        if ($contents === false) {
            return false;
        }

        $data = json_decode($contents, true);
        if (!is_array($data) || !isset($data['services']) || !is_array($data['services'])) {
            return false;
        }

        $endpoints = [];
        foreach ($data['services'] as $service) {
            if (!is_array($service) || count($service) < 2) {
                continue;
            }

            [$tlds, $urls] = $service;
            if (!is_array($tlds) || !is_array($urls) || empty($urls[0])) {
                continue;
            }

            $baseUrl = rtrim((string) $urls[0], '/') . '/';
            foreach ($tlds as $tld) {
                $endpoints[strtolower((string) $tld)] = $baseUrl;
            }
        }

        return $endpoints;
    }

    public function getPath()
    {
        return $this->path;
    }

    public function setPath($path)
    {
        $this->path = $path;
        return $this;
    }
}
